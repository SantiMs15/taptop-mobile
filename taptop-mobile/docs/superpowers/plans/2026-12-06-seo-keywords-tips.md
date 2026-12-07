# SEO con keywords + sección Tips — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fichas con títulos/metas/intro adaptados a keywords reales y una sección `/tips` indexable con 11 artículos que enlazan al catálogo.

**Architecture:** Campos opcionales `seo_*` en `products.json` (validados por `ProductValidator`, usados por `router.php`). Artículos = un archivo PHP por artículo en `app/content/tips/` que devuelve un array; `app/content/tips.php` los carga, valida y resuelve tokens `{precio:…}` / `{spec:…}` contra el catálogo en vivo. Vistas `tips.php` (lista) y `tip.php` (artículo).

**Tech Stack:** PHP 8.3 sin dependencias, JSON, CSS en `public_html/assets/css/main.css` (minificado con `php tools/build-assets.php`), pruebas en `tools/selftest.php`.

**Spec:** `docs/superpowers/specs/2026-12-06-seo-keywords-tips-design.md`

## Global Constraints

- Ningún precio escrito a mano en artículos ni metas: solo tokens. Regex prohibida en texto: `\$\s?\d{1,3}(\.\d{3})+`.
- Ningún dato técnico alterado para meter una keyword. Datos de productos vendidos → tokens en vivo; de no vendidos → fuentes oficiales Apple/Samsung CO, sin precio ni enlace.
- `seo_title` ≤ 60, `seo_description` ≤ 160, `seo_intro` ≤ 320 caracteres; artículo `seo_title` ≤ 60, `description` ≤ 160.
- Fichas sin campos `seo_*` → `<title>` y meta description idénticos a hoy.
- Specs `pendiente` no se publican; `borrador` sí (decisión de Santi).
- Archivos con CRLF (los existentes lo son; los nuevos también). Español de Colombia, tuteo. Sin `<meta name="keywords">`.
- Publicar: preview `localhost:8080` → OK de Santi → `tools/deploy.sh` → commit + push. Por partes.
- `php tools/selftest.php` y `php tools/preflight.php` pasan al final de cada tarea.

## Review Focus

1. Token con slug/SKU inexistente o producto agotado → texto "consulta el precio en la ficha" con enlace, nunca "$0" ni el token crudo (test en Task 2).
2. Token `{spec:…}` cuyo producto tiene specs `pendiente` o título inexistente → "consulta la ficha", no el token crudo (test en Task 2).
3. Texto del artículo con `<`, `&` o comillas → escapado; solo el enlace del fallback es HTML (test en Task 2).
4. `/tips/<slug>` con slug inválido o artículo con errores de validación → 404, no página rota (test en Task 3 vía `tip_find`).
5. `seo_description` con `{precio}` en producto sin precio → se elimina el token y el espacio sobrante, no queda "desde " vacío (test en Task 1).

---

### Task 1: Campos SEO opcionales por producto

**Files:**
- Modify: `app/Catalog/ProductValidator.php` (`validateProduct`, normalización ~línea 220)
- Modify: `app/router.php` (`product_seo_title`, `product_seo_description`, `page_product`)
- Modify: `app/views/pages/product-detail.php` (párrafo intro entre `description-slides` y `specs-section`)
- Modify: `public_html/assets/css/main.css` (`.product-intro`)
- Test: `tools/selftest.php` (sección "--- SEO de ficha ---")

**Interfaces:**
- Produces: producto normalizado con `seo_title: ?string`, `seo_description: ?string`, `seo_intro: ?string`. `product_seo_title(array $product): string` y `product_seo_description(array $product): string` (mismas firmas) los respetan. `$detail` del presentador NO cambia; la vista recibe `'seo_intro' => ?string` aparte en `render_page`.

- [ ] **Step 1: Tests que fallan**

