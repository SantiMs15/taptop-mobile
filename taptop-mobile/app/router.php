<?php
/**
 * Enrutador: resuelve la ruta y prepara los datos de cada vista.
 * Rutas: /, /productos, /productos/{slug}, /tips, /tips/{slug}, /contacto, /garantia, /terminos, /privacidad,
 * /carrito, /robots.txt, /sitemap.xml, /llms.txt y /feeds/google-merchant.xml.
 * Pagos con Wompi: /pago/envio, /pago/resultado y /webhooks/wompi (ver helpers/payments.php). Todo lo demás responde 404 real.
 */

declare(strict_types=1);

require_once APP_PATH . '/content/tips.php';
require_once APP_PATH . '/content/categories.php';
require_once APP_PATH . '/content/product-guides.php';

const POLICY_PAGES = ['garantia', 'terminos', 'privacidad'];

function dispatch(string $method, string $uri): void
{
    $path = normalize_request_path($uri);
    if ($path === null) {
        page_not_found();
        return;
    }
    if ($path === '/index.php') {
        redirect('/', 301);
    }
    if ($path !== '/' && str_ends_with($path, '/')) {
        $query = parse_url($uri, PHP_URL_QUERY);
        redirect(rtrim($path, '/') . (is_string($query) && $query !== '' ? '?' . $query : ''), 301);
    }
    $method = strtoupper($method);
    // Webhook de Wompi: eventos firmados de la pasarela (el único POST que viene de fuera del sitio).
    if ($path === '/webhooks/wompi') {
        webhook_wompi($method);
        return;
    }
    // Carrito y envío: POST solo desde este mismo sitio.
    if (in_array($path, ['/carrito/agregar', '/carrito/actualizar', '/pago/envio'], true) && $method === 'POST') {
        if (!request_is_same_origin($_SERVER)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Solicitud no permitida.';
            return;
        }
        if ($path === '/carrito/agregar') {
            cart_post_add();
            return;
        }
        if ($path === '/carrito/actualizar') {
            cart_post_update();
            return;
        }
        checkout_post();
        return;
    }
    if ($method !== 'GET' && $method !== 'HEAD') {
        http_response_code(405);
        header('Allow: GET, HEAD');
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Método no permitido.';
        return;
    }

    $lower = lowercase_path_redirect($path);
    if ($lower !== null) {
        $query = parse_url($uri, PHP_URL_QUERY);
        redirect($lower . (is_string($query) && $query !== '' ? '?' . $query : ''), 301);
    }

    if ($path === '/') {
        page_home();
    } elseif ($path === '/productos') {
        $legacyTarget = legacy_category_redirect($_GET);
        if ($legacyTarget !== null) {
            redirect($legacyTarget, 301);
        }
        page_products();
    } elseif (preg_match('#^/productos/([a-z0-9]+(?:-[a-z0-9]+)*)$#', $path, $match) === 1) {
        $legacy = legacy_product_slug($match[1]);
        if ($legacy !== null) {
            $carry = http_build_query(legacy_carry_query($_GET), '', '&', PHP_QUERY_RFC3986);
            redirect('/productos/' . $legacy . ($carry !== '' ? '?' . $carry : ''), 301);
        }
        page_product($match[1]);
    } elseif ($path === '/carrito') {
        page_cart();
    } elseif ($path === '/tips') {
        page_tips();
    } elseif (preg_match('#^/tips/([a-z0-9]+(?:-[a-z0-9]+)*)$#', $path, $match) === 1) {
        page_tip($match[1]);
    } elseif ($path === '/contacto') {
        page_contact();
    } elseif (in_array(ltrim($path, '/'), POLICY_PAGES, true)) {
        page_policy(ltrim($path, '/'));
    } elseif ($path === '/pago/envio') {
        page_checkout();
    } elseif ($path === '/pago/resultado') {
        page_pay_result();
    } elseif ($path === '/robots.txt') {
        page_robots();
    } elseif ($path === '/sitemap.xml') {
        page_sitemap();
    } elseif ($path === '/llms.txt') {
        page_llms();
    } elseif ($path === '/feeds/google-merchant.xml') {
        page_merchant_feed();
    } elseif (($categoryKey = category_key_from_path($path)) !== null) {
        page_products($categoryKey);
    } else {
        page_not_found();
    }
}

/**
 * Todas las rutas son en minúscula: /iPhone o /productos/iPhone-17 van con 301 a su versión en minúscula
 * en vez de dar 404. Solo rutas ASCII simples; null si no hay nada que cambiar.
 */
function lowercase_path_redirect(string $path): ?string
{
    if (preg_match('#^[A-Za-z0-9/._-]+$#', $path) !== 1 || preg_match('/[A-Z]/', $path) !== 1) {
        return null;
    }
    return strtolower($path);
}

/** Ruta decodificada y limpia, o null si trae algo sospechoso. */
function normalize_request_path(string $uri): ?string
{
    $path = parse_url($uri, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return '/';
    }
    $path = rawurldecode($path);
    // Sin caracteres de control ni espacios: el navegador borra tabs y saltos de una URL, y
    // "/%09/otro-sitio.com/" terminaría redirigiendo a "//otro-sitio.com".
    if (preg_match('/[\x00-\x20\x7F]/', $path) === 1 || str_contains($path, '\\') || str_contains($path, '..')) {
        return null;
    }
    $path = preg_replace('#/{2,}#', '/', $path) ?? $path;
    return $path === '' ? '/' : $path;
}

/** Meta general (config seo_description): {envio_gratis_desde} = umbral de envío gratis, p. ej. "$150.000". */
function site_description(): string
{
    return str_replace('{envio_gratis_desde}', format_price((int) config('free_shipping_min', 150000)), (string) config('seo_description'));
}

/** Metadatos de página para head.php. */
function page_meta(string $id, ?string $title, string $path, array $scripts = [], array $extra = []): array
{
    $brand = (string) config('business_name', 'Taptop Mobile');
    return $extra + [
        'id' => $id,
        'title' => $title === null ? (string) config('seo_title') : $title . ' | ' . $brand,
        'description' => site_description(),
        'path' => $path,
        'og_image' => absolute_url(asset('images/brand/og-default.jpg')),
        'og_type' => 'website',
        'scripts' => $scripts,
    ];
}

// ---------------------------------------------------------------------------
// Páginas
// ---------------------------------------------------------------------------

/**
 * Destacados del Inicio: solo lo que se puede comprar hoy, hasta $limit. Primero los de config
 * 'home_featured' en su orden; si no alcanzan (agotados), se completa con el resto del catálogo en su orden.
 * @return list<array> tarjetas
 */
function home_featured(int $limit): array
{
    $repository = product_repository();
    $presenter = product_presenter();
    $cards = [];
    $seen = [];
    foreach (array_merge($repository->findMany((array) config('home_featured', [])), $repository->all()) as $product) {
        if (count($cards) >= $limit) {
            break;
        }
        if (isset($seen[$product['slug']])) {
            continue;
        }
        $seen[$product['slug']] = true;
        $card = $presenter->card($product, 'inicio');
        if ($card !== null && !$card['all_sold_out']) {
            $cards[] = $card;
        }
    }
    return $cards;
}

function page_home(): void
{
    render_page('home', [
        'meta' => page_meta('home', null, '/', ['logo-animation.js', 'carousel.js', 'color-swatches.js', 'dock.js', 'aurora-bg.js', 'tips-accordion.js']),
        'hero' => load_hero_slides(),
        'featured' => home_featured((int) config('home_featured_limit', 8)),
        'categories' => category_nav(null, null),
        'tips' => home_tips(),
    ]);
}

