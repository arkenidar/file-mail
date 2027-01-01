# file-mail — History Log & Diary

This is the running **history-log-diary**: what was done, and *why* (the
rationale/reasons behind every design choice). Newest diary entries go at the
top of the Diary section; the Retrospective section covers earlier work.

## Design decisions & rationale

### Server-agnostic PHP (no Apache/nginx/.htaccess)
- **Choice**: everything is plain PHP; the viewer/composer are query-param pages;
  auth is done in PHP, not in the web server.
- **Why**: the app must run identically under Apache, nginx+php-fpm, `php -S`
  and FrankenPHP without per-server config. `.htaccess`/vhost rewrites were
  removed because they are non-portable and host-specific.

### "A message = a directory of files"
- **Choice**: mail is a folder of files (text/markdown, images, audio, …), not a
  text body.
- **Why**: it makes file-mail *filesystem-native* — listing, reading and writing
  map directly onto `scandir`/`fopen`/upload, so no DB is required.

### Code / data separation
- **Choice**: repo holds only code + `examples/`; runtime data (`config.json`,
  `mclient/clients`, `mserver/clients`) lives in `<site-root>/data/` outside git.
- **Why**: deployment data must not be committed or overwritten by upgrades;
  separating it keeps the repo clean and re-clonable.

### JSON credentials + PHP `password_hash` (no htpasswd)
- **Choice**: `config.json` holds the credential store; PHP `password_hash`/
  `password_verify` replace `.htpasswd`.
- **Why**: a JSON file + PHP is portable across servers, and bcrypt is a
  well-vetted KDF. No Apache-specific htpasswd tooling.

### HTTP Basic Auth (challenge)
- **Choice**: the browser's native Basic Auth prompt transports
  (accessor, secret); the shared secret is stored only as a bcrypt hash.
- **Why**: zero client-side session logic; works for both HTML forms and
  `fetch()`; the same secret doubles as a p2p handshake credential and a
  capability. (HMAC challenge-response postponed — the transport can be swapped
  later without changing the filesystem model.)

### No-cache headers + mtime cache-busters
- **Choice**: PHP pages send `no-store`; file/media references carry `?v=<mtime>`.
- **Why**: live-updating content must never be served stale. The mtime busters
  make the URL change exactly when the file changes, so browsers re-fetch only
  when needed.

### Live polling with DOM-as-state diff
- **Choice**: `list.php` JSON endpoint + a 3s client poller that diffs against
  persistent `data-name`/`data-mtime` attributes.
- **Why**: no websockets needed (works under any host); DOM attributes give a
  durable diff target so deletions/renames/re-uploads are handled idempotently.

### Prefix-agnostic URLs
- **Choice**: script/clients URLs are derived from `SCRIPT_NAME`, not a hardcoded
  `/mclient/` prefix; the gateway uses a query param `?f=…`.
- **Why**: the app must work at `/mclient/…`, at the docroot root
  (`php -S -t mclient`), or under any prefix, without rewrite rules.

### Deterministic markdown render
- **Choice**: load `marked` directly and render inline, instead of the external
  `markdown.js` dynamic-script auto-loader.
- **Why**: the external loader relied on a dynamically-inserted script's `onload`,
  which was fragile under caching (markdown would not render on normal loads).
  Rendering inline makes initial render deterministic.

### Challenge-based filesystem ACL (capabilities)
- **Choice**: authorization is stored in files: `<data>/<side>/acl/<peer>/<accessor>`
  → `{ "secret": "<bcrypt>", "access": "r"|"rw" }`.
- **Why**: the filesystem is already the project's store, so it can also be the
  ACL store — no DB, no server config. "If the challenger knows the secret, it is
  granted" is exactly a capability: the secret is a peer-to-peer trust edge.

### Per-side ACL (client vs server)
- **Choice**: `mclient/acl/…` (mailbox) and `mserver/acl/…` (relay) are separate.
- **Why**: client-only, server-only and both hosts must be independently
  configurable and deployable; a server-only relay host needs no client ACL and
  vice-versa. This is more flexible than a single shared ACL.

### Access modes `r` / `rw`
- **Choice**: only two modes for now; `r` = read + list, `rw` = read + list + write.
- **Why**: minimal and clear; listing is part of `r` (reading a directory). Finer
  scopes can be added later because ability strings are forward-compatible.

### Private-by-default data
- **Choice**: data files live OUTSIDE the HTTP docroot; they are reached only
  through the PHP gateways (`data.php`, `list.php`, `upload.php`).
- **Why**: with no static URL to the data, there is no path that bypasses the
  ACL — "no-access otherwise" is guaranteed structurally, not by convention.

### `fpassthru()` + HTTP Range streaming
- **Choice**: the read gateway opens `fopen('rb')` and streams via `fpassthru()`
  (or a bounded loop for `206` ranges).
