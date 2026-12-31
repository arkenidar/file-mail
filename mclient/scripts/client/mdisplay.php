<?php
// file-mail message viewer — server-agnostic (no rewrite): uses ?dir=
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

$rel = isset($_GET['dir']) ? trim($_GET['dir'], '/') : '';

$base = dirname(__DIR__, 2) . '/clients'; // <repo>/mclient/clients
$realBase = realpath($base);
$realDir = ($rel === '') ? $realBase : realpath($base . '/' . $rel);
if ($realBase === false || $realDir === false || strpos($realDir . '/', $realBase . '/') !== 0) {
    $realDir = $realBase; // invalid dir → fall back to the mail root
    $rel = '';
}

$urlPath = '/mclient/clients' . ($rel !== '' ? '/' . $rel : '') . '/';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>message-display</title>
    <base href="<?php echo htmlspecialchars($urlPath, ENT_QUOTES); ?>">
</head>

<body>

    <h1>message-display</h1>
    <p>This script is used to list and process files in a specific directory.</p>

    <p>Current directory: <code><?php echo htmlspecialchars($rel, ENT_QUOTES); ?></code>
        (<a href="/mclient/scripts/client/mcompose.php?dir=<?php echo htmlspecialchars($rel, ENT_QUOTES); ?>">compose</a>)</p>

    <ul>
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
                    echo "<li><a href='" . htmlspecialchars($file, ENT_QUOTES) . "?v=$v'>" . htmlspecialchars($file, ENT_QUOTES) . "</a></li>\n";
                } else if (is_dir($filePath)) {
                    $subRel = ($rel === '') ? $file : $rel . '/' . $file;
                    $href = '/mclient/scripts/client/mdisplay.php?dir=' . $subRel;
                    echo "<li><a href='" . htmlspecialchars($href, ENT_QUOTES) . "'>" . htmlspecialchars($file, ENT_QUOTES) . "</a> (Directory)</li>\n";
                } else {
                    echo htmlspecialchars($file, ENT_QUOTES) . " is not a valid file.\n";
                }
            }
        }
        ?>
    </ul>

    <?php
    $md_files = array_filter($files, function ($file) {
        return pathinfo($file, PATHINFO_EXTENSION) === 'md';
    });
    if (!empty($md_files)) {
        echo "<h3>Markdown Files</h3><ul>";
        echo "<script src='https://arkenidar.com/app/lib/html-markdown/markdown.js'></script>";
        foreach ($md_files as $md_file) {
            $v = filemtime($realDir . '/' . $md_file);
            echo "<li><a href='" . htmlspecialchars($md_file, ENT_QUOTES) . "?v=$v'>" . htmlspecialchars($md_file, ENT_QUOTES) . "</a><br>\n";
            echo "<div class='markdown-url' data-url='" . htmlspecialchars($md_file, ENT_QUOTES) . "?v=$v'></div>\n";
            echo "</li>\n";
        }
        echo "</ul>";
    } else {
        echo "<p>No Markdown files found in the directory.</p>";
    }
    ?>

    <script>
    window.__fileMailMtimes = <?php echo json_encode($mtimeMap, JSON_UNESCAPED_SLASHES); ?>;
    (function () {
        var mtimes = window.__fileMailMtimes || {};
        function bust(node) {
            ['href', 'src'].forEach(function (attr) {
                Array.prototype.forEach.call(node.querySelectorAll('[' + attr + ']'), function (el) {
                    var v = el.getAttribute(attr) || '';
                    if (/^(https?:|mailto:|javascript:|data:|\/|#)/.test(v)) return;
                    var name = v.split('?')[0].split('#')[0].replace(/^\.\//, '');
                    if (Object.prototype.hasOwnProperty.call(mtimes, name) && v.indexOf('?v=') === -1) {
                        el.setAttribute(attr, v + (v.indexOf('?') === -1 ? '?' : '&') + 'v=' + mtimes[name]);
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

</body>

</html>