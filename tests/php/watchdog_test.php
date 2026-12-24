<?php
/* Tests of the watchdog and firmware comparison, outside Jeedom (core classes are stubbed).
 * Run: php tests/php/watchdog_test.php
 */

define('TPLINKCPL_TEST', true);

/* ---- minimal Jeedom stubs ---- */
function __($s, $f = '') { return $s; }
class log { static $lines = array(); static function add($p, $l, $m) { self::$lines[] = "$l $m"; } }
class message { static $list = array(); static function add($p, $m) { self::$list[] = $m; } static function removeAll() {} }
class config {
    static $values = array();
    static function byKey($k, $p = 'core', $d = '') { return isset(self::$values[$k]) ? self::$values[$k] : $d; }
    static function save($k, $v, $p = 'core') { self::$values[$k] = $v; }
}
class cacheValue { public $v; function __construct($v) { $this->v = $v; } function getValue($d = '') { return $this->v === null ? $d : $this->v; } }
class cache {
    static $values = array();
    static function byKey($k) { return new cacheValue(isset(self::$values[$k]) ? self::$values[$k] : null); }
    static function set($k, $v, $t = 0) { self::$values[$k] = $v; }
}
class cmd {
    static $all = array();
    public $value; public $valueDate; public $executed = 0;
    function __construct($value = '', $date = '') { $this->value = $value; $this->valueDate = $date; }
    function execCmd() { $this->executed++; return $this->value; }
    function getValueDate() { return $this->valueDate; }
    static function byString($s) { return isset(self::$all[$s]) ? self::$all[$s] : null; }
}
class eqLogic {
    static $list = array();
    public $id; public $name; public $conf = array(); public $cmds = array(); public $enable = 1;
    static function byType($t, $onlyEnable = false) {
        return array_values(array_filter(self::$list, function ($e) use ($onlyEnable) { return !$onlyEnable || $e->enable; }));
    }
    function getId() { return $this->id; }
    function getName() { return $this->name; }
    function getLogicalId() { return 'mac' . $this->id; }
    function getHumanName() { return '[' . $this->name . ']'; }
    function getConfiguration($k, $d = '') { return isset($this->conf[$k]) ? $this->conf[$k] : $d; }
    function getCmd($type, $id) { return isset($this->cmds[$id]) ? $this->cmds[$id] : null; }
}
/* the class file requires the Jeedom core: point it to an empty file */
$core = sys_get_temp_dir() . '/tplinkcpl_core_stub.php';
file_put_contents($core, '<?php');
$src = file_get_contents(__DIR__ . '/../../core/class/tplinkcpl.class.php');
$src = str_replace("require_once __DIR__ . '/../../../../core/php/core.inc.php';", "require_once '" . addslashes($core) . "';", $src);
$tmp = sys_get_temp_dir() . '/tplinkcpl_class_test.php';
file_put_contents($tmp, $src);
require $tmp;

/* daemon calls are recorded instead of sent */
$sent = array();

function adapter($id, $name, $online, $since, $local = false, $conf = array()) {
    $e = new tplinkcpl();
    $e->id = $id;
    $e->name = $name;
    $e->conf = $conf;
    $e->cmds = array('online' => new cmd($online ? 1 : 0, date('Y-m-d H:i:s', $since)), 'local' => new cmd($local ? 1 : 0));
    return $e;
}

$failures = 0;
function check($cond, $label) {
    global $failures;
    echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$cond) $failures++;
}

/* ---- firmware comparison ---- */
check(tplinkcpl::firmwareVersion('MAC-QCA7500-2.10.0.32-01-20200101-CS') == array(2, 10, 0, 32), 'version extraite');
check(tplinkcpl::firmwareVersion('inconnu') === null, 'pas de version');
$a = adapter(1, 'A', true, 0, false, array('model' => 'TL-PA8015P', 'firmware' => 'MAC-QCA7500-2.8.0.30-01-CS'));
$b = adapter(2, 'B', true, 0, false, array('model' => 'TL-PA8015P', 'firmware' => 'MAC-QCA7500-2.10.0.32-01-CS'));
$c = adapter(3, 'C', true, 0, false, array('model' => 'TL-WPA8631P', 'firmware' => 'MAC-QCA7500-2.1.0.0-01-CS'));
eqLogic::$list = array($a, $b, $c);
$out = tplinkcpl::outdatedFirmwares();
check(array_keys($out) == array(1) && $out[1] == 'MAC-QCA7500-2.10.0.32-01-CS', 'A signalé plus ancien que B (2.8 < 2.10), C seul de son modèle');
check(tplinkcpl::downloadUrl('TL-WPA8631P') == 'https://www.tp-link.com/fr/support/download/tl-wpa8631p/', 'lien de téléchargement');
check(tplinkcpl::downloadUrl('other') == '', 'pas de lien pour « autre »');

/* ---- watchdog ---- */
tplinkcpl::$testSender = function ($params) { global $sent; $sent[] = $params; };
$now = strtotime('2026-12-21 10:00:00');
function reset_all($conf) {
    global $sent;
    $sent = array();
    config::$values = $conf;
    cache::$values = array();
    message::$list = array();
}

