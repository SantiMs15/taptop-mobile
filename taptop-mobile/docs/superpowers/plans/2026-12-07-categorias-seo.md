# Categorías con SEO Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Las 7 categorías pasan a URLs limpias (`/iphone`…) con 301 desde `?categoria=`, H1 con keyword, y una guía + preguntas frecuentes (FAQPage) debajo de la cuadrícula.

**Architecture:** La URL de cada categoría vive en config (`categories.<key>.path`); el router la resuelve y `page_products(?string $category)` la pinta. El contenido de cada categoría es un archivo PHP en `app/content/categorias/<key>.php` con el mismo formato de bloques y tokens que /tips, validado con la misma función. La vista de bloques de /tips se extrae a un partial que comparten artículo y categoría.

**Tech Stack:** PHP 8.3 sin framework, `tools/selftest.php` (función `expect`), JS vanilla (`site.js`), puppeteer-core para la prueba de navegador.

**Spec:** `docs/superpowers/specs/2026-12-07-categorias-seo-design.md`

## Global Constraints

- PHP: `/c/Users/manri/AppData/Local/Microsoft/WinGet/Packages/PHP.PHP.8.3_Microsoft.Winget.Source_8wekyb3d8bbwe/php.exe` (no está en PATH). Pruebas: `php tools/selftest.php` (todas pasan) y `php tools/validate-products.php` (0 errores).
- Conservar el fin de línea de cada archivo (router.php y helpers.php son CRLF).
- URLs exactas: iphone→`/iphone`, samsung→`/samsung`, mac→`/mac`, ipad→`/ipad`, relojes→`/apple-watch`, airpods→`/airpods`, accesorios→`/accesorios`. `adaptadores` (nav false) no tiene URL propia.
- `/productos?categoria=<key válida>` → 301 a la URL nueva, conservando `marca`. Canonical de categoría = URL nueva sin `marca`.
- H1 exactos (tabla del spec):
  - iphone: "iPhone en Colombia: precios y modelos"
  - samsung: "Celulares Samsung de gama alta: precios en Colombia"
  - mac: "MacBook y Mac mini: precios en Colombia"
  - ipad: "iPad en Colombia: precios de iPad Pro, Air e iPad"
  - relojes: "Apple Watch en Colombia: precios del reloj de Apple"
  - airpods: "AirPods originales: audífonos de iPhone con cancelación de ruido"
  - accesorios: "Accesorios para iPhone y iPad: cargadores y Apple Pencil"
- Título SEO de relojes: "Reloj Apple Watch: precio en Colombia". Los otros 6 no cambian.
- Contenido:
  - Precios solo con `{precio:slug}`. Specs con `{spec:slug:título}` o verificadas en apple.com/co o samsung.com/co, con la fuente en el docblock.
  - Nada que dependa del stock (colores, capacidades, versión SIM). Agotados = "en nuestro catálogo", nunca "vendemos". Opciones de configurador = "Apple ofrece…".
  - El cargador sin NFC es genérico, no de Apple. AirPods 5 no se venden.
  - Español de Colombia, tuteo, sin relleno.
- Guía de 150–250 palabras (sin contar FAQ). 3–4 preguntas. Va DEBAJO de la cuadrícula.
- Nunca deploy, nunca push, nunca matar procesos php.exe ajenos (solo el PID propio).

## Review Focus

1. Filtrar sin recargar de iPhone a Samsung, a "Todos" y volver con el botón Atrás: la guía y el H1 siempre son los de la categoría visible. Lo cubre la prueba de navegador de la Task 2.
2. `/productos?categoria=iphone&marca=apple` debe ir a `/iphone?marca=apple`, y `?categoria=` con un valor inválido o `adaptadores` no debe redirigir a una URL rota. Lo cubre `legacy_category_redirect` en la Task 1.
3. Si un archivo de categoría queda inválido o falta, la página de la categoría debe verse sin guía en producción y la prueba debe fallar. Lo cubre la Task 2.
4. Los enlaces viejos `?categoria=` desaparecen de todo el HTML generado: dock, filtros, migas, sitemap, llms.txt y hero. Lo cubre la Task 1.
5. El texto de la guía no debe contradecir lo que se ve: no nombrar un producto que la categoría no lista, y un agotado no puede aparecer como vendido. Es revisión de contenido en las Tasks 3 y 4.

---

### Task 1: URLs limpias de categoría y 301

**Files:**
- Modify: `app/config.php` (cada categoría con nav: `'path' => '<slug>'`)
- Modify: `app/helpers.php` (funciones nuevas junto a `category_label`)
- Modify: `app/router.php` (despacho, `page_products`, migas, `category_nav`, sitemap, llms)
- Modify: `app/views/pages/product-detail.php:23` (miga)
- Modify: `app/data/hero-slides.json` (7 `href`)
- Test: `tools/selftest.php`

