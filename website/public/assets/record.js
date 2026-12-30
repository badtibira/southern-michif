// Records sound or video in the browser, and sends files in small parts.
// A recorder marked data-easy plays the recording back and asks who is speaking before it is sent.
(function () {
    'use strict';
    var PART = 4 * 1024 * 1024;
    var now = null;
    var kept = null; // A recording that has not been saved yet: its box, sound and file name.
    var awake = null;

    function say(box, text) { box.querySelector('[data-status]').textContent = text; }

    function release() {
        if (!now) return;
        now.stream.getTracks().forEach(function (t) { t.stop(); });
        now.live.srcObject = null;
        now.live.hidden = true;
        now.button.textContent = now.label;
        clearInterval(now.clock);
        if (awake) awake.release().catch(function () {});
        awake = null;
        now = null;
    }

    // After a failure: another try, and a way to keep the recording on the phone.
    function offer(box, blob, name) {
        var line = box.querySelector('[data-status]');
        var again = document.createElement('button');
        again.type = 'button'; again.className = 'go'; again.textContent = 'Send it again';
        again.addEventListener('click', function () { if (box.dataset.item) send(box, blob, name); else keep(box); });
        line.append(' ', again);
        if (!kept) return;
        var copy = document.createElement('a');
        copy.href = kept.address; copy.download = name; copy.textContent = 'Keep a copy on this device';
        line.append(' ', copy);
    }

    // Shows the recording, so it can be heard and named before it is saved.
    function review(box, blob, name, kind) {
        var play = document.createElement(kind);
        kept = { box: box, blob: blob, name: name, address: URL.createObjectURL(blob) };
        play.controls = true; play.src = kept.address;
        box.querySelector('[data-play]').replaceChildren(play);
        box.querySelector('[data-first]').hidden = true;
        box.querySelector('[data-after]').hidden = false;
        say(box, 'Not saved yet. Say who is speaking, then tap Save recording.');
        box.querySelector('[name=people]').focus();
    }

    function keep(box) {
        var fields = Array.from(box.querySelectorAll('[data-after] input, [data-after] select'));
        if (!fields.every(function (f) { return f.reportValidity(); })) return;
        var button = box.querySelector('[data-keep]');
        if (box.dataset.item) { send(box, kept.blob, kept.name); return; }
        var form = new FormData();
        form.append('token', box.dataset.token);
        form.append('nation', box.dataset.nation);
        fields.forEach(function (f) { form.append(f.name, f.type === 'checkbox' ? (f.checked ? '1' : '') : f.value); });
        button.disabled = true;
        say(box, 'Saving.');
        fetch('index.php?p=saverecording', { method: 'POST', body: form }).then(function (r) { return r.json(); }).then(function (a) {
            if (a.error) { button.disabled = false; say(box, a.error); offer(box, kept.blob, kept.name); return; }
            box.dataset.item = a.item;
            send(box, kept.blob, kept.name);
        }).catch(function () { button.disabled = false; say(box, 'The connection dropped. Your recording is still here. '); offer(box, kept.blob, kept.name); });
    }

    function again(box) {
        if (!window.confirm('Throw this recording away?')) return;
        URL.revokeObjectURL(kept.address);
        kept = null;
        box.querySelector('[data-play]').replaceChildren();
        box.querySelector('[data-after]').hidden = true;
        box.querySelector('[data-first]').hidden = false;
        say(box, '');
    }

    function unsaved() { return now || (kept && kept.box.isConnected); }

    function send(box, blob, name) {
        var key = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        function part(at, tries) {
            say(box, 'Sending ' + Math.round(at / blob.size * 100) + '%. Keep this page open.');
            var form = new FormData();
            var fields = { token: box.dataset.token, item: box.dataset.item, key: key, at: at, total: blob.size, name: name, type: blob.type };
            Object.keys(fields).forEach(function (k) { form.append(k, fields[k]); });
            form.append('part', blob.slice(at, at + PART), 'part');
            fetch('index.php?p=upload', { method: 'POST', body: form }).then(function (r) { return r.json(); }).then(function (a) {
                if (a.error) { say(box, a.error); if (kept) offer(box, blob, name); }
                else if (a.done) {
                    say(box, 'Saved.');
                    var easy = 'easy' in box.dataset;
                    kept = null;
                    if (box.isConnected) { if (easy) location.href = 'index.php?p=item&id=' + box.dataset.item; else location.reload(); }
                }
                else part(a.next, 0);
            }).catch(function () {
                if (tries < 1) { setTimeout(function () { part(at, tries + 1); }, 2000); return; }
                say(box, 'The connection dropped. ');
                offer(box, blob, name);
            });
        }
        if (blob.size) part(0, 0); else say(box, 'That file is empty.');
    }

    function record(button) {
        var box = button.closest('.recorder');
        if (now) { if (now.button === button) now.recorder.stop(); return; }
        var kind = button.dataset.record;
        if (!navigator.mediaDevices || !window.MediaRecorder) { say(box, 'This browser cannot record here. Choose a file instead.'); return; }
        navigator.mediaDevices.getUserMedia({ audio: true, video: kind === 'video' ? { width: { ideal: 1280 } } : false }).then(function (stream) {
            var recorder = new MediaRecorder(stream, { audioBitsPerSecond: 128000, videoBitsPerSecond: 2500000 });
            var parts = [];
            var began = Date.now();
            var live = box.querySelector('.live');
            now = { recorder: recorder, stream: stream, button: button, label: button.textContent, live: live };
            now.clock = setInterval(function () {
                if (!box.isConnected) { recorder.stop(); return; }
                var s = Math.floor((Date.now() - began) / 1000);
                say(box, 'Recording ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0'));
            }, 500);
            if (kind === 'video') { live.srcObject = stream; live.hidden = false; live.play(); }
            button.textContent = 'easy' in box.dataset ? 'Stop' : 'Stop and save';
            var other = box.querySelector('[data-second]');
            if (other) other.hidden = true;
            if (kind === 'video' && other) button.scrollIntoView({ block: 'center' });
            // Phones turn the screen off by themselves, which would end the recording.
            if (navigator.wakeLock) navigator.wakeLock.request('screen').then(function (w) { if (now) awake = w; else w.release(); }).catch(function () {});
            recorder.addEventListener('dataavailable', function (e) { if (e.data.size) parts.push(e.data); });
            recorder.addEventListener('stop', function () {
                var type = (recorder.mimeType || kind + '/webm').split(';')[0];
                var day = new Date().toISOString().slice(0, 10);
                release();
                if (other) other.hidden = false;
                var blob = new Blob(parts, { type: type });
                var name = (kind === 'video' ? 'Video ' : 'Recording ') + day + '.' + (type.indexOf('mp4') > 0 ? (kind === 'video' ? 'mp4' : 'm4a') : 'webm');
                if ('easy' in box.dataset) { if (blob.size && box.isConnected) review(box, blob, name, kind); else say(box, 'Nothing was recorded. Try again.'); }
                else send(box, blob, name);
            });
            recorder.start(1000);
        }).catch(function () { say(box, 'The microphone or camera could not be used. Allow it in your browser, or choose a file.'); });
    }

    document.addEventListener('click', function (e) {
        var r = e.target.closest('[data-record]');
        if (r) record(r);
        if (e.target.closest('[data-keep]')) keep(e.target.closest('.recorder'));
        if (e.target.closest('[data-again]')) again(e.target.closest('.recorder'));
        var l = e.target.closest('[data-locate]');
        if (l && navigator.geolocation) navigator.geolocation.getCurrentPosition(function (p) {
            document.getElementById('f-latitude').value = p.coords.latitude.toFixed(6);
            document.getElementById('f-longitude').value = p.coords.longitude.toFixed(6);
        }, function () { l.textContent = 'Your location is not available. Type it instead.'; });
    });
    document.addEventListener('change', function (e) {
        if (e.target.matches('[data-upload]') && e.target.files[0]) send(e.target.closest('.recorder'), e.target.files[0], e.target.files[0].name);
    });
    // Leaving by a link or button on the site does not count as leaving the page, so it is asked here.
    ['click', 'submit'].forEach(function (what) {
        document.addEventListener(what, function (e) {
            if (!unsaved() || (what === 'click' && (!e.target.closest('a[href]') || e.target.closest('a[download]')))) return;
            if (!window.confirm('Your recording is not saved yet. Leave without it?')) { e.preventDefault(); e.stopPropagation(); }
            else if (!now) kept = null;
        }, true);
    });
    window.addEventListener('beforeunload', function (e) { if (unsaved()) e.preventDefault(); });
}());
