#!/usr/bin/env bash
# run.sh <panel> <server>: all tests, also those that need a real panel and a real node. The extension of this folder has to be installed there.
# The server is the short id of any server there: its egg and its node are used, nothing is done to it.
cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; [ -n "$2" ] || { echo "usage: run.sh <panel> <server>"; exit 2; }; box=$1-panel-1; bad=0
docker exec "$box" rm -rf /tmp/reselx; docker exec "$box" mkdir -p /tmp/reselx
tar -cf - php routes resources database extension.json tests/live.php tests/real.php | docker exec -i "$box" tar -C /tmp/reselx -xf - || exit 2
for part in php routes resources database extension.json; do docker exec "$box" diff -rq "/tmp/reselx/$part" "/app/extensions/reseller/$part" >/dev/null || { echo "did not run, $box has another $part installed than this folder"; docker exec "$box" rm -rf /tmp/reselx; exit 1; }; done
node ../node_modules/vitest/vitest.mjs run --silent --config tests/vitest.config.mjs || bad=1
bash tests/alone.sh || bad=1
bash tests/alone.sh near || bad=1
docker exec -u nginx "$box" timeout 1800 php /tmp/reselx/tests/live.php "$2" || bad=1
docker exec -u nginx "$box" timeout 1800 php /tmp/reselx/tests/real.php "$2" || bad=1
docker exec "$box" rm -rf /tmp/reselx
exit $bad
