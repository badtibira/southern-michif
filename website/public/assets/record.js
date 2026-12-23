// Records sound or video in the browser, and sends files in small parts.
(function () {
    'use strict';
    var PART = 4 * 1024 * 1024;
    var now = null;

    function say(box, text) { box.querySelector('[data-status]').textContent = text; }

    function release() {
        if (!now) return;
        now.stream.getTracks().forEach(function (t) { t.stop(); });
        now.live.srcObject = null;
        now.live.hidden = true;
        now.button.textContent = now.label;
        clearInterval(now.clock);
        now = null;
    }

    function send(box, blob, name) {
        var key = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        function part(at, tries) {
            say(box, 'Sending ' + Math.round(at / blob.size * 100) + '%. Keep this page open.');
            var form = new FormData();
            var fields = { token: box.dataset.token, item: box.dataset.item, key: key, at: at, total: blob.size, name: name, type: blob.type };
            Object.keys(fields).forEach(function (k) { form.append(k, fields[k]); });
            form.append('part', blob.slice(at, at + PART), 'part');
            fetch('index.php?p=upload', { method: 'POST', body: form }).then(function (r) { return r.json(); }).then(function (a) {
                if (a.error) say(box, a.error);
                else if (a.done) { say(box, 'Saved.'); if (box.isConnected) location.reload(); }
                else part(a.next, 0);
            }).catch(function () {
                if (tries < 1) { setTimeout(function () { part(at, tries + 1); }, 2000); return; }
                say(box, 'The connection dropped. ');
                var again = document.createElement('button');
                again.type = 'button'; again.className = 'as-link'; again.textContent = 'Send it again';
                again.addEventListener('click', function () { send(box, blob, name); });
                box.querySelector('[data-status]').append(again);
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
            button.textContent = 'Stop and save';
            recorder.addEventListener('dataavailable', function (e) { if (e.data.size) parts.push(e.data); });
            recorder.addEventListener('stop', function () {
                var type = (recorder.mimeType || kind + '/webm').split(';')[0];
                var day = new Date().toISOString().slice(0, 10);
                release();
                send(box, new Blob(parts, { type: type }), (kind === 'video' ? 'Video ' : 'Recording ') + day + '.' + (type.indexOf('mp4') > 0 ? (kind === 'video' ? 'mp4' : 'm4a') : 'webm'));
            });
            recorder.start(1000);
        }).catch(function () { say(box, 'The microphone or camera could not be used. Allow it in your browser, or choose a file.'); });
    }

    document.addEventListener('click', function (e) {
        var r = e.target.closest('[data-record]');
        if (r) record(r);
        var l = e.target.closest('[data-locate]');
        if (l && navigator.geolocation) navigator.geolocation.getCurrentPosition(function (p) {
            document.getElementById('f-latitude').value = p.coords.latitude.toFixed(6);
            document.getElementById('f-longitude').value = p.coords.longitude.toFixed(6);
        }, function () { l.textContent = 'Your location is not available. Type it instead.'; });
    });
    document.addEventListener('change', function (e) {
        if (e.target.matches('[data-upload]') && e.target.files[0]) send(e.target.closest('.recorder'), e.target.files[0], e.target.files[0].name);
    });
    window.addEventListener('beforeunload', function (e) { if (now) e.preventDefault(); });
}());
