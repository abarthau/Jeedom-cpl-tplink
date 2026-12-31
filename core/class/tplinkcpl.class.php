<?php
/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 */

require_once __DIR__ . '/../../../../core/php/core.inc.php';

class tplinkcpl extends eqLogic {

    /** Equipment config keys stored encrypted (device password printed on the label) */
    public static $_encryptConfigKey = array('dpw');

    const MODELS = array(
        'TL-PA8015P' => 'TL-PA8015P (CPL simple)',
        'TL-WPA8631P' => 'TL-WPA8631P (CPL Wi-Fi)',
        'TL-PA8010P' => 'TL-PA8010P',
        'other' => 'Autre adaptateur HomePlug AV',
    );

    /** Looks of the network map widget (colours in desktop/js/tplinkcplMap.js) */
    const SKINS = array(
        'auto' => 'Automatique (thème de Jeedom)',
        'light' => 'Clair (pour un thème clair)',
        'dark' => 'Foncé (pour un thème sombre)',
        'night' => 'Bleu nuit (pour un thème sombre)',
        'pastel' => 'Pastel (pour un thème clair)',
        'contrast' => 'Contraste élevé (adapté au daltonisme)',
    );

    /** Logical id of the « network map » equipment, the only one that is not an adapter */
    const MESH_ID = 'mesh';

    /** Every adapter equipment (without the network map equipment) */
    public static function adapters($onlyEnable = false) {
        return array_values(array_filter(eqLogic::byType(__CLASS__, $onlyEnable), function ($e) { return !$e->isMesh(); }));
    }

    public function isMesh() {
        return $this->getLogicalId() == self::MESH_ID;
    }

    /* ------------------------------------------------------------------ */
    /* Paths                                                              */
    /* ------------------------------------------------------------------ */

    private static function daemonScript() {
        return realpath(__DIR__ . '/../../resources/tplinkcpld') . '/tplinkcpld.py';
    }

    /* ------------------------------------------------------------------ */
    /* Daemon                                                             */
    /* ------------------------------------------------------------------ */

    public static function deamon_info() {
        $return = array();
        $return['log'] = __CLASS__ . 'd';
        $return['state'] = 'nok';
        $pidFile = jeedom::getTmpFolder(__CLASS__) . '/deamon.pid';
        if (file_exists($pidFile)) {
            if (@posix_getsid(trim(file_get_contents($pidFile)))) {
                $return['state'] = 'ok';
            } else {
                shell_exec(system::getCmdSudo() . 'rm -rf ' . $pidFile . ' 2>&1 > /dev/null');
            }
        }
        $return['launchable'] = 'ok';
        if (trim(shell_exec('command -v python3')) == '') {
            $return['launchable'] = 'nok';
            $return['launchable_message'] = __('python3 est introuvable sur ce Jeedom', __FILE__);
        }
        return $return;
    }

    public static function deamon_start() {
        self::deamon_stop();
        $deamon_info = self::deamon_info();
        if ($deamon_info['launchable'] != 'ok') {
            throw new Exception(__('Veuillez vérifier la configuration', __FILE__));
        }
        $interface = trim(config::byKey('interface', __CLASS__, 'auto'));
        if ($interface == '' || !preg_match('/^[a-zA-Z0-9._@-]+$/', $interface)) {
            $interface = 'auto';
        }
        $callback = network::getNetworkAccess('internal', 'http:127.0.0.1:port:comp') . '/plugins/tplinkcpl/core/php/jeeTplinkcpl.php';
        // Raw layer-2 frames need root (CAP_NET_RAW): the daemon is started through sudo
        $cmd = system::getCmdSudo() . 'python3 ' . escapeshellarg(self::daemonScript());
        $cmd .= ' --loglevel ' . log::convertLogLevel(log::getLogLevel(__CLASS__));
        $cmd .= ' --socketport ' . intval(config::byKey('socketport', __CLASS__, 55131));
        $cmd .= ' --callback ' . escapeshellarg($callback);
        $cmd .= ' --apikey ' . escapeshellarg(jeedom::getApiKey(__CLASS__));
        $cmd .= ' --pid ' . escapeshellarg(jeedom::getTmpFolder(__CLASS__) . '/deamon.pid');
        $cmd .= ' --poll ' . max(15, intval(config::byKey('pollInterval', __CLASS__, 60)));
        $cmd .= ' --interface ' . escapeshellarg($interface);
        $cmd .= ' --sweep ' . (config::byKey('arpSweep', __CLASS__, 1) == 1 ? 600 : 0);
        log::add(__CLASS__, 'info', 'Lancement du démon');
        exec($cmd . ' >> ' . log::getPathToLog(__CLASS__ . 'd') . ' 2>&1 &');

        $i = 0;
        while ($i < 20) {
            $deamon_info = self::deamon_info();
            if ($deamon_info['state'] == 'ok') {
                break;
            }
            sleep(1);
            $i++;
        }
        if ($i >= 20) {
            log::add(__CLASS__, 'error', __('Impossible de lancer le démon, vérifiez le log', __FILE__), 'unableStartDeamon');
            return false;
        }
        message::removeAll(__CLASS__, 'unableStartDeamon');
        return true;
    }

    public static function deamon_stop() {
        $pidFile = jeedom::getTmpFolder(__CLASS__) . '/deamon.pid';
        if (file_exists($pidFile)) {
            $pid = intval(trim(file_get_contents($pidFile)));
            system::kill($pid);
        }
        system::kill('tplinkcpld.py');
        sleep(1);
    }

    /** Test seam: when set, receives the messages instead of the daemon (tests/php) */
    public static $testSender = null;

