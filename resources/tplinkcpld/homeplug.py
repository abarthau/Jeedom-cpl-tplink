# This file is part of the Jeedom plugin tplinkcpl.
# Licensed under the GNU General Public License v3 or later.
"""
HomePlug AV / AV2 management messages (MME), ethertype 0x88E1.

TP-Link powerline adapters (TL-PA8015P, TL-WPA8631P, TL-PA8010P...) are built on
Qualcomm Atheros chips (QCA7500 for AV2). They have no web interface for the
powerline part: the TP-Link "tpPLC" utility talks to them with layer-2 frames.
The layouts below follow Qualcomm's open-plc-utils (BSD licence):
  - Qualcomm vendor MME:  MMV(1) MMTYPE(2, LE) [FMSN FMID if MMV=1] OUI 00:B0:52
  - Standard HomePlug MME: MMV(1) MMTYPE(2, LE) [FMSN FMID if MMV=1]

Pure functions only (frame building / parsing): no socket here, so they can be
unit-tested on any OS.
"""

import hashlib
import re
import struct

ETH_P_HPAV = 0x88E1
QCA_OUI = b'\x00\xb0\x52'
BCM_OUI = b'\x00\x1f\x84'  # Broadcom vendor MMEs (serock/pla-util)
BROADCAST = 'ff:ff:ff:ff:ff:ff'
LOCALCAST = '00:b0:52:00:00:01'  # answered only by the adapter wired to this host
MIN_FRAME = 60

MMTYPE_REQ = 0x0000
MMTYPE_CNF = 0x0001

# Standard HomePlug AV
CC_DISCOVER_LIST = 0x0014
CM_BRG_INFO = 0x6020  # hosts bridged behind a station (faifa homeplug_av.h, Wireshark brg_infos_cnf)
# Qualcomm / Intellon
MS_PB_ENC = 0x8000
VS_SW_VER = 0xA000
VS_RS_DEV = 0xA01C
VS_RD_MOD = 0xA024
VS_NW_INFO = 0xA038
VS_SET_KEY = 0xA050
VS_FAC_DEFAULTS = 0xA07C
VS_MODULE_OPERATION = 0xA0B0
# Broadcom
BCM_GET_HFID = 0xA05C

PB_JOIN = 1
PB_LEAVE = 2
PB_STATUS = 3

ROLES = {0: 'STA', 1: 'PCo', 2: 'CCo'}

# open-plc-utils plc/chipset.c, keyed by IDENT (strap) then by device class
CHIP_BY_IDENT = {
    0x00000042: 'INT6000', 0x00006300: 'INT6300', 0x00007400: 'AR7400',
    0x001B587C: 'QCA7005', 0x001B589C: 'QCA7000', 0x001B58AC: 'QCA7006AQ',
    0x001B58BC: 'QCA6411', 0x001B58DC: 'QCA7000', 0x001B58EC: 'QCA6410',
    0x001CFC00: 'QCA7420', 0x001CFCFC: 'QCA7420', 0x001D4C00: 'QCA7500',
    0x001D4C0F: 'QCA7500', 0x0E001D1A: 'QCA7451', 0x0F001D1A: 'QCA7450',
}
CHIP_BY_CLASS = {0x30: 'QCA7500', 0x06: 'QCA7500'}

NMK_SALT = bytes([0x08, 0x85, 0x6D, 0xAF, 0x7C, 0xF5, 0x81, 0x86])
DAK_SALT = bytes([0x08, 0x85, 0x6D, 0xAF, 0x7C, 0xF5, 0x81, 0x85])
DEFAULT_PASSWORD = 'HomePlugAV'


class MMEError(Exception):
    pass


# --------------------------------------------------------------------------- #
# Helpers                                                                     #
# --------------------------------------------------------------------------- #

def mac_to_bytes(mac):
    raw = bytes.fromhex(mac.replace(':', '').replace('-', ''))
    if len(raw) != 6:
        raise ValueError('adresse MAC invalide : %s' % mac)
    return raw


def bytes_to_mac(raw):
    return ':'.join('%02x' % b for b in raw[:6])


def normalize_mac(mac):
    return bytes_to_mac(mac_to_bytes(mac))


def hpav_key(secret, salt):
    """HomePlug AV key derivation (open-plc-utils key/HPAVKey*.c): SHA-256 of
    secret + salt, re-hashed 999 times, first 16 bytes."""
    digest = hashlib.sha256(secret.encode('utf-8') + salt).digest()
    for _ in range(999):
        digest = hashlib.sha256(digest).digest()
    return digest[:16]


