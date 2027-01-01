# file-mail

> "files + mail = mail-file'd"

A mail system where a **message is a directory of files** — instead of a text
body, you mail files (text, images, audio, …). Pure PHP — server-agnostic
(Apache, nginx, `php -S`, FrankenPHP, …).

Live demo: https://workerbase.org/mclient/scripts/client/mdisplay.php?dir=0/send/draft/hello

## Structure

```
lib/                      # shared library: config, Basic Auth, filesystem ACL, streaming
  file_mail.php
mclient/                  # the mail client (browser / HTML)
  scripts/client/         # client scripts (each enforces an ability)
    mdisplay.php          # message viewer (lists + renders Markdown) — r
    mcompose.php          # compose/upload page — rw
    upload.php            # file upload endpoint — rw
    data.php              # file read gateway (fpassthru + Range) — r
    list.php              # directory listing (JSON) — r
    auth.php              # shim → lib/file_mail.php
    ptt.js                # Push-To-Talk voice recorder UI
mserver/                  # the mail server (p2p relay)
  scripts/server/
    upload.php            # relay write (store-and-forward) — rw
    download.php          # relay read — r
scripts/                  # ops/admin scripts
  install.sh              # one-time setup: --client/--server/--seed/--relay
  challenge.php           # manage ACL grants (r / rw) per side
examples/                 # optional seed/example data (apply with install.sh --seed)
mail-file.md              # original design notes
HISTORY.md                # history-log-diary (design rationale + diary)
```

## Data

Mail content (messages, attachments), the ACL grants, and `config.json` are
**runtime data**, kept out of git. They live in a separate server-data directory
(`<site-root>/data/`). `config.json` is reached via a gitignored symlink at the
repo root; the message/ACL trees (`<data>/mclient/…`, `<data>/mserver/…`) are
**outside the docroot** and are reached only through the PHP gateways
(private-by-default — there is no static URL to message content).

Optional example/seed data lives in `examples/`; it is applied only if you run
`scripts/install.sh --seed`. A plain `scripts/install.sh` gives a clean slate.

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

## Authorization (challenge-based, filesystem ACL)

Access is **private-by-default** and controlled by a filesystem ACL of
"challenge" grants — one file per (accessing user, accessed peer), per side:

```
<data_dir>/<side>/acl/<peer>/<accessor>   →   { "secret": "<bcrypt>", "access": "r"|"rw" }
```

- **`side`** = `mclient` (mailbox) or `mserver` (relay) — per-side ACLs, so a
  client-only / server-only / both host controls its own access.
- **`peer`** = the accessed client integer id (first path segment of `?dir=`/`?f=`).
- **`accessor`** = the identity being granted (Basic Auth username).
- **`secret`** = a shared "challenge" secret; stored only as a bcrypt hash.
  Knowing it grants the ability (a peer-to-peer capability / handshake).
- **`r`** = read + list (viewer, listing, download); **`rw`** = read + list + write
  (compose, upload).

Manage grants (run from the repo root):

```bash
php scripts/challenge.php mclient 0 alice rw   # grant alice read-write on peer 0
php scripts/challenge.php mclient 0 alice --delete
php scripts/challenge.php mclient 0 --list
```

The browser prompts for the accessor/secret once and reuses it for the session.

## Requirements

- PHP 8.x (any web server — Apache, nginx+php-fpm, `php -S`, FrankenPHP, …).
- HTTPS — `getUserMedia`/microphone requires a secure context.

## Installation

The code derives its paths from `__DIR__` and needs **no web-server config**.
One-time per-deployment setup:

1. Clone the repo.
2. Serve the side(s) you installed — URLs are prefix-agnostic:
   ```bash
   php -S localhost:8000 -t mclient          # client app at /scripts/client/…
   php -S localhost:9000 -t mserver          # server app at /scripts/server/…
   # …or serve under a prefix (e.g. /mclient -> mclient) — any path works.
   ```
3. Run the installer (writes config.json + creates the data/ACL trees):
   ```bash
   scripts/install.sh              # both client + server (default)
   scripts/install.sh --client     # client-only host
   scripts/install.sh --server     # server-only host
   scripts/install.sh --seed       # also copy the example data
   scripts/install.sh --client --relay=https://relay-host/…
   ```
4. Grant access (generates a challenge secret, printed once):
   ```bash
   php scripts/challenge.php mclient 0 alice rw
   ```
5. Optional: raise `upload_max_filesize` / `post_max_size` in `php.ini` for
   uploads larger than the default (2 MiB).

## Deploy layout (this VPS)

```
/var/www/workerbase.org/gh/file-mail   # this repo (git clone) — code + examples only
/var/www/workerbase.org/data           # runtime data (config.json, message dir-trees)
/var/www/workerbase.org/public_html    # docroot — only: mclient -> gh/file-mail/mclient (symlink)
```

Inside the repo, gitignored symlinks point the code at the data directory
(`config.json`, `mclient/clients`, `mserver/clients` → `<site-root>/data/…`);
`install.sh` creates them. The message dir-trees are exposed over HTTP through
the `public_html/mclient` symlink chain.

No Apache/nginx/`.htaccess` config is required — the app is plain PHP.

The shared mic-recorder library is reused by http link from
`https://arkenidar.github.io/w3-mic-rec/` (the deployed `arkenidar/w3-mic-rec`
repo) — no copy or symlink.
