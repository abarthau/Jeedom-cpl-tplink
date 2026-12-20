/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 *
 * Network map: one box per adapter, and between every pair of adapters two
 * arrows (one per direction) labelled with the PHY rate of that direction.
 * No dependency: plain SVG built with the DOM (names are inserted as text, never HTML).
 */

var tplinkcplMap = (function () {
  var NS = 'http://www.w3.org/2000/svg'
  var W = 900
  var BOX_W = 170
  var BOX_H = 72

  function el(name, attrs, parent) {
    var node = document.createElementNS(NS, name)
    for (var key in attrs) {
      node.setAttribute(key, attrs[key])
    }
    if (parent) {
      parent.appendChild(node)
    }
    return node
  }

  function text(parent, x, y, value, attrs) {
    var node = el('text', Object.assign({ x: x, y: y, 'text-anchor': 'middle' }, attrs || {}), parent)
    node.textContent = value
    return node
  }

  function rateColor(rate) {
    if (rate === null) return '#95a5a6'
    if (rate >= 300) return '#27ae60'
    if (rate >= 100) return '#f39c12'
    return '#e74c3c'
  }

  /** Rate from a to b: what a says it transmits, else what b says it receives. */
  function directionalRates(links) {
    var rates = {}
    links.forEach(function (l) {
      rates[l.from + '>' + l.to] = l.tx
    })
    links.forEach(function (l) {
      var reverse = l.to + '>' + l.from
      if (!(reverse in rates)) rates[reverse] = l.rx
    })
    return rates
  }

  /** Point where the segment from the box centre towards (tx, ty) leaves the box. */
  function boxExit(cx, cy, tx, ty) {
    var dx = tx - cx
    var dy = ty - cy
    var sx = dx === 0 ? Infinity : (BOX_W / 2 + 6) / Math.abs(dx)
    var sy = dy === 0 ? Infinity : (BOX_H / 2 + 6) / Math.abs(dy)
    var s = Math.min(sx, sy)
    return { x: cx + dx * s, y: cy + dy * s }
  }

  function layout(nodes, height) {
    var cx = W / 2
    var cy = height / 2
    var n = nodes.length
    // the adapter wired to Jeedom goes first (top of the circle)
    var ordered = nodes.slice().sort(function (a, b) { return (b.local ? 1 : 0) - (a.local ? 1 : 0) })
    if (n === 1) {
      ordered[0].x = cx
      ordered[0].y = cy
    } else if (n === 2) {
      ordered[0].x = cx - 220; ordered[0].y = cy
      ordered[1].x = cx + 220; ordered[1].y = cy
    } else {
      var rx = 330
      var ry = height / 2 - BOX_H / 2 - 20
      ordered.forEach(function (node, i) {
        var angle = -Math.PI / 2 + i * 2 * Math.PI / n
        node.x = cx + rx * Math.cos(angle)
        node.y = cy + ry * Math.sin(angle)
      })
    }
    return ordered
  }

  function drawArrow(svg, a, b, rate, offset, nameA, nameB) {
    var ux = b.x - a.x
    var uy = b.y - a.y
    var len = Math.sqrt(ux * ux + uy * uy) || 1
    // perpendicular offset so the two directions run side by side
    var px = -uy / len * offset
    var py = ux / len * offset
    var start = boxExit(a.x + px, a.y + py, b.x + px, b.y + py)
    var end = boxExit(b.x + px, b.y + py, a.x + px, a.y + py)
    var color = rateColor(rate)
    var width = rate === null ? 2 : Math.max(2, Math.min(7, rate / 120))
    var markerId = 'tplinkcplArrow' + color.replace('#', '')
    var g = el('g', { class: 'tplinkcplLink' }, svg)
    el('title', {}, g).textContent = nameA + ' → ' + nameB + ' : ' + (rate === null ? '?' : rate + ' Mb/s (PHY)')
    el('line', {
      x1: start.x, y1: start.y, x2: end.x, y2: end.y,
      stroke: color, 'stroke-width': width, 'stroke-linecap': 'round', 'marker-end': 'url(#' + markerId + ')'
    }, g)
    // label in the middle, pushed outwards on the side of this direction
    // (text grows away from the line, so the two labels of a vertical link don't overlap)
    var mx = (start.x + end.x) / 2 + px * 1.4
    var my = (start.y + end.y) / 2 + py * 2.6 + 4
    text(g, mx, my, rate === null ? '?' : rate + ' Mb/s', {
      class: 'tplinkcplRate', fill: color, 'font-size': 13, 'font-weight': 'bold',
      'text-anchor': px > 2 ? 'start' : (px < -2 ? 'end' : 'middle')
    })
  }

  function render(container, topology, options) {
    options = options || {}
    container.innerHTML = ''
    var nodes = (topology.nodes || []).filter(function (n) { return n.online || n.id })
    if (nodes.length === 0) {
      var empty = document.createElement('div')
      empty.className = 'text-center'
      empty.style.padding = '20px'
      empty.textContent = options.emptyText || 'Aucun adaptateur'
      container.appendChild(empty)
      return
    }
    var height = nodes.length <= 2 ? 220 : Math.max(380, 140 + nodes.length * 45)
    var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + height, width: '100%', class: 'tplinkcplMap' }, container)
    svg.style.maxHeight = (height + 40) + 'px'

    var defs = el('defs', {}, svg)
    ;['#27ae60', '#f39c12', '#e74c3c', '#95a5a6'].forEach(function (color) {
      var m = el('marker', {
        id: 'tplinkcplArrow' + color.replace('#', ''), viewBox: '0 0 10 10', refX: 8, refY: 5,
        markerWidth: 4, markerHeight: 4, orient: 'auto-start-reverse'
      }, defs)
      el('path', { d: 'M 0 0 L 10 5 L 0 10 z', fill: color }, m)
    })

    var placed = layout(nodes, height)
    var byMac = {}
    placed.forEach(function (n) { byMac[n.mac] = n })
    var rates = directionalRates(topology.links || [])

    // links: one pair of arrows per pair of online adapters that know each other
    var done = {}
    Object.keys(rates).forEach(function (key) {
      var macs = key.split('>')
      var a = byMac[macs[0]]
      var b = byMac[macs[1]]
      var pair = [macs[0], macs[1]].sort().join('|')
      if (!a || !b || done[pair]) return
      done[pair] = true
      var ab = key in rates ? rates[key] : null
      var baKey = macs[1] + '>' + macs[0]
      var ba = baKey in rates ? rates[baKey] : null
      drawArrow(svg, a, b, ab, 7, a.name, b.name)
      drawArrow(svg, b, a, ba, 7, b.name, a.name)
    })

    // adapters
    placed.forEach(function (n) {
      var g = el('g', { class: 'tplinkcplNode', transform: 'translate(' + (n.x - BOX_W / 2) + ',' + (n.y - BOX_H / 2) + ')' }, svg)
      if (n.id && options.onClick) {
        g.style.cursor = 'pointer'
        g.addEventListener('click', function () { options.onClick(n) })
      }
      var stroke = !n.online ? '#95a5a6' : (n.local ? '#2980b9' : '#27ae60')
      el('rect', {
        width: BOX_W, height: BOX_H, rx: 10, ry: 10,
        fill: n.online ? (n.local ? 'rgba(41,128,185,0.15)' : 'rgba(39,174,96,0.10)') : 'rgba(149,165,166,0.10)',
        stroke: stroke, 'stroke-width': n.local ? 3 : 2, 'stroke-dasharray': n.online ? '' : '6 4'
      }, g)
      el('circle', { cx: 14, cy: 14, r: 5, fill: n.online ? '#2ecc71' : '#e74c3c' }, g)
      var name = n.name.length > 20 ? n.name.substr(0, 19) + '…' : n.name
      text(g, BOX_W / 2, 25, name, { 'font-size': 14, 'font-weight': 'bold', fill: 'currentColor' })
      var details = []
      if (!n.online) details.push('hors ligne')
      else {
        if (n.local) details.push('local')
        if (n.role) details.push(n.role)
      }
      if (n.model && n.model !== 'other') details.push(n.model)
      text(g, BOX_W / 2, 44, details.join(' · '), { 'font-size': 11, fill: 'currentColor', opacity: 0.75 })
      var clients = n.online && n.clients ? n.clients : []
      var count = clients.filter(function (c) { return !c.self }).length
      if (n.online) {
        text(g, BOX_W / 2, 62, count + (count > 1 ? ' appareils' : ' appareil'), {
          'font-size': 11, fill: 'currentColor', opacity: 0.75
        })
      }
      var tip = n.name + ' (' + n.mac.toUpperCase() + ')'
      clients.forEach(function (c) {
        tip += '\n  • ' + (c.name ? c.name + ' ' : '') + (c.ip || c.mac.toUpperCase())
      })
      el('title', {}, g).textContent = tip
    })
  }

  return { render: render, directionalRates: directionalRates }
})()
