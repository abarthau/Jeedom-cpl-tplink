<?php
/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function tplinkcpl_install() {
    $defaults = array('socketport' => 55131, 'pollInterval' => 60, 'interface' => 'auto', 'autoCreate' => 1, 'arpSweep' => 1,
        'watchdogEnable' => 0, 'watchdogMinOffline' => 1, 'watchdogDelay' => 5, 'watchdogAction' => 'cco', 'roleAlert' => 1,
        'watchdogCooldown' => 30, 'watchdogMaxPerDay' => 4, 'watchdogPlugOffTime' => 15);
    foreach ($defaults as $key => $value) {
        if (config::byKey($key, 'tplinkcpl', '') === '') {
            config::save($key, $value, 'tplinkcpl');
        }
    }
}

function tplinkcpl_update() {
    tplinkcpl_install();
    // up to 1.4.1 the adapter wired to Jeedom was taken for the coordinator
    if (config::byKey('watchdogAction', 'tplinkcpl', '') == 'local') {
        config::save('watchdogAction', 'cco', 'tplinkcpl');
    }
    foreach (eqLogic::byType('tplinkcpl') as $eqLogic) {
        $eqLogic->createCommands();
    }
}

function tplinkcpl_remove() {
}