function page_products(?string $category = null): void
{
    if ($category !== null && !in_array($category, nav_category_keys(), true)) {
        $category = null;
    }
    $brand = request_query('marca');
    if ($brand !== null && !in_array($brand, (array) config('brand_filters', []), true)) {
        $brand = null;
    }

    $presenter = product_presenter();
    $cards = [];
    $listed = product_repository()->filter($category !== null ? category_data_keys($category) : [], $brand);
    foreach ($listed as $product) {
        $card = $presenter->card($product, 'productos');
        if ($card !== null) {
            $cards[] = $card;
        }
    }

    // Guía de la categoría (debajo de la cuadrícula). Su h1 lleva la búsqueda principal; con filtro de
    // marca el título sigue siendo "Categoría de Marca".
    $guide = $category !== null ? category_content($category) : null;
    $heading = $category !== null ? category_label($category) : 'Celulares y tecnología Apple y Samsung';
    if ($brand !== null) {
        $heading .= ' de ' . brand_label($brand);
    } elseif ($guide !== null) {
        $heading = $guide['h1'];
    }
    $related = [];
    foreach ((array) ($guide['related'] ?? []) as $relatedSlug) {
        $tip = tip_find((string) $relatedSlug);
        if ($tip !== null) {
            $related[] = $tip;
        }
    }
    $faq = $guide !== null ? faq_jsonld((array) $guide['faq']) : null;
    $lede = catalog_lede($category, $brand, $listed);
    // SEO: el filtro de marca no es una página propia; su canonical es la misma vista sin marca.
    $seoTitle = $brand !== null ? $heading
        : ($category !== null ? category_seo_title($category) : 'Celulares y tecnología Apple y Samsung originales');
    $crumbs = [['Inicio', '/'], ['Productos', '/productos']];
    if ($category !== null) {
        $crumbs[] = [category_label($category), category_url($category)];
    }
    render_page('products', [
        'meta' => page_meta('products', $seoTitle, ($category !== null ? category_url($category, $brand) : url('/productos', ['marca' => $brand])), ['color-swatches.js'], [
            'description' => seo_clip($lede),
            'canonical' => $category !== null ? category_url($category) : url('/productos'),
            'jsonld' => array_values(array_filter([breadcrumb_jsonld($crumbs), $faq])),
        ]),
        'heading' => $heading,
        'guide' => $guide === null ? null : ['blocks' => $guide['blocks'], 'faq' => $guide['faq'], 'related' => $related],
        'lede' => $lede,
        'cards' => sold_out_last($cards),
        'categories' => category_nav($category, $brand),
        'active_category' => $category,
        'active_brand' => $brand,
    ]);
}

/** Productos que se juntaron o renombraron: slug viejo → slug actual (los enlaces viejos no se rompen). */
function legacy_product_slug(string $slug): ?string
{
    return [
        'apple-watch-series-12-42mm' => 'apple-watch-series-12',
        'apple-watch-series-12-46mm' => 'apple-watch-series-12',
        // Los cargadores llevan "cargador" en la URL; el sin NFC es genérico, no de Apple.
        'adaptador-apple-nfc' => 'cargador-apple-original-iphone',
        'adaptador-apple-sin-nfc' => 'cargador-iphone-generico',
    ][$slug] ?? null;
}

function page_product(string $slug): void
{
    $product = product_repository()->findBySlug($slug);
    if ($product === null) {
        page_not_found();
        return;
    }
    $detail = product_presenter()->detail(
        $product,
        is_string($_GET['config'] ?? null) ? $_GET['config'] : null,
        is_string($_GET['color'] ?? null) && $_GET['color'] !== '' ? $_GET['color'] : null
    );
    // Vista previa (WhatsApp, redes): foto del color pedido en ?color=, si no la del color inicial.
    $ogImage = $detail['media']['image'];
    $colorParam = is_string($_GET['color'] ?? null) ? $_GET['color'] : '';
    foreach ($product['colors'] ?? [] as $color) {
        if ($colorParam !== '' && color_slug((string) $color['name']) === $colorParam && !empty($color['image'])) {
            $ogImage = $color['image'];
            break;
        }
    }
    $ogImage = $ogImage !== null ? absolute_url($ogImage) : null;
    $navCategory = nav_category_for($product['category']);
    $description = product_seo_description($product);
    $prices = product_online_prices($product);
    $guide = product_guide($slug);
    render_page('product-detail', [
        'meta' => page_meta('product', $product['name'], url('/productos/' . $slug), ['color-swatches.js', 'slider.js', 'cart.js'], array_filter([
            'og_image' => $ogImage,
            'title' => product_seo_title($product),
            'description' => $description,
            'og_type' => 'product',
            'og_price' => $prices !== [] ? min($prices) : null,
            'jsonld' => [
                product_jsonld($product, $detail, feed_description($product)),
                breadcrumb_jsonld([
                    ['Inicio', '/'],
                    ['Productos', '/productos'],
                    [category_label($navCategory), category_url($navCategory)],
                    [(string) $product['name'], '/productos/' . $slug],
                ]),
                ...($guide !== null ? [faq_jsonld((array) $guide['faq'])] : []),
            ],
        ])),
        'product' => $detail,
        'seo_intro' => $product['seo_intro'] ?? null,
        'nav_category' => $navCategory,
        'changed' => isset($_GET['cambio']),
        'tips' => tips_for_product($slug),
        'guide' => $guide,
    ]);
}

/** /tips: lista de artículos. Sin artículos queda fuera de Google (noindex y fuera del sitemap). */
function page_tips(): void
{
    $tips = tip_all();
    $extra = [
        'description' => seo_clip('Guías para comprar celulares y tecnología Apple y Samsung en Colombia: precios, comparativas y cómo sacarle provecho a tu equipo.'),
        'jsonld' => [breadcrumb_jsonld([['Inicio', '/'], ['Tips', '/tips']])],
    ];
    if ($tips === []) {
        $extra['noindex'] = true;
    }
    render_page('tips', [
        'meta' => page_meta('tips', 'Tips y guías de tecnología Apple y Samsung', '/tips', [], $extra),
        'tips' => $tips,
    ]);
}

/** /tips/{slug}: artículo con tarjetas de producto en vivo, preguntas frecuentes y artículos relacionados. */
function page_tip(string $slug): void
{
    $tip = tip_find($slug);
    if ($tip === null) {
        page_not_found();
        return;
    }
    $presenter = product_presenter();
    $repository = product_repository();
    $blocks = [];
    $hasCards = false;
    foreach ($tip['blocks'] as $block) {
        if (isset($block['products'])) {
            $cards = [];
            foreach ($repository->findMany($block['products']) as $product) {
                $card = $presenter->card($product, 'tips');
                if ($card !== null) {
                    $cards[] = $card;
                }
            }
            if ($cards === []) {
                continue;
            }
            $block = ['products' => $cards];
            $hasCards = true;
        }
        $blocks[] = $block;
    }
    $related = [];
    foreach ((array) ($tip['related'] ?? []) as $relatedSlug) {
        $other = $relatedSlug !== $slug ? tip_find((string) $relatedSlug) : null;
        if ($other !== null) {
            $related[] = $other;
        }
    }
    $full = $tip['seo_title'] . ' | ' . config('business_name');
    $faq = faq_jsonld((array) ($tip['faq'] ?? []));
    render_page('tip', [
        'meta' => page_meta('tip', $tip['title'], '/tips/' . $slug, $hasCards ? ['color-swatches.js'] : [], array_filter([
            'title' => mb_strlen($full) <= 65 ? $full : $tip['seo_title'],
            'description' => tip_meta_description($tip),
            'og_type' => 'article',
            'og_image' => tip_image($tip),
            'jsonld' => array_values(array_filter([
                tip_jsonld($tip),
                $faq,
                breadcrumb_jsonld([['Inicio', '/'], ['Tips', '/tips'], [$tip['title'], '/tips/' . $slug]]),
            ])),
        ])),
        'tip' => $tip,
        'blocks' => $blocks,
        'related' => $related,
    ]);
}

