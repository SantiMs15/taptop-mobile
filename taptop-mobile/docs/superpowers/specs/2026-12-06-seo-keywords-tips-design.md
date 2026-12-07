# SEO con keywords + sección Tips

Fecha: 2026-12-06. Estado: revisado (builder check), pendiente de aprobación de Santi.

## Para qué

Santi sacó ~230 keywords (Semrush, Colombia) en `../Keywords/*.csv` (7 archivos: Airpods, Apple, Audifonos, Celulares, Computadoras, Iphone, Macbook; columnas `Keyword, Volume, Keyword Difficulty, Intent`, UTF-8 con BOM). Quiere atraer tráfico orgánico:

1. **Fichas de producto:** adaptar el contenido informativo que ya existe (títulos, meta descriptions, textos de "En detalle", specs, alt de fotos) para que use esas palabras donde quepan, **sin perder sentido ni veracidad**. No es texto nuevo "relleno de keywords".
2. **Sección Tips:** convertir `/tips` (hoy vacía, `noindex`, fuera del sitemap) en una sección de artículos que respondan búsquedas reales y enlacen a las fichas.

## Metas

### Fichas (enfoque A elegido)
- Campos **opcionales** nuevos por producto en `app/data/products.json`:
  - `seo_title` — reemplaza el `<title>` de plantilla (`product_seo_title()`), ≤ 60 caracteres sin la marca; la marca " | Taptop Mobile" se agrega solo si cabe en 65 (misma regla de hoy).
  - `seo_description` — reemplaza `product_seo_description()`, ≤ 160 caracteres. Puede usar el token `{precio}` que se reemplaza por el "desde $X" en vivo (el precio nunca se escribe a mano: regla de precios de Santi).
  - `seo_intro` — 1 párrafo corto (≤ 320 caracteres) visible en la ficha, entre "En detalle" y "Características", con la keyword principal en lenguaje natural.
  - Sin el campo → la plantilla actual, sin cambios.
- `ProductValidator` valida tipo y longitud de los tres campos (error si se pasan; `{precio}` solo permitido en `seo_description`).
- Ajustar textos existentes de `app/data/specs.json` (títulos de slides, `detail` de specs) solo cuando una keyword cabe sin cambiar el dato. Ej.: "AirPods 4" → "AirPods 4 con cancelación activa de ruido" si es el modelo; "Puerto USB-C" ya cubre "audífonos tipo c" en AirPods. Nunca se cambia un dato técnico.
- `alt` de la foto principal de la ficha: "{nombre} {color} original" (hoy: ver `product-media.php`); las miniaturas siguen con `alt=""` dentro del botón con `aria-label` (decisión previa, correcta).
- Títulos de categoría (`/productos?categoria=`): revisar el texto de `catalog_lede()` y `$seoTitle` para usar la keyword de mayor volumen de cada categoría ("AirPods originales precio en Colombia", "MacBook precio en Colombia", "Apple Watch precio en Colombia").

### Tips (enfoque A elegido)
- Un archivo PHP por artículo en `app/content/tips/<slug>.php` que devuelve un array; patrón de bloques igual a `app/content/policies.php` (`p`, `ul`, `ol`, `dl`) más `h2` y `products` (lista de slugs → tarjetas de producto con precio en vivo vía `ProductPresenter::card`). Campos: `slug`, `title` (H1), `seo_title`, `description` (meta), `excerpt` (tarjeta), `keywords` (solo documentación interna, no se imprime como meta keywords), `published`, `updated`, `blocks`, `faq` (lista de pregunta/respuesta), `related` (slugs de otros tips).
- Rutas: `/tips` (lista de artículos, tarjetas) y `/tips/<slug>` (artículo). Slug desconocido → 404.
- `/tips` y los artículos dejan de ser `noindex` y entran a `page_sitemap()` (con `lastmod` = `updated` del artículo).
- Schema por artículo: `Article` (headline, datePublished, dateModified, author/publisher = Organization Taptop Mobile, image si hay) + `FAQPage` si hay `faq` + `BreadcrumbList` (Inicio › Tips › Artículo).
- Precios dentro del texto: nunca escritos. Tokens: `{precio:<slug>}` → "desde $X" del producto, siempre el precio de contado (price_cash, misma regla desde/por de la tarjeta; la meta, el schema y el feed del producto conservan el precio en línea); `{precio:<slug>:<sku>}` → precio de contado de esa variante (p. ej. la de 256 GB). Si el producto/variante no existe, no tiene precio o está agotado, el token se reemplaza por "consulta el precio en la ficha" (con enlace) y no rompe. *(Llamada de Claude.)*
- Specs dentro del texto: **se leen en vivo de `specs.json`** (dicho por Santi 2026-12-06, incluidas las `borrador`). Token `{spec:<slug>:<título de spec>}` → el `detail` de esa spec; así una corrección en `specs.json` corrige todos los artículos. Las `pendiente` no se publican (como en la ficha): el token cae en "consulta la ficha".
- Productos que la tienda no vende (otros Apple Pencil, celulares de otras marcas con NFC, AirPods 3, Ultra 3): se mencionan como información, **sin precio ni enlace**; el bloque `products` solo acepta slugs del catálogo. *(Llamada de Claude.)*
- El validador (en `tools/selftest.php` o una clase `TipValidator`) revisa cada artículo: campos obligatorios, slugs y SKUs existentes en tokens/`products`/`related`, longitudes de `seo_title` (≤ 60) y `description` (≤ 160), y que no aparezca un patrón de precio escrito a mano (`\$\s?\d{1,3}(\.\d{3})+`).
- Home: `home_tips()` muestra los 6 artículos más recientes (en vez de los textos de ejemplo) enlazando a `/tips/<slug>`. Si hay menos de 6 artículos, muestra los que haya.
- Enlaces internos: cada ficha de producto muestra "Tips relacionados" (máx. 3) cuando algún artículo la lista en `products`.
- `/llms.txt`: agrega la lista de artículos (título + URL).

