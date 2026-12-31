#!/usr/bin/env bash
#
# file-mail installer — one-time per-deployment setup.
# Generates config.json (an empty users map) if it doesn't exist yet.
#
set -euo pipefail

SCRIPT_DIR="$(dirname "$(readlink -f "$0")")"   # <repo>/scripts
REPO_DIR="$(dirname "$SCRIPT_DIR")"              # <repo>
CONFIG="$REPO_DIR/config.json"

echo "repo:   $REPO_DIR"
echo

if [ -f "$CONFIG" ]; then
    echo "config already exists: $CONFIG (not overwritten)"
else
    cat > "$CONFIG" <<'EOF'
{
    "users": {}
}
EOF
    echo "wrote config: $CONFIG"
fi

echo
echo "Done — the app is server-agnostic (no Apache/nginx config needed)."
echo "Add a user:  php scripts/user.php <username>"