```php
// --- SEO de ficha ---
$seo = $validator->validateCatalog(['products' => [product(['seo_title' => 'Teléfono Prueba precio en Colombia', 'seo_description' => 'Compra el Teléfono Prueba {precio}. Garantía.', 'seo_intro' => 'Intro corta.'])]])['products'][0]['product'];
expect($seo['seo_title'] === 'Teléfono Prueba precio en Colombia' && $seo['seo_intro'] === 'Intro corta.', 'seo: campos opcionales se conservan');
$plainSeo = $validator->validateCatalog(['products' => [product()]])['products'][0]['product'];
expect($plainSeo['seo_title'] === null && $plainSeo['seo_description'] === null && $plainSeo['seo_intro'] === null, 'seo: sin campos quedan null');
expect($validator->validateCatalog(['products' => [product(['seo_title' => str_repeat('a', 61)])]])['products'][0]['product'] === null, 'seo: título > 60 es error');
expect($validator->validateCatalog(['products' => [product(['seo_intro' => 'Desde {precio}'])]])['products'][0]['product'] === null, 'seo: {precio} solo en seo_description');
expect(product_seo_title($seo) === 'Teléfono Prueba precio en Colombia | ' . config('business_name'), 'seo: título propio + marca si cabe');
expect(product_seo_title($plainSeo) === 'Teléfono Prueba precio en Colombia | ' . config('business_name'), 'seo: sin campo = plantilla de hoy');
expect(str_contains(product_seo_description($seo), 'por ' . format_price(1033000)) && !str_contains(product_seo_description($seo), '{precio}'), 'seo: {precio} = desde precio en línea');
$noPrice = $seo; foreach ($noPrice['variants'] as &$v0) { $v0['price_gateway'] = 0; } unset($v0);
expect(product_seo_description($noPrice) === 'Compra el Teléfono Prueba. Garantía.', 'seo: {precio} sin precio desaparece limpio');
```

(Una sola variante disponible → "por $X"; varias → "desde $X": misma regla que la plantilla actual.)

- [ ] **Step 2:** `php tools/selftest.php` → FAIL en "seo: …".
- [ ] **Step 3: Implementar.** En `validateProduct`: leer los 3 campos con `optionalString` (ya existe), validar longitud (60/160/320, `mb_strlen`), error si `{precio}` aparece en `seo_title` o `seo_intro`; agregarlos al array normalizado. En router: helper `product_price_phrase(array $product): string` (extraído de `product_seo_description`, devuelve `'desde $X'`, `'por $X'` o `''`); `product_seo_description` usa `seo_description` con `str_replace('{precio}', …)` + colapso de espacios y de " ." → "." y `seo_clip`; `product_seo_title` usa `seo_title` en vez de `name . ' precio en Colombia'` con la misma regla de 65. `page_product` pasa `'seo_intro' => $product['seo_intro'] ?? null`. Vista: `<?php if ($seo_intro): ?><section class="container product-intro"><p><?= e($seo_intro) ?></p></section><?php endif; ?>`. CSS: ancho máx. 70ch, tipografía de cuerpo existente.
- [ ] **Step 4:** `php tools/selftest.php` → todo PASS; `php tools/preflight.php` OK.
- [ ] **Step 5: Commit** `git commit -m "SEO: título, meta e intro opcionales por producto"`

### Task 2: Motor de artículos (carga, validación, tokens)

**Files:**
- Modify: `app/content/tips.php` (reemplaza `home_tips()` de ejemplo)
- Create: `app/content/tips/` (carpeta; el primer artículo llega en Task 5)
- Test: `tools/selftest.php` (sección "--- Tips ---")

**Interfaces:**
- Produces (en `app/content/tips.php`):
  - `tip_dir(): string` → `APP_PATH . '/content/tips'` (sobreescribible con `config_override('tips_dir', …)` para tests).
  - `tip_validate(mixed $raw): list<string>` → errores (vacía = válido). Requiere: `slug` (regex de slug), `title`, `seo_title` ≤ 60, `description` ≤ 160, `excerpt` ≤ 200, `published`/`updated` `Y-m-d`, `blocks` lista no vacía. Opcionales: `keywords` list<string>, `faq` list<{q,a}>, `products` list<slug existente en `product_repository()`>, `related` list<string>. Bloques: `['h2'=>str]`, `['p'=>str]`, `['ul'=>list]`, `['ol'=>list]`, `['dl'=>map]`, `['products'=>list<slug>]`. Error si algún texto contiene la regex de precio prohibida, o un token con slug/SKU inexistente en el catálogo.
  - `tip_all(): list<array>` → artículos válidos ordenados por `updated` desc (los inválidos se omiten y `tools/preflight.php` los reporta).
  - `tip_find(string $slug): ?array`
  - `tip_inline(string $text): string` → HTML seguro: escapa el texto y reemplaza tokens.
  - `tips_for_product(string $slug, int $max = 3): list<array>` → artículos cuyo `products` (de bloque o campo) incluye el slug.
  - `home_tips(): array` → hasta 6 de `tip_all()` con forma `['title','text','href']` (`text`=`excerpt`, `href`=`/tips/<slug>`), misma forma que hoy.

