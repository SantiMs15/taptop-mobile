"""
Fotos para Google Merchant: cuadradas, 1200x1200, JPG, fondo blanco, producto al 84 %.

    python tools/build-feed-images.py

Google Shopping muestra la foto en una tarjeta casi cuadrada y recorta lo que sobra; las fotos
de la ficha son verticales y van recortadas al borde, así que allá se veían cortadas. Lee
public_html/assets/images/products/*.webp y escribe public_html/assets/images/feed/{nombre}.jpg.
Solo regenera las que faltan o cuyo original es más nuevo. El feed usa la versión cuadrada si
existe; si no, la original. Correr después de agregar fotos de productos (necesita Pillow).
"""

from pathlib import Path

from PIL import Image

SIZE = 1200
FILL = 0.84  # parte del lienzo que ocupa el producto (Google recomienda 75-90 %)

root = Path(__file__).resolve().parent.parent / 'public_html' / 'assets' / 'images'
src_dir = root / 'products'
out_dir = root / 'feed'
out_dir.mkdir(exist_ok=True)

made = 0
for src in sorted(src_dir.glob('*.webp')):
    out = out_dir / (src.stem + '.jpg')
    if out.exists() and out.stat().st_mtime >= src.stat().st_mtime:
        continue
    im = Image.open(src).convert('RGB')
    box = int(SIZE * FILL)
    im.thumbnail((box, box), Image.LANCZOS)
    canvas = Image.new('RGB', (SIZE, SIZE), (255, 255, 255))
    canvas.paste(im, ((SIZE - im.width) // 2, (SIZE - im.height) // 2))
    canvas.save(out, 'JPEG', quality=88, optimize=True, progressive=True)
    made += 1

print(f'Fotos del feed: {made} nuevas o actualizadas, {len(list(out_dir.glob("*.jpg")))} en total.')