def nmk_from_password(password):
    return hpav_key(password, NMK_SALT)


def dak_from_dpw(dpw):
    """Device password printed on the adapter label (e.g. ABCD-EFGH-IJKL-MNOP)."""
    return hpav_key(normalize_dpw(dpw), DAK_SALT)


def normalize_dpw(dpw):
    """Upper case, with the dashes of the label even when they were left out."""
    letters = re.sub(r'[\s-]', '', dpw).upper()
    if len(letters) == 16:
        return '-'.join(letters[i:i + 4] for i in range(0, 16, 4))
    return dpw.strip().upper()


def dpw_looks_valid(dpw):
    return re.match(r'^[A-Z0-9]{4}(-[A-Z0-9]{4}){3}$', normalize_dpw(dpw)) is not None


def _pad(frame):
    if len(frame) < MIN_FRAME:
        frame += b'\x00' * (MIN_FRAME - len(frame))
    return frame


# --------------------------------------------------------------------------- #
# Frame building                                                              #
# --------------------------------------------------------------------------- #

def ethernet(dst, src):
    return mac_to_bytes(dst) + mac_to_bytes(src) + struct.pack('!H', ETH_P_HPAV)


def qca_frame(dst, src, mmtype, payload=b'', mmv=0):
    hdr = struct.pack('<BH', mmv, mmtype | MMTYPE_REQ)
    if mmv == 1:
        hdr += b'\x00\x00'  # FMSN, FMID: single fragment
    return _pad(ethernet(dst, src) + hdr + QCA_OUI + payload)


def homeplug_frame(dst, src, mmtype, payload=b'', mmv=0):
    hdr = struct.pack('<BH', mmv, mmtype | MMTYPE_REQ)
    if mmv == 1:
        hdr += b'\x00\x00'
    return _pad(ethernet(dst, src) + hdr + payload)


def sw_ver_request(dst, src):
    return qca_frame(dst, src, VS_SW_VER, struct.pack('<I', 0))  # COOKIE


def nw_info_request(dst, src, version=1):
    # version 1 (MMV=1, 16-bit rates) is the AV2 format; version 0 the HomePlug AV 1.x one
    return qca_frame(dst, src, VS_NW_INFO, mmv=1 if version == 1 else 0)


def reset_request(dst, src):
    return qca_frame(dst, src, VS_RS_DEV)


def factory_defaults_request(dst, src):
    return qca_frame(dst, src, VS_FAC_DEFAULTS)


PARAMETERS_CHUNK = 1400


def read_parameters_request(dst, src, flash=False, offset=0):
    """1400 bytes of the parameter block, read only (open-plc-utils plc/plcID.c,
    ReadKey2, and plc/ModuleRead.c: QCA7420 and newer)."""
    # operation 0: read from memory, 1: read from flash; 0x7002: parameters module
    spec = struct.pack('<HHIHHHI', 1 if flash else 0, 18, 0, 0x7002, 0, PARAMETERS_CHUNK, offset)
    return qca_frame(dst, src, VS_MODULE_OPERATION, b'\x00' * 4 + b'\x01' + spec)


def read_parameters_request_old(dst, src, dak=b'\x00' * 16):
    """Same for older chips (plcID.c, ReadKey1). The request carries a DAK, that a
    protected adapter compares with its own (status 0x58, "DAK Mismatch")."""
    return qca_frame(dst, src, VS_RD_MOD, struct.pack('<BBHI', 2, 0, 1024, 0) + dak)


def push_button_request(dst, src, action):
    return homeplug_frame(dst, src, MS_PB_ENC, bytes([action]))


def discover_list_request(dst, src):
    return homeplug_frame(dst, src, CC_DISCOVER_LIST, mmv=1)


def bridge_info_request(dst, src):
    return homeplug_frame(dst, src, CM_BRG_INFO, mmv=1)


def bcm_hfid_request(dst, src, manufacturer=True):
    """Broadcom only: Human Friendly ID set by the manufacturer (often the model
    name) or by the user. Layout taken from pla-util get-hfid."""
    payload = BCM_OUI + b'\x02' + (b'\x1b' if manufacturer else b'\x25')
    return _pad(ethernet(dst, src) + struct.pack('<BH', 2, BCM_GET_HFID) + b'\x00\x00' + payload)


def parse_bcm_hfid(payload):
    """payload = what follows the FMI of the 0xA05D confirm."""
    if len(payload) < 7 or payload[0:3] != BCM_OUI:
        raise MMEError('HFID Broadcom illisible')
    return payload[7:].split(b'\x00')[0].decode('utf-8', 'replace').strip()


