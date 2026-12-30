// Small helpers: buttons that copy a link or print the page.
(function () {
    'use strict';
    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-print]')) window.print();
        var c = e.target.closest('[data-copy]');
        if (!c) return;
        var from = document.getElementById(c.dataset.copy);
        function pick() {
            var range = document.createRange();
            range.selectNodeContents(from);
            getSelection().removeAllRanges();
            getSelection().addRange(range);
            c.textContent = document.execCommand('copy') ? 'Copied' : 'Now copy the marked link';
        }
        if (navigator.clipboard) navigator.clipboard.writeText(from.textContent).then(function () { c.textContent = 'Copied'; }, pick);
        else pick();
    });
}());
