<?php
/**
 * Artículos de /tips. Cada artículo es un archivo app/content/tips/<slug>.php que devuelve un array.
 * Los precios (de contado, como en las tarjetas) y datos técnicos de productos a la venta se escriben como tokens en vivo, nunca a mano:
 *   {precio:<slug>}  {precio:<slug>:<sku>}  {spec:<slug>:<título>}  {producto:<slug>}
 * Enlace a una categoría del menú: {categoria:<clave>} o {categoria:<clave>:<texto>}.
 * Galería con la foto de cada color de un producto del catálogo: bloque ['colores' => '<slug>'].
 * Meta description con precio en vivo: 'seo_description' (opcional, solo admite {precio:…}); si algún
 * precio no está disponible, la meta vuelve a 'description', que siempre es texto plano.
 */

declare(strict_types=1);

const TIP_SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';
const TIP_PRICE_PATTERN = '/\$\s?\d{1,3}(\.\d{3})+/u';
const TIP_TOKEN_PATTERN = '/\{(precio|spec|producto|categoria):([^{}]+)\}/u';
/** El precio más largo que puede imprimir un {precio:…}: con él se mide si seo_description cabe en 160. */
const TIP_PRICE_LONGEST = 'desde $99.999.999';

function tip_dir(): string
{
    return (string) config('tips_dir', APP_PATH . '/content/tips');
}

/** Todos los textos que el artículo (o la guía de categoría: h1) imprime, para revisar precios escritos a mano y tokens. */
function tip_texts(array $tip): array
{
    $texts = [];
    foreach (['title', 'seo_title', 'description', 'seo_description', 'excerpt', 'h1'] as $key) {
        if (is_string($tip[$key] ?? null)) {
            $texts[] = $tip[$key];
        }
    }
    foreach ((array) ($tip['faq'] ?? []) as $item) {
        foreach (['q', 'a'] as $key) {
            if (is_array($item) && is_string($item[$key] ?? null)) {
                $texts[] = $item[$key];
            }
        }
    }
    foreach ((array) ($tip['blocks'] ?? []) as $block) {
        if (!is_array($block)) {
            continue;
        }
        foreach ($block as $type => $value) {
            if (is_string($value)) {
                $texts[] = $value;
            } elseif (is_array($value) && in_array($type, ['ul', 'ol'], true)) {
                foreach ($value as $item) {
                    if (is_string($item)) {
                        $texts[] = $item;
                    }
                }
            } elseif (is_array($value) && $type === 'dl') {
                foreach ($value as $term => $definition) {
                    $texts[] = (string) $term;
                    if (is_string($definition)) {
                        $texts[] = $definition;
                    }
                }
            }
        }
    }
    return $texts;
}

/** Slugs de productos que el artículo muestra (campo `products` y bloques `products`). */
function tip_product_slugs(array $tip): array
{
    $slugs = [];
    foreach ((array) ($tip['products'] ?? []) as $slug) {
        if (is_string($slug)) {
            $slugs[] = $slug;
        }
    }
    foreach ((array) ($tip['blocks'] ?? []) as $block) {
        if (is_array($block) && is_array($block['products'] ?? null)) {
            foreach ($block['products'] as $slug) {
                if (is_string($slug)) {
                    $slugs[] = $slug;
                }
            }
        }
        if (is_array($block) && is_string($block['colores'] ?? null)) {
            $slugs[] = $block['colores'];
        }
    }
    return array_values(array_unique($slugs));
}

function tip_is_date(mixed $value): bool
{
    if (!is_string($value)) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}

/**
 * Validación del cuerpo compartida por /tips y las guías de categoría: listas `keywords` y `related`,
 * `faq`, `products`, bloques (h2, p, ul, ol, dl y products), productos citados, tokens y precios
 * escritos a mano. Lo propio de cada tipo de contenido (encabezados, fechas, límites) lo revisa quien llama.
 * @return list<string> errores; vacía = cuerpo válido
 */
