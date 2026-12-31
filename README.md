# file-mail

> "files + mail = mail-file'd"

A mail system where a **message is a directory of files** — instead of a text
body, you mail files (text, images, audio, …). Pure PHP — server-agnostic
(Apache, nginx, `php -S`, FrankenPHP, …).

Live demo: https://workerbase.org/mclient/scripts/client/mdisplay.php?dir=0/send/draft/hello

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
    mdisplay.php         # message viewer (lists + renders Markdown)
    mcompose.php         # compose/upload page (separate from message showing)
    upload.php           # general file upload endpoint (Basic-Auth protected)
    auth.php             # PHP Basic Auth helper (reads .htpasswd)
    ptt.js               # Push-To-Talk voice recorder UI
mserver/                 # the mail server (p2p relay)
  clients/…
  scripts/server/
    upload.php           # (stub) server-side upload
    download.php         # (stub) server-side download
scripts/                 # ops/admin scripts
  install.sh             # one-time setup (.htpasswd + config.php)
  htpasswd-user.sh       # manage Basic-Auth users (.htpasswd)
mail-file.md             # original design notes
```

## Message directory

Each mail is a folder of files. `mdisplay.php?dir=<rel>` lists the files in a
directory and renders Markdown files in place (no rewrite needed).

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

- Protected in PHP (`auth.php`): `upload.php` verifies Basic Auth against
  `.htpasswd` (bcrypt) itself — no server-level auth config.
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

- PHP 8.x (any web server — Apache, nginx+php-fpm, `php -S`, FrankenPHP, …).
- HTTPS — `getUserMedia`/microphone requires a secure context.

## Installation

The code derives its paths from `__DIR__` and needs **no web-server config**.
One-time per-deployment setup:

1. Clone the repo.
2. Serve `mclient/` at `/mclient/…` (a symlink in your docroot, or any router).
3. Run the installer (creates the `.htpasswd` and `config.php`):
   ```bash
   sudo scripts/install.sh
   ```
4. Add a user: `sudo scripts/htpasswd-user.sh <username>`.
5. Optional: raise `upload_max_filesize` / `post_max_size` in `php.ini` for
   uploads larger than the default (2 MiB).

## Deploy layout (this VPS)

```
/var/www/workerbase.org/gh/file-mail   # this repo (git clone)
/var/www/workerbase.org/public_html    # docroot — only: mclient -> gh/file-mail/mclient (symlink)
/var/www/workerbase.org/.htpasswd      # Basic-Auth credentials (not in repo)
/var/www/workerbase.org/gh/file-mail/config.php   # generated by install.sh (gitignored)
```

No Apache/nginx/`.htaccess` config is required — the app is plain PHP.

The shared mic-recorder library is reused by http link from
`https://arkenidar.github.io/w3-mic-rec/` (the deployed `arkenidar/w3-mic-rec`
repo) — no copy or symlink.
