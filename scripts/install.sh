#!/usr/bin/env bash
#
# file-mail installer — one-time per-deployment setup.
#   1) sets up the server-data directory (data/) + gitignored symlinks into the repo
#   2) generates config.json (an empty users map)
#   3) creates the runtime data directory structure
#   Use --seed to also copy the example data from examples/ into the data dirs.
#
set -euo pipefail

SCRIPT_DIR="$(dirname "$(readlink -f "$0")")"        # <repo>/scripts
REPO_DIR="$(dirname "$SCRIPT_DIR")"                   # <repo>
SITE_ROOT="$(readlink -f "$SCRIPT_DIR/../../..")"     # <site-root>
DATA_DIR="$SITE_ROOT/data"

SEED=0
[ "${1:-}" = "--seed" ] && SEED=1

echo "repo:       $REPO_DIR"
echo "data:       $DATA_DIR"
echo

# 1) data dir + symlinks (so code + http find the data outside the repo)
mkdir -p "$DATA_DIR/mclient" "$DATA_DIR/mserver"

link() { # link <repo-path> <data-path>
    if [ -e "$1" ] || [ -L "$1" ]; then
        echo "exists: $1"
    else
        ln -s "$2" "$1"
        echo "linked: $1 -> $2"
    fi
}
link "$REPO_DIR/config.json"     "$DATA_DIR/config.json"
link "$REPO_DIR/mclient/clients" "$DATA_DIR/mclient/clients"
link "$REPO_DIR/mserver/clients" "$DATA_DIR/mserver/clients"

# 2) config.json (written through the symlink into the data dir)
if [ -f "$REPO_DIR/config.json" ]; then
    echo "config already exists: $REPO_DIR/config.json (not overwritten)"
else
    cat > "$REPO_DIR/config.json" <<'EOF'
{
    "users": {}
}
EOF
    echo "wrote config: $REPO_DIR/config.json"
fi

# 3) runtime data structure
mkdir -p \
    "$DATA_DIR/mclient/clients/0/send/draft" \
    "$DATA_DIR/mclient/clients/0/send/sent" \
    "$DATA_DIR/mclient/clients/0/receive/incoming" \
    "$DATA_DIR/mclient/clients/0/receive/archived" \
    "$DATA_DIR/mclient/clients/0/challenges" \
    "$DATA_DIR/mclient/clients/1/send/draft" \
    "$DATA_DIR/mclient/clients/1/send/sent" \
    "$DATA_DIR/mclient/clients/1/receive/incoming" \
    "$DATA_DIR/mclient/clients/1/receive/archived" \
    "$DATA_DIR/mclient/clients/1/challenges" \
    "$DATA_DIR/mserver/clients/0/receive/incoming" \
    "$DATA_DIR/mserver/clients/0/receive/archived" \
    "$DATA_DIR/mserver/clients/0/challenges" \
    "$DATA_DIR/mserver/clients/1/receive/incoming" \
    "$DATA_DIR/mserver/clients/1/receive/archived" \
    "$DATA_DIR/mserver/clients/1/challenges"
echo "created runtime data structure"

# 4) optional seed
if [ "$SEED" -eq 1 ]; then
    if [ -d "$REPO_DIR/examples/mclient/clients" ]; then
        cp -r "$REPO_DIR/examples/mclient/clients/." "$DATA_DIR/mclient/clients/"
        echo "seeded mclient data from examples/"
    fi
    if [ -d "$REPO_DIR/examples/mserver/clients" ]; then
        cp -r "$REPO_DIR/examples/mserver/clients/." "$DATA_DIR/mserver/clients/"
        echo "seeded mserver data from examples/"
    fi
else
    echo "(clean slate — no example data; re-run with --seed to add examples)"
fi

echo
echo "Done — the app is server-agnostic (no Apache/nginx config needed)."
echo "Add a user:  php scripts/user.php <username>"
