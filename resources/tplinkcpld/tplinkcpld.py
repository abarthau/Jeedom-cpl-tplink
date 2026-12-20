#!/usr/bin/env python3
# This file is part of the Jeedom plugin tplinkcpl.
# Licensed under the GNU General Public License v3 or later.
"""
tplinkcpld - Jeedom daemon for TP-Link powerline (CPL) adapters.

Talks HomePlug AV management messages (layer 2, ethertype 0x88E1) through a raw
socket on the Ethernet interface wired to the powerline network. Needs root (or
CAP_NET_RAW): Jeedom starts it through sudo. Python standard library only.

Every poll it:
  1. broadcasts VS_SW_VER (every Qualcomm adapter answers, remote ones through
     the powerline) and sends it to the local-cast address to spot the adapter
     plugged into this host,
  2. broadcasts the standard CC_DISCOVER_LIST so non-Qualcomm adapters are at
     least seen as present,
  3. asks each adapter for VS_NW_INFO (its role and PHY rates to every peer),
  4. pings the IP of the adapters that have one (TL-WPA8631P),
and reports the whole state to Jeedom.
"""

import argparse
import json
import logging
import os
import signal
import socket
import socketserver
import struct
import subprocess
import sys
import threading
import time
import urllib.parse
import urllib.request

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import homeplug as hp  # noqa: E402

LOG = logging.getLogger('tplinkcpld')

PACKET_OUTGOING = 4
MISSED_BEFORE_OFFLINE = 2   # consecutive scans without answer before "offline"
REPLY_WINDOW = 1.5          # seconds to collect broadcast answers


# --------------------------------------------------------------------------- #
# Jeedom callback                                                             #
# --------------------------------------------------------------------------- #

class Jeedom:
    def __init__(self, url, apikey):
        self.url = url + ('&' if '?' in url else '?') + urllib.parse.urlencode({'apikey': apikey})
        self.lock = threading.Lock()

    def send(self, payload):
        data = json.dumps(payload).encode('utf-8')
        req = urllib.request.Request(self.url, data=data, headers={'Content-Type': 'application/json'})
        with self.lock:
            try:
                with urllib.request.urlopen(req, timeout=15) as r:
                    if r.status != 200:
                        LOG.warning('Callback Jeedom : HTTP %s', r.status)
            except Exception as e:  # noqa: BLE001
                LOG.warning('Callback Jeedom impossible : %s', e)


# --------------------------------------------------------------------------- #
# Raw HomePlug channel                                                        #
# --------------------------------------------------------------------------- #

def default_interface():
    """Interface of the default route, else the first non-loopback one."""
    try:
        with open('/proc/net/route') as f:
            for line in f.readlines()[1:]:
                parts = line.split()
                if len(parts) > 2 and parts[1] == '00000000':
                    return parts[0]
    except OSError:
        pass
    for name in sorted(os.listdir('/sys/class/net')):
        if name != 'lo':
            return name
    raise RuntimeError('aucune interface réseau trouvée')


class Channel:
    """Raw AF_PACKET socket bound to ethertype 0x88E1, with a receiver thread."""

    def __init__(self, interface):
        self.interface = interface
        with open('/sys/class/net/%s/address' % interface) as f:
            self.mac = f.read().strip().lower()
        self.sock = socket.socket(socket.AF_PACKET, socket.SOCK_RAW, socket.htons(hp.ETH_P_HPAV))
        self.sock.bind((interface, hp.ETH_P_HPAV))
        self.cond = threading.Condition()
        self.inbox = []
        self.tx_lock = threading.Lock()  # one exchange at a time on the wire
        threading.Thread(target=self._receive, daemon=True).start()

    def _receive(self):
        while True:
            try:
                frame, addr = self.sock.recvfrom(2048)
            except OSError as e:
                LOG.error('Lecture socket : %s', e)
                time.sleep(1)
                continue
            if len(addr) > 2 and addr[2] == PACKET_OUTGOING:
                continue
            msg = hp.parse_frame(frame)
            if msg is None or msg['src'] == self.mac:
                continue
            if msg['dst'] not in (self.mac, hp.BROADCAST):
                continue
            LOG.debug('<- %s 0x%04x (%d octets)', msg['src'], msg['mmtype'], len(frame))
            with self.cond:
                self.inbox.append((time.monotonic(), msg))
                self.cond.notify_all()

    def exchange(self, frame, cnf_type, src=None, timeout=1.0, collect=False):
        """Sends a frame, returns the matching confirm(s). With collect=True,
        gathers every answer received during `timeout` (broadcast)."""
        with self.tx_lock:
            with self.cond:
                self.inbox.clear()
            LOG.debug('-> %s 0x%04x', hp.bytes_to_mac(frame[0:6]), struct.unpack('<H', frame[15:17])[0])
            self.sock.send(frame)
            deadline = time.monotonic() + timeout
            results = []
            with self.cond:
                while True:
                    for _, msg in self.inbox:
                        if msg['mmtype'] == cnf_type and (src is None or msg['src'] == src):
                            if not collect:
                                return msg
                            if msg not in results:
                                results.append(msg)
                    self.inbox.clear()
                    remaining = deadline - time.monotonic()
                    if remaining <= 0:
                        break
                    self.cond.wait(remaining)
            return results if collect else None


