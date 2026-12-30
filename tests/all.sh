#!/bin/sh
# Both databases at the same time.
D=$(cd "$(dirname "$0")" && pwd); node $D/api.mjs sqlite > /tmp/t1.txt 2>&1 & node $D/api.mjs mysql > /tmp/t2.txt 2>&1; b=$?; wait $! ; a=$?; cat /tmp/t1.txt /tmp/t2.txt; exit $((a+b))
