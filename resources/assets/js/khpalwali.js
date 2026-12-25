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

    // ------------------------------------------------------- the family tree
    var view = document.querySelector('[data-tree]');
    if (!view) return;
    var NS = 'http://www.w3.org/2000/svg';
    var W = 168, H = 74, GX = 18, GY = 62;
    var root = JSON.parse(document.querySelector('[data-tree-json]').textContent);
    var wordMarried = view.getAttribute('data-word-married');
    var svg = document.createElementNS(NS, 'svg');
    var stage = document.createElementNS(NS, 'g');
    svg.appendChild(stage); view.appendChild(svg);
    var pan = { x: 0, y: 0, k: 1 }, size = { w: 0, h: 0 };
    var make = function (tag, attrs, parent, text) {
        var el = document.createElementNS(NS, tag);
        Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
        if (text !== undefined) el.textContent = text;
        parent.appendChild(el);
        return el;
    };
    var cut = function (s, n) { return s.length > n ? s.slice(0, n - 1) + '…' : s; };
    var place = function () { stage.setAttribute('transform', 'translate(' + pan.x + ',' + pan.y + ') scale(' + pan.k + ')'); };

    // three generations are open at first, fewer when the family is big
    var count = 0;
    (function open(node, depth) {
        count++;
        node.open = depth < 3 && count < 60;
        node.children.forEach(function (c) { open(c, depth + 1); });
    })(root, 0);

    // each node stands in the middle over its children; right to left in Dari and Pashto
    var rtl = document.documentElement.dir === 'rtl';
    var measure = function (n) {
        var kids = n.open ? n.children : [];
        var sum = kids.reduce(function (s, c) { return s + measure(c) + GX; }, -GX);
        n.w = Math.max(W, sum);
        return n.w;
    };
    var put = function (n, left, depth) {
        n.x = left + n.w / 2; n.y = depth * (H + GY);
        size.h = Math.max(size.h, n.y + H);
        if (!n.open || !n.children.length) return;
        var kids = rtl ? n.children.slice().reverse() : n.children;
        var total = kids.reduce(function (s, c) { return s + c.w + GX; }, -GX);
        var x = left + (n.w - total) / 2;
        kids.forEach(function (c) { put(c, x, depth + 1); x += c.w + GX; });
    };
    var draw = function (focusId) {
        stage.textContent = ''; size.h = 0;
        size.w = measure(root); put(root, 0, 0);
        var lines = make('g', {}, stage), nodes = make('g', {}, stage);
        (function walk(n) {
            var kids = n.open ? n.children : [];
            kids.forEach(function (c) {
                var mid = n.y + H + GY / 2;
                make('path', { 'class': 'tn-line', d: 'M' + n.x + ' ' + (n.y + H) + 'V' + mid + 'H' + c.x + 'V' + c.y }, lines);
                walk(c);
            });
            var has = n.children.length || n.more;
            var g = make('g', { 'class': 'tn is-' + n.g + (n.living ? '' : ' is-late') + (n === root ? ' is-root' : ''), transform: 'translate(' + (n.x - W / 2) + ',' + n.y + ')', tabindex: '0', role: 'button', 'data-id': n.id, 'aria-expanded': has ? String(!!n.open && !!n.children.length) : 'false' }, nodes);
            make('title', {}, g, n.name + ' · ' + n.code + (n.years ? ' · ' + n.years : '') + (n.spouses.length ? '\n' + wordMarried + ': ' + n.spouses.join('، ') : ''));
            make('rect', { 'class': 'tn-box', width: W, height: H, rx: 12 }, g);
            make('text', { 'class': 'tn-name', x: W / 2, y: 22 }, g, cut(n.name, 22));
            make('text', { 'class': 'tn-sub', x: W / 2, y: 39 }, g, n.spouses.length ? cut('♥ ' + n.spouses.join('، '), 27) : (n.years || ''));
            var link = make('a', { href: n.url }, g);
            make('text', { 'class': 'tn-open', x: W / 2, y: 60 }, link, n.code);
            link.addEventListener('click', function (e) { e.stopPropagation(); });
            if (has && !(n.open && n.children.length)) {
                var m = make('g', { 'class': 'tn-more', transform: 'translate(' + W / 2 + ',' + H + ')' }, g);
                make('circle', { r: 12 }, m);
                make('text', { y: 4 }, m, n.children.length ? String(n.children.length) : '+');
            }
            var press = function () { if (moved > 6) return; toggle(n); };
            g.addEventListener('click', press);
            g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); moved = 0; toggle(n); } });
        })(root);
        if (focusId) { var again = stage.querySelector('[data-id="' + focusId + '"]'); if (again) again.focus({ preventScroll: true }); }
    };
    var toggle = function (n) {
        var before = { x: n.x, y: n.y };
        var keep = function () { draw(n.id); pan.x += (before.x - n.x) * pan.k; pan.y += (before.y - n.y) * pan.k; place(); };
        if (!n.children.length && n.more) {
            fetch(view.getAttribute('data-more-url').replace('/0/', '/' + n.id + '/'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
                .then(function (fresh) {
                    (function close(x) { x.open = false; x.children.forEach(close); })(fresh);
                    n.children = fresh.children; n.more = false; n.open = true; keep();
                }).catch(function () { if (window.ERP) window.ERP.toast(window.ERP_TEXT.failed, 'danger'); });
            return;
        }
        if (n.children.length) { n.open = !n.open; keep(); }
    };
    var fit = function (most) {
        var b = view.getBoundingClientRect(), pad = 28;
        pan.k = Math.min(most || 1.15, (b.width - pad * 2) / size.w, (b.height - pad * 2) / size.h);
        if (most) pan.k = Math.max(.55, pan.k);
        // when it cannot all be shown in readable letters, the first person stands at the top middle
        pan.x = b.width / 2 - root.x * pan.k;
        pan.y = most ? 58 : Math.max(pad, (b.height - size.h * pan.k) / 2);
        if (!most) pan.x = (b.width - size.w * pan.k) / 2;
        place();
    };
    var zoom = function (by, cx, cy) {
        var k = Math.min(2.2, Math.max(.08, pan.k * by));
        pan.x = cx - (cx - pan.x) * (k / pan.k); pan.y = cy - (cy - pan.y) * (k / pan.k); pan.k = k; place();
    };
    // one finger or the mouse moves it, two fingers or the wheel make it bigger and smaller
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
            var d = Math.hypot(two[0].x - two[1].x, two[0].y - two[1].y), b = view.getBoundingClientRect();
            if (apart) zoom(d / apart, (two[0].x + two[1].x) / 2 - b.left, (two[0].y + two[1].y) / 2 - b.top);
            apart = d;
        } else if (moved > 6) { view.classList.add('is-moving'); pan.x += now.x - was.x; pan.y += now.y - was.y; place(); }
    });
    ['pointerup', 'pointercancel'].forEach(function (name) { window.addEventListener(name, function (e) { delete points[e.pointerId]; apart = 0; view.classList.remove('is-moving'); }); });
    view.addEventListener('wheel', function (e) { if (!e.ctrlKey && !e.metaKey) return; e.preventDefault(); var b = view.getBoundingClientRect(); zoom(e.deltaY < 0 ? 1.12 : 1 / 1.12, e.clientX - b.left, e.clientY - b.top); }, { passive: false });
    each('[data-tree-zoom]', function (button) {
        button.addEventListener('click', function () {
            var how = button.getAttribute('data-tree-zoom'), b = view.getBoundingClientRect();
            if (how === 'fit') fit(); else zoom(how === 'in' ? 1.25 : .8, b.width / 2, b.height / 2);
        });
    });
    draw(); fit(1);
})();
