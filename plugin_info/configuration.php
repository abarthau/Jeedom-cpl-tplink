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
    <legend><i class="fas fa-heartbeat"></i> {{Surveillance automatique}}</legend>
    <div class="alert alert-info">
      {{Quand des adaptateurs restent hors ligne, le plugin redémarre le réseau CPL à votre place. Si ça ne suffit pas et qu'une prise connectée alimente l'adaptateur (réglage sur sa fiche), il coupe puis rallume cette prise à la tentative suivante. Chaque action est écrite dans le log et dans le centre de messages. Un adaptateur éteint volontairement peut être exclu sur sa fiche (« Ne pas surveiller »).}}
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Activer la surveillance automatique}}</label>
      <div class="col-md-2"><input type="checkbox" class="configKey" data-l1key="watchdogEnable"/></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Nombre d'adaptateurs hors ligne}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Nombre minimal d'adaptateurs surveillés hors ligne en même temps pour agir. 1 = dès qu'un seul décroche.}}"></i></sup>
      </label>
      <div class="col-md-2"><input class="configKey form-control" data-l1key="watchdogMinOffline" placeholder="1"/></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Durée hors ligne avant d'agir (min)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Temps pendant lequel un adaptateur doit rester hors ligne avant le redémarrage (2 minutes minimum). Évite de réagir à une simple coupure passagère.}}"></i></sup>
      </label>
      <div class="col-md-2"><input class="configKey form-control" data-l1key="watchdogDelay" placeholder="5"/></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Action}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Le coordinateur (CCo) est élu par les adaptateurs et peut changer : ce n'est pas forcément celui relié à Jeedom. S'il est introuvable, ou s'il y en a plusieurs, tout le réseau est redémarré.}}"></i></sup>
      </label>
      <div class="col-md-4">
        <select class="configKey form-control" data-l1key="watchdogAction">
          <option value="cco">{{Redémarrer le coordinateur du moment (CCo)}}</option>
          <option value="network">{{Redémarrer tout le réseau, le local en dernier}}</option>
        </select>
      </div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Délai entre deux actions (min)}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Temps laissé au réseau pour se reformer avant une nouvelle tentative (5 minutes minimum).}}"></i></sup>
      </label>
      <div class="col-md-2"><input class="configKey form-control" data-l1key="watchdogCooldown" placeholder="30"/></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Nombre maximal d'actions par jour}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Au-delà, la surveillance s'arrête jusqu'au lendemain et vous prévient : un adaptateur réellement en panne ne fera pas redémarrer le réseau en boucle.}}"></i></sup>
      </label>
      <div class="col-md-2"><input class="configKey form-control" data-l1key="watchdogMaxPerDay" placeholder="4"/></div>
    </div>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Durée de coupure de la prise (s)}}</label>
      <div class="col-md-2"><input class="configKey form-control" data-l1key="watchdogPlugOffTime" placeholder="15"/></div>
    </div>
    <legend><i class="fas fa-crown"></i> {{Coordinateur du réseau}}</legend>
    <div class="form-group">
      <label class="col-md-4 control-label">{{Prévenir si le coordinateur est instable}}
        <sup><i class="fas fa-question-circle tooltips" title="{{Message dans le centre de messages si deux coordinateurs coexistent plus de 5 minutes (réseau coupé en deux), ou si le rôle change au moins 3 fois en 24 heures. Fonctionne même sans la surveillance automatique.}}"></i></sup>
      </label>
      <div class="col-md-2"><input type="checkbox" class="configKey" data-l1key="roleAlert" checked/></div>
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