MODEL_PATTERN = re.compile(r'\b(TL-?W?PA\d{4}[A-Z]{0,3}(?:\s?(?:KIT|Kit))?)\b')


def model_from_text(text):
    """First TP-Link powerline model name found in a string (HFID, web page)."""
    m = MODEL_PATTERN.search(text or '')
    if not m:
        return ''
    model = m.group(1).upper().replace(' ', '')
    if not model.startswith('TL-'):
        model = 'TL-' + model[2:]
    return model


HW_PATTERNS = (
    re.compile(r'hardware[ _-]?ver(?:sion)?["\'\s:=>]{1,6}[^"\'<>]{0,30}?\bv?(\d{1,2}\.\d{1,2})\b', re.I),
    re.compile(r'\bTL-?W?PA\d{4}[A-Z]{0,3}(?: ?KIT)?(?:\([A-Z]+\))?[ _]v(?:er)?[ .]?(\d{1,2}\.\d{1,2})\b', re.I),
)


def hw_version_from_text(text):
    """Hardware version ("4.0") when the text states it, else ''."""
    for pattern in HW_PATTERNS:
        m = pattern.search(text or '')
        if m:
            return m.group(1)
    return ''


def macs_close(a, b, spread=4):
    """True when two MACs share their OUI and differ by a few units: the PLC chip
    and the Ethernet/Wi-Fi side of the same adapter get consecutive addresses."""
    ra, rb = mac_to_bytes(a), mac_to_bytes(b)
    if ra[:3] != rb[:3]:
        return False
    return abs(int.from_bytes(ra[3:], 'big') - int.from_bytes(rb[3:], 'big')) <= spread


def set_key_request(dst, src, nmk, remote_mac=None, dak=None):
    """Sets the network key. Local adapter: PEKS=0x0F, no DAK. Remote adapter:
    the request goes to the local adapter with RDA = remote MAC and its DAK."""
    if remote_mac:
        payload = b'\x01' + nmk + b'\x00' + mac_to_bytes(remote_mac) + dak
    else:
        payload = b'\x01' + nmk + b'\x0f' + b'\x00' * 6 + b'\x00' * 16
    return qca_frame(dst, src, VS_SET_KEY, payload)


# --------------------------------------------------------------------------- #
# Frame parsing                                                               #
# --------------------------------------------------------------------------- #

def parse_frame(frame):
    """Returns a dict {dst, src, mmv, mmtype, vendor, payload} or None."""
    if len(frame) < 17 or struct.unpack('!H', frame[12:14])[0] != ETH_P_HPAV:
        return None
    mmv = frame[14]
    mmtype = struct.unpack('<H', frame[15:17])[0]
    off = 17
    if mmv >= 1:
        off += 2  # FMSN / FMID
    vendor = False
    if mmtype >= 0xA000 and frame[off:off + 3] == QCA_OUI:
        vendor = True
        off += 3
    return {
        'dst': bytes_to_mac(frame[0:6]),
        'src': bytes_to_mac(frame[6:12]),
        'mmv': mmv,
        'mmtype': mmtype,
        'vendor': vendor,
        'payload': frame[off:],
    }


def parse_sw_ver(payload):
    if len(payload) < 3:
        raise MMEError('VS_SW_VER trop court')
    status, dev_class, length = payload[0], payload[1], payload[2]
    version = payload[3:3 + length].split(b'\x00')[0].decode('ascii', 'replace').strip()
    ident = None
    if len(payload) >= 3 + 254 + 4:
        ident = struct.unpack('<I', payload[257:261])[0]
    chip = CHIP_BY_IDENT.get(ident) or CHIP_BY_CLASS.get(dev_class)
    if not chip:
        chip = 'inconnu (classe 0x%02x)' % dev_class
    return {'status': status, 'device_class': dev_class, 'firmware': version, 'chip': chip, 'ident': ident}


def _station(mac, tei, bda, tx, rx):  # bda: a host seen behind that station
    return {'mac': bytes_to_mac(mac), 'tei': tei, 'bda': bytes_to_mac(bda), 'tx': tx, 'rx': rx}


