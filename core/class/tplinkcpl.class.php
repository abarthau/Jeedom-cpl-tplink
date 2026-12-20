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

    public static function sendToDaemon($params) {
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
        foreach (eqLogic::byType(__CLASS__) as $eqLogic) {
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
                $eqLogic = eqLogic::byLogicalId(self::normalizeMac($message['mac']), __CLASS__);
                $text = (string) $message['message'];
                log::add(__CLASS__, $message['ok'] ? 'info' : 'error', $text);
                if (is_object($eqLogic)) {
                    $eqLogic->checkAndUpdateCmd('last_action', date('d/m H:i') . ' ' . $text);
                }
                break;
        }
    }

    private static function updateState($message) {
        $names = array();
        foreach (eqLogic::byType(__CLASS__) as $eqLogic) {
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
        foreach (eqLogic::byType(__CLASS__) as $eqLogic) {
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
        foreach (eqLogic::byType(__CLASS__) as $eqLogic) {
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
    }

    public function postSave() {
        $this->createCommands();
        self::syncDaemonIfRunning();
    }

    public function postRemove() {
        self::syncDaemonIfRunning();
    }

    private function commandDefinitions() {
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

    /** Sends an action to this adapter through the daemon. */
    public function deviceAction($action, $value = null) {
        $allowed = array('refresh', 'reboot', 'factory_reset', 'pair_join', 'pair_leave', 'set_nmk');
        if (!in_array($action, $allowed)) {
            throw new Exception(__('Action inconnue : ', __FILE__) . $action);
        }
        log::add(__CLASS__, 'info', $this->getHumanName() . ' : ' . $action);
        self::sendToDaemon(array(
            'action' => 'command',
            'mac' => $this->getLogicalId(),
            'cmd' => $action,
            'value' => $value,
        ));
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
