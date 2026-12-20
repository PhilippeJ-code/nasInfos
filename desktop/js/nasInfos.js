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

var eqLogicId = -1;

// Add command
//
function addCmdToTable(_cmd) {
    if (document.getElementById('table_cmd') == null) return;
    if (document.querySelector('#table_cmd thead') == null) {
        let table = '<thead>';
        table += '<tr>';
        table += '<th>{{Id}}</th>';
        table += '<th>{{Nom}}</th>';
        table += '<th>{{Type}}</th>';
        table += '<th>{{OID}}</th>';
        table += '<th>{{Paramètres}}</th>';
        table += '<th>{{Etat}}</th>';
        table += '<th>{{Action}}</th>';
        table += '</tr>';
        table += '</thead>';
        table += '<tbody>';
        table += '</tbody>';
        document.getElementById('table_cmd').insertAdjacentHTML('beforeend', table);
    }
    if (!isset(_cmd)) {
        _cmd = { configuration: {} };
    }
    if (!isset(_cmd.configuration)) {
        _cmd.configuration = {};
    }

    const isSystemCmd = (_cmd.logicalId === 'refresh' || _cmd.logicalId === 'state');

    let tr = '';
    tr += '<td style="min-width:50px;width:70px;">';
    tr += '<span class="cmdAttr" data-l1key="id"></span>';
    tr += '</td>';
    tr += '<td>';
    tr += '<div class="row">';
    tr += '<div class="col-sm-6">';
    tr += '<a class="cmdAction btn btn-default btn-sm" data-l1key="chooseIcon"><i class="fa fa-flag"></i> {{Icône}}</a>';
    tr += '<span class="cmdAttr" data-l1key="display" data-l2key="icon" style="margin-left : 10px;"></span>';
    tr += '</div>';
    tr += '<div class="col-sm-6">';
    tr += '<input class="cmdAttr form-control input-sm" data-l1key="name">';
    tr += '</div>';
    tr += '</div>';
    tr += '<select class="cmdAttr form-control input-sm" data-l1key="value" style="display : none;margin-top : 5px;" title="{{La valeur de la commande vaut par défaut la commande}}">';
    tr += '<option value="">{{Aucune}}</option>';
    tr += '</select>';
    tr += '</td>';
    tr += '<td>';
    tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>';
    tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>';
    tr += '</td>';
    tr += '<td>';
    if (!isSystemCmd) {
        tr += '<input class="cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="oid" style="width : 200px;" placeholder="{{OID}}" title="{{OID}}">';
    }
    tr += '</td>';
    tr += '<td>';
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;display:inline-block;">';
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;display:inline-block;">';
    tr += '<input class="cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;display:inline-block;margin-left:2px;">';
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="listValue" placeholder="{{Liste de valeur|texte séparé par ;}}" title="{{Liste}}">';
    tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr checkbox-inline" data-l1key="isVisible" checked/>{{Afficher}}</label></span> ';
    tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr checkbox-inline" data-l1key="isHistorized" checked/>{{Historiser}}</label></span> ';
    tr += '<span><label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="display" data-l2key="invertBinary"/>{{Inverser}}</label></span> ';
    tr += '</td>';
    tr += '<td>';
    tr += '<span class="cmdAttr" data-l1key="htmlstate"></span>';
    tr += '</td>';
    tr += '<td>';
    if (is_numeric(_cmd.id)) {
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> ';
        tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fa fa-rss"></i> {{Tester}}</a>';
    }
    if (!isSystemCmd) {
        tr += '<i class="fas fa-minus-circle pull-right cmdAction cursor" data-action="remove"></i>';
    }
    tr += '</td>';

    const newRow = document.createElement('tr');
    newRow.innerHTML = tr;
    newRow.addClass('cmd');
    newRow.setAttribute('data-cmd_id', init(_cmd.id));
    document.getElementById('table_cmd').querySelector('tbody').appendChild(newRow);

    jeedom.eqLogic.buildSelectCmd({
        id: document.querySelector('.eqLogicAttr[data-l1key="id"]').jeeValue(),
        filter: { type: 'info' },
        error: function(error) {
            jeedomUtils.showAlert({ message: error.message, level: 'danger' });
        },
        success: function(result) {
            newRow.querySelector('.cmdAttr[data-l1key="value"]').insertAdjacentHTML('beforeend', result);
            newRow.setJeeValues(_cmd, '.cmdAttr');
            jeedom.cmd.changeType(newRow, init(_cmd.subType));
        }
    });
}

