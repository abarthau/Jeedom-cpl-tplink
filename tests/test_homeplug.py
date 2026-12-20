# Tests for the frame library and the daemon logic, runnable on any OS:
#   python3 -m unittest discover -s tests
import os
import struct
import sys
import unittest

sys.path.insert(0, os.path.join(os.path.dirname(__file__), '..', 'resources', 'tplinkcpld'))
import homeplug as hp  # noqa: E402
import tplinkcpld  # noqa: E402

HOST = '02:00:00:00:00:01'
LOCAL = '50:c7:bf:00:00:0a'
REMOTE = '50:c7:bf:00:00:0b'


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

    def test_truncated(self):
        with self.assertRaises(hp.MMEError):
            hp.parse_nw_info_v1(nw_info_v1_payload(2, 1, [(REMOTE, 2, 1, 1)])[:-10])


class FakeChannel:
    """Two QCA adapters (local CCo + remote STA) and one non-Qualcomm station."""

    def __init__(self):
        self.mac = HOST
        self.sent = []
        self.remote_online = True

    def exchange(self, frame, cnf_type, src=None, timeout=1.0, collect=False):
        self.sent.append(frame)
        req = hp.parse_frame(frame)
        dst, t = req['dst'], req['mmtype']
        answers = []
        adapters = [LOCAL] + ([REMOTE] if self.remote_online else [])
        if t == hp.VS_SW_VER:
            targets = adapters if dst == hp.BROADCAST else [LOCAL] if dst == hp.LOCALCAST else [dst]
            answers = [reply(m, HOST, 0xA001, sw_ver_payload()) for m in targets if m in adapters]
        elif t == hp.CC_DISCOVER_LIST:
            answers = [reply(m, HOST, 0x0015, b'\x00', mmv=1, vendor=False) for m in adapters + ['aa:aa:aa:00:00:01']]
        elif t == hp.VS_NW_INFO and dst in adapters and req['mmv'] == 1:
            peer = REMOTE if dst == LOCAL else LOCAL
            stations = [(peer, 2, 700, 650)] if self.remote_online else []
            answers = [reply(dst, HOST, 0xA039, nw_info_v1_payload(2 if dst == LOCAL else 0, 1, stations), mmv=1)]
        elif t in (hp.VS_RS_DEV, hp.VS_FAC_DEFAULTS, hp.VS_SET_KEY) and dst in adapters:
            answers = [reply(dst, HOST, t | 1, b'\x00')]
        elif t == hp.MS_PB_ENC and dst in adapters:
            answers = [reply(dst, HOST, t | 1, b'\x00\x01', vendor=False)]
        msgs = [m for m in (hp.parse_frame(a) for a in answers) if m['mmtype'] == cnf_type]
        return msgs if collect else (msgs[0] if msgs else None)


class Args:
    poll = 60
    apikey = 'k'
    callback = 'http://localhost/cb'
    interface = 'auto'


class DaemonTests(unittest.TestCase):

    def setUp(self):
        self.d = tplinkcpld.Daemon(Args())
        self.d.channel = FakeChannel()
        self.sent = []
        self.d.jeedom.send = self.sent.append
        self.d.handle({'action': 'devices', 'devices': [
            {'mac': LOCAL.upper(), 'name': 'Box', 'host': '', 'dpw': ''},
            {'mac': REMOTE, 'name': 'Salon', 'host': '', 'dpw': 'ABCD-EFGH-IJKL-MNOP'},
        ]})

    def state(self):
        return {d['mac']: d for d in self.sent[-1]['devices']}

    def test_scan_and_offline_grace(self):
        self.d.scan()
        s = self.state()
        self.assertEqual(self.sent[-1]['local'], LOCAL)
        self.assertTrue(s[LOCAL]['local'] and s[LOCAL]['online'])
        self.assertEqual(s[LOCAL]['role'], 'CCo')
        self.assertEqual(s[REMOTE]['links'], [{'mac': LOCAL, 'tx': 700, 'rx': 650}])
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


if __name__ == '__main__':
    unittest.main()