### Artículos iniciales (11), keyword principal → secundarias
1. `precio-iphone-17-pro-max-colombia` — "iphone 17 pro max precio colombia" (18,1k) → cuánto vale, 256gb, colores (azul, blanco/silver, naranja), ram.
2. `cargador-iphone-original` — "cargador iphone" (12,1k), "cargador iphone original" (9,9k) → cuánto vale, cargador iphone 17 pro max. Enlaza a adaptadores.
3. `cual-es-el-mejor-iphone` — "cual es el mejor iphone" (1,9k), "modelos de iphone" → iPhone 16 vs 17 vs 18 vs Duo, cámaras ("iphone de 3 camaras").
4. `activar-nfc-iphone` — "nfc en iphone", "como activar nfc en iphone", "celulares con nfc", "que celulares tienen nfc".
5. `restablecer-iphone-de-fabrica` — "como restablecer de fabrica un iphone", "como resetear un iphone", restablecer ajustes de red.
6. `como-conectar-airpods` — "como conectar airpods" (iPhone, Mac, Android: "los airpods funcionan con android"), "como saber si los airpods estan cargados", "como conectar audifonos inalambricos".
7. `cuales-airpods-comprar` — "airpods generaciones", "comparar airpods", "cuales son los mejores airpods", "airpods cancelacion de ruido", "airpods precio colombia".
8. `comparar-apple-watch` — "comparar apple watch" (KD 6), "apple watch 40mm/44mm", "apple watch gps celular", Series 12 vs Ultra 4.
9. `iphone-vs-samsung` — "apple vs samsung", "celulares gama alta", "celulares parecidos al iphone", "ecosistema apple".
10. `macbook-neo-vs-macbook-air` — "macbook neo precio colombia", "macbook air 13/15", "cuanto vale un macbook".
11. `apple-pencil-compatibilidad` — "apple pencil" (9,9k), "apple pencil usb c", "apple pencil precio".

Las keywords de cada artículo se toman del CSV; el texto lo redacta Claude. Datos de productos que vendemos: tokens en vivo (specs.json, products.json). Datos de lo que no vendemos: páginas oficiales de Apple/Samsung Colombia. Datos de modelos que la tienda no vende (p. ej. AirPods 3, Ultra 3) se mencionan solo como contexto histórico y sin precio.

## No metas
- Keywords fuera de catálogo: RAM/DDR5, SSD, hardware/software, "programadores", "celulares baratos/económicos", "mejores celulares 2024", la keyword en inglés. No se escriben artículos para ellas.
- Meta keywords (`<meta name="keywords">`): no se usan, Google las ignora.
- Panel de edición / MySQL: los artículos viven en archivos hasta el Paso 2.
- Imágenes nuevas para artículos: se usan las fotos de producto existentes; si Santi quiere portadas propias, se agregan después.
- Reseñas o ratings inventados: prohibido (decisión previa).

## Anti-metas (sería un fracaso aunque funcione)
- Un precio escrito a mano en un artículo o meta.
- Un dato técnico alterado para que entre una keyword.
- Texto que se lee como relleno SEO ("iPhone 17 Pro Max precio iPhone 17 Pro Max Colombia…").
- Romper títulos/metas de fichas sin campo nuevo (deben quedar idénticos a hoy).

## Restricciones
- PHP 8.3 sin dependencias nuevas; archivos con CRLF; textos en español de Colombia, tuteo.
- **Publicación: basta el OK de Santi** (dicho 2026-12-06). No hace falta interruptor borrador/publicado; se publica por partes (fichas, luego artículos). `seo_texts_confirmed` sigue igual, no bloquea esto.
- Flujo: preview en localhost:8080 → OK de Santi → `tools/deploy.sh` → commit + push al repo privado.
- `tools/selftest.php` y `tools/preflight.php` deben pasar.

## Enfoques considerados
- **Fichas A (elegido):** campos opcionales por producto. Control fino por ficha y keyword; más datos en el JSON.
- Fichas B: solo mejorar la plantilla. Rápido pero genérico.
- **Tips A (elegido):** artículos como archivos PHP (patrón `policies.php`). Sin dependencias, versionado en git.
- Tips B: Markdown + parser. Más fácil para el cliente, agrega librería.
- Tips C: esperar al panel MySQL. Bloquea todo.

## Lo que queda al builder
- Diseño visual de `/tips` y del artículo: seguir el sistema existente (`section-title`, contenedores, tarjetas de `home.php`); tipografía de lectura cómoda (ancho ~70ch).
- Nombre exacto de funciones/partials.
- Orden de redacción de los artículos (sugerido: por volumen, 1→11).
