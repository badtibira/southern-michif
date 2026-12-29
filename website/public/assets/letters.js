// Buttons for typing letters that are not on the keyboard. Each set opens inside a letterPad() box.
(function () {
    'use strict';

    function run(from, to) {
        var out = [];
        for (var c = from; c <= to; c++) out.push(String.fromCodePoint(c));
        return out;
    }
    // Marks go on the letter typed just before them.
    var marks = ['\u0301', '\u0300', '\u0302', '\u030C', '\u0304', '\u0303', '\u0308', '\u0306', '\u030A', '\u0328', '\u0323', '\u0325', '\u0331', '\u0332', '\u0313', '\u0315'];
    var sets = {
        'Letters': Array.from('ʼʔʕʻꞌˀáàâǎāãäąéèêěēẽęíìîǐīĩįóòôǒōõǫúùûǔūũųýłŁƛλɬŋñńçčćšśžźǰǧȟħəɨʉɛɔɑæøθχɣβʷʰʸˑː·'),
        'Marks': marks,
        'Syllabics': run(0x1401, 0x166C).concat(run(0x166F, 0x167F), run(0x18B0, 0x18F5)),
        'Cherokee': run(0x13A0, 0x13F5),
        'Osage': run(0x104B0, 0x104D3).concat(run(0x104D8, 0x104FB))
    };

    function key(text, value) {
        var b = document.createElement('button');
        b.type = 'button';
        b.textContent = text;
        b.dataset.letter = value;
        return b;
    }

    function open(box, name) {
        box.querySelectorAll('.sets button').forEach(function (b) { b.setAttribute('aria-pressed', String(b.textContent === name)); });
        var keys = box.querySelector('.keys');
        keys.replaceChildren.apply(keys, sets[name].map(function (c) { return key(name === 'Marks' ? '\u25CC' + c : c, c); }));
        try { localStorage.setItem('letters', name); } catch (e) { /* Remembering the set is optional. */ }
    }

    function fill(box) {
        if (box.querySelector('.sets')) return;
        var tabs = document.createElement('div'), keys = document.createElement('div'), last = '';
        tabs.className = 'sets';
        keys.className = 'keys';
        Object.keys(sets).forEach(function (name) {
            var b = document.createElement('button');
            b.type = 'button';
            b.textContent = name;
            b.dataset.set = name;
            tabs.append(b);
        });
        box.append(tabs, keys);
        try { last = localStorage.getItem('letters'); } catch (e) { /* As above. */ }
        open(box, sets[last] ? last : 'Letters');
    }

    // 'toggle' does not bubble, so it is caught on the way down.
    document.addEventListener('toggle', function (e) {
        if (e.target.matches && e.target.matches('.letters') && e.target.open) fill(e.target);
    }, true);
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.letters button');
        if (!b) return;
        var box = b.closest('.letters');
        if (b.dataset.set) { open(box, b.dataset.set); return; }
        var field = document.getElementById(box.dataset.for);
        field.setRangeText(b.dataset.letter, field.selectionStart, field.selectionEnd, 'end');
        field.dispatchEvent(new Event('input', { bubbles: true }));
        field.focus();
    });
}());
