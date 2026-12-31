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
    public $logicalId = null; public $display = array(); public $saved = 0; public $refreshed = 0; public $visible = 1;
    static function byLogicalId($id, $t) { foreach (self::$list as $e) { if ($e->getLogicalId() == $id) return $e; } return null; }
    function getLogicalId() { return $this->logicalId === null ? sprintf('00:00:00:00:00:%02x', $this->id) : $this->logicalId; }
    function setLogicalId($v) { $this->logicalId = $v; }
    function setEqType_name($v) {} function setName($v) { $this->name = $v; }
    function setIsEnable($v) { $this->enable = $v; } function getIsEnable() { return $this->enable; }
    function setIsVisible($v) { $this->visible = $v; } function getIsVisible() { return $this->visible; }
    function getDisplay($k, $d = '') { return isset($this->display[$k]) ? $this->display[$k] : $d; }
    function setDisplay($k, $v) { $this->display[$k] = $v; }
    function save() { $this->preSave(); $this->saved++; if (!$this->id) { $this->id = 99; self::$list[] = $this; } }
    function setConfiguration($k, $v) { $this->conf[$k] = $v; }
    function refreshWidget() { $this->refreshed++; }
    function checkAndUpdateCmd($k, $v) { $this->cmds[$k] = new cmd($v, date('Y-m-d H:i:s')); }
    function preToHtml($v) { return array('#id#' => $this->id, '#uid#' => 'uid1', '#name_display#' => $this->name, '#refresh_id#' => '5', '#width#' => '600px', '#height#' => '460px'); }
    function postToHtml($v, $html) { return $html; }
    function toHtml($v = 'dashboard') { return 'standard'; }
    function getHumanName() { return '[' . $this->name . ']'; }
    function getConfiguration($k, $d = '') { return isset($this->conf[$k]) ? $this->conf[$k] : $d; }
    function getCmd($type, $id) { return isset($this->cmds[$id]) ? $this->cmds[$id] : null; }
}
class jeedom { static function versionAlias($v) { return $v; } }
function isConnect($r = '') { return true; }
function getTemplate($f, $v, $n, $p) { return file_get_contents(__DIR__ . "/../../core/template/$v/$n.html"); }
function template_replace($a, $s) { return str_replace(array_keys($a), array_values($a), $s); }
/* the class file requires the Jeedom core: point it to an empty file */
$core = sys_get_temp_dir() . '/tplinkcpl_core_stub.php';
file_put_contents($core, '<?php');
$src = file_get_contents(__DIR__ . '/../../core/class/tplinkcpl.class.php');
$src = str_replace('md5_file(__DIR__', 'strval(__DIR__', $src); // runs from the temp folder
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
    $e->cmds = array('online' => new cmd($online ? 1 : 0, date('Y-m-d H:i:s', $since)), 'local' => new cmd($local ? 1 : 0), 'role' => new cmd($local ? 'CCo · local' : 'STA'));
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
$a = adapter(1, 'A', true, 0, false, array('model' => 'TL-PA8015P', 'hwVersion' => '4.0', 'firmware' => 'MAC-QCA7500-2.8.0.30-01-CS'));
$b = adapter(2, 'B', true, 0, false, array('model' => 'TL-PA8015P', 'hwVersion' => '4', 'firmware' => 'MAC-QCA7500-2.10.0.32-01-CS'));
$c = adapter(3, 'C', true, 0, false, array('model' => 'TL-WPA8631P', 'firmware' => 'MAC-QCA7500-2.1.0.0-01-CS'));
eqLogic::$list = array($a, $b, $c);
$out = tplinkcpl::outdatedFirmwares();
check(array_keys($out) == array(1) && $out[1] == 'MAC-QCA7500-2.10.0.32-01-CS', 'A signalé plus ancien que B (2.8 < 2.10), C seul de son modèle');
$b->conf['hwVersion'] = '4.40';
check(tplinkcpl::outdatedFirmwares() == array(), 'V4.0 et V4.40 : pas de comparaison');
$a->conf['hwVersion'] = '4.4';
check(array_keys(tplinkcpl::outdatedFirmwares()) == array(1), '4.4 et 4.40 : même version matérielle');
$a->conf['hwVersion'] = '';
check(tplinkcpl::outdatedFirmwares() == array(), 'version matérielle inconnue : pas de comparaison');
$dl = 'https://www.tp-link.com/fr/support/download/tl-wpa8631p/';
check(tplinkcpl::downloadUrl('TL-WPA8631P', '4.0') == $dl . 'v4/' && tplinkcpl::downloadUrl('TL-WPA8631P', '4.4') == $dl . 'v4.40/' && tplinkcpl::downloadUrl('TL-WPA8631P', '10.0') == $dl . 'v10/', 'lien vers la bonne version matérielle');
foreach (array('Ver: 4.0' => '4.0', 'V4' => '4.0', '4.40(EU)' => '4.40', '' => '') as $typed => $kept) {
    $a->conf['hwVersion'] = $typed;
    $a->conf['mac'] = '00:00:00:00:00:01';
    $a->preSave();
    check($a->conf['hwVersion'] === $kept, "version matérielle « $typed » → « $kept »");
}
$a->conf['hwVersion'] = 'abc';
try { $a->preSave(); check(false, 'version matérielle illisible refusée'); } catch (Exception $e) { check(true, 'version matérielle illisible refusée'); }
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
check(count($sent) == 1 && $sent[0]['action'] == 'command' && $sent[0]['cmd'] == 'reboot' && $sent[0]['mac'] == $local->getLogicalId(), 'action = redémarrage du coordinateur (ici le local)...');
check(strpos(message::$list[0], 'Fontaine') !== false && strpos(message::$list[0], 'Portail') === false, '...pour Fontaine seulement (Portail < 5 min)');
check(tplinkcpl::watchdog($now + 60) == 'cooldown', 'pas de nouvelle action pendant le délai');

