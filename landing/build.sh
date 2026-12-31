#!/bin/sh
# sh landing/build.sh <out folder> <demo address> <film.mp4> : the landing page as plain files.
set -e; cd "$(dirname "$0")/.."; O=$1; mkdir -p "$O/fonts"
cp -r landing/index.html landing/photos landing/screens "$O/"; cp "$3" "$O/film.mp4"
cp public/assets/fonts/anek-latin-* public/assets/fonts/anek-devanagari-* "$O/fonts/"; python3 -c 'import re; print("\n".join(x for x in re.findall(r"@font-face\s*\{[^}]*\}", open("public/assets/fonts.css").read()) if re.search("latin|devanagari", x)))' > "$O/fonts.css"
DEMO="$2" php -r 'require "app/boot.php"; $base=["lead"=>"Lead|Leads","contact"=>"Contact|Contacts","deal"=>"Deal|Deals"]; $o=[];
foreach (industries() as $k=>$x) { if ($k==="other") continue; $w=$x["words"]+$base; $f=fn($a)=>array_map(fn($s)=>explode("|",$s)[0],$a);
$o[$k]=["name"=>$x["name"],"solo"=>(int)!empty($x["solo"]),"lead"=>explode("|",$w["lead"])[0],"leads"=>explode("|",$w["lead"])[1],"contacts"=>explode("|",$w["contact"])[1],"deals"=>explode("|",$w["deal"])[1],"stages"=>array_map(fn($s)=>explode(":",$s)[0],$x["stages"]),"won"=>$x["won"],"fields"=>array_slice(array_values(array_unique(array_merge($f($x["leads"]),$f($x["deals"])))),0,9),"steps"=>array_slice($x["steps"],0,4),"offer"=>$x["offer"],"price"=>$x["price"]]; }
echo "window.DEMO=".json_encode(getenv("DEMO"),JSON_UNESCAPED_SLASHES).";window.TRADES=".json_encode($o,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);' > "$O/trades.js"; python3 landing/pages.py "$O"; du -sh "$O"
