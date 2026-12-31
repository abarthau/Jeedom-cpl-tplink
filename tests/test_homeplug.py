# Tests for the frame library and the daemon logic, runnable on any OS:
#   python3 -m unittest discover -s tests
import os
import struct
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'resources', 'tplinkcpld'))
import homeplug as hp  # noqa: E402
import tplinkcpld  # noqa: E402
import hosts  # noqa: E402

HOST = '02:00:00:00:00:01'
LOCAL = '50:c7:bf:00:00:10'
REMOTE = '50:c7:bf:00:00:20'
REMOTE_OWN = '50:c7:bf:00:00:21'  # Ethernet/Wi-Fi side of a TL-WPA8631P
PC = 'a4:bb:6d:11:22:33'


def reply(src, dst, mmtype, payload, mmv=0, vendor=True):
    hdr = struct.pack('<BH', mmv, mmtype)
    if mmv == 1:
        hdr += b'\x00\x00'
    if vendor:
        hdr += hp.QCA_OUI
    return hp.mac_to_bytes(dst) + hp.mac_to_bytes(src) + b'\x88\xe1' + hdr + payload


def sw_ver_payload(version='MAC-QCA7500-2.10.0.0032-02-20200114-CS', ident=0x001D4C0F):
    raw = version.encode()
    return bytes([0, 0x30, len(raw)]) + raw.ljust(254, b'\x00') + struct.pack('<I', ident)


def nw_info_v1_payload(role, tei, stations):
    net = bytes.fromhex('aabbccddeeff01') + b'\x00\x00' + bytes([3, tei]) + b'\x00' * 4 + bytes([role])
    net += hp.mac_to_bytes(LOCAL) + bytes([1]) + b'\x00' * 3 + bytes([len(stations)]) + b'\x00' * 5
    for mac, stei, tx, rx in stations:
        net += hp.mac_to_bytes(mac) + bytes([stei]) + b'\x00' * 3 + hp.mac_to_bytes(mac)
        net += struct.pack('<HBBHH', tx, 0, 0, rx, 0)
    data = b'\x00\x01' + net
    return bytes([1, 0]) + struct.pack('<H', len(data)) + data