reset_all(array('watchdogDelay' => 5, 'watchdogMinOffline' => 2));
check(tplinkcpl::watchdog($now) == 'ok' && count($sent) == 0, 'seuil 2 CPL : rien avec 1 seul');

reset_all(array('watchdogDelay' => 5, 'watchdogAction' => 'network'));
tplinkcpl::watchdog($now);
check($sent[0]['action'] == 'network' && $sent[0]['cmd'] == 'reboot_all', 'mode réseau : reboot_all');

/* the coordinator is not always the adapter wired to Jeedom */
$local->cmds['role'] = new cmd('STA · local');
$grenier->cmds['role'] = new cmd('CCo');
$fontaine->cmds['role'] = new cmd('CCo'); // offline: last known role, must not count
reset_all(array('watchdogDelay' => 5));
tplinkcpl::watchdog($now);
check(count($sent) == 1 && $sent[0]['cmd'] == 'reboot' && $sent[0]['mac'] == $grenier->getLogicalId(), 'coordinateur distant : c\'est lui qui redémarre');
$local->cmds['role'] = new cmd('CCo · local');
reset_all(array('watchdogDelay' => 5));
tplinkcpl::watchdog($now);
check($sent[0]['cmd'] == 'reboot_all', 'deux coordinateurs en ligne : tout le réseau');
$local->cmds['role'] = new cmd('STA · local');
$grenier->cmds['role'] = new cmd('STA');
reset_all(array('watchdogDelay' => 5));
tplinkcpl::watchdog($now);
check($sent[0]['cmd'] == 'reboot_all', 'coordinateur introuvable : tout le réseau');
$local->cmds['role'] = new cmd('CCo · local');
$fontaine->cmds['role'] = new cmd('STA');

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

/* ---- coordinator role ---- */
function dev($id, $role, $nid = 'n1', $missed = 0) {
    return array('mac' => sprintf('00:00:00:00:00:%02x', $id), 'online' => true, 'missed' => $missed, 'role' => $role, 'nid' => $nid);
}
$one = array(dev(10, 'CCo'), dev(13, 'STA'));
$other = array(dev(10, 'STA'), dev(13, 'CCo'));
reset_all(array());
tplinkcpl::checkRoles($one, $now);
tplinkcpl::checkRoles($other, $now + 60);
tplinkcpl::checkRoles($one, $now + 120);
check(count(message::$list) == 0, 'deux changements de rôle : pas de message');
tplinkcpl::checkRoles($other, $now + 180);
check(count(message::$list) == 1 && strpos(message::$list[0], '3 fois') !== false && strpos(message::$list[0], 'Grenier') !== false, '3 changements en 24 h : prévenu');
tplinkcpl::checkRoles($one, $now + 240);
check(count(message::$list) == 1, '...une seule fois par jour');

reset_all(array());
cache::set('tplinkcpl::lastReboot', $now);
for ($i = 0; $i < 6; $i++) tplinkcpl::checkRoles($i % 2 ? $one : $other, $now + 60 * $i);
check(count(message::$list) == 0, 'changements après un redémarrage demandé : ignorés');

