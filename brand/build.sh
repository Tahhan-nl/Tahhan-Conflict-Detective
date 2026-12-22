#!/bin/sh
# Renders the brand SVGs to the PNGs WordPress.org and the docs use.
# Requires rsvg-convert (librsvg) and the Avenir Next font (macOS system font).
set -eu
cd "$(dirname "$0")"
OUT=../.wordpress-org
rsvg-convert -w 256  -h 256 svg/icon.svg   -o "$OUT/icon-256x256.png"
rsvg-convert -w 128  -h 128 svg/icon.svg   -o "$OUT/icon-128x128.png"
rsvg-convert -w 1544 -h 500 svg/banner.svg -o "$OUT/banner-1544x500.png"
rsvg-convert -w 772  -h 250 svg/banner.svg -o "$OUT/banner-772x250.png"
mkdir -p png
rsvg-convert -w 1520 -h 320 svg/logo-horizontal.svg      -o png/logo-horizontal.png
rsvg-convert -w 1520 -h 320 svg/logo-horizontal-dark.svg -o png/logo-horizontal-dark.png
rsvg-convert -w 512  -h 512 -b '#0b162c' svg/mark.svg    -o png/mark-512.png
echo "Brand assets rendered."
