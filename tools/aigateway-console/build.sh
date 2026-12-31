#!/bin/sh
# Dựng giao diện console vào src/assets/aigateway/console.
# Cần Blood 0.0.23 (tools/install/install.sh của https://github.com/anomalyco/blood) trong PATH.
# Cách dùng: tools/aigateway-console/build.sh [THƯ_MỤC_RA]
set -e
HERE=$(cd "$(dirname "$0")" && pwd)
OUT=${1:-$HERE/../../src/assets/aigateway/console}
mkdir -p "$OUT"
OUT=$(cd "$OUT" && pwd)
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT
cp -r "$HERE/js" "$HERE/web" "$HERE/vendor" "$HERE/workspace.blood" "$HERE/package.lock" "$WORK/"
cd "$WORK"
blood pkg fetch
blood build console.root -o "$OUT/console.wasm" --emit cdylib --target wasm32-unknown-unknown --opt z
chmod 644 "$OUT/console.wasm"
# Bản nén để trình duyệt tự giải nén, không phụ thuộc máy chủ web có bật gzip cho wasm hay không
gzip -9 -n -c "$OUT/console.wasm" > "$OUT/console.wasm.bin"
cp -r web/public/. "$OUT/"
cp "$HERE/shim.js" "$OUT/shim.js"
cp "$HERE/LICENSE" "$OUT/LICENSE.txt"
# Font nằm cạnh CSS, dùng đường dẫn tương đối để chạy được ở mọi thư mục
sed -i 's#url(/static/font/#url(../font/#g' "$OUT/static/css/new-api.css"
# Nút quay lại của trình duyệt trả về địa chỉ đầy đủ, bỏ phần /console trước khi đưa cho giao diện
grep -q '`${n?.pathname||""}' vendor/blood-web/blood-dom.min.js
sed 's#`${n?.pathname||""}#`${globalThis.aigwPath(n?.pathname||"")}#' vendor/blood-web/blood-dom.min.js > "$OUT/blood-dom.min.js"
# Mã phiên bản để trình duyệt tải lại khi giao diện đổi
cat "$OUT/console.wasm" "$OUT/blood-dom.min.js" "$OUT/stream.js" "$OUT/shim.js" "$OUT"/static/css/*.css "$OUT"/locales/*.json | sha256sum | cut -c1-12 > "$OUT/version.txt"
find "$OUT" -type d -exec sh -c '[ -e "$1/index.html" ] || : > "$1/index.html"' _ {} \;
echo "Xong: $OUT ($(cat "$OUT/version.txt"))"
