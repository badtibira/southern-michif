// Moves between pages without a reload, so the waves keep flowing.
// Without this file every link and form still works the ordinary way.
(function () {
    'use strict';
    var turn = 0;

    function show(html, address, push) {
        var next = new DOMParser().parseFromString(html, 'text/html');
        var main = next.getElementById('main');
        if (!main) { window.location = address; return; }
        document.title = next.title;
        document.querySelector('.top nav').replaceWith(next.querySelector('.top nav'));
        document.getElementById('main').replaceWith(main);
        if (push) history.pushState(null, '', address);
        window.scrollTo(0, 0);
        main.focus({ preventScroll: true });
    }

    function load(address, options, push) {
        var mine = ++turn;
        document.getElementById('main').classList.add('leaving');
        fetch(address, options).then(function (r) {
            return r.text().then(function (html) { if (mine === turn) show(html, r.url, push); });
        }).catch(function () {
            if (mine !== turn) return;
            document.getElementById('main').classList.remove('leaving');
            // Forms are not sent twice. Links fall back to an ordinary page load.
            if (options.method === 'POST') window.alert('That was not sent. Check your connection and try again.');
            else window.location = address;
        });
    }

    function ours(url) { return url.origin === location.origin && /(\/|\/index\.php)$/.test(url.pathname); }

    document.addEventListener('click', function (e) {
        var a = e.target.closest('a[href]');
        if (!a || e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || a.target || a.hasAttribute('download') || 'plain' in a.dataset) return;
        var url = new URL(a.href);
        if (!ours(url)) return;
        e.preventDefault();
        load(url.href, {}, true);
    });

    document.addEventListener('submit', function (e) {
        var form = e.target;
        var url = new URL(form.action);
        if (!ours(url)) return;
        e.preventDefault();
        var data = new URLSearchParams(new FormData(form));
        if (form.method === 'get') { url.search = data; load(url.href, {}, true); }
        else load(url.href, { method: 'POST', body: data }, true);
    });

    window.addEventListener('popstate', function () { load(location.href, {}, false); });
}());