function content_validate_body(array $raw): array
{
    $errors = [];
    foreach (['keywords', 'related'] as $key) {
        if (array_key_exists($key, $raw)) {
            $list = $raw[$key];
            if (!is_array($list) || !array_is_list($list) || array_filter($list, static fn ($v): bool => !is_string($v) || $v === '') !== []) {
                $errors[] = "{$key}: debe ser una lista de textos.";
            }
        }
    }
    if (array_key_exists('faq', $raw)) {
        $faq = $raw['faq'];
        $ok = is_array($faq) && array_is_list($faq);
        foreach ($ok ? $faq : [] as $item) {
            $ok = $ok && is_array($item) && is_string($item['q'] ?? null) && $item['q'] !== '' && is_string($item['a'] ?? null) && $item['a'] !== '';
        }
        if (!$ok) {
            $errors[] = 'faq: debe ser una lista de {q, a} con texto.';
        }
    }
    if (array_key_exists('products', $raw) && (!is_array($raw['products']) || !array_is_list($raw['products']))) {
        $errors[] = 'products: debe ser una lista de slugs.';
    }

    $blocks = $raw['blocks'] ?? null;
    if (!is_array($blocks) || !array_is_list($blocks) || $blocks === []) {
        $errors[] = 'blocks: obligatorio, lista no vacía.';
    } else {
        foreach ($blocks as $i => $block) {
            $n = $i + 1;
            if (!is_array($block) || count($block) !== 1) {
                $errors[] = "bloque {$n}: debe tener una sola clave (h2, p, ul, ol, dl, products o colores).";
                continue;
            }
            $type = (string) array_key_first($block);
            $value = $block[$type];
            $valid = match ($type) {
                'h2', 'p' => is_string($value) && trim($value) !== '',
                'colores' => is_string($value) && preg_match(TIP_SLUG_PATTERN, $value) === 1,
                'ul', 'ol', 'products' => is_array($value) && array_is_list($value) && $value !== []
                    && array_filter($value, static fn ($v): bool => !is_string($v) || $v === '') === [],
                'dl' => is_array($value) && $value !== [] && !array_is_list($value)
                    && array_filter($value, static fn ($v): bool => !is_string($v) || $v === '') === [],
                default => false,
            };
            if (!$valid) {
                $errors[] = "bloque {$n}: '{$type}' no es válido.";
            }
        }
    }
    if ($errors !== []) {
        return $errors;
    }

    $repository = product_repository();
    foreach (tip_product_slugs($raw) as $productSlug) {
        if ($repository->findBySlug($productSlug) === null) {
            $errors[] = "producto inexistente: {$productSlug}";
        }
    }
    foreach ($blocks as $block) {
        $galleryProduct = isset($block['colores']) ? $repository->findBySlug($block['colores']) : null;
        if ($galleryProduct !== null && product_color_gallery($galleryProduct) === []) {
            $errors[] = "colores: {$block['colores']} no tiene fotos por color.";
        }
    }
    foreach (tip_texts($raw) as $text) {
        if (preg_match(TIP_PRICE_PATTERN, $text) === 1) {
            $errors[] = 'precio escrito a mano (usa {precio:<slug>}): ' . mb_substr($text, 0, 60);
        }
        if (substr_count($text, '{categoria:') !== preg_match_all('/\{categoria:[^{}]+\}/u', $text)) {
            $errors[] = 'token {categoria:...} mal formado: ' . mb_substr($text, 0, 60);
        }
        if (preg_match_all(TIP_TOKEN_PATTERN, $text, $matches, PREG_SET_ORDER) > 0) {
            foreach ($matches as $m) {
                if ($m[1] === 'categoria') {
                    $catParts = explode(':', $m[2], 2);
                    if (!in_array($catParts[0], nav_category_keys(), true)) {
                        $errors[] = "token {$m[0]}: categoría inexistente.";
                    } elseif (isset($catParts[1]) && (trim($catParts[1]) === '' || str_contains($catParts[1], ':'))) {
                        $errors[] = "token {$m[0]}: el texto no puede estar vacío ni llevar ':'.";
                    }
                    continue;
                }
                $parts = explode(':', $m[2], 3);
                $product = $repository->findBySlug($parts[0]);
                if ($product === null) {
                    $errors[] = "token {$m[0]}: producto inexistente.";
                    continue;
                }
                if ($m[1] === 'precio' && isset($parts[1])) {
                    $skus = array_column($product['variants'], 'sku');
                    if (!in_array($parts[1], $skus, true)) {
                        $errors[] = "token {$m[0]}: SKU inexistente.";
                    }
                }
                if ($m[1] === 'spec' && ($product['specs_status'] ?? '') !== 'pendiente' && ($product['specs'] ?? []) !== []) {
                    $titles = array_column($product['specs'], 'title');
                    if (!isset($parts[1]) || !in_array($parts[1], $titles, true)) {
                        $errors[] = "token {$m[0]}: título de spec inexistente en {$parts[0]}.";
                    }
                }
            }
        }
    }
    foreach ((array) ($raw['related'] ?? []) as $related) {
        if (preg_match(TIP_SLUG_PATTERN, (string) $related) !== 1) {
            $errors[] = "related: slug inválido ({$related}).";
        }
    }
    return $errors;
}

