#!/bin/sh
# Runs the integration test in a real WordPress via WordPress Playground.
# Usage: tests/integration/run.sh <wp-version> <php-version>   e.g. 7.2 8.3   (wp may be "latest" or "beta")
# Requires Node 20+. Dependencies are pinned in package-lock.json and installed without install scripts.
set -eu
HERE=$(cd "$(dirname "$0")" && pwd)
PLUGIN=$(cd "$HERE/../../tahhan-conflict-detective" && pwd)
CLI="$HERE/node_modules/.bin/wp-playground-cli"
[ -x "$CLI" ] || npm ci --prefix "$HERE" --ignore-scripts --no-audit --no-fund >/dev/null

WP="$1"
PHP="$2"
run() {
	mkdir -p "$HERE/out" && rm -f "$HERE/out/result.txt" "$HERE/out/safe-mode.txt"
	"$CLI" run-blueprint --wp="$WP" --php="$PHP" \
		--mount-dir "$PLUGIN" /wordpress/wp-content/plugins/tahhan-conflict-detective \
		--mount="$HERE:/it" --blueprint="$HERE/blueprint.json" --verbosity=quiet > "$HERE/out/log.txt" 2>&1 || true
}
run
# Between releases WordPress.org offers no beta/RC: test the latest release instead of failing.
if [ "$WP" = "beta" ] && [ ! -f "$HERE/out/result.txt" ] && grep -q "No WordPress beta or RC" "$HERE/out/log.txt"; then
	echo "No WordPress beta/RC is currently offered - testing latest instead."
	WP=latest
	run
fi
cat "$HERE/out/result.txt" 2>/dev/null || { tail -30 "$HERE/out/log.txt"; exit 1; }
grep -q ", 0 failed" "$HERE/out/result.txt" && grep -q "from plugin code: 0" "$HERE/out/result.txt"
