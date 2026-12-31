/* This file is part of the Jeedom plugin tplinkcpl.
 * Licensed under the GNU General Public License v3 or later.
 *
 * Network map: one box per adapter, and between every pair of adapters two
 * arrows (one per direction) labelled with the PHY rate of that direction.
 * No dependency: plain SVG built with the DOM (names are inserted as text, never HTML).
 */

var tplinkcplMap = (function () {
  var NS = 'http://www.w3.org/2000/svg'
  // drawing size, set by render(): a widget is smaller, so its boxes are too (the text stays readable)
  var FULL = { w: 900, boxW: 196, boxH: 72, name: 24 }
  var COMPACT = { w: 620, boxW: 150, boxH: 54, name: 18 }
  var W, BOX_W, BOX_H

  /* Looks (colours only: the background and the names are always those of the page).
     good/mid/low: rates */
  var BASE = { dot: '#2ecc71', good: '#27ae60', mid: '#f39c12', low: '#e74c3c', off: '#95a5a6', online: '#27ae60', local: '#2980b9' }
  var SKINS = {
    auto: BASE,
    light: { good: '#1e8449', mid: '#b05f00', low: '#c0392b', off: '#7b8a8b', online: '#1e8449', local: '#1f6fa8' },
    dark: { good: '#2ecc71', mid: '#f5b041', low: '#ff6f61', off: '#8a949e', online: '#2ecc71', local: '#5dade2' },
    night: { good: '#4fd1a5', mid: '#ffc766', low: '#ff8a80', off: '#7f93b2', online: '#5b8def', local: '#7fd4ff' },
    pastel: { good: '#3f7f62', mid: '#a8681f', low: '#b5524a', off: '#9a9186', online: '#7fae96', local: '#7b93c4' },
    // blue / yellow / vermilion: told apart by colour-blind people (after Okabe-Ito)
    contrast: { good: '#56b4e9', mid: '#f0e442', low: '#ff7f2a', off: '#b0b0b0', online: '#ffffff', local: '#56b4e9' },
    contrastLight: { good: '#005a9c', mid: '#8a6d00', low: '#c43c00', off: '#6b6b6b', online: '#000000', local: '#005a9c' }
  }
  var colors = BASE
  var maskCount = 0

  /** Dark text on the page: light theme */
  function onLightTheme(node) {
    var c = (window.getComputedStyle(node).color.match(/[\d.]+/g) || [0, 0, 0]).map(Number)
    return 0.299 * c[0] + 0.587 * c[1] + 0.114 * c[2] < 128
  }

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
    if (rate === null) return colors.off
    if (rate >= 300) return colors.good
    if (rate >= 100) return colors.mid
    return colors.low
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

  /** fit: use the whole W x height area (widget of any shape) */
  function layout(nodes, height, fit) {
    var cx = W / 2
    var cy = height / 2
    var n = nodes.length
    // the adapter wired to Jeedom goes first (top of the circle)
    var ordered = nodes.slice().sort(function (a, b) { return (b.local ? 1 : 0) - (a.local ? 1 : 0) })
    if (n === 1) {
      ordered[0].x = cx
      ordered[0].y = cy
    } else if (n === 2) {
      var dx = Math.min(fit ? W * 0.32 : 220, W / 2 - BOX_W / 2 - 10)
      var dy = 0
      if (fit && W < height) { // taller than wide: one above the other
        dx = 0
        dy = height / 2 - BOX_H / 2 - 20
      }
      ordered[0].x = cx - dx; ordered[0].y = cy - dy
      ordered[1].x = cx + dx; ordered[1].y = cy + dy
    } else {
      var rx = Math.min(fit ? Infinity : 330, W / 2 - BOX_W / 2 - 10)
      var ry = height / 2 - BOX_H / 2 - 20
      ordered.forEach(function (node, i) {
        var angle = -Math.PI / 2 + i * 2 * Math.PI / n
        node.x = cx + rx * Math.cos(angle)
        node.y = cy + ry * Math.sin(angle)
      })
    }
    return ordered
  }

  /** stale: one end is offline, the rate is what the other adapter still reports */
  function arrow(a, b, rate, offset, stale) {
    var ux = b.x - a.x
    var uy = b.y - a.y
    var len = Math.sqrt(ux * ux + uy * uy) || 1
    // perpendicular offset so the two directions run side by side
    var px = -uy / len * offset
    var py = ux / len * offset
    var start = boxExit(a.x + px, a.y + py, b.x + px, b.y + py)
    var end = boxExit(b.x + px, b.y + py, a.x + px, a.y + py)
    return {
      start: start, end: end, nx: px / offset, ny: py / offset, rate: rate, stale: stale,
      color: stale ? colors.off : rateColor(rate), text: rate === null ? '?' : rate + ' Mb/s',
      title: a.name + ' → ' + b.name + ' : ' + (rate === null ? '?' : rate + ' Mb/s (PHY)') +
        (stale ? ' — un des deux adaptateurs ne répond pas : valeur signalée par l\'autre, peut-être ancienne' : '')
    }
  }

  function drawArrow(svg, l) {
    var width = l.rate === null || l.stale ? 2 : Math.max(2, Math.min(7, l.rate / 120))
    var g = el('g', { class: 'tplinkcplLink' }, svg)
    el('title', {}, g).textContent = l.title
    var attrs = {
      x1: l.start.x, y1: l.start.y, x2: l.end.x, y2: l.end.y,
      stroke: l.color, 'stroke-width': width, 'stroke-linecap': 'round', 'marker-end': 'url(#tplinkcplArrow' + l.color.replace('#', '') + ')'
    }
    if (l.stale) {
      attrs['stroke-dasharray'] = '5 5'
      attrs.opacity = 0.7
    }
    el('line', attrs, g)
  }

  function overlaps(r, list) {
    for (var i = 0; i < list.length; i++) {
      var o = list[i]
      if (r.x < o.x + o.w && r.x + r.w > o.x && r.y < o.y + o.h && r.y + r.h > o.y) return true
    }
    return false
  }

  /** Greedy placement: each rate slides along its own arrow (starting near the sender)
   *  and away from it until it touches neither an adapter nor an already placed rate.
   *  Sets l.box, returns the number of rates that found no free spot. */
  function placeLabels(labels, boxes, height) {
    var placed = []
    var crowded = 0
    var steps = [0.3, 0.42, 0.2, 0.55, 0.66, 0.12, 0.75]
    labels.forEach(function (l) {
      var w = l.text.length * 7.3 + 8
      var h = 18
      var half = Math.abs(l.nx) * w / 2 + Math.abs(l.ny) * h / 2
      var best = null
      for (var e = 0; e <= 12 && !best; e += 12) {
        for (var i = 0; i < steps.length; i++) {
          var t = steps[i]
          var cx = l.start.x + (l.end.x - l.start.x) * t + l.nx * (half + 3 + e)
          var cy = l.start.y + (l.end.y - l.start.y) * t + l.ny * (half + 3 + e)
          var r = { x: cx - w / 2, y: cy - h / 2, w: w, h: h }
          if (r.x >= 0 && r.y >= 0 && r.x + w <= W && r.y + h <= height && !overlaps(r, boxes) && !overlaps(r, placed)) {
            best = r
            break
          }
        }
      }
      if (!best) { // crowded map: keep the default spot
        crowded++
        var cx0 = l.start.x + (l.end.x - l.start.x) * 0.3 + l.nx * (half + 3)
        var cy0 = l.start.y + (l.end.y - l.start.y) * 0.3 + l.ny * (half + 3)
        best = { x: cx0 - w / 2, y: cy0 - h / 2, w: w, h: h }
      }
      placed.push(best)
      l.box = best
    })
    return crowded
  }

  function drawLabel(svg, l, mask) {
    var g = el('g', { class: 'tplinkcplRate' }, svg)
    el('title', {}, g).textContent = l.title
    // hole in the lines under the text: readable on any background
    el('rect', { x: l.box.x, y: l.box.y, width: l.box.w, height: l.box.h, rx: 4, fill: '#000' }, mask)
    text(g, l.box.x + l.box.w / 2, l.box.y + 13, l.text, { fill: l.color, 'font-size': 12.5, 'font-weight': 'bold' })
  }

  /** Places everything in a W x height area: {nodes, arrows, boxes, crowded} */
  function plan(nodes, links, height, fit) {
    var placed = layout(nodes, height, fit)
    var byMac = {}
    placed.forEach(function (n) { byMac[n.mac] = n })
    var rates = directionalRates(links)
    // one pair of arrows per pair of adapters that know each other
    var done = {}
    var arrows = []
    Object.keys(rates).forEach(function (key) {
      var macs = key.split('>')
      var a = byMac[macs[0]]
      var b = byMac[macs[1]]
      var pair = [macs[0], macs[1]].sort().join('|')
      if (!a || !b || done[pair]) return
      done[pair] = true
      var baKey = macs[1] + '>' + macs[0]
      var stale = !a.online || !b.online
      arrows.push(arrow(a, b, rates[key], 7, stale))
      arrows.push(arrow(b, a, baKey in rates ? rates[baKey] : null, 7, stale))
    })
    var boxes = placed.map(function (n) {
      return { x: n.x - BOX_W / 2 - 4, y: n.y - BOX_H / 2 - 4, w: BOX_W + 8, h: BOX_H + 8 }
    })
    return { nodes: placed, arrows: arrows, boxes: boxes, crowded: placeLabels(arrows, boxes, height) }
  }

  /** Adapters far enough from each other to show their arrows, and inside the area */
  function hasRoom(nodes, height) {
    return nodes.every(function (a, i) {
      if (a.x < BOX_W / 2 || a.x > W - BOX_W / 2 || a.y < BOX_H / 2 || a.y > height - BOX_H / 2) return false
      return nodes.slice(i + 1).every(function (b) {
        return Math.abs(a.x - b.x) >= BOX_W + 60 || Math.abs(a.y - b.y) >= BOX_H + 34
      })
    })
  }

  /** Drawing size for a widget of cw x ch pixels: the largest text whose map still fits.
   *  Sets W, returns the height. */
  function fitTo(cw, ch, nodes, links) {
    var best = null
    var scale
    for (scale = 1.3; scale > 0.3; scale *= 0.95) {
      W = cw / scale
      var p = plan(nodes, links, ch / scale, true)
      if (!hasRoom(p.nodes, ch / scale)) continue
      var score = scale / (1 + 0.15 * p.crowded)
      if (!best || score > best.score) best = { score: score, scale: scale }
    }
    scale = best ? best.scale : 0.3
    W = cw / scale
    return ch / scale
  }

  /** options: emptyText, onClick(node), skin, compact (dashboard widget: fills the container) */
  function render(container, topology, options) {
    options = options || {}
    var size = options.compact ? COMPACT : FULL
    var skin = options.skin === 'contrast' && onLightTheme(container) ? 'contrastLight' : options.skin
    colors = SKINS[skin] || BASE
    W = size.w
    BOX_W = size.boxW
    BOX_H = size.boxH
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
    var links = topology.links || []
    var height = nodes.length <= 2 ? 220 : Math.max(380, 140 + nodes.length * 45)
    var cw = container.clientWidth - 8 // side padding of the widget
    var ch = container.clientHeight
    var fit = !!options.compact && !!container.style.height && cw > 60 && ch > 60
    if (fit) height = fitTo(cw, ch, nodes, links)
    var map = plan(nodes, links, height, fit)
    var placed = map.nodes
    var svg = el('svg', { viewBox: '0 0 ' + W + ' ' + height, width: '100%', class: 'tplinkcplMap' }, container)
    if (container.style.height) svg.setAttribute('height', '100%') // fixed size (dashboard): fit in it
    else svg.style.maxHeight = (height + 40) + 'px'

    var defs = el('defs', {}, svg)
    ;[colors.good, colors.mid, colors.low, colors.off].forEach(function (color) {
      var m = el('marker', {
        id: 'tplinkcplArrow' + color.replace('#', ''), viewBox: '0 0 10 10', refX: 8, refY: 5,
        markerWidth: 4, markerHeight: 4, orient: 'auto-start-reverse'
      }, defs)
      el('path', { d: 'M 0 0 L 10 5 L 0 10 z', fill: color }, m)
    })

    var maskId = 'tplinkcplMask' + (++maskCount)
    var mask = el('mask', { id: maskId, maskUnits: 'userSpaceOnUse', x: 0, y: 0, width: W, height: height }, defs)
    el('rect', { x: 0, y: 0, width: W, height: height, fill: '#fff' }, mask)
    placed.forEach(function (n) { // lines pass behind the adapters
      el('rect', { x: n.x - BOX_W / 2, y: n.y - BOX_H / 2, width: BOX_W, height: BOX_H, rx: 10, fill: '#000' }, mask)
    })
    var lines = el('g', { mask: 'url(#' + maskId + ')' }, svg)
    map.arrows.forEach(function (l) { drawArrow(lines, l) })

    // adapters
    placed.forEach(function (n) {
      var g = el('g', { class: 'tplinkcplNode', transform: 'translate(' + (n.x - BOX_W / 2) + ',' + (n.y - BOX_H / 2) + ')' }, svg)
      if (n.id && options.onClick) {
        g.style.cursor = 'pointer'
        g.addEventListener('click', function () { options.onClick(n) })
      }
      var stroke = !n.online ? colors.off : (n.local ? colors.local : colors.online)
      el('rect', {
        width: BOX_W, height: BOX_H, rx: 10, ry: 10,
        fill: stroke, 'fill-opacity': n.online && n.local ? 0.15 : 0.1,
        stroke: stroke, 'stroke-width': n.local ? 3 : 2, 'stroke-dasharray': n.online ? '' : '6 4'
      }, g)
      el('circle', { cx: 12, cy: 12, r: 5, fill: n.online ? (colors.dot || colors.good) : colors.low }, g)
      var name = n.name.length > size.name ? n.name.substr(0, size.name - 1) + '…' : n.name
      text(g, BOX_W / 2 + (options.compact ? 7 : 4), options.compact ? 20 : 27, name, { 'font-size': options.compact ? 13 : 13.5, 'font-weight': 'bold', fill: 'currentColor' })
      var details = []
      if (!n.online) details.push('hors ligne')
      else {
        if (n.local) details.push('local')
        if (n.role) details.push(n.role)
      }
      if (n.model && n.model !== 'other' && !options.compact) details.push(n.model)
      text(g, BOX_W / 2, options.compact ? 34 : 44, details.join(' · '), { 'font-size': 11, fill: 'currentColor', opacity: 0.75 })
      var clients = n.online && n.clients ? n.clients : []
      var count = clients.filter(function (c) { return !c.self }).length
      if (n.online) {
        text(g, BOX_W / 2, options.compact ? 47 : 62, count + (count > 1 ? ' appareils' : ' appareil'), {
          'font-size': 11, fill: 'currentColor', opacity: 0.75
        })
      }
      var tip = n.name + ' (' + n.mac.toUpperCase() + ')'
      clients.forEach(function (c) {
        tip += '\n  • ' + (c.name ? c.name + ' ' : '') + (c.ip || c.mac.toUpperCase())
      })
      el('title', {}, g).textContent = tip
    })

    // rates last, on top of everything
    map.arrows.forEach(function (l) { drawLabel(svg, l, mask) })
  }

  /** Everything but the title bar, which a Design can hide */
  function fillWidget(container) {
    var body = container.parentNode
    var title = body.parentNode.querySelector('.widget-name')
    if (body.style.height) body.style.height = 'calc(100% - ' + ((title ? title.offsetHeight : 0) + 6) + 'px)'
  }

  /** Dashboard widget: the topology comes base64-encoded with the widget HTML (see core/template) */
  function renderWidget(container, timeNode, clickable) {
    var topology = JSON.parse(window.atob(container.getAttribute('data-topology')))
    fillWidget(container)
    draw()
    // the widget can be resized (dashboard edit mode, Design), or be hidden when first drawn
    if (window.ResizeObserver) {
      var size = container.clientWidth + 'x' + container.clientHeight
      var observer = new ResizeObserver(function () {
        if (!document.body.contains(container)) return observer.disconnect()
        fillWidget(container)
        var now = container.clientWidth + 'x' + container.clientHeight
        if (now === size) return
        size = now
        draw()
      })
      observer.observe(container)
    }

    function draw() { render(container, topology, {
      compact: true,
      skin: container.getAttribute('data-skin'),
      emptyText: '{{Aucun scan pour le moment}}',
      onClick: !clickable ? null : function (node) {
        window.location.href = 'index.php?v=d&m=tplinkcpl&p=tplinkcpl&id=' + node.id
      }
    }) }
    if (topology.time) {
      var date = new Date(topology.time * 1000)
      var today = date.toDateString() === new Date().toDateString()
      timeNode.textContent = '{{Dernier scan}} ' + (today ? date.toLocaleTimeString() : date.toLocaleString())
    }
  }

  return { render: render, renderWidget: renderWidget, directionalRates: directionalRates }
})()
