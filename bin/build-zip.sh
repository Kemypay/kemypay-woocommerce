#!/usr/bin/env bash
# Builds build/kemypay-for-woocommerce.zip, the file to upload to WordPress.org or to a store.
# Only the published files go in (see .gitattributes export-ignore): no tests, no examples, no internal notes.
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p build
rm -f build/kemypay-for-woocommerce.zip
git archive --format=zip --prefix=kemypay-for-woocommerce/ -o build/kemypay-for-woocommerce.zip HEAD
unzip -l build/kemypay-for-woocommerce.zip
