<?php
if (!isConnect('admin')) {
    throw new Exception('{{401 - Accès non autorisé}}');
}
$plugin = plugin::byId('tplinkcpl');
sendVarToJS('eqType', $plugin->getId());
$eqLogics = tplinkcpl::adapters();
$mesh = tplinkcpl::mesh();

/** Current value of an info command, '' when missing */
function tplinkcpl_value($eqLogic, $logicalId) {
    $cmd = $eqLogic->getCmd('info', $logicalId);
    return is_object($cmd) ? $cmd->execCmd() : '';
}
?>

<div class="row row-overflow">
  <!-- Equipment list -->
  <div class="col-xs-12 eqLogicThumbnailDisplay">
    <legend><i class="fas fa-cog"></i> {{Gestion}}</legend>
    <div class="eqLogicThumbnailContainer">
      <div class="cursor logoPrimary" id="bt_tplinkcplScan">
        <i class="fas fa-search"></i>
        <br>
        <span>{{Scanner le réseau CPL}}</span>
      </div>
      <div class="cursor eqLogicAction logoSecondary" data-action="add">
        <i class="fas fa-plus-circle"></i>
        <br>
        <span>{{Ajouter}}</span>
      </div>
      <div class="cursor logoSecondary" id="bt_tplinkcplRebootAll">
        <i class="fas fa-power-off"></i>
        <br>
        <span>{{Redémarrer le réseau}}</span>
      </div>
      <div class="cursor logoSecondary" id="bt_tplinkcplNmkAll">
        <i class="fas fa-key"></i>
        <br>
        <span>{{Mot de passe du réseau}}</span>
      </div>
      <div class="cursor logoSecondary" id="bt_tplinkcplDpwAll">
        <i class="fas fa-check-double"></i>
        <br>
        <span>{{Vérifier les DPW}}</span>
      </div>
      <?php if ($mesh === null) { ?>
      <div class="cursor logoSecondary" id="bt_tplinkcplMesh">
        <i class="fas fa-project-diagram"></i>
        <br>
        <span>{{Carte sur le dashboard}}</span>
      </div>
      <?php } ?>
      <div class="cursor eqLogicAction logoSecondary" data-action="gotoPluginConf">
        <i class="fas fa-wrench"></i>
        <br>
        <span>{{Configuration}}</span>
      </div>
    </div>

    <?php if (count($eqLogics) > 0) { ?>
    <legend><i class="fas fa-project-diagram"></i> {{Carte du réseau CPL}}
      <span class="pull-right" style="font-size:0.75em;font-weight:normal;">
        <span id="span_tplinkcplMapTime"></span>
        <a class="btn btn-xs btn-default" id="bt_tplinkcplMapRefresh" title="{{Rafraîchir la carte}}"><i class="fas fa-sync"></i></a>
      </span>
    </legend>
    <div id="div_tplinkcplMap" style="margin-bottom:5px;"></div>
    <div class="text-center" style="font-size:0.85em;opacity:0.8;margin-bottom:15px;">
      {{Chaque flèche est un sens de transmission, avec son débit PHY :}}
      <span style="color:#27ae60;font-weight:bold;">≥ 300 Mb/s</span> ·
      <span style="color:#f39c12;font-weight:bold;">100 – 300</span> ·
      <span style="color:#e74c3c;font-weight:bold;">&lt; 100</span> ·
      {{cadre bleu : adaptateur relié à Jeedom ; pointillés : hors ligne. Survolez une flèche pour le détail, cliquez sur un adaptateur pour l'ouvrir.}}
    </div>
    <?php } ?>

    <legend><i class="fas fa-plug"></i> {{Mes adaptateurs CPL}}</legend>
    <?php
    if (count($eqLogics) == 0) {
        echo '<br><div class="text-center" style="font-size:1.2em;font-weight:bold;">{{Aucun adaptateur. Démarrez le démon puis cliquez sur « Scanner le réseau CPL ».}}</div>';
    } else {
        echo '<div class="input-group" style="margin:5px;">';
        echo '<input class="form-control roundedLeft" placeholder="{{Rechercher}}" id="in_searchEqlogic">';
        echo '<div class="input-group-btn">';
        echo '<a id="bt_resetSearch" class="btn" style="width:30px"><i class="fas fa-times"></i></a>';
        echo '<a class="btn roundedRight hidden" id="bt_pluginDisplayAsTable" data-coreSupport="1" data-state="0"><i class="fas fa-grip-lines"></i></a>';
        echo '</div>';
        echo '</div>';
        echo '<div class="eqLogicThumbnailContainer">';
        if ($mesh !== null) {
            echo '<div class="eqLogicDisplayCard cursor ' . ($mesh->getIsEnable() ? '' : 'disableCard') . '" data-eqLogic_id="' . $mesh->getId() . '">';
            echo '<img src="' . $plugin->getPathImgIcon() . '">';
            echo '<br>';
            echo '<span class="name">' . $mesh->getHumanName(true, true) . '</span>';
            echo '<span class="hiddenAsCard displayTableRight hidden">{{widget de la carte}}</span>';
            echo '</div>';
        }
        foreach ($eqLogics as $eqLogic) {
            $opacity = ($eqLogic->getIsEnable()) ? '' : 'disableCard';
            $online = tplinkcpl_value($eqLogic, 'online') == 1;
            echo '<div class="eqLogicDisplayCard cursor ' . $opacity . '" data-eqLogic_id="' . $eqLogic->getId() . '" style="position:relative;">';
            // state as a dot in the corner: the card keeps the standard Jeedom layout (long names stay readable)
            // (a plain span: the Jeedom theme enlarges every <i> icon of a card)
            echo '<span style="position:absolute;top:8px;right:10px;width:12px;height:12px;border-radius:50%;box-shadow:0 0 0 2px rgba(0,0,0,0.25);background:' . ($online ? '#2ecc71' : '#e74c3c') . ';" title="' . ($online ? '{{en ligne}}' : '{{hors ligne}}') . '"></span>';
            echo '<img src="' . $plugin->getPathImgIcon() . '">';
            echo '<br>';
            echo '<span class="name">' . $eqLogic->getHumanName(true, true) . '</span>';
            echo '<span class="hiddenAsCard displayTableRight hidden">' . strtoupper($eqLogic->getLogicalId()) . '</span>';
            echo '</div>';
        }
        echo '</div>';

        // Network overview
        echo '<legend><i class="fas fa-project-diagram"></i> {{État du réseau CPL}}</legend>';
        $outdated = tplinkcpl::outdatedFirmwares();
        $lastNetworkAction = config::byKey('lastNetworkAction', 'tplinkcpl', '');
        if ($lastNetworkAction != '') {
            echo '<div style="font-size:0.9em;margin:0 0 8px 5px;"><i class="fas fa-history"></i> {{Dernière action réseau :}} ' . htmlspecialchars($lastNetworkAction) . '</div>';
        }
        echo '<div class="table-responsive"><table class="table table-condensed table-bordered">';
        echo '<thead><tr><th>{{Adaptateur}}</th><th>{{Modèle}}</th><th>{{MAC}}</th><th>{{État}}</th><th>{{Rôle}}</th><th>{{Débit moyen ↑ / ↓}}</th><th>{{Liens}}</th><th>{{Firmware}}</th><th>{{Vu le}}</th></tr></thead><tbody>';
        foreach ($eqLogics as $eqLogic) {
            $online = tplinkcpl_value($eqLogic, 'online') == 1;
            $model = $eqLogic->getConfiguration('model', 'other');
            echo '<tr>';
            echo '<td><a href="index.php?v=d&m=tplinkcpl&p=tplinkcpl&id=' . $eqLogic->getId() . '">' . htmlspecialchars($eqLogic->getName()) . '</a></td>';
            echo '<td style="white-space:nowrap;">' . htmlspecialchars($model == 'other' ? $eqLogic->getConfiguration('detectedType') : $model);
            $hw = $eqLogic->getConfiguration('hwVersion');
            if ($hw != '') {
                echo ' <span class="label label-default">V' . htmlspecialchars($hw) . '</span>';
            } elseif ($model != 'other') {
                echo ' <a class="label label-info" href="index.php?v=d&m=tplinkcpl&p=tplinkcpl&id=' . $eqLogic->getId() . '" title="{{Version matérielle inconnue : renseignez celle de l\'étiquette sur la fiche. Sans elle, le firmware n\'est pas comparé.}}">{{V ? à renseigner}}</a>';
            }
            echo '</td>';
            echo '<td><code>' . strtoupper($eqLogic->getLogicalId()) . '</code></td>';
            echo '<td><span class="label ' . ($online ? 'label-success' : 'label-danger') . '">' . ($online ? '{{en ligne}}' : '{{hors ligne}}') . '</span></td>';
            echo '<td>' . htmlspecialchars(tplinkcpl_value($eqLogic, 'role')) . '</td>';
            echo '<td style="white-space:nowrap;">' . ($online ? intval(tplinkcpl_value($eqLogic, 'rate_tx')) . ' / ' . intval(tplinkcpl_value($eqLogic, 'rate_rx')) . ' Mb/s' : '') . '</td>';
            echo '<td style="font-size:0.9em;">' . htmlspecialchars(tplinkcpl_value($eqLogic, 'links')) . '</td>';
            echo '<td style="font-size:0.85em;">' . htmlspecialchars($eqLogic->getConfiguration('firmware'));
            if (isset($outdated[$eqLogic->getId()])) {
                echo ' <span class="label label-warning" title="{{Un autre}} ' . htmlspecialchars($model . ' V' . $hw) . ' {{du réseau a un firmware plus récent :}} ' . htmlspecialchars($outdated[$eqLogic->getId()]) . '">{{plus ancien}}</span>';
            }
            $url = tplinkcpl::downloadUrl($model, $hw);
            if ($url != '') {
                echo ' <a href="' . $url . '" target="_blank" rel="noopener" title="' . ($hw != '' ? '{{Firmwares TP-Link pour la version matérielle}} V' . htmlspecialchars($hw) : '{{Firmwares TP-Link : attention, choisissez la version matérielle de votre étiquette, la page en affiche une autre par défaut}}') . '"><i class="fas fa-download"></i></a>';
            }
            echo '</td>';
            echo '<td style="font-size:0.85em;">' . htmlspecialchars(tplinkcpl_value($eqLogic, 'last_seen')) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
    ?>
  </div>

  <!-- Equipment page -->
  <div class="col-xs-12 eqLogic" style="display: none;">
    <div class="input-group pull-right" style="display:inline-flex;">
      <span class="input-group-btn">
        <a class="btn btn-sm btn-default eqLogicAction roundedLeft" data-action="configure"><i class="fas fa-cogs"></i><span class="hidden-xs"> {{Configuration avancée}}</span></a>
        <a class="btn btn-sm btn-success eqLogicAction" data-action="save"><i class="fas fa-check-circle"></i> {{Sauvegarder}}</a>
        <a class="btn btn-sm btn-danger eqLogicAction roundedRight" data-action="remove"><i class="fas fa-minus-circle"></i> {{Supprimer}}</a>
      </span>
    </div>
    <ul class="nav nav-tabs" role="tablist">
      <li role="presentation"><a href="#" class="eqLogicAction" aria-controls="home" role="tab" data-toggle="tab" data-action="returnToThumbnailDisplay"><i class="fas fa-arrow-circle-left"></i></a></li>
      <li role="presentation" class="active"><a href="#eqlogictab" aria-controls="home" role="tab" data-toggle="tab"><i class="fas fa-tachometer-alt"></i> {{Équipement}}</a></li>
      <li role="presentation"><a href="#commandtab" aria-controls="profile" role="tab" data-toggle="tab"><i class="fas fa-list"></i> {{Commandes}}</a></li>
    </ul>
    <div class="tab-content">
      <div role="tabpanel" class="tab-pane active" id="eqlogictab">
        <form class="form-horizontal">
          <fieldset>
            <div class="col-lg-6">
              <legend><i class="fas fa-wrench"></i> {{Paramètres généraux}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Nom de l'équipement}}</label>
                <div class="col-sm-6">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="id" style="display:none;">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="name" placeholder="{{Nom de l'équipement}}">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Objet parent}}</label>
                <div class="col-sm-6">
                  <select id="sel_object" class="eqLogicAttr form-control" data-l1key="object_id">
                    <option value="">{{Aucun}}</option>
                    <?php
                    $options = '';
                    foreach ((jeeObject::buildTree(null, false)) as $object) {
                        $options .= '<option value="' . $object->getId() . '">' . str_repeat('&nbsp;&nbsp;', $object->getConfiguration('parentNumber')) . $object->getName() . '</option>';
                    }
                    echo $options;
                    ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Catégorie}}</label>
                <div class="col-sm-6">
                  <?php
                  foreach (jeedom::getConfiguration('eqLogic:category') as $key => $value) {
                      echo '<label class="checkbox-inline">';
                      echo '<input type="checkbox" class="eqLogicAttr" data-l1key="category" data-l2key="' . $key . '" >' . $value['name'];
                      echo '</label>';
                  }
                  ?>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Options}}</label>
                <div class="col-sm-6">
                  <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isEnable" checked>{{Activer}}</label>
                  <label class="checkbox-inline"><input type="checkbox" class="eqLogicAttr" data-l1key="isVisible" checked>{{Visible}}</label>
                </div>
              </div>

              <div class="alert alert-info tplinkcplMeshOnly" style="display:none;">
                {{Cet équipement affiche la carte du réseau CPL. Choisissez son objet parent, sauvegardez, puis ouvrez cet objet sur le dashboard. La carte occupe toute la place du widget : étirez-le en mode édition du dashboard ou d'un Design, ou donnez ses dimensions ci-dessous.}}
              </div>
              <div class="form-group tplinkcplMeshOnly" style="display:none;">
                <label class="col-sm-4 control-label">{{Apparence}}</label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="skin">
                    <?php foreach (tplinkcpl::SKINS as $id => $label) {
                        echo '<option value="' . $id . '">' . $label . '</option>';
                    } ?>
                  </select>
                </div>
              </div>
              <div class="form-group tplinkcplMeshOnly" style="display:none;">
                <label class="col-sm-4 control-label">{{Taille sur le dashboard}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Largeur puis hauteur, en pixels. Jeedom les ajuste à la grille du dashboard. Dans un Design, la taille se règle sur le Design lui-même.}}"></i></sup>
                </label>
                <div class="col-sm-3"><input type="text" class="eqLogicAttr form-control" data-l1key="display" data-l2key="width" placeholder="{{Largeur}}"></div>
                <div class="col-sm-3"><input type="text" class="eqLogicAttr form-control" data-l1key="display" data-l2key="height" placeholder="{{Hauteur}}"></div>
              </div>
              <div class="tplinkcplAdapterOnly">
              <legend><i class="fas fa-plug"></i> {{Adaptateur CPL}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Adresse MAC}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Adresse MAC de l'adaptateur (étiquette au dos). Remplie automatiquement par le scan.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="mac" placeholder="AA:BB:CC:DD:EE:FF">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Modèle}}</label>
                <div class="col-sm-6">
                  <select class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="model">
                    <?php foreach (tplinkcpl::MODELS as $id => $label) {
                        echo '<option value="' . $id . '">' . $label . '</option>';
                    } ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Version matérielle}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{« Ver » sur l'étiquette de l'adaptateur, par exemple 4.0 ou 4.40. Remplie automatiquement si l'interface web de l'adaptateur l'indique. Un firmware n'est valable que pour une version matérielle : la comparaison des firmwares et le lien de téléchargement en dépendent.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="hwVersion" placeholder="{{ex. 4.0 (étiquette)}}">
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Adresse IP}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Pour un TL-WPA8631P (qui a une IP et une interface web) : surveille aussi la joignabilité IP et donne un lien vers son interface. Les TL-PA8015P n'ont pas d'IP.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="host" placeholder="192.168.1.30">
                    <span class="input-group-btn"><a class="btn btn-default" id="bt_tplinkcplWeb" title="{{Ouvrir l'interface web}}"><i class="fas fa-external-link-alt"></i></a></span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Powerline Key / DPW}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Code « Powerline Key » ou « PWD » imprimé sur l'étiquette, différent de la clé Wi-Fi (ex. ABCD-EFGH-IJKL-MNOP). Nécessaire uniquement pour changer à distance le mot de passe réseau de cet adaptateur. Stocké chiffré.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="password" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="dpw" autocomplete="new-password">
                    <span class="input-group-btn"><a class="btn btn-default" id="bt_tplinkcplDpw" title="{{Vérifier ce code auprès de l'adaptateur, sans rien modifier}}"><i class="fas fa-check"></i> {{Vérifier}}</a></span>
                  </div>
                </div>
              </div>

              <legend><i class="fas fa-heartbeat"></i> {{Surveillance automatique}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Ne pas surveiller}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Cochez pour un adaptateur éteint volontairement (prise commandée, saison…) : sa coupure ne déclenchera aucun redémarrage et ne bloquera pas le changement de mot de passe de tout le réseau. Réglages généraux dans la configuration du plugin.}}"></i></sup>
                </label>
                <div class="col-sm-6"><input type="checkbox" class="eqLogicAttr" data-l1key="configuration" data-l2key="watchdogIgnore"></div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Prise : couper}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Facultatif. Commande « Off » d'une prise connectée (Zigbee, Z-Wave…) qui alimente ce CPL. Si un redémarrage par le réseau CPL n'a pas suffi, la surveillance coupe puis rallume cette prise.}}"></i></sup>
                </label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="plugOff" placeholder="{{Commande Off de la prise}}">
                    <span class="input-group-btn"><a class="btn btn-default tplinkcplSelectCmd" data-target="plugOff" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a></span>
                  </div>
                </div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Prise : rallumer}}</label>
                <div class="col-sm-6">
                  <div class="input-group">
                    <input type="text" class="eqLogicAttr form-control" data-l1key="configuration" data-l2key="plugOn" placeholder="{{Commande On de la prise}}">
                    <span class="input-group-btn"><a class="btn btn-default tplinkcplSelectCmd" data-target="plugOn" title="{{Choisir une commande}}"><i class="fas fa-list-alt"></i></a></span>
                  </div>
                </div>
              </div>
              </div>
            </div>

            <div class="col-lg-6 tplinkcplMeshOnly" style="display:none;">
              <legend><i class="fas fa-eye"></i> {{Aperçu}}</legend>
              <div id="div_tplinkcplPreview" style="border-radius:6px;padding:0 4px;"></div>
            </div>

            <div class="col-lg-6 tplinkcplAdapterOnly">
              <legend><i class="fas fa-info"></i> {{Informations}}</legend>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Type détecté}}
                  <sup><i class="fas fa-question-circle tooltips" title="{{Déduit du scan : nom lu sur l'interface web de l'adaptateur (TL-WPA8631P) ou annoncé par sa puce (Broadcom), sinon présence ou non d'une interface IP. Le modèle est rempli automatiquement s'il est encore sur « Autre ».}}"></i></sup>
                </label>
                <div class="col-sm-6"><span class="eqLogicAttr label label-info" data-l1key="configuration" data-l2key="detectedType" style="white-space:normal;"></span></div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Puce}}</label>
                <div class="col-sm-6"><span class="eqLogicAttr label label-default" data-l1key="configuration" data-l2key="chip"></span></div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Firmware}}</label>
                <div class="col-sm-6"><span class="eqLogicAttr label label-default" data-l1key="configuration" data-l2key="firmware" style="white-space:normal;"></span>
                  <a id="a_tplinkcplDownload" target="_blank" rel="noopener" style="margin-left:5px;display:none;"><i class="fas fa-download"></i> {{Firmwares TP-Link}}</a></div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{Réseau (NID)}}</label>
                <div class="col-sm-6"><span class="eqLogicAttr label label-default" data-l1key="configuration" data-l2key="nid"></span></div>
              </div>
              <div class="form-group">
                <label class="col-sm-4 control-label">{{TEI}}</label>
                <div class="col-sm-6"><span class="eqLogicAttr label label-default" data-l1key="configuration" data-l2key="tei"></span></div>
              </div>

              <legend><i class="fas fa-tools"></i> {{Actions}}</legend>
              <div class="form-group">
                <div class="col-sm-12">
                  <a class="btn btn-default tplinkcplAction" data-command="refresh"><i class="fas fa-sync"></i> {{Rafraîchir}}</a>
                  <a class="btn btn-warning tplinkcplAction" data-command="reboot" data-confirm="{{Redémarrer cet adaptateur ? Le réseau qui passe par lui sera coupé ~1 minute.}}"><i class="fas fa-power-off"></i> {{Redémarrer}}</a>
                  <a class="btn btn-info tplinkcplAction" data-command="pair_join"><i class="fas fa-link"></i> {{Appairer}}</a>
                  <a class="btn btn-default tplinkcplAction" data-command="pair_leave" data-confirm="{{Faire quitter le réseau CPL à cet adaptateur ? Il prendra un mot de passe réseau aléatoire.}}"><i class="fas fa-unlink"></i> {{Quitter le réseau}}</a>
                </div>
              </div>
              <div class="form-group">
                <div class="col-sm-12">
                  <a class="btn btn-default" id="bt_tplinkcplNmk"><i class="fas fa-key"></i> {{Changer le mot de passe réseau}}</a>
                  <a class="btn btn-danger tplinkcplAction" data-command="factory_reset" data-confirm="{{Réinitialiser cet adaptateur aux paramètres d'usine ? Il quittera votre réseau CPL et devra être ré-appairé.}}"><i class="fas fa-undo"></i> {{Réinitialisation usine}}</a>
                </div>
              </div>
              <legend><i class="fas fa-laptop-house"></i> {{Appareils connectés derrière ce CPL}}
                <a class="btn btn-xs btn-default pull-right" id="bt_tplinkcplClients" title="{{Rafraîchir}}"><i class="fas fa-sync"></i></a>
              </legend>
              <div id="div_tplinkcplClients"></div>
              <div class="alert alert-info" style="margin-top:10px;">
                {{« Appairer » équivaut à un appui sur le bouton Pair : appuyez ensuite (dans les 2 minutes) sur le bouton Pair du nouvel adaptateur. Le résultat de chaque action s'affiche dans la commande « Dernière action » et dans le log du plugin.}}
              </div>
            </div>
          </fieldset>
        </form>
      </div>

      <div role="tabpanel" class="tab-pane" id="commandtab">
        <div class="table-responsive">
          <table id="table_cmd" class="table table-bordered table-condensed">
            <thead>
              <tr>
                <th class="hidden-xs" style="min-width:50px;width:70px;">ID</th>
                <th style="min-width:200px;width:350px;">{{Nom}}</th>
                <th>{{Type}}</th>
                <th style="min-width:260px;">{{Options}}</th>
                <th>{{Valeur}}</th>
                <th style="min-width:80px;width:200px;">{{Actions}}</th>
              </tr>
            </thead>
            <tbody>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php include_file('desktop', 'tplinkcplMap', 'js', 'tplinkcpl'); ?>
<?php include_file('desktop', 'tplinkcpl', 'js', 'tplinkcpl'); ?>
<?php include_file('core', 'plugin.template', 'js'); ?>
