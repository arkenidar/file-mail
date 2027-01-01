<?php
// file-mail compose/upload UI — separate from mdisplay.php (message showing).
// Target message-directory is given by ?dir= (relative to mclient/clients).
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

$dir = isset($_GET['dir']) ? trim($_GET['dir'], '/') : '0/send/draft/hello';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>file-mail compose</title>

    <!-- shared mic-rec library, reused via http links (GitHub Pages) -->
    <script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder.js"></script>
    <script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder-mp3.js"></script>
</head>
<body>

    <h1>file-mail compose</h1>
    <p>Target message-directory: <code><?php echo htmlspecialchars($dir, ENT_QUOTES); ?></code>
        (<a href="/mclient/scripts/client/mdisplay.php?dir=<?php echo htmlspecialchars($dir, ENT_QUOTES); ?>">view</a>)</p>

    <section id="ptt" style="margin: 1em 0;">
        <input id="ptt-name" type="text" placeholder="ptt-YYYYMMDD-HHMMSS.mp3" style="width: 22em;">
        <button id="ptt-button" type="button"
                data-dir="<?php echo htmlspecialchars($dir, ENT_QUOTES); ?>"
                style="font-size:1.2em; padding:0.6em 1.4em;">🔴 Push to Talk (hold)</button>
        <span id="ptt-status"></span>
    </section>

    <section id="upload" style="margin: 1em 0;">
        <form method="post" enctype="multipart/form-data"
              action="/mclient/scripts/client/upload.php">
            <input type="hidden" name="dir" value="<?php echo htmlspecialchars($dir, ENT_QUOTES); ?>">
            <input type="hidden" name="redirect" value="/mclient/scripts/client/mcompose.php?dir=<?php echo htmlspecialchars($dir, ENT_QUOTES); ?>">
            <input type="file" name="file" required>
            <input type="text" name="name" placeholder="name (optional — defaults to file name)">
            <button type="submit">Upload file</button>
        </form>
    </section>

    <script src="/mclient/scripts/client/ptt.js"></script>

</body>
</html>