Tokens (`tip_inline`):
- `{precio:<slug>}` → `product_price_phrase($product)`; vacío o producto no disponible → `consulta el precio en la <a href="/productos/<slug>">ficha</a>`.
- `{precio:<slug>:<sku>}` → `format_price(price_gateway)` de esa variante si `product.available && variant.available`; si no → mismo fallback.
- `{spec:<slug>:<título>}` → `detail` de la spec con ese `title` (comparación exacta); producto sin specs, `pendiente` o título ausente → `consulta la <a href="/productos/<slug>">ficha</a>`.
- `{producto:<slug>}` → `<a href="/productos/<slug>">{name}</a>`.

- [ ] **Step 1: Tests que fallan** (usar el catálogo real: `iphone-17-pro-max` existe con specs)

```php
// --- Tips ---
$p17 = product_repository()->findBySlug('iphone-17-pro-max');
expect(tip_inline('Vale {precio:iphone-17-pro-max}') === 'Vale ' . e(product_price_phrase($p17)), 'tips: token precio');
expect(str_contains(tip_inline('{precio:no-existe}'), 'consulta el precio') , 'tips: precio de slug inexistente cae en fallback');
expect(str_contains(tip_inline('{precio:iphone-17-pro-max:SKU-FALSO}'), 'consulta el precio'), 'tips: SKU inexistente cae en fallback');
expect(!str_contains(tip_inline('{spec:iphone-17-pro-max:No existe}'), '{spec'), 'tips: spec ausente no deja el token');
expect(tip_inline('a < b & "c"') === 'a &lt; b &amp; &quot;c&quot;', 'tips: texto escapado');
$tipOk = ['slug' => 'prueba', 'title' => 'Prueba', 'seo_title' => 'Prueba', 'description' => 'D', 'excerpt' => 'E', 'published' => '2026-12-06', 'updated' => '2026-12-06', 'blocks' => [['p' => 'Hola {precio:iphone-17-pro-max}']]];
expect(tip_validate($tipOk) === [], 'tips: artículo válido', tip_validate($tipOk));
expect(tip_validate(['blocks' => [['p' => 'Cuesta $5.400.000']]] + $tipOk) !== [], 'tips: precio escrito a mano es error');
expect(tip_validate(['products' => ['no-existe']] + $tipOk) !== [], 'tips: producto inexistente es error');
expect(tip_validate(['seo_title' => str_repeat('a', 61)] + $tipOk) !== [], 'tips: seo_title > 60 es error');
expect(tip_find('../router') === null && tip_find('no-existe') === null, 'tips: slug inválido o ausente = null');
```

- [ ] **Step 2:** `php tools/selftest.php` → FAIL "tips: …".
- [ ] **Step 3: Implementar** las funciones de Interfaces. `tip_all()` hace `glob(tip_dir() . '/*.php')`, `require` cada uno (devuelve array), descarta los que tienen errores, cachea en `static`. `tip_find` valida el slug con la regex de slug antes de buscar. Tokens con `preg_replace_callback('/\{(precio|spec|producto):([^{}]+)\}/u', …)` aplicado DESPUÉS de `e()` sobre el texto (los tokens no tienen caracteres que `e()` altere; argumentos con `e()` antes de insertarlos). En `tools/preflight.php` agregar: listar artículos con errores (`tip_validate`) como fallo.
- [ ] **Step 4:** `php tools/selftest.php` → PASS; `php tools/preflight.php` OK (sin artículos todavía, `home_tips()` = [] y la sección del Inicio se oculta sola: `home.php` ya tiene `if ($tips !== [])`).
- [ ] **Step 5: Commit** `git commit -m "Tips: carga, validación y tokens de precio/spec en vivo"`

### Task 3: Rutas, vistas, schema, sitemap, enlaces internos