function page_contact(): void
{
    render_page('contact', [
        'meta' => page_meta('contact', 'Contacto por WhatsApp: asesoría Apple y Samsung', '/contacto', [], [
            'description' => seo_clip('Escríbenos por WhatsApp al ' . config('whatsapp_display') . ', '
                . mb_strtolower((string) config('support_days_label')) . ' de ' . rtrim((string) config('support_hours_label'), '.')
                . '. Te asesoramos para comprar Apple y Samsung originales.'),
        ]),
    ]);
}

function page_cart(): void
{
    header('Cache-Control: no-store');
    $lines = cart_read();
    $cart = cart_priced($lines);
    if (count($cart['lines']) < count($lines)) {
        // Hay SKU que salieron del catálogo: la cookie se reescribe sin ellos (antes de pintar nada).
        $kept = array_map(static fn (array $l): array => ['sku' => $l['sku'], 'color' => $l['color'], 'qty' => $l['qty']], $cart['lines']);
        cart_write($kept);
        $cart = cart_priced($kept);
    }
    render_page('cart', [
        'meta' => page_meta('cart', 'Carrito', '/carrito', ['cart.js'], ['noindex' => true]),
        'cart' => $cart,
        'changed' => isset($_GET['cambio']),
    ]);
}

function page_policy(string $key): void
{
    require_once APP_PATH . '/content/policies.php';
    $policy = policy_pages()[$key];
    render_page('policy', [
        'meta' => page_meta('policy', $policy['title'], '/' . $key, [], [
            'description' => seo_clip((string) ($policy['intro'] ?? '')) ?: site_description(),
        ]),
        'policy' => $policy,
        'policy_key' => $key,
    ]);
}

function page_not_found(): void
{
    render_page('404', [
        'meta' => page_meta('404', 'Página no encontrada', current_path(), [], ['noindex' => true]),
    ], 404);
}

function page_robots(): void
{
    header('Content-Type: text/plain; charset=UTF-8');
    $lines = ['User-agent: *', 'Disallow: /admin', 'Disallow: /pago/', 'Disallow: /carrito', 'Disallow: /webhooks/'];
    if (!is_noindex()) {
        $lines[] = '';
        $lines[] = 'Sitemap: ' . absolute_url('/sitemap.xml');
    }
    echo implode("\n", $lines) . "\n";
}

function page_sitemap(): void
{
    $catalogFile = APP_PATH . '/data/products.json';
    $overlayFile = sheet_overlay_file();
    $lastmod = date('Y-m-d', max(
        is_file($catalogFile) ? (int) filemtime($catalogFile) : time(),
        $overlayFile !== null && is_file($overlayFile) ? (int) filemtime($overlayFile) : 0
    ));
    $paths = ['/', '/productos'];
    foreach (nav_category_keys() as $key) {
        $paths[] = category_url($key);
    }
    array_push($paths, '/contacto', '/garantia', '/terminos', '/privacidad');
    foreach (product_repository()->all() as $product) {
        $paths[] = '/productos/' . $product['slug'];
    }
    $urls = array_map(static fn (string $path): array => [$path, $lastmod], $paths);
    // Tips: solo con artículos; cada uno con su fecha de actualización (tip_all va del más reciente).
    $tips = tip_all();
    if ($tips !== []) {
        $urls[] = ['/tips', $tips[0]['updated']];
        foreach ($tips as $tip) {
            $urls[] = ['/tips/' . $tip['slug'], $tip['updated']];
        }
    }
    header('Content-Type: application/xml; charset=UTF-8');
    if (is_noindex()) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as [$path, $date]) {
        echo '  <url><loc>' . e(absolute_url($path)) . '</loc><lastmod>' . e($date) . '</lastmod></url>' . "\n";
    }
    echo '</urlset>' . "\n";
}

/**
 * Versión cuadrada para Merchant (tools/build-feed-images.py) si existe; si no, la foto de la ficha.
 * Google Shopping recorta las fotos verticales en su tarjeta cuadrada.
 */
function feed_image(string $path): string
{
    $square = preg_replace('#^/assets/images/products/(.+)\.webp$#', '/assets/images/feed/$1.jpg', $path);
    return $square !== null && $square !== $path && is_file(PUBLIC_PATH . $square) ? $square : $path;
}

/**
 * Título del feed: marca + modelo + capacidad + color, como se busca ("Apple iPhone 17 256 GB Lavanda").
 * Sin marca si el nombre ya la trae o si es genérico; las configuraciones (relojes) conservan su etiqueta.
 */
function feed_title(array $product, ?string $color, ?array $variant): string
{
    $brand = brand_is_original((string) $product['brand']) ? brand_label((string) $product['brand']) : '';
    $prefix = $brand !== '' && stripos((string) $product['name'], $brand) !== 0 ? $brand . ' ' : '';
    if (($variant['attrs'] ?? null) !== null) {
        return $prefix . product_variant_label($product, $color, $variant);
    }
    $parts = [$prefix . $product['name']];
    if ($variant !== null && !empty($variant['storage'])) {
        $parts[] = $variant['storage'];
    }
    if ($color !== null && $color !== '') {
        $parts[] = $color;
    }
    $title = implode(' ', $parts);
    return $variant !== null && !empty($variant['note']) ? $title . ', ' . $variant['note'] : $title;
}

/**
 * Descripción para Google (feed y schema): solo el producto. Google no admite ahí envío, garantía ni otras
 * políticas de la tienda, precio ni el nombre del negocio, así que se quitan las frases de la tienda de la intro
 * de la ficha ("Es original, con garantía directa y envío…"). Sin intro: la meta del producto sin el precio.
 */
function feed_description(array $product): string
{
    $text = trim((string) ($product['seo_intro'] ?? ''));
    if ($text === '') {
        $text = trim((string) preg_replace(['/\s*\{precio\}/u', '/^Compra (?:el|la|los|las) /u'], '', (string) ($product['seo_description'] ?? '')));
    }
    $names = array_map(static fn (string $name): string => preg_quote($name, '/'), [(string) config('business_name'), ...(array) config('site_alternate_names', [])]);
    $store = '/env[ií]o|garant[ií]a|gratis|\$|' . implode('|', $names) . '/iu';
    $kept = array_filter(preg_split('/(?<=[.!?])\s+/u', $text) ?: [], static fn (string $sentence): bool => $sentence !== '' && preg_match($store, $sentence) !== 1);
    return $kept !== [] ? implode(' ', $kept) : (string) $product['name'];
}

