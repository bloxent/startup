#!/usr/bin/env bash
# tests/alone.sh [part]: the tests that need no running panel. Everything happens in one container that is gone afterwards.
# "near" needs the folders of our extensions Plans, Planner, Hooks and Roost beside this one.
cd "$(dirname "$0")/.." || exit 2
here=$(cygpath -m "$PWD" 2>/dev/null || pwd); near=() NEAR=""
if [ "$1" = near ]; then NEAR="plans planner hooks roost palworld factorio"; for id in $NEAR; do near+=(-v "${here%/*}/$id:/app/extensions/$id:ro"); done; fi
MSYS_NO_PATHCONV=1 docker run --rm --memory 700m --cpus 1 --network none --entrypoint sh -e NEAR="$NEAR" "${near[@]}" -v "$here:/app/extensions/startup:ro" ghcr.io/pterodactyl/panel:v2.0.0 -c "
cd /app/extensions/startup/tests; php base.php >/tmp/base 2>&1 && grep -q '^made' /tmp/base || { head -c 3000 /tmp/base; echo; echo 'did not run, the panel could not be made'; exit 1; }
cp /tmp/startup.sqlite /tmp/fresh; bad=0
for part in ${*:-units panel web}; do cp /tmp/fresh /tmp/startup.sqlite; php \$part.php 2>/tmp/err; code=\$?; [ \$code = 0 ] || { bad=1; echo \"\$part: FAILED (\$code)\"; }; head -c 2500 /tmp/err; done; exit \$bad"
