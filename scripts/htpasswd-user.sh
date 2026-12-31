#!/usr/bin/env bash
#
# file-mail htpasswd manager — add or update a Basic-Auth user.
# Manages the .htpasswd file that protects the upload endpoint.
#
# The .htpasswd path defaults to <site-root>/.htpasswd (three levels above this
# script, assuming the repo lives at <site-root>/gh/file-mail/).
# Override it with:  FILE_MAIL_HTPASSWD=/path/to/.htpasswd
#
# Usage:
#   sudo htpasswd-user.sh <username>              # prompt for password (recommended)
#   sudo htpasswd-user.sh <username> <password>   # non-interactive
#   sudo htpasswd-user.sh --delete <username>     # remove a user
#
set -euo pipefail

PASSWD_FILE="${FILE_MAIL_HTPASSWD:-$(dirname "$(readlink -f "$0")")/../../../.htpasswd}"

if [ "$(id -u)" -ne 0 ]; then
    echo "error: run as root (e.g. sudo $0 <username>)" >&2
    exit 1
fi

usage() {
    cat >&2 <<'EOF'
Usage:
  sudo htpasswd-user.sh <username>              add/update a user (prompt for password)
  sudo htpasswd-user.sh <username> <password>   add/update non-interactively
  sudo htpasswd-user.sh --delete <username>     remove a user
EOF
    exit 1
}

# --- delete ------------------------------------------------------------
if [ "${1:-}" = "--delete" ] || [ "${1:-}" = "-D" ]; then
    USERNAME="${2:-}"
    [ -n "$USERNAME" ] || usage
    [ -f "$PASSWD_FILE" ] || { echo "error: $PASSWD_FILE does not exist" >&2; exit 1; }
    htpasswd -D "$PASSWD_FILE" "$USERNAME"
    echo "deleted user '$USERNAME' from $PASSWD_FILE"
    exit 0
fi

# --- add / update -------------------------------------------------------
USERNAME="${1:-}"
PASSWORD="${2:-}"

[ -n "$USERNAME" ] || usage
if [[ "$USERNAME" == *:* ]]; then
    echo "error: username must not contain ':'" >&2
    exit 1
fi

ARGS=(-B)                                  # bcrypt hashing
[ -f "$PASSWD_FILE" ] || ARGS+=(-c)        # create the file only on first use

if [ -n "$PASSWORD" ]; then
    # read password from stdin so it never appears in `ps`
    printf '%s\n' "$PASSWORD" | htpasswd "${ARGS[@]}" -i "$PASSWD_FILE" "$USERNAME"
else
    htpasswd "${ARGS[@]}" "$PASSWD_FILE" "$USERNAME"   # prompts + confirms
fi

chown www-data:www-data "$PASSWD_FILE"
chmod 640 "$PASSWD_FILE"

echo "ok: user '$USERNAME' added/updated in $PASSWD_FILE"
