<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';

class nasInfos extends eqLogic
{
    private const DEFAULT_SNMP_TIMEOUT_MS = 1000;
    private const DEFAULT_SNMP_RETRIES = 2;

    // Statut des dépendances
    //
    public static function dependancy_info()
    {
        $return = array();
        $return['log'] = 'nasInfos_dep';
        if (extension_loaded('snmp') && function_exists('snmp2_get')) {
            $return['state'] = 'ok';
        } else {
            $return['state'] = 'nok';
        }
        return $return;
    }

    // Installation des dépendances
    //
    public static function dependancy_install()
    {
        log::remove('nasInfos_dep');
        log::add('nasInfos', 'info', 'Installation des dépendances php-snmp');
        $logFile = escapeshellarg(log::getPathToLog('nasInfos_dep'));
        $cmd = '(sudo DEBIAN_FRONTEND=noninteractive apt-get update && sudo DEBIAN_FRONTEND=noninteractive apt-get install -y php-snmp && (sudo systemctl reload apache2 || true)) >> ' . $logFile . ' 2>&1 &';
        passthru($cmd);
    }

    // Validation stricte du nom de fichier modèle NAS
    //
    private static function sanitizeNasName($nomNas)
    {
        $nomNas = trim((string) $nomNas);
        if ($nomNas === '') {
            throw new Exception(__('Le nom du modèle NAS ne peut pas être vide.', __FILE__));
        }
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $nomNas)) {
            throw new Exception(__('Nom de modèle NAS invalide (caractères autorisés : lettres, chiffres, - et _).', __FILE__));
        }
        if (strtolower($nomNas) === 'conversions') {
            throw new Exception(__('Le nom "conversions" est réservé.', __FILE__));
        }
        return $nomNas;
    }

    // Validation de l'adresse IP ou du nom d'hôte
    //
    private static function isValidHost($host)
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return true;
        }
        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false) {
            return true;
        }
        return false;
    }

    // Chargement et indexation par OID du fichier conversions.json
    //
    private static function loadConversions()
    {
        $jsonFile = __DIR__ . '/../../data/conversions.json';
        if (!is_readable($jsonFile)) {
            return array();
        }
        $content = file_get_contents($jsonFile);
        if ($content === false) {
            return array();
        }
        $decoded = json_decode($content, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            log::add('nasInfos', 'warning', __('Fichier conversions.json invalide : ', __FILE__) . json_last_error_msg());
            return array();
        }

        $indexed = array();
        foreach ($decoded as $entry) {
            if (!isset($entry['oid']) || !isset($entry['conversions']) || !is_array($entry['conversions'])) {
                continue;
            }
            $map = array();
            foreach ($entry['conversions'] as $conv) {
                if (isset($conv['de']) && array_key_exists('vers', $conv)) {
                    $map[(string) $conv['de']] = $conv['vers'];
                }
            }
            $indexed[(string) $entry['oid']] = array(
                'defaut' => isset($entry['defaut']) ? $entry['defaut'] : 'Unknown',
                'map' => $map,
            );
        }
        return $indexed;
    }

    // Lecture d'un OID via SNMP v1 ou v2c
    //
    private static function readSnmpValue($host, $community, $oid, $version, $timeoutUs, $retries)
    {
        if ($version === '1') {
            return @snmpget($host, $community, $oid, $timeoutUs, $retries);
        }
        return @snmp2_get($host, $community, $oid, $timeoutUs, $retries);
    }

    public function rafraichir()
    {
        $adresseIp = trim((string) $this->getConfiguration('adresse_ip', ''));
        $community = trim((string) $this->getConfiguration('community', ''));

        if ($adresseIp === '' || $community === '') {
            return;
        }

        if (!self::isValidHost($adresseIp)) {
            log::add('nasInfos', 'error', __('Adresse IP ou nom d\'hôte invalide : ', __FILE__) . $adresseIp);
            return;
        }

        $pingOutput = array();
        $pingReturn = 1;
        exec('/bin/ping -c 2 -W 2 ' . escapeshellarg($adresseIp) . ' > /dev/null 2>&1', $pingOutput, $pingReturn);
        if ($pingReturn !== 0) {
            $this->checkAndUpdateCmd('state', 'Hors ligne');
            return;
        }
        $this->checkAndUpdateCmd('state', 'En ligne');

        if (!extension_loaded('snmp')) {
            log::add('nasInfos', 'error', __('L\'extension PHP SNMP n\'est pas chargée. Veuillez installer les dépendances.', __FILE__));
            return;
        }

        $conversions = self::loadConversions();
        $snmpVersion = (string) $this->getConfiguration('snmp_version', '2c');
        $timeoutMs = (int) $this->getConfiguration('snmp_timeout', self::DEFAULT_SNMP_TIMEOUT_MS);
        if ($timeoutMs < 100) {
            $timeoutMs = self::DEFAULT_SNMP_TIMEOUT_MS;
        }
        $timeoutUs = $timeoutMs * 1000;

        try {
            snmp_set_valueretrieval(SNMP_VALUE_PLAIN);
            foreach ($this->getCmd('info') as $cmd) {
                $logicalId = $cmd->getLogicalId();
                if ($logicalId === 'refresh' || $logicalId === 'state') {
                    continue;
                }
                $oid = trim((string) $cmd->getConfiguration('oid', ''));
                if ($oid === '') {
                    continue;
                }

                $value = self::readSnmpValue($adresseIp, $community, $oid, $snmpVersion, $timeoutUs, self::DEFAULT_SNMP_RETRIES);
                if ($value === false) {
                    log::add('nasInfos', 'warning', sprintf(__('Echec de lecture SNMP (%s) sur %s pour la commande "%s"', __FILE__), $oid, $adresseIp, $cmd->getName()));
                    continue;
                }

                if (isset($conversions[$oid])) {
                    $key = (string) $value;
                    if (array_key_exists($key, $conversions[$oid]['map'])) {
                        $value = $conversions[$oid]['map'][$key];
                    } else {
                        $value = $conversions[$oid]['defaut'];
                    }
                }

                $cmd->event($value);
            }
        } catch (Throwable $t) {
            log::add('nasInfos', 'error', $t->getMessage());
        }
    }

    public function importer($nomNas)
    {
        $safeName = self::sanitizeNasName($nomNas);
        $jsonFile = __DIR__ . '/../../data/' . $safeName . '.json';

        if (!is_readable($jsonFile)) {
            throw new Exception(__('Fichier modèle introuvable ou illisible : ', __FILE__) . $safeName);
        }

        $string = file_get_contents($jsonFile);
        if ($string === false) {
            throw new Exception(__('Impossible de lire le fichier modèle : ', __FILE__) . $safeName);
        }

        $array = json_decode($string, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($array)) {
            throw new Exception(__('Fichier modèle JSON invalide : ', __FILE__) . json_last_error_msg());
        }

        // Indexer les commandes info existantes par OID pour préserver les historiques et scénarios
        $existingByOid = array();
        $toRemove = array();
        foreach ($this->getCmd('info') as $cmd) {
            $logicalId = $cmd->getLogicalId();
            if ($logicalId === 'refresh' || $logicalId === 'state') {
                continue;
            }
            $oid = trim((string) $cmd->getConfiguration('oid', ''));
            if ($oid !== '' && !isset($existingByOid[$oid])) {
                $existingByOid[$oid] = $cmd;
            } else {
                $toRemove[] = $cmd;
            }
        }

        $importedOids = array();
        foreach ($array as $item) {
            if (!is_array($item) || empty($item['name']) || !isset($item['oid'])) {
                continue;
            }
            $oid = trim((string) $item['oid']);
            $subType = isset($item['subType']) ? (string) $item['subType'] : 'string';

            if ($oid !== '' && isset($existingByOid[$oid])) {
                $obj = $existingByOid[$oid];
                $importedOids[$oid] = true;
            } else {
                $obj = new nasInfosCmd();
                $obj->setEqLogic_id($this->getId());
                $obj->setType('info');
            }

            $obj->setName((string) $item['name']);
            $obj->setConfiguration('oid', $oid);
            $obj->setSubType($subType);

            if (array_key_exists('unite', $item)) {
                $obj->setUnite((string) $item['unite']);
            }
            if (array_key_exists('minValue', $item)) {
                $obj->setConfiguration('minValue', $item['minValue']);
            }
            if (array_key_exists('maxValue', $item)) {
                $obj->setConfiguration('maxValue', $item['maxValue']);
            }
            if (array_key_exists('listValue', $item)) {
                $obj->setConfiguration('listValue', $item['listValue']);
            }
            if (array_key_exists('isVisible', $item)) {
                $obj->setIsVisible((int) $item['isVisible']);
            }
            if (array_key_exists('isHistorized', $item)) {
                $obj->setIsHistorized((int) $item['isHistorized']);
            }
            if (array_key_exists('invertBinary', $item)) {
                $obj->setDisplay('invertBinary', (int) $item['invertBinary']);
            }

            $obj->save();
        }

        // Supprimer les anciennes commandes qui ne font plus partie du modèle importé
        foreach ($existingByOid as $oid => $cmd) {
            if (!isset($importedOids[$oid])) {
                $cmd->remove();
            }
        }
        foreach ($toRemove as $cmd) {
            $cmd->remove();
        }

        return $array;
    }

    public function exporter($nomNas)
    {
        $safeName = self::sanitizeNasName($nomNas);
        $jsonFile = __DIR__ . '/../../data/' . $safeName . '.json';

        $array = array();
        foreach ($this->getCmd('info') as $cmd) {
            $logicalId = $cmd->getLogicalId();
            if ($logicalId === 'refresh' || $logicalId === 'state') {
                continue;
            }
            $entry = array(
                'name' => $cmd->getName(),
                'oid' => $cmd->getConfiguration('oid', ''),
                'subType' => $cmd->getSubType(),
                'unite' => $cmd->getUnite(),
                'minValue' => $cmd->getConfiguration('minValue', ''),
                'maxValue' => $cmd->getConfiguration('maxValue', ''),
                'listValue' => $cmd->getConfiguration('listValue', ''),
                'isVisible' => (int) $cmd->getIsVisible(),
                'isHistorized' => (int) $cmd->getIsHistorized(),
                'invertBinary' => (int) $cmd->getDisplay('invertBinary', 0),
            );
            $array[] = $entry;
        }

        $json = json_encode($array, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            throw new Exception(__('Erreur lors de l\'encodage JSON : ', __FILE__) . json_last_error_msg());
        }

        if (file_put_contents($jsonFile, $json . "\n") === false) {
            throw new Exception(__('Impossible d\'écrire le fichier modèle : ', __FILE__) . $safeName);
        }

        return array('nomNas' => $safeName);
    }

    public static function periodique()
    {
        foreach (self::byType('nasInfos', true) as $nasInfos) {
            $cmd = $nasInfos->getCmd(null, 'refresh');
            if (!is_object($cmd)) {
                continue;
            }
            $cmd->execCmd();
        }
    }

    public static function cron()
    {
        self::periodique();
    }

    public static function cron5()
    {
        self::periodique();
    }

    public static function cron10()
    {
        self::periodique();
    }

    public static function cron15()
    {
        self::periodique();
    }

    public static function cron30()
    {
        self::periodique();
    }

    public static function cronHourly()
    {
        self::periodique();
    }

    public static function cronDaily()
    {
        self::periodique();
    }

    // Fonction exécutée automatiquement avant la création de l'équipement
    //
    public function preInsert()
    {
    }

    // Fonction exécutée automatiquement après la création de l'équipement
    //
    public function postInsert()
    {
    }

    // Fonction exécutée automatiquement avant la mise à jour de l'équipement
    //
    public function preUpdate()
    {
    }

    // Fonction exécutée automatiquement après la mise à jour de l'équipement
    //
    public function postUpdate()
    {
    }

    // Fonction exécutée automatiquement avant la sauvegarde (création ou mise à jour) de l'équipement
    //
    public function preSave()
    {
    }

    // Fonction exécutée automatiquement après la sauvegarde (création ou mise à jour) de l'équipement
    //
    public function postSave()
    {
        $obj = $this->getCmd(null, 'refresh');
        if (!is_object($obj)) {
            $obj = new nasInfosCmd();
            $obj->setName(__('Rafraichir', __FILE__));
        }
        $obj->setEqLogic_id($this->getId());
        $obj->setLogicalId('refresh');
        $obj->setType('action');
        $obj->setSubType('other');
        $obj->save();

        $obj = $this->getCmd(null, 'state');
        if (!is_object($obj)) {
            $obj = new nasInfosCmd();
            $obj->setName(__('Etat', __FILE__));
            $obj->setIsVisible(1);
            $obj->setIsHistorized(0);
        }
        $obj->setEqLogic_id($this->getId());
        $obj->setType('info');
        $obj->setSubType('string');
        $obj->setLogicalId('state');
        $obj->save();
    }

    // Fonction exécutée automatiquement avant la suppression de l'équipement
    //
    public function preRemove()
    {
    }

    // Fonction exécutée automatiquement après la suppression de l'équipement
    //
    public function postRemove()
    {
    }
}

class nasInfosCmd extends cmd
{
    // Exécution d'une commande
    //
    public function execute($_options = array())
    {
        $eqlogic = $this->getEqLogic();
        switch ($this->getLogicalId()) {
            case 'refresh':
                $eqlogic->rafraichir();
                break;
        }
    }
}