/** @return list<string> errores; vacía = artículo válido */
function tip_validate(mixed $raw): array
{
    if (!is_array($raw)) {
        return ['El artículo debe devolver un array.'];
    }
    $errors = [];

    $slug = $raw['slug'] ?? null;
    if (!is_string($slug) || preg_match(TIP_SLUG_PATTERN, $slug) !== 1) {
        $errors[] = 'slug: obligatorio, en minúsculas, números y guiones.';
    }
    foreach (['title' => null, 'seo_title' => 60, 'description' => 160, 'excerpt' => 200] as $key => $max) {
        $value = $raw[$key] ?? null;
        if (!is_string($value) || trim($value) === '') {
            $errors[] = "{$key}: obligatorio.";
        } elseif ($max !== null && mb_strlen($value) > $max) {
            $errors[] = "{$key}: máximo {$max} caracteres (tiene " . mb_strlen($value) . ').';
        }
    }
    foreach (['published', 'updated'] as $key) {
        if (!tip_is_date($raw[$key] ?? null)) {
            $errors[] = "{$key}: obligatorio, formato AAAA-MM-DD.";
        }
    }
    if (array_key_exists('seo_description', $raw)) {
        $seoDescription = $raw['seo_description'];
        if (!is_string($seoDescription) || trim($seoDescription) === '') {
            $errors[] = 'seo_description: si va, debe ser un texto no vacío.';
        } else {
            // Se mide con el precio más largo posible: la meta nunca pasa de 160 aunque el precio suba.
            // Callback y no preg_replace: en el reemplazo "$99" sería una referencia a un grupo.
            $longest = mb_strlen((string) preg_replace_callback(TIP_TOKEN_PATTERN, static fn (): string => TIP_PRICE_LONGEST, $seoDescription));
            if ($longest > 160) {
                $errors[] = "seo_description: máximo 160 caracteres con el precio más largo (tiene {$longest}).";
            }
        }
    }
    $headOk = $errors === [];
    $errors = array_merge($errors, content_validate_body($raw));
    if (!$headOk) {
        return $errors;
    }
    foreach (['title', 'seo_title', 'description', 'excerpt'] as $plainKey) {
        if (preg_match(TIP_TOKEN_PATTERN, $raw[$plainKey]) === 1) {
            $errors[] = "{$plainKey}: no admite tokens (se imprime como texto plano).";
        }
    }
    if (isset($raw['seo_description']) && preg_match_all(TIP_TOKEN_PATTERN, $raw['seo_description'], $seoTokens) > 0
        && array_diff($seoTokens[1], ['precio']) !== []) {
        $errors[] = 'seo_description: solo admite {precio:…} (la meta es texto plano).';
    }
    return $errors;
}

/**
 * Carga los archivos de la carpeta de artículos.
 * @return array<string, array{tip: ?array, errors: list<string>}> por nombre de archivo (sin .php)
 */
function tip_load_all(): array
{
    $result = [];
    $files = glob(tip_dir() . '/*.php') ?: [];
    sort($files);
    foreach ($files as $file) {
        $name = basename($file, '.php');
        $raw = require $file;
        $errors = tip_validate($raw);
        if ($errors === [] && ($raw['slug'] ?? null) !== $name) {
            $errors[] = "el archivo debe llamarse {$raw['slug']}.php";
        }
        $result[$name] = ['tip' => $errors === [] ? $raw : null, 'errors' => $errors];
    }
    return $result;
}

/** @return list<array> artículos válidos, el más recientemente actualizado primero */
function tip_all(): array
{
    static $cache = [];
    $dir = tip_dir();
    if (!isset($cache[$dir])) {
        $tips = [];
        foreach (tip_load_all() as $entry) {
            if ($entry['tip'] !== null) {
                $tips[] = $entry['tip'];
            }
        }
        usort($tips, static fn (array $a, array $b): int => [$b['updated'], $b['published'], $a['slug']] <=> [$a['updated'], $a['published'], $b['slug']]);
        $cache[$dir] = $tips;
    }
    return $cache[$dir];
}