function printEqLogic(_eqLogic) {
    eqLogicId = _eqLogic.id;
}

function getCurrentEqLogicId() {
    const idInput = document.querySelector('.eqLogicAttr[data-l1key="id"]');
    if (idInput && typeof idInput.jeeValue === 'function') {
        const val = idInput.jeeValue();
        if (val) return val;
    }
    return eqLogicId;
}

function executeImport(currentId, nomNas) {
    domUtils.ajax({
        type: 'POST',
        url: 'plugins/nasInfos/core/ajax/nasInfos.ajax.php',
        data: {
            action: 'importer',
            id: currentId,
            nomNas: nomNas
        },
        dataType: 'json',
        global: false,
        error: function(request, status, error) {
            handleAjaxError(request, status, error);
        },
        success: function(data) {
            if (data.state !== 'ok') {
                jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                return;
            }
            const card = document.querySelector('.eqLogicDisplayCard[data-eqLogic_id="' + currentId + '"]');
            if (card) {
                card.click();
            }
            jeedomUtils.showAlert({
                message: '{{Importation réussie}}',
                level: 'success'
            });
        }
    });
}

// Event Import
//
function eventImport() {
    const select = document.getElementById('idListeNas');
    if (!select || select.selectedIndex < 0) {
        jeedomUtils.showAlert({
            message: '{{Aucun modèle NAS disponible à importer}}',
            level: 'warning'
        });
        return;
    }

    const currentId = getCurrentEqLogicId();
    const nomNas = select.options[select.selectedIndex].value;
    const confirmMsg = '{{Importer le modèle}} "' + nomNas + '" ? {{Les commandes qui ne figurent pas dans ce modèle seront supprimées.}}';

    if (typeof jeeDialog !== 'undefined' && typeof jeeDialog.confirm === 'function') {
        jeeDialog.confirm(confirmMsg, function(result) {
            if (result) {
                executeImport(currentId, nomNas);
            }
        });
    } else if (window.confirm(confirmMsg)) {
        executeImport(currentId, nomNas);
    }
}

// Event Export
//
function eventExport() {
    const input = document.getElementById('idNomNas');
    const nomNas = input ? input.value.trim() : '';

    if (nomNas === '') {
        jeedomUtils.showAlert({
            message: '{{Veuillez saisir un nom de modèle NAS}}',
            level: 'warning'
        });
        return;
    }
    if (!/^[a-zA-Z0-9_-]+$/.test(nomNas)) {
        jeedomUtils.showAlert({
            message: '{{Nom invalide : utilisez uniquement des lettres, chiffres, tirets (-) ou underscores (_)}}',
            level: 'warning'
        });
        return;
    }
    if (nomNas.toLowerCase() === 'conversions') {
        jeedomUtils.showAlert({
            message: '{{Le nom "conversions" est réservé}}',
            level: 'warning'
        });
        return;
    }

    domUtils.ajax({
        type: 'POST',
        url: 'plugins/nasInfos/core/ajax/nasInfos.ajax.php',
        data: {
            action: 'exporter',
            id: getCurrentEqLogicId(),
            nomNas: nomNas
        },
        dataType: 'json',
        global: false,
        error: function(request, status, error) {
            handleAjaxError(request, status, error);
        },
        success: function(data) {
            if (data.state !== 'ok') {
                jeedomUtils.showAlert({ message: data.result, level: 'danger' });
                return;
            }
            const exportedName = (data.result && data.result.nomNas) ? data.result.nomNas : nomNas;
            const select = document.getElementById('idListeNas');
            if (select) {
                let exists = false;
                for (let i = 0; i < select.options.length; i++) {
                    if (select.options[i].value === exportedName) {
                        exists = true;
                        break;
                    }
                }
                if (!exists) {
                    const option = document.createElement('option');
                    option.value = exportedName;
                    option.textContent = exportedName;
                    select.appendChild(option);
                }
                select.value = exportedName;
            }
            jeedomUtils.showAlert({
                message: '{{Exportation réussie}}',
                level: 'success'
            });
        }
    });
}

(function initNasInfosEvents() {
    const btnImporter = document.getElementById('idImporter');
    if (btnImporter) {
        btnImporter.removeEventListener('click', eventImport);
        btnImporter.addEventListener('click', eventImport);
    }

    const btnExporter = document.getElementById('idExporter');
    if (btnExporter) {
        btnExporter.removeEventListener('click', eventExport);
        btnExporter.addEventListener('click', eventExport);
    }
})();
