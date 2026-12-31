# file-mail

> "files + mail = mail-file'd"

A mail system where a **message is a directory of files** — instead of a text
body, you mail files (text, images, audio, …). Client/server over PHP +
`.htaccess`.

Live demo: https://workerbase.org/mclient/clients/0/send/draft/hello/

## Structure

```
mclient/                 # the mail client (browser / HTML)
  clients/
    0/                   # peer 0
    1/                   # peer 1
      challenges/        # challenge files (p2p handshake)
      send/
        draft/<name>/    # a mail being composed (a folder of files)
        sent/<name>/     # a sent mail
      receive/
        incoming/        # inbox
        archived/        # archive
  scripts/client/        # client scripts
    mcompose.php         # compose/upload page (separate from message showing)
    upload.php           # general file upload endpoint (Basic-Auth protected)
    ptt.js               # Push-To-Talk voice recorder UI
mserver/                 # the mail server (p2p relay)
  clients/…
  scripts/server/
    upload.php           # (stub) server-side upload
    download.php         # (stub) server-side download
scripts/                 # ops/admin scripts
  htpasswd-user.sh       # manage Basic-Auth users (.htpasswd)
mail-file.md             # original design notes
```

## Message directory

Each mail is a folder of files. `mdisplay.php` (served per-directory via
`.htaccess`) lists the files in the current directory and renders Markdown files
in place. This page is kept as-is.

## Compose / Upload

Composing (recording voice + uploading files) lives on a **separate page**, so
the message-showing page is never affected:

```
/mclient/scripts/client/mcompose.php?dir=0/send/draft/hello
```

`dir` is the target message-directory, relative to `mclient/clients`.

## Push-To-Talk (PTT)

On the compose page, hold **🔴 Push to Talk (hold)** to record; release to stop.

- The clip is encoded as MP3 (128 kbps) and uploaded into the `dir` you opened
  the page with.
- Filename defaults to `ptt-YYYYMMDD-HHMMSS.mp3`; type a name in the box to
  override it.

Uses the shared mic-recorder library, reused by http link (not vendored or
symlinked):

```html
<script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder.js"></script>
<script src="https://arkenidar.github.io/w3-mic-rec/mic-recorder-mp3.js"></script>
```

## General file upload

Any file can be uploaded into the target directory — a PTT clip is just a
special case of this. Use the **Upload file** form on the compose page.

- Target = the directory currently being viewed.
- Name = the `name` field, or the uploaded file's own name if empty.
- Re-uploading an existing name **overwrites** it (update).
- Server denies executable/config extensions (`.php`, `.htaccess`, …) as
  defense-in-depth; 100 MiB max size.

Endpoint: `POST /mclient/scripts/client/upload.php`

| field       | meaning |
|-------------|---------|
| `file`      | the file (multipart) |
| `dir`       | target directory, relative to `mclient/clients` |
| `name`      | optional target filename |
| `redirect`  | optional URL to redirect to on success (used by the HTML form) |

Responses:
- fetch (PTT): `{"ok":true,"saved":"…","updated":false,"bytes":…}`
- HTML form: `302` to `redirect`

## Authorization

Reads are public. **Uploads require HTTP Basic Auth.**

- Protected by `mclient/scripts/client/.htaccess` (`<Files "upload.php">`).
- Credentials live in `/var/www/workerbase.org/.htpasswd` (outside the docroot,
  not tracked in this repo).

Manage users with the helper script (run from the repo root):

```bash
sudo scripts/htpasswd-user.sh <username>              # prompt for password
sudo scripts/htpasswd-user.sh <username> <password>   # non-interactive
sudo scripts/htpasswd-user.sh --delete <username>     # remove a user
```

On first upload the browser prompts for the username/password and caches it for
the session.

## Requirements

- PHP 8.x, Apache with `mod_php` and `AllowOverride All`.
- HTTPS — `getUserMedia`/microphone requires a secure context.

## Installation

The code derives its paths from `__DIR__`, so it can live anywhere. One-time
per-deployment setup:

1. Clone the repo.
2. Point Apache's `DocumentRoot` at a directory containing a symlink
   `mclient -> <repo>/mclient`.
3. Run the installer (writes the absolute `AuthUserFile` path and creates the
   `.htpasswd`):
   ```bash
   sudo scripts/install.sh
   ```
4. Add a user: `sudo scripts/htpasswd-user.sh <username>`.
5. Ensure the vhost `<Directory>` block for the repo allows `.htaccess`
   (`AllowOverride All`), then reload Apache (`systemctl reload apache2`).

## Deploy layout (this VPS)

```
/var/www/workerbase.org/gh/file-mail   # this repo (git clone)
/var/www/workerbase.org/public_html    # docroot — only: mclient -> gh/file-mail/mclient (symlink)
/var/www/workerbase.org/.htpasswd      # Basic-Auth credentials (not in repo)
```

The Apache vhost must allow `.htaccess` for both the docroot and the real
symlink target:

```apache
<Directory /var/www/workerbase.org/public_html>
    AllowOverride All
    Require all granted
</Directory>

<Directory /var/www/workerbase.org/gh/file-mail>
    Options FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
```

The shared mic-recorder library is reused by http link from
`https://arkenidar.github.io/w3-mic-rec/` (the deployed `arkenidar/w3-mic-rec`
repo) — no copy or symlink.