/**
 * Destacados (g:product_highlight): los puntos de la ficha, que son datos del producto. Google pide de 2 a 100
 * (recomienda de 4 a 6), de 150 caracteres o menos, y rechaza el producto si hay menos de 2: entonces no se envían.
 * Un título de una sola palabra ("Cámara", "Diseño") no dice nada del producto y no cuenta.
 * @return list<string>
 */
function feed_highlights(array $product): array
{
    $list = [];
    foreach ((array) ($product['slides'] ?? []) as $slide) {
        $title = trim((string) ($slide['title'] ?? ''));
        if (str_contains($title, ' ') && mb_strlen($title) <= 150 && !in_array($title, $list, true)) {
            $list[] = $title;
        }
    }
    $list = array_slice($list, 0, 6);
    return count($list) >= 2 ? $list : [];
}

/**
 * Detalles (g:product_detail): la ficha técnica que muestra la página, en pares [nombre, valor]. Google pide no
 * repetir lo que ya va en otro atributo: la capacidad va en talla (en Mac, también la memoria) y, si la variante es
 * una versión (eSIM / SIM física), va esa versión en vez del texto general de la ficha. Máximo 150 caracteres.
 * @return list<array{0: string, 1: string}>
 */
function feed_details(array $product, array $variant): array
{
    $note = trim((string) ($variant['note'] ?? ''));
    $skip = ['Almacenamiento'];
    if (str_contains((string) ($variant['storage'] ?? ''), '/')) {
        array_push($skip, 'Memoria', 'Memoria unificada');
    }
    if ($note !== '') {
        $skip[] = 'SIM';
    }
    $details = [];
    foreach ((array) ($product['specs'] ?? []) as $spec) {
        $name = trim((string) ($spec['title'] ?? ''));
        $value = trim((string) ($spec['detail'] ?? ''));
        if ($name !== '' && $value !== '' && mb_strlen($value) <= 150 && !in_array($name, $skip, true)) {
            $details[] = [$name, $value];
        }
    }
    if ($note !== '') {
        $details[] = ['Versión', $note];
    }
    return $details;
}

/**
 * Atributos de variante para Google (feed y schema): color y capacidad (talla) del catálogo; en configuraciones
 * (relojes), el acabado de la caja con la correa como color, el tamaño de la caja como talla y su material.
 * @return array{color?: string, size?: string, material?: string}
 */
function variant_google_attrs(?string $color, array $variant): array
{
    $attrs = (array) ($variant['attrs'] ?? []);
    $values = $attrs !== []
        ? [
            'color' => implode('/', array_unique(array_filter([(string) ($attrs['Acabado de la caja'] ?? ''), (string) ($attrs['Color de la correa'] ?? '')]))),
            'size' => (string) ($attrs['Tamaño de la caja'] ?? ''),
            'material' => (string) ($attrs['Material de la caja'] ?? ''),
        ]
        : ['color' => (string) ($color ?? ''), 'size' => (string) ($variant['storage'] ?? '')];
    return array_filter($values, static fn (string $value): bool => $value !== '');
}

/**
 * Las variantes a la venta (SKU + color) como las publican el feed de Merchant y el schema de la ficha: id del
 * feed, variante del catálogo, precio en línea, disponibilidad, foto (null si falta) y el enlace que la preselecciona.
 * Una sola fuente para que el feed y la ficha digan lo mismo.
 * gtin: el código de barras de la hoja para ese id, o null.
 * @return list<array{id: string, sku: string, color: ?string, variant: array, gw: int, available: bool, image: ?string, url: string, gtin: ?string}>
 */
function product_offer_entries(array $product, array $detail): array
{
    $entries = $detail['client']['m'];
    $skuCount = array_count_values(array_column($entries, 'sku'));
    $images = [];
    foreach ($product['colors'] ?? [] as $color) {
        $images[(string) $color['name']] = $color['image'] ?? null;
    }
    $list = [];
    foreach ($entries as $entry) {
        $found = find_product_by_sku($entry['sku']);
        if ($found === null) {
            continue;
        }
        $color = $entry['color'];
        $id = $entry['sku'] . ($color !== null && $skuCount[$entry['sku']] > 1 ? '-' . strtoupper(color_slug($color)) : '');
        $list[] = [
            'id' => $id,
            'sku' => (string) $entry['sku'],
            'color' => $color,
            'variant' => $found['variant'],
            'gw' => (int) $entry['gw'],
            'available' => (bool) $entry['available'],
            'image' => $entry['img'] ?? ($color !== null ? ($images[$color] ?? null) : $detail['media']['image']),
            'url' => product_share_url($product, $color, $entry['sku']),
            'gtin' => sheet_gtin($id),
        ];
    }
    return $list;
}

/**
 * /feeds/google-merchant.xml: feed RSS 2.0 de Google Merchant Center, un ítem por variante × color
 * (lo mismo que se puede comprar). Precio = precio en línea, igual al schema de la ficha; el enlace
 * abre la ficha en esa variante (?color= y ?config=). Ítems sin foto se omiten (Merchant los rechaza).
 */
function page_merchant_feed(): void
{
    [$daysMin, $daysMax] = array_map('intval', (array) config('delivery_days', [2, 5]));
    $items = [];
    foreach (product_repository()->all() as $product) {
        $detail = product_presenter()->detail($product);
        $description = feed_description($product);
        $highlights = feed_highlights($product);
        $type = category_label(nav_category_for((string) $product['category']));
        $googleCategory = google_product_category($product);
        $colorIndex = array_flip(array_column($detail['client']['colors'], 'name'));
        foreach (product_offer_entries($product, $detail) as $offer) {
            if ($offer['image'] === null) {
                continue;
            }
            $color = $offer['color'];
            $variant = $offer['variant'];
            $item = [
                'g:id' => $offer['id'],
                'g:item_group_id' => $product['slug'],
                'title' => feed_title($product, $color, $variant),
                'description' => $description,
                'link' => $offer['url'],
                'g:image_link' => absolute_url(feed_image($offer['image'])),
                'g:availability' => $offer['available'] ? 'in_stock' : 'out_of_stock',
                'g:price' => $offer['gw'] . ' COP',
                'g:condition' => 'new',
                'g:brand' => brand_label((string) $product['brand']),
                // Código de barras de la caja (columna gtin de la hoja). Sin él, identifier_exists=no: Google avisa
                // (no rechaza) y no puede agrupar la oferta con el producto del catálogo para comparar precios.
                'g:gtin' => $offer['gtin'],
                'g:identifier_exists' => $offer['gtin'] === null ? 'no' : null,
                'g:google_product_category' => $googleCategory,
                'g:product_type' => $type,
            ];
            $item = array_filter($item, static fn ($value): bool => $value !== null);
            // Genéricos: sin g:brand (no tienen una marca que declarar).
            if (!brand_is_original((string) $product['brand'])) {
                unset($item['g:brand']);
            }
            // Color, talla (la capacidad) y material: lo que distingue las variantes de un mismo grupo.
            foreach (variant_google_attrs($color, $variant) as $attr => $value) {
                $item['g:' . $attr] = $value;
            }
            // Fotos extra: las de la galería de ese color (sin la principal ni el primer plano de la cámara).
            $gallery = $detail['client']['gallery'][$color !== null ? ($colorIndex[$color] ?? -1) : 0] ?? [];
            $extra = [];
            foreach ($gallery as $photo) {
                if ($photo['src'] !== $offer['image'] && count($extra) < 10) {
                    $extra[] = absolute_url(feed_image($photo['src']));
                }
            }
            if ($extra !== []) {
                $item['g:additional_image_link'] = $extra;
            }
            $details = feed_details($product, $variant);
            if ($details !== []) {
                $item['g:product_detail'] = array_map(static fn (array $d): array => ['g:section_name' => 'Especificaciones', 'g:attribute_name' => $d[0], 'g:attribute_value' => $d[1]], $details);
            }
            if ($highlights !== []) {
                $item['g:product_highlight'] = $highlights;
            }
            $item['g:shipping'] = [
                'g:country' => 'CO',
                // El precio del feed es el de pagar en línea: el envío es el que cobra el carrito a ese precio.
                'g:price' => shipping_cost_for($offer['gw']) . ' COP',
                'g:min_handling_time' => '0',
                'g:max_handling_time' => '0',
                'g:min_transit_time' => (string) $daysMin,
                'g:max_transit_time' => (string) $daysMax,
            ];
            $items[] = $item;
        }
    }
    header('Content-Type: application/xml; charset=UTF-8');
    header('X-Robots-Tag: noindex');
    $x = static fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "
";
    echo '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "
<channel>
";
    echo '<title>' . $x((string) config('business_name')) . '</title>' . "
";
    echo '<link>' . $x(absolute_url('/')) . '</link>' . "
";
    echo '<description>' . $x('Catálogo de ' . config('business_name')) . '</description>' . "
";
    foreach ($items as $item) {
        echo "<item>
";
        foreach ($item as $tag => $value) {
            // Una lista repite la etiqueta (additional_image_link, product_detail); un mapa la anida.
            $values = is_array($value) && array_is_list($value) ? $value : [$value];
            foreach ($values as $one) {
                if (is_array($one)) {
                    echo "  <{$tag}>";
                    foreach ($one as $sub => $subValue) {
                        echo "<{$sub}>" . $x($subValue) . "</{$sub}>";
                    }
                    echo "</{$tag}>
";
                } else {
                    echo "  <{$tag}>" . $x((string) $one) . "</{$tag}>
";
                }
            }
        }
        echo "</item>
";
    }
    echo "</channel>
</rss>
";
}