    public static function sendToDaemon($params) {
        if (self::$testSender !== null) {
            call_user_func(self::$testSender, $params);
            return;
        }
        $deamon_info = self::deamon_info();
        if ($deamon_info['state'] != 'ok') {
            throw new Exception(__('Le démon n\'est pas démarré', __FILE__));
        }
        $params['apikey'] = jeedom::getApiKey(__CLASS__);
        $payload = json_encode($params);
        $socket = socket_create(AF_INET, SOCK_STREAM, 0);
        if (!@socket_connect($socket, '127.0.0.1', intval(config::byKey('socketport', __CLASS__, 55131)))) {
            socket_close($socket);
            throw new Exception(__('Impossible de joindre le démon', __FILE__));
        }
        socket_write($socket, $payload, strlen($payload));
        socket_close($socket);
    }

    /** Pushes the list of adapters (MAC, name, IP, device password) to the daemon. */
    public static function syncDaemon() {
        $devices = array();
        foreach (self::adapters() as $eqLogic) {
            $mac = $eqLogic->getLogicalId();
            if ($mac == '') {
                continue;
            }
            $devices[] = array(
                'id' => $eqLogic->getId(),
                'mac' => $mac,
                'name' => $eqLogic->getName(),
                'host' => $eqLogic->getIsEnable() ? trim($eqLogic->getConfiguration('host')) : '',
                'dpw' => trim($eqLogic->getConfiguration('dpw')),
            );
        }
        self::sendToDaemon(array('action' => 'devices', 'devices' => $devices));
    }

