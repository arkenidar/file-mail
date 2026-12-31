#!/usr/bin/env bash
#
# file-mail installer — one-time per-deployment setup.
#   1) creates the .htpasswd file (empty) outside the docroot
#   2) writes the absolute AuthUserFile path into the upload .htaccess
#
set -euo pipefail

if [ "$(id -u)" -ne 0 ]; then
    echo "error: run as root (e.g. sudo $0)" >&2
    exit 1
fi

SCRIPT_DIR="$(dirname "$(readlink -f "$0")")"   # <repo>/scripts
REPO_DIR="$(dirname "$SCRIPT_DIR")"              # <repo>
HTPASSWD_FILE="$(readlink -f "${FILE_MAIL_HTPASSWD:-$SCRIPT_DIR/../../../.htpasswd}")"
HTACCESS="$REPO_DIR/mclient/scripts/client/.htaccess"

echo "repo:      $REPO_DIR"
echo "htpasswd:  $HTPASSWD_FILE"
echo "htaccess:  $HTACCESS"
echo

# 1) create the .htpasswd file if missing
if [ ! -f "$HTPASSWD_FILE" ]; then
    touch "$HTPASSWD_FILE"
    echo "created $HTPASSWD_FILE"
fi
chown www-data:www-data "$HTPASSWD_FILE"
chmod 640 "$HTPASSWD_FILE"

# 2) set AuthUserFile in the upload .htaccess
if grep -qE '^[[:space:]]*AuthUserFile[[:space:]]' "$HTACCESS"; then
    sed -i -E "s|^([[:space:]]*AuthUserFile[[:space:]]+).*|\1$HTPASSWD_FILE|" "$HTACCESS"
else
    printf '\nAuthUserFile %s\n' "$HTPASSWD_FILE" >> "$HTACCESS"
fi
echo "AuthUserFile set to: $HTPASSWD_FILE"
echo

cat <<'EOF'
Next steps:
  1. Ensure the Apache vhost allows .htaccess for the repo location, e.g.:
       <Directory /path/to/gh/file-mail>
           Options FollowSymLinks
           AllowOverride All
           Require all granted
       </Directory>
  2. Reload Apache:  systemctl reload apache2
  3. Add a user:     scripts/htpasswd-user.sh <username>
EOF
