<?php
/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 */

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';
    include_file('core', 'authentification', 'php');

    if (!isConnect('admin')) {
        throw new Exception(__('401 - Accès non autorisé', __FILE__));
    }

    ajax::init();

    if (init('action') == 'scan') {
        $before = count(tplinkcpl::adapters());
        tplinkcpl::sendToDaemon(array('action' => 'scan'));
        sleep(8); // broadcast answers + per-adapter queries, then the daemon calls back
        ajax::success(array('created' => count(tplinkcpl::adapters()) - $before));
    }

    if (init('action') == 'topology') {
        ajax::success(tplinkcpl::getTopology());
    }

    if (init('action') == 'createMesh') {
        ajax::success(array('id' => tplinkcpl::createMesh()->getId()));
    }

    if (init('action') == 'clients') {
        $eqLogic = tplinkcpl::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'tplinkcpl') {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        ajax::success($eqLogic->getClients());
    }

    if (init('action') == 'deviceAction') {
        $eqLogic = tplinkcpl::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'tplinkcpl') {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        $eqLogic->deviceAction(init('command'), init('value', null));
        ajax::success();
    }

    if (init('action') == 'checkDpw') {
        $eqLogic = tplinkcpl::byId(init('id'));
        if (!is_object($eqLogic) || $eqLogic->getEqType_name() != 'tplinkcpl') {
            throw new Exception(__('Équipement introuvable', __FILE__));
        }
        ajax::success($eqLogic->checkDpw(init('dpw')));
    }

    if (init('action') == 'networkAction') {
        tplinkcpl::networkAction(init('command'), init('value', null));
        ajax::success();
    }

    throw new Exception(__('Aucune méthode correspondante à', __FILE__) . ' : ' . init('action'));
} catch (Exception $e) {
    ajax::error(displayException($e), $e->getCode());
}
