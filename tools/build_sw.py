#!/usr/bin/env python3
"""Scrive sw.js: elenco dei file da tenere senza rete e versione (impronta del loro contenuto)."""
import hashlib, json, os
os.chdir(os.path.join(os.path.dirname(__file__), '..'))
files = ['index.html', 'vendor/app.css', 'vendor/manifest.webmanifest', 'vendor/leaflet/leaflet.js', 'vendor/leaflet/leaflet.css']
for d, exts in (('vendor/fonts', ('.woff2',)), ('vendor/icone', ('.png',)), ('maps', ('.webp', '.json'))):
    files += sorted(f'{d}/{f}' for f in os.listdir(d) if f.endswith(exts))
h = hashlib.sha256()
for f in files:
    h.update(f.encode()); h.update(open(f, 'rb').read())
lst = ['./'] + [f for f in files if f != 'index.html']
tpl = open('tools/sw.template.js').read()
open('sw.js', 'w').write(tpl.replace('__VERSIONE__', h.hexdigest()[:12]).replace('__FILE__', json.dumps(lst, indent=4).replace('\n', '\n')))
print('sw.js:', h.hexdigest()[:12], len(lst), 'file', round(sum(os.path.getsize(f) for f in files) / 1024), 'KB')
