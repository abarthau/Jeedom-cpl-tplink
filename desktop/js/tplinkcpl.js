/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 */

function tplinkcplAjax(data, onSuccess) {
  $.ajax({
    type: 'POST',
    url: 'plugins/tplinkcpl/core/ajax/tplinkcpl.ajax.php',
    data: data,
    dataType: 'json',
    global: false,
    error: function (request, status, error) {
      handleAjaxError(request, status, error)
    },
    success: function (data) {
      if (data.state != 'ok') {
        $.fn.showAlert({ message: data.result, level: 'danger' })
        return
      }
      if (onSuccess) {
        onSuccess(data.result)
      }
    }
  })
}

function tplinkcplCurrentId() {
  return $('.eqLogicAttr[data-l1key=id]').value()
}

function tplinkcplSend(command, value) {
  tplinkcplAjax({ action: 'deviceAction', id: tplinkcplCurrentId(), command: command, value: value }, function () {
    $.fn.showAlert({ message: '{{Commande envoyée. Résultat dans « Dernière action » et dans le log.}}', level: 'success' })
  })
}

$('#bt_tplinkcplScan').off('click').on('click', function () {
  $.fn.showAlert({ message: '{{Scan du réseau CPL en cours (~10 s)…}}', level: 'info' })
  tplinkcplAjax({ action: 'scan' }, function (result) {
    $.fn.showAlert({ message: result.created + ' {{nouvel(s) adaptateur(s) créé(s)}}', level: 'success' })
    setTimeout(function () { window.location.reload() }, 1000)
  })
})

$('.tplinkcplAction').off('click').on('click', function () {
  var command = $(this).data('command')
  var confirmText = $(this).data('confirm')
  if (confirmText) {
    bootbox.confirm(confirmText, function (ok) {
      if (ok) {
        tplinkcplSend(command)
      }
    })
  } else {
    tplinkcplSend(command)
  }
})

$('#bt_tplinkcplNmk').off('click').on('click', function () {
  bootbox.prompt({
    title: '{{Nouveau mot de passe du réseau CPL (vide = « HomePlugAV », valeur d\'usine). Changez d\'abord les adaptateurs distants (DPW requis), puis l\'adaptateur local en dernier, sinon ils ne seront plus joignables.}}',
    inputType: 'password',
    callback: function (password) {
      if (password === null) {
        return
      }
      tplinkcplSend('set_nmk', password)
    }
  })
})

/* Whole network (plugin page) */
function tplinkcplNetwork(command, value) {
  tplinkcplAjax({ action: 'networkAction', command: command, value: value }, function () {
    $.fn.showAlert({ message: '{{Opération lancée. Le résultat s\'affichera dans le centre de messages et dans le log.}}', level: 'success' })
  })
}

$('#bt_tplinkcplRebootAll').off('click').on('click', function () {
  bootbox.confirm('{{Redémarrer tous les adaptateurs CPL ? Les adaptateurs distants sont redémarrés d\'abord, l\'adaptateur local en dernier. Tout le réseau qui passe par les CPL sera coupé 1 à 2 minutes.}}', function (ok) {
    if (ok) {
      tplinkcplNetwork('reboot_all')
    }
  })
})

$('#bt_tplinkcplNmkAll').off('click').on('click', function () {
  bootbox.prompt({
    title: '{{Nouveau mot de passe pour tout le réseau CPL. Tous les adaptateurs sont modifiés, le local en dernier. Le mot de passe de l\'appareil (DPW) de chaque adaptateur distant doit être renseigné sur sa fiche. Le changement est refusé si un adaptateur surveillé est hors ligne. Un adaptateur « Ne pas surveiller » ou désactivé, s\'il est hors ligne, gardera l\'ancien mot de passe : il faudra l\'appairer avec le bouton Pair.}}',
    inputType: 'password',
    callback: function (password) {
      if (password === null) {
        return
      }
      if (password.trim() === '') {
        $.fn.showAlert({ message: '{{Mot de passe vide}}', level: 'warning' })
        return
      }
      bootbox.prompt({
        title: '{{Confirmez le nouveau mot de passe du réseau CPL}}',
        inputType: 'password',
        callback: function (again) {
          if (again === null) {
            return
          }
          if (again !== password) {
            $.fn.showAlert({ message: '{{Les deux mots de passe sont différents : rien n\'a été modifié}}', level: 'danger' })
            return
          }
          tplinkcplNetwork('set_nmk_all', password)
        }
      })
    }
  })
})

/* Network map widget: creates its equipment, then opens it to choose the parent object */
$('#bt_tplinkcplMesh').off('click').on('click', function () {
  tplinkcplAjax({ action: 'createMesh' }, function (result) {
    window.location.href = 'index.php?v=d&m=tplinkcpl&p=tplinkcpl&id=' + result.id
  })
})

