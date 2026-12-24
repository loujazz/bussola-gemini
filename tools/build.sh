#!/bin/bash
# Rigenera i file derivati da index.html: vendor/app.css (Tailwind) e sw.js (copia senza rete).
# Va lanciato dopo ogni modifica di index.html. Richiede Node (npx) e Python 3.
set -e
cd "$(dirname "$0")/.."
npx --yes tailwindcss@3.4.19 -c tools/tailwind.config.js -i tools/app.src.css -o vendor/app.css --minify
python3 tools/build_sw.py
