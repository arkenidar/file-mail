#!/usr/bin/env bash
#
# file-mail installer — one-time per-deployment setup.
#   1) generates config.json (an empty users map)
#   2) creates the runtime data directory structure
#   Use --seed to also copy the example data from examples/ into the data dirs.
#
set -euo pipefail

SCRIPT_DIR="$(dirname "$(readlink -f "$0")")"   # <repo>/scripts
REPO_DIR="$(dirname "$SCRIPT_DIR")"              # <repo>
CONFIG="$REPO_DIR/config.json"

SEED=0
[ "${1:-}" = "--seed" ] && SEED=1

echo "repo:   $REPO_DIR"
echo

# 1) config.json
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

# 2) runtime data structure
mkdir -p \
    "$REPO_DIR/mclient/clients/0/send/draft" \
    "$REPO_DIR/mclient/clients/0/send/sent" \
    "$REPO_DIR/mclient/clients/0/receive/incoming" \
    "$REPO_DIR/mclient/clients/0/receive/archived" \
    "$REPO_DIR/mclient/clients/0/challenges" \
    "$REPO_DIR/mclient/clients/1/send/draft" \
    "$REPO_DIR/mclient/clients/1/send/sent" \
    "$REPO_DIR/mclient/clients/1/receive/incoming" \
    "$REPO_DIR/mclient/clients/1/receive/archived" \
    "$REPO_DIR/mclient/clients/1/challenges" \
    "$REPO_DIR/mserver/clients/0/receive/incoming" \
    "$REPO_DIR/mserver/clients/0/receive/archived" \
    "$REPO_DIR/mserver/clients/0/challenges" \
    "$REPO_DIR/mserver/clients/1/receive/incoming" \
    "$REPO_DIR/mserver/clients/1/receive/archived" \
    "$REPO_DIR/mserver/clients/1/challenges"
echo "created runtime data structure"

# 3) optional seed
if [ "$SEED" -eq 1 ]; then
    if [ -d "$REPO_DIR/examples/mclient/clients" ]; then
        cp -r "$REPO_DIR/examples/mclient/clients/." "$REPO_DIR/mclient/clients/"
        echo "seeded mclient data from examples/"
    fi
    if [ -d "$REPO_DIR/examples/mserver/clients" ]; then
        cp -r "$REPO_DIR/examples/mserver/clients/." "$REPO_DIR/mserver/clients/"
        echo "seeded mserver data from examples/"
    fi
else
    echo "(clean slate — no example data; re-run with --seed to add examples)"
fi

echo
echo "Done — the app is server-agnostic (no Apache/nginx config needed)."
echo "Add a user:  php scripts/user.php <username>"