/**
 * Categoría de la taxonomía de Google (ID numérico) para el feed de Merchant, según la categoría
 * de datos del producto. Mac mini va como computador de escritorio; los demás Mac, como portátil.
 */
function google_product_category(array $product): string
{
    $category = (string) $product['category'];
    if ($category === 'mac') {
        return str_starts_with((string) $product['slug'], 'mac-mini') ? '325' : '328';
    }
    return [
        'iphone' => '267',      // Electronics > Communications > Telephony > Mobile Phones
        'samsung' => '267',
        'ipad' => '4745',       // Electronics > Computers > Tablet Computers
        'relojes' => '201',     // Apparel & Accessories > Jewelry > Watches
        'airpods' => '543626',  // Electronics > Audio > Audio Components > Headphones & Headsets > Headphones
        'accesorios' => '5308', // Electronics > Electronics Accessories > Computer Accessories > Stylus Pens
        'adaptadores' => '258', // Electronics > Electronics Accessories > Adapters
    ][$category] ?? '222';      // Electronics
}

/**
 * /llms.txt: resumen en Markdown para asistentes de IA (llmstxt.org). Se arma con el catálogo
 * y la config, así no se desactualiza. Sin precios: viven solo en la página de cada producto.
 */
function page_llms(): void
{
    $brand = (string) config('business_name');
    $lines = [
        '# ' . $brand,
        '',
        '> Tienda en línea de Colombia que vende celulares y tecnología Apple y Samsung 100 % originales: '
            . 'iPhone, Galaxy, Mac, iPad, Apple Watch, AirPods y accesorios. Envío a toda Colombia y garantía directa de '
            . $brand . '.',
        '',
        '- Pagos: cada producto tiene dos precios. El más bajo es por consignación, depósito en efectivo o transferencia; '
            . 'el otro es con tarjeta de crédito o débito, PSE o Nequi a través de la pasarela de pago.',
        '- Envío gratis desde ' . format_price((int) config('free_shipping_min', 0)) . '; por debajo, ' . format_price((int) config('shipping_cost', 0)) . '. Entrega en ' . delivery_label() . '.',
        '- Garantía ' . $brand . ': ' . warranty_summary() . '.',
        '- Atención por WhatsApp ' . config('whatsapp_display') . ': ' . mb_strtolower((string) config('support_days_label'))
            . ', ' . config('support_hours_label') . ' (' . config('support_timezone_label') . ').',
        '- Precios en pesos colombianos (COP), siempre actualizados en la página de cada producto.',
        '',
        '## Categorías',
        '',
        '- [Todos los productos](' . absolute_url('/productos') . ')',
    ];
    foreach (nav_category_keys() as $key) {
        $lines[] = '- [' . category_label($key) . '](' . absolute_url(category_url($key)) . '): '
            . (string) config('categories.' . $key . '.lede');
    }
    foreach (nav_category_keys() as $key) {
        $products = product_repository()->filter(category_data_keys($key));
        if ($products === []) {
            continue;
        }
        $lines[] = '';
        $lines[] = '## ' . category_label($key);
        $lines[] = '';
        foreach ($products as $product) {
            $lines[] = '- [' . $product['name'] . '](' . absolute_url('/productos/' . $product['slug']) . ')'
                . llms_product_summary($product);
        }
    }
    $tips = tip_all();
    if ($tips !== []) {
        $lines[] = '';
        $lines[] = '## Tips';
        $lines[] = '';
        foreach ($tips as $tip) {
            $lines[] = '- [' . $tip['title'] . '](' . absolute_url('/tips/' . $tip['slug']) . ')';
        }
    }
    $lines[] = '';
    $lines[] = '## Políticas y contacto';
    $lines[] = '';
    $lines[] = '- [Garantía, cambios y devoluciones](' . absolute_url('/garantia') . ')';
    $lines[] = '- [Términos y condiciones](' . absolute_url('/terminos') . ')';
    $lines[] = '- [Privacidad y datos personales](' . absolute_url('/privacidad') . ')';
    $lines[] = '- [Contacto](' . absolute_url('/contacto') . ')';

    header('Content-Type: text/plain; charset=UTF-8');
    if (is_noindex()) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    echo implode("\n", $lines) . "\n";
}

/** ": 256 GB, 512 GB · colores: Negro, Plata" a partir de las variantes y colores del producto. */
function llms_product_summary(array $product): string
{
    $storage = [];
    foreach ((array) ($product['variants'] ?? []) as $variant) {
        $value = $variant['storage'] ?? null;
        if (is_string($value) && $value !== '' && !in_array($value, $storage, true)) {
            $storage[] = $value;
        }
    }
    $colors = [];
    foreach ((array) ($product['colors'] ?? []) as $color) {
        $name = is_array($color) ? ($color['name'] ?? null) : null;
        if (is_string($name) && $name !== '' && !in_array($name, $colors, true)) {
            $colors[] = $name;
        }
    }
    $parts = [];
    if ($storage !== []) {
        $parts[] = implode(', ', $storage);
    }
    if ($colors !== []) {
        $parts[] = 'colores: ' . implode(', ', $colors);
    }
    return $parts === [] ? '' : ': ' . implode(' · ', $parts);
}

// ---------------------------------------------------------------------------
// SEO: descripciones y datos estructurados
// ---------------------------------------------------------------------------