    private static function syncDaemonIfRunning() {
        $deamon_info = self::deamon_info();
        if ($deamon_info['state'] == 'ok') {
            try {
                self::syncDaemon();
            } catch (Exception $e) {
                log::add(__CLASS__, 'warning', $e->getMessage());
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /* Whole network                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Network-wide operation, remote adapters first and the local one last.
     *   reboot_all  : reboots every adapter
     *   check_dpw_all : compares the DPW of each equipment with its adapter, changes nothing
     *   set_nmk_all : new network password on every adapter (DPW of each remote required)
     * Usable in a scenario code block: tplinkcpl::networkAction('reboot_all');
     */
    public static function networkAction($action, $value = null) {
        if (!in_array($action, array('reboot_all', 'set_nmk_all', 'check_dpw_all'))) {
            throw new Exception(__('Action réseau inconnue : ', __FILE__) . $action);
        }
        if ($action == 'set_nmk_all') {
            $value = trim((string) $value);
            if ($value == '' || strlen($value) > 64) {
                throw new Exception(__('Le mot de passe réseau doit faire de 1 à 64 caractères', __FILE__));
            }
            // an adapter offline now would keep the old password and be cut off from the others
            $offline = array();
            foreach (self::adapters(true) as $eqLogic) {
                if (!self::isOnline($eqLogic) && $eqLogic->getConfiguration('watchdogIgnore', 0) != 1) {
                    $offline[] = $eqLogic->getName();
                }
            }
            if (count($offline) > 0) {
                throw new Exception(__('Changement refusé, aucun adaptateur modifié. Ces adaptateurs sont hors ligne et resteraient sur l\'ancien mot de passe : ', __FILE__) . implode(', ', $offline) . __('. Rebranchez-les, ou cochez « Ne pas surveiller » sur leur fiche pour les laisser de côté.', __FILE__));
            }
            // checked here too, for an immediate answer (the daemon checks again with its own view)
            $missing = array();
            foreach (self::adapters(true) as $eqLogic) {
                if (self::isOnline($eqLogic) && !self::isLocal($eqLogic) && trim($eqLogic->getConfiguration('dpw')) == '') {
                    $missing[] = $eqLogic->getName();
                }
            }
            if (count($missing) > 0) {
                throw new Exception(__('Renseignez d\'abord le mot de passe de l\'appareil (DPW, sur l\'étiquette) de : ', __FILE__) . implode(', ', $missing));
            }
        }
        log::add(__CLASS__, 'info', 'Action réseau : ' . $action);
        self::sendToDaemon(array('action' => 'network', 'cmd' => $action, 'value' => $value));
        if ($action != 'check_dpw_all') {
            self::noteReboot();
        }
    }

    private static function isOnline($eqLogic) {
        $cmd = $eqLogic->getCmd('info', 'online');
        return is_object($cmd) && $cmd->execCmd() == 1;
    }

    private static function isLocal($eqLogic) {
        $cmd = $eqLogic->getCmd('info', 'local');
        return is_object($cmd) && $cmd->execCmd() == 1;
    }

    /** Adapter that currently coordinates the network; null when none, or when several claim the role */
    public static function coordinator() {
        $found = array();
        foreach (self::adapters(true) as $eqLogic) {
            $cmd = $eqLogic->getCmd('info', 'role'); // "CCo" or "CCo · local"; kept as is when offline
            if (self::isOnline($eqLogic) && is_object($cmd) && strpos((string) $cmd->execCmd(), 'CCo') === 0) {
                $found[] = $eqLogic;
            }
        }
        return count($found) == 1 ? $found[0] : null;
    }

    /** A reboot asked by Jeedom makes the adapters elect a coordinator again: not a sign of instability */
    private static function noteReboot() {
        cache::set('tplinkcpl::lastReboot', time(), 0);
    }

    /**
     * Follows the coordinator role from one scan to the next. Warns when two adapters
     * keep the role for 5 minutes, and when it moved 3 times or more in 24 hours.
     */
    public static function checkRoles($devices, $now) {
        if (config::byKey('roleAlert', __CLASS__, 1) != 1) {
            return;
        }
        $state = json_decode(cache::byKey('tplinkcpl::roles')->getValue(''), true);
        if (!is_array($state)) {
            $state = array('cco' => '', 'splitSince' => 0, 'splitSaid' => false, 'changes' => array(), 'unstableSaid' => 0);
        }
        $names = array();
        foreach (self::adapters() as $eqLogic) {
            $names[$eqLogic->getLogicalId()] = $eqLogic->getName();
        }
        $label = function ($mac) use ($names) { return isset($names[$mac]) ? $names[$mac] : strtoupper($mac); };
        $ccos = array(); // mac => network id
        foreach ($devices as $device) {
            // "missed": did not answer this scan, its role is the previous one
            if (!empty($device['online']) && empty($device['missed']) && isset($device['role']) && $device['role'] == 'CCo') {
                $ccos[self::normalizeMac($device['mac'])] = isset($device['nid']) ? $device['nid'] : '';
            }
        }

        if (count($ccos) == 1) {
            $cco = key($ccos);
            if ($state['cco'] != '' && $state['cco'] != $cco) {
                log::add(__CLASS__, 'info', 'Coordinateur du réseau CPL : ' . $label($state['cco']) . ' → ' . $label($cco));
                if ($now - intval(cache::byKey('tplinkcpl::lastReboot')->getValue(0)) >= 600) {
                    $state['changes'][] = $now;
                }
            }
            $state['cco'] = $cco;
        }
        $state['changes'] = array_values(array_filter($state['changes'], function ($t) use ($now) { return $now - $t < 86400; }));
        if (count($state['changes']) >= 3 && $now - $state['unstableSaid'] >= 86400) {
            $state['unstableSaid'] = $now;
            self::warn('Le coordinateur du réseau CPL a changé ' . count($state['changes']) . ' fois en 24 h (actuel : ' . $label($state['cco']) . ') : le réseau se coupe et se reforme, sans doute à cause de liaisons faibles ou parasitées');
        }

        if (count($ccos) >= 2) {
            if ($state['splitSince'] == 0) {
                $state['splitSince'] = $now;
            }
            if (!$state['splitSaid'] && $now - $state['splitSince'] >= 300) {
                $state['splitSaid'] = true;
                $nids = array_unique(array_values($ccos));
                if (in_array('', $nids)) {
                    $advice = 'comparez leur « Réseau (NID) » sur leur fiche';
                } elseif (count($nids) > 1) {
                    $advice = 'ils n\'ont pas le même identifiant de réseau (NID), donc sans doute pas le même mot de passe : réappairez celui qui est à part';
                } else {
                    $advice = 'ils ont le même identifiant de réseau (NID) mais s\'entendent sans doute trop mal : améliorez la liaison (prise murale, autre circuit, appareils parasites)';
                }
                self::warn('Réseau CPL coupé en deux, plusieurs coordinateurs : ' . implode(', ', array_map($label, array_keys($ccos))) . '. ' . ucfirst($advice));
            }
        } else {
            $state['splitSince'] = 0;
            if (count($ccos) == 1 && $state['splitSaid']) {
                $state['splitSaid'] = false;
                message::add(__CLASS__, 'Réseau CPL : de nouveau un seul coordinateur, ' . $label($state['cco']));
            }
        }
        cache::set('tplinkcpl::roles', json_encode($state), 0);
    }

    private static function warn($text) {
        log::add(__CLASS__, 'warning', $text);
        message::add(__CLASS__, $text);
    }

    /* ------------------------------------------------------------------ */
    /* Automatic watchdog (every minute)                                  */
    /* ------------------------------------------------------------------ */

    public static function cron() {
        if (config::byKey('watchdogEnable', __CLASS__, 0) != 1) {
            return;
        }
        $info = self::deamon_info();
        if ($info['state'] != 'ok') {
            return;
        }
        try {
            self::watchdog(time());
        } catch (Exception $e) {
            log::add(__CLASS__, 'error', 'Surveillance automatique : ' . $e->getMessage());
        }
    }

    /** Monitored adapters offline for at least the configured delay */
    private static function watchdogOffline($now, $delay) {
        $offline = array();
        foreach (self::adapters(true) as $eqLogic) {
            if ($eqLogic->getConfiguration('watchdogIgnore', 0) == 1) {
                continue;
            }
            $cmd = $eqLogic->getCmd('info', 'online');
            if (!is_object($cmd) || $cmd->execCmd() === '' || $cmd->execCmd() == 1) {
                continue;
            }
            $since = strtotime($cmd->getValueDate());
            if ($since !== false && $now - $since >= $delay) {
                $offline[] = $eqLogic;
            }
        }
        return $offline;
    }

    /**
     * One watchdog round. State in cache: step reached for the current outage,
     * time of the last action, actions of the day.
     */
    public static function watchdog($now) {
        $delay = 60 * max(2, intval(config::byKey('watchdogDelay', __CLASS__, 5)));
        $minOffline = max(1, intval(config::byKey('watchdogMinOffline', __CLASS__, 1)));
        $cooldown = 60 * max(5, intval(config::byKey('watchdogCooldown', __CLASS__, 30)));
        $maxPerDay = max(1, intval(config::byKey('watchdogMaxPerDay', __CLASS__, 4)));
        $mode = config::byKey('watchdogAction', __CLASS__, 'cco');

        $state = json_decode(cache::byKey('tplinkcpl::watchdog')->getValue(''), true);
        if (!is_array($state)) {
            $state = array('step' => 0, 'last' => 0, 'day' => '', 'count' => 0);
        }
        if ($state['day'] != date('Y-m-d', $now)) {
            $state['day'] = date('Y-m-d', $now);
            $state['count'] = 0;
        }

        $offline = self::watchdogOffline($now, $delay);
        if (count($offline) < $minOffline) {
            if ($state['step'] != 0) { // also after the daily limit (-1)
                log::add(__CLASS__, 'info', 'Surveillance automatique : réseau rétabli');
                message::add(__CLASS__, __('Surveillance automatique : réseau CPL rétabli', __FILE__));
            }
            $state['step'] = 0;
            cache::set('tplinkcpl::watchdog', json_encode($state), 0);
            return 'ok';
        }
        if ($now - $state['last'] < $cooldown) {
            return 'cooldown';
        }
        if ($state['count'] >= $maxPerDay) {
            if ($state['step'] >= 0) { // say it once
                $state['step'] = -1;
                message::add(__CLASS__, __('Surveillance automatique : nombre maximal d\'actions du jour atteint, plus aucun redémarrage automatique avant demain', __FILE__));
                cache::set('tplinkcpl::watchdog', json_encode($state), 0);
            }
            return 'limit';
        }

        $names = implode(', ', array_map(function ($e) { return $e->getName(); }, $offline));
        $plugs = array();
        foreach ($offline as $eqLogic) {
            if ($eqLogic->getConfiguration('plugOff') != '' && $eqLogic->getConfiguration('plugOn') != '') {
                $plugs[] = $eqLogic;
            }
        }
        // 1st action of an outage: reboot through the CPL network; if it did not help: power cut (when a plug is set)
        if ($state['step'] >= 1 && count($plugs) > 0) {
            $done = 'coupure de l\'alimentation de ' . implode(', ', array_map(function ($e) { return $e->getName(); }, $plugs));
            $run = function () use ($plugs) {
                foreach ($plugs as $eqLogic) {
                    $eqLogic->powerCycle();
                }
            };
        } else {
            // no single coordinator to reboot (none seen, or a split network): the whole network
            $coordinator = $mode == 'network' ? null : self::coordinator();
            if (is_object($coordinator)) {
                $done = 'redémarrage du coordinateur ' . $coordinator->getName();
                $run = function () use ($coordinator) { $coordinator->deviceAction('reboot'); };
            } else {
                $done = 'redémarrage de tout le réseau CPL, l\'adaptateur local en dernier';
                $run = function () { self::networkAction('reboot_all'); };
            }
        }
        // state saved before acting: a slow action (power cut) must not be started twice
        $state['step'] = max(0, $state['step']) + 1;
        $state['last'] = $now;
        $state['count']++;
        cache::set('tplinkcpl::watchdog', json_encode($state), 0);
        $text = 'Surveillance automatique : ' . $names . ' hors ligne → ' . $done;
        log::add(__CLASS__, 'warning', $text);
        message::add(__CLASS__, $text);
        $run();
        return 'action';
    }

    /** Power cycle through the plug commands chosen on the equipment page */
    public function powerCycle() {
        try {
            $off = cmd::byString($this->getConfiguration('plugOff'));
            $on = cmd::byString($this->getConfiguration('plugOn'));
        } catch (Exception $e) {
            $off = $on = null;
        }
        if (!is_object($off) || !is_object($on)) {
            throw new Exception($this->getHumanName() . ' : ' . __('commandes de la prise introuvables', __FILE__));
        }
        self::noteReboot();
        $off->execCmd();
        sleep(max(5, intval(config::byKey('watchdogPlugOffTime', __CLASS__, 15))));
        $on->execCmd();
    }

    /* ------------------------------------------------------------------ */
    /* Firmware                                                           */
    /* ------------------------------------------------------------------ */

    /** Numeric part of a Qualcomm firmware string ("…-2.10.0.32-…" → [2,10,0,32]) */
    public static function firmwareVersion($firmware) {
        if (!preg_match('/(\d+(?:\.\d+){2,})/', (string) $firmware, $m)) {
            return null;
        }
        return array_map('intval', explode('.', $m[1]));
    }

    /**
     * Hardware version of the label ("Ver: 4.0", "v4.40(EU)") → "4", "4.4": TP-Link writes the
     * same version 4 or 4.0, 4.4 or 4.40. Empty when there is none.
     */
    public static function hwVersion($text) {
        if (!preg_match('/(\d{1,2})(?:\.(\d{1,2}))?/', (string) $text, $m)) {
            return '';
        }
        $minor = isset($m[2]) ? rtrim($m[2], '0') : '';
        return intval($m[1]) . ($minor != '' ? '.' . $minor : '');
    }

    /**
     * Compares the firmwares of adapters of the same model and hardware version (a firmware
     * for V4.40 doesn't fit a V4). An adapter without hardware version is not compared.
     * Returns [eqLogic id => newest firmware of that model] for the adapters that are behind.
     */
    public static function outdatedFirmwares() {
        $byModel = array();
        foreach (self::adapters() as $eqLogic) {
            $model = $eqLogic->getConfiguration('model', 'other');
            $version = self::firmwareVersion($eqLogic->getConfiguration('firmware'));
            $hw = self::hwVersion($eqLogic->getConfiguration('hwVersion'));
            if ($model == 'other' || $version === null || $hw == '') {
                continue;
            }
            $byModel[$model . ' ' . $hw][] = array($eqLogic, $version);
        }
        $outdated = array();
        foreach ($byModel as $list) {
            $newest = null;
            foreach ($list as $item) {
                if ($newest === null || self::compareVersions($item[1], $newest[1]) > 0) {
                    $newest = $item;
                }
            }
            foreach ($list as $item) {
                if (self::compareVersions($item[1], $newest[1]) < 0) {
                    $outdated[$item[0]->getId()] = $newest[0]->getConfiguration('firmware');
                }
            }
        }
        return $outdated;
    }

    private static function compareVersions($a, $b) {
        for ($i = 0; $i < max(count($a), count($b)); $i++) {
            $x = isset($a[$i]) ? $a[$i] : 0;
            $y = isset($b[$i]) ? $b[$i] : 0;
            if ($x != $y) {
                return $x < $y ? -1 : 1;
            }
        }
        return 0;
    }

    /** "4.0" → "v4/", "4.4" or "4.40" → "v4.40/" (names used on the TP-Link site) */
    private static function hwUrlPart($hwVersion) {
        $parts = explode('.', self::hwVersion($hwVersion));
        if ($parts[0] === '') {
            return '';
        }
        return 'v' . $parts[0] . (isset($parts[1]) ? '.' . str_pad($parts[1], 2, '0') : '') . '/';
    }

    /** TP-Link download page of a model; without hardware version the site shows the newest one */
    public static function downloadUrl($model, $hwVersion = '') {
        if (!isset(self::MODELS[$model]) || $model == 'other') {
            return '';
        }
        return 'https://www.tp-link.com/fr/support/download/' . strtolower($model) . '/' . self::hwUrlPart($hwVersion);
    }

    /* ------------------------------------------------------------------ */
    /* Messages from the daemon                                           */
    /* ------------------------------------------------------------------ */

    public static function normalizeMac($mac) {
        $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $mac));
        if (strlen($hex) != 12) {
            return '';
        }
        return implode(':', str_split($hex, 2));
    }

    public static function handleDaemonMessage($message) {
        $type = isset($message['type']) ? $message['type'] : '';
        switch ($type) {
            case 'daemon_ready':
                self::syncDaemon();
                break;
            case 'state':
                self::updateState($message);
                break;
            case 'command_result':
                $text = (string) $message['message'];
                $check = isset($message['cmd']) && strpos($message['cmd'], 'check_dpw') === 0; // a wrong DPW is no failure
                log::add(__CLASS__, $message['ok'] ? 'info' : ($check ? 'warning' : 'error'), $text);
                if ($message['mac'] == '') { // network-wide operation: shown in the Jeedom message centre
                    message::add(__CLASS__, $text);
                    config::save('lastNetworkAction', date('d/m H:i') . ' ' . $text, __CLASS__);
                    break;
                }
                $eqLogic = eqLogic::byLogicalId(self::normalizeMac($message['mac']), __CLASS__);
                if (is_object($eqLogic)) {
                    $eqLogic->checkAndUpdateCmd('last_action', date('d/m H:i') . ' ' . $text);
                    if ($check) { // checkDpw() is waiting for it
                        cache::set('tplinkcpl::dpw::' . $eqLogic->getId(), json_encode(array('result' => $message['result'], 'message' => $text)), 60);
                    }
                }
                break;
        }
    }

    private static function updateState($message) {
        $names = array();
        foreach (self::adapters() as $eqLogic) {
            $names[$eqLogic->getLogicalId()] = $eqLogic->getName();
        }
        $created = false;
        $silent = array(); // adapters that don't answer: their links are only what peers still report
        foreach ($message['devices'] as $device) {
            if (empty($device['online'])) {
                $silent[self::normalizeMac($device['mac'])] = true;
            }
        }
        foreach ($message['devices'] as $device) {
            $mac = self::normalizeMac($device['mac']);
            if ($mac == '') {
                continue;
            }
            $eqLogic = eqLogic::byLogicalId($mac, __CLASS__);
            if (!is_object($eqLogic)) {
                if (empty($device['online']) || config::byKey('autoCreate', __CLASS__, 1) != 1) {
                    continue;
                }
                $eqLogic = self::createFromScan($mac, $device);
                $names[$mac] = $eqLogic->getName();
                $created = true;
            }
            if (!$eqLogic->getIsEnable()) {
                continue;
            }
            $eqLogic->applyState($device, $names, $silent);
        }
        if ($created) {
            self::syncDaemonIfRunning();
        }
        self::saveTopology($message['devices']);
        self::checkRoles($message['devices'], time());
        $mesh = self::mesh();
        if (is_object($mesh) && $mesh->getIsEnable() && $mesh->getIsVisible()) {
            $mesh->refreshWidget(); // open dashboards redraw the map
        }
    }

    /* ------------------------------------------------------------------ */
    /* Network map widget                                                 */
    /* ------------------------------------------------------------------ */

    /** The « network map » equipment, or null */
    public static function mesh() {
        $eqLogic = eqLogic::byLogicalId(self::MESH_ID, __CLASS__);
        return is_object($eqLogic) ? $eqLogic : null;
    }

    public static function createMesh() {
        $eqLogic = self::mesh();
        if (is_object($eqLogic)) {
            return $eqLogic;
        }
        $eqLogic = new tplinkcpl();
        $eqLogic->setEqType_name(__CLASS__);
        $eqLogic->setLogicalId(self::MESH_ID);
        $eqLogic->setName(__('Maillage CPL', __FILE__));
        $eqLogic->setIsEnable(1);
        $eqLogic->setIsVisible(1);
        $eqLogic->setDisplay('width', '600px');
        $eqLogic->setDisplay('height', '460px');
        $eqLogic->save();
        return $eqLogic;
    }

    public function toHtml($_version = 'dashboard') {
        if (!$this->isMesh()) {
            return parent::toHtml($_version);
        }
        $replace = $this->preToHtml($_version);
        if (!is_array($replace)) {
            return $replace;
        }
        $js = 'plugins/tplinkcpl/desktop/js/tplinkcplMap.js';
        $replace['#mapJs#'] = 'core/php/getResource.php?file=' . $js . '&md5=' . md5_file(__DIR__ . '/../../desktop/js/tplinkcplMap.js');
        // base64: the names of adapters and devices can't break out of the HTML attribute
        $replace['#topology#'] = base64_encode(json_encode(self::getTopology()));
        $skin = $this->getConfiguration('skin', 'auto');
        $replace['#skin#'] = isset(self::SKINS[$skin]) ? $skin : 'auto';
        $replace['#clickable#'] = isConnect('admin') ? '1' : '0'; // the equipment pages are for administrators
        $alias = jeedom::versionAlias($_version);
        return $this->postToHtml($_version, template_replace($replace, getTemplate('core', $alias, 'mesh', __CLASS__)));
    }

    /** Keeps the last scan as nodes + links for the network map of the plugin page. */
    private static function saveTopology($devices) {
        $links = array();
        $seen = array();
        foreach ($devices as $device) {
            $mac = self::normalizeMac($device['mac']);
            if ($mac == '') {
                continue;
            }
            $seen[$mac] = $device;
            if (empty($device['online']) || !isset($device['links']) || !is_array($device['links'])) {
                continue;
            }
            foreach ($device['links'] as $link) {
                $peer = self::normalizeMac($link['mac']);
                if ($peer != '') {
                    $links[] = array('from' => $mac, 'to' => $peer, 'tx' => intval($link['tx']), 'rx' => intval($link['rx']));
                }
            }
        }
        $nodes = array();
        foreach (self::adapters() as $eqLogic) {
            $mac = $eqLogic->getLogicalId();
            $device = isset($seen[$mac]) ? $seen[$mac] : array();
            unset($seen[$mac]);
            $nodes[] = array(
                'mac' => $mac,
                'id' => $eqLogic->getId(),
                'name' => $eqLogic->getName(),
                'model' => $eqLogic->getConfiguration('model', 'other'),
                'online' => !empty($device['online']),
                'local' => !empty($device['local']),
                'role' => isset($device['role']) ? $device['role'] : '',
                'clients' => !empty($device['online']) && isset($device['clients']) ? $device['clients'] : array(),
            );
        }
        foreach ($seen as $mac => $device) { // adapters on the network without equipment
            $nodes[] = array(
                'mac' => $mac, 'id' => null, 'name' => strtoupper($mac), 'model' => 'other',
                'online' => !empty($device['online']), 'local' => !empty($device['local']),
                'role' => isset($device['role']) ? $device['role'] : '',
                'clients' => !empty($device['online']) && isset($device['clients']) ? $device['clients'] : array(),
            );
        }
        cache::set('tplinkcpl::topology', json_encode(array('time' => time(), 'nodes' => $nodes, 'links' => $links)), 0);
    }

    public static function getTopology() {
        $topology = json_decode(cache::byKey('tplinkcpl::topology')->getValue(''), true);
        if (!is_array($topology)) {
            $topology = array('time' => null, 'nodes' => array(), 'links' => array());
        }
        // names may have changed since the last scan
        $names = array();
        foreach (self::adapters() as $eqLogic) {
            $names[$eqLogic->getLogicalId()] = $eqLogic;
        }
        foreach ($topology['nodes'] as &$node) {
            if (isset($names[$node['mac']])) {
                $node['name'] = $names[$node['mac']]->getName();
                $node['id'] = $names[$node['mac']]->getId();
                $node['model'] = $names[$node['mac']]->getConfiguration('model', 'other');
            }
        }
        unset($node);
        return $topology;
    }

    private static function createFromScan($mac, $device) {
        $eqLogic = new tplinkcpl();
        $eqLogic->setEqType_name(__CLASS__);
        $eqLogic->setLogicalId($mac);
        $eqLogic->setName('CPL ' . strtoupper(substr(str_replace(':', '', $mac), -6)));
        $eqLogic->setIsEnable(1);
        $eqLogic->setIsVisible(1);
        $eqLogic->setConfiguration('mac', $mac);
        $eqLogic->setConfiguration('model', 'other');
        $eqLogic->save();
        log::add(__CLASS__, 'info', 'Nouvel adaptateur CPL détecté : ' . $mac . ' (' . $eqLogic->getName() . ')');
        return $eqLogic;
    }

    public function applyState($device, $names, $silent = array()) {
        $online = !empty($device['online']);
        $this->checkAndUpdateCmd('online', $online ? 1 : 0);
        $this->checkAndUpdateCmd('local', !empty($device['local']) ? 1 : 0);
        if (isset($device['ip_reachable']) && $device['ip_reachable'] !== null) {
            $this->checkAndUpdateCmd('ip_reachable', $device['ip_reachable'] ? 1 : 0);
        }
        if (!$online) {
            $this->checkAndUpdateCmd('peers', 0);
            $this->checkAndUpdateCmd('rate_tx', 0);
            $this->checkAndUpdateCmd('rate_rx', 0);
            $this->checkAndUpdateCmd('links', __('Hors ligne', __FILE__));
            $this->checkAndUpdateCmd('clients', 0);
            $this->checkAndUpdateCmd('clients_list', '');
            return;
        }
        if (isset($device['last_seen'])) {
            $this->checkAndUpdateCmd('last_seen', date('Y-m-d H:i:s', $device['last_seen']));
        }
        $role = isset($device['role']) ? $device['role'] : '';
        if (!empty($device['local'])) {
            $role .= ($role != '' ? ' · ' : '') . __('local', __FILE__);
        }
        $this->checkAndUpdateCmd('role', $role);

        $links = isset($device['links']) && is_array($device['links']) ? $device['links'] : array();
        $tx = 0;
        $rx = 0;
        $parts = array();
        foreach ($links as $link) {
            $peer = self::normalizeMac($link['mac']);
            $tx += intval($link['tx']);
            $rx += intval($link['rx']);
            $label = isset($names[$peer]) ? $names[$peer] : strtoupper($peer);
            $parts[] = $label . ' ↑' . intval($link['tx']) . ' ↓' . intval($link['rx']) . (isset($silent[$peer]) ? ' (' . __('ne répond pas', __FILE__) . ')' : '');
        }
        $count = count($links);
        $this->checkAndUpdateCmd('peers', $count);
        $this->checkAndUpdateCmd('rate_tx', $count ? round($tx / $count) : 0);
        $this->checkAndUpdateCmd('rate_rx', $count ? round($rx / $count) : 0);
        $this->checkAndUpdateCmd('links', $count ? implode(' | ', $parts) . ' Mb/s' : __('Aucun lien', __FILE__));

        $clients = isset($device['clients']) && is_array($device['clients']) ? $device['clients'] : array();
        $others = array_filter($clients, function ($c) { return empty($c['self']); });
        $this->checkAndUpdateCmd('clients', count($others)); // the adapter's own interface is not counted
        $this->checkAndUpdateCmd('clients_list', implode(' | ', array_map(array(__CLASS__, 'clientLabel'), $clients)));

        $changed = false;
        foreach (array('firmware', 'chip', 'nid', 'tei') as $key) {
            if (isset($device[$key]) && $device[$key] !== '' && $this->getConfiguration($key) != $device[$key]) {
                $this->setConfiguration($key, $device[$key]);
                $changed = true;
            }
        }
        // Model: never overrides a model chosen by hand
        $detected = self::detectedType($device);
        if ($detected != '' && $this->getConfiguration('detectedType') != $detected) {
            $this->setConfiguration('detectedType', $detected);
            $changed = true;
        }
        $model = isset($device['model']) ? $device['model'] : '';
        if ($model != '' && isset(self::MODELS[$model]) && $this->getConfiguration('model', 'other') == 'other') {
            $this->setConfiguration('model', $model);
            log::add(__CLASS__, 'info', $this->getHumanName() . ' : modèle détecté ' . $model);
            $changed = true;
        }
        // Hardware version read on the web interface: never overrides the one typed by the user
        if (!empty($device['hw']) && trim($this->getConfiguration('hwVersion')) == '') {
            $this->setConfiguration('hwVersion', $device['hw']);
            $changed = true;
        }
        // An adapter with its own IP (TL-WPA8631P): fill the IP field once
        if (!empty($device['own_ip']) && trim($this->getConfiguration('host')) == '') {
            $this->setConfiguration('host', $device['own_ip']);
            $changed = true;
            $hostFilled = true;
        }
        if ($changed) {
            $this->save(true);
        }
        if (!empty($hostFilled)) {
            self::syncDaemonIfRunning(); // the daemon now pings this IP too
        }
    }

    /** What the scan tells about the kind of adapter, for display */
    public static function detectedType($device) {
        if (!empty($device['model'])) {
            return $device['model'];
        }
        if (!empty($device['own_mac'])) {
            return __('CPL avec interface réseau (Wi-Fi, ex. TL-WPA8631P)', __FILE__);
        }
        if (!empty($device['qca']) && !empty($device['online'])) {
            return __('CPL simple sans adresse IP (ex. TL-PA8015P, TL-PA8010P)', __FILE__);
        }
        return '';
    }

    /** "pc-bureau (192.168.1.20)", "192.168.1.20" or the MAC when nothing better is known */
    public static function clientLabel($client) {
        $ip = isset($client['ip']) ? $client['ip'] : '';
        $name = isset($client['name']) ? preg_replace('/\.(home|lan|local|localdomain)$/i', '', $client['name']) : '';
        if (!empty($client['self'])) {
            return __('interface de l\'adaptateur', __FILE__) . ($ip != '' ? ' (' . $ip . ')' : '');
        }
        if ($name != '' && $ip != '') {
            return $name . ' (' . $ip . ')';
        }
        if ($ip != '') {
            return $ip;
        }
        return strtoupper($client['mac']);
    }

    /** Devices behind this adapter at the last scan: [{mac, ip, name}] */
    public function getClients() {
        foreach (self::getTopology()['nodes'] as $node) {
            if ($node['mac'] == $this->getLogicalId()) {
                return isset($node['clients']) ? $node['clients'] : array();
            }
        }
        return array();
    }

    /* ------------------------------------------------------------------ */
    /* Equipment lifecycle                                                */
    /* ------------------------------------------------------------------ */

    public function preSave() {
        if ($this->isMesh()) {
            foreach (array('width' => array(200, 4000), 'height' => array(150, 3000)) as $key => $limits) {
                $size = intval($this->getDisplay($key));
                if ($size > 0) { // empty or "auto": left to Jeedom
                    $this->setDisplay($key, max($limits[0], min($limits[1], $size)) . 'px');
                }
            }
            return; // no MAC nor address
        }
        $mac = self::normalizeMac($this->getConfiguration('mac', $this->getLogicalId()));
        if ($mac == '') {
            throw new Exception(__('Adresse MAC de l\'adaptateur invalide (format AA:BB:CC:DD:EE:FF)', __FILE__));
        }
        $other = eqLogic::byLogicalId($mac, __CLASS__);
        if (is_object($other) && $other->getId() != $this->getId()) {
            throw new Exception(__('Un équipement existe déjà pour cette adresse MAC : ', __FILE__) . $other->getHumanName());
        }
        $this->setConfiguration('mac', $mac);
        $this->setLogicalId($mac);
        $host = trim($this->getConfiguration('host'));
        if ($host != '' && !filter_var($host, FILTER_VALIDATE_IP) && !preg_match('/^[a-zA-Z0-9.-]+$/', $host)) {
            throw new Exception(__('Adresse IP ou nom d\'hôte invalide', __FILE__));
        }
        $this->setConfiguration('host', $host);
        $hw = trim($this->getConfiguration('hwVersion'));
        if ($hw != '') {
            if (!preg_match('/^(?:ver(?:sion)?|v)?[\s.:]*(\d{1,2}(?:\.\d{1,2})?)\s*(?:\([A-Z]+\))?$/i', $hw, $m)) {
                throw new Exception(__('Version matérielle invalide : recopiez celle de l\'étiquette, par exemple 4.0', __FILE__));
            }
            $hw = strpos($m[1], '.') === false ? $m[1] . '.0' : $m[1];
        }
        $this->setConfiguration('hwVersion', $hw);
    }

    public function postSave() {
        $this->createCommands();
        self::syncDaemonIfRunning();
    }

    public function postRemove() {
        self::syncDaemonIfRunning();
    }

    private function commandDefinitions() {
        if ($this->isMesh()) {
            return array(array('refresh', 'Rafraîchir', 'action', 'other'));
        }
        return array(
            // Information
            array('online', 'Connecté', 'info', 'binary', array('generic' => 'PRESENCE')),
            array('ip_reachable', 'IP joignable', 'info', 'binary', array('visible' => 0)),
            array('local', 'Adaptateur local', 'info', 'binary', array('visible' => 0)),
            array('role', 'Rôle', 'info', 'string'),
            array('peers', 'Nombre de liens', 'info', 'numeric', array('visible' => 0)),
            array('rate_tx', 'Débit émission moyen', 'info', 'numeric', array('unite' => 'Mb/s', 'min' => 0, 'max' => 2000, 'historized' => 1)),
            array('rate_rx', 'Débit réception moyen', 'info', 'numeric', array('unite' => 'Mb/s', 'min' => 0, 'max' => 2000, 'historized' => 1)),
            array('links', 'Liens CPL', 'info', 'string'),
            array('clients', 'Appareils connectés', 'info', 'numeric', array('historized' => 1)),
            array('clients_list', 'Liste des appareils', 'info', 'string', array('visible' => 0)),
            array('last_seen', 'Vu pour la dernière fois', 'info', 'string', array('visible' => 0)),
            array('last_action', 'Dernière action', 'info', 'string', array('visible' => 0)),
            // Actions
            array('refresh', 'Rafraîchir', 'action', 'other'),
            array('reboot', 'Redémarrer', 'action', 'other'),
            array('pair_join', 'Appairer (bouton Pair)', 'action', 'other', array('visible' => 0)),
            array('pair_leave', 'Quitter le réseau CPL', 'action', 'other', array('visible' => 0)),
            array('factory_reset', 'Réinitialisation usine', 'action', 'other', array('visible' => 0)),
        );
    }

    public function createCommands() {
        $order = 0;
        foreach ($this->commandDefinitions() as $def) {
            list($logicalId, $name, $type, $subType) = $def;
            $opt = isset($def[4]) ? $def[4] : array();
            $cmd = $this->getCmd($type, $logicalId);
            if (is_object($cmd)) {
                $order++;
                continue;
            }
            $cmd = new tplinkcplCmd();
            $cmd->setEqLogic_id($this->getId());
            $cmd->setLogicalId($logicalId);
            $cmd->setName(__($name, __FILE__));
            $cmd->setType($type);
            $cmd->setSubType($subType);
            $cmd->setOrder($order++);
            $cmd->setIsVisible(isset($opt['visible']) ? $opt['visible'] : 1);
            if ($type == 'info') {
                $cmd->setIsHistorized(isset($opt['historized']) ? $opt['historized'] : 0);
            }
            if (isset($opt['generic'])) {
                $cmd->setGeneric_type($opt['generic']);
            }
            if (isset($opt['unite'])) {
                $cmd->setUnite($opt['unite']);
            }
            if (isset($opt['min'])) {
                $cmd->setConfiguration('minValue', $opt['min']);
                $cmd->setConfiguration('maxValue', $opt['max']);
            }
            if ($logicalId == 'factory_reset' || $logicalId == 'pair_leave') {
                $cmd->setConfiguration('actionConfirm', 1);
            }
            $cmd->save();
        }
    }

    /**
     * Compares a DPW (typed, maybe not saved yet) with the one of the adapter; changes nothing.
     * Returns array(result => match|mismatch|unknown, message).
     */
    public function checkDpw($dpw, $timeout = 25) {
        if ($this->isMesh() || trim((string) $dpw) == '') {
            throw new Exception(__('Saisissez d\'abord le mot de passe de l\'appareil (DPW)', __FILE__));
        }
        $key = 'tplinkcpl::dpw::' . $this->getId();
        cache::set($key, '', 60);
        self::sendToDaemon(array('action' => 'command', 'mac' => $this->getLogicalId(), 'cmd' => 'check_dpw', 'value' => trim($dpw)));
        $end = microtime(true) + $timeout;
        do {
            $answer = json_decode((string) cache::byKey($key)->getValue(''), true);
            if (is_array($answer)) {
                return $answer;
            }
            usleep(300000);
        } while (microtime(true) < $end);
        return array('result' => 'unknown', 'message' => __('Pas de réponse du démon : réessayez, ou consultez le log', __FILE__));
    }

    /** Sends an action to this adapter through the daemon. */
    public function deviceAction($action, $value = null) {
        $allowed = array('refresh', 'reboot', 'factory_reset', 'pair_join', 'pair_leave', 'set_nmk');
        if (!in_array($action, $allowed)) {
            throw new Exception(__('Action inconnue : ', __FILE__) . $action);
        }
        if ($this->isMesh()) {
            if ($action != 'refresh') {
                throw new Exception(__('Action inconnue : ', __FILE__) . $action);
            }
            self::sendToDaemon(array('action' => 'scan'));
            return;
        }
        log::add(__CLASS__, 'info', $this->getHumanName() . ' : ' . $action);
        self::sendToDaemon(array(
            'action' => 'command',
            'mac' => $this->getLogicalId(),
            'cmd' => $action,
            'value' => $value,
        ));
        if (!in_array($action, array('refresh', 'set_nmk'))) {
            self::noteReboot();
        }
    }
}

class tplinkcplCmd extends cmd {

    public function dontRemoveCmd() {
        return true;
    }

    public function execute($_options = array()) {
        if ($this->getType() != 'action') {
            return;
        }
        $this->getEqLogic()->deviceAction($this->getLogicalId());
    }
}
