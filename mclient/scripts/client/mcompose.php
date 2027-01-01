<?php
// file-mail compose/upload UI — separate from mdisplay.php (message showing).
// Target message-directory is given by ?dir= (relative to mclient/clients).
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: Thu, 01 Jan 1970 00:00:00 GMT');

require_once dirname(__DIR__, 3) . '/lib/file_mail.php';

$dir = isset($_GET['dir']) ? trim($_GET['dir'], '/') : '0/send/draft/hello';

// Authorization: the compose UI is the write surface — requires "rw" on the peer.
file_mail_require_ability('mclient', file_mail_peer($dir), 'rw');

$scriptUrl = isset($_SERVER['SCRIPT_NAME']) && $_SERVER['SCRIPT_NAME'] !== ''
    ? $_SERVER['SCRIPT_NAME']
    : '/mclient/scripts/client/mcompose.php';
$scriptDirUrl = rtrim(dirname($scriptUrl), '/'); // …/scripts/client
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>file-mail compose</title>
    <style>
        /* hold-to-talk button: keep its label from being selected/highlighted while holding */
        #ptt-button {
            -webkit-user-select: none;
            user-select: none;
        }
    </style>

    <!-- shared mic-rec library, reused via http links (GitHub Pages) -->
    <script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder.js"></script>
    <script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder-mp3.js"></script>
</head>
<body>

    <h1>file-mail compose</h1>
    <p>Target message-directory: <code><?php echo htmlspecialchars($dir, ENT_QUOTES); ?></code>
        (<a href="<?php echo htmlspecialchars($scriptDirUrl . '/mdisplay.php?dir=' . $dir, ENT_QUOTES); ?>">view</a>)</p>

    <section id="ptt" style="margin: 1em 0;">
        <input id="ptt-name" type="text" placeholder="ptt-YYYYMMDD-HHMMSS.mp3" style="width: 22em;">
        <button id="ptt-button" type="button"
                data-dir="<?php echo htmlspecialchars($dir, ENT_QUOTES); ?>"
                style="font-size:1.2em; padding:0.6em 1.4em;">🔴 Push to Talk (hold)</button>
        <span id="ptt-status"></span>
    </section>

    <section id="upload" style="margin: 1em 0;">
        <form method="post" enctype="multipart/form-data"
              action="<?php echo htmlspecialchars($scriptDirUrl . '/upload.php', ENT_QUOTES); ?>">
            <input type="hidden" name="dir" value="<?php echo htmlspecialchars($dir, ENT_QUOTES); ?>">
            <input type="hidden" name="redirect" value="<?php echo htmlspecialchars($scriptDirUrl . '/mcompose.php?dir=' . $dir, ENT_QUOTES); ?>">
            <input type="file" name="file" required>
            <input type="text" name="name" placeholder="name (optional — defaults to file name)">
            <button type="submit">Upload file</button>
        </form>
    </section>

    <script src="<?php echo htmlspecialchars($scriptDirUrl . '/ptt.js', ENT_QUOTES); ?>"></script>

</body>
</html>