**Interfaces:**
- Produces:
  - `category_url(string $key, ?string $brand = null): string`: `/iphone` o `/iphone?marca=apple`. Para una clave sin `path`, devuelve `url('/productos', ['categoria' => $key, 'marca' => $brand])`.
  - `category_key_from_path(string $path): ?string`: `/apple-watch` → `relojes`; si no coincide, null.
  - `legacy_category_redirect(array $query): ?string`: para `$query` de `/productos`, devuelve la URL de destino del 301 o null.
  - `page_products(?string $category = null): void`: ya no lee `categoria` de la query.

- [ ] **Step 1: Pruebas que fallan** (en `selftest.php`, sección nueva "Categorías: URLs")
```php
expect(category_url('iphone') === '/iphone' && category_url('relojes') === '/apple-watch' && category_url('mac', 'apple') === '/mac?marca=apple', 'categorías: URL limpia');
expect(category_key_from_path('/apple-watch') === 'relojes' && category_key_from_path('/relojes') === null && category_key_from_path('/adaptadores') === null, 'categorías: ruta a clave');
expect(legacy_category_redirect(['categoria' => 'iphone', 'marca' => 'apple']) === '/iphone?marca=apple' && legacy_category_redirect(['categoria' => 'relojes']) === '/apple-watch', 'categorías: 301 desde ?categoria=');
expect(legacy_category_redirect(['categoria' => 'nada']) === null && legacy_category_redirect(['categoria' => 'adaptadores']) === null && legacy_category_redirect([]) === null, 'categorías: sin 301 para valores inválidos');
```
Además, renderiza `page_home()`, `page_products()`, `page_products('iphone')`, `page_product('iphone-17-pro-max')`, `page_sitemap()` y `page_llms()` con `ob_start` / `@` (como las pruebas de tips). Comprueba que ninguna salida contenga `categoria=`, que el sitemap tenga `<loc>…/apple-watch</loc>` y que `page_products('iphone')` tenga canonical `https://…/iphone`.

- [ ] **Step 2:** correr selftest → FALLAN las nuevas.
- [ ] **Step 3: Implementar.**
  - Despacho: `elseif (($key = category_key_from_path($path)) !== null) page_products($key);`, antes de `page_not_found()`.
  - En `/productos`: si `legacy_category_redirect($_GET)` no es null, `redirect(..., 301)`.
  - Reemplazar todo `url('/productos', ['categoria' => …])` por `category_url(...)`. La regex de CTA del hero (router.php:1096) sigue aceptando las rutas nuevas (ya lo hace); los `href` de `hero-slides.json` pasan a las rutas nuevas.
- [ ] **Step 4:** selftest y validate-products pasan. `curl -sI http://localhost:8080/productos?categoria=relojes` → `301` con `Location: /apple-watch`; `/apple-watch` → 200; `/relojes` → 404.
- [ ] **Step 5: Commit** "Categorías: URLs limpias (/iphone…) con 301 desde ?categoria="

### Task 2: Guía y preguntas frecuentes por categoría

**Files:**
- Create: `app/content/categories.php` (cargador y validación), cargado desde donde hoy se carga `tips.php`
- Create: `app/views/partials/content-blocks.php` (extraído de `tip.php`: bucle de bloques y sección FAQ)
- Create: `app/views/partials/category-guide.php`
- Create: `tools/fixtures/categorias/iphone.php` (fixture de prueba válida)
- Modify: `app/content/tips.php` (extraer la validación de bloques, faq, tokens y precios a `content_validate_body(array $raw): array`, usada por `tip_validate`)
- Modify: `app/views/pages/tip.php` (usa el partial), `app/views/pages/products.php`, `app/router.php` (`page_products`, `category_seo_title`), `app/config.php` (`categories_dir`)
- Modify: `public_html/assets/js/site.js` (+ `site.min.js` con `tools/build-assets.php`), `public_html/assets/css/main.css` (+ min)
- Test: `tools/selftest.php`, `tools/preflight.php` (reporta errores de categorías como reporta los de tips)

**Interfaces:**
- Consumes: `category_url`, `page_products(?string)` de la Task 1; `tip_inline`, `faq_jsonld`, `tip_find` de /tips.
- Produces: el formato de archivo `app/content/categorias/<key>.php`, que devuelve:
```php
['key' => 'iphone', 'h1' => '…', 'updated' => 'AAAA-MM-DD', 'keywords' => [...],
 'blocks' => [['h2' => '…'], ['p' => '…'], ['ul' => [...]], ...],   // tipos de /tips salvo 'products'
 'faq' => [['q' => '…', 'a' => '…'], ...],                         // 3 o 4
 'related' => ['slug-de-tip', ...]]                                 // opcional, tips existentes
```
  - `category_content_validate(mixed $raw, string $expectedKey): array` (errores).
  - `category_content(string $key): ?array` (null si falta o es inválido; con caché por directorio, como `tip_all`).
  - `category_content_errors(): array<string, list<string>>` para selftest/preflight.

