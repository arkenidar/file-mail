<?php
// file-mail message viewer — server-agnostic (no rewrite): uses ?dir=
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

require_once dirname(__DIR__, 3) . '/lib/file_mail.php';

$rel = isset($_GET['dir']) ? trim($_GET['dir'], '/') : '';

// URL-prefix-agnostic paths: work under /mclient/…, at the site root, or any prefix.
$scriptUrl = isset($_SERVER['SCRIPT_NAME']) && $_SERVER['SCRIPT_NAME'] !== ''
    ? $_SERVER['SCRIPT_NAME']
    : '/mclient/scripts/client/mdisplay.php';
$scriptDirUrl = rtrim(dirname($scriptUrl), '/');   // …/scripts/client
$gatewayUrl = $scriptDirUrl . '/data.php';         // read gateway for message files

// Authorization: viewing a peer's mailbox requires the "r" ability on that peer.
$peer = file_mail_peer($rel);
file_mail_require_ability('mclient', $peer, 'r');

$realDir = file_mail_resolve(file_mail_mail_root('mclient'), $rel);
if ($realDir === null || !is_dir($realDir)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'directory not found';
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>message-display</title>
    <style>
        li.new { background: #d4edda; }
        li.updated { background: #fff3cd; }
        li.removed { opacity: .4; text-decoration: line-through; }
        .badge { margin-left: .5em; font-size: .8em; font-weight: bold; }
        .badge.new { color: #155724; }
        .badge.updated { color: #856404; }
        .badge.removed { color: #721c24; }
        #poll-status { color: #333; font-size: .9em; min-height: 1.2em; }
        .broken { outline: 2px dashed #c00; opacity: .5; }
        a.broken { color: #c00; text-decoration: line-through; }
    </style>
</head>

<body>

    <h1>message-display</h1>
    <p>This script is used to list and process files in a specific directory.</p>

    <p>Current directory: <code><?php echo htmlspecialchars($rel, ENT_QUOTES); ?></code>
        (<a href="<?php echo htmlspecialchars($scriptDirUrl . '/mcompose.php?dir=' . $rel, ENT_QUOTES); ?>">compose</a>)</p>

    <ul id="file-list">
        <?php

        $files = scandir($realDir);
        $files = array_diff($files, array('.', '..'));
        $mtimeMap = [];
        foreach ($files as $f) {
            $fp = $realDir . '/' . $f;
            if (is_file($fp)) {
                $mtimeMap[$f] = filemtime($fp);
            }
        }
        if (empty($files)) {
            echo "No files found in the directory.";
        } else {
            foreach ($files as $file) {
                $filePath = $realDir . '/' . $file;
                if (is_file($filePath)) {
                    $v = filemtime($filePath);
                    $fileHref = $gatewayUrl . '?f=' . file_mail_encode_path(($rel !== '' ? $rel . '/' : '') . $file) . '&v=' . $v;
                    echo "<li data-name='" . htmlspecialchars($file, ENT_QUOTES) . "' data-mtime='$v'><a href='" . htmlspecialchars($fileHref, ENT_QUOTES) . "'>" . htmlspecialchars($file, ENT_QUOTES) . "</a><span class='badge'></span></li>\n";
                } else if (is_dir($filePath)) {
                    $subRel = ($rel === '') ? $file : $rel . '/' . $file;
                    $href = $scriptDirUrl . '/mdisplay.php?dir=' . $subRel;
                    echo "<li><a href='" . htmlspecialchars($href, ENT_QUOTES) . "'>" . htmlspecialchars($file, ENT_QUOTES) . "</a> (Directory)</li>\n";
                } else {
                    echo htmlspecialchars($file, ENT_QUOTES) . " is not a valid file.\n";
                }
            }
        }
        ?>
    </ul>

    <p id="poll-status" aria-live="polite"></p>

    <?php
    $md_files = array_filter($files, function ($file) {
        return pathinfo($file, PATHINFO_EXTENSION) === 'md';
    });
    echo "<h3>Markdown Files</h3><ul id='markdown-list'>";
    foreach ($md_files as $md_file) {
        $v = filemtime($realDir . '/' . $md_file);
        $mdHref = $gatewayUrl . '?f=' . file_mail_encode_path(($rel !== '' ? $rel . '/' : '') . $md_file) . '&v=' . $v;
        echo "<li data-md='" . htmlspecialchars($md_file, ENT_QUOTES) . "' data-mtime='$v'>"
           . "<a href='" . htmlspecialchars($mdHref, ENT_QUOTES) . "'>" . htmlspecialchars($md_file, ENT_QUOTES) . "</a><br>"
           . "<div class='markdown-url' data-fname='" . htmlspecialchars($md_file, ENT_QUOTES) . "' data-url='" . htmlspecialchars($mdHref, ENT_QUOTES) . "'></div>"
           . "</li>\n";
    }
    echo "</ul>";
    ?>
    <script src="https://cdn.jsdelivr.net/npm/marked/marked.min.js"></script>
    <script>
    // Deterministic markdown renderer (replaces the external markdown.js auto-loader so
    // the initial render no longer depends on a dynamically-inserted script's onload).
    function processMarkdownElements() {
        if (typeof marked === 'undefined' || typeof marked.parse !== 'function') {
            return Promise.resolve();
        }
        function viewContent(content, node) {
            node.insertAdjacentElement('afterend', document.createElement('div'));
            node.style.display = 'none';
            var newNode = node.nextSibling;
            newNode.innerHTML = marked.parse(content);
            newNode.className = 'markdown-to-html';
        }
        var jobs = [];
        document.querySelectorAll('.markdown-inline').forEach(function (node) {
            node.style.whiteSpace = 'pre';
            var markdown = node.innerText;
            node.style.whiteSpace = 'normal';
            viewContent(markdown, node);
        });
        document.querySelectorAll('.markdown-url').forEach(function (node) {
            jobs.push(
                fetch(node.dataset.url)
                    .then(function (response) { return response.text(); })
                    .then(function (text) { viewContent(text, node); })
            );
        });
        return Promise.all(jobs);
    }
    </script>

    <script>
    window.__fileMailDir = <?php echo json_encode($rel); ?>;
    window.__fileMailGateway = <?php echo json_encode($gatewayUrl); ?>;
    window.__fileMailGwUrl = function (name, mtime) {
        var rel = (window.__fileMailDir ? window.__fileMailDir + '/' : '') + name;
        var f = rel.split('/').map(function (s) { return encodeURIComponent(s); }).join('/');
        var u = window.__fileMailGateway + '?f=' + f;
        if (mtime != null) u += '&v=' + mtime;
        return u;
    };
    window.__fileMailMtimes = <?php echo json_encode($mtimeMap, JSON_UNESCAPED_SLASHES); ?>;
    (function () {
        function bust(node) {
            var mtimes = window.__fileMailMtimes || {};
            ['href', 'src'].forEach(function (attr) {
                Array.prototype.forEach.call(node.querySelectorAll('[' + attr + ']'), function (el) {
                    if (el.dataset.fname) return; // already processed
                    var v = el.getAttribute(attr) || '';
                    if (/^(https?:|mailto:|javascript:|data:|\/|#)/.test(v)) return;
                    var name = v.split('?')[0].split('#')[0].replace(/^\.\//, '');
                    el.dataset.fname = name;
                    if (Object.prototype.hasOwnProperty.call(mtimes, name)) {
                        el.setAttribute(attr, window.__fileMailGwUrl(name, mtimes[name]));
                        el.classList.remove('broken');
                    } else if (name.indexOf('/') === -1) {
                        // same-directory reference to a missing file → mark broken
                        el.classList.add('broken');
                    }
                });
            });
        }
        var mo = new MutationObserver(function (mutations) {
            mutations.forEach(function (m) {
                if (m.type === 'attributes' && m.attributeName === 'class' &&
                    m.target.classList && m.target.classList.contains('markdown-to-html')) {
                    bust(m.target);
                }
            });
        });
        mo.observe(document.body, { subtree: true, attributes: true, attributeFilter: ['class'] });
        document.querySelectorAll('.markdown-to-html').forEach(bust);
    })();
    </script>

    <script>
    (function () {
        var ul = document.getElementById('file-list');
        var status = document.getElementById('poll-status');
        var dir = <?php echo json_encode($rel); ?>;

        function escapeHtml(s) {
            return String(s).replace(/[&<>"']/g, function (c) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
            });
        }
        function badge(li, text, cls) {
            var b = li.querySelector('.badge');
            if (b) { b.textContent = text; b.className = 'badge ' + cls; }
        }
        function findLi(name) {
            var found = null;
            Array.prototype.forEach.call(ul.querySelectorAll('li[data-name]'), function (li) {
                if (li.getAttribute('data-name') === name) found = li;
            });
            return found;
        }
        function refreshMarkdown() {
            var mtimes = window.__fileMailMtimes || {};
            document.querySelectorAll('.markdown-url').forEach(function (d) {
                var name = d.dataset.fname || '';
                if (Object.prototype.hasOwnProperty.call(mtimes, name)) {
                    d.setAttribute('data-url', window.__fileMailGwUrl(name, mtimes[name]));
                }
            });
            document.querySelectorAll('.markdown-to-html').forEach(function (d) { d.remove(); });
            document.querySelectorAll('.markdown-url').forEach(function (d) { d.style.display = ''; });
            if (typeof processMarkdownElements === 'function') processMarkdownElements();
        }

        function reloadMedia(name, mtime) {
            document.querySelectorAll('.markdown-to-html').forEach(function (container) {
                // media elements → live-reload their source
                container.querySelectorAll('img[src], audio[src], video[src], source[src]').forEach(function (el) {
                    if (el.dataset.fname === name) {
                        el.setAttribute('src', window.__fileMailGwUrl(name, mtime));
                        el.classList.remove('broken');
                        if (el.tagName === 'SOURCE' && el.parentElement && typeof el.parentElement.load === 'function') {
                            el.parentElement.load();
                        }
                    }
                });
                // links to the file → refresh their URL
                container.querySelectorAll('a[href]').forEach(function (el) {
                    if (el.dataset.fname === name) {
                        el.setAttribute('href', window.__fileMailGwUrl(name, mtime));
                        el.classList.remove('broken');
                    }
                });
            });
        }

        function markBroken(name) {
            document.querySelectorAll('.markdown-to-html').forEach(function (container) {
                container.querySelectorAll('img[src], audio[src], video[src], source[src], a[href]').forEach(function (el) {
                    if (el.dataset.fname === name) {
                        el.classList.add('broken');
                    }
                });
            });
        }

        function syncMarkdown(files) {
            var mdList = document.getElementById('markdown-list');
            if (!mdList) return;
            var mdCurrent = {};
            files.forEach(function (f) {
                if (f.type === 'file' && /\.md$/i.test(f.name)) mdCurrent[f.name] = f;
            });

            var changed = false;

            // remove deleted .md entries
            Array.prototype.forEach.call(mdList.querySelectorAll('li[data-md]'), function (li) {
                var name = li.getAttribute('data-md');
                if (!(name in mdCurrent)) { li.remove(); changed = true; }
            });

            // add new .md entries
            for (var name in mdCurrent) {
                var found = null;
                Array.prototype.forEach.call(mdList.querySelectorAll('li[data-md]'), function (li) {
                    if (li.getAttribute('data-md') === name) found = li;
                });
                if (!found) {
                    var f = mdCurrent[name];
                    var li = document.createElement('li');
                    li.setAttribute('data-md', name);
                    li.setAttribute('data-mtime', f.mtime);
                    li.innerHTML = '<a href="' + escapeHtml(window.__fileMailGwUrl(name, f.mtime)) + '">' + escapeHtml(name) + '</a><br><div class="markdown-url" data-fname="' + escapeHtml(name) + '" data-url="' + escapeHtml(window.__fileMailGwUrl(name, f.mtime)) + '"></div>';
                    mdList.appendChild(li);
                    changed = true;
                }
            }

            // detect updated .md entries
            Array.prototype.forEach.call(mdList.querySelectorAll('li[data-md]'), function (li) {
                var name = li.getAttribute('data-md');
                var f = mdCurrent[name];
                if (f && parseInt(li.getAttribute('data-mtime'), 10) !== f.mtime) {
                    li.setAttribute('data-mtime', f.mtime);
                    changed = true;
                }
            });

            if (changed) refreshMarkdown();
        }

        function poll() {
            fetch(<?php echo json_encode($scriptDirUrl . '/list.php'); ?> + '?dir=' + encodeURI(dir), { cache: 'no-store' })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.ok) return;
                    var current = {};
                    data.files.forEach(function (f) { if (f.type === 'file') current[f.name] = f; });

                    var events = [];

                    // per-item diff against the DOM (persistent state)
                    Array.prototype.forEach.call(ul.querySelectorAll('li[data-name]'), function (li) {
                        var name = li.getAttribute('data-name');
                        var f = current[name];
                        if (!f) {
                            // deleted: mark removed once, then persist it
                            if (!li.classList.contains('removed')) {
                                li.classList.remove('new', 'updated');
                                li.classList.add('removed');
                                badge(li, 'removed', 'removed');
                                events.push('removed: ' + name);
                                markBroken(name);
                            }
                        } else {
                            var wasRemoved = li.classList.contains('removed');
                            var mtime = parseInt(li.getAttribute('data-mtime'), 10) || 0;
                            if (wasRemoved || mtime !== f.mtime) {
                                // updated (or re-appeared after deletion)
                                li.classList.remove('removed');
                                li.classList.add('updated');
                                li.setAttribute('data-mtime', f.mtime);
                                var a = li.querySelector('a');
                                if (a) a.setAttribute('href', window.__fileMailGwUrl(name, f.mtime));
                                badge(li, 'updated', 'updated');
                                events.push('updated: ' + name);
                                window.__fileMailMtimes = window.__fileMailMtimes || {};
                                window.__fileMailMtimes[name] = f.mtime;
                                reloadMedia(name, f.mtime);
                            } else {
                                li.classList.remove('new', 'updated', 'removed');
                                badge(li, '', '');
                            }
                        }
                    });

                    // add brand-new rows
                    for (var name in current) {
                        if (!findLi(name)) {
                            var f = current[name];
                            var li = document.createElement('li');
                            li.setAttribute('data-name', name);
                            li.setAttribute('data-mtime', f.mtime);
                            li.innerHTML = '<a href="' + escapeHtml(window.__fileMailGwUrl(name, f.mtime)) + '">' + escapeHtml(name) + '</a><span class="badge"></span>';
                            li.classList.add('new');
                            badge(li, 'new', 'new');
                            ul.appendChild(li);
                            events.push('new: ' + name);
                            window.__fileMailMtimes = window.__fileMailMtimes || {};
                            window.__fileMailMtimes[name] = f.mtime;
                        }
                    }

                    status.textContent = events.length
                        ? events.join(' · ') + '  (' + new Date().toLocaleTimeString() + ')'
                        : 'no changes (' + new Date().toLocaleTimeString() + ')';

                    syncMarkdown(data.files);

                    // a newly-added file may be referenced by any markdown → re-render to sync references
                    if (events.some(function (e) { return e.indexOf('new: ') === 0; })) {
                        refreshMarkdown();
                    }
                })
                .catch(function () { status.textContent = 'polling error'; });
        }

        setInterval(poll, 3000);
        refreshMarkdown(); // deterministic initial render (marked is loaded synchronously above)
    })();
    </script>

</body>

</html>