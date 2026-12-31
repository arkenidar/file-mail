<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>message-display</title>

    <!-- shared mic-rec library, reused via http links (GitHub Pages) -->
    <script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder.js"></script>
    <script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder-mp3.js"></script>
</head>

<body>

    <h1>message-display</h1>
    <p>This script is used to list and process files in a specific directory.</p>

    <?php
    $uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    echo "<p>Current URI: $uri</p>";

    $dir = "/var/www/workerbase.org/public_html/$uri";

    // message-directory path relative to the mail tree root (used by uploads)
    $mailRoot = '/var/www/workerbase.org/public_html/mclient/clients';
    $relDir = '';
    $realDir  = realpath($dir);
    $realRoot = realpath($mailRoot);
    if ($realDir !== false && $realRoot !== false && strpos($realDir . '/', $realRoot . '/') === 0) {
        $relDir = trim(substr($realDir, strlen($realRoot)), '/');
    }
    ?>

    <section id="ptt" style="margin: 1em 0;">
        <input id="ptt-name" type="text" placeholder="ptt-YYYYMMDD-HHMMSS.mp3" style="width: 22em;">
        <button id="ptt-button" type="button"
                data-dir="<?php echo htmlspecialchars($relDir, ENT_QUOTES); ?>"
                style="font-size:1.2em; padding:0.6em 1.4em;">🔴 Push to Talk (hold)</button>
        <span id="ptt-status"></span>
    </section>

    <section id="upload" style="margin: 1em 0;">
        <form method="post" enctype="multipart/form-data"
              action="/mclient/scripts/client/upload.php">
            <input type="hidden" name="dir" value="<?php echo htmlspecialchars($relDir, ENT_QUOTES); ?>">
            <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($uri, ENT_QUOTES); ?>">
            <input type="file" name="file" required>
            <input type="text" name="name" placeholder="name (optional — defaults to file name)">
            <button type="submit">Upload file</button>
        </form>
    </section>

    <script src="/mclient/scripts/client/ptt.js"></script>

    <ul>
        <?php

        $files = scandir($dir);
        $files = array_diff($files, array('.', '..'));
        if (empty($files)) {
            echo "No files found in the directory.";
        } else {
            foreach ($files as $file) {
                $filePath = $dir . '/' . $file;
                if (is_file($filePath)) {
                    echo "<li><a href='$file'>$file</a></li>\n";
                    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'mp3') {
                        echo "<audio controls src='$file' style='display:block; margin:0.2em 0 0.6em 1em;'></audio>\n";
                    }
                } else if (is_dir($filePath)) {
                    echo "<li><a href='$file'>$file</a> (Directory)</li>\n";
                } else {
                    echo "$file is not a valid file.\n";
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
            echo "<li><a href='$md_file'>$md_file</a><br>\n";
            echo "<div class='markdown-url' data-url='$md_file'></div>\n";
            echo "</li>\n";
        }
        echo "</ul>";
    } else {
        echo "<p>No Markdown files found in the directory.</p>";
    }
    ?>

</body>

</html>