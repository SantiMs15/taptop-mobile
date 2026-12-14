<?php
/**
 * Sincronización diaria con la hoja de precios de Santi (pestaña "Web", publicada como CSV).
 *
 * La hoja manda en precio de contado, precio con pasarela y disponibilidad, por SKU. El resultado
 * se guarda en app/sync/sheet-prices.json (fuera de Git y del deploy) y el repositorio lo aplica
 * encima de products.json al cargar el catálogo. Fotos, colores, textos y productos nuevos siguen
 * en products.json. Lo corre el cron con tools/sync-sheet.php.
 *
 * Filas por color: una variante sin color propio que se vende en varios colores (IP16-128 en Negro,
 * Blanco…) puede tener además una fila por color con SKU "{sku}-{COLOR}" (IP16-128-NEGRO, el mismo
 * id del feed de Merchant). De esas filas solo se usa "disponible": el color se vende si su variante
 * está disponible Y su fila dice Sí. Se guardan como {sku, color, available}.
 *
 * GTIN (código de barras de la caja): columna opcional "gtin". La fila es el id del feed (SKU o SKU-COLOR) y el
 * GTIN va al feed (g:gtin) y al schema de la ficha. Se guarda aparte, en "gtins" del mismo archivo. Se descarta
 * con aviso un GTIN con dígito de control malo, largo distinto de 8/12/13/14, prefijo reservado o repetido entre
 * filas; celda vacía = sin GTIN. Si 3 o más GTIN ya publicados cambian a la vez (p. ej. la columna se ordenó
 * sola), no se aplica ninguno.
 *
 * Protecciones: un precio que cambia más de sheet_sync.max_change (15 %) no se aplica; pasarela
 * menor que contado, filas ilegibles o SKU desconocidos tampoco; si la hoja no responde, llega
 * vacía, todo queda agotado o el catálogo resultante tiene más errores que el actual, no se
 * publica nada. Cada problema va al correo de aviso.
 */

declare(strict_types=1);

use Taptop\Catalog\ProductValidator;

const SHEET_SYNC_COLUMNS = ['sku', 'precio_venta', 'precio_pasarela', 'disponible'];

/** Cuántos GTIN ya publicados pueden cambiar en una sola sincronización antes de sospechar de la hoja. */
const SHEET_GTIN_MAX_CHANGES = 2;

function sheet_overlay_file(): ?string
{
    $file = config('sheet_sync.overlay_file', APP_PATH . '/sync/sheet-prices.json');
    return is_string($file) && $file !== '' ? $file : null;
}

/**
 * SKU => [price_cash, price_gateway, available] guardados por la última sincronización.
 * @return array<string, array{price_cash: int, price_gateway: int, available: bool}>
 */
function load_sheet_overlay(?string $file): array
{
    if ($file === null || !is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data) || !is_array($data['skus'] ?? null)) {
        app_log('error', 'Sincronización: archivo de precios ilegible', ['file' => basename($file)]);
        return [];
    }
    $skus = [];
    foreach ($data['skus'] as $sku => $row) {
        if (is_string($sku) && is_array($row) && is_string($row['sku'] ?? null) && is_string($row['color'] ?? null)
            && is_bool($row['available'] ?? null)) {
            $skus[$sku] = ['sku' => $row['sku'], 'color' => $row['color'], 'available' => $row['available']];
        } elseif (is_string($sku) && is_array($row) && is_int($row['price_cash'] ?? null)
            && is_int($row['price_gateway'] ?? null) && is_bool($row['available'] ?? null)) {
            $skus[$sku] = ['price_cash' => $row['price_cash'], 'price_gateway' => $row['price_gateway'], 'available' => $row['available']];
        }
    }
    return $skus;
}

/**
 * id del feed => GTIN guardados por la última sincronización.
 * @return array<string, string>
 */
function load_sheet_gtins(?string $file): array
{
    if ($file === null || !is_file($file)) {
        return [];
    }
    $data = json_decode((string) file_get_contents($file), true);
    $gtins = [];
    foreach ((array) (is_array($data) ? ($data['gtins'] ?? []) : []) as $id => $gtin) {
        if (is_string($id) && is_string($gtin) && gtin_problem($gtin) === null) {
            $gtins[$id] = $gtin;
        }
    }
    return $gtins;
}