/**
 * Nada del producto se puede comprar hoy: ninguna combinación de color y variante disponible
 * (la hoja agota por variante y por color; el 'available' del producto solo lo retira entero).
 */
function product_all_sold_out(array $product): bool
{
    $card = product_presenter()->card($product, 'tips');
    return $card === null || $card['all_sold_out'];
}

/** Recorta a ~$max caracteres sin cortar palabras (meta description). */
function seo_clip(string $text, int $max = 160): string
{
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    if (mb_strlen($text) <= $max) {
        return $text;
    }
    $cut = mb_substr($text, 0, $max - 1);
    $space = mb_strrpos($cut, ' ');
    return rtrim($space !== false ? mb_substr($cut, 0, $space) : $cut, ' ,.;:') . '…';
}

/**
 * Precios de las variantes disponibles (o de todas, si está agotado): en línea (price_gateway,
 * el de la ficha, el schema y el feed) o de contado con $key = 'price_cash'.
 */
function product_online_prices(array $product, string $key = 'price_gateway'): array
{
    $all = [];
    $available = [];
    foreach ((array) ($product['variants'] ?? []) as $variant) {
        $price = (int) ($variant[$key] ?? 0);
        if ($price <= 0) {
            continue;
        }
        $all[] = $price;
        if (!empty($product['available']) && !empty($variant['available'])) {
            $available[] = $price;
        }
    }
    return $available !== [] ? $available : $all;
}

/**
 * "desde $5.400.000" (varios precios), "por $5.400.000" (uno) o "" (sin precio). Por defecto el
 * precio en línea; con $key = 'price_cash', el de contado (el de las tarjetas y los tokens {precio} de /tips).
 */
function product_price_phrase(array $product, string $key = 'price_gateway'): string
{
    $prices = product_online_prices($product, $key);
    if ($prices === []) {
        return '';
    }
    return (count(array_unique($prices)) > 1 ? 'desde ' : 'por ') . format_price(min($prices));
}

/**
 * Envío gratis para todos estos productos: el precio más bajo de cada uno, de contado y en línea,
 * llega a free_shipping_min (misma regla que shipping_info). Lista vacía o sin precios = no.
 */
function products_ship_free(array $products): bool
{
    foreach ($products as $product) {
        $cash = product_online_prices($product, 'price_cash');
        $gateway = product_online_prices($product);
        if ($cash === [] || $gateway === [] || !shipping_info(min($cash), min($gateway))['free']) {
            return false;
        }
    }
    return $products !== [];
}

/** Cierre de la meta de la ficha: "Garantía de 1 año y envío gratis." (o "… y envío a toda Colombia." bajo el umbral). */
function product_seo_closing(array $product): string
{
    return 'Garantía de ' . warranty_label(warranty_months_for((string) $product['category']))
        . ' y envío ' . (products_ship_free([$product]) ? 'gratis.' : 'a toda Colombia.');
}

/**
 * "Compra iPhone 18 Pro Max original en Colombia desde $5.400.000. Garantía de 1 año y envío gratis."
 * (o seo_description propia, con {precio}). El cierre de garantía y envío lo agrega siempre el código.
 */
function product_seo_description(array $product): string
{
    $closing = product_seo_closing($product);
    $custom = $product['seo_description'] ?? null;
    if (is_string($custom) && $custom !== '') {
        $text = str_replace('{precio}', product_price_phrase($product), $custom);
        $text = preg_replace(['/\s+/u', '/\s+([.,;:])/u'], [' ', '$1'], $text) ?? $text;
        return seo_clip(trim($text) . ' ' . $closing);
    }
    $phrase = product_price_phrase($product);
    $text = 'Compra ' . $product['name'] . ' original en Colombia' . ($phrase !== '' ? ' ' . $phrase : '') . '. ' . $closing;
    $summary = ltrim(llms_product_summary($product), ': ');
    if ($summary !== '' && mb_strlen($text . ' ' . $summary) <= 160) {
        $text .= ' ' . mb_strtoupper(mb_substr($summary, 0, 1)) . mb_substr($summary, 1) . '.';
    }
    return seo_clip($text);
}

/**
 * Título SEO de la página de categoría (/iphone, /apple-watch…; sin la marca de la tienda), con la búsqueda principal.
 * Máximo 49 caracteres: con " | Taptop Mobile" cabe en 65. iPhone dice "envío gratis" solo si todos sus productos llegan al umbral.
 */
function category_seo_title(string $key): string
{
    if ($key === 'iphone' && products_ship_free(product_repository()->filter(category_data_keys('iphone'), null))) {
        return 'iPhone en Colombia: precios y envío gratis';
    }
    return [
        'iphone' => 'iPhone originales: precio en Colombia',
        'samsung' => 'Celulares Samsung gama alta: precio en Colombia',
        'mac' => 'Computadores Apple: precio de MacBook y Mac mini',
        'ipad' => 'iPad Pro, iPad Air e iPad: precio en Colombia',
        'relojes' => 'Reloj Apple Watch: precio en Colombia',
        'airpods' => 'AirPods originales: precio en Colombia',
        'accesorios' => 'Apple Pencil y cargadores para iPhone',
    ][$key] ?? category_label($key) . ' originales en Colombia';
}

/** Título de la ficha: seo_title o "{nombre} precio en Colombia", más " | Taptop Mobile" si cabe en 65. */
function product_seo_title(array $product): string
{
    $custom = $product['seo_title'] ?? null;
    $title = is_string($custom) && $custom !== '' ? $custom : $product['name'] . ' precio en Colombia';
    $full = $title . ' | ' . config('business_name');
    return mb_strlen($full) <= 65 ? $full : $title;
}

/** BreadcrumbList a partir de [[nombre, ruta], …]. */
function breadcrumb_jsonld(array $items): array
{
    $list = [];
    foreach (array_values($items) as $i => [$name, $path]) {
        $list[] = ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $name, 'item' => absolute_url($path)];
    }
    return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $list];
}

/**
 * Galería de colores (bloque 'colores' de /tips y guías): cada color del producto que tiene foto, en el orden
 * del catálogo, con alt "iPhone 17 en lavanda" y enlace a la ficha con ese color elegido.
 * @return list<array{name: string, alt: string, href: string, image: string, hex: string}>
 */
function product_color_gallery(array $product): array
{
    $items = [];
    foreach ((array) ($product['colors'] ?? []) as $color) {
        $image = $color['image'] ?? null;
        if (!is_string($image) || $image === '') {
            continue;
        }
        $name = (string) $color['name'];
        $items[] = [
            'name' => $name,
            'alt' => $product['name'] . ' en ' . mb_strtolower(mb_substr($name, 0, 1)) . mb_substr($name, 1),
            'href' => '/productos/' . $product['slug'] . '?color=' . color_slug($name),
            'image' => $image,
            'hex' => (string) ($color['hex'] ?? ''),
        ];
    }
    return $items;
}

/** Foto principal (URL absoluta) del primer producto del artículo que tiene foto, o null si no muestra productos. */
function tip_image(array $tip): ?string
{
    $photo = tip_photos($tip)[0] ?? null;
    return $photo !== null ? absolute_url($photo) : null;
}

