#!/bin/bash
# tests/run.sh GRAV_FOLDER : puts the fixture site into an empty Grav, runs the check and compares. PHP=path of php
set -eu
PHP=${PHP:-php}; HERE=$(cd "$(dirname "$0")/.." && pwd); G=$(cd "$1" && pwd)
rm -rf "$G/user/plugins/launch-readiness" "$G/user/pages" "$G/cache/"*
mkdir -p "$G/user/plugins/launch-readiness"
cp -r "$HERE"/{blueprints.yaml,launch-readiness.php,launch-readiness.yaml,cli,classes} "$G/user/plugins/launch-readiness/"
cp -r "$HERE/tests/pages" "$G/user/pages"
cp "$HERE/tests/site.yaml" "$G/user/config/site.yaml"
mkdir -p "$G/user/config/plugins"; for a in admin admin2; do echo "enabled: false" > "$G/user/config/plugins/$a.yaml"; done
cd "$G"
[ -f user/config/system.yaml.first ] || cp user/config/system.yaml user/config/system.yaml.first
cp user/config/system.yaml.first user/config/system.yaml
"$PHP" bin/plugin launch-readiness check || true
"$PHP" -S 127.0.0.1:8099 system/router.php >/dev/null 2>&1 & S=$!
trap 'kill $S' EXIT
sleep 2
"$PHP" bin/plugin launch-readiness check http://127.0.0.1:8099 --json > found.json || true
"$PHP" "$HERE/tests/compare.php" found.json