/** GTIN de un id del feed (SKU o SKU-COLOR), o null. Lo usan el feed de Merchant y el schema de la ficha. */
function sheet_gtin(string $feedId): ?string
{
    static $cache = [];
    $file = sheet_overlay_file();
    if ($file === null) {
        return null;
    }
    $cache[$file] ??= load_sheet_gtins($file);
    return $cache[$file][$feedId] ?? null;
}

/** "0 195949 03651 5" o "0195949-036515" => solo dígitos. */
function gtin_normalize(string $value): string
{
    return preg_replace('/[\s\-]+/u', '', trim($value)) ?? '';
}

/**
 * Por qué un GTIN (ya normalizado) no sirve para Google, o null si sirve: solo dígitos, 8/12/13/14 de largo,
 * dígito de control GS1 correcto y fuera de los prefijos reservados (2, 02, 04 de uso interno; 05, 98, 99 cupones).
 */
function gtin_problem(string $gtin): ?string
{
    if (preg_match('/^\d+$/', $gtin) !== 1) {
        return 'solo puede tener números';
    }
    if (!in_array(strlen($gtin), [8, 12, 13, 14], true)) {
        return 'tiene ' . strlen($gtin) . ' dígitos (debe tener 8, 12, 13 o 14)';
    }
    $sum = 0;
    $digits = array_reverse(str_split(substr($gtin, 0, -1)));
    foreach ($digits as $i => $digit) {
        $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
    }
    if ((10 - $sum % 10) % 10 !== (int) substr($gtin, -1)) {
        return 'el último dígito (control) no cuadra: ¿número mal copiado?';
    }
    // Se mira como GTIN-13 (un UPC de 12 dígitos lleva un 0 adelante), que es como Google define los prefijos.
    $as13 = strlen($gtin) === 12 ? '0' . $gtin : (strlen($gtin) === 14 ? substr($gtin, 1) : $gtin);
    if (strlen($gtin) !== 8 && preg_match('/^(2|02|04|05|98|99)/', $as13) === 1) {
        return 'es un código interno o de cupón, no el de fábrica';
    }
    return null;
}

/** Pone precio y disponibilidad de la hoja en las variantes del catálogo crudo (antes de validar). */
function apply_sheet_overlay(array $catalog, array $skus): array
{
    if ($skus === [] || !is_array($catalog['products'] ?? null)) {
        return $catalog;
    }
    $byColor = [];
    foreach ($skus as $row) {
        if (isset($row['color'])) {
            $byColor[$row['sku']][$row['color']] = $row['available'];
        }
    }
    foreach ($catalog['products'] as $pi => $product) {
        if (!is_array($product) || !is_array($product['variants'] ?? null)) {
            continue;
        }
        foreach ($product['variants'] as $vi => $variant) {
            $sku = is_array($variant) ? ($variant['sku'] ?? null) : null;
            if (is_string($sku) && isset($byColor[$sku])) {
                $catalog['products'][$pi]['variants'][$vi]['color_available'] = $byColor[$sku];
            }
            if (!is_string($sku) || !isset($skus[$sku]) || isset($skus[$sku]['color'])) {
                continue;
            }
            $catalog['products'][$pi]['variants'][$vi]['price_cash'] = $skus[$sku]['price_cash'];
            $catalog['products'][$pi]['variants'][$vi]['price_gateway'] = $skus[$sku]['price_gateway'];
            $catalog['products'][$pi]['variants'][$vi]['available'] = $skus[$sku]['available'];
        }
    }
    return $catalog;
}

/** Precio de la hoja: "2850000" o "2.850.000" => 2850000; null si no es un entero positivo. */
function sheet_parse_price(string $value): ?int
{
    $value = trim($value);
    if (preg_match('/^\d{1,3}(?:[.,]\d{3})*$|^\d+$/', $value) !== 1) {
        return null;
    }
    $price = (int) preg_replace('/\D/', '', $value);
    return $price > 0 ? $price : null;
}

