/* file-mail Push-To-Talk client.
 * Reuses the shared MicRecorder library (loaded on the page via http links).
 * Reads the target message-directory from the PTT button's data-dir attribute
 * and the target filename from the #ptt-name input.
 * A PTT clip is just a file: it is uploaded through the general upload endpoint.
 */
(function () {
    'use strict';

    var button = document.getElementById('ptt-button');
    if (!button) return;
    var status = document.getElementById('ptt-status');
    var nameInput = document.getElementById('ptt-name');
    var dir = button.getAttribute('data-dir') || '';

    function setStatus(s) { if (status) status.textContent = s; }

    if (!dir) {
        setStatus('PTT unavailable: not inside a message-directory.');
        button.disabled = true;
        return;
    }
    if (!window.MicRecorder || !MicRecorder.isSupported()) {
        setStatus('PTT unavailable: microphone/MediaRecorder not supported (need HTTPS).');
        button.disabled = true;
        return;
    }

    function pad(n) { return (n < 10 ? '0' : '') + n; }

    function defaultName() {
        var d = new Date();
        return 'ptt-' + d.getFullYear() + pad(d.getMonth() + 1) + pad(d.getDate())
             + '-' + pad(d.getHours()) + pad(d.getMinutes()) + pad(d.getSeconds()) + '.mp3';
    }

    if (nameInput && !nameInput.value) {
        nameInput.value = defaultName();
    }

    var rec = null;
    var recording = false;  // true once rec.start() has resolved
    var shouldStop = false; // released before recording actually started

    function finish() {
        var r = rec;
        if (!r) return;
        if (!recording) { shouldStop = true; return; } // still waiting for mic; stop right after start
        rec = null;
        recording = false;
        shouldStop = false;
        button.classList.remove('recording');

        var name = (nameInput && nameInput.value.trim()) ? nameInput.value.trim() : defaultName();
        setStatus('encoding…');
        r.stop()
            .then(function (result) {
                if (result.durationMs < 250) {
                    throw new Error('recording too short (' + result.durationMs + ' ms) — hold the button a bit longer');
                }
                return r.exportMP3({ kbps: 128 });
            })
            .then(function (mp3) {
                setStatus('uploading…');
                // upload the exported MP3 blob (NOT the native WebM recording)
                return MicRecorder.upload(mp3.blob, '/mclient/scripts/client/upload.php', {
                    fieldName: 'file',
                    filename: name,
                    fields: { dir: dir }
                }).then(function (res) {
                    return res.json().then(function (data) {
                        if (!data.ok) throw new Error(data.error || 'upload failed');
                        return data;
                    });
                });
            })
            .then(function (data) {
                setStatus('saved ' + data.saved + (data.updated ? ' (updated)' : ''));
                setTimeout(function () { location.reload(); }, 600);
            })
            .catch(function (err) {
                setStatus('error: ' + err.message);
            });
    }

    button.addEventListener('pointerdown', function (e) {
        e.preventDefault();
        if (rec) return;
        try { button.setPointerCapture(e.pointerId); } catch (_) {}
        var r = new MicRecorder();
        rec = r;
        recording = false;
        shouldStop = false;
        r.start().then(function () {
            recording = true;
            setStatus('recording…');
            button.classList.add('recording');
            if (shouldStop) finish();
        }).catch(function (err) {
            setStatus('error: ' + err.message);
            rec = null;
            recording = false;
        });
    });

    button.addEventListener('pointerup', finish);
    button.addEventListener('pointercancel', finish);
})();