/* Preview of the widget with the selected look (equipment page of the map) */
function tplinkcplPreview() {
  var preview = document.getElementById('div_tplinkcplPreview')
  if (!preview || !$(preview).is(':visible')) {
    return
  }
  tplinkcplAjax({ action: 'topology' }, function (topology) {
    var skin = $('.eqLogicAttr[data-l2key=skin]').value()
    // same proportions as the widget
    var width = parseInt($('.eqLogicAttr[data-l1key=display][data-l2key=width]').value()) || 600
    var height = parseInt($('.eqLogicAttr[data-l1key=display][data-l2key=height]').value()) || 460
    preview.style.width = Math.min(width, preview.parentNode.clientWidth - 30) + 'px'
    preview.style.height = Math.round(preview.clientWidth * Math.max(60, height - 50) / width) + 'px'
    tplinkcplMap.render(preview, topology, { compact: true, skin: skin, emptyText: '{{Aucun scan pour le moment}}' })
  })
}
$('.eqLogicAttr[data-l2key=skin],.eqLogicAttr[data-l1key=display]').off('change.tplinkcpl').on('change.tplinkcpl', tplinkcplPreview)

/* Device password: compared with the adapter, nothing is changed */
$('#bt_tplinkcplDpw').off('click').on('click', function () {
  $.fn.showAlert({ message: '{{Vérification du DPW en cours…}}', level: 'info' })
  tplinkcplAjax({ action: 'checkDpw', id: tplinkcplCurrentId(), dpw: $('.eqLogicAttr[data-l2key=dpw]').value() }, function (answer) {
    $.fn.showAlert({
      message: $('<div>').text(answer.message).html(),
      level: { match: 'success', mismatch: 'danger' }[answer.result] || 'warning'
    })
  })
})

$('#bt_tplinkcplDpwAll').off('click').on('click', function () {
  tplinkcplNetwork('check_dpw_all')
})

/* Plug commands for the watchdog (equipment page) */
$('.tplinkcplSelectCmd').off('click').on('click', function () {
  var target = $(this).data('target')
  jeedom.cmd.getSelectModal({ cmd: { type: 'action' } }, function (result) {
    $('.eqLogicAttr[data-l2key=' + target + ']').value(result.human)
  })
})

/* Link to the TP-Link download page of the selected model */
function tplinkcplUpdateDownload() {
  var model = $('.eqLogicAttr[data-l2key=model]').value()
  var link = $('#a_tplinkcplDownload')
  if (model && model !== 'other') {
    // same rule as tplinkcpl::downloadUrl(): 4.0 -> v4, 4.4 or 4.40 -> v4.40
    var hw = String($('.eqLogicAttr[data-l2key=hwVersion]').value() || '').match(/(\d{1,2})(?:\.(\d{1,2}))?/)
    var minor = hw && hw[2] ? hw[2].replace(/0+$/, '') : ''
    var part = hw ? 'v' + hw[1] + (minor ? '.' + (minor + '0').slice(0, 2) : '') + '/' : ''
    link.attr('href', 'https://www.tp-link.com/fr/support/download/' + model.toLowerCase() + '/' + part).show()
  } else {
    link.hide()
  }
}
$('.eqLogicAttr[data-l2key=model],.eqLogicAttr[data-l2key=hwVersion]').off('change.tplinkcpl').on('change.tplinkcpl', tplinkcplUpdateDownload)

$('#bt_tplinkcplWeb').off('click').on('click', function () {
  var host = $('.eqLogicAttr[data-l2key=host]').value()
  if (host) {
    window.open('http://' + host, '_blank')
  }
})

/* Devices behind the displayed adapter (equipment page) */
function tplinkcplLoadClients() {
  var div = $('#div_tplinkcplClients')
  var id = tplinkcplCurrentId()
  if (!id) {
    div.empty()
    return
  }
  tplinkcplAjax({ action: 'clients', id: id }, function (clients) {
    div.empty()
    if (!clients || clients.length === 0) {
      div.append($('<div class="text-muted">').text('{{Aucun appareil vu derrière cet adaptateur au dernier scan.}}'))
      return
    }
    var table = $('<table class="table table-condensed table-bordered">')
    table.append('<thead><tr><th>{{Nom}}</th><th>{{Adresse IP}}</th><th>{{Adresse MAC}}</th></tr></thead>')
    var body = $('<tbody>')
    clients.forEach(function (c) {
      var ip = c.ip ? $('<a target="_blank">').attr('href', 'http://' + c.ip).text(c.ip) : $('<span class="text-muted">').text('{{inconnue}}')
      body.append($('<tr>')
        .append($('<td>').text(c.self ? '{{Interface de cet adaptateur}}' : (c.name || '')))
        .append($('<td>').append(ip))
        .append($('<td>').append($('<code>').text(c.mac.toUpperCase()))))
    })
    div.append(table.append(body))
  })
}