/**
 * Lee el CSV de la pestaña Web. "gtins" trae la celda gtin tal cual (normalizada) de cada fila con SKU, aunque su
 * precio esté ilegible; null si la hoja no tiene la columna.
 * @return array{rows: array<string, array{price_cash: int, price_gateway: int, available: bool}>, gtins: ?array<string, string>, errors: list<string>}
 */
function parse_sheet_csv(string $csv): array
{
    $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv;
    $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
    $header = array_map(static fn ($h): string => strtolower(trim((string) $h)), str_getcsv((string) array_shift($lines), ',', '"', ''));
    $index = [];
    foreach (SHEET_SYNC_COLUMNS as $column) {
        $pos = array_search($column, $header, true);
        if ($pos === false) {
            return ['rows' => [], 'gtins' => null, 'errors' => ['Falta la columna "' . $column . '" en la pestaña Web.']];
        }
        $index[$column] = $pos;
    }
    $gtinPos = array_search('gtin', $header, true);
    $gtins = $gtinPos === false ? null : [];
    $rows = [];
    $errors = [];
    foreach ($lines as $n => $line) {
        if (trim($line) === '') {
            continue;
        }
        $cells = str_getcsv($line, ',', '"', '');
        $sku = trim((string) ($cells[$index['sku']] ?? ''));
        if ($sku === '') {
            continue;
        }
        $label = 'Fila ' . ($n + 2) . ' (' . $sku . ')';
        if ($gtins !== null && !isset($gtins[$sku])) {
            $gtins[$sku] = gtin_normalize((string) ($cells[$gtinPos] ?? ''));
        }
        $cash = sheet_parse_price((string) ($cells[$index['precio_venta']] ?? ''));
        $gateway = sheet_parse_price((string) ($cells[$index['precio_pasarela']] ?? ''));
        $flag = mb_strtolower(trim((string) ($cells[$index['disponible']] ?? '')));
        $available = match ($flag) {
            'sí', 'si' => true,
            'no' => false,
            default => null,
        };
        if ($cash === null || $gateway === null || $available === null) {
            $errors[] = $label . ': precio o "Disponible" ilegible (¿#N/A? revisa el nombre en fila_precios). No se cambió.';
            continue;
        }
        if (isset($rows[$sku])) {
            $errors[] = $label . ': SKU repetido en la hoja. Se usa la primera fila.';
            continue;
        }
        $rows[$sku] = ['price_cash' => $cash, 'price_gateway' => $gateway, 'available' => $available];
    }
    return ['rows' => $rows, 'gtins' => $gtins, 'errors' => $errors];
}

/** SKU => [precio, disponibilidad, nombre] tal como queda el catálogo crudo. */
function sheet_catalog_index(array $catalog): array
{
    $index = [];
    foreach ((array) ($catalog['products'] ?? []) as $product) {
        foreach ((array) ($product['variants'] ?? []) as $variant) {
            if (!is_string($variant['sku'] ?? null)) {
                continue;
            }
            $index[$variant['sku']] = [
                'price_cash' => (int) ($variant['price_cash'] ?? 0),
                'price_gateway' => (int) ($variant['price_gateway'] ?? 0),
                'available' => ($variant['available'] ?? true) !== false,
                'name' => (string) ($product['name'] ?? $product['slug'] ?? '') . sheet_variant_suffix($variant),
            ];
        }
    }
    return $index;
}

/**
 * Filas por color posibles: "{SKU}-{COLOR}" => [sku, color, available, name] para cada variante sin
 * color propio que cubre 2 o más colores del producto (mismo id que el feed de Merchant).
 */
