#!/usr/bin/env bash
#
# file-mail installer — one-time per-deployment setup.
#   --client     : client-only host (mclient mailbox + mclient ACL)
#   --server     : server-only host (mserver relay + mserver ACL)
#   (default)    : both client and server on this host
#   --seed       : also copy the example data from examples/
#   --relay=URL  : (client mode) the relay server's base URL
#
# Writes config.json { data_dir, mode, relay } and creates the runtime trees
# under <site-root>/data. Mail/ACL data is NOT exposed statically (no symlinks
# into the docroot): content is reached only through the PHP gateways.
set -euo pipefail

SCRIPT_DIR="$(dirname "$(readlink -f "$0")")"        # <repo>/scripts
REPO_DIR="$(dirname "$SCRIPT_DIR")"                   # <repo>
SITE_ROOT="$(readlink -f "$SCRIPT_DIR/../../..")"     # <site-root>
DATA_DIR="$SITE_ROOT/data"

SEED=0
MODE="both"
RELAY=""
for arg in "$@"; do
    case "$arg" in
        --seed) SEED=1 ;;
        --client) MODE="client" ;;
        --server) MODE="server" ;;
        --relay=*) RELAY="${arg#--relay=}" ;;
        *) echo "unknown option: $arg" >&2; exit 1 ;;
    esac
done

echo "repo:  $REPO_DIR"
echo "data:  $DATA_DIR"
echo "mode:  $MODE"
[ "$RELAY" != "" ] && echo "relay: $RELAY"
echo

mkdir -p "$DATA_DIR"

# 1) config.json (gitignored symlink at the repo root -> data/config.json)
if [ -e "$REPO_DIR/config.json" ] || [ -L "$REPO_DIR/config.json" ]; then
    echo "exists: $REPO_DIR/config.json"
else
    ln -s "$DATA_DIR/config.json" "$REPO_DIR/config.json"
    echo "linked: $REPO_DIR/config.json -> $DATA_DIR/config.json"
fi

# write/merge the deployment keys (preserve any other keys)
php -r '
$f = $argv[1]; $data_dir = $argv[2]; $mode = $argv[3]; $relay = $argv[4];
$cfg = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
if (!is_array($cfg)) { $cfg = []; }
$cfg["data_dir"] = $data_dir;
$cfg["mode"] = $mode;
if ($relay !== "") { $cfg["relay"] = $relay; }
file_put_contents($f, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
' "$REPO_DIR/config.json" "$DATA_DIR" "$MODE" "$RELAY"
echo "wrote config: $REPO_DIR/config.json"

# 2) remove any legacy static symlinks (private-by-default: no HTTP path to data)
for legacy in "$REPO_DIR/mclient/clients" "$REPO_DIR/mserver/clients"; do
    if [ -L "$legacy" ]; then
        rm "$legacy"
        echo "removed legacy symlink: $legacy"
    fi
done

# 3) runtime data trees (per mode)
if [ "$MODE" = "client" ] || [ "$MODE" = "both" ]; then
    mkdir -p \
        "$DATA_DIR/mclient/clients/0/send/draft" "$DATA_DIR/mclient/clients/0/send/sent" \
        "$DATA_DIR/mclient/clients/0/receive/incoming" "$DATA_DIR/mclient/clients/0/receive/archived" \
        "$DATA_DIR/mclient/clients/0/challenges" \
        "$DATA_DIR/mclient/clients/1/send/draft" "$DATA_DIR/mclient/clients/1/send/sent" \
        "$DATA_DIR/mclient/clients/1/receive/incoming" "$DATA_DIR/mclient/clients/1/receive/archived" \
        "$DATA_DIR/mclient/clients/1/challenges" \
        "$DATA_DIR/mclient/acl/0" "$DATA_DIR/mclient/acl/1"
    echo "created mclient data structure"
fi

if [ "$MODE" = "server" ] || [ "$MODE" = "both" ]; then
    mkdir -p \
        "$DATA_DIR/mserver/clients/0/receive/incoming" "$DATA_DIR/mserver/clients/0/receive/archived" \
        "$DATA_DIR/mserver/clients/0/challenges" \
        "$DATA_DIR/mserver/clients/1/receive/incoming" "$DATA_DIR/mserver/clients/1/receive/archived" \
        "$DATA_DIR/mserver/clients/1/challenges" \
        "$DATA_DIR/mserver/acl/0" "$DATA_DIR/mserver/acl/1"
    echo "created mserver data structure"
fi

# 4) optional seed
if [ "$SEED" -eq 1 ]; then
    if [ -d "$REPO_DIR/examples/mclient/clients" ] && [ "$MODE" != "server" ]; then
        cp -r "$REPO_DIR/examples/mclient/clients/." "$DATA_DIR/mclient/clients/"
        echo "seeded mclient data from examples/"
    fi
    if [ -d "$REPO_DIR/examples/mserver/clients" ] && [ "$MODE" != "client" ]; then
        cp -r "$REPO_DIR/examples/mserver/clients/." "$DATA_DIR/mserver/clients/"
        echo "seeded mserver data from examples/"
    fi
else
    echo "(clean slate — no example data; re-run with --seed to add examples)"
fi

echo
echo "Done — the app is server-agnostic (no Apache/nginx config needed)."
echo "Grant access:  php scripts/challenge.php <mclient|mserver> <peer> <accessor> [r|rw]"
