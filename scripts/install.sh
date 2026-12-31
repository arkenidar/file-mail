#!/usr/bin/env bash
#
# file-mail installer — one-time per-deployment setup.
#   1) creates the .htpasswd file (empty) outside the docroot
#   2) prints the Apache vhost snippet (message-view rewrite + upload auth/limits)
#
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "error: run as root (e.g. sudo $0)" >&2
    exit 1
fi

SCRIPT_DIR="$(dirname "$(readlink -f "$0")")"        # <repo>/scripts
REPO_DIR="$(dirname "$SCRIPT_DIR")"                   # <repo>
SITE_ROOT="$(readlink -f "$SCRIPT_DIR/../../..")"     # <site-root>
DOCROOT="$SITE_ROOT/public_html"                      # docroot (contains the mclient symlink)
HTPASSWD_FILE="$(readlink -f "${FILE_MAIL_HTPASSWD:-$SITE_ROOT/.htpasswd}")"

echo "repo:      $REPO_DIR"
echo "docroot:   $DOCROOT"
echo "htpasswd:  $HTPASSWD_FILE"
echo

# 1) create the .htpasswd file if missing
if [ ! -f "$HTPASSWD_FILE" ]; then
    touch "$HTPASSWD_FILE"
    echo "created $HTPASSWD_FILE"
fi
chown www-data:www-data "$HTPASSWD_FILE"
chmod 640 "$HTPASSWD_FILE"

# 2) print the Apache vhost snippet
cat <<EOF
Add this to your Apache vhost (DocumentRoot = $DOCROOT):

# file-mail — message directory viewer (rewrite dir -> mdisplay.php)
<Directory $DOCROOT/mclient/clients/0/send>
    RewriteEngine on
    RewriteCond %{REQUEST_FILENAME} -d
    RewriteCond %{REQUEST_FILENAME}/index.php !-f
    RewriteCond %{REQUEST_FILENAME}/index.html !-f
    RewriteRule (.*) mdisplay.php
</Directory>

# file-mail — upload endpoint (Basic Auth + size limits)
<Directory $DOCROOT/mclient/scripts/client>
    <Files "upload.php">
        AuthType Basic
        AuthName "file-mail upload"
        AuthUserFile $HTPASSWD_FILE
        Require valid-user
    </Files>
    php_value upload_max_filesize 100M
    php_value post_max_size 100M
</Directory>

Then reload Apache (systemctl reload apache2) and add a user:
    scripts/htpasswd-user.sh <username>
EOF