$two = array(dev(10, 'CCo', 'n1'), dev(13, 'CCo', 'n2'));
reset_all(array());
tplinkcpl::checkRoles($two, $now);
tplinkcpl::checkRoles($two, $now + 240);
check(count(message::$list) == 0, 'deux coordinateurs depuis moins de 5 min : rien');
tplinkcpl::checkRoles($two, $now + 300);
tplinkcpl::checkRoles($two, $now + 360);
check(count(message::$list) == 1 && strpos(message::$list[0], 'Meuble, Grenier') !== false && strpos(message::$list[0], 'mot de passe') !== false, 'deux coordinateurs, NID différents : prévenu une fois');
tplinkcpl::checkRoles($one, $now + 420);
check(count(message::$list) == 2 && strpos(message::$list[1], 'un seul coordinateur') !== false, 'retour à un seul coordinateur : message');
$two = array(dev(10, 'CCo'), dev(13, 'CCo'));
reset_all(array());
tplinkcpl::checkRoles($two, $now); tplinkcpl::checkRoles($two, $now + 300);
check(strpos(message::$list[0], 'améliorez la liaison') !== false, 'deux coordinateurs, même NID : conseil sur la liaison');
$stale = array(dev(10, 'CCo'), dev(13, 'CCo', 'n1', 1));
reset_all(array());
tplinkcpl::checkRoles($stale, $now); tplinkcpl::checkRoles($stale, $now + 300);
check(count(message::$list) == 0, 'rôle d\'un CPL qui n\'a pas répondu : ignoré');
reset_all(array('roleAlert' => 0));
tplinkcpl::checkRoles($two, $now); tplinkcpl::checkRoles($two, $now + 300);
check(count(message::$list) == 0, 'alerte désactivée : rien');

/* ---- network map widget ---- */
reset_all(array());
$count = count(tplinkcpl::adapters());
$mesh = tplinkcpl::createMesh();
check($mesh->saved == 1 && tplinkcpl::createMesh() === $mesh, 'équipement de la carte créé sans MAC, une seule fois');
check(count(tplinkcpl::adapters()) == $count, 'la carte n\'est pas comptée comme un adaptateur');
$grenier->name = 'Grenier "est" <b>#id#';
tplinkcpl::handleDaemonMessage(array('type' => 'state', 'devices' => $one));
check($mesh->refreshed == 1, 'widget rafraîchi à chaque scan');
foreach (array('dashboard', 'mobile') as $version) {
    $html = $mesh->toHtml($version);
    preg_match('/data-topology="([^"]*)"/', $html, $m);
    $topology = json_decode(base64_decode($m[1]), true);
    $names = array_column($topology['nodes'], 'name');
    check(in_array($grenier->name, $names) && !in_array('Maillage CPL', $names) && strpos($html, '<b>') === false && strpos($html, '#mapJs#') === false, "widget $version : topologie intacte, sans la carte elle-même");
}
check($local->toHtml() == 'standard', 'les adaptateurs gardent le widget standard');
$sent = array();
$mesh->deviceAction('refresh');
check($sent[0]['action'] == 'scan', 'rafraîchir la carte : lance un scan');
try { $mesh->deviceAction('reboot'); check(false, 'carte : redémarrage refusé'); } catch (Exception $e) { check(true, 'carte : redémarrage refusé'); }

/* size */
$mesh->display = array('width' => '1200', 'height' => '90');
$mesh->preSave();
check($mesh->display == array('width' => '1200px', 'height' => '150px'), 'taille du widget : en pixels, minimum respecté');
$mesh->display = array('width' => '', 'height' => 'auto');
$mesh->preSave();
check($mesh->display == array('width' => '', 'height' => 'auto'), 'taille vide ou auto : laissée à Jeedom');

/* skins */
check(strpos($mesh->toHtml(), 'data-skin="auto"') !== false, 'apparence automatique par défaut');
$mesh->conf['skin'] = 'dark';
check(strpos($mesh->toHtml('mobile'), 'data-skin="dark"') !== false, 'apparence choisie transmise au widget');
$mesh->conf['skin'] = '"><script>';
check(strpos($mesh->toHtml(), 'data-skin="auto"') !== false, 'apparence inconnue : automatique');

/* ---- DPW check ---- */
$sent = array();
tplinkcpl::$testSender = function ($params) use ($grenier) {
    global $sent;
    $sent[] = $params;
    tplinkcpl::handleDaemonMessage(array('type' => 'command_result', 'mac' => $grenier->getLogicalId(), 'cmd' => 'check_dpw', 'ok' => false, 'result' => 'mismatch', 'message' => 'Grenier : DPW incorrect'));
};
$answer = $grenier->checkDpw(' ABCD-EFGH-IJKL-MNOP ');
check($answer['result'] == 'mismatch' && $sent[0]['value'] == 'ABCD-EFGH-IJKL-MNOP', 'vérification du DPW : réponse du démon rendue');
tplinkcpl::$testSender = function ($params) {};
$answer = $grenier->checkDpw('ABCD-EFGH-IJKL-MNOP', 0.5);
check($answer['result'] == 'unknown', 'démon muet : invérifiable, pas l\'ancienne réponse');
try { $grenier->checkDpw(''); check(false, 'DPW vide refusé'); } catch (Exception $e) { check(true, 'DPW vide refusé'); }

echo $failures ? "\n$failures échec(s)\n" : "\nTous les tests passent\n";
exit($failures ? 1 : 0);
