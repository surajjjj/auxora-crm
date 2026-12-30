#!/bin/sh
# sh demo/build.sh <out folder> : the clickable demo as plain files. Needs a finished build.
set -e; cd "$(dirname "$0")/.."; O=$1; T=$(mktemp -d); mkdir -p "$O/data" "$O/fonts"
KINDS=$(php -r 'require "app/boot.php"; echo implode(" ", array_keys(industries()));')
for k in $KINDS; do (mkdir "$T/$k"; CRM_STORAGE="$T/$k" php bin/demo.php $k >/dev/null; CRM_STORAGE="$T/$k" php demo/dump.php > "$O/data/$k.json") & n=$((${n:-0}+1)); [ $((n % 4)) = 0 ] && wait; done; wait
for l in en hi mr; do cp lang/$l.json "$O/data/lang-$l.json"; done
cp public/assets/app.js public/assets/app.css public/assets/fonts.css demo/server.js "$O/"; cp public/assets/fonts/* "$O/fonts/"
php -r 'require "app/boot.php"; $o=""; foreach (industries() as $k=>$x) $o.="<option value=\"$k\">".htmlspecialchars($x["name"])."</option>"; echo str_replace("<!--KINDS-->",$o,file_get_contents("demo/index.html"));' > "$O/index.html"
rm -rf "$T"; du -sh "$O"