- **Why**: constant memory for multi-MB audio/images, and `Range` support lets
  `<audio>`/`<video>` seek. `fpassthru` also never executes file content, so it is
  safe for arbitrary bytes.

### Multi-mode install (client / server / both)
- **Choice**: `install.sh --client|--server|(both)` sets up only the relevant
  trees; `config.json` records `mode` + `relay`.
- **Why**: one codebase, three deployment topologies (a server-only relay between
  two client-only hosts, or an all-in-one host).

## Retrospective (prior milestones)

- **Initial structure** — `mclient/` (browser client) + `mserver/` (relay) +
  `scripts/`; message-as-directory model (`mail-file.md` notes).
- **Server-agnostic refactor** — removed `.htaccess`/vhost; moved the viewer to a
  `?dir=` query-param page; PHP Basic Auth via `auth.php` + `config.json`.
- **Data separation** — runtime data to `<site-root>/data/` via gitignored
  symlinks; `install.sh` (+`--seed`) applies optional `examples/`.
- **JSON creds store** — `scripts/user.php` (PHP `password_hash`) replaced
  `.htpasswd`.
- **Caching** — `no-cache` headers + mtime cache-busters on listing, `.md`
  fetches and rendered references.
- **Live polling** — `list.php` JSON + 3s poller; DOM-as-state diff; `new`/
  `updated`/`removed` visual states; live-reloading media; broken-reference marking.
- **Cross-links** — `mdisplay.php` ⇄ `mcompose.php` with readable `?dir=` URLs.
- **Prefix-agnostic + deterministic markdown** — `SCRIPT_NAME`-derived URLs;
  inline `marked` render replacing `markdown.js` auto-loader.
- **No-cache header hardening** — canonical `Cache-Control` + past-date `Expires`.

## Diary

### 2027-01-01 — Readable gateway URLs (preserve "/" in ?f=)
- **What**: the `?f=` gateway value now keeps `/` separators readable
  (`data.php?f=0/send/draft/hello/ciao.mp3`) instead of `%2F`; only each path
  segment is URL-encoded. Added `file_mail_encode_path()` in `lib/` and used it
  in the PHP + JS URL builders.
- **Why**: human-readable URLs; `/` is a legal query-string character, so full
  `rawurlencode`/`encodeURIComponent` was over-encoding.
- **Tested**: rendered HTML shows `?f=…/…`; the gateway resolves the raw-`/`
  value (200, MP3 bytes intact).

### 2027-01-01 — Fix: 401 for invalid credentials (so the browser re-prompts)
- **What**: `file_mail_require_ability()` was returning 403 when credentials were
  present but invalid, which left the browser stuck showing "forbidden" without
  re-prompting. Now missing OR invalid credentials → 401 + WWW-Authenticate;
  403 is reserved for valid-credentials-but-insufficient-mode.
- **Why**: the Basic Auth flow re-prompts only on 401; 403 tells the browser the
  credential is simply not allowed and it won't ask again.
- **Tested**: live workerbase.org — wrong secret → 401, correct → 200.

### 2027-01-01 — Fix: ACL dirs must be web-server readable
- **What**: `challenge.php` created ACL dirs with mode 0770 (→0750), which — when
  run as root — blocked the `www-data` web server from reading grants (live site
  returned 403). Changed the dir mode to 0775 (→0755) and fixed the existing
  `data/*/acl` tree permissions.
- **Why**: the CLI runs as the admin (root) but the gateways run as the
  web-server user; the filesystem ACL store must be readable by both.
- **Tested**: live `workerbase.org` now returns 200 for the granted identity and
  the gateway returns the markdown content.

### 2027-01-01 — challenge.php: allow an explicit secret (--secret=…)
- **What**: `scripts/challenge.php` now accepts `--secret=<value>` so an operator
  can set a chosen passphrase instead of always auto-generating a random one.
- **Why**: a memorable secret is more convenient for a personal login than a
  random hex string; the secret is still stored only as a bcrypt hash.
- **Tested**: created `mclient/0/as rw --secret=…`; `--list` shows it; auth with
  the secret returns 200 and a wrong secret returns 403.

### 2027-01-01 — Stage 7: documentation + final verification
- **What**: rewrote the README (structure tree, Data, Authorization, Installation)
  to describe the challenge/ACL model, the `data.php` gateway, per-side ACLs and
  the `--client/--server/--seed/--relay` installer; documented design rationale
  in `HISTORY.md`.
- **Why**: every design choice (filesystem-as-ACL, per-side ACL, r/rw modes,
  private-by-default, fpassthru+Range, multi-mode install) now has a recorded
  reason, not just a description.
- **Tested**: `php -l` across all PHP files; consolidated smoke test (client
  viewer→gateway→content, compose upload, relay round-trip, static `/clients/…`
  blocked).

