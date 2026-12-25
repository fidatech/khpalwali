// Khpalwali: finding a person, the form of a person, and the family tree.
// Write comments on their own lines, starting with two slashes.
(function () {
    'use strict';
    var each = function (sel, fn) { Array.prototype.forEach.call(document.querySelectorAll(sel), fn); };

    // ------------------------------------------------------- find a person by name or code
    each('[data-person-picker]', function (box) {
        var id = box.querySelector('input[type="hidden"]');
        var input = box.querySelector('input[type="text"]');
        var list = box.querySelector('.pp-list');
        var clear = box.querySelector('.pp-clear');
        var timer = null, chosen = input.value, at = -1, asked = 0;
        var show = function (on) { list.hidden = !on; input.setAttribute('aria-expanded', on ? 'true' : 'false'); if (!on) at = -1; };
        var pick = function (value, text) { id.value = value; input.value = chosen = text; clear.hidden = !value; show(false); };
        var mark = function (n) {
            var items = list.querySelectorAll('[role="option"]');
            if (!items.length) return;
            at = (n + items.length) % items.length;
            Array.prototype.forEach.call(items, function (li, i) { li.setAttribute('aria-selected', i === at ? 'true' : 'false'); if (i === at) li.scrollIntoView({ block: 'nearest' }); });
        };
        var find = function () {
            var q = input.value.trim(), turn = ++asked;
            if (q.length < 2) { show(false); return; }
            fetch(box.getAttribute('data-url') + '?q=' + encodeURIComponent(q) + '&gender=' + encodeURIComponent(box.getAttribute('data-gender') || ''), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : []; })
                .then(function (rows) {
                    if (turn !== asked) return;
                    list.textContent = '';
                    rows.forEach(function (row) {
                        var li = document.createElement('li');
                        li.setAttribute('role', 'option'); li.setAttribute('aria-selected', 'false');
                        li.textContent = row.text;
                        li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(row.id, row.text); });
                        list.appendChild(li);
                    });
                    if (!rows.length) { var none = document.createElement('li'); none.textContent = box.getAttribute('data-none'); list.appendChild(none); }
                    show(true);
                });
        };
        input.addEventListener('input', function () { id.value = ''; clear.hidden = true; clearTimeout(timer); timer = setTimeout(find, 220); });
        input.addEventListener('keydown', function (e) {
            if (list.hidden) return;
            if (e.key === 'ArrowDown') { e.preventDefault(); mark(at + 1); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); mark(at - 1); }
            else if (e.key === 'Enter' && at >= 0) { e.preventDefault(); list.querySelectorAll('[role="option"]')[at].dispatchEvent(new MouseEvent('mousedown', { cancelable: true })); }
            else if (e.key === 'Escape') { show(false); }
        });
        // words without a choice are not a person: the box goes back to what was chosen
        input.addEventListener('blur', function () { show(false); if (!id.value) { input.value = ''; chosen = ''; } else { input.value = chosen; } });
        clear.addEventListener('click', function () { pick('', ''); input.focus(); });
    });

    // ------------------------------------------------------- the form of a person
    // a son is a man, a wife is a woman; "her name is shown" is asked for women only; the year of death only for the dead
    each('[data-person-form], form', function (form) {
        var gender = form.querySelector('[name="gender"], [name="head_gender"]');
        var relation = form.querySelector('[name="relation"]');
        var visible = form.querySelector('input[type="checkbox"][name="name_visible"], input[type="checkbox"][name="head_name_visible"]');
        var died = form.querySelector('input[type="checkbox"][name="has_died"]');
        var year = form.querySelector('[name="death_year"]');
        var map = {};
        try { map = JSON.parse(form.getAttribute('data-relation-gender') || '{}'); } catch (e) { map = {}; }
        var row = function (el) { return el && el.closest('[class*="col-"]'); };
        var update = function () {
            if (relation && gender) {
                var set = map[relation.value];
                if (set) { gender.value = set; if (gender._ssSync) gender._ssSync(); }
                if (row(gender)) row(gender).hidden = !!set;
            }
            if (visible && gender && row(visible)) row(visible).hidden = gender.value !== 'f';
            if (died && year && row(year)) row(year).hidden = !died.checked;
        };
        [gender, relation, died].forEach(function (el) { if (el) el.addEventListener('change', update); });
        if (gender || died) update();
    });

    // ------------------------------------------------------- trees: of the tribe, and of a family
    // A node has: id, kind (tribe, branch, group, family, person), name, sub, link and url, children, and "load",
    // the address its children are fetched from when it is opened the first time.
    var view = document.querySelector('[data-tree]');
    if (!view) return;
    var NS = 'http://www.w3.org/2000/svg';
    var W = 186, H = 76;
    var root = JSON.parse(document.querySelector('[data-tree-json]').textContent);
    var wordMarried = view.getAttribute('data-word-married');
    var side = view.getAttribute('data-shape') === 'side';
    var rtl = document.documentElement.dir === 'rtl';
    var svg = document.createElementNS(NS, 'svg');
    var stage = document.createElementNS(NS, 'g');
    svg.appendChild(stage); view.appendChild(svg);
    var pan = { x: 0, y: 0, k: 1 }, box = null, found = null;
    var make = function (tag, attrs, parent, text) {
        var el = document.createElementNS(NS, tag);
        Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
        if (text !== undefined) el.textContent = text;
        parent.appendChild(el);
        return el;
    };
    var cut = function (s, n) { s = s || ''; return s.length > n ? s.slice(0, n - 1) + '…' : s; };
    var area = function () { return view.getBoundingClientRect(); };
    var place = function () { stage.style.transform = 'translate(' + pan.x + 'px,' + pan.y + 'px) scale(' + pan.k + ')'; };
    var each2 = function (n, fn, depth, up) { fn(n, depth || 0, up || null); n.children.forEach(function (c) { each2(c, fn, (depth || 0) + 1, n); }); };

    // three levels are open at first, fewer when there are many
    var count = 0;
    each2(root, function (n, depth, up) { n.up = up; n.open = depth < 3 && ++count < 60; });

    // breadth is across the brothers, depth is from father to son; "side" lays depth on its side
    var measure = function (n) {
        var one = side ? H : W, gap = side ? 14 : 18;
        var sum = n.open ? n.children.reduce(function (s, c) { return s + measure(c) + gap; }, -gap) : 0;
        n.w = Math.max(one, sum);
        return n.w;
    };
    var put = function (n, start, depth) {
        var gap = side ? 14 : 18, across = start + n.w / 2;
        n.x = side ? depth * (W + 70) * (rtl ? -1 : 1) : across;
        n.y = side ? across : depth * (H + 60);
        box.l = Math.min(box.l, n.x - W / 2); box.r = Math.max(box.r, n.x + W / 2); box.t = Math.min(box.t, n.y - H / 2); box.b = Math.max(box.b, n.y + H / 2);
        if (!n.open || !n.children.length) return;
        var kids = !side && rtl ? n.children.slice().reverse() : n.children;
        var at = start + (n.w - kids.reduce(function (s, c) { return s + c.w + gap; }, -gap)) / 2;
        kids.forEach(function (c) { put(c, at, depth + 1); at += c.w + gap; });
    };
    var line = function (n, c) {
        if (!side) { var mid = n.y + H / 2 + 30; return 'M' + n.x + ' ' + (n.y + H / 2) + 'V' + mid + 'H' + c.x + 'V' + (c.y - H / 2); }
        var d = rtl ? -1 : 1, x1 = n.x + d * W / 2, x2 = c.x - d * W / 2, m = (x1 + x2) / 2;
        return 'M' + x1 + ' ' + n.y + 'C' + m + ' ' + n.y + ' ' + m + ' ' + c.y + ' ' + x2 + ' ' + c.y;
    };
    var draw = function (focusId) {
        stage.textContent = ''; box = { l: Infinity, r: -Infinity, t: Infinity, b: -Infinity };
        measure(root); put(root, 0, 0);
        var lines = make('g', {}, stage), nodes = make('g', {}, stage);
        (function walk(n, depth) {
            if (n.open) n.children.forEach(function (c) { make('path', { 'class': 'tn-line', d: line(n, c) }, lines); walk(c, depth + 1); });
            var spouses = n.spouses || [], has = n.children.length || n.load, isOpen = n.open && n.children.length > 0;
            var sub = spouses.length ? '♥ ' + spouses.join('، ') : (n.sub || n.years || '');
            var g = make('g', { 'class': 'tn is-' + n.kind + (n.kind === 'branch' ? ' lv' + Math.min(4, n.depth || 1) : '') + (n.g ? ' is-' + n.g : '') + (n.living === false ? ' is-late' : '') + (n === root ? ' is-root' : '') + (n === found ? ' is-found' : ''),
                transform: 'translate(' + (n.x - W / 2) + ',' + (n.y - H / 2) + ')', tabindex: '0', role: 'button', 'data-id': n.id }, nodes);
            if (has) g.setAttribute('aria-expanded', String(isOpen));
            make('title', {}, g, n.name + (n.code ? ' · ' + n.code : '') + (n.years ? ' · ' + n.years : '') + (n.sub ? '\n' + n.sub : '') + (spouses.length ? '\n' + wordMarried + ': ' + spouses.join('، ') : ''));
            make('rect', { 'class': 'tn-box', width: W, height: H, rx: 13 }, g);
            var lone = !sub && !n.link;
            make('text', { 'class': 'tn-name', x: W / 2, y: lone ? H / 2 + 5 : (n.link ? 24 : 33) }, g, cut(n.name, n.kind === 'tribe' ? 20 : 24));
            if (sub) make('text', { 'class': 'tn-sub', x: W / 2, y: n.link ? 42 : 53 }, g, cut(sub, 32));
            if (n.link && n.url) {
                var a = make('a', { href: n.url }, g);
                make('text', { 'class': 'tn-open', x: W / 2, y: 62 }, a, n.link);
                a.addEventListener('click', function (e) { if (moved > 6) e.preventDefault(); e.stopPropagation(); });
                a.addEventListener('keydown', function (e) { e.stopPropagation(); });
            }
            if (has) {
                var m = make('g', { 'class': 'tn-more' + (isOpen ? ' is-open' : ''), transform: side ? 'translate(' + (rtl ? 0 : W) + ',' + H / 2 + ')' : 'translate(' + W / 2 + ',' + H + ')' }, g);
                make('circle', { r: isOpen ? 9 : 12 }, m);
                make('text', { y: 4 }, m, isOpen ? '−' : (n.children.length ? String(n.children.length) : '+'));
            }
            g.addEventListener('click', function () { if (moved <= 6) toggle(n); });
            g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(n); } });
        })(root, 0);
        if (focusId) { var again = stage.querySelector('[data-id="' + focusId + '"]'); if (again) again.focus({ preventScroll: true }); }
    };
    // what was just opened comes into sight, as far as the pressed box itself stays in it
    var reveal = function (n) {
        if (!n.open || !n.children.length) return;
        var b = area(), pad = 24, c = n.children[0], to = { x: 0, y: 0 };
        var edge = function (low, high, size) { return low < pad ? pad - low : (high > size - pad ? size - pad - high : 0); };
        var span = function (at, half, move) { return [(at - half) * pan.k + move, (at + half) * pan.k + move]; };
        var limit = function (shift, own, size) { return Math.max(pad - own[0], Math.min(size - pad - own[1], shift)); };
        var kid = side ? span(c.x, W / 2, pan.x) : span(c.y, H / 2, pan.y), own = side ? span(n.x, W / 2, pan.x) : span(n.y, H / 2, pan.y), size = side ? b.width : b.height;
        var shift = limit(edge(kid[0], kid[1], size), own, size);
        if (side) to.x = shift; else to.y = shift;
        // the pressed box goes toward the middle, so its children are seen on both sides of it
        var here = side ? n.y * pan.k + pan.y : n.x * pan.k + pan.x, whole = side ? b.height : b.width, wide = n.w * pan.k / 2;
        var over = here - wide < pad || here + wide > whole - pad ? whole / 2 - here : 0;
        if (side) to.y = over; else to.x = over;
        if (!to.x && !to.y) return;
        pan.x += to.x; pan.y += to.y;
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) { stage.style.transition = 'transform .28s ease'; setTimeout(function () { stage.style.transition = ''; }, 320); }
        place();
    };
    var toggle = function (n) {
        // the box that was pressed stays under the finger
        var was = { x: n.x, y: n.y };
        var keep = function () { draw(n.id); pan.x += (was.x - n.x) * pan.k; pan.y += (was.y - n.y) * pan.k; place(); reveal(n); };
        if (!n.children.length && n.load) {
            if (n.busy) return;
            n.busy = true;
            fetch(n.load, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
                .then(function (fresh) {
                    n.children = fresh.children; n.load = null; n.open = true;
                    n.children.forEach(function (c) { each2(c, function (x, d, up) { x.up = up || n; x.open = false; }); });
                    keep();
                }).catch(function () { if (window.ERP) window.ERP.toast(window.ERP_TEXT.failed, 'danger'); })
                .then(function () { n.busy = false; });
            return;
        }
        if (n.children.length) { n.open = !n.open; keep(); }
    };
    // the first look: letters that can be read, the first box at its edge; "show all": everything, however small
    var fit = function (all) {
        var b = area(), pad = 26, top = 62, w = box.r - box.l, h = box.b - box.t;
        var k = Math.min(1.1, (b.width - pad * 2) / w, (b.height - pad - top) / h);
        pan.k = all ? k : Math.max(b.width < 600 ? .62 : .72, k);
        if (all || pan.k === k) { pan.x = b.width / 2 - (box.l + box.r) / 2 * pan.k; pan.y = top + (b.height - pad - top) / 2 - (box.t + box.b) / 2 * pan.k; }
        else if (side) { pan.x = rtl ? b.width - pad - (root.x + W / 2) * pan.k : pad - (root.x - W / 2) * pan.k; pan.y = b.height / 2 - root.y * pan.k; }
        else { pan.x = b.width / 2 - root.x * pan.k; pan.y = top - (root.y - H / 2) * pan.k; }
        place();
    };
    var zoom = function (by, cx, cy) {
        var k = Math.min(2.4, Math.max(.05, pan.k * by));
        pan.x = cx - (cx - pan.x) * (k / pan.k); pan.y = cy - (cy - pan.y) * (k / pan.k); pan.k = k; place();
    };
    // one finger or the mouse moves it, two fingers or Ctrl and the wheel make it bigger and smaller
    var points = {}, moved = 0, apart = 0;
    var pair = function () { var p = Object.keys(points).map(function (i) { return points[i]; }); return p.length === 2 ? p : null; };
    view.addEventListener('pointerdown', function (e) { points[e.pointerId] = { x: e.clientX, y: e.clientY }; if (!pair()) moved = 0; apart = 0; });
    window.addEventListener('pointermove', function (e) {
        var was = points[e.pointerId];
        if (!was) return;
        var now = { x: e.clientX, y: e.clientY };
        points[e.pointerId] = now;
        moved += Math.abs(now.x - was.x) + Math.abs(now.y - was.y);
        var two = pair();
        if (two) {
            var d = Math.hypot(two[0].x - two[1].x, two[0].y - two[1].y), b = area();
            if (apart) zoom(d / apart, (two[0].x + two[1].x) / 2 - b.left, (two[0].y + two[1].y) / 2 - b.top);
            apart = d;
        } else if (moved > 6) { view.classList.add('is-moving'); pan.x += now.x - was.x; pan.y += now.y - was.y; place(); }
    });
    ['pointerup', 'pointercancel'].forEach(function (name) { window.addEventListener(name, function (e) { delete points[e.pointerId]; apart = 0; view.classList.remove('is-moving'); }); });
    // a press with the keyboard is never a drag
    view.addEventListener('keydown', function () { moved = 0; }, true);
    view.addEventListener('wheel', function (e) { if (!e.ctrlKey && !e.metaKey) return; e.preventDefault(); var b = area(); zoom(e.deltaY < 0 ? 1.12 : 1 / 1.12, e.clientX - b.left, e.clientY - b.top); }, { passive: false });
    each('[data-tree-zoom]', function (button) {
        button.addEventListener('click', function () {
            var how = button.getAttribute('data-tree-zoom'), b = area();
            if (how === 'fit') fit(true); else zoom(how === 'in' ? 1.25 : .8, b.width / 2, b.height / 2);
        });
    });
    each('[data-tree-shape]', function (button) {
        button.addEventListener('click', function () {
            side = button.getAttribute('data-tree-shape') === 'side';
            each('[data-tree-shape]', function (b) { b.setAttribute('aria-pressed', b === button ? 'true' : 'false'); });
            draw(); fit();
        });
    });
    each('[data-tree-full]', function (button) {
        var card = view.closest('.tree-card');
        if (!card.requestFullscreen) { button.hidden = true; return; }
        button.addEventListener('click', function () { if (document.fullscreenElement) document.exitFullscreen(); else card.requestFullscreen(); });
        document.addEventListener('fullscreenchange', function () { setTimeout(function () { fit(); }, 60); });
    });

    // find a branch by its name: the way to it is opened and it stands in the middle; Enter goes to the next one
    each('[data-tree-find]', function (input) {
        var told = document.querySelector('[data-tree-found]'), hits = [], at = 0;
        var plain = function (s) { return (s || '').toLowerCase().replace(/[يىې]/g, 'ی').replace(/ك/g, 'ک').replace(/[\s\u200c]/g, ''); };
        var go = function () {
            found = hits[at] || null;
            told.textContent = input.value.trim() ? (hits.length ? (at + 1) + ' / ' + hits.length : '0') : '';
            if (found) for (var up = found.up; up; up = up.up) up.open = true;
            draw();
            if (found) { var b = area(); pan.k = Math.max(.8, pan.k); pan.x = b.width / 2 - found.x * pan.k; pan.y = b.height / 2 - found.y * pan.k; place(); }
        };
        input.addEventListener('input', function () {
            var q = plain(input.value); hits = []; at = 0;
            if (q) each2(root, function (n) { if (n.kind === 'branch' && plain(n.name).indexOf(q) >= 0) hits.push(n); });
            go();
        });
        input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && hits.length) { e.preventDefault(); at = (at + 1) % hits.length; go(); } });
    });

    // what is open now, as a picture to send or print
    each('[data-tree-picture]', function (button) {
        button.addEventListener('click', function () {
            var pad = 40, w = box.r - box.l + pad * 2, h = box.b - box.t + pad * 2, k = Math.min(2, 8000 / w, 8000 / h);
            var copy = svg.cloneNode(true), take = ['fill', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-dasharray', 'font-size', 'font-weight', 'text-anchor'];
            var from = svg.querySelectorAll('*'), to = copy.querySelectorAll('*');
            Array.prototype.forEach.call(from, function (el, i) { var st = getComputedStyle(el); take.forEach(function (p) { to[i].style.setProperty(p, st.getPropertyValue(p)); }); });
            copy.setAttribute('xmlns', NS); copy.setAttribute('width', w * k); copy.setAttribute('height', h * k);
            copy.setAttribute('viewBox', (box.l - pad) + ' ' + (box.t - pad) + ' ' + w + ' ' + h);
            copy.setAttribute('font-family', 'Tahoma, "Noto Sans Arabic", "Segoe UI", sans-serif');
            copy.firstChild.style.transform = 'none';
            copy.style.direction = rtl ? 'rtl' : 'ltr';
            Array.prototype.forEach.call(copy.querySelectorAll('.tn-open, .tn-more'), function (el) { el.parentNode.removeChild(el); });
            var img = new Image();
            img.onload = function () {
                var c = document.createElement('canvas'); c.width = Math.ceil(w * k); c.height = Math.ceil(h * k);
                var x = c.getContext('2d'); x.fillStyle = getComputedStyle(view).backgroundColor || '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(img, 0, 0);
                c.toBlob(function (blob) {
                    if (!blob) return;
                    var a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = button.getAttribute('data-tree-picture') + '.png';
                    document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000);
                }, 'image/png');
            };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(new XMLSerializer().serializeToString(copy));
        });
    });
    draw(); fit();
})();
