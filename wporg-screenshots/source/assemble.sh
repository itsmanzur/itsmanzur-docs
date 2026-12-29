#!/bin/bash
# asm.sh <run> <name>
set -e; R=$1; n=$2; d=$R/$n; k=($(tr -d '[]' <$d/t.json | tr , ' ')); mkdir -p $R/out $d/s $d/h
args=(); i=0
for f in $d/0*.png; do b=$(basename $f .png); c=$(( k[i]*5 )); 
 if [[ $n == icon* ]]; then args+=(-delay $c $f); else echo "delay=$c/100" >$d/$b.txt; cp $d/$b.txt $d/h/; convert $f -filter Lanczos -resize 772x250! $d/h/$b.png; fi; i=$((i+1)); done
if [[ $n == icon* ]]; then
 convert -loop 0 "${args[@]}" +dither -colors 128 $R/out/$n-256.raw.gif; gifsicle -O3 $R/out/$n-256.raw.gif -o $R/out/$n-256.gif
 convert -loop 0 "${args[@]}" -filter Lanczos -resize 128x128 +dither -colors 128 $R/out/$n-128.raw.gif; gifsicle -O3 $R/out/$n-128.raw.gif -o $R/out/$n-128.gif
else apngasm $R/out/$n-1544.png $d/001.png -z1 >/dev/null; apngasm $R/out/$n-772.png $d/h/001.png -z1 >/dev/null; fi