/* Called by the core plugin template each time an equipment is displayed */
function printEqLogic(_eqLogic) {
  var isMesh = _eqLogic.logicalId === 'mesh' // network map widget: none of the adapter settings
  $('.tplinkcplAdapterOnly').toggle(!isMesh)
  $('.tplinkcplMeshOnly').toggle(isMesh)
  if (isMesh) {
    var skin = $('.eqLogicAttr[data-l2key=skin]')
    if (!skin.value()) {
      skin.value('auto')
    }
    tplinkcplPreview()
    return
  }
  tplinkcplLoadClients()
  tplinkcplUpdateDownload()
}

$('#bt_tplinkcplClients').off('click').on('click', tplinkcplLoadClients)

/* Network map (plugin page): redrawn from the last scan, every 15 s while visible */
function tplinkcplLoadMap() {
  var container = document.getElementById('div_tplinkcplMap')
  if (!container || !$(container).is(':visible')) {
    return
  }
  tplinkcplAjax({ action: 'topology' }, function (topology) {
    tplinkcplMap.render(container, topology, {
      emptyText: '{{Aucun scan pour le moment : démarrez le démon puis lancez un scan.}}',
      onClick: function (node) {
        window.location.href = 'index.php?v=d&m=tplinkcpl&p=tplinkcpl&id=' + node.id
      }
    })
    var label = ''
    if (topology.time) {
      var d = new Date(topology.time * 1000)
      label = '{{Dernier scan}} ' + d.toLocaleTimeString()
    }
    $('#span_tplinkcplMapTime').text(label)
  })
}

if (document.getElementById('div_tplinkcplMap')) {
  tplinkcplLoadMap()
  if (window.tplinkcplMapTimer) {
    clearInterval(window.tplinkcplMapTimer)
  }
  window.tplinkcplMapTimer = setInterval(function () {
    if (!document.getElementById('div_tplinkcplMap')) {
      clearInterval(window.tplinkcplMapTimer) // left the plugin page
      return
    }
    tplinkcplLoadMap()
  }, 15000)
  $('#bt_tplinkcplMapRefresh').off('click').on('click', tplinkcplLoadMap)
}

/* Builds one row of the commands table (commands are created by the plugin, only display options are editable). */
function addCmdToTable(_cmd) {
  if (!isset(_cmd)) {
    var _cmd = { configuration: {} }
  }
  if (!isset(_cmd.configuration)) {
    _cmd.configuration = {}
  }
  var tr = '<tr class="cmd" data-cmd_id="' + init(_cmd.id) + '">'
  tr += '<td class="hidden-xs"><span class="cmdAttr" data-l1key="id"></span></td>'
  tr += '<td>'
  tr += '<input class="cmdAttr form-control input-sm" data-l1key="name" placeholder="{{Nom de la commande}}">'
  tr += '</td>'
  tr += '<td>'
  tr += '<span class="type" type="' + init(_cmd.type) + '">' + jeedom.cmd.availableType() + '</span>'
  tr += '<span class="subType" subType="' + init(_cmd.subType) + '"></span>'
  tr += '</td>'
  tr += '<td>'
  tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isVisible" checked/>{{Afficher}}</label> '
  if (init(_cmd.type) == 'info') {
    tr += '<label class="checkbox-inline"><input type="checkbox" class="cmdAttr" data-l1key="isHistorized" checked/>{{Historiser}}</label> '
  }
  if (init(_cmd.subType) == 'numeric') {
    tr += '<div style="margin-top:7px;">'
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="minValue" placeholder="{{Min}}" title="{{Min}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="configuration" data-l2key="maxValue" placeholder="{{Max}}" title="{{Max}}" style="width:30%;max-width:80px;display:inline-block;margin-right:2px;">'
    tr += '<input class="tooltips cmdAttr form-control input-sm" data-l1key="unite" placeholder="{{Unité}}" title="{{Unité}}" style="width:30%;max-width:80px;display:inline-block;">'
    tr += '</div>'
  }
  tr += '</td>'
  tr += '<td><span class="cmdAttr" data-l1key="htmlstate"></span></td>'
  tr += '<td>'
  if (is_numeric(_cmd.id)) {
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="configure"><i class="fas fa-cogs"></i></a> '
    tr += '<a class="btn btn-default btn-xs cmdAction" data-action="test"><i class="fas fa-rss"></i> {{Tester}}</a>'
  }
  tr += '</td>'
  tr += '</tr>'
  $('#table_cmd tbody').append(tr)
  var tr = $('#table_cmd tbody tr').last()
  tr.setValues(_cmd, '.cmdAttr')
  jeedom.cmd.changeType(tr, init(_cmd.subType))
  tr.find('.cmdAttr[data-l1key=type],.cmdAttr[data-l1key=subType]').prop('disabled', true)
}
