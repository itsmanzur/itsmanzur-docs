#!/bin/bash
# Build the listing GIFs from rendered frames. Needs ImageMagick and gifsicle.
#   node render.js /tmp/run && ./assemble.sh /tmp/run icon 256x256 && ./assemble.sh /tmp/run icon 128x128
#   ./assemble.sh /tmp/run banner 1544x500 && ./assemble.sh /tmp/run banner 772x250
# Upload only the GIFs. A PNG with the same name can be shown instead, without
# animation, so the still versions stay in static/.
set -e
run=$1 name=$2 size=$3
counts=($(tr -d '[]' < "$run/$name/t.json" | tr , ' '))
args=() i=0
for frame in "$run/$name"/0*.png; do args+=(-delay $((counts[i] * 5)) "$frame"); i=$((i + 1)); done
convert -loop 0 "${args[@]}" -filter Lanczos -resize "$size!" +dither "$run/$name-$size.raw.gif"
gifsicle -O3 --colors 256 "$run/$name-$size.raw.gif" -o "$run/$name-$size.gif"