### 2027-01-01 — Stage 6: server (relay) gateways
- **What**: implemented the previously-empty `mserver/scripts/server/upload.php`
  (write to the relay, requires `rw` on the target peer) and `download.php`
  (read from the relay, requires `r`), both consulting `mserver/acl/<peer>/<accessor>`.
- **Why**: a server-only host is just this pair of gateways over
  `mserver/clients/<peer>/receive/…`; the relay enforces server-side policy while
  staying a "dumb" store-and-forward (no central authority).
- **Tested**: `php -l`; `download.php` without auth → 401; full upload → download
  round-trip with a `rw` grant returned the exact bytes.

### 2027-01-01 — Stage 5: multi-mode install + drop static data exposure
- **What**: `install.sh` now supports `--client` / `--server` (default both) and
  `--relay=URL`; it writes `config.json {data_dir, mode, relay}`, creates the
  `mclient/acl/<peer>` + `mserver/acl/<peer>` trees, and **removes** any legacy
  `mclient/clients` / `mserver/clients` symlinks. Removed `scripts/user.php`
  (superseded by `challenge.php`); updated `.gitignore`.
- **Why**: private-by-default is structural — with no symlink into the docroot,
  there is no static URL to message content. The `mode`/`relay` config enables
  the three deployment topologies (client-only / server-only / both).
- **Tested**: `bash -n`; ran `install.sh` on this host (config merged, symlinks
  removed, acl dirs created); static `/clients/…` now `404`; the gateway still
  serves with a grant (`200`).

### 2027-01-01 — Stage 4: client frontends + listing gated and gateway-routed
- **What**: `mdisplay.php`, `mcompose.php` and `list.php` now require the
  `r`/`rw` ability on the accessed peer (private-by-default listing). The viewer
  no longer uses a `<base href>`; every file link and markdown `data-url` is an
  explicit `data.php?f=…&v=…` gateway URL, and the client JS (`bust`,
  `refreshMarkdown`, `reloadMedia`, `markBroken`, `syncMarkdown`, `poll`) was
  switched to a `data-fname` identity + a shared `__fileMailGwUrl` helper so the
  rendered markdown's relative media/links are rewritten to the gateway.
- **Why**: once data moves out of the docroot (Stage 5), the gateway URL is the
  only correct address for content; `data-fname` decouples element identity from
  URL parsing so re-renders/reloads stay idempotent.
- **Tested**: `php -l` on all three; no-auth → 401 for all three; with a grant →
  200; HTML contains `data.php?f=…` gateway URLs and no `<base>`. (Browser
  end-to-end auth-cache propagation to `fetch()` is standard browser behavior,
  not exercisable via headless URL-userinfo.)

### 2027-01-01 — Stage 3: client read gateway (data.php)
- **What**: added `mclient/scripts/client/data.php` — the read gateway. It
  requires the `r` ability on the accessed peer, validates the path within the
  mail tree, then streams via `fpassthru()` with HTTP `Range`/`206` support.
- **Why**: this is the only HTTP path to message content (the data tree is
  outside the docroot), so `no-access otherwise` is structural. `fpassthru`
  keeps memory flat for large audio/images; `Range` enables media seeking.
- **Tested**: `php -l`; unauthenticated → 401; valid grant → 200 + correct
  content; `Range: bytes=0-9` → 206; path traversal → 404.

### 2027-01-01 — Stage 2: challenge grant manager script
- **What**: added `scripts/challenge.php` to create/update, revoke and list the
  per-side ACL grant files (`mclient/acl/<peer>/<accessor>` or `mserver/…`).
  It generates a random secret, prints it exactly once, and stores only its
  bcrypt hash with the access mode (`r`/`rw`).
- **Why**: grants live in the filesystem, so a small CLI is the natural admin
  surface; printing the secret once enforces "if the challenger knows it, granted"
  (the hash alone is useless if leaked).
- **Tested**: `php -l`; create → list → delete → list (full round-trip) and
  confirmed the stored secret is a bcrypt hash, not plaintext.

### 2027-01-01 — Stage 1: shared ACL manager library
- **What**: added `lib/file_mail.php` (config, data-dir, Basic Auth, filesystem
  grant lookup, `r`/`rw` ability checks, path resolution, MIME + Range-aware
  `fpassthru` streaming); turned `mclient/scripts/client/auth.php` into a thin
  shim; migrated `upload.php` to require the `rw` ability on the target peer;
  updated `config.example.json` to `data_dir`/`mode`/`relay`.
- **Why**: this is the foundation ("front-access-manager") that every later
  gateway and page builds on; centralizing the manager in `lib/` keeps it shared
  between client and server without coupling them.
- **Tested**: `php -l` on `lib/file_mail.php`, `auth.php`, `upload.php`.

