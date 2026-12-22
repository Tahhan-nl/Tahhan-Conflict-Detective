#!/bin/sh
# Takes the WordPress.org screenshots from a real WordPress with fictional demo data.
# Needs Node 20+ and Google Chrome. Usage: brand/screenshots/run.sh   (writes .wordpress-org/screenshot-N.png)
set -eu
HERE=$(cd "$(dirname "$0")" && pwd)
ROOT=$(cd "$HERE/../.." && pwd)
CLI="$ROOT/tests/integration/node_modules/.bin/wp-playground-cli"
[ -x "$CLI" ] || npm ci --prefix "$ROOT/tests/integration" --ignore-scripts --no-audit --no-fund >/dev/null
OUT=$(mktemp -d)
rm -f "$HERE/seed.txt"
"$CLI" server --wp=latest --php=8.3 --port=9421 --login \
	--mount-dir "$ROOT/tahhan-conflict-detective" /wordpress/wp-content/plugins/tahhan-conflict-detective \
	--mount="$HERE:/shots" --blueprint="$HERE/blueprint.json" >/dev/null 2>&1 &
PID=$!
trap 'kill $PID 2>/dev/null; rm -f "$HERE/seed.txt"' EXIT
i=0; while [ ! -f "$HERE/seed.txt" ] && [ $i -lt 120 ]; do sleep 2; i=$((i+1)); done
cat "$HERE/seed.txt"; echo
node "$HERE/shoot.mjs" "$OUT" "$(cat "$HERE/steps.json")"
for f in "$OUT"/*.png; do n=$(basename "$f" | cut -d- -f1); cp "$f" "$ROOT/.wordpress-org/screenshot-$n.png"; done
echo "Screenshots written to .wordpress-org/"