/** Article de un tip: autor y editor = la tienda; image solo si el artículo muestra productos. */
function tip_jsonld(array $tip): array
{
    $organization = ['@type' => 'Organization', 'name' => (string) config('business_name'), 'url' => absolute_url('/')];
    $data = [
        '@context' => 'https://schema.org',
        '@type' => 'Article',
        'headline' => (string) $tip['title'],
        'description' => (string) $tip['description'],
        'datePublished' => (string) $tip['published'],
        'dateModified' => (string) $tip['updated'],
        'inLanguage' => 'es-CO',
        'mainEntityOfPage' => absolute_url('/tips/' . $tip['slug']),
        'author' => $organization,
        'publisher' => $organization + ['logo' => ['@type' => 'ImageObject', 'url' => absolute_url(asset('images/brand/logo-mark-512.png'))]],
    ];
    $image = tip_image($tip);
    if ($image !== null) {
        $data['image'] = $image;
    }
    return $data;
}

/** FAQPage a partir de [['q', 'a'], …] (tokens resueltos, texto plano), o null si no hay preguntas. */
function faq_jsonld(array $faq): ?array
{
    $items = [];
    foreach ($faq as $item) {
        $items[] = [
            '@type' => 'Question',
            'name' => tip_plain((string) $item['q']),
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => tip_plain((string) $item['a'])],
        ];
    }
    return $items === [] ? null : ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $items];
}

/**
 * Schema de la ficha. En la URL base (la canónica), un ProductGroup con cada variante (Product + Offer con el mismo
 * id, precio en línea y enlace que el feed): Google no admite AggregateOffer para variantes y sus resultados de
 * comerciante piden un Offer. Con ?config= y ?color= (los enlaces del feed) publica el Product de esa variante:
 * Merchant lee la página con sus actualizaciones automáticas y, si el schema dice otro precio o stock, pisa el feed.
 * Con una sola variante, Product + Offer.
 */
function product_jsonld(array $product, array $detail, string $description): array
{
    $images = [];
    foreach ((array) ($product['colors'] ?? []) as $color) {
        if (!empty($color['image'])) {
            $images[] = absolute_url((string) $color['image']);
        }
    }
    if ($images === [] && !empty($detail['media']['image'])) {
        $images[] = absolute_url((string) $detail['media']['image']);
    }
    $base = [
        'name' => (string) $product['name'],
        'description' => $description,
        'brand' => ['@type' => 'Brand', 'name' => brand_label((string) $product['brand'])],
        'category' => category_label(nav_category_for((string) $product['category'])),
        'url' => absolute_url('/productos/' . $product['slug']),
    ];
    // Genéricos: sin marca en el schema (no tienen una que declarar).
    if (!brand_is_original((string) $product['brand'])) {
        unset($base['brand']);
    }
    if ($images !== []) {
        $base['image'] = array_values(array_unique($images));
    }
    $offers = product_offer_entries($product, $detail);
    // Como el feed: sin las variantes que no tienen foto (Google exige imagen), salvo que ninguna la tenga.
    $withImage = array_values(array_filter($offers, static fn (array $offer): bool => $offer['image'] !== null));
    if ($withImage !== []) {
        $offers = $withImage;
    }
    $selected = selected_feed_entry($product, $detail) ?? (count($offers) === 1 ? $offers[0] : null);
    if ($selected !== null) {
        $data = ['@context' => 'https://schema.org', '@type' => 'Product'] + $base + ['sku' => $selected['id']]
            + gtin_jsonld($selected['gtin']) + variant_google_attrs($selected['color'], $selected['variant']);
        if (count($offers) > 1) {
            $data['inProductGroupWithID'] = (string) $product['slug'];
        }
        return $data + ['offers' => offer_jsonld($selected)];
    }
    if ($offers === []) {
        return ['@context' => 'https://schema.org', '@type' => 'Product'] + $base;
    }
    $variants = [];
    $axes = ['color' => [], 'size' => [], 'material' => []];
    foreach ($offers as $offer) {
        $attrs = variant_google_attrs($offer['color'], $offer['variant']);
        foreach ($attrs as $axis => $value) {
            $axes[$axis][$value] = true;
        }
        $variant = ['@type' => 'Product', 'name' => product_variant_label($product, $offer['color'], $offer['variant']), 'sku' => $offer['id']]
            + gtin_jsonld($offer['gtin']);
        if ($offer['image'] !== null) {
            $variant['image'] = absolute_url((string) $offer['image']);
        }
        $variants[] = $variant + $attrs + ['offers' => offer_jsonld($offer)];
    }
    $group = ['@context' => 'https://schema.org', '@type' => 'ProductGroup'] + $base + ['productGroupID' => (string) $product['slug']];
    $varies = array_keys(array_filter($axes, static fn (array $values): bool => count($values) > 1));
    if ($varies !== []) {
        $group['variesBy'] = array_map(static fn (string $axis): string => 'https://schema.org/' . $axis, $varies);
    }
    return $group + ['hasVariant' => $variants];
}

/** GTIN en el schema con la propiedad de su largo (gtin12 para UPC, gtin13 para EAN…): Google pide la más específica. */
function gtin_jsonld(?string $gtin): array
{
    return $gtin === null ? [] : ['gtin' . strlen($gtin) => $gtin];
}

/** Offer de una variante (de product_offer_entries): precio en línea, el envío a ese precio y las devoluciones. */
function offer_jsonld(array $offer): array
{
    return [
        '@type' => 'Offer',
        'sku' => $offer['id'],
        'url' => $offer['url'],
        'priceCurrency' => 'COP',
        'price' => $offer['gw'],
        'availability' => $offer['available'] ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
        'itemCondition' => 'https://schema.org/NewCondition',
        'seller' => ['@type' => 'Organization', 'name' => (string) config('business_name')],
        'shippingDetails' => offer_shipping_jsonld(shipping_cost_for($offer['gw'])),
        'hasMerchantReturnPolicy' => merchant_return_policy_jsonld(),
    ];
}

/** Envío a Colombia (OfferShippingDetails): la tarifa dada y los días hábiles de delivery_days, igual que el feed. */
function offer_shipping_jsonld(int $rate): array
{
    [$daysMin, $daysMax] = array_map('intval', (array) config('delivery_days', [2, 5]));
    return [
        '@type' => 'OfferShippingDetails',
        'shippingRate' => ['@type' => 'MonetaryAmount', 'value' => $rate, 'currency' => 'COP'],
        'shippingDestination' => ['@type' => 'DefinedRegion', 'addressCountry' => 'CO'],
        'deliveryTime' => [
            '@type' => 'ShippingDeliveryTime',
            'handlingTime' => ['@type' => 'QuantitativeValue', 'minValue' => 0, 'maxValue' => 0, 'unitCode' => 'DAY'],
            'transitTime' => ['@type' => 'QuantitativeValue', 'minValue' => $daysMin, 'maxValue' => $daysMax, 'unitCode' => 'DAY'],
            'businessDays' => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => array_map(static fn (string $d): string => 'https://schema.org/' . $d, ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday']),
            ],
        ],
    ];
}

/**
 * La variante que piden ?config= (SKU) y ?color= en la URL, con el mismo id que en el feed;
 * null si la URL no trae una variante completa y válida.
 */
function selected_feed_entry(array $product, array $detail): ?array
{
    $sku = is_string($_GET['config'] ?? null) ? $_GET['config'] : '';
    if ($sku === '') {
        return null;
    }
    $colorParam = is_string($_GET['color'] ?? null) ? $_GET['color'] : '';
    foreach (product_offer_entries($product, $detail) as $entry) {
        $color = $entry['color'];
        if ($entry['sku'] === $sku && ($color === null ? $colorParam === '' : color_slug($color) === $colorParam)) {
            return $entry;
        }
    }
    return null;
}

