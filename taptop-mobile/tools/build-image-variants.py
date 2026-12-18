"""
Versiones livianas de las fotos para srcset: 480, 800 y 1200 px de ancho.

    python tools/build-image-variants.py

Las fotos de producto y del hero se guardan a 1600 px, pero en pantalla se ven a 260-900 px:
el navegador elige con srcset la más pequeña que se vea nítida en esa pantalla. Lee
public_html/assets/images/{products,hero,tips}/*.webp y escribe
public_html/assets/images/sizes/{carpeta}/{nombre}-{ancho}.webp (con su transparencia), solo
los anchos menores que el original. Al final escribe app/data/image-sizes.json, que
image_srcset() lee para armar el srcset. Cada foto guarda la huella (sha1) de su original:
si el original cambia, aunque traiga una fecha vieja, se regeneran sus versiones y su ?v= en el
srcset cambia (así el navegador no sigue usando la copia vieja). Borra las versiones de fotos
que ya no existen. Correr después de agregar o cambiar
fotos (necesita Pillow); si falta, selftest.php falla y deploy.sh no publica.
"""

import hashlib
import json
from pathlib import Path

from PIL import Image

WIDTHS = (480, 800, 1200)
QUALITY = 80
FOLDERS = ('products', 'hero', 'tips')

site = Path(__file__).resolve().parent.parent
images = site / 'public_html' / 'assets' / 'images'
out_root = images / 'sizes'
manifest_path = site / 'app' / 'data' / 'image-sizes.json'

old_manifest = {}
if manifest_path.exists():
    old_manifest = json.loads(manifest_path.read_text(encoding='utf-8')).get('images', {})

manifest = {}
made = 0
keep = set()
for folder in FOLDERS:
    out_dir = out_root / folder
    out_dir.mkdir(parents=True, exist_ok=True)
    for src in sorted((images / folder).glob('*.webp')):
        key = f'/assets/images/{folder}/{src.name}'
        digest = hashlib.sha1(src.read_bytes()).hexdigest()[:12]
        same = old_manifest.get(key, {}).get('hash') == digest
        with Image.open(src) as im:
            width, height = im.size
            variants = {}
            for w in WIDTHS:
                if w >= width * 0.9:  # casi del tamaño del original: no vale la pena
                    continue
                out = out_dir / f'{src.stem}-{w}.webp'
                keep.add(out)
                variants[str(w)] = f'/assets/images/sizes/{folder}/{out.name}'
                if out.exists() and same:
                    continue
                h = round(height * w / width)
                small = im.convert('RGBA' if im.mode in ('RGBA', 'LA', 'P') else 'RGB').resize((w, h), Image.LANCZOS)
                small.save(out, 'WEBP', quality=QUALITY, method=6)
                made += 1
        if variants:
            manifest[key] = {'w': width, 'h': height, 'hash': digest, 'variants': variants}

removed = 0
for old in out_root.glob('*/*.webp'):
    if old not in keep:
        old.unlink()
        removed += 1

text = json.dumps({'version': 1, 'images': manifest}, ensure_ascii=False, indent=1, sort_keys=True) + '\n'
if not manifest_path.exists() or manifest_path.read_text(encoding='utf-8') != text:
    manifest_path.write_text(text, encoding='utf-8', newline='\n')

print(f'{made} versiones nuevas, {removed} borradas, {len(manifest)} fotos con srcset.')