function tip_find(string $slug): ?array
{
    if (preg_match(TIP_SLUG_PATTERN, $slug) !== 1) {
        return null;
    }
    foreach (tip_all() as $tip) {
        if ($tip['slug'] === $slug) {
            return $tip;
        }
    }
    return null;
}

/** Texto seguro para HTML: escapa y reemplaza los tokens por datos en vivo del catálogo. */
function tip_inline(string $text): string
{
    return (string) preg_replace_callback(TIP_TOKEN_PATTERN, static function (array $m): string {
        if ($m[1] === 'categoria') {
            [$key, $label] = array_pad(explode(':', html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 2), 2, '');
            $label = $label !== '' ? $label : category_label($key);
            if (!in_array($key, nav_category_keys(), true)) {
                return e($label);
            }
            return '<a href="' . e(category_url($key)) . '">' . e($label) . '</a>';
        }
        $parts = explode(':', html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), 3);
        $slug = $parts[0];
        $product = preg_match(TIP_SLUG_PATTERN, $slug) === 1 ? product_repository()->findBySlug($slug) : null;
        $href = '/productos/' . e($slug);
        if ($product === null) {
            return $m[1] === 'spec' ? 'consulta la ficha del producto' : 'consulta el precio en la ficha del producto';
        }
        if ($m[1] === 'producto') {
            return '<a href="' . $href . '">' . e($product['name']) . '</a>';
        }
        if ($m[1] === 'precio') {
            $price = tip_price_text(implode(':', $parts));
            return $price !== null ? e($price) : 'consulta el precio en la <a href="' . $href . '">ficha</a>';
        }
        // spec
        $fallback = 'consulta la <a href="' . $href . '">ficha</a>';
        if (!isset($parts[1]) || $product['specs_status'] === 'pendiente') {
            return $fallback;
        }
        foreach ($product['specs'] as $spec) {
            if ($spec['title'] === $parts[1]) {
                return e($spec['detail']);
            }
        }
        return $fallback;
    }, e($text));
}

/**
 * Precio de contado de un token {precio:<slug>} o {precio:<slug>:<sku>} ("desde $4.400.000" o "$4.400.000"),
 * o null si el producto no existe, está retirado, esa variante está agotada o no tiene precio.
 * Con $forSale, también null si todo el producto está agotado: en el artículo se cita el último precio,
 * como la ficha, pero la meta de Google no debe prometer un precio de algo que hoy no se puede comprar.
 */
function tip_price_text(string $arg, bool $forSale = false): ?string
{
    $parts = explode(':', $arg, 3);
    $product = preg_match(TIP_SLUG_PATTERN, $parts[0]) === 1 ? product_repository()->findBySlug($parts[0]) : null;
    if ($product === null || !$product['available'] || ($forSale && product_all_sold_out($product))) {
        return null;
    }
    if (!isset($parts[1])) {
        $phrase = product_price_phrase($product, 'price_cash');
        return $phrase !== '' ? $phrase : null;
    }
    foreach ($product['variants'] as $variant) {
        if ($variant['sku'] === $parts[1]) {
            return $variant['available'] && (int) $variant['price_cash'] > 0 ? format_price((int) $variant['price_cash']) : null;
        }
    }
    return null;
}

/** Meta description del artículo: seo_description con el precio en vivo; si falta algún precio, la description plana. */
function tip_meta_description(array $tip): string
{
    $custom = $tip['seo_description'] ?? null;
    if (!is_string($custom) || trim($custom) === '') {
        return (string) $tip['description'];
    }
    $missing = false;
    $text = preg_replace_callback(TIP_TOKEN_PATTERN, static function (array $m) use (&$missing): string {
        $price = $m[1] === 'precio' ? tip_price_text($m[2], true) : null;
        $missing = $missing || $price === null;
        return (string) $price;
    }, $custom);
    return $missing || $text === null ? (string) $tip['description'] : $text;
}

