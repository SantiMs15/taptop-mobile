<?php
/**
 * Texto propio y preguntas frecuentes de cada producto (debajo de "Características" en /productos/<slug>).
 * Es opcional: cada guía es un archivo app/content/productos/<slug>.php (slug de products.json) que devuelve:
 *   ['slug' => 'iphone-17', 'updated' => 'AAAA-MM-DD', 'keywords' => [...],
 *    'blocks' => [['h2' => '…'], ['p' => '…'], ...],   // tipos de /tips salvo 'products'
 *    'faq' => [['q' => '…', 'a' => '…'], ...]]          // 3 o 4 preguntas
 * Sin 'related': la ficha ya muestra sus tips relacionados (tips_for_product).
 * Mismas reglas de texto que /tips: precios y datos técnicos solo con tokens ({precio:<slug>}, {spec:…});
 * nada que dependa del stock (colores, capacidades) escrito como disponible.
 * Un archivo inválido no se muestra (la ficha queda sin guía) y lo reportan selftest y preflight.
 */

declare(strict_types=1);

require_once __DIR__ . '/tips.php';

const PRODUCT_GUIDE_KEYS = ['slug', 'updated', 'keywords', 'blocks', 'faq'];

function product_guide_dir(): string
{
    return (string) config('product_guides_dir', APP_PATH . '/content/productos');
}

/** @return list<string> errores; vacía = guía válida */
function product_guide_validate(mixed $raw, string $expectedSlug): array
{
    if (!is_array($raw)) {
        return ['La guía debe devolver un array.'];
    }
    $errors = [];
    if (product_repository()->findBySlug($expectedSlug) === null) {
        $errors[] = "producto inexistente: {$expectedSlug} (el archivo debe llamarse como un slug de products.json).";
    }
    if (($raw['slug'] ?? null) !== $expectedSlug) {
        $errors[] = "slug: debe ser '{$expectedSlug}', igual al nombre del archivo.";
    }
    foreach (array_diff(array_keys($raw), PRODUCT_GUIDE_KEYS) as $unknown) {
        $errors[] = "clave no admitida: {$unknown}.";
    }
    if (!tip_is_date($raw['updated'] ?? null)) {
        $errors[] = 'updated: obligatorio, formato AAAA-MM-DD.';
    }
    if (!is_array($raw['keywords'] ?? null) || $raw['keywords'] === []) {
        $errors[] = 'keywords: obligatorio, lista de búsquedas.';
    }
    $faq = $raw['faq'] ?? null;
    if (!is_array($faq) || count($faq) < 3 || count($faq) > 4) {
        $errors[] = 'faq: obligatorio, de 3 a 4 preguntas.';
    }
    foreach (is_array($raw['blocks'] ?? null) ? $raw['blocks'] : [] as $i => $block) {
        if (is_array($block) && array_key_exists('products', $block)) {
            $errors[] = 'bloque ' . ((int) $i + 1) . ": 'products' no se admite (la guía va dentro de la ficha).";
        }
    }
    return array_merge($errors, content_validate_body($raw));
}

/**
 * Carga y valida los archivos de la carpeta, con caché por carpeta (como tip_all).
 * @return array<string, array{content: ?array, errors: list<string>}> por nombre de archivo (sin .php)
 */
function product_guide_all(): array
{
    static $cache = [];
    $dir = product_guide_dir();
    if (!isset($cache[$dir])) {
        $result = [];
        $files = glob($dir . '/*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file, '.php');
            $raw = require $file;
            $errors = product_guide_validate($raw, $name);
            $result[$name] = ['content' => $errors === [] ? $raw : null, 'errors' => $errors];
        }
        $cache[$dir] = $result;
    }
    return $cache[$dir];
}

/** Guía válida del producto, o null si no tiene archivo o el archivo es inválido. */
function product_guide(string $slug): ?array
{
    if (preg_match(TIP_SLUG_PATTERN, $slug) !== 1) {
        return null;
    }
    return product_guide_all()[$slug]['content'] ?? null;
}

/** @return array<string, list<string>> errores por archivo; solo los archivos inválidos */
function product_guide_errors(): array
{
    $errors = [];
    foreach (product_guide_all() as $name => $entry) {
        if ($entry['errors'] !== []) {
            $errors[$name] = $entry['errors'];
        }
    }
    return $errors;
}