# --------------------------------------------------------------------------- #
# Daemon                                                                      #
# --------------------------------------------------------------------------- #

class Daemon:
    def __init__(self, args):
        self.args = args
        self.jeedom = Jeedom(args.callback, args.apikey)
        self.channel = None
        self.devices = {}        # mac -> last known state
        self.known = {}          # mac -> {'id', 'name', 'host', 'dpw'} from Jeedom
        self.local_mac = None
        self.scan_lock = threading.Lock()
        self.wake = threading.Event()
        self.stop = threading.Event()

    # ---------------------------------------------------------------- setup
    def open_channel(self):
        iface = self.args.interface if self.args.interface not in ('', 'auto') else default_interface()
        self.channel = Channel(iface)
        LOG.info('Écoute HomePlug AV sur %s (%s)', iface, self.channel.mac)

    # ---------------------------------------------------------------- scan
    def scan(self):
        with self.scan_lock:
            ch = self.channel
            found = {}

            # 1. Qualcomm adapters (local + remote through the powerline)
            for msg in ch.exchange(hp.sw_ver_request(hp.BROADCAST, ch.mac), hp.VS_SW_VER | hp.MMTYPE_CNF,
                                   timeout=REPLY_WINDOW, collect=True):
                try:
                    info = hp.parse_sw_ver(msg['payload'])
                except hp.MMEError as e:
                    LOG.debug('%s : %s', msg['src'], e)
                    continue
                found[msg['src']] = {'firmware': info['firmware'], 'chip': info['chip'], 'qca': True}

            local = ch.exchange(hp.sw_ver_request(hp.LOCALCAST, ch.mac), hp.VS_SW_VER | hp.MMTYPE_CNF, timeout=1.0)
            if local is not None:
                self.local_mac = local['src']
                if local['src'] not in found:
                    info = hp.parse_sw_ver(local['payload'])
                    found[local['src']] = {'firmware': info['firmware'], 'chip': info['chip'], 'qca': True}

            # 2. Any HomePlug AV station (other chip vendors)
            for msg in ch.exchange(hp.discover_list_request(hp.BROADCAST, ch.mac), hp.CC_DISCOVER_LIST | hp.MMTYPE_CNF,
                                   timeout=REPLY_WINDOW, collect=True):
                found.setdefault(msg['src'], {'firmware': '', 'chip': 'non Qualcomm', 'qca': False})

            # 3. Network information and PHY rates
            for mac, dev in found.items():
                dev.update(self.network_info(mac) if dev['qca'] else {})

            # 4. Merge with previous state, apply the offline grace period
            now = int(time.time())
            for mac in set(self.devices) | set(found) | set(self.known):
                prev = self.devices.get(mac, {'mac': mac, 'missed': MISSED_BEFORE_OFFLINE})
                if mac in found:
                    prev.update(found[mac])
                    prev.update({'online': True, 'missed': 0, 'last_seen': now})
                else:
                    prev['missed'] = prev.get('missed', 0) + 1
                    if prev['missed'] >= MISSED_BEFORE_OFFLINE:
                        prev['online'] = False
                        prev['links'] = []
                prev['mac'] = mac
                prev['local'] = (mac == self.local_mac)
                host = self.known.get(mac, {}).get('host', '')
                prev['ip_reachable'] = self.ping(host) if host else None
                self.devices[mac] = prev

            LOG.info('Scan : %d adaptateur(s) en ligne%s', len(found),
                     (', local %s' % self.local_mac) if self.local_mac else ', aucun adaptateur local')
            self.jeedom.send({'type': 'state', 'local': self.local_mac, 'devices': list(self.devices.values())})

    def network_info(self, mac):
        ch = self.channel
        cnf = hp.VS_NW_INFO | hp.MMTYPE_CNF
        networks = None
        msg = ch.exchange(hp.nw_info_request(mac, ch.mac, 1), cnf, src=mac, timeout=1.0)
        try:
            if msg is not None:
                networks = hp.parse_nw_info_v1(msg['payload']) if msg['mmv'] == 1 else hp.parse_nw_info_v0(msg['payload'])
            else:
                msg = ch.exchange(hp.nw_info_request(mac, ch.mac, 0), cnf, src=mac, timeout=1.0)
                if msg is not None:
                    networks = hp.parse_nw_info_v0(msg['payload'])
        except hp.MMEError as e:
            LOG.warning('%s : réponse VS_NW_INFO illisible (%s)', mac, e)
        if not networks:
            return {'links': []}
        net = networks[0]
        links = [{'mac': s['mac'], 'tx': s['tx'], 'rx': s['rx']} for s in net['stations']]
        return {'role': net['role'], 'tei': net['tei'], 'nid': net['nid'], 'cco': net['cco_mac'], 'links': links}

    @staticmethod
    def ping(host):
        try:
            r = subprocess.run(['ping', '-c', '1', '-W', '1', host], stdout=subprocess.DEVNULL,
                               stderr=subprocess.DEVNULL, timeout=3)
            return r.returncode == 0
        except Exception:  # noqa: BLE001
            return False

    def loop(self):
        while not self.stop.is_set():
            try:
                self.scan()
            except Exception as e:  # noqa: BLE001
                LOG.exception('Erreur pendant le scan : %s', e)
            self.wake.wait(self.args.poll)
            self.wake.clear()

    # ---------------------------------------------------------------- commands
    def run_command(self, mac, cmd, value=None):
        """Returns (ok, message)."""
        ch = self.channel
        mac = hp.normalize_mac(mac)
        name = self.known.get(mac, {}).get('name', mac)

        if cmd == 'refresh':
            self.wake.set()
            return True, 'Rafraîchissement demandé'

        if cmd == 'reboot':
            msg = ch.exchange(hp.reset_request(mac, ch.mac), hp.VS_RS_DEV | hp.MMTYPE_CNF, src=mac, timeout=2.0)
            return self._status(msg, 'Redémarrage de %s' % name)

        if cmd == 'factory_reset':
            msg = ch.exchange(hp.factory_defaults_request(mac, ch.mac), hp.VS_FAC_DEFAULTS | hp.MMTYPE_CNF,
                              src=mac, timeout=2.0)
            return self._status(msg, 'Réinitialisation usine de %s' % name)

        if cmd in ('pair_join', 'pair_leave'):
            action = hp.PB_JOIN if cmd == 'pair_join' else hp.PB_LEAVE
            msg = ch.exchange(hp.push_button_request(mac, ch.mac, action), hp.MS_PB_ENC | hp.MMTYPE_CNF,
                              src=mac, timeout=2.0)
            label = 'Appairage' if cmd == 'pair_join' else 'Sortie du réseau'
            if msg is None:
                return False, '%s de %s : pas de réponse' % (label, name)
            res = hp.parse_push_button(msg['payload'])
            ok = res['status'] == 0
            return ok, '%s de %s : %s' % (label, name, 'lancé (2 minutes)' if ok else 'refusé (code %d)' % res['status'])

        if cmd == 'set_nmk':
            password = (value or '').strip() or hp.DEFAULT_PASSWORD
            if len(password) > 64:
                return False, 'Mot de passe réseau trop long (64 caractères maximum)'
            nmk = hp.nmk_from_password(password)
            if mac == self.local_mac:
                frame = hp.set_key_request(mac, ch.mac, nmk)
                target = mac
            else:
                dpw = self.known.get(mac, {}).get('dpw', '')
                if not dpw:
                    return False, 'Mot de passe de l\'appareil (DPW, sur l\'étiquette) requis pour modifier %s à distance' % name
                if not self.local_mac:
                    return False, 'Adaptateur local inconnu : lancez un scan'
                frame = hp.set_key_request(self.local_mac, ch.mac, nmk, remote_mac=mac, dak=hp.dak_from_dpw(dpw))
                target = self.local_mac
            msg = ch.exchange(frame, hp.VS_SET_KEY | hp.MMTYPE_CNF, src=target, timeout=3.0)
            return self._status(msg, 'Changement du mot de passe réseau de %s' % name)

        return False, 'Commande inconnue : %s' % cmd

    @staticmethod
    def _status(msg, label):
        if msg is None:
            return False, '%s : pas de réponse de l\'adaptateur' % label
        status = hp.parse_status(msg['payload'])
        if status == 0:
            return True, '%s : OK' % label
        return False, '%s : refusé (code %d)' % (label, status)

    def handle(self, message):
        action = message.get('action')
        if action == 'devices':
            known = {}
            for d in message.get('devices', []):
                try:
                    known[hp.normalize_mac(d['mac'])] = d
                except (KeyError, ValueError):
                    continue
            self.known = known
            LOG.info('%d équipement(s) Jeedom', len(known))
            # forget devices Jeedom removed and that are no longer on the network
            for mac in list(self.devices):
                if mac not in known and not self.devices[mac].get('online'):
                    del self.devices[mac]
        elif action == 'scan':
            self.wake.set()
        elif action == 'command':
            mac, cmd = message.get('mac', ''), message.get('cmd', '')
            try:
                ok, text = self.run_command(mac, cmd, message.get('value'))
            except Exception as e:  # noqa: BLE001
                LOG.exception('Commande %s', cmd)
                ok, text = False, '%s : %s' % (cmd, e)
            (LOG.info if ok else LOG.warning)(text)
            self.jeedom.send({'type': 'command_result', 'mac': mac, 'cmd': cmd, 'ok': ok, 'message': text})
            if ok and cmd != 'refresh':
                threading.Timer(5, self.wake.set).start()


