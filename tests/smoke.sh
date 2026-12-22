#!/usr/bin/env bash
# HTTP smoke test: php -S on port 1832 + curl cookie jar.
# Usage: bash tests/smoke.sh   (from the app root)
set -u
cd "$(dirname "$0")/.."
PORT=1832
TMP="$(mktemp -d)"
JAR="$TMP/cookies.txt"
PASS=0; FAIL=0
check() { if [ "$2" = "$3" ]; then PASS=$((PASS+1)); echo "PASS  $1"; else FAIL=$((FAIL+1)); echo "FAIL  $1 (expected [$3] got [$2])"; fi; }
contains() { case "$2" in *"$3"*) PASS=$((PASS+1)); echo "PASS  $1";; *) FAIL=$((FAIL+1)); echo "FAIL  $1 (missing [$3])";; esac; }
csrf() { curl -s -b "$JAR" -c "$JAR" "http://127.0.0.1:$PORT/index.php?r=$1" | grep -o 'name="csrf" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
tool_csrf() { curl -s -b "$JAR" -c "$JAR" "http://127.0.0.1:$PORT/index.php?r=tool" | grep -o 'data-csrf="[a-f0-9]*"' | head -1 | sed 's/data-csrf="//;s/"//'; }

# PNG fixture (24x16) — stands in for a browser-processed result
printf '%s' 'iVBORw0KGgoAAAANSUhEUgAAABgAAAAQCAYAAAAMJL+VAAAAIUlEQVR4nGOUOyH3n4GGgImWho9aMGrBqAWjFoxaQC0AAJPwAiMraYvTAAAAAElFTkSuQmCC' | base64 -d > "$TMP/photo.png"

mkdir -p "$TMP/private"
APP_SQLITE_PATH="$TMP/smoke.sqlite" APP_STORAGE_PATH="$TMP/private" php -S 127.0.0.1:$PORT -t public >"$TMP/server.log" 2>&1 &
SRV=$!
trap 'kill $SRV 2>/dev/null; rm -rf "$TMP"' EXIT
for i in $(seq 1 50); do curl -s -o /dev/null "http://127.0.0.1:$PORT/index.php" && break; sleep 0.2; done

CODE=$(curl -s -o "$TMP/home.html" -w '%{http_code}' -c "$JAR" "http://127.0.0.1:$PORT/index.php?r=home")
check "home returns 200" "$CODE" "200"
contains "home shows demo banner" "$(cat "$TMP/home.html")" "DEMO MODE"

TOOL=$(curl -s -b "$JAR" -c "$JAR" "http://127.0.0.1:$PORT/index.php?r=tool")
contains "guest can open compressor tool" "$TOOL" "drop-zone"
contains "tool states GD availability honestly" "$TOOL" "Server engine (GD)"

# Guest cannot save to history
TOKEN=$(tool_csrf)
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "http://127.0.0.1:$PORT/index.php?r=save_image" \
  -F "csrf=$TOKEN" -F "image=@$TMP/photo.png;type=image/png")
check "guest save rejected (401)" "$CODE" "401"

# Register -> dashboard + admin
TOKEN=$(csrf register)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "http://127.0.0.1:$PORT/index.php?r=register" \
  --data-urlencode "csrf=$TOKEN" --data-urlencode "name=Smoke User" --data-urlencode "email=smoke@example.com" --data-urlencode "password=password123"
DASH=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=dashboard")
contains "dashboard after register" "$DASH" "Saved images"
ADMIN=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=admin")
contains "first user can open admin" "$ADMIN" "Audit log"

# Save a processed image (as the browser tool would)
TOKEN=$(tool_csrf)
RESP=$(curl -s -b "$JAR" -c "$JAR" -X POST "http://127.0.0.1:$PORT/index.php?r=save_image" \
  -F "csrf=$TOKEN" -F "image=@$TMP/photo.png;type=image/png" -F "original_name=photo.bmp" \
  -F "original_size=100000" -F "original_width=2400" -F "original_height=1600" -F "format_out=png" -F "quality=82")
contains "save_image returns ok" "$RESP" '"ok":true'
IMGID=$(printf '%s' "$RESP" | grep -o '"id":[0-9]*' | grep -o '[0-9]*')

# Invalid image rejected server-side
TOKEN=$(tool_csrf)
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "http://127.0.0.1:$PORT/index.php?r=save_image" \
  -F "csrf=$TOKEN" -F "image=@$TMP/home.html;type=image/png" -F "original_name=x.png" -F "format_out=png")
check "invalid image bytes rejected (422)" "$CODE" "422"

HIST=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=history")
contains "history lists saved image" "$HIST" "photo.png"
curl -s -b "$JAR" -o "$TMP/dl.png" "http://127.0.0.1:$PORT/index.php?r=download&id=$IMGID"
check "downloaded file is PNG" "$(head -c 4 "$TMP/dl.png" | od -An -tx1 | tr -d ' \n')" "89504e47"
curl -s -b "$JAR" -o "$TMP/imgs.zip" "http://127.0.0.1:$PORT/index.php?r=zip&ids=$IMGID"
check "ZIP download starts with PK" "$(head -c 2 "$TMP/imgs.zip")" "PK"

# CSRF rejection
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -X POST "http://127.0.0.1:$PORT/index.php?r=delete" --data-urlencode "csrf=bogus" --data-urlencode "id=1")
check "bad CSRF rejected (419)" "$CODE" "419"

# Logout -> dashboard redirects; login again
TOKEN=$(csrf dashboard)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "http://127.0.0.1:$PORT/index.php?r=logout" --data-urlencode "csrf=$TOKEN"
CODE=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=dashboard")
check "dashboard after logout redirects (302)" "$CODE" "302"
TOKEN=$(csrf login)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -X POST "http://127.0.0.1:$PORT/index.php?r=login" \
  --data-urlencode "csrf=$TOKEN" --data-urlencode "email=smoke@example.com" --data-urlencode "password=password123"
DASH=$(curl -s -b "$JAR" "http://127.0.0.1:$PORT/index.php?r=dashboard")
contains "dashboard after re-login" "$DASH" "Saved images"

echo
echo "Smoke: $PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