class FrameTests(unittest.TestCase):

    def test_default_nmk(self):
        # Well-known NMK of the factory password "HomePlugAV"
        self.assertEqual(hp.nmk_from_password('HomePlugAV').hex(), '50d3e4933f855b7040784df815aa8db7')

    def test_request_layout(self):
        f = hp.sw_ver_request(hp.BROADCAST, HOST)
        self.assertEqual(len(f), 60)
        self.assertEqual(f[12:14], b'\x88\xe1')
        self.assertEqual(f[14:20], b'\x00\x00\xa0\x00\xb0\x52')
        f = hp.nw_info_request(REMOTE, HOST, 1)
        self.assertEqual(f[14:22], b'\x01\x38\xa0\x00\x00\x00\xb0\x52')
        f = hp.push_button_request(LOCAL, HOST, hp.PB_JOIN)
        self.assertEqual(f[14:18], b'\x00\x00\x80\x01')
        f = hp.discover_list_request(hp.BROADCAST, HOST)
        self.assertEqual(f[14:19], b'\x01\x14\x00\x00\x00')

    def test_set_key_layout(self):
        nmk = hp.nmk_from_password('secret-network')
        local = hp.set_key_request(LOCAL, HOST, nmk)
        self.assertEqual(len(local), 60)
        self.assertEqual(local[20], 0x01)
        self.assertEqual(local[21:37], nmk)
        self.assertEqual(local[37], 0x0F)
        dak = hp.dak_from_dpw('abcd-efgh-ijkl-mnop')
        self.assertEqual(dak, hp.dak_from_dpw('ABCD-EFGH-IJKL-MNOP'))
        remote = hp.set_key_request(LOCAL, HOST, nmk, remote_mac=REMOTE, dak=dak)
        self.assertEqual(remote[37], 0x00)
        self.assertEqual(remote[38:44], hp.mac_to_bytes(REMOTE))
        self.assertEqual(remote[44:60], dak)

    def test_parse_sw_ver(self):
        msg = hp.parse_frame(reply(LOCAL, HOST, 0xA001, sw_ver_payload()))
        self.assertTrue(msg['vendor'])
        info = hp.parse_sw_ver(msg['payload'])
        self.assertEqual(info['chip'], 'QCA7500')
        self.assertTrue(info['firmware'].startswith('MAC-QCA7500'))

    def test_parse_nw_info_v1(self):
        payload = nw_info_v1_payload(2, 1, [(REMOTE, 2, 812, 640)])
        msg = hp.parse_frame(reply(LOCAL, HOST, 0xA039, payload, mmv=1))
        nets = hp.parse_nw_info_v1(msg['payload'])
        self.assertEqual(nets[0]['role'], 'CCo')
        self.assertEqual(nets[0]['stations'][0], {'mac': REMOTE, 'tei': 2, 'bda': REMOTE, 'tx': 812, 'rx': 640})

    def test_parse_nw_info_v0(self):
        net = bytes(7) + bytes([3, 2, 0]) + hp.mac_to_bytes(LOCAL) + bytes([1, 1])
        net += hp.mac_to_bytes(LOCAL) + bytes([1]) + hp.mac_to_bytes(LOCAL) + bytes([150, 140])
        nets = hp.parse_nw_info_v0(b'\x01' + net)
        self.assertEqual(nets[0]['role'], 'STA')
        self.assertEqual((nets[0]['stations'][0]['tx'], nets[0]['stations'][0]['rx']), (150, 140))

    def test_bridge_info(self):
        payload = bytes([1, 2, 3]) + hp.mac_to_bytes(PC) + bytes(6) + hp.mac_to_bytes('01:00:5e:00:00:01')
        self.assertEqual(hp.parse_bridge_info(payload), [PC])        # null and multicast dropped
        self.assertEqual(hp.parse_bridge_info(bytes([0, 0, 0])), [])  # not a bridge
        self.assertEqual(hp.bridge_info_request(LOCAL, HOST)[14:19], b'\x01\x20\x60\x00\x00')

    def test_model_detection(self):
        self.assertEqual(hp.model_from_text('<title>TL-WPA8631P</title>'), 'TL-WPA8631P')
        self.assertEqual(hp.model_from_text('modelName = "TLWPA8631P"'), 'TL-WPA8631P')
        self.assertEqual(hp.model_from_text('AV1000 Gigabit TL-PA8015P KIT'), 'TL-PA8015PKIT')
        self.assertEqual(hp.model_from_text('Archer C6'), '')
        self.assertEqual(hp.hw_version_from_text('"hardwareVersion": "TL-WPA8631P v4.0 00000000"'), '4.0')
        self.assertEqual(hp.hw_version_from_text('<b>TL-WPA8631P(EU) V4.40</b>'), '4.40')
        self.assertEqual(hp.hw_version_from_text('<title>TL-WPA8631P</title><script src="a.js?v=1.2.3">'), '')
        self.assertTrue(hp.macs_close(REMOTE, REMOTE_OWN))
        self.assertFalse(hp.macs_close(REMOTE, PC))

    def test_broadcom_hfid(self):
        f = hp.bcm_hfid_request(LOCAL, HOST)
        self.assertEqual(f[14:24], bytes.fromhex('025ca00000001f84021b'))
        confirm = hp.mac_to_bytes(HOST) + hp.mac_to_bytes(LOCAL) + b'\x88\xe1' + bytes.fromhex('025da00000001f8402014000') + b'TL-PA7017\x00\x00'
        msg = hp.parse_frame(confirm)
        self.assertEqual(msg['mmtype'], 0xA05D)
        self.assertEqual(hp.parse_bcm_hfid(msg['payload']), 'TL-PA7017')

    def test_arp_table(self):
        import tempfile
        with tempfile.NamedTemporaryFile('w', delete=False, suffix='.arp') as f:
            f.write('IP address       HW type     Flags       HW address            Mask     Device\n')
            f.write('192.168.1.20     0x1         0x2         A4:BB:6D:11:22:33     *        eth0\n')
            f.write('192.168.1.99     0x1         0x0         00:00:00:00:00:00     *        eth0\n')
        try:
            self.assertEqual(hosts.read_arp(f.name), {PC: '192.168.1.20'})
        finally:
            os.unlink(f.name)

    def test_truncated(self):
        with self.assertRaises(hp.MMEError):
            hp.parse_nw_info_v1(nw_info_v1_payload(2, 1, [(REMOTE, 2, 1, 1)])[:-10])