**Files:**
- Modify: `app/router.php` (ruta `/tips/<slug>`, `page_tips`, nueva `page_tip`, `page_sitemap`, `page_product`, llms)
- Modify: `app/views/pages/tips.php` (lista)
- Create: `app/views/pages/tip.php` (artículo)
- Create: `app/views/partials/tip-card.php`
- Modify: `app/views/pages/product-detail.php` ("Tips relacionados")
- Modify: `app/views/pages/home.php` (cabecera de la sección: "Tips" / "Guías antes de comprar"; botón a `/tips`)
- Modify: `public_html/assets/css/main.css` (`.tips-page`, `.tip`, `.tip-card`, `.tip__faq`), luego `php tools/build-assets.php`
- Test: `tools/selftest.php`

**Interfaces:**
- Consumes: `tip_all`, `tip_find`, `tip_inline`, `tips_for_product`, `home_tips` (Task 2); `presenter->card()` para bloques `products`.
- Produces: `tip_jsonld(array $tip): array` (Article) y `faq_jsonld(array $faq): ?array` (FAQPage o null si vacío).

- [ ] **Step 1: Tests que fallan**

```php
config_override('tips_dir', __DIR__ . '/fixtures/tips');   // crear tools/fixtures/tips/prueba.php con $tipOk + faq de 1 pregunta + products ['iphone-17-pro-max']
$a = tip_jsonld(tip_find('prueba'));
expect($a['@type'] === 'Article' && $a['headline'] === 'Prueba' && $a['datePublished'] === '2026-12-06' && ($a['publisher']['name'] ?? null) === config('business_name'), 'tips: schema Article');
expect(faq_jsonld([]) === null && faq_jsonld([['q' => '¿X?', 'a' => 'Y']])['mainEntity'][0]['name'] === '¿X?', 'tips: schema FAQPage');
expect(count(tips_for_product('iphone-17-pro-max')) === 1 && tips_for_product('ipad-a16') === [], 'tips: relacionados por producto');
expect(home_tips()[0]['href'] === '/tips/prueba', 'tips: home enlaza al artículo');
config_override('tips_dir', APP_PATH . '/content/tips');
```

- [ ] **Step 2:** `php tools/selftest.php` → FAIL.
- [ ] **Step 3: Implementar.** Ruta: `preg_match('#^/tips/([a-z0-9]+(?:-[a-z0-9]+)*)$#', …)` → `page_tip($slug)`; `tip_find` null → `page_not_found()`. `page_tips`: quitar `noindex`, título SEO "Tips y guías de tecnología Apple y Samsung", lista de `tip_card` por `tip_all()`, breadcrumb. `page_tip`: `page_meta('tip', …)` con `title` = `seo_title . ' | ' . business_name` si ≤ 65, `description`, `og_type` = `article`, `og_image` = foto del primer producto relacionado si hay; jsonld = Article + FAQPage (si hay) + Breadcrumb (Inicio › Tips › título). Vista `tip.php`: H1, fecha "Actualizado el …", bloques (cada texto por `tip_inline`, `products` → tarjetas con `partial('product-card', …)`), FAQ como `<details>`, relacionados. `page_sitemap`: agregar `/tips` y cada `/tips/<slug>` (lastmod = `updated`). Ficha: bloque "Tips relacionados" con `tips_for_product($slug)` antes del footer. `/llms.txt`: sección "## Tips" con título + URL.
- [ ] **Step 4:** selftest PASS; levantar `php -S localhost:8080 tools/dev-router.php` (ver memoria del flujo) y revisar `/tips`, `/tips/prueba` (con fixture apuntado), `/sitemap.xml`, una ficha. Validar schema con el JSON en la fuente.
- [ ] **Step 5: Commit** `git commit -m "Tips: páginas de artículo, schema Article/FAQ, sitemap y enlaces internos"`

### Task 4: Contenido SEO de fichas y categorías

**Files:**
- Modify: `app/data/products.json` (`seo_title`, `seo_description`, `seo_intro` en los 24 productos donde aporten)
- Modify: `app/data/specs.json` (títulos de slides solo donde una keyword cabe sin cambiar el dato)
- Modify: `app/config.php` (`categories.*.lede`) y `app/router.php` (`$seoTitle` por categoría: mapa `category_seo_title(string $key): string`)