$local = adapter(10, 'Meuble', true, $now - 3600, true);
$fontaine = adapter(11, 'Fontaine', false, $now - 10 * 60);
$portail = adapter(12, 'Portail', false, $now - 60);           // offline for 1 min only
$grenier = adapter(13, 'Grenier', true, $now - 3600);
eqLogic::$list = array($local, $fontaine, $portail, $grenier);

reset_all(array('watchdogDelay' => 5, 'watchdogMinOffline' => 1, 'watchdogCooldown' => 30, 'watchdogMaxPerDay' => 2));
check(tplinkcpl::watchdog($now) == 'action', '1 CPL hors ligne depuis 10 min : action');
check(count($sent) == 1 && $sent[0]['action'] == 'command' && $sent[0]['cmd'] == 'reboot', 'action = redémarrage...');
check(strpos(message::$list[0], 'Fontaine') !== false && strpos(message::$list[0], 'Portail') === false, '...pour Fontaine seulement (Portail < 5 min)');
check(tplinkcpl::watchdog($now + 60) == 'cooldown', 'pas de nouvelle action pendant le délai');

reset_all(array('watchdogDelay' => 5, 'watchdogMinOffline' => 2));
check(tplinkcpl::watchdog($now) == 'ok' && count($sent) == 0, 'seuil 2 CPL : rien avec 1 seul');

reset_all(array('watchdogDelay' => 5, 'watchdogAction' => 'network'));
tplinkcpl::watchdog($now);
check($sent[0]['action'] == 'network' && $sent[0]['cmd'] == 'reboot_all', 'mode réseau : reboot_all');

/* escalation to the plug, then daily limit */
$off = new cmd(); $on = new cmd();
cmd::$all = array('#[Jardin][Prise][Off]#' => $off, '#[Jardin][Prise][On]#' => $on);
$fontaine->conf = array('plugOff' => '#[Jardin][Prise][Off]#', 'plugOn' => '#[Jardin][Prise][On]#');
reset_all(array('watchdogDelay' => 5, 'watchdogCooldown' => 30, 'watchdogMaxPerDay' => 2, 'watchdogPlugOffTime' => 0));
tplinkcpl::watchdog($now);
check($off->executed == 0, '1re tentative : redémarrage, pas la prise');
$t0 = microtime(true);
tplinkcpl::watchdog($now + 31 * 60);
check($off->executed == 1 && $on->executed == 1, '2e tentative : coupure puis rallumage de la prise');
check(tplinkcpl::watchdog($now + 62 * 60) == 'limit' && count(message::$list) == 3, 'limite du jour atteinte, prévenu une fois');
check(tplinkcpl::watchdog($now + 93 * 60) == 'limit' && count(message::$list) == 3, '...et pas de nouveau message');

/* recovery resets the outage */
$fontaine->cmds['online'] = new cmd(1, date('Y-m-d H:i:s', $now));
$portail->cmds['online'] = new cmd(1, date('Y-m-d H:i:s', $now));
$fontaine->conf = array();
check(tplinkcpl::watchdog($now + 100 * 60) == 'ok' && strpos(end(message::$list), 'rétabli') !== false, 'réseau rétabli : message');

/* excluded adapter */
$fontaine->cmds['online'] = new cmd(0, date('Y-m-d H:i:s', $now - 3600));
$fontaine->conf = array('watchdogIgnore' => 1);
reset_all(array('watchdogDelay' => 5));
check(tplinkcpl::watchdog($now) == 'ok', 'adaptateur « Ne pas surveiller » ignoré');

/* network password: DPW required on online remotes */
reset_all(array());
$fontaine->conf = array();
try {
    tplinkcpl::networkAction('set_nmk_all', 'Nouveau');
    check(false, 'CPL hors ligne : changement refusé');
} catch (Exception $e) {
    check(strpos($e->getMessage(), 'Fontaine') !== false && strpos($e->getMessage(), 'Grenier') === false && count($sent) == 0, 'CPL hors ligne : changement refusé (Fontaine)');
}
tplinkcpl::networkAction('reboot_all');
check(count($sent) == 1, 'redémarrage du réseau permis malgré un CPL hors ligne');
$sent = array();
$fontaine->conf = array('watchdogIgnore' => 1); // left aside on purpose: no longer blocks
try {
    tplinkcpl::networkAction('set_nmk_all', 'Nouveau');
    check(false, 'DPW manquant refusé');
} catch (Exception $e) {
    check(strpos($e->getMessage(), 'Grenier') !== false && strpos($e->getMessage(), 'Meuble') === false && count($sent) == 0, 'DPW manquant refusé (Grenier ; le local n\'en a pas besoin)');
}
$grenier->conf = array('dpw' => 'ABCD-EFGH-IJKL-MNOP');
$portail->conf = array('dpw' => 'ABCD-EFGH-IJKL-MNOP');
tplinkcpl::networkAction('set_nmk_all', 'Nouveau');
check($sent[0]['cmd'] == 'set_nmk_all' && $sent[0]['value'] == 'Nouveau', 'mot de passe réseau envoyé au démon');

echo $failures ? "\n$failures échec(s)\n" : "\nTous les tests passent\n";
exit($failures ? 1 : 0);
