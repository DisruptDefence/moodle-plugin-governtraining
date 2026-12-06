/* generated from app-skeleton-kit frontend/training/player/gtplayer.js, sha256 9b5da1acf37ab6dcd4552193343855cba2f8e0cb480e19cdde6e1028d9d810b2, kit 0.250.1: do not edit */
/* © 2026 Martin Simard. Proprietary and confidential.
 * GTPlayer: the one player of the Training Builder's slide HTML (kit app-skeleton-kit, `frontend/training/player`).
 * The quick checks (moved from the Moodle theme), the scenes (beats, a camera that moves the SVG viewBox, packets on moving
 * links, the cut-the-link toggle, click-to-answer and sorting steps; ungraded, nothing stored), the deck calls (`enter`, `leave`, `step`), `fit` and `theme`.
 * Plain ES2017 in one IIFE that sets window.GTPlayer, so Moodle can load it as a file and the builder can import it.
 * It builds the page with createElement and textContent only, and touches no network, no storage, no cookie. */
(function () {
  'use strict';
  if (typeof window === 'undefined' || typeof document === 'undefined') { return; }

  // Build stamp: the first 8 hex digits of sha256(gtplayer.js with this value set to 00000000, then gtplayer.css).
  // `tools/gen_player_fixtures.py --stamp` writes it; `--check` fails when it is stale.
  var BUILD = '9d63a5e5';
  var VERSION = '1.0.0+' + BUILD;
  var CAMERA_MS = 450;        // owner 2026-12-06; the one constant to change
  var MARGIN = 0.06;          // camera margin around the focus box, each side
  var SPEED = 180;            // packet speed, canvas units per second
  var ID = /^[a-z][a-z0-9_-]{0,23}$/;
  // The "one laptop screen" stage a slide is measured on: the theme deck's slide box (inner size and computed font) read in
  // the Moodle sandbox at 1366x768, 2026-12-06 (theme_raptor: 957 x 469 px, 18.44 px type, padding 2.4rem 4rem).
  var REFERENCE = {width: 957, height: 469, fontPx: 18};
  var WORDS = {
    en: {check: 'Check answer', retry: 'Try again', ok: 'That is right.', no: 'Not quite. Try again.',
      next: 'Next beat', prev: 'Previous beat', beat: 'Beat {n} of {m}', good: 'Correct', bad: 'Not this one',
      pick: 'Pick a card first.', all: 'All placed.', togo: '{n} to go'},
    fr: {check: 'Vérifier la réponse', retry: 'Réessayer', ok: 'C’est exact.', no: 'Pas tout à fait. Essayez encore.',
      next: 'Étape suivante', prev: 'Étape précédente', beat: 'Étape {n} sur {m}', good: 'Exact', bad: 'Pas celle-ci',
      pick: 'Choisissez d’abord une carte.', all: 'Tout est placé.', togo: '{n} à placer'}
  };

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) { n.className = cls; }
    if (text) { n.textContent = text; }
    return n;
  }

  // The language of an element: the nearest lang attribute, crossing a shadow root up to its host.
  function langOf(node) {
    var n = node;
    while (n) {
      if (n.getAttribute) {
        var l = n.getAttribute('lang');
        if (l) { return /^fr/i.test(l) ? 'fr' : 'en'; }
      }
      n = n.parentNode || n.host || null;
    }
    return /^fr/i.test(document.documentElement.lang || '') ? 'fr' : 'en';
  }

  // Slides a host has fitted, with the options of the last fit: a change inside one (a beat, the toggle, an answer) fits it again.
  var fitted = typeof WeakMap === 'function' ? new WeakMap() : null;
  function refit(node) {
    if (!fitted) { return; }
    for (var n = node; n && n.nodeType === 1; n = n.parentNode) {
      if (fitted.has(n)) { fit(n, fitted.get(n), true); return; }
    }
  }

  function enhanceCheck(box) {
    var opts = box.querySelectorAll('.gt-check-options > li');
    var key = box.querySelectorAll('.gt-check-key > li');
    var list = box.querySelector('.gt-check-options');
    var answer = box.querySelector('.gt-check-answer');
    if (!list || !answer || !opts.length || opts.length !== key.length || box.getAttribute('data-gt-ready')) { return; }
    box.setAttribute('data-gt-ready', '1');
    var G = WORDS[langOf(box)];
    var multi = box.getAttribute('data-gt-check') === 'multi';
    var explain = answer.querySelector('.gt-check-explain');
    var hint = box.querySelector('.gt-check-hint'), label = box.querySelector('.gt-check-label');
    var data = Array.prototype.map.call(opts, function (li, i) {
      var fb = key[i].querySelector('.gt-fb');
      return {text: li.textContent, right: key[i].classList.contains('gt-right'), fb: fb ? fb.cloneNode(true) : null};
    });
    answer.hidden = true;
    list.hidden = true;
    var group = el('div', 'gt-ui');
    group.setAttribute('role', multi ? 'group' : 'radiogroup');
    var q = box.querySelector('.gt-check-q');
    if (q) { group.setAttribute('aria-label', q.textContent.trim()); }
    var btns = data.map(function (d) {
      var b = el('button', 'gt-opt');
      b.type = 'button';
      b.setAttribute('role', multi ? 'checkbox' : 'radio');
      b.setAttribute('aria-checked', 'false');
      b.appendChild(el('span', 'gt-mark'));
      b.appendChild(el('span', 'gt-txt', d.text));
      group.appendChild(b);
      return b;
    });
    var out = el('div', 'gt-result');
    out.setAttribute('role', 'status');
    out.setAttribute('aria-live', 'polite');
    var go = el('button', 'gt-btn gt-btn-primary gt-go', G.check);
    go.type = 'button';
    go.disabled = true;
    var again = el('button', 'gt-btn gt-again', G.retry);
    again.type = 'button';
    again.hidden = true;
    var done = false;
    var picked = function () { return btns.filter(function (b) { return b.getAttribute('aria-checked') === 'true'; }); };
    var grade = function () {
      done = true;
      var ok = true, said = [];
      btns.forEach(function (b, i) {
        var on = b.getAttribute('aria-checked') === 'true';
        if (on !== data[i].right) { ok = false; }
        b.disabled = true;
        b.style.minHeight = '0'; // an answered option is compact whatever the host's minimum, so the result fits the slide
        b.style.padding = '.15em 1em';
        if (on) {
          b.classList.add(data[i].right ? 'gt-is-right' : 'gt-is-wrong');
          if (data[i].fb) { said.push(data[i].fb); }
        }
      });
      out.textContent = '';
      out.className = 'gt-result ' + (ok ? 'gt-ok' : 'gt-bad');
      out.appendChild(el('strong', '', (ok ? '✓ ' : '✗ ') + (ok ? G.ok : G.no)));
      said.forEach(function (n) {
        var p = el('p', 'gt-fb');
        while (n.firstChild) { p.appendChild(n.firstChild); }
        out.appendChild(p);
      });
      if (ok && explain) { out.appendChild(explain.cloneNode(true)); }
      if (hint) { hint.hidden = true; }
      if (label) { label.hidden = true; }
      go.hidden = true;
      again.hidden = false;
      if (!ok) { again.focus(); }
      refit(box);
    };
    var reset = function () {
      done = false;
      btns.forEach(function (b) {
        b.disabled = false;
        b.style.minHeight = b.style.padding = '';
        b.setAttribute('aria-checked', 'false');
        b.classList.remove('gt-is-right', 'gt-is-wrong');
      });
      out.textContent = '';
      out.className = 'gt-result';
      go.hidden = !multi;
      go.disabled = true;
      again.hidden = true;
      if (hint) { hint.hidden = false; }
      if (label) { label.hidden = false; }
      btns[0].focus();
      refit(box);
    };
    btns.forEach(function (b) {
      b.addEventListener('click', function () {
        if (done) { return; }
        if (multi) {
          b.setAttribute('aria-checked', b.getAttribute('aria-checked') === 'true' ? 'false' : 'true');
          go.disabled = !picked().length;
        } else {
          b.setAttribute('aria-checked', 'true');
          grade();
        }
      });
    });
    go.hidden = !multi;
    go.addEventListener('click', function () { if (picked().length) { grade(); } });
    again.addEventListener('click', reset);
    var actions = el('div', 'gt-actions');
    actions.appendChild(go);
    actions.appendChild(again);
    list.parentNode.insertBefore(group, list);
    group.parentNode.insertBefore(actions, hint || answer);
    group.parentNode.insertBefore(out, hint || answer);
    // The deck's own keys (arrows, space, F) must not fire while a person answers.
    box.addEventListener('keydown', function (e) {
      if (/^(Arrow|Page|Home|End|f$|F$)/.test(e.key) || e.key === ' ') { e.stopPropagation(); }
    });
  }

  // ---- scenes ---------------------------------------------------------------------------------------------------------
  function reduced() {
    return !!(typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }
  // A space-separated list of ids; anything that is not an id is dropped.
  function idList(v) {
    var out = [];
    String(v || '').split(/\s+/).forEach(function (t) { if (ID.test(t) && out.indexOf(t) < 0) { out.push(t); } });
    return out;
  }
  function parseBox(v) {
    var m = /^(-?\d{1,5}) (-?\d{1,5}) (\d{1,5}) (\d{1,5})$/.exec(String(v || ''));
    return m && +m[3] > 0 && +m[4] > 0 ? [+m[1], +m[2], +m[3], +m[4]] : null;
  }
  function round2(n) { return Math.round(n * 100) / 100; }
  // The polyline of a link (the renderer writes "M x y L x y ..."), with its length.
  function parsePath(d) {
    var n = (String(d || '').match(/-?\d+(?:\.\d+)?/g) || []).map(Number), pts = [], len = 0;
    for (var i = 0; i + 1 < n.length; i += 2) { pts.push([n[i], n[i + 1]]); }
    for (var j = 1; j < pts.length; j++) { len += Math.hypot(pts[j][0] - pts[j - 1][0], pts[j][1] - pts[j - 1][1]); }
    return {pts: pts, len: len};
  }
  function pointAt(p, s) {
    for (var i = 1; i < p.pts.length; i++) {
      var a = p.pts[i - 1], b = p.pts[i], l = Math.hypot(b[0] - a[0], b[1] - a[1]);
      if (s <= l || i === p.pts.length - 1) {
        var k = l ? Math.min(1, s / l) : 0;
        return [a[0] + (b[0] - a[0]) * k, a[1] + (b[1] - a[1]) * k];
      }
      s -= l;
    }
    return p.pts[0] || [0, 0];
  }
  function gap(v, lo, hi) { return v < lo ? lo - v : (v > hi ? v - hi : 0); }
  function add(list, cls, on) {
    Array.prototype.forEach.call(list, function (n) { if (on) { n.classList.add(cls); } else { n.classList.remove(cls); } });
  }

  function enhanceScene(fig) {
    if (fig.getAttribute('data-gt-ready')) { return; }
    var svg = fig.querySelector('svg.gt-canvas'), ol = fig.querySelector('ol.gt-beats');
    if (!ol || (!svg && fig.getAttribute('data-gt-scene') !== 'sort')) { return; }
    var beats = [];
    Array.prototype.forEach.call(ol.children, function (li) {
      var id = li.getAttribute('data-gt-id');
      if (li.tagName !== 'LI' || !ID.test(id || '')) { return; }
      var t = null;
      if (li.getAttribute('data-gt-do') === 'toggle') {
        var tg = li.querySelector('.gt-toggle'), off = li.querySelector('.gt-said-off'), on = li.querySelector('.gt-said-on');
        if (tg && off && on) {
          t = {links: idList(li.getAttribute('data-gt-links')), dim: idList(li.getAttribute('data-gt-dim')),
            alive: idList(li.getAttribute('data-gt-alive')), offLabel: tg.getAttribute('data-gt-off') || '',
            onLabel: tg.getAttribute('data-gt-on') || '', saidOff: off.textContent, saidOn: on.textContent};
        }
      }
      var cap = li.querySelector('.gt-caption'), note = li.querySelector('.gt-note'), sh = li.getAttribute('data-gt-show');
      var ask = null, sort = null, pr = li.querySelector('.gt-ask'), kind = li.getAttribute('data-gt-do');
      if (kind === 'ask') {
        var rt = li.querySelector('.gt-right'), ans = li.getAttribute('data-gt-answer') || '', wr = {};
        Array.prototype.forEach.call(li.querySelectorAll('.gt-wrongs > li[data-gt-id]'), function (w) {
          var sp = w.querySelector('span'), k = w.getAttribute('data-gt-id');
          if (ID.test(k) && sp) { wr[k] = sp.textContent; }
        });
        if (rt && ID.test(ans)) { ask = {prompt: pr ? pr.textContent : '', answer: ans, right: rt.textContent, wrong: wr}; }
      } else if (kind === 'sort') {
        var items = [];
        Array.prototype.forEach.call(li.querySelectorAll('.gt-cards > li[data-gt-id][data-gt-target]'), function (c) {
          if (ID.test(c.getAttribute('data-gt-id')) && ID.test(c.getAttribute('data-gt-target'))) {
            items.push({id: c.getAttribute('data-gt-id'), target: c.getAttribute('data-gt-target'), text: c.textContent});
          }
        });
        if (items.length) { sort = {prompt: pr ? pr.textContent : '', items: items}; }
      }
      beats.push({focus: li.getAttribute('data-gt-focus') || 'all', show: sh === null ? null : idList(sh), toggle: t, ask: ask, sort: sort,
        caption: cap ? cap.textContent : '', note: note ? note.textContent : ''});
    });
    if (!beats.length) { return; }
    fig.setAttribute('data-gt-ready', '1');
    var G = WORDS[langOf(fig)];
    var home = parseBox(((svg && svg.getAttribute('viewBox')) || '').replace(/\s+/g, ' ').trim()) || [0, 0, 1600, 900];
    var regions = {}, links = {}, labels = [], root = svg || fig;
    Array.prototype.forEach.call(root.querySelectorAll('[data-gt-id][data-gt-box], .gt-bucket[data-gt-id]'), function (g) {
      var id = g.getAttribute('data-gt-id'), box = parseBox(g.getAttribute('data-gt-box'));
      if (ID.test(id) && (box || g.classList.contains('gt-bucket'))) { regions[id] = {g: g, box: box}; }
    });
    var arrows = root.querySelectorAll('.gt-arrow[data-gt-link]');
    Array.prototype.forEach.call(root.querySelectorAll('path.gt-link[data-gt-id]'), function (p) {
      var id = p.getAttribute('data-gt-id');
      if (!ID.test(id)) { return; }
      var geo = parsePath(p.getAttribute('d')), xs = geo.pts.map(function (q) { return q[0]; }), ys = geo.pts.map(function (q) { return q[1]; });
      links[id] = {path: p, geo: geo, flow: p.getAttribute('data-gt-flow') === '1', from: p.getAttribute('data-gt-from'),
        to: p.getAttribute('data-gt-to'), bb: [Math.min.apply(null, xs), Math.min.apply(null, ys), Math.max.apply(null, xs), Math.max.apply(null, ys)],
        arrows: Array.prototype.filter.call(arrows, function (a) { return a.getAttribute('data-gt-link') === id; }), packets: []};
    });
    // A link label has no id of its own: it belongs to the link whose line is nearest to it.
    Array.prototype.forEach.call(root.querySelectorAll('.gt-link-label'), function (t) {
      var x = +t.getAttribute('x'), y = +t.getAttribute('y'), best = null, bd = 1e9;
      Object.keys(links).forEach(function (id) {
        var b = links[id].bb, d = Math.hypot(gap(x, b[0], b[2]), gap(y, b[1], b[3]));
        if (d < bd) { bd = d; best = id; }
      });
      labels.push({node: t, link: best});
    });

    var st = {fig: fig, svg: svg, index: 0, cut: false, visible: false, vb: home.slice(), cam: null, raf: 0, last: 0, dist: 0};
    fig._gtScene = st;
    st.count = beats.length;

    var ui = el('div', 'gt-ui gt-beatbar');
    var live = el('div', 'gt-live');
    live.setAttribute('role', 'status');
    live.setAttribute('aria-live', 'polite');
    var capEl = el('p', 'gt-caption'), noteEl = el('p', 'gt-note'), saysEl = el('p', 'gt-says');
    live.appendChild(capEl);
    live.appendChild(noteEl);
    live.appendChild(saysEl);
    var tog = el('button', 'gt-btn gt-btn-primary gt-toggle-btn');
    tog.type = 'button';
    tog.hidden = true;
    var nav = el('div', 'gt-beatnav');
    var prev = el('button', 'gt-btn gt-prev', '‹'), next = el('button', 'gt-btn gt-next', '›'), cnt = el('span', 'gt-count');
    prev.type = 'button';
    next.type = 'button';
    prev.setAttribute('aria-label', G.prev);
    next.setAttribute('aria-label', G.next);
    nav.appendChild(prev);
    nav.appendChild(cnt);
    nav.appendChild(next);
    // The click-to-answer and sorting steps: a prompt, the cards of a sort, and "Try again" once it is done.
    var ix = el('div', 'gt-ui gt-ix'), prompt = el('p', 'gt-prompt'), cardbox = el('div', 'gt-cardlist'), retry = el('button', 'gt-btn gt-retry', G.retry);
    retry.type = 'button';
    cardbox.setAttribute('role', 'group');
    ix.appendChild(prompt);
    ix.appendChild(cardbox);
    ix.appendChild(retry);
    ix.hidden = true;
    ui.appendChild(live);
    ui.appendChild(ix);
    ui.appendChild(tog);
    ui.appendChild(nav);
    ol.hidden = true;
    ol.parentNode.insertBefore(ui, ol);

    function setVB(v) { st.vb = v.slice(); if (svg) { svg.setAttribute('viewBox', v.join(' ')); } }
    function target(b) {
      var r = b.focus !== 'all' && fig.getAttribute('data-gt-scene') !== 'compare' && regions[b.focus];
      if (!r || !r.box || !svg) { return home; }
      var w = r.box[2] * (1 + 2 * MARGIN), h = r.box[3] * (1 + 2 * MARGIN), cx = r.box[0] + r.box[2] / 2, cy = r.box[1] + r.box[3] / 2;
      var rect = svg.getBoundingClientRect(), aspect = rect && rect.width > 0 && rect.height > 0 ? rect.width / rect.height : 16 / 9;
      if (w / h < aspect) { w = h * aspect; } else { h = w / aspect; }
      if (w >= home[2] || h >= home[3]) { return home; }
      var x = Math.min(Math.max(cx - w / 2, home[0]), home[0] + home[2] - w), y = Math.min(Math.max(cy - h / 2, home[1]), home[1] + home[3] - h);
      return [round2(x), round2(y), round2(w), round2(h)];
    }
    function schedule() { if (!st.raf) { st.raf = window.requestAnimationFrame(tick); } }
    function tick(ts) {
      st.raf = 0;
      var c = st.cam;
      if (c) {
        if (c.t0 === null) { c.t0 = ts; }
        var p = Math.min(1, Math.max(0, (ts - c.t0) / CAMERA_MS)), e = 1 - Math.pow(1 - p, 3);
        if (p >= 1) { st.cam = null; setVB(c.to); } else { setVB(c.from.map(function (f, i) { return round2(f + (c.to[i] - f) * e); })); }
      }
      var ps = packets();
      if (ps.length && st.visible) {
        st.dist += st.last ? SPEED * Math.min(0.1, (ts - st.last) / 1000) : 0;
        st.last = ts;
        ps.forEach(placePacket);
      }
      if (st.cam || (ps.length && st.visible)) { schedule(); } else { st.last = 0; }
    }
    function camera(to, instant) {
      if (st.raf) { window.cancelAnimationFrame(st.raf); st.raf = 0; }
      st.cam = null;
      if (instant || reduced() || typeof window.requestAnimationFrame !== 'function') { setVB(to); } else { st.cam = {from: st.vb.slice(), to: to.slice(), t0: null}; }
      if (st.cam || packets().length) { schedule(); }
    }
    function packets() {
      var out = [];
      Object.keys(links).forEach(function (id) { out = out.concat(links[id].packets); });
      return out;
    }
    function placePacket(k) {
      var s = (st.dist + k.off) % (k.link.geo.len || 1), q = pointAt(k.link.geo, s);
      k.node.setAttribute('cx', round2(q[0]));
      k.node.setAttribute('cy', round2(q[1]));
    }
    function clearPackets() {
      packets().forEach(function (k) { if (k.node.parentNode) { k.node.parentNode.removeChild(k.node); } });
      Object.keys(links).forEach(function (id) { links[id].packets = []; });
    }
    function linkOff(l) {
      return !!(l.path.classList.contains('gt-off') || l.path.classList.contains('gt-cut'));
    }
    function syncPackets() {
      clearPackets();
      if (!st.visible || reduced()) { return; }
      Object.keys(links).forEach(function (id) {
        var l = links[id];
        if (!l.flow || linkOff(l) || l.geo.len < 20) { return; }
        var n = 1 + Math.floor(l.geo.len / 400);
        for (var i = 0; i < n; i++) {
          var c = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
          c.setAttribute('class', 'gt-packet');
          c.setAttribute('r', '9');
          l.path.parentNode.appendChild(c);
          var k = {node: c, link: l, off: l.geo.len * i / n};
          l.packets.push(k);
          placePacket(k);
        }
      });
      if (packets().length) { schedule(); }
    }
    function applyToggle(b) {
      var t = b.toggle;
      Object.keys(links).forEach(function (id) {
        var on = !!(t && st.cut && t.links.indexOf(id) >= 0);
        add([links[id].path], 'gt-cut', on);
        add(links[id].arrows, 'gt-cut', on);
      });
      Object.keys(regions).forEach(function (id) {
        add([regions[id].g], 'gt-dim', !!(t && st.cut && t.dim.indexOf(id) >= 0));
        add([regions[id].g], 'gt-alive', !!(t && st.cut && t.alive.indexOf(id) >= 0));
      });
      if (t) {
        tog.textContent = st.cut ? t.onLabel : t.offLabel;
        tog.setAttribute('aria-pressed', st.cut ? 'true' : 'false');
      }
    }
    // ---- click to answer, and sorting (ungraded: the answers are in the HTML, nothing is stored) ----
    var marks = [], ixState = {done: false, sel: null, left: 0, onpick: null};
    function says(t) { saysEl.textContent = t; saysEl.hidden = !t; refit(fig); }
    function nameOf(g) {
      var t = g.querySelector('.gt-label, .gt-col-label, .gt-spot-label, .gt-row-label, .gt-bucket-label');
      if (!t) { return g.getAttribute('data-gt-id'); }
      var parts = t.querySelectorAll('tspan');
      return parts.length ? Array.prototype.map.call(parts, function (p) { return p.textContent; }).join(' ') : t.textContent;
    }
    function clearMarks() {
      marks.forEach(function (m) { if (m.parentNode) { m.parentNode.removeChild(m); } });
      marks = [];
      Object.keys(regions).forEach(function (id) { regions[id].g.classList.remove('gt-hit', 'gt-miss'); });
    }
    // A mark is a status word beside the colour: "✓ Correct" or "✗ Not this one", at the top of the part.
    function mark(id, ok) {
      var r = regions[id];
      if (!r) { return; }
      var word = (ok ? '✓ ' : '✗ ') + (ok ? G.good : G.bad), n;
      r.g.classList.add(ok ? 'gt-hit' : 'gt-miss');
      if (r.box) {
        var spot = r.g.classList.contains('gt-spot');
        n = document.createElementNS('http://www.w3.org/2000/svg', 'text');
        n.setAttribute('x', spot ? r.box[0] + r.box[2] / 2 : r.box[0] + r.box[2] - 16);
        n.setAttribute('y', r.box[1] + (spot ? 40 : 44));
        n.setAttribute('text-anchor', spot ? 'middle' : 'end');
        n.textContent = word;
      } else { n = el('span', '', word); }
      n.setAttribute('class', 'gt-mark-w ' + (ok ? 'gt-mw-ok' : 'gt-mw-bad'));
      r.g.appendChild(n);
      marks.push(n);
    }
    function pickable(ids) {
      Object.keys(regions).forEach(function (id) {
        var g = regions[id].g, on = ids.indexOf(id) >= 0;
        if (on) {
          g.setAttribute('role', 'button');
          g.setAttribute('tabindex', '0');
          g.setAttribute('aria-label', nameOf(g));
        } else { g.removeAttribute('role'); g.removeAttribute('tabindex'); g.removeAttribute('aria-label'); }
        add([g], 'gt-pick', on);
      });
    }
    function endIx() {
      clearMarks();
      pickable([]);
      ixState = {done: false, sel: null, left: 0, onpick: null};
      cardbox.textContent = '';
      Object.keys(regions).forEach(function (id) {
        var slot = regions[id].g.querySelector('.gt-slot');
        if (slot) { slot.textContent = ''; }
      });
      ix.hidden = true;
      retry.hidden = true;
      fig.classList.remove('gt-asking');
      Object.keys(regions).forEach(function (id) { regions[id].g.classList.remove('gt-sel'); });
    }
    function startAsk(a) {
      ix.hidden = false;
      prompt.textContent = a.prompt;
      prompt.hidden = !a.prompt;
      cardbox.hidden = true;
      retry.hidden = true;
      fig.classList.add('gt-asking');
      pickable(Object.keys(regions));
      ixState.onpick = function (id) {
        if (ixState.done) { return; }
        clearMarks();
        if (id === a.answer) {
          ixState.done = true;
          mark(id, true);
          retry.hidden = false;
          prompt.hidden = true; // done: the answer is said below, and the room is needed
          says('✓ ' + a.right);
          fig.classList.remove('gt-asking');
        } else {
          mark(id, false);
          says('✗ ' + (a.wrong[id] || G.no));
        }
      };
    }
    function startSort(so) {
      ix.hidden = false;
      prompt.textContent = so.prompt;
      prompt.hidden = !so.prompt;
      cardbox.hidden = false;
      cardbox.setAttribute('aria-label', so.prompt || beats[st.index].caption);
      retry.hidden = true;
      var items = so.items.filter(function (it) { return regions[it.target]; }), cards = [];
      ixState.left = items.length;
      pickable(items.map(function (it) { return it.target; }));
      items.forEach(function (it) {
        var c = el('button', 'gt-btn gt-card', it.text);
        c.type = 'button';
        c.setAttribute('aria-pressed', 'false');
        c.addEventListener('click', function () {
          if (c.disabled) { return; }
          cards.forEach(function (o) { o.setAttribute('aria-pressed', 'false'); o.classList.remove('gt-sel', 'gt-no'); });
          c.setAttribute('aria-pressed', 'true');
          c.classList.add('gt-sel');
          ixState.sel = {card: c, item: it};
        });
        cards.push(c);
        cardbox.appendChild(c);
      });
      ixState.onpick = function (id) {
        clearMarks();
        var sel = ixState.sel;
        if (!sel) { says(G.pick); return; }
        ixState.sel = null;
        sel.card.setAttribute('aria-pressed', 'false');
        sel.card.classList.remove('gt-sel');
        if (sel.item.target !== id) { sel.card.classList.add('gt-no'); mark(id, false); says('✗ ' + G.no); return; }
        var slot = regions[id].g.querySelector('.gt-slot');
        sel.card.disabled = true;
        sel.card.classList.add('gt-done');
        sel.card.textContent = '✓ ' + sel.item.text;
        if (slot) { slot.appendChild(sel.card); }
        mark(id, true);
        ixState.left--;
        retry.hidden = ixState.left > 0;
        prompt.hidden = ixState.left === 0;
        says('✓ ' + (ixState.left ? sel.item.text + ' · ' + G.togo.replace('{n}', ixState.left) : G.all));
      };
    }
    // A hotspot with no question: a spot says what it is.
    function startExplore() {
      var spots = Object.keys(regions).filter(function (id) { return regions[id].g.classList.contains('gt-spot'); });
      if (!spots.length) { return; }
      pickable(spots);
      ixState.onpick = function (id) {
        spots.forEach(function (k) { add([regions[k].g], 'gt-sel', k === id); });
        says(nameOf(regions[id].g) + ': ' + (regions[id].g.getAttribute('data-gt-text') || ''));
      };
    }
    function startIx(b) {
      endIx();
      if (b.ask) { startAsk(b.ask); } else if (b.sort) { startSort(b.sort); } else { startExplore(); }
    }
    Object.keys(regions).forEach(function (id) {
      var g = regions[id].g;
      g.addEventListener('click', function () { if (ixState.onpick && g.classList.contains('gt-pick')) { ixState.onpick(id); } });
      g.addEventListener('keydown', function (e) {
        if (e.target === g && g.classList.contains('gt-pick') && (e.key === 'Enter' || e.key === ' ') && ixState.onpick) {
          e.preventDefault();
          e.stopPropagation();
          ixState.onpick(id);
        }
      });
    });
    // While a card is picked the deck's keys wait.
    fig.addEventListener('keydown', function (e) {
      if (ixState.sel && (/^(Arrow|Page|Home|End|f$|F$)/.test(e.key) || e.key === ' ')) { e.stopPropagation(); }
    });
    retry.addEventListener('click', function () {
      var b = beats[st.index];
      says('');
      startIx(b);
      if (ixState.onpick) { var f = cardbox.firstChild || fig.querySelector('.gt-pick'); if (f && f.focus) { f.focus(); } }
    });

    function show(i, instant) {
      st.index = i;
      st.cut = false;
      var b = beats[i];
      Object.keys(regions).forEach(function (id) {
        add([regions[id].g], 'gt-off', !!(b.show && b.show.indexOf(id) < 0));
        add([regions[id].g], 'gt-focus', b.focus !== 'all' && b.focus === id);
      });
      Object.keys(links).forEach(function (id) {
        var l = links[id], gone = !!((regions[l.from] && regions[l.from].g.classList.contains('gt-off')) ||
          (regions[l.to] && regions[l.to].g.classList.contains('gt-off')));
        add([l.path], 'gt-off', gone);
        add(l.arrows, 'gt-off', gone);
      });
      // A link label follows its link, and goes while the camera is on a region and the label would be cut by the frame.
      var to = target(b);
      labels.forEach(function (lb) {
        var x = +lb.node.getAttribute('x'), y = +lb.node.getAttribute('y');
        // What the frame shows: the camera box widened (or heightened) to the canvas's shape, around its centre.
        var k = Math.max(to[2] / home[2], to[3] / home[3]), fw = home[2] * k, fh = home[3] * k;
        var fx = to[0] + (to[2] - fw) / 2, fy = to[1] + (to[3] - fh) / 2;
        var cut = to !== home && (x < fx || x > fx + fw || y < fy || y > fy + fh);
        add([lb.node], 'gt-off', cut || !!(lb.link && links[lb.link].path.classList.contains('gt-off')));
      });
      capEl.textContent = b.caption;
      noteEl.textContent = b.note;
      noteEl.hidden = !b.note;
      saysEl.textContent = '';
      saysEl.hidden = true;
      startIx(b);
      tog.hidden = !b.toggle;
      applyToggle(b);
      cnt.textContent = (i + 1) + ' / ' + beats.length;
      cnt.setAttribute('aria-label', G.beat.replace('{n}', i + 1).replace('{m}', beats.length));
      prev.disabled = i === 0;
      next.disabled = i === beats.length - 1;
      camera(to, instant);
      syncPackets();
      refit(fig);
      fig.dispatchEvent(new CustomEvent('gt:beat', {bubbles: true, detail: {index: i, count: beats.length}}));
    }
    st.show = show;
    st.sync = syncPackets;
    st.stop = function () {
      if (st.raf) { window.cancelAnimationFrame(st.raf); st.raf = 0; }
      if (st.cam) { setVB(st.cam.to); st.cam = null; }
      clearPackets();
      st.last = 0;
    };
    st.move = function (dir) {
      var n = st.index + dir;
      if (n < 0 || n >= beats.length) { return false; }
      show(n, false);
      return true;
    };
    tog.addEventListener('click', function () {
      var t = beats[st.index].toggle;
      if (!t) { return; }
      st.cut = !st.cut;
      applyToggle(beats[st.index]);
      saysEl.textContent = st.cut ? t.saidOff : t.saidOn;
      saysEl.hidden = false;
      syncPackets();
      refit(fig);
    });
    prev.addEventListener('click', function () { st.move(-1); });
    next.addEventListener('click', function () { st.move(1); });
    // The deck's own keys must not fire while a person works the controls; the arrows step the beats, and pass on at the ends.
    ui.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') {
        if (st.move(e.key === 'ArrowRight' ? 1 : -1)) { e.preventDefault(); e.stopPropagation(); }
      } else if (/^(Arrow|Page|Home|End|f$|F$)/.test(e.key) || e.key === ' ') { e.stopPropagation(); }
    });
    show(0, true);
  }

  function scenesIn(slide) {
    var list = slide && slide.querySelectorAll ? Array.prototype.slice.call(slide.querySelectorAll('.gt-scene')) : [];
    if (slide && slide.matches && slide.matches('.gt-scene')) { list.unshift(slide); }
    return list;
  }
  // A slide becomes visible: every scene in it starts again at its first beat (or its last) and its packets move.
  function enter(slide, o) {
    scenesIn(slide).forEach(function (f) {
      enhanceScene(f);
      var st = f._gtScene;
      if (!st) { return; }
      st.visible = true;
      st.show(o && o.fromEnd ? st.count - 1 : 0, true);
    });
  }
  function leave(slide) {
    scenesIn(slide).forEach(function (f) {
      if (f._gtScene) { f._gtScene.visible = false; f._gtScene.stop(); }
    });
  }
  // Move a beat inside the slide's scene: true when a scene took the step, false when the deck should move on.
  function step(slide, dir) {
    var list = scenesIn(slide).filter(function (f) { return f._gtScene; });
    if (dir < 0) { list.reverse(); }
    for (var i = 0; i < list.length; i++) {
      if (list[i]._gtScene.move(dir < 0 ? -1 : 1)) { return true; }
    }
    return false;
  }

  // Make every quick check and scene under root interactive. Idempotent (data-gt-ready).
  function enhance(root) {
    if (!root || !root.querySelectorAll) { return; }
    Array.prototype.forEach.call(root.querySelectorAll('.gt-check'), enhanceCheck);
    scenesIn(root).forEach(enhanceScene);
  }

  // Shrink the type of a slide until it fits its box. Returns the scale (1 = as is, 0.75 = smallest), or 0 when it
  // still overflows at `min`. At most six measurements; after a change inside the slide (an answer, a beat) the floor is 12 px type (never below 0.6). The slide's font size is its own inline style.
  function fit(slide, o, after) {
    var min = o && typeof o.min === 'number' ? o.min : 0.75;
    if (fitted) { fitted.set(slide, o ? {min: o.min} : {}); }
    slide.style.fontSize = '';
    var over = function () { return slide.scrollHeight > slide.clientHeight + 2; };
    if (!over()) { return 1; }
    var base = parseFloat(window.getComputedStyle(slide).fontSize);
    if (!(base > 0)) { base = REFERENCE.fontPx; }
    var k = 1;
    if (after) { min = Math.min(min, Math.max(0.6, 12 / base)); } // after a change inside: down to 12 px type, never below
    while (k - 0.05 >= min - 0.001) {
      k = Math.round((k - 0.05) * 100) / 100;
      slide.style.fontSize = (base * k) + 'px';
      if (!over()) { return k; }
    }
    return 0;
  }

  function theme(host, mode) {
    host.setAttribute('data-gt-theme', mode === 'light' ? 'light' : 'dark');
  }

  window.GTPlayer = {version: VERSION, REFERENCE: REFERENCE, enhance: enhance, enter: enter, leave: leave, step: step, fit: fit, theme: theme};

  // Auto-start on any theme (no deck needed): enhance every check and scene that the theme has not taken for its own deck.
  // A scene on a plain page moves while it is on screen.
  function start() {
    window.setTimeout(function () {
      Array.prototype.forEach.call(document.querySelectorAll('.gt-check'), function (box) {
        if (!box.closest('.rp-source')) { enhanceCheck(box); }
      });
      Array.prototype.forEach.call(document.querySelectorAll('.gt-scene'), function (f) {
        if (f.closest('.rp-source')) { return; }
        enhanceScene(f);
        var st = f._gtScene;
        if (!st) { return; }
        var seen = function (on) { st.visible = on; if (on) { st.sync(); } else { st.stop(); } };
        if (typeof window.IntersectionObserver === 'function') {
          new window.IntersectionObserver(function (es) { seen(es[es.length - 1].isIntersecting); }).observe(f);
        } else { seen(true); }
      });
    }, 0);
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', start); } else { start(); }
})();
