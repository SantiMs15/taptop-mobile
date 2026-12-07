<?php
/**
 * Guía y preguntas frecuentes de cada categoría (debajo de la cuadrícula de /iphone, /samsung, …).
 * Cada guía es un archivo app/content/categorias/<clave>.php (clave de config 'categories') que devuelve:
 *   ['key' => 'iphone', 'h1' => '…', 'updated' => 'AAAA-MM-DD', 'keywords' => [...],
 *    'blocks' => [['h2' => '…'], ['p' => '…'], ...],   // tipos de /tips salvo 'products'
 *    'faq' => [['q' => '…', 'a' => '…'], ...],         // 3 o 4 preguntas
 *    'related' => ['slug-de-tip', ...]]                 // opcional, tips existentes
 * Mismas reglas de texto que /tips: precios y datos técnicos solo con tokens ({precio:<slug>}, {spec:…}).
 * Un archivo inválido no se muestra (la categoría queda sin guía) y lo reportan selftest y preflight.
 */

declare(strict_types=1);

require_once __DIR__ . '/tips.php';

const CATEGORY_CONTENT_KEYS = ['key', 'h1', 'updated', 'keywords', 'blocks', 'faq', 'related'];

function category_content_dir(): string
{
    return (string) config('categories_dir', APP_PATH . '/content/categorias');
}

/** @return list<string> errores; vacía = guía válida */
function category_content_validate(mixed $raw, string $expectedKey): array
{
    if (!is_array($raw)) {
        return ['La guía debe devolver un array.'];
    }
    $errors = [];
    if (!in_array($expectedKey, nav_category_keys(), true)) {
        $errors[] = "categoría inexistente: {$expectedKey} (el archivo debe llamarse como una clave de config 'categories' del menú).";
    }
    if (($raw['key'] ?? null) !== $expectedKey) {
        $errors[] = "key: debe ser '{$expectedKey}', igual al nombre del archivo.";
    }
    foreach (array_diff(array_keys($raw), CATEGORY_CONTENT_KEYS) as $unknown) {
        $errors[] = "clave no admitida: {$unknown}.";
    }
    $h1 = $raw['h1'] ?? null;
    if (!is_string($h1) || trim($h1) === '') {
        $errors[] = 'h1: obligatorio.';
    } else {
        if (mb_strlen($h1) > 70) {
            $errors[] = 'h1: máximo 70 caracteres (tiene ' . mb_strlen($h1) . ').';
        }
        if (preg_match(TIP_TOKEN_PATTERN, $h1) === 1) {
            $errors[] = 'h1: no admite tokens (se imprime como texto plano).';
        }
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
            $errors[] = 'bloque ' . ((int) $i + 1) . ": 'products' no se admite (la cuadrícula ya muestra los productos).";
        }
    }
    $body = content_validate_body($raw);
    $errors = array_merge($errors, $body);
    if ($body === []) {
        foreach ((array) ($raw['related'] ?? []) as $related) {
            if (tip_find((string) $related) === null) {
                $errors[] = "related: el tip {$related} no existe o no es válido.";
            }
        }
    }
    return $errors;
}

/**
 * Carga y valida los archivos de la carpeta de guías, con caché por carpeta (como tip_all).
 * @return array<string, array{content: ?array, errors: list<string>}> por nombre de archivo (sin .php)
 */
function category_content_all(): array
{
    static $cache = [];
    $dir = category_content_dir();
    if (!isset($cache[$dir])) {
        $result = [];
        $files = glob($dir . '/*.php') ?: [];
        sort($files);
        foreach ($files as $file) {
            $name = basename($file, '.php');
            $raw = require $file;
            $errors = category_content_validate($raw, $name);
            $result[$name] = ['content' => $errors === [] ? $raw : null, 'errors' => $errors];
        }
        $cache[$dir] = $result;
    }
    return $cache[$dir];
}

/** Guía válida de la categoría, o null si no tiene archivo o el archivo es inválido. */
function category_content(string $key): ?array
{
    if (preg_match(TIP_SLUG_PATTERN, $key) !== 1) {
        return null;
    }
    return category_content_all()[$key]['content'] ?? null;
}

/** @return array<string, list<string>> errores por archivo; solo los archivos inválidos */
function category_content_errors(): array
{
    $errors = [];
    foreach (category_content_all() as $name => $entry) {
        if ($entry['errors'] !== []) {
            $errors[$name] = $entry['errors'];
        }
    }
    return $errors;
}