class Handler(socketserver.BaseRequestHandler):
    def handle(self):
        data = b''
        while True:
            chunk = self.request.recv(65536)
            if not chunk:
                break
            data += chunk
        try:
            message = json.loads(data.decode('utf-8'))
        except ValueError:
            LOG.warning('Message illisible du plugin')
            return
        daemon = self.server.daemon_ref
        if message.get('apikey') != daemon.args.apikey:
            LOG.error('Clé API invalide')
            return
        # commands can take seconds: never block the socket server
        threading.Thread(target=daemon.handle, args=(message,), daemon=True).start()


class Server(socketserver.ThreadingTCPServer):
    allow_reuse_address = True
    daemon_threads = True


def main():
    parser = argparse.ArgumentParser(description='Démon CPL TP-Link pour Jeedom')
    parser.add_argument('--loglevel', default='info')
    parser.add_argument('--socketport', type=int, default=55131)
    parser.add_argument('--callback', required=True)
    parser.add_argument('--apikey', required=True)
    parser.add_argument('--pid', required=True)
    parser.add_argument('--poll', type=int, default=60)
    parser.add_argument('--interface', default='auto')
    args = parser.parse_args()

    level = {'debug': logging.DEBUG, 'info': logging.INFO, 'warning': logging.WARNING,
             'error': logging.ERROR}.get(args.loglevel.lower(), logging.INFO)
    logging.basicConfig(level=level, format='[%(asctime)s][%(levelname)s] %(message)s',
                        datefmt='%Y-%m-%d %H:%M:%S')

    with open(args.pid, 'w') as f:
        f.write(str(os.getpid()))

    daemon = Daemon(args)

    def shutdown(*_):
        LOG.info('Arrêt du démon')
        try:
            os.unlink(args.pid)
        except OSError:
            pass
        os._exit(0)

    signal.signal(signal.SIGTERM, shutdown)
    signal.signal(signal.SIGINT, shutdown)

    try:
        daemon.open_channel()
    except PermissionError:
        LOG.error('Socket brut refusé : le démon doit tourner en root (sudo)')
        shutdown()
    except Exception as e:  # noqa: BLE001
        LOG.error('Impossible d\'ouvrir l\'interface réseau : %s', e)
        shutdown()

    server = Server(('127.0.0.1', args.socketport), Handler)
    server.daemon_ref = daemon
    threading.Thread(target=server.serve_forever, daemon=True).start()
    LOG.info('Démon prêt (port %d, scan toutes les %d s)', args.socketport, args.poll)
    daemon.jeedom.send({'type': 'daemon_ready'})
    daemon.loop()


if __name__ == '__main__':
    main()