- [ ] **Step 1: Pruebas que fallan**, con `config_override('categories_dir', APP_PATH . '/../tools/fixtures/categorias')`:
  - El fixture es válido y `category_content('iphone')['h1']` coincide con el del fixture.
  - Rechazos: `key` distinta del nombre del archivo, precio escrito a mano (`$1.000.000`), token de producto inexistente, `faq` con 2 o con 5 preguntas, bloque `products`, `related` con un tip inexistente y `h1` de más de 70 caracteres.
  - `page_products('iphone')` contiene el H1 del fixture, `data-category-guide`, `<details`, `FAQPage` y ningún `{precio`.
  - La guía va después de `section--list`: `strpos(guide) > strpos('section--list')`.
  - `page_products()` (sin categoría) tiene H1 "Celulares y tecnología Apple y Samsung" y un contenedor `data-category-guide` vacío.
  - Con un dir sin archivos, `page_products('iphone')` usa H1 "iPhone" y no trae guía ni FAQPage.
  - `category_seo_title('relojes') === 'Reloj Apple Watch: precio en Colombia'`.
  - Con el dir real: `category_content_errors() === []`, pero solo después de las Tasks 3 y 4. En esta tarea, la prueba exige que todo archivo PRESENTE sea válido.
- [ ] **Step 2:** selftest → FALLAN.
- [ ] **Step 3: Implementar.**
  - H1: `category_content($key)['h1']` si existe; si no, `category_label`. Con filtro de marca, se mantiene `label de Marca`.
  - El contenedor `<div class="container category-guide" data-category-guide>` siempre se pinta, vacío si no hay guía.
  - JSON-LD: se agrega `faq_jsonld` si hay FAQ.
  - Relacionados: tarjetas `tip-card`.
  - `site.js`: en el cambio de categoría sin recarga, se reemplazan los hijos de `[data-category-guide]` con los de la página nueva, moviendo nodos como hoy se hace con la lista (sin `innerHTML`: rige Trusted Types). Igual al volver con el botón Atrás.
  - CSS: reusar los estilos de `.tip__body` y `.tip__faq` o generalizarlos. La guía tiene ancho de lectura.
- [ ] **Step 4:** selftest, validate-products y preflight sin errores nuevos.
  - Prueba de navegador con `node` y puppeteer-core (`C:/Users/manri/AppData/Local/Temp/claude/s/388442224851/scratchpad/pp/node_modules`), contra `http://localhost:8080`, poniendo temporalmente el fixture como `categories_dir` vía la config local. Abrir `/iphone`, hacer clic en Samsung y comprobar que la guía de iPhone ya no está. Hacer clic en "Todos" y comprobar que la guía está vacía. Pulsar Atrás dos veces y comprobar que vuelve la guía de iPhone. Además, cero errores de consola ni violaciones de CSP o Trusted Types.
  - Revertir el override.
- [ ] **Step 5: Commit** "Categorías: guía y preguntas frecuentes con schema, H1 con keyword"

### Task 3: Contenido de iPhone, Samsung, Mac e iPad

**Files:** Create `app/content/categorias/{iphone,samsung,mac,ipad}.php`

**Interfaces:** Consumes el formato y la validación de la Task 2.

- [ ] **Step 1:** Leer `products.json` y `specs.json` para la categoría (qué se lista, qué está agotado y el estado de cada spec), los artículos de /tips relacionados (sus datos ya están verificados) y el reparto de keywords del spec.
- [ ] **Step 2: Escribir cada archivo.**
  - `h1` exacto de Global Constraints.
  - Guía de 150–250 palabras que use de forma natural las keywords de su fila del spec: para quién es cada modelo listado y en qué se diferencian. Cada nombre de producto con `{producto:slug}` en su primera mención.
  - 3–4 preguntas de la fila del spec, con respuesta corta y cierta.
  - `related` con los tips que existan del tema.
  - Docblock con fuentes externas.
- [ ] **Step 3:** selftest pasa, incluido `category_content_errors() === []` para los archivos presentes. Verificar en `http://localhost:8080/<url>` que se vea y que no queden tokens crudos.
- [ ] **Step 4: Commit** "Categorías: guías de iPhone, Samsung, Mac e iPad"

### Task 4: Contenido de Apple Watch, AirPods y Accesorios

**Files:** Create `app/content/categorias/{relojes,airpods,accesorios}.php`

Igual que la Task 3, con sus filas del spec. Además:
- Accesorios: el cargador sin NFC es genérico, no de Apple.
- AirPods: no hay AirPods 5.
- Apple Watch: las opciones del Series 12 se escriben "Apple ofrece…".

Al terminar, la prueba de la Task 2 que exige `category_content_errors() === []` con el dir real pasa a exigir además que existan los 7 archivos.

Commit: "Categorías: guías de Apple Watch, AirPods y Accesorios; las 7 completas"
