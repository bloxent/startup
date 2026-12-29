#!/usr/bin/env bash
# run.sh <panel> <server>: all tests, also those that need a real panel, a real node and a real server of Java that somebody made for this.
# The server is the short id of one with Java whose file starts with its present command. Its command is put back at the end.
cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; [ -n "$2" ] || { echo "usage: run.sh <panel> <server>"; exit 2; }; box=$1-panel-1; bad=0
bash tests/alone.sh || bad=1
bash tests/alone.sh near || bad=1
docker exec -i "$box" sh -c 'cat > /tmp/startup-live.php' < tests/live.php || exit 2
docker exec "$box" timeout 1500 php /tmp/startup-live.php "$2" || bad=1
docker exec "$box" rm -f /tmp/startup-live.php
exit $bad
