<?php
/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 *
 * Callback endpoint for the tplinkcpld daemon.
 */

try {
    require_once dirname(__FILE__) . '/../../../../core/php/core.inc.php';

    if (!jeedom::apiAccess(init('apikey'), 'tplinkcpl')) {
        echo __('Vous n\'êtes pas autorisé à effectuer cette action', __FILE__);
        die();
    }
    if (init('test') != '') {
        echo 'OK';
        die();
    }

    $message = json_decode(file_get_contents('php://input'), true);
    if (!is_array($message)) {
        die();
    }
    log::add('tplinkcpl', 'debug', 'Message du démon : ' . json_encode($message));
    tplinkcpl::handleDaemonMessage($message);
    echo 'OK';
} catch (Exception $e) {
    log::add('tplinkcpl', 'error', displayException($e));
}
