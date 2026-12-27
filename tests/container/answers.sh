#!/usr/bin/env bash
# Asks a running container what a phone would ask, and checks the web server's part of each answer.
# Usage: tests/container/answers.sh http://127.0.0.1:8080
set -uo pipefail

url=$1
failed=0

headers() {
    curl --silent --show-error --output /dev/null --dump-header - "$url$1" | tr -d '\r'
}

# An answer has each header once, with exactly this value. An empty value means that the header must be missing.
expect() {
    local address=$1 name=$2 value=$3
    local found
    found=$(headers "$address" | grep -i "^$name: " | cut -d' ' -f2-)

    if [ "$found" = "$value" ]; then
        echo "ok      $address  $name: ${value:-(missing)}"
    else
        echo "WRONG   $address  $name: expected '$value', found '$found'"
        failed=1
    fi
}

expect_status() {
    local found
    found=$(headers "$1" | head -1 | cut -d' ' -f2)

    if [ "$found" = "$2" ]; then
        echo "ok      $1  $2"
    else
        echo "WRONG   $1  expected $2, found '$found'"
        failed=1
    fi
}

built_file=$(curl --silent "$url/" | grep -oE '/build/assets/[A-Za-z0-9_.-]+\.js' | head -1)
year='public, max-age=31536000, immutable'

expect_status / 200
expect_status "${built_file:-/the-home-page-names-no-built-file}" 200

for address in / "$built_file" /sw.js; do
    expect "$address" X-Content-Type-Options nosniff
    expect "$address" X-Frame-Options DENY
    expect "$address" Referrer-Policy strict-origin-when-cross-origin
    expect "$address" X-Powered-By ''
done

# Only files that get another name when they change. The others must stay fresh, and a missing file must not stay missing.
expect "$built_file" Cache-Control "$year"
expect /build/manifest.json Cache-Control ''
expect /sw.js Cache-Control ''
expect_status /build/assets/gone.js 404
expect /build/assets/gone.js Cache-Control 'no-cache, private'

exit $failed