/** Texto plano con los tokens resueltos (schema): sin etiquetas ni entidades HTML. */
function tip_plain(string $text): string
{
    return html_entity_decode(strip_tags(tip_inline($text)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** @return list<array> artículos (más recientes primero) que muestran el producto */
function tips_for_product(string $slug, int $max = 3): array
{
    $found = [];
    foreach (tip_all() as $tip) {
        if (in_array($slug, tip_product_slugs($tip), true)) {
            $found[] = $tip;
        }
    }
    return array_slice($found, 0, max(0, $max));
}

/** Foto principal (ruta del sitio) de cada producto del artículo que tiene foto, en el orden del artículo. */
function tip_photos(array $tip): array
{
    $photos = [];
    $presenter = product_presenter();
    foreach (tip_product_slugs($tip) as $slug) {
        $product = product_repository()->findBySlug($slug);
        // La tarjeta trae la misma foto principal que la ficha y cuesta mucho menos; la ficha solo
        // si la tarjeta se oculta (agotado con sold_out_display = 'hide').
        $view = $product !== null ? ($presenter->card($product, 'tips') ?? $presenter->detail($product)) : null;
        $image = $view['media']['image'] ?? null;
        if (is_string($image) && $image !== '') {
            $photos[] = $image;
        }
    }
    return array_values(array_unique($photos));
}

/** Minutos de lectura del cuerpo (bloques y preguntas frecuentes) a 200 palabras por minuto; mínimo 1. */
function tip_read_minutes(array $tip): int
{
    $words = 0;
    foreach (tip_texts(['blocks' => $tip['blocks'] ?? [], 'faq' => $tip['faq'] ?? []]) as $text) {
        $words += count(preg_split('/\s+/u', trim(tip_plain($text)), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
    return max(1, (int) ceil($words / 200));
}

/**
 * ¿El MP4 trae pista de audio? Busca la caja hdlr de tipo 'soun' en el índice (moov), que con
 * faststart va al principio del archivo; sin faststart va al final, así que se leen ambas puntas.
 */
function mp4_has_audio(string $file): bool
{
    $handle = @fopen($file, 'rb');
    if ($handle === false) {
        return false;
    }
    $chunk = 512 * 1024;
    $bytes = (string) fread($handle, $chunk);
    $size = (int) filesize($file);
    if ($size > $chunk) {
        fseek($handle, max($chunk, $size - $chunk));
        $bytes .= (string) fread($handle, $chunk);
    }
    fclose($handle);
    return preg_match('/hdlr.{8}soun/s', $bytes) === 1;
}

/**
 * Medio propio del tip para el Inicio, en formato vertical 9:16: un video assets/video/tips/<slug>.mp4
 * (portada opcional assets/images/tips/<slug>.webp) o una imagen assets/images/tips/<slug>.webp.
 * null si el tip no tiene. $root solo cambia en el selftest.
 * @return array{type: 'video'|'image', src: string, poster: ?string, audio: bool}|null
 */
function tip_media(string $slug, string $root = PUBLIC_PATH): ?array
{
    $image = is_file("{$root}/assets/images/tips/{$slug}.webp") ? asset("images/tips/{$slug}.webp") : null;
    $video = "{$root}/assets/video/tips/{$slug}.mp4";
    if (is_file($video)) {
        return ['type' => 'video', 'src' => asset("video/tips/{$slug}.mp4"), 'poster' => $image, 'audio' => mp4_has_audio($video)];
    }
    return $image !== null ? ['type' => 'image', 'src' => $image, 'poster' => null, 'audio' => false] : null;
}

/**
 * Acordeón del Inicio: 5 artículos con fecha, lectura y su medio 9:16. Primero los que tienen video o imagen
 * propios (el primero queda abierto y su video arranca solo), luego el resto; cada grupo, del más reciente.
 * Sin medio propio, la foto de uno de sus productos (si se puede, una que no use otro artículo de la lista).
 * Sin artículos, la sección se oculta sola.
 */
function home_tips(): array
{
    $withMedia = [];
    $withoutMedia = [];
    foreach (tip_all() as $tip) {
        $media = tip_media($tip['slug']);
        if ($media !== null) {
            $withMedia[] = [$tip, $media];
        } else {
            $withoutMedia[] = [$tip, null];
        }
    }
    $items = [];
    $used = [];
    foreach (array_slice(array_merge($withMedia, $withoutMedia), 0, 5) as [$tip, $media]) {
        if ($media === null) {
            $photos = tip_photos($tip);
            $photo = array_values(array_diff($photos, $used))[0] ?? $photos[0] ?? null;
            if ($photo !== null) {
                $used[] = $photo;
                $media = ['type' => 'product', 'src' => $photo, 'poster' => null, 'audio' => false];
            }
        }
        $items[] = [
            'title' => $tip['title'],
            'text' => $tip['excerpt'],
            'href' => '/tips/' . $tip['slug'],
            'updated' => $tip['updated'],
            'minutes' => tip_read_minutes($tip),
            'media' => $media,
        ];
    }
    return $items;
}
