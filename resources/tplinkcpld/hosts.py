# This file is part of the Jeedom plugin tplinkcpl.
# Licensed under the GNU General Public License v3 or later.
"""
MAC -> IP -> name for the devices plugged behind the powerline adapters.

Adapters only know MAC addresses. The IP comes from the ARP table of this host
(/proc/net/arp), which is kept fuller by a light sweep of the local IPv4 subnet:
one UDP datagram to the discard port of every address makes the kernel resolve
it (no ping, no scan of services). Names come from reverse DNS (most boxes
answer with the DHCP host names).
"""

import ipaddress
import logging
import socket
import struct
import threading
from concurrent.futures import ThreadPoolExecutor, wait

LOG = logging.getLogger('tplinkcpld')

SIOCGIFADDR = 0x8915
SIOCGIFNETMASK = 0x891B
ATF_COM = 0x02          # ARP entry complete
MAX_SWEEP_HOSTS = 1024  # don't sweep anything wider than a /22


def read_arp(path='/proc/net/arp'):
    """{mac: ip} for the complete entries of the kernel ARP table."""
    table = {}
    try:
        with open(path) as f:
            lines = f.readlines()[1:]
    except OSError:
        return table
    for line in lines:
        parts = line.split()
        if len(parts) < 4:
            continue
        ip, flags, mac = parts[0], parts[2], parts[3].lower()
        try:
            if int(flags, 16) & ATF_COM and mac != '00:00:00:00:00:00':
                table[mac] = ip
        except ValueError:
            continue
    return table


def _ioctl_addr(sock, request, iface):
    import fcntl  # Linux only: imported here so the module loads anywhere (tests)
    packed = struct.pack('256s', iface[:15].encode())
    return socket.inet_ntoa(fcntl.ioctl(sock.fileno(), request, packed)[20:24])


def interface_network(iface):
    """(own IPv4, IPv4Network) of the interface, or (None, None)."""
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
        try:
            ip = _ioctl_addr(s, SIOCGIFADDR, iface)
            mask = _ioctl_addr(s, SIOCGIFNETMASK, iface)
        except OSError:
            return None, None
    return ip, ipaddress.IPv4Network('%s/%s' % (ip, mask), strict=False)


def sweep(own_ip, network):
    """Makes the kernel ARP-resolve every address of the subnet."""
    if network is None or network.num_addresses > MAX_SWEEP_HOSTS:
        LOG.info('Balayage ARP ignoré (sous-réseau %s trop grand ou inconnu)', network)
        return
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as s:
        s.setblocking(False)
        for host in network.hosts():
            if str(host) == own_ip:
                continue
            try:
                s.sendto(b'', (str(host), 9))
            except OSError:
                pass  # unreachable / buffer full: the ARP request went out anyway
    LOG.debug('Balayage ARP de %s terminé', network)


class Resolver:
    """Reverse DNS with a cache; lookups run in the background so a slow DNS
    never delays a scan (an unknown name shows up at the next scan)."""

    def __init__(self):
        self.cache = {}
        self.lock = threading.Lock()
        self.pool = ThreadPoolExecutor(max_workers=8)

    def _lookup(self, ip):
        try:
            name = socket.gethostbyaddr(ip)[0]
        except (OSError, UnicodeError):
            name = ''
        with self.lock:
            self.cache[ip] = name

    def names(self, ips, timeout=2.0):
        with self.lock:
            missing = [ip for ip in set(ips) if ip not in self.cache]
            for ip in missing:
                self.cache[ip] = ''  # placeholder: one lookup at a time per IP
        if missing:
            wait([self.pool.submit(self._lookup, ip) for ip in missing], timeout=timeout)
        with self.lock:
            return {ip: self.cache.get(ip, '') for ip in ips}

    def forget(self):
        with self.lock:
            self.cache.clear()