function sheet_color_index(array $catalog): array
{
    $index = [];
    foreach ((array) ($catalog['products'] ?? []) as $product) {
        $variants = (array) ($product['variants'] ?? []);
        foreach ($variants as $variant) {
            if (!is_string($variant['sku'] ?? null) || ($variant['color'] ?? null) !== null || isset($variant['attrs'])) {
                continue;
            }
            $covered = [];
            foreach ((array) ($product['colors'] ?? []) as $color) {
                $name = (string) ($color['name'] ?? '');
                foreach ($variants as $other) {
                    if (($other['color'] ?? null) === $name && ($other['storage'] ?? null) === ($variant['storage'] ?? null)
                        && ($other['note'] ?? null) === ($variant['note'] ?? null)) {
                        continue 2;
                    }
                }
                $covered[] = $color;
            }
            if (count($covered) < 2) {
                continue;
            }
            foreach ($covered as $color) {
                $name = (string) $color['name'];
                $index[$variant['sku'] . '-' . strtoupper(color_slug($name))] = [
                    'sku' => $variant['sku'],
                    'color' => $name,
                    'available' => $variant['color_available'][$name] ?? (($color['available'] ?? true) !== false),
                    'name' => (string) ($product['name'] ?? $product['slug'] ?? '') . sheet_variant_suffix($variant) . ' ' . $name,
                ];
            }
        }
    }
    return $index;
}

function sheet_variant_suffix(array $variant): string
{
    $parts = array_filter([
        $variant['storage'] ?? null,
        $variant['note'] ?? null,
        $variant['color'] ?? null,
        is_array($variant['attrs'] ?? null) ? implode(' ', array_values($variant['attrs'])) : null,
    ], static fn ($p): bool => is_string($p) && $p !== '');
    return $parts === [] ? '' : ' ' . implode(' ', $parts);
}

function sheet_money(int $value): string
{
    return '$' . number_format($value, 0, ',', '.');
}

/**
 * Decide qué entra de la hoja. $base: products.json sin hoja; $current: hoja aplicada hoy.
 * @return array{overlay: array, changes: list<string>, warnings: list<string>, abort: ?string}
 */