class FakeChannel:
    """Two QCA adapters (local CCo + remote STA) and one non-Qualcomm station."""

    def __init__(self):
        self.mac = HOST
        self.sent = []
        self.remote_online = True
        self.pib = {}  # mac -> DPW in the adapter; '' = refuses the read
        self.old_read = False
        self.protected = {}  # mac -> DPW: old read accepted only with the right key
        self.remote_misses_broadcast = False  # weak link: broadcast lost, unicast answered

    def exchange(self, frame, cnf_type, src=None, timeout=1.0, collect=False):
        self.sent.append(frame)
        req = hp.parse_frame(frame)
        dst, t = req['dst'], req['mmtype']
        answers = []
        adapters = [LOCAL] + ([REMOTE] if self.remote_online else [])
        if t == hp.VS_SW_VER:
            targets = adapters if dst == hp.BROADCAST else [LOCAL] if dst == hp.LOCALCAST else [dst]
            if dst == hp.BROADCAST and self.remote_misses_broadcast:
                targets = [LOCAL]
            answers = [reply(m, HOST, 0xA001, sw_ver_payload()) for m in targets if m in adapters]
        elif t == hp.CC_DISCOVER_LIST:
            answers = [reply(m, HOST, 0x0015, b'\x00', mmv=1, vendor=False) for m in adapters + ['aa:aa:aa:00:00:01']]
        elif t == hp.VS_NW_INFO and dst in adapters and req['mmv'] == 1:
            peer = REMOTE if dst == LOCAL else LOCAL
            stations = [(peer, 2, 700, 650)] if self.remote_online else []
            answers = [reply(dst, HOST, 0xA039, nw_info_v1_payload(2 if dst == LOCAL else 0, 1, stations), mmv=1)]
        elif t in (hp.VS_RS_DEV, hp.VS_FAC_DEFAULTS, hp.VS_SET_KEY) and dst in adapters:
            answers = [reply(dst, HOST, t | 1, b'\x00')]
        elif t == hp.VS_RD_MOD and dst in self.protected:
            ok = frame[28:44] == hp.dak_from_dpw(self.protected[dst])
            answers = [reply(dst, HOST, t | 1, (b'\x00' if ok else b'\x58') + b'\x00' * 40)]
        elif t in (hp.VS_MODULE_OPERATION, hp.VS_RD_MOD) and dst in adapters and dst in self.pib:
            old = t == hp.VS_RD_MOD
            if not self.pib[dst] or old != self.old_read:
                answers = [reply(dst, HOST, t | 1, b'\x11' + b'\x00' * 40)]
            else:
                pib = b'\x07' * 40 + hp.mac_to_bytes(dst) + hp.dak_from_dpw(self.pib[dst]) + b'\x00' * 200
                answers = [reply(dst, HOST, t | 1, b'\x00' * (16 if old else 27) + pib)]
        elif t == hp.CM_BRG_INFO and dst in adapters:
            behind = [HOST] if dst == LOCAL else [REMOTE_OWN, PC]
            body = bytes([1, 1, len(behind)]) + b''.join(hp.mac_to_bytes(m) for m in behind)
            answers = [reply(dst, HOST, 0x6021, body, mmv=1, vendor=False)]
        elif t == hp.MS_PB_ENC and dst in adapters:
            answers = [reply(dst, HOST, t | 1, b'\x00\x01', vendor=False)]
        msgs = [m for m in (hp.parse_frame(a) for a in answers) if m['mmtype'] == cnf_type]
        return msgs if collect else (msgs[0] if msgs else None)


class Args:
    sweep = 0
    poll = 60
    apikey = 'k'
    callback = 'http://localhost/cb'
    interface = 'auto'