/**
 * Retracto del art. 47 Ley 1480: días desde la entrega; devolución por envío que paga el cliente
 * (ReturnFeesCustomerResponsibility, sin monto). Enlaza la página de garantía, cambios y reembolsos.
 */
function merchant_return_policy_jsonld(): array
{
    return [
        '@type' => 'MerchantReturnPolicy',
        'applicableCountry' => 'CO',
        'returnPolicyCountry' => 'CO',
        'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
        'merchantReturnDays' => (int) config('retracto_days', 5),
        'returnMethod' => 'https://schema.org/ReturnByMail',
        'returnFees' => 'https://schema.org/ReturnFeesCustomerResponsibility',
        'merchantReturnLink' => absolute_url('/garantia#retracto'),
    ];
}

// ---------------------------------------------------------------------------
// Apoyo
// ---------------------------------------------------------------------------

function request_query(string $key): ?string
{
    $value = $_GET[$key] ?? null;
    if (!is_string($value)) {
        return null;
    }
    $value = strtolower(trim($value));
    return preg_match('/^[a-z0-9-]{1,40}$/', $value) === 1 ? $value : null;
}

/** Categorías que aparecen en el menú (las de 'nav' => false se agrupan en otra). */
function nav_category_keys(): array
{
    $keys = [];
    foreach ((array) config('categories', []) as $key => $category) {
        if (($category['nav'] ?? true) !== false) {
            $keys[] = (string) $key;
        }
    }
    return $keys;
}

/** Categorías de datos que agrupa una categoría del menú (Accesorios incluye Adaptadores). */
function category_data_keys(string $navKey): array
{
    return (array) (config('categories.' . $navKey . '.includes') ?? [$navKey]);
}

function nav_category_for(string $dataCategory): string
{
    foreach (nav_category_keys() as $key) {
        if (in_array($dataCategory, category_data_keys($key), true)) {
            return $key;
        }
    }
    return $dataCategory;
}

/** Enlaces del filtro de categorías con su conteo. */
function category_nav(?string $current, ?string $brand): array
{
    $repository = product_repository();
    $items = [[
        'key' => null,
        'label' => 'Todos',
        'href' => url('/productos', ['marca' => $brand]),
        'count' => count($repository->filter([], $brand)),
        'current' => $current === null,
    ]];
    foreach (nav_category_keys() as $key) {
        $items[] = [
            'key' => $key,
            'label' => category_label($key),
            'href' => category_url($key, $brand),
            'count' => count($repository->filter(category_data_keys($key), $brand)),
            'current' => $current === $key,
        ];
    }
    return $items;
}

/**
 * Slides del hero desde hero-slides.json, validados. Un slide inválido se omite y queda
 * en el log; si no queda ninguno, el hero muestra solo la marca.
 * @return array{autoplay_ms: int, slides: list<array>}
 */
function load_hero_slides(): array
{
    $fallback = [
        'id' => 'marca',
        'type' => 'model',
        'tab' => 'Taptop',
        'title' => (string) config('business_name'),
        'subtitle' => 'Apple y Samsung originales. Envío a toda Colombia.',
        'cta' => ['label' => 'Ver productos', 'href' => '/productos'],
        'duration_ms' => 6000,
    ];
    $data = load_json_file(APP_PATH . '/data/hero-slides.json');
    $autoplay = (int) ($data['autoplay_ms'] ?? 3000);
    $autoplay = max(2000, min(15000, $autoplay));
    $slides = [];
    foreach ((array) ($data['slides'] ?? []) as $i => $slide) {
        $problem = hero_slide_problem($slide);
        if ($problem !== null) {
            app_log('warning', sprintf('Slide #%d del hero omitido: %s', $i + 1, $problem));
            continue;
        }
        $slide['duration_ms'] = max(2000, min(20000, (int) ($slide['duration_ms'] ?? $autoplay)));
        $slide['image'] ??= null;
        $slide['placeholder'] ??= null;
        $slides[] = $slide;
    }
    return ['autoplay_ms' => $autoplay, 'slides' => $slides !== [] ? $slides : [$fallback]];
}

function hero_image_src_ok(mixed $image): bool
{
    return is_array($image) && is_string($image['src'] ?? null)
        && preg_match('#^/assets/images/hero/[A-Za-z0-9._-]+\.(webp|avif|jpe?g|png)$#', $image['src']) === 1;
}

function hero_slide_problem(mixed $slide): ?string
{
    if (!is_array($slide)) {
        return 'no es un objeto';
    }
    foreach (['id', 'type', 'tab', 'title', 'subtitle'] as $field) {
        if (!is_string($slide[$field] ?? null) || trim($slide[$field]) === '') {
            return "falta {$field}";
        }
    }
    if (preg_match('/^[a-z0-9-]{1,40}$/', $slide['id']) !== 1) {
        return 'id inválido';
    }
    if (!in_array($slide['type'], ['model', 'image'], true)) {
        return 'type debe ser model o image';
    }
    if (mb_strlen($slide['tab']) > 12 || mb_strlen($slide['title']) > 60 || mb_strlen($slide['subtitle']) > 140) {
        return 'textos demasiado largos (tab 12, title 60, subtitle 140)';
    }
    $cta = $slide['cta'] ?? null;
    if (!is_array($cta) || !is_string($cta['label'] ?? null) || !is_string($cta['href'] ?? null)
        || ($cta['href'] !== 'whatsapp' && preg_match('#^/[a-z0-9/_-]*$#', $cta['href']) !== 1)) {
        return 'cta inválido (href debe ser una ruta interna o "whatsapp")';
    }
    $image = $slide['image'] ?? null;
    if ($image !== null) {
        if (!hero_image_src_ok($image)) {
            return 'image debe ser {"src": "/assets/images/hero/archivo.webp", "width", "height"}';
        }
        if (!in_array($image['fit'] ?? 'cover', ['cover', 'cutout'], true)) {
            return 'image.fit debe ser "cover" (foto de fondo completo) o "cutout" (equipo recortado flotando)';
        }
        if (isset($image['mobile']) && !hero_image_src_ok($image['mobile'])) {
            return 'image.mobile debe ser {"src": "/assets/images/hero/archivo-movil.webp", "width", "height"}';
        }
    }
    $placeholder = $slide['placeholder'] ?? null;
    if ($placeholder !== null) {
        $colors = $placeholder['colors'] ?? null;
        if (!is_array($colors) || $colors === [] || count($colors) > 4) {
            return 'placeholder.colors debe tener de 1 a 4 colores';
        }
        foreach ($colors as $hex) {
            if (!is_string($hex) || preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) !== 1) {
                return 'placeholder.colors con un hex inválido';
            }
        }
        // Opcional: una silueta por color (p. ej., iPad de frente y de espaldas).
        $kinds = $placeholder['kinds'] ?? null;
        if ($kinds !== null && (!is_array($kinds) || count($kinds) !== count($colors))) {
            return 'placeholder.kinds debe tener un tipo por color';
        }
        foreach ((array) $kinds as $kind) {
            if (!is_string($kind) || preg_match('/^[a-z0-9-]{1,20}$/', $kind) !== 1) {
                return 'placeholder.kinds con un tipo inválido';
            }
        }
    }
    return null;
}