function sheet_sync_plan(array $base, array $current, array $sheetRows, float $maxChange): array
{
    $catalogSkus = sheet_catalog_index($base);
    $effective = sheet_catalog_index(apply_sheet_overlay($base, $current));
    $colorKeys = sheet_color_index($base);
    $colorNow = sheet_color_index(apply_sheet_overlay($base, $current));
    $overlay = [];
    $changes = [];
    $warnings = [];

    if ($sheetRows === []) {
        return ['overlay' => $current, 'changes' => [], 'warnings' => [], 'abort' => 'La pestaña Web llegó sin filas válidas.'];
    }
    $anyAvailable = in_array(true, array_column($sheetRows, 'available'), true);
    $wasAvailable = in_array(true, array_column($effective, 'available'), true);
    if (!$anyAvailable && $wasAvailable) {
        return ['overlay' => $current, 'changes' => [], 'warnings' => [], 'abort' => 'La hoja marca TODO como no disponible. Parece un error de la hoja; no se aplicó nada.'];
    }

    // Variantes que en la hoja solo tienen filas por color: su precio sale de esas filas (deben
    // coincidir) y quedan disponibles si al menos un color lo está.
    $byBase = [];
    foreach ($sheetRows as $sku => $row) {
        if (isset($colorKeys[$sku]) && !isset($catalogSkus[$sku])) {
            $byBase[$colorKeys[$sku]['sku']][] = $row;
        }
    }
    foreach ($byBase as $baseSku => $rows) {
        if (isset($sheetRows[$baseSku])) {
            continue;
        }
        $prices = array_unique(array_map(static fn (array $r): string => $r['price_cash'] . '|' . $r['price_gateway'], $rows));
        $anyColor = in_array(true, array_column($rows, 'available'), true);
        if (count($prices) > 1) {
            $warnings[] = ($effective[$baseSku]['name'] ?? $baseSku) . ': los colores tienen precios distintos en la hoja. En la web todos los colores de esta capacidad comparten precio, así que se deja el precio actual (pide separar el color).';
            $sheetRows[$baseSku] = ['price_cash' => $effective[$baseSku]['price_cash'], 'price_gateway' => $effective[$baseSku]['price_gateway'], 'available' => $anyColor];
            continue;
        }
        $sheetRows[$baseSku] = ['price_cash' => $rows[0]['price_cash'], 'price_gateway' => $rows[0]['price_gateway'], 'available' => $anyColor];
    }

    foreach ($sheetRows as $sku => $row) {
        if (isset($colorKeys[$sku]) && !isset($catalogSkus[$sku])) {
            // Fila por color: solo cuenta "disponible".
            $now = $colorNow[$sku];
            $overlay[$sku] = ['sku' => $now['sku'], 'color' => $now['color'], 'available' => $row['available']];
            if ($row['available'] !== $now['available']) {
                $changes[] = $now['name'] . ': ' . ($row['available'] ? 'color DISPONIBLE' : 'color AGOTADO');
            }
            continue;
        }
        if (!isset($catalogSkus[$sku])) {
            $warnings[] = $sku . ': está en la hoja pero no existe en la web (producto nuevo o SKU mal escrito). No se creó.';
            continue;
        }
        $now = $effective[$sku];
        $keep = static function () use (&$overlay, $current, $sku): void {
            if (isset($current[$sku])) {
                $overlay[$sku] = $current[$sku];
            }
        };
        if ($row['price_gateway'] < $row['price_cash']) {
            $warnings[] = $now['name'] . ': el precio con pasarela (' . sheet_money($row['price_gateway']) . ') es menor que el de contado (' . sheet_money($row['price_cash']) . '). No se cambió.';
            $keep();
            continue;
        }
        $jump = max(
            abs($row['price_cash'] - $now['price_cash']) / max(1, $now['price_cash']),
            abs($row['price_gateway'] - $now['price_gateway']) / max(1, $now['price_gateway'])
        );
        if ($jump > $maxChange) {
            $warnings[] = $now['name'] . ': el precio pasaría de ' . sheet_money($now['price_cash']) . ' a ' . sheet_money($row['price_cash'])
                . ' (' . round($jump * 100) . ' %, más del ' . round($maxChange * 100) . ' % permitido). No se cambió: si es correcto, cámbialo en la web a mano o pídelo.';
            $keep();
            continue;
        }
        $overlay[$sku] = $row;
        if ($row['price_cash'] !== $now['price_cash'] || $row['price_gateway'] !== $now['price_gateway']) {
            $changes[] = $now['name'] . ': ' . sheet_money($now['price_cash']) . ' → ' . sheet_money($row['price_cash'])
                . ' (pasarela ' . sheet_money($now['price_gateway']) . ' → ' . sheet_money($row['price_gateway']) . ')';
        }
        if ($row['available'] !== $now['available']) {
            $changes[] = $now['name'] . ': ' . ($row['available'] ? 'ahora DISPONIBLE' : 'ahora AGOTADO');
        }
    }
    foreach ($current as $sku => $row) {
        if (!isset($overlay[$sku]) && !isset($sheetRows[$sku]) && (isset($catalogSkus[$sku]) || isset($colorKeys[$sku]))) {
            $overlay[$sku] = $row;
            $warnings[] = ($effective[$sku]['name'] ?? $colorNow[$sku]['name'] ?? $sku) . ': ya no aparece en la pestaña Web. Se deja como estaba.';
        }
    }
    ksort($overlay);
    return ['overlay' => $overlay, 'changes' => $changes, 'warnings' => $warnings, 'abort' => null];
}

/**
 * Decide qué GTIN entran. $current: id => GTIN publicados hoy; $sheet: id => celda gtin normalizada (null si la
 * hoja no tiene la columna: se deja todo como está). Solo cuentan ids que existen en la web (SKU o SKU-COLOR).
 * @return array{gtins: array<string, string>, changes: list<string>, warnings: list<string>}
 */