class DaemonTests(unittest.TestCase):

    def setUp(self):
        self.d = tplinkcpld.Daemon(Args())
        self.d.channel = FakeChannel()
        self.d.channel.interface = 'eth0'
        arp = {PC: '192.168.1.20', REMOTE_OWN: '192.168.1.30'}
        self._saved = (hosts.read_arp, hosts.interface_network, self.d.resolver.names)
        hosts.read_arp = lambda: dict(arp)
        hosts.interface_network = lambda iface: ('192.168.1.10', None)
        self.d.resolver.names = lambda ips, timeout=2.0: {ip: ('pc-bureau.home' if ip == '192.168.1.20' else '') for ip in ips}
        self.d.web_model = lambda ip: 'TL-WPA8631P' if ip == '192.168.1.30' else ''
        self.sent = []
        self.d.jeedom.send = self.sent.append
        self.d.handle({'action': 'devices', 'devices': [
            {'mac': LOCAL.upper(), 'name': 'Box', 'host': '', 'dpw': ''},
            {'mac': REMOTE, 'name': 'Salon', 'host': '', 'dpw': 'ABCD-EFGH-IJKL-MNOP'},
        ]})

    def tearDown(self):
        hosts.read_arp, hosts.interface_network, self.d.resolver.names = self._saved

    def test_clients_and_model(self):
        self.d.scan()
        s = self.state()
        self.assertEqual(s[LOCAL]['clients'], [{'mac': HOST, 'ip': '192.168.1.10', 'name': 'Jeedom'}])
        self.assertEqual(s[REMOTE]['clients'], [
            {'mac': PC, 'ip': '192.168.1.20', 'name': 'pc-bureau.home'},
            {'mac': REMOTE_OWN, 'ip': '192.168.1.30', 'name': '', 'self': True},
        ])
        self.assertEqual(s[REMOTE]['own_ip'], '192.168.1.30')
        self.assertEqual(s[REMOTE]['model'], 'TL-WPA8631P')
        self.assertNotIn('model', s[LOCAL])
        self.d.channel.remote_online = False
        self.d.scan()
        self.d.scan()
        self.assertEqual(self.state()[REMOTE]['clients'], [])

    def test_unicast_retry(self):
        self.d.channel.remote_misses_broadcast = True
        self.d.scan()
        s = self.state()
        self.assertTrue(s[REMOTE]['online'])
        self.assertEqual(s[REMOTE]['links'][0]['tx'], 700)

    def state(self):
        return {d['mac']: d for d in self.sent[-1]['devices']}

    def test_scan_and_offline_grace(self):
        self.d.scan()
        s = self.state()
        self.assertEqual(self.sent[-1]['local'], LOCAL)
        self.assertTrue(s[LOCAL]['local'] and s[LOCAL]['online'])
        self.assertEqual(s[LOCAL]['role'], 'CCo')
        self.assertEqual(s[REMOTE]['links'], [{'mac': LOCAL, 'tx': 700, 'rx': 650, 'bda': LOCAL}])
        self.assertEqual(s['aa:aa:aa:00:00:01']['chip'], 'non Qualcomm')
        self.d.channel.remote_online = False
        self.d.scan()
        self.assertTrue(self.state()[REMOTE]['online'])   # one miss: still online
        self.d.scan()
        self.assertFalse(self.state()[REMOTE]['online'])  # two misses: offline

    def test_commands(self):
        self.d.scan()
        self.assertTrue(self.d.run_command(REMOTE, 'reboot')[0])
        self.assertTrue(self.d.run_command(REMOTE, 'factory_reset')[0])
        self.assertTrue(self.d.run_command(LOCAL, 'pair_join')[0])
        ok, _ = self.d.run_command(REMOTE, 'set_nmk', 'MonReseau2026')
        self.assertTrue(ok)
        frame = self.d.channel.sent[-1]
        self.assertEqual(hp.bytes_to_mac(frame[0:6]), LOCAL)        # relayed by the local adapter
        self.assertEqual(hp.bytes_to_mac(frame[38:44]), REMOTE)     # RDA
        self.assertTrue(self.d.run_command(LOCAL, 'set_nmk', '')[0])  # local, back to HomePlugAV
        self.assertEqual(self.d.channel.sent[-1][37], 0x0F)
        self.assertFalse(self.d.run_command('aa:aa:aa:00:00:01', 'set_nmk', 'x')[0])  # no DPW
        self.assertFalse(self.d.run_command(REMOTE, 'bogus')[0])

    def test_network_reboot_local_last(self):
        self.d.step_delay = 0
        self.d.scan()
        self.d.channel.sent.clear()
        ok, text = self.d.run_network_command('reboot_all')
        resets = [hp.bytes_to_mac(f[0:6]) for f in self.d.channel.sent if hp.parse_frame(f)['mmtype'] == hp.VS_RS_DEV]
        self.assertEqual(resets, [REMOTE, LOCAL])          # local last; non-Qualcomm station skipped
        self.assertFalse(ok)
        self.assertIn('non Qualcomm', text)

    def test_check_dpw(self):
        good = 'ABCD-EFGH-IJKL-MNOP'
        other = 'QRST-UVWX-YZAB-CDEF'
        ch = self.d.channel
        self.assertEqual(self.d.check_dpw(REMOTE)[0], 'unknown')           # no answer
        ch.pib = {REMOTE: ''}
        self.assertEqual(self.d.check_dpw(REMOTE)[0], 'unknown')           # read refused
        ch.pib = {REMOTE: good, LOCAL: other}
        self.assertEqual(self.d.check_dpw(REMOTE)[0], 'match')             # saved DPW
        self.assertEqual(self.d.check_dpw(REMOTE, 'abcdefghijklmnop')[0], 'match')  # no dash, lower case
        self.assertEqual(self.d.check_dpw(REMOTE, 'ABCD-EFGH-IJKL-MNOQ')[0], 'mismatch')
        self.assertIn('format', self.d.check_dpw(REMOTE, 'ABCD-EFGH')[1])
        ch.old_read = True
        self.assertEqual(self.d.check_dpw(REMOTE)[0], 'match')             # older chips
        ch.old_read = False
        # labels swapped between the two adapters
        self.d.known[LOCAL]['dpw'], self.d.known[REMOTE]['dpw'] = good, other
        result, text = self.d.check_dpw(REMOTE)
        self.assertEqual(result, 'mismatch')
        self.assertIn('fiche de Box', text)
        ok, text = self.d.run_network_command('check_dpw_all')
        self.assertFalse(ok)
        self.assertEqual(text.count('inversion'), 2)
        # only reads were sent, and no answer gives a key away
        kinds = {hp.parse_frame(f)['mmtype'] for f in ch.sent}
        self.assertEqual(kinds, {hp.VS_MODULE_OPERATION, hp.VS_RD_MOD})
        self.assertEqual(ch.sent[0][14:43].hex(), '00b0a000b052' + '00000000' + '01' + '0000' + '1200' + '00000000' + '0270' + '0000' + '7805' + '00000000')
        self.d.handle({'action': 'command', 'mac': REMOTE, 'cmd': 'check_dpw', 'value': good})
        self.assertEqual((self.sent[-1]['result'], self.sent[-1]['ok']), ('match', True))
        self.assertNotIn(good, str(self.sent[-1]))

    def test_check_dpw_protected_adapter(self):
        good, other = 'ABCD-EFGH-IJKL-MNOP', 'QRST-UVWX-YZAB-CDEF'
        ch = self.d.channel
        ch.pib = {REMOTE: ''}
        self.assertIn('refus 0x11', self.d.check_dpw(REMOTE)[1])   # the message says what was answered
        ch.protected = {REMOTE: good}
        self.assertEqual(self.d.check_dpw(REMOTE)[0], 'match')
        result, text = self.d.check_dpw(REMOTE, other)
        self.assertEqual(result, 'unknown')
        self.assertIn('probablement incorrect', text)
        ch.protected = {REMOTE: other}
        self.d.known[LOCAL]['dpw'] = other
        result, text = self.d.check_dpw(REMOTE)
        self.assertEqual(result, 'mismatch')
        self.assertIn('fiche de Box', text)

    def test_wrong_dpw_blocks_password_change(self):
        self.d.step_delay = 0
        self.d.scan()
        self.d.known['aa:aa:aa:00:00:01'] = {'mac': 'aa:aa:aa:00:00:01', 'dpw': 'ABCD-EFGH-IJKL-MNOP'}
        self.d.channel.pib = {REMOTE: 'QRST-UVWX-YZAB-CDEF'}
        for ok, text in (self.d.run_network_command('set_nmk_all', 'Nouveau2026'), self.d.run_command(REMOTE, 'set_nmk', 'x')):
            self.assertFalse(ok)
            self.assertIn('DPW incorrect', text)
        self.assertNotIn(hp.VS_SET_KEY, [hp.parse_frame(f)['mmtype'] for f in self.d.channel.sent])

    def test_network_password(self):
        self.d.step_delay = 0
        self.d.scan()
        # the non-Qualcomm station has no DPW: nothing may be changed
        self.d.channel.sent.clear()
        ok, text = self.d.run_network_command('set_nmk_all', 'Nouveau2026')
        self.assertFalse(ok)
        self.assertIn('aucun adaptateur modifié', text)
        self.assertEqual(self.d.channel.sent, [])
        # with every DPW known: remotes through the local adapter, then the local one
        for mac in (REMOTE, 'aa:aa:aa:00:00:01'):
            self.d.known.setdefault(mac, {'mac': mac})['dpw'] = 'ABCD-EFGH-IJKL-MNOP'
        self.d.channel.sent.clear()
        ok, text = self.d.run_network_command('set_nmk_all', 'Nouveau2026')
        keys = [f for f in self.d.channel.sent if hp.parse_frame(f)['mmtype'] == hp.VS_SET_KEY]
        self.assertEqual([hp.bytes_to_mac(f[38:44]) for f in keys[:-1]].count(REMOTE), 1)
        self.assertEqual(keys[-1][37], 0x0F)                # last frame: the local adapter itself
        self.assertTrue(all(hp.bytes_to_mac(f[0:6]) == LOCAL for f in keys))
        self.assertFalse(self.d.run_network_command('set_nmk_all', '')[0])


if __name__ == '__main__':
    unittest.main()
