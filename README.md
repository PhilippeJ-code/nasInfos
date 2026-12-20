# Plugin nasInfos pour Jeedom

Plugin Jeedom permettant de récupérer les informations d'un NAS via **SNMP** (v1 / v2c) et de surveiller son état de connectivité par ping.

## Prérequis

- Jeedom 4.4 ou supérieur
- Extension PHP `php-snmp` (installable depuis les dépendances du plugin)
- Service SNMP activé sur le NAS

## Fonctionnalités

- Vérification de l'état en ligne / hors ligne du NAS (`Etat`)
- Lecture périodique (cron configurable) ou à la demande (`Rafraichir`) des OIDs configurés
- Table de conversion de valeurs SNMP (`data/conversions.json`)
- Import / export de modèles de commandes au format JSON (`data/*.json`)

## Documentation

Consultez la documentation complète dans [docs/fr_FR/index.md](docs/fr_FR/index.md) et l'historique des modifications dans [docs/fr_FR/changelog.md](docs/fr_FR/changelog.md).
