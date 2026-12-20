<?php
/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
include_file('core', 'authentification', 'php');
if (!isConnect()) {
    include_file('desktop', '404', 'php');
    die();
}
$interfaces = array();
foreach (glob('/sys/class/net/*') as $path) {
    $name = basename($path);
    if ($name != 'lo') {
        $interfaces[] = $name;
    }
}
?>
<form class="form-horizontal">
  <fieldset>
    <legend><i class="fas fa-network-wired"></i> {{Réseau CPL}}</legend>
    <div class="alert alert-info">
      {{Le démon dialogue directement avec les adaptateurs CPL (trames HomePlug AV, niveau Ethernet) : Jeedom doit être branché en filaire sur le même réseau local que l'un des adaptateurs. Il tourne en root (sudo) pour pouvoir émettre ces trames. En Docker, le conteneur doit utiliser le réseau de l'hôte.}}
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Interface réseau}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Interface Ethernet reliée au réseau des CPL. « auto » prend celle de la route par défaut.}}"></i></sup>
      </label>
      <div class="col-md-3">
        <select class="configKey form-control" data-l1key="interface">
          <option value="auto">{{auto (route par défaut)}}</option>
          <?php foreach ($interfaces as $name) {
              echo '<option value="' . htmlspecialchars($name) . '">' . htmlspecialchars($name) . '</option>';
          } ?>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Intervalle de scan (s)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Fréquence d'interrogation des adaptateurs (15 s minimum). Un adaptateur est déclaré hors ligne après deux scans sans réponse.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey form-control" data-l1key="pollInterval" placeholder="60"/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Créer automatiquement les adaptateurs détectés}}</label>
      <div class="col-md-2">
        <input type="checkbox" class="configKey" data-l1key="autoCreate" checked/>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Rechercher les adresses IP des appareils}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Les CPL ne connaissent que les adresses MAC des appareils branchés derrière eux. Toutes les 10 minutes, le démon envoie un paquet vide à chaque adresse du sous-réseau local (/22 maximum) pour que Jeedom apprenne leur adresse MAC. Décochez pour n'utiliser que ce que Jeedom connaît déjà.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input type="checkbox" class="configKey" data-l1key="arpSweep" checked/>
      </div>
    </div>
    <legend><i class="fas fa-cogs"></i> {{Démon}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Port interne du démon}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Port local utilisé entre Jeedom et le démon. Ne changer qu'en cas de conflit.}}"></i></sup>
      </label>
      <div class="col-md-2">
        <input class="configKey form-control" data-l1key="socketport" placeholder="55131"/>
      </div>
    </div>
  </fieldset>
</form>