function sheet_gtin_plan(array $base, array $current, ?array $sheet): array
{
    if ($sheet === null) {
        return ['gtins' => $current, 'changes' => [], 'warnings' => []];
    }
    $names = array_map(static fn (array $row): string => $row['name'], sheet_catalog_index($base) + sheet_color_index($base));
    $warnings = [];
    $valid = [];
    foreach ($sheet as $id => $gtin) {
        if ($gtin === '' || !isset($names[$id])) {
            continue; // Vacía: sin GTIN. Id desconocido: ya lo avisa la parte de precios.
        }
        $problem = gtin_problem($gtin);
        if ($problem !== null) {
            $warnings[] = $names[$id] . ': el GTIN ' . $gtin . ' ' . $problem . '. Se publica sin GTIN.';
            continue;
        }
        $valid[$id] = $gtin;
    }
    foreach (array_count_values($valid) as $gtin => $count) {
        if ($count > 1) {
            $ids = array_keys($valid, (string) $gtin, true);
            $warnings[] = 'El GTIN ' . $gtin . ' está repetido en ' . implode(', ', $ids) . '. Cada color y capacidad tiene su propio código: se publican sin GTIN.';
            foreach ($ids as $id) {
                unset($valid[$id]);
            }
        }
    }
    $gtins = [];
    $changes = [];
    $replaced = [];
    foreach ($names as $id => $name) {
        $old = $current[$id] ?? null;
        $new = array_key_exists($id, $sheet) ? ($valid[$id] ?? null) : $old; // Fila que sale de la hoja: conserva el suyo.
        if ($new !== null) {
            $gtins[$id] = $new;
        }
        if ($old === $new) {
            continue;
        }
        if ($old !== null && $new !== null) {
            $replaced[] = $id;
        }
        $changes[] = $name . ': ' . match (true) {
            $old === null => 'GTIN ' . $new,
            $new === null => 'sin GTIN (antes ' . $old . ')',
            default => 'GTIN ' . $old . ' → ' . $new,
        };
    }
    if (count($replaced) > SHEET_GTIN_MAX_CHANGES) {
        $warnings[] = count($replaced) . ' GTIN ya publicados cambiaron de una vez (' . implode(', ', $replaced) . '). Parece que la columna gtin se movió u ordenó sola: no se aplicó ningún cambio de GTIN. Si es correcto, avisa para aplicarlos.';
        return ['gtins' => array_intersect_key($current, $names), 'changes' => [], 'warnings' => $warnings];
    }
    ksort($gtins);
    return ['gtins' => $gtins, 'changes' => $changes, 'warnings' => $warnings];
}

/** Cuántos errores de validación tiene el catálogo crudo (para no publicar algo peor). */
function sheet_catalog_error_count(array $catalog): int
{
    $validator = new ProductValidator((array) config('categories', []), (array) config('brands', []));
    $report = $validator->validateCatalog($catalog);
    $count = count($report['errors']);
    foreach ($report['products'] as $entry) {
        $count += count($entry['errors']);
    }
    return $count;
}

function sheet_fetch_csv(string $url): string
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('PHP sin cURL');
    }
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 45,
        CURLOPT_USERAGENT => 'TaptopSheetSync/1.0',
    ]);
    $body = curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $type = (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE);
    $error = curl_error($curl);
    curl_close($curl);
    if (!is_string($body) || $status !== 200) {
        throw new RuntimeException('La hoja no respondió (HTTP ' . $status . ($error !== '' ? ', ' . $error : '') . ').');
    }
    if (str_contains(strtolower($type), 'html') || str_starts_with(ltrim($body), '<')) {
        throw new RuntimeException('La hoja devolvió una página y no un CSV: ¿sigue publicada la pestaña Web como CSV?');
    }
    return $body;
}