Keywords por ficha (de `../Keywords/*.csv`; principal → secundarias):
- iphone-17-pro-max: "iphone 17 pro max precio colombia" → 256gb, colores (azul, blanco/plata, naranja)
- iphone-18-pro-max / iphone-18-pro / iphone-duo: "iphone 18 pro max precio colombia", "iphone 18 pro precio colombia", "iphone duo precio colombia"
- iphone-17 / iphone-16: "precio iphone 17", "precio iphone 16", "iphone 16 256gb"
- airpods-pro-3: "airpods pro precio colombia"; airpods-4-…: "airpods 4 precio", "airpods 4 cancelación de ruido"
- apple-watch-series-12: "apple watch series 12", "apple watch precio colombia", "gps celular"; ultra-4: "apple watch ultra precio"
- apple-pencil-pro: "apple pencil precio"; adaptadores: "cargador iphone original", "cargador apple"
- macbook-neo: "macbook neo precio colombia", "macbook neo 512gb"; macbook-air-m5: "macbook air precio colombia", "macbook air 13/15 pulgadas"
- samsung: "celulares samsung gama alta", "precios de celulares samsung"
- Categorías: iPhone → "iPhone originales precio en Colombia"; airpods → "AirPods originales precio en Colombia"; relojes → "Apple Watch precio en Colombia"; mac → "MacBook y Mac mini precio en Colombia"; samsung → "Celulares Samsung gama alta en Colombia"; ipad → "iPad precio en Colombia"; accesorios → "Apple Pencil y cargadores originales".

Reglas: cada intro dice solo cosas presentes en specs.json/products.json o verificables; nada de "el mejor", nada de precios. Revisar colores reales antes de nombrarlos (p. ej. iPhone 17 Pro Max: nombres en `products.json`).

- [ ] **Step 1:** Escribir los campos; `php tools/preflight.php` → sin errores de longitud.
- [ ] **Step 2:** selftest PASS (incluye "sin campo = plantilla de hoy").
- [ ] **Step 3:** Preview local: revisar `<title>`/meta de 4 fichas y 3 categorías en la fuente; pasar a Santi lista "antes → después".
- [ ] **Step 4: Commit** `git commit -m "SEO: títulos, metas e intros por producto con keywords"`
- [ ] **Step 5:** Con OK de Santi: deploy + push (primera entrega).

### Task 5: Artículos 1–4

**Files:** Create `app/content/tips/{precio-iphone-17-pro-max-colombia,cargador-iphone-original,cual-es-el-mejor-iphone,activar-nfc-iphone}.php`

Para cada artículo (keywords en la spec, sección "Artículos iniciales"): `seo_title` con la keyword principal, `description` ≤ 160, 600–1.200 palabras en bloques, 3–5 FAQ que respondan las keywords secundarias en forma de pregunta, `products` con los slugs vendidos que aplican, `related` con otros tips. Precios y specs de productos vendidos solo por tokens. Datos de terceros (pasos de iOS, celulares de otras marcas con NFC) verificados en las páginas oficiales de Apple/Samsung CO; si no se puede verificar, no se escribe.

- [ ] **Step 1:** Redactar los 4; `php tools/preflight.php` → 0 errores de tips.
- [ ] **Step 2:** Preview: leer cada artículo renderizado (tokens resueltos, sin `{`), pasar por skill `humanizer` el texto.
- [ ] **Step 3: Commit** `git commit -m "Tips: precio iPhone 17 Pro Max, cargador original, mejor iPhone, NFC"`
- [ ] **Step 4:** OK de Santi → deploy + push.

### Task 6: Artículos 5–8

`restablecer-iphone-de-fabrica`, `como-conectar-airpods`, `cuales-airpods-comprar`, `comparar-apple-watch`. Mismos pasos y reglas que Task 5. Commit `"Tips: restablecer iPhone, conectar AirPods, cuáles AirPods, comparar Apple Watch"`.

### Task 7: Artículos 9–11 + cierre

`iphone-vs-samsung`, `macbook-neo-vs-macbook-air`, `apple-pencil-compatibilidad`. Mismos pasos que Task 5. Además: confirmar que el Inicio muestra 6 artículos reales y que `/tips` lista 11; actualizar memoria `taptop-seo.md`. Commit `"Tips: iPhone vs Samsung, MacBook Neo vs Air, Apple Pencil"` → OK de Santi → deploy + push. Recordar a Santi: pedir indexación de `/tips` en GSC.