def parse_nw_info_v1(payload):
    """VS_NW_INFO confirm, AV2 format (open-plc-utils plc/NetInfo2.c)."""
    if len(payload) < 6:
        raise MMEError('VS_NW_INFO v1 trop court')
    data = payload[4:]
    numavlns = data[1]
    off = 2
    networks = []
    for _ in range(numavlns):
        if len(data) < off + 32:
            raise MMEError('VS_NW_INFO v1 tronqué (réseau)')
        nid = data[off:off + 7]
        snid = data[off + 9]
        tei = data[off + 10]
        role = data[off + 15]
        cco_mac = data[off + 16:off + 22]
        cco_tei = data[off + 22]
        numstas = data[off + 26]
        off += 32
        stations = []
        for _ in range(numstas):
            if len(data) < off + 24:
                raise MMEError('VS_NW_INFO v1 tronqué (station)')
            s = data[off:off + 24]
            tx = struct.unpack('<H', s[16:18])[0]
            rx = struct.unpack('<H', s[20:22])[0]
            stations.append(_station(s[0:6], s[6], s[10:16], tx, rx))
            off += 24
        networks.append({
            'nid': nid.hex(), 'snid': snid, 'tei': tei, 'role': ROLES.get(role, str(role)),
            'cco_mac': bytes_to_mac(cco_mac), 'cco_tei': cco_tei, 'stations': stations,
        })
    return networks


def parse_nw_info_v0(payload):
    """VS_NW_INFO confirm, HomePlug AV 1.x format (8-bit rates)."""
    if len(payload) < 1:
        raise MMEError('VS_NW_INFO v0 trop court')
    numavlns = payload[0]
    off = 1
    networks = []
    for _ in range(numavlns):
        if len(payload) < off + 18:
            raise MMEError('VS_NW_INFO v0 tronqué (réseau)')
        n = payload[off:off + 18]
        numstas = n[17]
        off += 18
        stations = []
        for _ in range(numstas):
            if len(payload) < off + 15:
                raise MMEError('VS_NW_INFO v0 tronqué (station)')
            s = payload[off:off + 15]
            stations.append(_station(s[0:6], s[6], s[7:13], s[13], s[14]))
            off += 15
        networks.append({
            'nid': n[0:7].hex(), 'snid': n[7], 'tei': n[8], 'role': ROLES.get(n[9], str(n[9])),
            'cco_mac': bytes_to_mac(n[10:16]), 'cco_tei': n[16], 'stations': stations,
        })
    return networks


def is_host_mac(mac):
    """A unicast, non-null MAC address (bridged lists may carry padding)."""
    raw = mac_to_bytes(mac)
    return raw != b'\x00' * 6 and not (raw[0] & 0x01)


def parse_bridge_info(payload):
    """CM_BRG_INFO confirm: BSF(1) BTEI(1) NBDA(1) then NBDA MAC addresses.
    Returns the list of host MACs bridged behind the answering station."""
    if len(payload) < 1:
        raise MMEError('CM_BRG_INFO trop court')
    if payload[0] == 0 or len(payload) < 3:
        return []  # this station bridges nothing
    count = payload[2]
    macs = []
    for i in range(count):
        raw = payload[3 + 6 * i:9 + 6 * i]
        if len(raw) < 6:
            break  # truncated list: keep what we have
        mac = bytes_to_mac(raw)
        if is_host_mac(mac) and mac not in macs:
            macs.append(mac)
    return macs


def parse_status(payload):
    """MSTATUS of VS_RS_DEV / VS_FAC_DEFAULTS / VS_SET_KEY confirms (0 = success)."""
    if not payload:
        raise MMEError('confirmation vide')
    return payload[0]


def parse_parameters(mmtype, payload):
    """(status, data) of a parameter block read; status 0 = accepted.
    It holds the adapter's keys: never log it."""
    if mmtype == VS_MODULE_OPERATION | MMTYPE_CNF:
        if len(payload) < 2:
            raise MMEError('VS_MODULE_OPERATION trop court')
        return struct.unpack('<H', payload[0:2])[0], payload[27:]
    if not payload:
        raise MMEError('VS_RD_MOD trop court')
    return payload[0], payload[16:]


STATUS_DAK_MISMATCH = 0x58  # VS_RD_MOD, open-plc-utils mme/MMECode.c


def dak_from_parameters(data, mac):
    """DAK stored right after the adapter's MAC in the parameter block (pib/pib.h).
    Looking for the MAC proves the layout is the expected one; None when it isn't
    there, or when the key is blanked out."""
    raw = mac_to_bytes(mac)
    pos = data.find(raw)
    while pos >= 0:
        dak = data[pos + 6:pos + 22]
        if len(dak) == 16 and len(set(dak)) > 4:
            return dak
        pos = data.find(raw, pos + 1)
    return None


def parse_push_button(payload):
    if len(payload) < 2:
        raise MMEError('MS_PB_ENC trop court')
    return {'status': payload[0], 'avln_status': payload[1]}