/** Escribe el archivo de la hoja de forma atómica y guarda el anterior en sync/history (30 últimos). */
function sheet_write_overlay(string $file, array $overlay, array $gtins = []): void
{
    $dir = dirname($file);
    if (!is_dir($dir . '/history') && !mkdir($dir . '/history', 0775, true) && !is_dir($dir . '/history')) {
        throw new RuntimeException('No se pudo crear ' . $dir . '/history');
    }
    if (is_file($file)) {
        copy($file, $dir . '/history/sheet-prices-' . date('Ymd-His') . '.json');
        $old = glob($dir . '/history/sheet-prices-*.json') ?: [];
        sort($old);
        foreach (array_slice($old, 0, max(0, count($old) - 30)) as $stale) {
            @unlink($stale);
        }
    }
    $json = json_encode([
        'updated_at' => date('c'),
        'source' => 'Google Sheet "Lista de precios", pestaña Web',
        'skus' => $overlay,
        'gtins' => (object) $gtins,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $tmp = $file . '.tmp';
    if (file_put_contents($tmp, $json . "\n") === false || !rename($tmp, $file)) {
        throw new RuntimeException('No se pudo guardar ' . basename($file));
    }
}

/**
 * Corre la sincronización completa.
 * @return array{ok: bool, changes: list<string>, warnings: list<string>, error: ?string, written: bool}
 */
function sheet_sync_run(bool $dryRun = false, ?string $csvOverride = null): array
{
    $result = ['ok' => false, 'changes' => [], 'warnings' => [], 'error' => null, 'written' => false];
    $file = sheet_overlay_file();
    try {
        if ($file === null) {
            throw new RuntimeException('sheet_sync.overlay_file vacío.');
        }
        $url = (string) config('sheet_sync.csv_url', '');
        if ($csvOverride === null && $url === '') {
            throw new RuntimeException('Falta sheet_sync.csv_url (enlace CSV publicado de la pestaña Web).');
        }
        $csv = $csvOverride ?? sheet_fetch_csv($url);
        $parsed = parse_sheet_csv($csv);
        $result['warnings'] = $parsed['errors'];

        $base = load_json_file(APP_PATH . '/data/products.json');
        if ($base === null) {
            throw new RuntimeException('No se pudo leer products.json.');
        }
        $current = load_sheet_overlay($file);
        $plan = sheet_sync_plan($base, $current, $parsed['rows'], (float) config('sheet_sync.max_change', 0.15));
        array_push($result['warnings'], ...$plan['warnings']);
        if ($plan['abort'] !== null) {
            throw new RuntimeException($plan['abort']);
        }
        $before = sheet_catalog_error_count(apply_sheet_overlay($base, $current));
        $after = sheet_catalog_error_count(apply_sheet_overlay($base, $plan['overlay']));
        if ($after > $before) {
            throw new RuntimeException('Con los datos de la hoja el catálogo tendría ' . $after . ' errores (hoy ' . $before . '). No se aplicó nada; corre tools/validate-products.php.');
        }
        $currentGtins = load_sheet_gtins($file);
        $gtinPlan = sheet_gtin_plan($base, $currentGtins, $parsed['gtins']);
        array_push($result['warnings'], ...$gtinPlan['warnings']);
        $result['changes'] = [...$plan['changes'], ...$gtinPlan['changes']];
        if (!$dryRun && ($plan['overlay'] !== $current || $gtinPlan['gtins'] !== $currentGtins || !is_file($file))) {
            sheet_write_overlay($file, $plan['overlay'], $gtinPlan['gtins']);
            $result['written'] = true;
        }
        $result['ok'] = true;
    } catch (Throwable $e) {
        $result['error'] = $e->getMessage();
        app_log('error', 'Sincronización con la hoja falló', ['error' => $e->getMessage()]);
    }
    return $result;
}

/** Texto del correo de aviso; null si no hay nada que contar. */
function sheet_sync_email(array $result): ?array
{
    if ($result['ok'] && $result['changes'] === [] && $result['warnings'] === []) {
        return null;
    }
    $lines = [];
    if (!$result['ok']) {
        $subject = 'Taptop: la sincronización con la hoja FALLÓ';
        $lines[] = 'No se cambió nada en la web. Motivo:';
        $lines[] = '  ' . $result['error'];
    } elseif ($result['changes'] !== []) {
        $subject = 'Taptop: ' . count($result['changes']) . ' cambio(s) desde la hoja de precios';
        $lines[] = 'Ya están publicados en taptopmobile.com y en el feed de Google Merchant:';
        foreach ($result['changes'] as $change) {
            $lines[] = '  - ' . $change;
        }
    } else {
        $subject = 'Taptop: la hoja de precios tiene avisos';
        $lines[] = 'No hubo cambios de precio ni de disponibilidad.';
    }
    if ($result['warnings'] !== []) {
        $lines[] = '';
        $lines[] = 'Revisa en la hoja:';
        foreach ($result['warnings'] as $warning) {
            $lines[] = '  - ' . $warning;
        }
    }
    $lines[] = '';
    $lines[] = 'Sincronización automática de ' . date('Y-m-d H:i') . ' (hora de Colombia).';
    return ['subject' => $subject, 'body' => implode("\n", $lines) . "\n"];
}
