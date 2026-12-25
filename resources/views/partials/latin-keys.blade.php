{{--
    English only, whatever keyboard is switched on. A web page cannot change the keyboard of the
    phone or computer, so a box marked data-latin turns each Dari or Pashto letter into the English
    letter on the same key (ش is the A key: it becomes a), and Persian digits into 0-9. Anything
    else that is not English is left out, and the box says so. data-latin="name" also writes the
    first letter of each word in capitals when the box is left.
--}}
@once
<style>.latin-warn{display:block;font-size:.8rem;color:#b45309;margin-top:.25rem}</style>
<script>
(function () {
    // Dari (Persian) and Pashto keyboards: the letter on each key, and the English letter of that key
    var keys = {
        'ض': 'q', 'ص': 'w', 'ث': 'e', 'ق': 'r', 'ف': 't', 'غ': 'y', 'ع': 'u', 'ه': 'i', 'ة': 'i', 'خ': 'o', 'ح': 'p', 'ج': '[', 'چ': ']',
        'ش': 'a', 'س': 's', 'ی': 'd', 'ي': 'd', 'ې': 'd', 'ۍ': 'd', 'ب': 'f', 'ل': 'g', 'ا': 'h', 'آ': 'H', 'أ': 'H', 'إ': 'H', 'ت': 'j', 'ټ': 'J', 'ن': 'k', 'ڼ': 'K', 'م': 'l', 'ک': ';', 'ك': ';', 'گ': "'", 'ګ': "'",
        'ظ': 'z', 'ط': 'x', 'ز': 'c', 'ژ': 'C', 'ږ': 'C', 'ر': 'v', 'ړ': 'V', 'ذ': 'b', 'د': 'n', 'ډ': 'N', 'پ': 'm', 'ئ': 'm', 'و': ',', 'ؤ': ',',
        'ښ': 'A', 'ځ': 'P', 'څ': 'O',
        '،': ',', '؛': ';', '؟': '?', '٫': '.', '٬': ',', 'ـ': '_', '«': '"', '»': '"', '‌': '', '‏': '', '‎': ''
    };
    '۰۱۲۳۴۵۶۷۸۹'.split('').forEach(function (d, i) { keys[d] = String(i); });
    '٠١٢٣٤٥٦٧٨٩'.split('').forEach(function (d, i) { keys[d] = String(i); });
    var warning = @json(__('Please write in English letters. Switch your keyboard to English (EN).'));

    function latin(value) {
        var out = '', lost = false;
        for (var i = 0; i < value.length; i++) {
            var c = value[i];
            if (Object.prototype.hasOwnProperty.call(keys, c)) { out += keys[c]; continue; }
            if (/[\x20-\x7E\r\n\t]/.test(c)) { out += c; continue; }
            lost = true;
        }
        return { text: out, lost: lost };
    }
    function warn(box, on) {
        var note = box.parentNode.querySelector('.latin-warn');
        if (on && !note) {
            note = document.createElement('small'); note.className = 'latin-warn'; note.setAttribute('role', 'alert'); note.textContent = warning;
            (box.closest('.input-group') || box).insertAdjacentElement('afterend', note);
        }
        if (note) note.hidden = !on;
    }
    function fix(box) {
        var r = latin(box.value);
        if (r.text !== box.value) {
            var at = null;
            try { at = box.selectionStart; } catch (e) { at = null; }
            var shift = box.value.length - r.text.length;
            box.value = r.text;
            if (at !== null) { try { box.setSelectionRange(Math.max(0, at - shift), Math.max(0, at - shift)); } catch (e) {} }
            warn(box, true);
            box.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }
    function capitals(v) { return v.replace(/(^|\s)([a-z])/g, function (m, s, c) { return s + c.toUpperCase(); }); }

    document.addEventListener('input', function (e) { if (e.target.matches && e.target.matches('[data-latin]')) fix(e.target); }, true);
    document.addEventListener('focusout', function (e) {
        var box = e.target;
        if (!box.matches || !box.matches('[data-latin]')) return;
        warn(box, false);
        if (box.getAttribute('data-latin') === 'name') box.value = capitals(box.value.trim().replace(/\s+/g, ' '));
    }, true);
    document.addEventListener('DOMContentLoaded', function () {
        Array.prototype.forEach.call(document.querySelectorAll('[data-latin]'), function (box) {
            box.setAttribute('lang', 'en');
            if (!box.hasAttribute('dir')) box.setAttribute('dir', 'ltr');
            fix(box); warn(box, false);
        });
    });
})();
</script>
@endonce
