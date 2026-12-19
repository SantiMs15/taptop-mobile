<?php
/**
 * Pruebas rápidas de la lógica del sitio (sin base de datos ni navegador).
 *
 *   php tools/selftest.php
 *
 * Cubre: validador (costos prohibidos, SKU duplicado, colores, pasarela < efectivo), presentador
 * (agotado en modos mark/hide/show, precio por color, "Desde"), envío gratis, mensajes de
 * WhatsApp, escape y rutas, carrito, envío y correo de pedidos. Sale con código 1 si algo falla.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

// Un error fatal (función que no existe, excepción) corta las pruebas: sale con 1 para que deploy.sh no publique.
// Sin esto, el manejador del sitio imprime la página de error y el proceso termina con 0.
set_exception_handler(static function (Throwable $e): void {
    echo "\nERROR " . get_class($e) . ': ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ")\n";
    exit(1);
});

// Las pruebas usan products.json tal cual, sin los precios de la hoja (app/sync/).
config_override('sheet_sync.overlay_file', '');

use Taptop\Catalog\ProductPresenter;
use Taptop\Catalog\ProductValidator;

$passed = 0;
$failed = 0;

function expect(bool $condition, string $name, mixed $detail = null): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS {$name}\n";
        return;
    }
    $failed++;
    echo "FAIL {$name}" . ($detail !== null ? ' -> ' . var_export($detail, true) : '') . "\n";
}

$validator = new ProductValidator((array) config('categories'), (array) config('brands'));

function product(array $overrides = []): array
{
    return $overrides + [
        'slug' => 'telefono-prueba',
        'brand' => 'apple',
        'category' => 'iphone',
        'name' => 'Teléfono Prueba',
        'colors' => [
            ['name' => 'Azul', 'hex' => '#123456', 'image' => null],
            ['name' => 'Rojo', 'hex' => '#AA2233', 'image' => null, 'available' => false],
        ],
        'variants' => [
            ['sku' => 'TP-128', 'storage' => '128 GB', 'color' => null, 'price_cash' => 1000000, 'price_gateway' => 1033000],
            ['sku' => 'TP-256', 'storage' => '256 GB', 'color' => null, 'price_cash' => 1200000, 'price_gateway' => 1240000, 'available' => false],
        ],
    ];
}

/** Reloj con configuraciones: los 6 ejes de la spec y una variante (42 mm, aluminio Oro claro). */
function watch(array $overrides = []): array
{
    return $overrides + [
        'slug' => 'reloj-prueba',
        'brand' => 'apple',
        'category' => 'relojes',
        'name' => 'Apple Watch Series 12',
        'colors' => [],
        'options' => [
            ['name' => 'Acabado de la caja', 'values' => ['Bronce oscuro', 'Oro claro', 'Negro', 'Gris espacial', 'Blanco perla', 'Azul noche', 'Natural', 'Oro radiante']],
            ['name' => 'Color de la correa', 'values' => ['Borgoña', 'Oliva', 'Azul marino', 'Negro', 'Arena']],
            ['name' => 'Material de la caja', 'values' => ['Aluminio', 'Titanio', 'Cerámica']],
            ['name' => 'Tamaño de la caja', 'values' => ['42 mm', '46 mm']],
            ['name' => 'Conectividad', 'values' => ['GPS', 'GPS + celular']],
            ['name' => 'Tamaño de la banda', 'values' => ['S/M', 'M/L']],
        ],
        'variants' => [watch_variant('AW-S12-42-AL-OROCL-ARENA-SM-GPS', [], 1490000, 1540000)],
    ];
}

function watch_variant(string $sku, array $attrs, int $cash, int $gateway): array
{
    return ['sku' => $sku, 'attrs' => $attrs + [
        'Acabado de la caja' => 'Oro claro', 'Color de la correa' => 'Arena', 'Material de la caja' => 'Aluminio',
        'Tamaño de la caja' => '42 mm', 'Conectividad' => 'GPS', 'Tamaño de la banda' => 'S/M',
    ], 'price_cash' => $cash, 'price_gateway' => $gateway];
}

function first_errors(array $report): string
{
    return implode(' | ', $report['products'][0]['errors']);
}

// --- Validador ---------------------------------------------------------------
$report = $validator->validateCatalog(['products' => [watch()]]);
expect($report['products'][0]['errors'] === [], 'validador: reloj con configuración correcta', $report['products'][0]['errors']);
expect(($report['products'][0]['product']['options'][0]['name'] ?? null) === 'Acabado de la caja'
    && ($report['products'][0]['product']['variants'][0]['attrs']['Conectividad'] ?? null) === 'GPS'
    && $report['products'][0]['product']['variants'][0]['storage'] === null, 'validador: normaliza options y attrs');
$plain = $validator->validateCatalog(['products' => [product()]])['products'][0]['product'];
expect($plain['options'] === [] && $plain['variants'][0]['attrs'] === null, 'validador: producto sin options queda con options [] y attrs null');
$bad = watch();
unset($bad['variants'][0]['attrs']['Conectividad']);
expect(str_contains(first_errors($validator->validateCatalog(['products' => [$bad]])), 'Conectividad'), 'validador: attrs sin un eje');
$bad = watch(['variants' => [watch_variant('AW-X', ['Acabado de la caja' => 'Oro rosa'], 1490000, 1540000)]]);
expect(str_contains(first_errors($validator->validateCatalog(['products' => [$bad]])), 'Oro rosa'), 'validador: valor fuera de la lista');
$bad = watch(['variants' => [watch_variant('AW-A', [], 1490000, 1540000), watch_variant('AW-B', [], 1500000, 1550000)]]);
expect(str_contains(first_errors($validator->validateCatalog(['products' => [$bad]])), 'repetida'), 'validador: configuración repetida');
$bad = product();
$bad['variants'][0]['attrs'] = ['Conectividad' => 'GPS'];
expect($validator->validateCatalog(['products' => [$bad]])['products'][0]['product'] === null, 'validador: attrs sin options');
$bad = watch();
$bad['options'][4]['values'] = [];
expect($validator->validateCatalog(['products' => [$bad]])['products'][0]['product'] === null, 'validador: eje sin valores');
$bad = watch();
$bad['options'][5]['values'] = ['S/M', 'S/M'];
expect($validator->validateCatalog(['products' => [$bad]])['products'][0]['product'] === null, 'validador: valor repetido en un eje');
$pic = watch();
$pic['variants'][0]['image'] = '/assets/images/products/reloj-prueba-oro-claro-arena.webp';
$report = $validator->validateCatalog(['products' => [$pic]]);
expect(($report['products'][0]['product']['variants'][0]['image'] ?? null) === '/assets/images/products/reloj-prueba-oro-claro-arena.webp'
    && $validator->validateCatalog(['products' => [watch()]])['products'][0]['product']['variants'][0]['image'] === null, 'validador: foto por configuración', $report['products'][0]['errors']);
$bad = watch();
$bad['variants'][0]['image'] = '../secreto.png';
expect($validator->validateCatalog(['products' => [$bad]])['products'][0]['product'] === null, 'validador: ruta de foto de configuración inválida');
$bad = product();
$bad['variants'][0]['image'] = '/assets/images/products/telefono-prueba-azul.webp';
expect($validator->validateCatalog(['products' => [$bad]])['products'][0]['product'] === null, 'validador: foto por variante solo en configuraciones');
$bad = watch(['colors' => [['name' => 'Azul', 'hex' => '#123456', 'image' => null]]]);
expect($validator->validateCatalog(['products' => [$bad]])['products'][0]['product'] === null, 'validador: options y colors no se mezclan');

$hexed = watch();
$hexed['options'][1]['hex'] = ['Borgoña' => '#6a2433', 'Oliva' => '#6B6B47', 'Azul marino' => '#1F2D4D', 'Negro' => '#1F1F1F', 'Arena' => '#D8C7A6'];
$report = $validator->validateCatalog(['products' => [$hexed]]);
expect(($report['products'][0]['product']['options'][1]['hex']['Borgoña'] ?? null) === '#6A2433' && $report['products'][0]['product']['options'][2]['hex'] === null, 'validador: hex por valor en ejes de color', $report['products'][0]['errors']);
$bad = $hexed;
unset($bad['options'][1]['hex']['Arena']);
expect(str_contains(first_errors($validator->validateCatalog(['products' => [$bad]])), 'Arena'), 'validador: eje de color sin hex de un valor');
$bad = $hexed;
$bad['options'][1]['hex']['Rosa'] = '#FFC0CB';
expect(str_contains(first_errors($validator->validateCatalog(['products' => [$bad]])), 'Rosa'), 'validador: hex de un valor que no existe');
$bad = $hexed;
$bad['options'][1]['hex']['Oliva'] = 'verde';
expect($validator->validateCatalog(['products' => [$bad]])['products'][0]['product'] === null, 'validador: hex inválido en opción');

$report = $validator->validateCatalog(['products' => [product()]]);
expect($report['products'][0]['errors'] === [], 'validador: producto correcto sin errores', $report['products'][0]['errors']);

$withCost = product(['costo' => 900000]);
$report = $validator->validateCatalog(['products' => [$withCost]]);
expect($report['products'][0]['product'] === null, 'validador: rechaza campo de costo');

$nested = product();
$nested['variants'][0]['margen'] = 10;
$report = $validator->validateCatalog(['products' => [$nested]]);
expect($report['products'][0]['product'] === null, 'validador: rechaza margen dentro de una variante');

$report = $validator->validateCatalog(['products' => [product(), product(['slug' => 'otro'])]]);
expect($report['products'][1]['product'] === null, 'validador: SKU duplicado entre productos');

$cheapGateway = product();
$cheapGateway['variants'][0]['price_gateway'] = 900000;
$report = $validator->validateCatalog(['products' => [$cheapGateway]]);
expect($report['products'][0]['product'] !== null && $report['products'][0]['warnings'] !== [], 'validador: pasarela < efectivo = advertencia, se muestra');

$badColor = product();
$badColor['variants'][0]['color'] = 'Verde';
$report = $validator->validateCatalog(['products' => [$badColor]]);
expect($report['products'][0]['product'] === null, 'validador: color de variante inexistente');

$stringPrice = product();
$stringPrice['variants'][0]['price_cash'] = '1.000.000';
$report = $validator->validateCatalog(['products' => [$stringPrice]]);
expect($report['products'][0]['product'] === null, 'validador: precio como texto con puntos');

$report = $validator->validateCatalog(['products' => [product(['name' => 'Teléfono 256 GB'])]]);
expect($report['products'][0]['warnings'] !== [], 'validador: capacidad en el nombre = advertencia');

$sized = $validator->validateCatalog(['products' => [product(['sizes' => [['label' => '13"'], ['label' => '15"', 'available' => false]]])]])['products'][0]['product'];
expect($sized !== null && $sized['sizes'] === [['label' => '13"', 'available' => true], ['label' => '15"', 'available' => false]], 'validador: tamaños, disponible por defecto');
$report = $validator->validateCatalog(['products' => [product(['sizes' => [['label' => '15"', 'available' => false]]])]]);
expect($report['products'][0]['product'] === null, 'validador: tamaños sin ninguno disponible = error');

// Catálogo real
$real = load_json_file(APP_PATH . '/data/products.json');
$report = $validator->validateCatalog($real);
$realErrors = array_merge($report['errors'], ...array_map(static fn ($e) => $e['errors'], $report['products']));
expect($realErrors === [], 'catálogo real: sin errores', $realErrors);
expect(count($report['products']) === 24, 'catálogo real: 24 productos (Series 12 en uno solo)', count($report['products']));
$variantTotal = array_sum(array_map(static fn ($e) => count($e['product']['variants'] ?? []), $report['products']));
expect($variantTotal === 42, 'catálogo real: 42 variantes (filas de la hoja + colores con precio propio del 18 Pro Max)', $variantTotal);

// Desde aquí, el catálogo real con todo disponible: lo agotado hoy no debe romper las pruebas.
$inStock = $real;
foreach ($inStock['products'] as &$p) {
    unset($p['available']);
    foreach ($p['colors'] as &$c) { unset($c['available']); }
    foreach ($p['variants'] as &$v) { unset($v['available']); }
    unset($c, $v);
}
unset($p);
$inStockPath = sys_get_temp_dir() . '/taptop-products-' . bin2hex(random_bytes(4)) . '.json';
file_put_contents($inStockPath, json_encode($inStock, JSON_UNESCAPED_UNICODE));
product_repository(new \Taptop\Repositories\JsonProductRepository($inStockPath, APP_PATH . '/data/specs.json', $validator));
register_shutdown_function(static fn () => @unlink($inStockPath));
$bySlug = [];
foreach ($real['products'] as $item) {
    $bySlug[$item['slug']] = $item;
}
$ipads = array_values(array_filter(array_keys($bySlug), static fn (string $slug): bool => str_contains($slug, 'ipad')));
expect($ipads === ['ipad-pro-11-m5', 'ipad-air-11-m4', 'ipad-a16'], 'catálogo real: iPads Pro M5, Air M4 y A16', $ipads);
$burgundy = array_filter($bySlug['iphone-18-pro']['variants'], static fn (array $v): bool => ($v['color'] ?? null) === 'Borgoña');
expect(count($burgundy) === 1, 'catálogo real: una sola línea Borgoña en el iPhone 18 Pro');
$s12 = $bySlug['apple-watch-series-12'] ?? null;
expect($s12 !== null && count($s12['variants']) === 2 && $s12['variants'][0]['sku'] === 'AW-S12-42-AL-OROCL-ARENA-SM-GPS' && $s12['variants'][1]['sku'] === 'AW-S12-42-AL-NEGRO-NEGRO-SM-GPS'
    && $s12['variants'][0]['price_cash'] === 1490000 && $s12['variants'][0]['price_gateway'] === 1540000, 'catálogo real: Series 12 con sus 2 configuraciones', $s12['variants'] ?? null);
$u4 = $bySlug['apple-watch-ultra-4'] ?? null;
expect($u4 !== null && count($u4['variants']) === 1 && $u4['variants'][0]['sku'] === 'AW-U4-49-TI-NEGRO-NEGRO-SM-CEL'
    && $u4['variants'][0]['price_cash'] === 3040000 && $u4['variants'][0]['price_gateway'] === 3140000
    && ($u4['variants'][0]['attrs']['Conectividad'] ?? null) === 'GPS + celular' && ($u4['variants'][0]['image'] ?? null) === '/assets/images/products/apple-watch-ultra-4-negro-negro.webp', 'catálogo real: Ultra 4 con su única configuración y su foto', $u4['variants'] ?? null);
expect((new ProductPresenter('mark', true))->detail(product_repository()->findBySlug('apple-watch-ultra-4'))['slides'] === [], 'catálogo real: Ultra 4 sin sección En detalle');
expect(!isset($bySlug['apple-watch-series-12-42mm']) && !isset($bySlug['apple-watch-series-12-46mm']), 'catálogo real: sin los Series 12 viejos por tamaño');
expect(legacy_product_slug('apple-watch-series-12-46mm') === 'apple-watch-series-12' && legacy_product_slug('apple-watch-series-12-42mm') === 'apple-watch-series-12'
    && legacy_product_slug('iphone-18-pro') === null, 'rutas: enlaces viejos del Series 12 redirigen');
expect(legacy_product_slug('adaptador-apple-nfc') === 'cargador-apple-original-iphone' && legacy_product_slug('adaptador-apple-sin-nfc') === 'cargador-iphone-generico', 'rutas: URLs viejas de los cargadores redirigen');
expect(lowercase_path_redirect('/iPhone') === '/iphone' && lowercase_path_redirect('/productos/iPhone-17') === '/productos/iphone-17', 'rutas: mayúsculas van a minúscula');
expect(lowercase_path_redirect('/iphone') === null && lowercase_path_redirect('/') === null && lowercase_path_redirect('/Señor') === null, 'rutas: sin 301 si ya es minúscula o no es ASCII');
expect(!in_array('apple-watch-series-12-46mm', (array) config('home_featured'), true) && in_array('apple-watch-series-12', (array) config('home_featured'), true), 'inicio: destacado apunta al Series 12 nuevo');
$forSale = array_filter(product_repository()->all(), static fn (array $p): bool => (product_presenter()->card($p, 'inicio')['all_sold_out'] ?? true) === false);
$homeFeatured = array_column(home_featured(8), 'slug');
expect(count($homeFeatured) === min(8, count($forSale)) && count(array_unique($homeFeatured)) === count($homeFeatured), 'inicio: destacados completan hasta 8 con lo disponible, sin repetir', [count($forSale), $homeFeatured]);
expect(array_filter(home_featured(8), static fn (array $c): bool => $c['all_sold_out']) === [], 'inicio: destacados sin agotados');

// --- Presentador ---------------------------------------------------------------
$normalized = $validator->validateCatalog(['products' => [product()]])['products'][0]['product'];

// Configurador (reloj): cada configuración es una opción con SKU propio.
$watchSku = 'AW-S12-42-AL-OROCL-ARENA-SM-GPS';
$watchLabel = 'Apple Watch Series 12 42 mm, Aluminio Oro claro, correa Arena S/M, GPS';
$watchP = $validator->validateCatalog(['products' => [watch()]])['products'][0]['product'];
expect(product_variant_label($watchP, null, $watchP['variants'][0]) === $watchLabel, 'configurador: etiqueta completa', product_variant_label($watchP, null, $watchP['variants'][0]));
$wd = (new ProductPresenter('mark', true))->detail($watchP);
expect(count($wd['options']) === 1 && $wd['single_option'] === null, 'configurador: una opción por configuración y sin texto fijo', [$wd['options'], $wd['single_option']]);
expect(($wd['client']['cfg']['axes'][0]['name'] ?? null) === 'Acabado de la caja' && ($wd['client']['cfg']['opts'][0] ?? null) === [1, 4, 0, 0, 0, 0], 'configurador: ejes e índices de valores', $wd['client']['cfg'] ?? null);
expect($wd['current']['sku'] === $watchSku && $wd['current']['cash'] === 1490000, 'configurador: inicial con su SKU y precio', $wd['current']);
expect(str_contains(rawurldecode($wd['current']['wa']), $watchLabel) && str_contains(rawurldecode($wd['current']['wa']), 'config=' . $watchSku), 'configurador: WhatsApp con etiqueta y enlace ?config=', rawurldecode($wd['current']['wa']));
expect(str_contains($wd['client']['cfg']['ask'] ?? '', '%7BCONFIG%7D'), 'configurador: plantilla de consulta con marcador');
$tpl = $wd['client']['cfg']['label'] ?? '';
foreach ($watchP['variants'][0]['attrs'] as $axis => $value) {
    $tpl = str_replace('{' . $axis . '}', $value, $tpl);
}
expect('Apple Watch Series 12 ' . $tpl === $watchLabel, 'configurador: plantilla de etiqueta para el JS', $tpl);
$two = $validator->validateCatalog(['products' => [watch(['variants' => [
    watch_variant($watchSku, [], 1490000, 1540000),
    watch_variant('AW-S12-46-AL-OROCL-ARENA-SM-GPS', ['Tamaño de la caja' => '46 mm'], 1720000, 1777000),
]])]])['products'][0]['product'];
expect((new ProductPresenter('mark', true))->detail($two, 'AW-S12-46-AL-OROCL-ARENA-SM-GPS')['current']['cash'] === 1720000, 'configurador: ?config= elige esa configuración');
expect((new ProductPresenter('mark', true))->detail($two, 'NO-EXISTE')['current']['cash'] === 1490000, 'configurador: ?config= desconocido abre en la más barata');
$pmax = product_repository()->findBySlug('iphone-18-pro-max');
$pick = (new ProductPresenter('mark', true))->detail($pmax, 'IP18PM-512-BUR', 'borgona');
expect($pick['current']['sku'] === 'IP18PM-512-BUR' && $pick['current']['color'] === 'Borgoña' && $pick['from'] === false, 'ficha: ?config= y ?color= abren en esa capacidad y color (enlace del feed)', $pick['current']);
$pickColor = (new ProductPresenter('mark', true))->detail($pmax, null, 'glaciar');
expect($pickColor['current']['color'] === 'Glaciar', 'ficha: ?color= solo elige el color', $pickColor['current']);
$pick46 = (new ProductPresenter('mark', true))->detail($two, 'AW-S12-46-AL-OROCL-ARENA-SM-GPS');
expect($pick46['from'] === false && $pick46['client']['from'] === false && (new ProductPresenter('mark', true))->detail($two)['from'] === true, 'configurador: ?config= elegido no muestra "Desde"');
$twoStorages = product();
unset($twoStorages['variants'][1]['available']);
$twoStorages = $validator->validateCatalog(['products' => [$twoStorages]])['products'][0]['product'];
$ignored = (new ProductPresenter('mark', true))->detail($twoStorages, 'TP-256');
expect($ignored['current']['sku'] === 'TP-256' && $ignored['from'] === false, 'ficha: ?config= también elige la capacidad en productos sin opciones (feed de Merchant)', $ignored['current']['sku']);
expect(find_catalog_entry($watchP, $watchSku, null) !== null && find_catalog_entry($watchP, $watchSku, 'Negro') === null, 'configurador: carrito acepta el SKU sin color y rechaza con color');
expect(!isset((new ProductPresenter('mark', true))->detail($normalized)['client']['cfg']), 'configurador: producto con colores no trae cfg');
$pics = watch(['variants' => [
    ['image' => '/assets/images/products/reloj-prueba-oro-claro-arena.webp'] + watch_variant($watchSku, [], 1490000, 1540000),
    ['image' => '/assets/images/products/reloj-prueba-negro-negro.webp'] + watch_variant('AW-S12-42-AL-NEGRO-NEGRO-SM-GPS', ['Acabado de la caja' => 'Negro', 'Color de la correa' => 'Negro'], 1490000, 1540000),
]]);
$picsP = $validator->validateCatalog(['products' => [$pics]])['products'][0]['product'];
$picsD = (new ProductPresenter('mark', true))->detail($picsP, 'AW-S12-42-AL-NEGRO-NEGRO-SM-GPS');
expect($picsD['media']['image'] === '/assets/images/products/reloj-prueba-negro-negro.webp' && $picsD['media']['alt'] === 'Apple Watch Series 12 42 mm, Aluminio Negro, correa Negro S/M, GPS'
    && ($picsD['client']['m']['_|0']['img'] ?? null) === '/assets/images/products/reloj-prueba-oro-claro-arena.webp', 'configurador: foto y texto alternativo de la configuración elegida', [$picsD['media'], $picsD['client']['m']['_|0']['img'] ?? null]);
$picsFind = static fn (string $sku): ?array => ['product' => $picsP, 'variant' => $picsP['variants'][$sku === $watchSku ? 0 : 1]];
$picsCart = cart_priced([['sku' => 'AW-S12-42-AL-NEGRO-NEGRO-SM-GPS', 'color' => null, 'qty' => 1]], $picsFind);
expect(($picsCart['lines'][0]['image'] ?? null) === '/assets/images/products/reloj-prueba-negro-negro.webp', 'carrito: foto de la configuración de la línea', $picsCart['lines'][0] ?? null);
// Galería de miniaturas: foto del color + fotos de "En detalle" del mismo color.
$g18 = (new ProductPresenter('mark', true))->detail(product_repository()->findBySlug('iphone-18-pro'));
$gSel = $g18['client']['gallery'][$g18['selected']['color']] ?? [];
expect(count($g18['gallery']) === 3 && !str_contains(implode(' ', array_column($gSel, 'src')), '-camara') && $g18['gallery'] === $gSel && $gSel[0]['src'] === $g18['media']['image']
    && str_ends_with($gSel[1]['src'], '-frontal.webp') && str_contains($gSel[1]['alt'], 'Chip A20 Pro'), 'galería: foto del color y las de En detalle sin el primer plano de la cámara', $gSel);
expect(count($g18['client']['gallery']) === count($g18['colors']) && count(array_unique(array_column(array_merge(...$g18['client']['gallery']), 'src'))) === 12 && count($g18['slides']) === 3, 'galería: una lista por color, sin repetidas; En detalle conserva la cámara');
expect((new ProductPresenter('mark', true))->detail($normalized)['gallery'] === [] && (new ProductPresenter('mark', true))->detail($watchP)['gallery'] === [], 'galería: sin fotos o con una sola, no hay galería');
$hexedP = $validator->validateCatalog(['products' => [$hexed]])['products'][0]['product'];
$cfgHtml = view('partials/config-options', ['card' => (new ProductPresenter('mark', true))->detail($hexedP), 'uid' => 'pdp-t']);
expect(substr_count($cfgHtml, '<label class="swatch') === 5 && str_contains($cfgHtml, '--swatch: #D8C7A6') && str_contains($cfgHtml, 'swatches swatches--lg')
    && substr_count($cfgHtml, '<label class="option') === 8 + 3 + 2 + 2 + 2, 'configurador: ejes con hex en círculos, el resto en botones', substr_count($cfgHtml, 'class="swatch'));
expect(str_contains($cfgHtml, '<label class="swatch is-sold-out"') && str_contains($cfgHtml, 'title="Oliva (no disponible)"'), 'configurador: círculo sin configuración marcado y con título');
expect(preg_match('/<input[^>]*value="1" data-cfg-axis="1"[^>]* disabled>/', $cfgHtml) === 1 && preg_match('/<input[^>]*data-cfg-axis="0" checked>/', $cfgHtml) === 1,
    'configurador: lo que no está en ninguna configuración no se puede elegir', $cfgHtml);
$hexedTwo = $hexed;
$hexedTwo['variants'][] = watch_variant('AW-S12-42-AL-NEGRO-NEGRO-SM-GPS', ['Acabado de la caja' => 'Negro', 'Color de la correa' => 'Negro'], 1490000, 1540000);
$hexedTwo['options'][0]['hex'] = array_fill_keys($hexedTwo['options'][0]['values'], '#888888');
$twoHtml = view('partials/config-options', ['card' => (new ProductPresenter('mark', true))->detail($validator->validateCatalog(['products' => [$hexedTwo]])['products'][0]['product']), 'uid' => 'pdp-t']);
expect(!str_contains($twoHtml, 'title="Negro (no disponible)"') && str_contains($twoHtml, 'title="Oliva (no disponible)"') && str_contains($twoHtml, 'title="Bronce oscuro (no disponible)"'),
    'configurador: solo se tacha lo que no está en ninguna configuración');

$mark = (new ProductPresenter('mark', true))->card($normalized, 'test');
expect($mark !== null && count($mark['colors']) === 2, 'mark: muestra los 2 colores');
expect($mark['colors'][1]['available'] === false, 'mark: color agotado marcado');
expect($mark['options'][1]['available'] === false, 'mark: capacidad agotada marcada');
expect($mark['current']['available'] === true && $mark['current']['cash'] === 1000000, 'mark: selección inicial = variante disponible más barata');
$soldOutEntry = $mark['client']['m']['0|1'];
expect($soldOutEntry['cta'] === ProductPresenter::CTA_ASK, 'mark: agotado cambia el botón', $soldOutEntry['cta']);
expect(str_contains(rawurldecode($soldOutEntry['wa']), 'quiero saber cuándo habrá disponibilidad del Teléfono Prueba Azul 256 GB.'), 'mark: mensaje de agotado sin precios', rawurldecode($soldOutEntry['wa']));
expect(!str_contains(rawurldecode($soldOutEntry['wa']), '$'), 'mark: mensaje de agotado no lleva precios');

$markHtml = view('partials/color-swatches', ['card' => $mark, 'uid' => 't', 'size' => 'lg']);
expect(!str_contains($markHtml, 'disabled') && str_contains($markHtml, '<label class="swatch is-sold-out"') && str_contains($markHtml, '<label class="option is-sold-out"'),
    'mark: color y capacidad agotados se ven tachados y se pueden elegir', $markHtml);

$hide = (new ProductPresenter('hide', true))->card($normalized, 'test');
expect($hide !== null && count($hide['colors']) === 1 && count($hide['options']) === 1, 'hide: oculta color y capacidad agotados');

$show = (new ProductPresenter('show', true))->card($normalized, 'test');
expect($show['client']['m']['1|1']['available'] === true, 'show: ignora la disponibilidad');

$allSold = product(['available' => false]);
$allSold = $validator->validateCatalog(['products' => [$allSold]])['products'][0]['product'];
$card = (new ProductPresenter('mark', true))->card($allSold, 'test');
expect($card['all_sold_out'] === true && $card['current']['cta'] === ProductPresenter::CTA_ASK, 'todo agotado: tarjeta "Agotado" y "Preguntar por disponibilidad"');
expect($card['current']['cash_f'] === '$1.000.000', 'todo agotado: los precios siguen visibles');
expect((new ProductPresenter('hide', true))->card($allSold, 'test') === null, 'hide + todo agotado: no aparece en el listado');
$detail = (new ProductPresenter('hide', true))->detail($allSold);
expect($detail['all_sold_out'] === true, 'hide + todo agotado: el detalle sigue respondiendo (enlace compartido)');

$colorPrice = product();
$colorPrice['colors'][1]['available'] = true;
$colorPrice['variants'][] = ['sku' => 'TP-128-R', 'storage' => '128 GB', 'color' => 'Rojo', 'price_cash' => 1100000, 'price_gateway' => 1136000];
$colorPrice = $validator->validateCatalog(['products' => [$colorPrice]])['products'][0]['product'];
$card = (new ProductPresenter('mark', true))->card($colorPrice, 'test');
expect($card['client']['m']['1|0']['cash'] === 1100000 && $card['client']['m']['0|0']['cash'] === 1000000, 'precio propio por color (como Borgoña)');
expect($card['from'] === true, '"Desde" cuando hay precios distintos');

// Slides por color: foto propia del color, si no la general ("image"), si no la silueta.
$specReport = $validator->validateSpecs(['products' => ['telefono-prueba' => ['slides' => [
    ['title' => 'Uno', 'images' => ['Rojo' => '/assets/images/products/telefono-prueba-rojo-uno.webp']],
    ['title' => 'Dos', 'image' => '/assets/images/products/telefono-prueba-dos.webp', 'images' => ['Rojo' => '/assets/images/products/telefono-prueba-rojo-dos.webp']],
    ['title' => 'Tres', 'images' => ['Verde' => '/assets/images/products/telefono-prueba-verde-tres.webp']],
]]]], [$colorPrice['slug']], [$colorPrice['slug'] => ['Azul', 'Rojo']]);
expect(count($specReport['warnings']) === 1, 'slides: foto para un color que el producto no tiene = advertencia', $specReport['warnings']);
$badName = $validator->validateSpecs(['products' => ['telefono-prueba' => ['slides' => [
    ['title' => 'Uno', 'image' => '/assets/images/products/IMG_0042.webp'],
    ['title' => 'Dos', 'images' => ['Rojo' => '/assets/images/products/rojo-trasera.webp']],
    ['title' => 'Tres', 'image' => '/assets/images/products/telefono-prueba-azul-camara.webp'],
]]]], [$colorPrice['slug']], [$colorPrice['slug'] => ['Azul', 'Rojo']]);
expect(count($badName['warnings']) === 2, 'fotos: nombre sin el formato slug-color-toma.webp = advertencia SEO', $badName['warnings']);
$withSlides = $colorPrice + ['specs' => [], 'specs_status' => 'verificado'];
$withSlides['slides'] = $specReport['specs']['telefono-prueba']['slides'] ?? [];
$slides = (new ProductPresenter('mark', true))->detail($withSlides)['client']['slides'];
expect(array_column($slides, 'byColor') === [
    [null, '/assets/images/products/telefono-prueba-rojo-uno.webp'],
    ['/assets/images/products/telefono-prueba-dos.webp', '/assets/images/products/telefono-prueba-rojo-dos.webp'],
    [null, null],
], 'slides: foto por color, con la general como respaldo', $slides);

// --- Envío, formato, WhatsApp, escape, rutas --------------------------------------
$under = shipping_info(93000, 97000);
expect($under['label'] === 'Envío: $15.000' && $under['cost_cash'] === 15000 && $under['cost_gateway'] === 15000, 'envío: adaptador bajo el umbral paga $15.000', $under);
$part = shipping_info(149000, 152000);
expect($part['cost_cash'] === 15000 && $part['cost_gateway'] === 0, 'envío: cobra solo en el método que no llega al umbral', $part);
expect(delivery_label() === '2 a 5 días hábiles', 'envío: plazo de entrega', delivery_label());
expect(shipping_info(149000, 152000)['partial'] === true, 'envío: cumple solo con pasarela');
expect(shipping_info(150000, 155000)['free'] === true, 'envío: umbral exacto = gratis');
expect(format_price(4650000) === '$4.650.000', 'formato COP con puntos de miles');
expect(str_starts_with(whatsapp_link('Hola $1'), 'https://wa.me/573208082188?text=Hola%20%241'), 'whatsapp_link con rawurlencode');
expect(mb_strlen(rawurldecode(explode('text=', whatsapp_link(str_repeat('a', 900)))[1])) <= 500, 'mensaje de WhatsApp limitado a 500 caracteres');
expect(color_slug('Azul Glaciar') === 'azul-glaciar' && color_slug('Púrpura Ñandú') === 'purpura-nandu', 'color_slug sin tildes ni espacios');
$waText = rawurldecode($mark['client']['m']['0|0']['wa']);
expect(str_ends_with($waText, '/productos/telefono-prueba?color=azul'), 'WhatsApp: el mensaje termina con el enlace del producto y su color (vista previa con foto)', $waText);
expect(e('<script>"x"</script>') === '&lt;script&gt;&quot;x&quot;&lt;/script&gt;', 'e() escapa HTML y comillas');
expect(e_todo('NIT [por completar]') === 'NIT <mark class="todo">[por completar]</mark>', 'e_todo resalta lo pendiente');
expect(normalize_request_path('/productos/../app/config.php') === null, 'ruta con .. rechazada');
expect(normalize_request_path('/productos//iphone-17') === '/productos/iphone-17', 'barras dobles normalizadas');
expect(normalize_request_path('/%09/otro-sitio.com/') === null, 'ruta con tab rechazada (sin redirección a otro sitio)');
$siteHost = strtolower((string) parse_url((string) config('site_url'), PHP_URL_HOST));
expect(!str_ends_with($siteHost, '.hostingersite.com') || is_noindex(), 'noindex activo mientras site_url sea el dominio temporal');

// --- Texto bajo el título del catálogo --------------------------------------------
expect(str_contains(catalog_lede('iphone', null), 'iPhone') && str_ends_with(catalog_lede('iphone', null), 'Originales, con 1 año de garantía directa y envío gratis a toda Colombia.'), 'catálogo: texto de iPhone con garantía de 1 año', catalog_lede('iphone', null));
expect(str_contains(catalog_lede('airpods', null), '3 meses de garantía'), 'catálogo: AirPods con garantía de accesorios', catalog_lede('airpods', null));
expect(catalog_lede('iphone', 'apple') === catalog_lede('iphone', null) && str_contains(catalog_lede(null, 'samsung'), 'Galaxy') && catalog_lede(null, null) !== '', 'catálogo: categoría, marca y general');
expect(str_ends_with(catalog_lede(null, null, [product()]), 'Originales, con garantía directa y envío gratis a toda Colombia.') && !str_contains(catalog_lede(null, 'apple'), '1 año'), 'catálogo: sin categoría no promete un plazo de garantía');
$generic = product(['slug' => 'cargador-prueba', 'brand' => 'generico', 'category' => 'adaptadores']);
expect(brand_label('generico') === 'Genérico' && brand_label('apple') === 'Apple' && !brand_is_original('generico') && brand_is_original('apple') && brand_is_original('nicols'), 'marcas: genérico con etiqueta y sin original');
expect(catalog_lede(null, null, [product(), $generic]) === config('catalog_lede') . ' Con garantía directa y envío gratis a toda Colombia.', 'catálogo: sin categoría y con un genérico no dice Originales', catalog_lede(null, null, [product(), $generic]));
expect(str_ends_with(catalog_lede('accesorios', null, [$generic]), 'Con 3 meses de garantía directa y envío gratis a toda Colombia.') && !str_contains(catalog_lede('accesorios', null, [$generic]), 'Originales'), 'catálogo: Accesorios con un genérico no dice Originales', catalog_lede('accesorios', null, [$generic]));
expect(!str_contains(catalog_lede(null, null), 'Originales') && !str_contains(catalog_lede('accesorios', null), 'Originales') && str_contains(catalog_lede('iphone', null), 'Originales'), 'catálogo real: el cargador genérico quita Originales de /productos y Accesorios, no de iPhone');
$ledes = array_map(static fn (string $c): string => catalog_lede($c, null), nav_category_keys());
expect(count(array_unique($ledes)) === count($ledes) && !str_contains(implode(' ', $ledes), 'IVA'), 'catálogo: un texto propio por categoría', $ledes);
$catTitles = array_map('category_seo_title', nav_category_keys());
expect(category_seo_title('airpods') === 'AirPods originales: precio en Colombia' && category_seo_title('otra') === 'otra originales en Colombia'
    && max(array_map('mb_strlen', $catTitles)) <= 49, 'catálogo: título SEO por categoría (cabe con la marca en 65)', $catTitles);

// --- Logo del header ---------------------------------------------------------------
$headerMark = logo_mark_3d('brand__mark');
preg_match_all('#/assets/(images/brand/logo-3d-mark-\d+\.webp)\?v=[1-9]\d* [123]x#', $headerMark, $found);
$missing = array_filter($found[1], static fn (string $file): bool => !is_file(PUBLIC_PATH . '/assets/' . $file));
expect(count($found[1]) === 3 && $missing === [] && str_contains($headerMark, 'alt=""'), 'logo 3D del header: 1x/2x/3x existen y es decorativo', $found[1]);

// --- Fotos del hero ------------------------------------------------------------------
$heroSlide = static fn (array $image): array => [
    'id' => 'prueba', 'type' => 'image', 'tab' => 'Prueba', 'title' => 'Prueba', 'subtitle' => 'Prueba',
    'cta' => ['label' => 'Ver', 'href' => '/productos'], 'image' => $image,
];
$heroSrc = ['src' => '/assets/images/hero/a.webp', 'width' => 2400, 'height' => 1350];
expect(hero_slide_problem($heroSlide($heroSrc + ['fit' => 'cutout', 'mobile' => ['src' => '/assets/images/hero/a-movil.webp']])) === null, 'hero: recorte con versión móvil aceptado');
expect(hero_slide_problem($heroSlide($heroSrc + ['fit' => 'stretch'])) !== null, 'hero: fit desconocido rechazado');
expect(hero_slide_problem($heroSlide($heroSrc + ['mobile' => ['src' => 'https://otro.com/a.webp']])) !== null, 'hero: imagen móvil externa rechazada');

// --- SPIKE Wompi ---------------------------------------------------------------------
use Taptop\Payments\Wompi;

expect(
    Wompi::integritySignature('TT-A-1', 459000000, 'COP', 'secreto') === hash('sha256', 'TT-A-1459000000COPsecreto'),
    'Wompi: firma = SHA-256 de referencia + centavos + moneda + secreto'
);
$wompiRef = 'TT-IP18PM-256-BUR-0123456789';
expect(Wompi::skuFromReference($wompiRef) === 'IP18PM-256-BUR', 'Wompi: referencia vieja conserva el SKU', $wompiRef);
expect(Wompi::skuFromReference('otra-tienda-123') === null, 'Wompi: referencia ajena rechazada');
$ref = Wompi::newReference();
expect(preg_match('/^TT-[0-9A-F]{12}$/D', $ref) === 1 && Wompi::skuFromReference($ref) === null, 'Wompi: referencia nueva sin datos del producto', $ref);
$tmpOrders = tempnam(sys_get_temp_dir(), 'tt-orders');
order_save($ref, ['source' => 'carrito', 'lines' => [], 'gateway' => 817000, 'cash' => 790000, 'shipping' => [], 'created_at' => 'x', 'mail' => null], $tmpOrders);
expect(order_find($ref, $tmpOrders)['gateway'] === 817000 && order_find('TT-000000000000', $tmpOrders) === null, 'pedido: se guarda y se encuentra por referencia');
expect(order_claim_mail($ref, $tmpOrders) === true && order_claim_mail($ref, $tmpOrders) === false, 'pedido: el correo solo se reclama una vez');
order_finish_mail($ref, false, $tmpOrders);
expect(order_claim_mail($ref, $tmpOrders) === true, 'pedido: si el envío falla, se puede reintentar');
order_finish_mail($ref, true, $tmpOrders);
expect(order_claim_mail($ref, $tmpOrders) === false && order_find($ref, $tmpOrders)['mail']['status'] === 'sent', 'pedido: enviado no se reenvía');
expect(Wompi::skuFromReference("TT-APP3-0123456789\n") === null, 'Wompi: referencia con salto de línea final rechazada');
expect(order_mark_cart_cleared($ref, $tmpOrders) === true && order_mark_cart_cleared($ref, $tmpOrders) === false && is_string(order_find($ref, $tmpOrders)['cart_cleared_at'] ?? null), 'pedido: el carrito se vacía una sola vez por pedido');
expect(order_mark_cart_cleared('TT-000000000000', $tmpOrders) === false, 'pedido: sin pedido no se vacía el carrito');
expect(!is_file($tmpOrders . '.tmp') && is_file($tmpOrders . '.lock'), 'almacén: escritura atómica sin temporal sobrante, bloqueo en archivo aparte');
$keep = Wompi::newReference();
order_save($keep, ['source' => 'carrito', 'gateway' => 1], $tmpOrders);
$threw = false;
try {
    order_save(Wompi::newReference(), ['shipping' => ['name' => "\xB1\x31"]], $tmpOrders);
} catch (Throwable $e) {
    $threw = true;
}
expect($threw && order_find($keep, $tmpOrders)['gateway'] === 1, 'pedido: si falla la codificación, el almacén no se borra');
$threw = false;
try {
    json_store_update($tmpOrders, static function (array &$state): void { throw new RuntimeException('a mitad'); });
} catch (RuntimeException) {
    $threw = true;
}
expect($threw && order_find($keep, $tmpOrders)['gateway'] === 1 && order_save($keep, ['gateway' => 2], $tmpOrders) === null && order_find($keep, $tmpOrders)['gateway'] === 2, 'almacén: un error libera el bloqueo y se puede volver a escribir (rename sobre el archivo existente)');
$missingStore = sys_get_temp_dir() . '/tt-no-existe-' . bin2hex(random_bytes(4)) . '.json';
expect(order_find($ref, $missingStore) === null && !is_file($missingStore . '.lock'), 'almacén: leer un archivo que no existe = vacío, sin crear nada');
unlink($tmpOrders);
@unlink($tmpOrders . '.lock');
$testWompi = new Wompi('pub_test_x', 'test_integrity_y');
parse_str((string) parse_url($testWompi->checkoutUrl('TT-A-1', 100, 'http://localhost/pago/resultado'), PHP_URL_QUERY), $checkoutQuery);
expect(
    $testWompi->isSandbox() && $checkoutQuery['amount-in-cents'] === '100' && $checkoutQuery['signature:integrity'] === Wompi::integritySignature('TT-A-1', 100, 'COP', 'test_integrity_y'),
    'Wompi: URL del checkout lleva monto y firma',
    $checkoutQuery
);
expect(Wompi::fromConfig(['public_key' => 'pub_test_x', 'integrity_secret' => '']) === null, 'Wompi: sin secreto de integridad no se activa');
$wompiEvent = [
    'event' => 'transaction.updated',
    'data' => ['transaction' => ['id' => '1-2-3', 'status' => 'APPROVED', 'amount_in_cents' => 459000000]],
    'signature' => ['properties' => ['transaction.id', 'transaction.status', 'transaction.amount_in_cents'], 'checksum' => hash('sha256', '1-2-3APPROVED4590000001700000000secreto')],
    'timestamp' => 1700000000,
];
expect(Wompi::eventIsAuthentic($wompiEvent, 'secreto'), 'Wompi webhook: evento con firma válida aceptado');
$wompiTampered = $wompiEvent;
$wompiTampered['data']['transaction']['amount_in_cents'] = 100;
expect(!Wompi::eventIsAuthentic($wompiTampered, 'secreto'), 'Wompi webhook: monto alterado rechazado');
expect(!Wompi::eventIsAuthentic($wompiEvent, 'otro') && !Wompi::eventIsAuthentic($wompiEvent, ''), 'Wompi webhook: secreto distinto o vacío rechazado');

// --- Carrito ---------------------------------------------------------------
expect(cart_parse('') === [] && cart_parse('{roto') === [] && cart_parse('"x"') === [], 'carrito: cookie vacía o rota = carrito vacío');
expect(cart_parse('[["IP18PM-256-BUR","Borgoña",99]]') === [['sku' => 'IP18PM-256-BUR', 'color' => 'Borgoña', 'qty' => 5]], 'carrito: qty recortada a 5');
expect(count(cart_parse(json_encode(array_map(static fn ($i) => ["SKU-$i", null, 1], range(1, 50))))) === 10, 'carrito: máximo 10 líneas');
expect(cart_parse('[["<b>x</b>",null,1],["APP3",null,1],["APP3",null,2]]') === [['sku' => 'APP3', 'color' => null, 'qty' => 3]], 'carrito: sku inválido descartado y duplicados fusionados');
$cartLines = cart_add(cart_add([], 'IP18PM-256-BUR', 'Borgoña'), 'APP3', 'Blanco');
$priced = cart_priced($cartLines);
$bur = find_product_by_sku('IP18PM-256-BUR')['variant'];
$app3 = find_product_by_sku('APP3')['variant'];
expect($priced['gateway'] === $bur['price_gateway'] + $app3['price_gateway'] && $priced['cash'] === $bur['price_cash'] + $app3['price_cash'] && $priced['count'] === 2, 'carrito: totales desde el catálogo', $priced);
expect($priced['total_gateway'] === $priced['gateway'] && $priced['total_cash'] === $priced['cash'], 'carrito: sobre el umbral el envío es gratis', $priced);
$cheapPriced = cart_priced([['sku' => 'APL-ADAPT-NONFC', 'color' => null, 'qty' => 1]]);
expect($cheapPriced['total_gateway'] === $cheapPriced['gateway'] + 15000 && $cheapPriced['total_cash'] === $cheapPriced['cash'] + 15000 && $cheapPriced['count'] === 1 && str_contains(wa_message_cart($cheapPriced), 'Envío — $15.000') && str_contains(wa_message_cart($cheapPriced), 'Total por transferencia: ' . format_price($cheapPriced['cash'] + 15000)), 'carrito: bajo el umbral suma $15.000 al total y al mensaje de WhatsApp', $cheapPriced);
$emptyPriced = cart_priced([], static fn (string $sku): ?array => null);
expect($emptyPriced['total_gateway'] === 0 && $emptyPriced['total_cash'] === 0, 'carrito: vacío no cobra envío', $emptyPriced);
$mailFee = order_email('TT-1', ['gateway' => 104000, 'shipping_fee' => 15000, 'lines' => []], ['amount_in_cents' => 10400000]);
expect(str_contains($mailFee['body'], 'Envío: $15.000') && !str_contains($mailFee['subject'], 'Revisar'), 'correo: muestra el envío cobrado', $mailFee);
expect(cart_priced([['sku' => 'NO-EXISTE', 'color' => null, 'qty' => 1]])['lines'] === [], 'carrito: sku fuera del catálogo omitido');
expect(cart_priced([['sku' => 'AW-S12-42', 'color' => null, 'qty' => 1]])['lines'] === [], 'carrito: SKU viejo del Series 12 se descarta');
expect(cart_set_qty($cartLines, 0, 0) === [['sku' => 'APP3', 'color' => 'Blanco', 'qty' => 1]], 'carrito: qty 0 quita la línea');
expect(cart_parse(cart_encode($cartLines)) === $cartLines, 'carrito: cookie ida y vuelta (con tildes)');
$waCart = wa_message_cart($priced);
expect(str_contains($waCart, '• 1 × AirPods Pro 3 Blanco — ' . format_price($app3['price_cash'])) && str_ends_with($waCart, 'Total por transferencia: ' . format_price($priced['cash'])), 'carrito: mensaje de WhatsApp con detalle y total por transferencia', $waCart);
$fakeFind = static fn (string $sku): ?array => ['TP-128' => ['product' => $normalized, 'variant' => $normalized['variants'][0]], 'TP-256' => ['product' => $normalized, 'variant' => $normalized['variants'][1]]][$sku] ?? null;
$soldOut = cart_priced([['sku' => 'TP-128', 'color' => 'Azul', 'qty' => 1], ['sku' => 'TP-256', 'color' => 'Azul', 'qty' => 2]], $fakeFind);
expect($soldOut['lines'][1]['available'] === false && $soldOut['gateway'] === 1033000 && $soldOut['count'] === 1 && $soldOut['has_unavailable'], 'carrito: agotado se muestra pero no suma', $soldOut);
$ordered = array_column(sold_out_last([['slug' => 'a', 'all_sold_out' => true], ['slug' => 'b', 'all_sold_out' => false], ['slug' => 'c', 'all_sold_out' => true], ['slug' => 'd', 'all_sold_out' => false]]), 'slug');
expect($ordered === ['b', 'd', 'a', 'c'], 'listado: agotados al final sin cambiar el orden del resto', $ordered);

$site = (string) config('site_url');
expect(request_is_same_origin(['HTTP_ORIGIN' => rtrim($site, '/')]), 'POST: mismo origen aceptado');
expect(!request_is_same_origin(['HTTP_ORIGIN' => 'https://otro-sitio.com']), 'POST: otro origen rechazado');
expect(request_is_same_origin(['HTTP_REFERER' => rtrim($site, '/') . '/carrito']), 'POST: sin Origin, Referer propio aceptado');
expect(!request_is_same_origin([]), 'POST: sin Origin ni Referer rechazado');
expect(!request_is_same_origin(['HTTP_ORIGIN' => rtrim($site, '/') . '.evil.com']), 'POST: host que solo empieza igual rechazado');
$noColorLine = cart_priced([['sku' => 'APL-PENCIL-PRO', 'color' => null, 'qty' => 1]])['lines'][0];
expect(array_key_exists('image', $noColorLine) && is_string($noColorLine['kind'] ?? null) && preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($noColorLine['hex'] ?? '')) === 1, 'carrito: línea trae kind y hex para la silueta si no hay foto', $noColorLine);

// --- Datos de envío ----------------------------------------------------------
$okForm = ['nombre' => 'Ana Pérez', 'cedula' => '1020304050', 'celular' => '+57 300 123 4567', 'correo' => 'ana@example.com', 'departamento' => 'Antioquia', 'ciudad' => 'Medellín', 'direccion' => 'Cra 43A # 1-50', 'barrio' => 'El Poblado', 'notas' => '', 'acepta' => '1'];
$v = shipping_form_validate($okForm);
expect($v['errors'] === [] && $v['data']['celular'] === '3001234567' && !isset($v['data']['acepta']), 'envío: formulario válido y celular normalizado', $v);
expect(isset(shipping_form_validate(['celular' => '12345'] + $okForm)['errors']['celular']), 'envío: celular inválido');
expect(isset(shipping_form_validate(['cedula' => '12a'] + $okForm)['errors']['cedula']), 'envío: cédula inválida');
expect(isset(shipping_form_validate(['correo' => 'ana@'] + $okForm)['errors']['correo']), 'envío: correo inválido');
expect(isset(shipping_form_validate(['departamento' => 'Narnia'] + $okForm)['errors']['departamento']) && count(colombia_departments()) === 33, 'envío: departamento fuera de la lista rechazado (32 + Bogotá D.C.)');
expect(isset(shipping_form_validate(array_diff_key($okForm, ['acepta' => 1]))['errors']['acepta']), 'envío: sin aceptar la política no continúa');
expect(isset(shipping_form_validate(['nombre' => ['x']] + $okForm)['errors']['nombre']), 'envío: campo con arreglo en vez de texto rechazado sin error PHP');
$badUtf8 = shipping_form_validate(['barrio' => "El Pobl\xB1do"] + $okForm);
expect(isset($badUtf8['errors']['barrio']) && $badUtf8['data']['barrio'] === '', 'envío: texto con UTF-8 inválido rechazado (no llega al pedido)', $badUtf8['errors']);
expect(checkout_fallback_url(['origen' => 'carrito'], false) === '/carrito' && checkout_fallback_url(['origen' => 'carrito'], true) === '/carrito?cambio=1', 'envío: sin nada que cobrar, el carrito vuelve a /carrito');
expect(checkout_fallback_url(['producto' => 'airpods-pro-3', 'sku' => 'NO'], false) === '/productos/airpods-pro-3' && checkout_fallback_url(['producto' => 'airpods-pro-3'], true) === '/productos/airpods-pro-3?cambio=1', 'envío: Comprar ahora sin nada que cobrar vuelve al producto (con ?cambio=1 si cambió)');
expect(checkout_fallback_url(['producto' => '../x'], false) === null && checkout_fallback_url(['producto' => 'no-existe-zz'], false) === null && checkout_fallback_url(['producto' => ['x']], false) === null && checkout_fallback_url([], false) === null, 'envío: entrada basura = 404');
expect(str_contains(content_security_policy(true), "form-action 'self' https://checkout.wompi.co;") && str_contains(content_security_policy(false), "form-action 'self';"), 'CSP: form-action permite el checkout de Wompi solo con Wompi activo');
expect(wompi() === null || str_contains(content_security_policy(), 'form-action \'self\' https://checkout.wompi.co'), 'CSP: con la configuración actual de Wompi, form-action lo incluye');
$cspNow = content_security_policy(false);
expect(str_contains($cspNow, "'strict-dynamic'") && str_contains($cspNow, "'nonce-" . csp_nonce() . "'") && preg_match("/script-src[^;]*'self'/", $cspNow) !== 1, 'CSP: script-src estricta (nonce + strict-dynamic, sin lista de hosts)', $cspNow);
expect(str_contains($cspNow, "require-trusted-types-for 'script'") && str_contains($cspNow, "object-src 'none'") && str_contains($cspNow, "base-uri 'self'"), 'CSP: Trusted Types, object-src y base-uri', $cspNow);
$cfgEnv = config('environment');
$cfgWompi = config('wompi');
$cfgMail = config('mail');
config_override('environment', 'production');
config_override('wompi', ['public_key' => 'pub_prod_x', 'integrity_secret' => 'prod_integrity_x']);
config_override('mail', ['transport' => 'file', 'username' => 'u', 'password' => 'p']);
$mailBlocker = static fn (): bool => (bool) array_filter(deploy_blockers(), static fn (string $b): bool => str_contains($b, 'correo SMTP de pedidos'));
$blockFile = $mailBlocker();
config_override('mail', ['transport' => 'smtp', 'username' => 'u', 'password' => '']);
$blockNoPass = $mailBlocker();
config_override('mail', ['transport' => 'smtp', 'username' => 'u', 'password' => 'p']);
$blockOk = $mailBlocker();
config_override('environment', 'staging');
config_override('mail', ['transport' => 'file', 'username' => '', 'password' => '']);
$blockStaging = $mailBlocker();
config_override('environment', 'production');
config_override('wompi', []);
$blockNoWompi = $mailBlocker();
config_override('environment', $cfgEnv);
config_override('wompi', $cfgWompi);
config_override('mail', $cfgMail);
expect($blockFile && $blockNoPass && !$blockOk && !$blockStaging && !$blockNoWompi, 'despliegue: con Wompi en producción exige SMTP con usuario y contraseña', compact('blockFile', 'blockNoPass', 'blockOk', 'blockStaging', 'blockNoWompi'));
$single = checkout_items(['producto' => 'airpods-pro-3', 'sku' => 'APP3', 'color' => 'Blanco']);
expect($single !== null && $single['source'] === 'producto' && $single['priced']['gateway'] === 776000, 'envío: Comprar ahora arma un pedido de un producto', $single);
expect(checkout_items(['producto' => 'airpods-pro-3', 'sku' => 'NO']) === null, 'envío: sku que no es del producto = sin pedido');
expect(checkout_items(['producto' => ['x'], 'sku' => 'APP3']) === null, 'envío: producto con arreglo = sin pedido');
expect(str_starts_with((string) buy_path('airpods-pro-3', 'APP3', 'Blanco'), '/pago/envio?') || wompi() === null, 'Comprar ahora lleva a la página de envío');

// --- Correo del pedido -------------------------------------------------------
use Taptop\Mail\SmtpMailer;

$msg = SmtpMailer::buildMessage('servicioalcliente@taptopmobile.com', 'Taptop Mobile', 'servicioalcliente@taptopmobile.com', 'Pedido pagado TT-1 · $817.000', "Línea 1\n.línea con punto", 'ana@example.com');
expect(str_contains($msg, "Subject: =?UTF-8?B?") && str_contains($msg, "Reply-To: ana@example.com\r\n") && str_contains($msg, "Content-Transfer-Encoding: base64\r\n"), 'correo: cabeceras y asunto UTF-8', $msg);
$threw = false;
try { SmtpMailer::buildMessage('a@b.co', 'X', "a@b.co\r\nBcc: x@y.co", 'Hola', 'x'); } catch (InvalidArgumentException) { $threw = true; }
expect($threw, 'correo: saltos de línea en cabeceras rechazados (sin inyección)');
$mailOrder = ['source' => 'carrito', 'lines' => cart_priced(cart_add([], 'APP3', 'Blanco'))['lines'], 'gateway' => 817000, 'cash' => 790000, 'shipping' => $v['data'], 'created_at' => 'x', 'mail' => null];
$mail = order_email('TT-ABCDEF123456', $mailOrder, ['id' => '1-2-3', 'payment_method_type' => 'CARD', 'amount_in_cents' => 81700000]);
expect(str_contains($mail['subject'], 'TT-ABCDEF123456') && str_contains($mail['body'], 'El Poblado') && str_contains($mail['body'], '1 × AirPods Pro 3'), 'correo: pedido con datos de envío y productos', $mail);
expect(str_starts_with(order_email('TT-ABCDEF123456', $mailOrder, ['id' => '1', 'amount_in_cents' => 100])['subject'], '⚠'), 'correo: monto distinto avisa en el asunto');

expect(str_starts_with(order_email('TT-ABCDEF123456', ['gateway' => 1000] + $mailOrder, ['id' => '1', 'amount_in_cents' => 100099])['subject'], '⚠'), 'correo: centavos sobrantes cuentan como monto distinto');
expect(str_contains(order_email('TT-ABCDEF123456', ['acepto_datos_at' => '2026-10-22T10:00:00-05:00'] + $mailOrder, ['id' => '1', 'amount_in_cents' => 81700000])['body'], 'Aceptó tratamiento de datos: 2026-10-22'), 'correo: fecha de autorización del nivel superior del pedido');

$mailDir = sys_get_temp_dir() . '/taptop-mail-' . bin2hex(random_bytes(4));
$ordersTmp = $mailDir . '-orders.json';
config_override('mail.transport', 'file');
config_override('mail.dir', $mailDir);
order_save('TT-ABCDEF123456', $mailOrder, $ordersTmp);
$approved = ['id' => '1-2-3', 'status' => 'APPROVED', 'payment_method_type' => 'CARD', 'amount_in_cents' => 81700000];
$notify1 = order_notify_if_approved('TT-ABCDEF123456', $approved, $ordersTmp);
$notify2 = order_notify_if_approved('TT-ABCDEF123456', $approved, $ordersTmp);
expect($notify1 && $notify2 && count(glob($mailDir . '/*.eml') ?: []) === 1 && (order_find('TT-ABCDEF123456', $ordersTmp)['mail']['status'] ?? null) === 'sent', 'correo: dos avisos, un solo correo (ambos sin pendientes)', glob($mailDir . '/*'));
order_save('TT-SENDING000001', $mailOrder, $ordersTmp);
order_claim_mail('TT-SENDING000001', $ordersTmp);
expect(order_notify_if_approved('TT-SENDING000001', $approved, $ordersTmp) === false, 'correo: con otro envío en curso queda pendiente (el webhook pide reintento)');
$eml = (string) file_get_contents((glob($mailDir . '/*.eml') ?: [''])[0]);
expect(str_contains($eml, "\r\nReply-To: ana@example.com\r\n") && str_contains($eml, 'To: ' . config('orders_email')), 'correo: archivo con destino y Reply-To al cliente');
order_save('TT-DECLINED00001', $mailOrder, $ordersTmp);
$notifyDeclined = order_notify_if_approved('TT-DECLINED00001', ['status' => 'DECLINED'] + $approved, $ordersTmp);
$notifyMissing = order_notify_if_approved('TT-NOEXISTE0001', $approved, $ordersTmp);
expect($notifyDeclined && $notifyMissing && count(glob($mailDir . '/*.eml') ?: []) === 1, 'correo: no aprobado o sin pedido no envía (y no queda pendiente)');
config_override('mail.transport', 'smtp');
config_override('mail.username', '');
order_save('TT-NOCREDS000001', $mailOrder, $ordersTmp);
expect(send_mail('x@example.com', 'Hola', 'x') === false, 'correo: SMTP sin credenciales devuelve false');
$notifyNoCreds = order_notify_if_approved('TT-NOCREDS000001', $approved, $ordersTmp);
expect($notifyNoCreds === false && order_find('TT-NOCREDS000001', $ordersTmp)['mail'] === null, 'correo: sin credenciales devuelve false y el pedido queda para reintentar');
config_override('mail.transport', 'file');
foreach (glob($mailDir . '/*') ?: [] as $f) { @unlink($f); }
@rmdir($mailDir);
@unlink($ordersTmp);
@unlink($ordersTmp . '.lock');

// --- Resultado del pago --------------------------------------------------------
$resOrder = ['source' => 'carrito', 'lines' => cart_priced(cart_add([], 'APP3', 'Blanco'))['lines'], 'gateway' => 817000, 'cash' => 790000, 'shipping' => $v['data'], 'created_at' => 'x', 'mail' => null];
$resTx = ['status' => 'APPROVED', 'amount_in_cents' => 81700000, 'payment_method_type' => 'CARD'];
$rv = payment_result_view('TT-ABCDEF123456', $resTx, $resOrder);
expect($rv['amount_matches'] === true && $rv['clear_cart'] === true && count($rv['lines']) === 1 && $rv['wa_link'] === null && !str_contains(json_encode($rv), 'El Poblado'), 'resultado: carrito aprobado coincide, vacía carrito y no muestra datos de envío', $rv);
$rv = payment_result_view('TT-ABCDEF123456', ['status' => 'DECLINED'] + $resTx, $resOrder);
expect($rv['clear_cart'] === false && $rv['wa_link'] !== null && str_contains($rv['wa_link'], rawurlencode('Total por transferencia')) && str_contains($rv['back_url'], '/carrito'), 'resultado: rechazado conserva carrito y ofrece WhatsApp', $rv);
$rv = payment_result_view('TT-ABCDEF123456', $resTx, ['source' => 'producto'] + $resOrder);
expect($rv['clear_cart'] === false && $rv['amount_matches'] === true, 'resultado: compra directa no vacía el carrito');
$rv = payment_result_view('TT-APP3-0123456789', ['amount_in_cents' => 77600000] + $resTx, null);
expect($rv['amount_matches'] === true && count($rv['lines']) === 1 && str_contains($rv['lines'][0]['label'], 'AirPods Pro 3') && $rv['clear_cart'] === false, 'resultado: referencia vieja usa el SKU', $rv);
$rv = payment_result_view('TT-ABCDEF123456', ['amount_in_cents' => 81700099] + $resTx, $resOrder);
expect($rv['amount_matches'] === false, 'resultado: centavos distintos no coinciden');
expect(expected_amount_for('TT-ABCDEF123456', $resOrder) === 81700000 && expected_amount_for('TT-APP3-0123456789', null) === 77600000 && expected_amount_for('TT-ABCDEF123456', null) === null, 'monto esperado: pedido, SKU viejo y desconocido');

// --- SEO de ficha ---
$seo = $validator->validateCatalog(['products' => [product(['seo_title' => 'Teléfono Prueba precio en Colombia', 'seo_description' => 'Compra el Teléfono Prueba {precio}.', 'seo_intro' => 'Intro corta.'])]])['products'][0]['product'];
expect($seo['seo_title'] === 'Teléfono Prueba precio en Colombia' && $seo['seo_intro'] === 'Intro corta.', 'seo: campos opcionales se conservan');
$plainSeo = $validator->validateCatalog(['products' => [product()]])['products'][0]['product'];
expect($plainSeo['seo_title'] === null && $plainSeo['seo_description'] === null && $plainSeo['seo_intro'] === null, 'seo: sin campos quedan null');
expect($validator->validateCatalog(['products' => [product(['seo_title' => str_repeat('a', 61)])]])['products'][0]['product'] === null, 'seo: título > 60 es error');
expect($validator->validateCatalog(['products' => [product(['seo_intro' => 'Desde {precio}'])]])['products'][0]['product'] === null, 'seo: {precio} solo en seo_description');
expect(product_seo_title($seo) === 'Teléfono Prueba precio en Colombia | ' . config('business_name'), 'seo: título propio + marca si cabe');
expect(product_seo_title($plainSeo) === 'Teléfono Prueba precio en Colombia | ' . config('business_name'), 'seo: sin campo = plantilla de hoy');
expect(str_contains(product_seo_description($seo), 'por ' . format_price(1033000)) && !str_contains(product_seo_description($seo), '{precio}'), 'seo: {precio} = desde precio en línea');
$noPrice = $seo; foreach ($noPrice['variants'] as &$v0) { $v0['price_gateway'] = 0; } unset($v0);
expect(product_seo_description($noPrice) === 'Compra el Teléfono Prueba. Garantía de 1 año y envío a toda Colombia.', 'seo: {precio} sin precio desaparece limpio y el cierre no promete envío gratis', product_seo_description($noPrice));
expect(product_price_phrase($seo) === 'por ' . format_price(1033000) && product_price_phrase($noPrice) === '', 'seo: product_price_phrase');

// --- SEO: envío gratis automático en metas (umbral free_shipping_min) ---
$cheapAcc = $validator->validateCatalog(['products' => [product(['slug' => 'cargador-prueba', 'category' => 'adaptadores', 'name' => 'Cargador Prueba', 'seo_description' => 'Cargador Prueba {precio}.', 'colors' => [],
    'variants' => [['sku' => 'CP-1', 'storage' => null, 'color' => null, 'price_cash' => 85000, 'price_gateway' => 89000]]])]])['products'][0]['product'];
$atThreshold = product(['variants' => [['sku' => 'TP-U', 'storage' => null, 'color' => null, 'price_cash' => 150000, 'price_gateway' => 155000]]]);
$underThreshold = product(['variants' => [['sku' => 'TP-B', 'storage' => null, 'color' => null, 'price_cash' => 149999, 'price_gateway' => 155000]]]);
expect(products_ship_free([product()]) && products_ship_free([$atThreshold]) && !products_ship_free([$underThreshold]), 'envío gratis: todos los precios en el umbral o más (contado y en línea)');
expect(!products_ship_free([$cheapAcc]) && !products_ship_free([product(), $cheapAcc]) && !products_ship_free([]), 'envío gratis: un producto bajo el umbral o lista vacía = no');
expect(product_seo_description($seo) === 'Compra el Teléfono Prueba por $1.033.000. Garantía de 1 año y envío gratis.', 'seo: la meta de la ficha cierra con garantía y envío gratis', product_seo_description($seo));
expect(product_seo_description($cheapAcc) === 'Cargador Prueba por $89.000. Garantía de 3 meses y envío a toda Colombia.', 'seo: accesorio bajo el umbral cierra sin envío gratis', product_seo_description($cheapAcc));
expect(str_ends_with(catalog_lede('iphone', null, [product()]), 'garantía directa y envío gratis a toda Colombia.') && !str_contains(catalog_lede('accesorios', null, [$cheapAcc]), 'gratis')
    && str_ends_with(catalog_lede('accesorios', null, [$cheapAcc]), 'garantía directa y envío a toda Colombia.'), 'envío gratis: el texto de la categoría lo dice solo si todos sus productos llegan al umbral');
$metaLong = [];
foreach (product_repository()->all() as $metaProduct) {
    $metaText = product_seo_description($metaProduct);
    if (mb_strlen($metaText) > 160 || str_ends_with($metaText, '…')) {
        $metaLong[] = $metaProduct['slug'] . ' (' . mb_strlen($metaText) . ')';
    }
}
expect($metaLong === [], 'seo: ninguna meta de ficha real pasa de 160 ni queda recortada', $metaLong);

// --- Tips ---
require_once APP_PATH . '/content/tips.php';
$p17 = product_repository()->findBySlug('iphone-17-pro-max');
expect(tip_inline('Vale {precio:iphone-17-pro-max}') === 'Vale ' . e(product_price_phrase($p17, 'price_cash')) && str_contains(product_price_phrase($p17, 'price_cash'), format_price(min(array_column(array_filter($p17['variants'], static fn (array $v): bool => !empty($v['available'])), 'price_cash')))), 'tips: token precio = precio de contado');
$v17 = null; foreach ($p17['variants'] as $vv) { if (!empty($vv['available'])) { $v17 = $vv; break; } }
expect($v17 !== null && tip_inline('{precio:iphone-17-pro-max:' . $v17['sku'] . '}') === e(format_price((int) $v17['price_cash'])), 'tips: token precio por SKU = contado');
expect(product_price_phrase($seo, 'price_cash') === 'por ' . format_price(1000000) && product_price_phrase($seo) === 'por ' . format_price(1033000), 'tips: frase de contado sin tocar la de la ficha');
expect(str_contains(tip_inline('{precio:no-existe}'), 'consulta el precio'), 'tips: precio de slug inexistente cae en fallback');
expect(str_contains(tip_inline('{precio:iphone-17-pro-max:SKU-FALSO}'), 'consulta el precio'), 'tips: SKU inexistente cae en fallback');
expect(!str_contains(tip_inline('{spec:iphone-17-pro-max:No existe}'), '{spec'), 'tips: spec ausente no deja el token');
expect(tip_inline('a < b & "c"') === 'a &lt; b &amp; &quot;c&quot;', 'tips: texto escapado');
expect(tip_inline('{categoria:iphone}') === '<a href="' . category_url('iphone') . '">' . category_label('iphone') . '</a>' && category_url('iphone') === '/iphone', 'tips: token categoria = enlace limpio con la etiqueta');
expect(tip_inline('{categoria:relojes:Apple Watch <b>}') === '<a href="/apple-watch">Apple Watch &lt;b&gt;</a>', 'tips: token categoria con texto propio, escapado');
expect(tip_inline('{categoria:nada:Mi texto}') === 'Mi texto' && tip_inline('{categoria:nada}') === 'nada', 'tips: categoria inválida imprime solo el texto');
expect(tip_plain('Mira {categoria:iphone:todos los iPhone} ya') === 'Mira todos los iPhone ya' && tip_plain('{categoria:iphone}') === 'iPhone', 'tips: tip_plain deja solo el texto de categoria');
$tipOk = ['slug' => 'prueba', 'title' => 'Prueba', 'seo_title' => 'Prueba', 'description' => 'D', 'excerpt' => 'E', 'published' => '2026-12-06', 'updated' => '2026-12-06', 'blocks' => [['p' => 'Hola {precio:iphone-17-pro-max}']]];
expect(tip_validate($tipOk) === [], 'tips: artículo válido', tip_validate($tipOk));
expect(tip_validate(['blocks' => [['p' => 'Cuesta $5.400.000']]] + $tipOk) !== [], 'tips: precio escrito a mano es error');
expect(tip_validate(['products' => ['no-existe']] + $tipOk) !== [], 'tips: producto inexistente es error');
expect(tip_validate(['seo_title' => str_repeat('a', 61)] + $tipOk) !== [], 'tips: seo_title > 60 es error');
expect(tip_find('../router') === null && tip_find('no-existe') === null, 'tips: slug inválido o ausente = null');
expect(tip_validate(['blocks' => [['p' => 'Mira {precio:no-existe}']]] + $tipOk) !== [], 'tips: token con slug inexistente es error');
expect(tip_validate(['blocks' => [['p' => 'Mira {precio:iphone-17-pro-max:SKU-FALSO}']]] + $tipOk) !== [], 'tips: token con SKU inexistente es error');
expect(tip_validate(['faq' => [['q' => 'Q', 'a' => 'Cuesta $1.200.000']]] + $tipOk) !== [], 'tips: precio en faq es error');
$tipCat = static fn (string $p): array => ['blocks' => [['p' => $p]]] + $tipOk;
expect(tip_validate($tipCat('Mira {categoria:iphone:iPhone en Colombia}')) === [] && tip_validate($tipCat('Mira {categoria:mac}')) === [], 'tips: token categoria válido');
expect(tip_validate($tipCat('Mira {categoria:adaptadores}')) !== [] && tip_validate($tipCat('Mira {categoria:nada:Texto}')) !== [], 'tips: categoria fuera del menú es error');
expect(tip_validate($tipCat('Mira {categoria:iphone:a:b}')) !== [] && tip_validate($tipCat('Mira {categoria:iphone:a{b}')) !== [] && tip_validate($tipCat('Mira {categoria:iphone:}')) !== [], 'tips: texto de categoria con : { } o vacío es error');
expect(tip_validate(['title' => 'Ver {categoria:iphone}'] + $tipOk) !== [], 'tips: categoria no se admite en el título');
expect(tip_product_slugs($tipCat('Mira {categoria:iphone}')) === [], 'tips: token categoria no cuenta como producto');
expect(tip_validate(['blocks' => [['dl' => ['T' => 'x'], 'p' => 'y']]] + $tipOk) !== [], 'tips: bloque con dos claves es error');
$specProduct = null; foreach (product_repository()->all() as $cand) { if (($cand['specs_status'] ?? '') !== 'pendiente' && !empty($cand['specs'])) { $specProduct = $cand; break; } }
expect($specProduct !== null && tip_validate(['blocks' => [['p' => 'Mira {spec:' . $specProduct['slug'] . ':Título que no existe}']]] + $tipOk) !== [], 'tips: título de spec inexistente es error');
expect($specProduct !== null && tip_validate(['blocks' => [['p' => 'Mira {spec:' . $specProduct['slug'] . ':' . $specProduct['specs'][0]['title'] . '}']]] + $tipOk) === [], 'tips: título de spec existente es válido');
$tipsTmp = sys_get_temp_dir() . '/taptop-tips-' . bin2hex(random_bytes(4));
mkdir($tipsTmp);
file_put_contents($tipsTmp . '/prueba.php', '<?php return ' . var_export($tipOk + ['products' => ['iphone-17-pro-max']], true) . ';');
file_put_contents($tipsTmp . '/otro-nombre.php', '<?php return ' . var_export($tipOk, true) . ';');
config_override('tips_dir', $tipsTmp);
expect(array_column(tip_all(), 'slug') === ['prueba'], 'tips: archivo con nombre distinto del slug se omite');
expect(tip_find('prueba') !== null && count(tips_for_product('iphone-17-pro-max')) === 1 && tips_for_product('otro') === [], 'tips: find y tips_for_product');
$homeTip = home_tips()[0] ?? [];
expect(array_diff_key($homeTip, ['media' => 0]) === ['title' => 'Prueba', 'text' => 'E', 'href' => '/tips/prueba', 'updated' => '2026-12-06', 'minutes' => 1] && ($homeTip['media']['type'] ?? null) === 'product' && str_starts_with((string) ($homeTip['media']['src'] ?? ''), '/assets/images/products/'), 'tips: sin medio propio, home_tips usa la foto del producto', $homeTip);
expect(tip_photos(['products' => ['no-existe']] + $tipOk) === [] && tip_photos($tipOk) === [], 'tips: sin producto válido, sin foto');
expect(tip_read_minutes(['blocks' => [['p' => str_repeat('palabra ', 401)]]] + $tipOk) === 3, 'tips: minutos de lectura a 200 palabras por minuto');
unlink($tipsTmp . '/prueba.php'); unlink($tipsTmp . '/otro-nombre.php'); rmdir($tipsTmp);
config_override('tips_dir', APP_PATH . '/content/tips');
$tipsEmpty = sys_get_temp_dir() . '/taptop-tips-' . bin2hex(random_bytes(4));
mkdir($tipsEmpty);
config_override('tips_dir', $tipsEmpty);
expect(home_tips() === [], 'tips: sin artículos, home_tips vacío');
rmdir($tipsEmpty);
config_override('tips_dir', APP_PATH . '/content/tips');
$realHomeTips = home_tips();
expect(count($realHomeTips) === min(5, count(tip_all())), 'tips: el Inicio muestra 5 tips');
$homeOwnMedia = array_map(static fn (array $t): bool => in_array($t['media']['type'] ?? null, ['video', 'image'], true), $realHomeTips);
expect($homeOwnMedia === array_values(array_merge(array_filter($homeOwnMedia), array_filter($homeOwnMedia, static fn (bool $own): bool => !$own))), 'tips: en el Inicio van primero los tips con video o imagen propios', $homeOwnMedia);
$mediaRoot = sys_get_temp_dir() . '/taptop-media-' . bin2hex(random_bytes(4));
mkdir($mediaRoot . '/assets/images/tips', 0777, true);
mkdir($mediaRoot . '/assets/video/tips', 0777, true);
touch($mediaRoot . '/assets/images/tips/solo-foto.webp');
touch($mediaRoot . '/assets/video/tips/con-video.mp4');
touch($mediaRoot . '/assets/images/tips/con-video.webp');
touch($mediaRoot . '/assets/video/tips/sin-portada.mp4');
$mediaImage = tip_media('solo-foto', $mediaRoot);
$mediaVideo = tip_media('con-video', $mediaRoot);
$mediaBare = tip_media('sin-portada', $mediaRoot);
expect(($mediaImage['type'] ?? null) === 'image' && str_starts_with($mediaImage['src'], '/assets/images/tips/solo-foto.webp') && $mediaImage['poster'] === null, 'tips: medio propio imagen', $mediaImage);
expect(($mediaVideo['type'] ?? null) === 'video' && str_starts_with($mediaVideo['src'], '/assets/video/tips/con-video.mp4') && str_starts_with((string) $mediaVideo['poster'], '/assets/images/tips/con-video.webp'), 'tips: video con su portada', $mediaVideo);
expect(($mediaBare['type'] ?? null) === 'video' && $mediaBare['poster'] === null && tip_media('nada', $mediaRoot) === null, 'tips: video sin portada; sin archivos, null');
file_put_contents($mediaRoot . '/con-audio.mp4', "\0\0\0\x20ftypisom" . "\0\0\0\x21hdlr\0\0\0\0\0\0\0\0vide" . "\0\0\0\x21hdlr\0\0\0\0\0\0\0\0soun");
file_put_contents($mediaRoot . '/sin-audio.mp4', "\0\0\0\x20ftypisom" . "\0\0\0\x21hdlr\0\0\0\0\0\0\0\0vide");
expect(mp4_has_audio($mediaRoot . '/con-audio.mp4') && !mp4_has_audio($mediaRoot . '/sin-audio.mp4') && !mp4_has_audio($mediaRoot . '/no-existe.mp4'), 'tips: detecta si el video trae pista de audio');
unlink($mediaRoot . '/con-audio.mp4'); unlink($mediaRoot . '/sin-audio.mp4');
foreach (['images/tips/solo-foto.webp', 'video/tips/con-video.mp4', 'images/tips/con-video.webp', 'video/tips/sin-portada.mp4'] as $mediaFile) {
    unlink($mediaRoot . '/assets/' . $mediaFile);
}
rmdir($mediaRoot . '/assets/images/tips'); rmdir($mediaRoot . '/assets/images'); rmdir($mediaRoot . '/assets/video/tips'); rmdir($mediaRoot . '/assets/video'); rmdir($mediaRoot . '/assets'); rmdir($mediaRoot);
// Medios reales del Inicio: cada archivo con su tip, imágenes en 9:16, videos con portada y livianos.
$mediaProblems = [];
foreach (glob(PUBLIC_PATH . '/assets/images/tips/*.webp') ?: [] as $mediaFile) {
    $mediaSlug = basename($mediaFile, '.webp');
    [$mediaW, $mediaH] = getimagesize($mediaFile) ?: [0, 0];
    if (tip_find($mediaSlug) === null) {
        $mediaProblems[] = basename($mediaFile) . ': no hay tip con ese slug';
    }
    if ($mediaH === 0 || abs($mediaW / $mediaH - 9 / 16) > 0.02) {
        $mediaProblems[] = basename($mediaFile) . ": {$mediaW}×{$mediaH} no es 9:16";
    }
}
foreach (glob(PUBLIC_PATH . '/assets/video/tips/*') ?: [] as $mediaFile) {
    $mediaSlug = pathinfo($mediaFile, PATHINFO_FILENAME);
    if (pathinfo($mediaFile, PATHINFO_EXTENSION) !== 'mp4') {
        $mediaProblems[] = basename($mediaFile) . ': solo se usan .mp4';
    } elseif (tip_find($mediaSlug) === null) {
        $mediaProblems[] = basename($mediaFile) . ': no hay tip con ese slug';
    } elseif (!is_file(PUBLIC_PATH . '/assets/images/tips/' . $mediaSlug . '.webp')) {
        $mediaProblems[] = basename($mediaFile) . ': falta la portada images/tips/' . $mediaSlug . '.webp';
    }
    if (filesize($mediaFile) > 8 * 1024 * 1024) {
        $mediaProblems[] = basename($mediaFile) . ': pesa más de 8 MB';
    }
}
expect($mediaProblems === [], 'tips: medios del Inicio válidos (slug, 9:16, portada, peso)', $mediaProblems);
foreach (['title', 'seo_title', 'description', 'excerpt'] as $plainKey) {
    expect(tip_validate([$plainKey => 'Hola {precio:iphone-17-pro-max}'] + $tipOk) !== [], "tips: token en $plainKey es error");
}

// --- Tips: meta description con precio en vivo (seo_description, opcional) ---
$tipSeo = static fn (string $d): array => ['seo_description' => $d] + $tipOk;
expect(tip_validate($tipSeo('Hoy está {precio:iphone-17-pro-max} de contado.')) === [], 'tips: seo_description admite {precio}', tip_validate($tipSeo('Hoy está {precio:iphone-17-pro-max} de contado.')));
expect(tip_validate($tipSeo('Mira {producto:iphone-17-pro-max}.')) !== [] && tip_validate($tipSeo('Mira {spec:iphone-17-pro-max:Pantalla}.')) !== [] && tip_validate($tipSeo('Mira {categoria:iphone}.')) !== [], 'tips: seo_description no admite otros tokens');
expect(tip_validate($tipSeo('Cuesta $5.400.000 hoy.')) !== [], 'tips: seo_description con precio a mano es error');
expect(tip_validate($tipSeo('Hoy está {precio:no-existe}.')) !== [], 'tips: seo_description con producto inexistente es error');
expect(tip_validate($tipSeo(str_repeat('a', 142) . ' {precio:iphone-17-pro-max}')) === [] && tip_validate($tipSeo(str_repeat('a', 143) . ' {precio:iphone-17-pro-max}')) !== [], 'tips: seo_description cabe en 160 aun con el precio más largo');
expect(tip_meta_description($tipSeo('Hoy está {precio:iphone-17-pro-max} de contado.')) === 'Hoy está ' . product_price_phrase($p17, 'price_cash') . ' de contado.', 'tips: la meta usa seo_description con el precio de contado');
expect(tip_meta_description($tipSeo('Hoy está {precio:no-existe} de contado.')) === 'D' && tip_meta_description($tipOk) === 'D', 'tips: sin precio o sin seo_description, la meta es description');
// Producto activo pero con todas sus variantes agotadas en la hoja: el artículo cita su último precio (como la
// ficha, que lo muestra con "Agotado"), pero la meta de Google no promete precio: vuelve a la description.
$soldOutCatalog = $inStock;
foreach ($soldOutCatalog['products'] as &$soldOutProduct) {
    if ($soldOutProduct['slug'] === 'iphone-17-pro-max') {
        foreach ($soldOutProduct['variants'] as &$soldOutVariant) {
            $soldOutVariant['available'] = false;
        }
        unset($soldOutVariant);
    }
}
unset($soldOutProduct);
$soldOutPath = sys_get_temp_dir() . '/taptop-soldout-' . bin2hex(random_bytes(4)) . '.json';
file_put_contents($soldOutPath, json_encode($soldOutCatalog, JSON_UNESCAPED_UNICODE));
$repoInStock = product_repository();
product_repository(new \Taptop\Repositories\JsonProductRepository($soldOutPath, APP_PATH . '/data/specs.json', $validator));
$soldOutInline = tip_inline('El {producto:iphone-17-pro-max} está {precio:iphone-17-pro-max} de contado.');
$soldOutMeta = tip_meta_description($tipSeo('Hoy está {precio:iphone-17-pro-max} de contado.'));
product_repository($repoInStock);
@unlink($soldOutPath);
expect(str_contains($soldOutInline, 'está desde $') && !str_contains($soldOutInline, 'consulta el precio'), 'tips: producto con todo agotado, el artículo cita su último precio como la ficha', $soldOutInline);
expect($soldOutMeta === 'D', 'tips: producto con todo agotado, la meta vuelve a description', $soldOutMeta);

// --- Tips: galería de colores (bloque 'colores') ---
$gal = product_color_gallery(product(['colors' => [
    ['name' => 'Naranja cósmico', 'hex' => '#E5793B', 'image' => '/assets/images/products/x-naranja.webp'],
    ['name' => 'Sin foto', 'hex' => '#000000', 'image' => null],
]]));
expect(count($gal) === 1 && $gal[0]['name'] === 'Naranja cósmico' && $gal[0]['alt'] === 'Teléfono Prueba en naranja cósmico'
    && $gal[0]['href'] === '/productos/telefono-prueba?color=naranja-cosmico' && $gal[0]['image'] === '/assets/images/products/x-naranja.webp' && $gal[0]['hex'] === '#E5793B', 'tips: galería = colores con foto, alt y enlace al color', $gal);
expect(tip_validate(['blocks' => [['colores' => 'iphone-17-pro-max']]] + $tipOk) === [], 'tips: bloque colores válido', tip_validate(['blocks' => [['colores' => 'iphone-17-pro-max']]] + $tipOk));
expect(tip_validate(['blocks' => [['colores' => 'no-existe']]] + $tipOk) !== [] && tip_validate(['blocks' => [['colores' => ['iphone-17']]]] + $tipOk) !== [], 'tips: colores de producto inexistente o con lista es error');
$noPhotos = null;
foreach (product_repository()->all() as $cand) {
    if (product_color_gallery($cand) === []) {
        $noPhotos = $cand['slug'];
        break;
    }
}
expect($noPhotos !== null && tip_validate(['blocks' => [['colores' => $noPhotos]]] + $tipOk) !== [], 'tips: colores de un producto sin fotos por color es error', $noPhotos);
expect(tip_product_slugs(['blocks' => [['colores' => 'iphone-17']]] + $tipOk) === ['iphone-17'], 'tips: el bloque colores cuenta como producto mostrado');

// --- Tips: páginas, schema, sitemap y enlaces ---
config_override('tips_dir', __DIR__ . '/fixtures/tips');
$a = tip_jsonld(tip_find('prueba'));
expect($a['@type'] === 'Article' && $a['headline'] === 'Prueba' && $a['datePublished'] === '2026-12-06' && ($a['publisher']['name'] ?? null) === config('business_name'), 'tips: schema Article');
expect(str_starts_with((string) ($a['image'] ?? ''), 'http') && $a['mainEntityOfPage'] === absolute_url('/tips/prueba'), 'tips: Article con imagen absoluta y URL', $a);
expect(!array_key_exists('image', tip_jsonld(['products' => [], 'blocks' => [['p' => 'x']]] + tip_find('prueba'))), 'tips: Article sin productos no trae image');
expect(faq_jsonld([]) === null && faq_jsonld([['q' => '¿X?', 'a' => 'Y']])['mainEntity'][0]['name'] === '¿X?', 'tips: schema FAQPage');
expect(!str_contains(json_encode(faq_jsonld(tip_find('prueba')['faq'])), '{precio'), 'tips: FAQPage sin tokens crudos');
expect(count(tips_for_product('iphone-17-pro-max')) === 1 && tips_for_product('ipad-a16') === [], 'tips: relacionados por producto');
expect(home_tips()[0]['href'] === '/tips/prueba', 'tips: home enlaza al artículo');
ob_start();
@page_sitemap(); // @: en CLI ya hubo salida y header() avisa.
$sitemapOut = (string) ob_get_clean();
expect(str_contains($sitemapOut, '<loc>' . e(absolute_url('/tips')) . '</loc>') && str_contains($sitemapOut, '<loc>' . e(absolute_url('/tips/prueba')) . '</loc><lastmod>2026-12-06</lastmod>'), 'tips: sitemap con /tips y el artículo');
ob_start();
@page_llms();
$llmsOut = (string) ob_get_clean();
expect(str_contains($llmsOut, "## Tips\n") && str_contains($llmsOut, '- [Prueba](' . absolute_url('/tips/prueba') . ')'), 'tips: llms.txt lista los artículos');
ob_start();
@page_tip('prueba');
$tipOut = (string) ob_get_clean();
expect(str_contains($tipOut, '>Prueba</h1>') && str_contains($tipOut, '<details') && str_contains($tipOut, 'class="card') && !str_contains($tipOut, '{precio') && str_contains($tipOut, 'FAQPage'), 'tips: página del artículo');
expect(str_contains($tipOut, '<meta name="description" content="' . e('Prueba: hoy está ' . product_price_phrase($p17, 'price_cash') . ' de contado.') . '">')
    && str_contains($tipOut, '<meta property="og:description" content="' . e('Prueba: hoy está ' . product_price_phrase($p17, 'price_cash') . ' de contado.') . '">')
    && tip_jsonld(tip_find('prueba'))['description'] === 'Artículo de prueba para revisar la vista, el schema y el sitemap de los tips.', 'tips: meta y og con precio; Article con la description plana');
expect(str_contains($tipOut, 'class="tip__colors"') && str_contains($tipOut, 'href="/productos/iphone-17-pro-max?color=naranja-cosmico"')
    && str_contains($tipOut, 'alt="iPhone 17 Pro Max en naranja cósmico"') && preg_match('/<img[^>]*alt="iPhone 17 Pro Max en plata"[^>]*loading="lazy"/', $tipOut) === 1, 'tips: el artículo muestra la galería de colores');
$cfgEnvSeo = config('environment');
config_override('environment', 'production');
ob_start();
@page_tip('prueba');
$tipProd = (string) ob_get_clean();
config_override('environment', 'local');
ob_start();
@page_tip('prueba');
$tipLocal = (string) ob_get_clean();
config_override('environment', $cfgEnvSeo);
expect(str_contains($tipProd, '<meta name="robots" content="max-image-preview:large">') && !str_contains($tipProd, 'noindex'), 'head: página indexable pide a Google la vista previa grande');
expect(str_contains($tipLocal, '<meta name="robots" content="noindex, nofollow">') && !str_contains($tipLocal, 'max-image-preview'), 'head: con noindex no se pide vista previa');
ob_start();
@page_tips();
$tipsOut = (string) ob_get_clean();
expect(str_contains($tipsOut, 'href="/tips/prueba"'), 'tips: lista enlaza al artículo');

// --- Perfil de Empresa de Google ------------------------------------------------------
$orgSameAs = organization_jsonld()['sameAs'] ?? [];
expect(in_array(config('google_profile_url'), $orgSameAs, true), 'schema: Organization enlaza el Perfil de Empresa de Google (sameAs)', $orgSameAs);
expect(!array_key_exists('address', organization_jsonld()), 'schema: sin dirección (negocio de zona de servicio)');
ob_start();
@page_contact();
$contactOut = (string) ob_get_clean();
expect(substr_count($contactOut, 'href="' . e(config('google_review_url')) . '"') === 2, 'contacto y footer: enlace para dejar reseña en Google');

// --- Nombre del sitio y meta general ---
$cfgAlt = config('site_alternate_names');
config_override('site_alternate_names', ['Taptop']);
$wsAlt = website_jsonld();
config_override('site_alternate_names', []);
$wsNone = website_jsonld();
config_override('site_alternate_names', $cfgAlt);
expect(($wsAlt['alternateName'] ?? null) === ['Taptop'] && !array_key_exists('alternateName', $wsNone), 'schema: WebSite con los nombres alternos del sitio, si hay', $wsAlt);
$cfgDesc = config('seo_description');
$cfgMin = config('free_shipping_min');
config_override('seo_description', 'Envío gratis en compras desde {envio_gratis_desde}.');
config_override('free_shipping_min', 200000);
$homeDesc = page_meta('home', null, '/')['description'];
config_override('seo_description', $cfgDesc);
config_override('free_shipping_min', $cfgMin);
expect($homeDesc === 'Envío gratis en compras desde $200.000.', 'inicio: la meta general toma el umbral de envío gratis de la configuración', $homeDesc);
$siteDesc = page_meta('home', null, '/')['description'];
expect(mb_strlen($siteDesc) <= 160 && !str_contains($siteDesc, '{'), 'inicio: meta general real sin marcadores y de 160 o menos', $siteDesc);

// --- Productos genéricos: sin sello de original ni marca en el schema -------------------
ob_start();
@page_product('cargador-iphone-generico');
$genericOut = (string) ob_get_clean();
ob_start();
@page_product('cargador-apple-original-iphone');
$appleOut = (string) ob_get_clean();
expect(str_contains($genericOut, 'Cargador genérico para iPhone') && !str_contains($genericOut, '100 % original') && str_contains($appleOut, 'Producto 100 % original.'), 'ficha: el sello de original no sale en un producto genérico');
expect(!str_contains($genericOut, '"@type":"Brand"') && str_contains($appleOut, '"brand":{"@type":"Brand","name":"Apple"}'), 'ficha: schema sin marca para un producto genérico');
expect((new ProductPresenter('mark', true))->detail(product_repository()->findBySlug('cargador-iphone-generico'))['brand_original'] === false, 'ficha: el presenter marca el genérico como no original');
$tipsEmpty = sys_get_temp_dir() . '/taptop-tips-' . bin2hex(random_bytes(4));
mkdir($tipsEmpty);
config_override('tips_dir', $tipsEmpty);
ob_start();
@page_sitemap();
$sitemapOut = (string) ob_get_clean();
expect(!str_contains($sitemapOut, '/tips<'), 'tips: sin artículos, /tips fuera del sitemap');
rmdir($tipsEmpty);
config_override('tips_dir', APP_PATH . '/content/tips');

// Todos los artículos reales deben validar: si un producto citado se retira, el deploy se bloquea aquí.
config_override('tips_dir', APP_PATH . '/content/tips');
$tipsBad = [];
foreach (tip_load_all() as $tipName => $tipEntry) {
    if ($tipEntry['errors'] !== []) {
        $tipsBad[] = $tipName . ' (' . implode('; ', $tipEntry['errors']) . ')';
    }
}
expect($tipsBad === [], 'tips: todos los artículos reales validan', implode(' | ', $tipsBad));
// --- Categorías: URLs ---
expect(category_url('iphone') === '/iphone' && category_url('relojes') === '/apple-watch' && category_url('mac', 'apple') === '/mac?marca=apple', 'categorías: URL limpia');
expect(category_key_from_path('/apple-watch') === 'relojes' && category_key_from_path('/relojes') === null && category_key_from_path('/adaptadores') === null, 'categorías: ruta a clave');
expect(legacy_category_redirect(['categoria' => 'iphone', 'marca' => 'apple']) === '/iphone?marca=apple' && legacy_category_redirect(['categoria' => 'relojes']) === '/apple-watch', 'categorías: 301 desde ?categoria=');
expect(legacy_category_redirect(['categoria' => 'nada']) === null && legacy_category_redirect(['categoria' => 'adaptadores']) === null && legacy_category_redirect([]) === null, 'categorías: sin 301 para valores inválidos');
$catPages = [
    'home' => static fn () => page_home(),
    'productos' => static fn () => page_products(),
    'iphone' => static fn () => page_products('iphone'),
    'ficha' => static fn () => page_product('iphone-17-pro-max'),
    'sitemap' => static fn () => page_sitemap(),
    'llms' => static fn () => page_llms(),
];
$catOut = [];
foreach ($catPages as $catName => $catRender) {
    ob_start();
    @$catRender();
    $catOut[$catName] = (string) ob_get_clean();
    expect($catOut[$catName] !== '' && !str_contains($catOut[$catName], 'categoria='), 'categorías: sin ?categoria= en ' . $catName);
}
expect(str_contains($catOut['sitemap'], '<loc>' . e(absolute_url('/apple-watch')) . '</loc>'), 'categorías: sitemap con /apple-watch');
expect(str_contains($catOut['iphone'], '<link rel="canonical" href="' . e(absolute_url('/iphone')) . '"'), 'categorías: canonical de /iphone');
expect(legacy_category_redirect(['categoria' => 'relojes', 'marca' => 'apple', 'utm_source' => 'ig', 'gclid' => 'x']) === '/apple-watch?marca=apple&utm_source=ig&gclid=x', 'categorías: el 301 conserva utm_source y gclid');
expect(legacy_category_redirect(['categoria' => 'iphone', 'marca' => 'zzz', 'utm_campaign' => 'a b', 'fbclid' => 'q']) === '/iphone?utm_campaign=a%20b&fbclid=q', 'categorías: marca inválida se descarta y utm se conserva');
expect(!str_contains((string) legacy_category_redirect(['categoria' => 'mac', 'utm_source' => 'x', 'z' => ['a']]), 'categoria') && legacy_category_redirect(['categoria' => 'mac', 'z' => ['a']]) === '/mac', 'categorías: categoria no va en el destino y los arrays se ignoran');
expect(legacy_category_redirect(['categoria' => ['x']]) === null, 'categorías: sin 301 si ?categoria= es un array');
// --- Imágenes livianas (srcset) ---
expect(image_srcset('/assets/images/products/no-existe.webp') === '' && image_srcset(null) === '', 'imágenes: sin versiones, srcset vacío');
$imgSet = image_srcset('/assets/images/products/iphone-17-negro.webp');
$imgManifest = json_decode((string) file_get_contents(APP_PATH . '/data/image-sizes.json'), true)['images'] ?? [];
$imgRef = $imgManifest['/assets/images/products/iphone-17-negro.webp'] ?? ['w' => 0, 'hash' => ''];
expect(str_contains($imgSet, '/assets/images/sizes/products/iphone-17-negro-480.webp?v=' . $imgRef['hash'] . ' 480w') && str_ends_with($imgSet, '/assets/images/products/iphone-17-negro.webp?v=' . $imgRef['hash'] . ' ' . $imgRef['w'] . 'w'), 'imágenes: srcset con 480w, el original con su ancho y ?v= con la huella', $imgSet);
$imgStale = [];
foreach (['products', 'hero', 'tips'] as $imgFolder) {
    foreach (glob(PUBLIC_PATH . '/assets/images/' . $imgFolder . '/*.webp') ?: [] as $imgFile) {
        $imgKey = '/assets/images/' . $imgFolder . '/' . basename($imgFile);
        [$imgW] = getimagesize($imgFile) ?: [0];
        $imgEntry = $imgManifest[$imgKey] ?? null;
        if ($imgEntry === null) {
            if (480 < $imgW * 0.9) { // misma regla que el script: hay al menos una versión menor
                $imgStale[] = basename($imgFile) . ' sin versiones';
            }
            continue;
        }
        if (($imgEntry['hash'] ?? '') !== substr((string) sha1_file($imgFile), 0, 12) || (int) $imgEntry['w'] !== $imgW) {
            $imgStale[] = basename($imgFile) . ' cambió y sus versiones no se regeneraron';
        }
        foreach ($imgEntry['variants'] as $imgVariant) {
            if (!is_file(PUBLIC_PATH . $imgVariant)) {
                $imgStale[] = basename($imgVariant) . ' falta';
            }
        }
    }
}
expect($imgStale === [], 'imágenes: versiones livianas al día (correr python tools/build-image-variants.py)', implode(' | ', array_slice($imgStale, 0, 5)));
expect(str_contains($catOut['home'], 'srcset="/assets/images/sizes/hero/iphone-480.webp?v=') && str_contains($catOut['home'], 'data-src="/assets/images/hero/samsung.webp"') && !str_contains($catOut['home'], ' src="/assets/images/hero/samsung.webp"'), 'imágenes: el hero carga solo el primer slide, con srcset');
expect(str_contains($catOut['iphone'], 'srcset="/assets/images/sizes/products/') && str_contains($catOut['ficha'], '"srcsets":{'), 'imágenes: tarjetas con srcset y la ficha manda los srcset a color-swatches.js');

// --- Categorías: guía y preguntas frecuentes ---
require_once APP_PATH . '/content/categories.php';
config_override('tips_dir', APP_PATH . '/content/tips');
config_override('categories_dir', __DIR__ . '/fixtures/categorias');
$catFixture = require __DIR__ . '/fixtures/categorias/iphone.php';
expect(category_content_validate($catFixture, 'iphone') === [], 'guía: el fixture es válido', category_content_validate($catFixture, 'iphone'));
expect((category_content('iphone')['h1'] ?? null) === $catFixture['h1'], 'guía: category_content carga el fixture');
expect(category_content('samsung') === null && category_content('../router') === null, 'guía: categoría sin archivo o clave inválida = null');
$catRejects = [
    'key distinta del archivo' => ['key' => 'samsung'] + $catFixture,
    'precio escrito a mano' => ['blocks' => [['p' => 'Cuesta $1.000.000']]] + $catFixture,
    'token de producto inexistente' => ['blocks' => [['p' => 'Mira {precio:no-existe}']]] + $catFixture,
    'faq con 2 preguntas' => ['faq' => array_slice($catFixture['faq'], 0, 2)] + $catFixture,
    'faq con 5 preguntas' => ['faq' => array_merge($catFixture['faq'], [['q' => '¿Cuatro?', 'a' => 'Sí.'], ['q' => '¿Cinco?', 'a' => 'Sí.']])] + $catFixture,
    'bloque products' => ['blocks' => [['products' => ['iphone-17-pro-max']]]] + $catFixture,
    'related con tip inexistente' => ['related' => ['tip-que-no-existe']] + $catFixture,
    'h1 de más de 70 caracteres' => ['h1' => str_repeat('a', 71)] + $catFixture,
];
foreach ($catRejects as $catCase => $catRaw) {
    expect(category_content_validate($catRaw, 'iphone') !== [], 'guía: rechaza ' . $catCase);
}
expect(category_content_validate(['faq' => array_merge($catFixture['faq'], [['q' => '¿Cuatro?', 'a' => 'Sí.']])] + $catFixture, 'iphone') === [], 'guía: faq con 4 preguntas es válida');
ob_start();
@page_products('iphone');
$guideOut = (string) ob_get_clean();
expect(str_contains($guideOut, '>' . e($catFixture['h1']) . '</h1>') && str_contains($guideOut, 'data-category-guide') && str_contains($guideOut, '<details') && str_contains($guideOut, 'FAQPage') && !str_contains($guideOut, '{precio'), 'guía: /iphone con H1, guía, preguntas y FAQPage');
expect(strpos($guideOut, 'data-category-guide') > strpos($guideOut, 'section--list'), 'guía: va debajo del listado');
expect(str_contains($guideOut, 'href="/tips/cual-es-el-mejor-iphone"'), 'guía: tips relacionados');
$_GET['marca'] = 'apple';
ob_start();
@page_products('iphone');
$guideBrand = (string) ob_get_clean();
unset($_GET['marca']);
expect(str_contains($guideBrand, '>iPhone de Apple</h1>'), 'guía: con filtro de marca el H1 sigue siendo "Categoría de Marca"');
ob_start();
@page_products();
$guideAll = (string) ob_get_clean();
expect(str_contains($guideAll, '>Celulares y tecnología Apple y Samsung</h1>') && str_contains($guideAll, 'data-category-guide></div>') && !str_contains($guideAll, 'FAQPage'), 'guía: /productos sin guía y con el contenedor vacío');
$catEmpty = sys_get_temp_dir() . '/taptop-categorias-' . bin2hex(random_bytes(4));
mkdir($catEmpty);
config_override('categories_dir', $catEmpty);
ob_start();
@page_products('iphone');
$guideNone = (string) ob_get_clean();
expect(str_contains($guideNone, '>iPhone</h1>') && str_contains($guideNone, 'data-category-guide></div>') && !str_contains($guideNone, 'FAQPage') && !str_contains($guideNone, '<details'), 'guía: sin archivo, H1 = nombre de la categoría y sin guía');
file_put_contents($catEmpty . '/iphone.php', '<?php return ' . var_export(['faq' => array_slice($catFixture['faq'], 0, 2)] + $catFixture, true) . ';');
config_override('categories_dir', $catEmpty . '/');
expect(category_content('iphone') === null && array_keys(category_content_errors()) === ['iphone'], 'guía: archivo inválido se omite y se reporta');
unlink($catEmpty . '/iphone.php');
rmdir($catEmpty);
expect(category_seo_title('relojes') === 'Reloj Apple Watch: precio en Colombia', 'categorías: título SEO de Apple Watch');
$cfgMinCat = config('free_shipping_min');
$iphoneFree = category_seo_title('iphone');
config_override('free_shipping_min', 999999999);
$iphoneNotFree = category_seo_title('iphone');
config_override('free_shipping_min', $cfgMinCat);
expect(str_contains($iphoneFree, 'envío gratis') && !str_contains($iphoneNotFree, 'gratis') && str_starts_with($iphoneNotFree, 'iPhone'), 'categorías: el título de iPhone promete envío gratis solo si todos llegan al umbral', [$iphoneFree, $iphoneNotFree]);
$catSeoLong = [];
foreach (nav_category_keys() as $catKey) {
    $catLede = catalog_lede($catKey, null);
    if (mb_strlen($catLede) > 160) {
        $catSeoLong[] = $catKey . ' (' . mb_strlen($catLede) . ')';
    }
}
expect($catSeoLong === [], 'categorías: meta sin recortar (160 o menos)', $catSeoLong);
config_override('categories_dir', APP_PATH . '/content/categorias');
// Todo archivo de guía presente debe validar, y cada categoría del menú debe tener su guía válida.
expect(category_content_errors() === [], 'guía: todos los archivos reales validan', category_content_errors());
$catMissing = array_values(array_filter(nav_category_keys(), static fn (string $k): bool => category_content($k) === null));
expect($catMissing === [], 'guía: las 7 categorías del menú tienen guía válida', $catMissing);

// --- Productos: texto propio y preguntas frecuentes (opcional) ---
require_once APP_PATH . '/content/product-guides.php';
config_override('product_guides_dir', __DIR__ . '/fixtures/productos');
$pgFixture = require __DIR__ . '/fixtures/productos/iphone-17.php';
expect(product_guide_validate($pgFixture, 'iphone-17') === [], 'guía de producto: el fixture es válido', product_guide_validate($pgFixture, 'iphone-17'));
expect(product_guide('iphone-17') !== null && product_guide('iphone-16') === null && product_guide('../router') === null, 'guía de producto: carga el fixture; sin archivo o slug inválido = null');
$pgRejects = [
    'slug distinto del archivo' => ['slug' => 'iphone-16'] + $pgFixture,
    'precio escrito a mano' => ['blocks' => [['p' => 'Cuesta $3.000.000']]] + $pgFixture,
    'token de producto inexistente' => ['blocks' => [['p' => 'Mira {precio:no-existe}']]] + $pgFixture,
    'faq con 2 preguntas' => ['faq' => array_slice($pgFixture['faq'], 0, 2)] + $pgFixture,
    'bloque products' => ['blocks' => [['products' => ['iphone-17']]]] + $pgFixture,
    'clave related' => ['related' => ['iphone-vs-samsung']] + $pgFixture,
];
foreach ($pgRejects as $pgCase => $pgRaw) {
    expect(product_guide_validate($pgRaw, 'iphone-17') !== [], 'guía de producto: rechaza ' . $pgCase);
}
expect(product_guide_validate(['slug' => 'no-existe'] + $pgFixture, 'no-existe') !== [], 'guía de producto: rechaza un producto inexistente');
ob_start();
@page_product('iphone-17');
$pgOut = (string) ob_get_clean();
expect(str_contains($pgOut, 'class="container section product-guide"') && str_contains($pgOut, 'Guía de prueba del iPhone 17') && str_contains($pgOut, 'FAQPage') && str_contains($pgOut, '<details') && !str_contains($pgOut, '{precio') && !str_contains($pgOut, '{spec'), 'guía de producto: la ficha muestra guía, preguntas y FAQPage con tokens resueltos');
expect(strpos($pgOut, 'product-guide') > strpos($pgOut, 'specs-section'), 'guía de producto: va debajo de Características');
ob_start();
@page_product('iphone-16');
$pgNone = (string) ob_get_clean();
expect(!str_contains($pgNone, 'product-guide') && !str_contains($pgNone, 'FAQPage'), 'guía de producto: ficha sin archivo queda igual');
config_override('product_guides_dir', APP_PATH . '/content/productos');
expect(product_guide_errors() === [], 'guía de producto: todos los archivos reales validan', product_guide_errors());

# Sincronización con la hoja de precios
expect(sheet_parse_price('2850000') === 2850000 && sheet_parse_price('2.850.000') === 2850000 && sheet_parse_price('#N/A') === null
    && sheet_parse_price('') === null && sheet_parse_price('0') === null && sheet_parse_price('12,5') === null, 'hoja: lee precios con y sin puntos y rechaza basura');
$csv = "sku,fila_precios,precio_venta,precio_pasarela,disponible\nA1,x,100000,104000,Sí\nB2,y,#N/A,#N/A,#N/A\nA1,z,1,2,No\nC3,w,200000,207000,no\n";
$parsed = parse_sheet_csv($csv);
expect(array_keys($parsed['rows']) === ['A1', 'C3'] && $parsed['rows']['A1'] === ['price_cash' => 100000, 'price_gateway' => 104000, 'available' => true]
    && $parsed['rows']['C3']['available'] === false && count($parsed['errors']) === 2, 'hoja: CSV con fila #N/A y SKU repetido', $parsed);
expect(parse_sheet_csv("sku,precio_venta\nA1,1")['rows'] === [] && parse_sheet_csv("sku,precio_venta\nA1,1")['errors'] !== [], 'hoja: sin columnas obligatorias no lee nada');

$base = ['products' => [
    ['slug' => 'p', 'name' => 'P', 'variants' => [
        ['sku' => 'A1', 'price_cash' => 100000, 'price_gateway' => 104000],
        ['sku' => 'B2', 'price_cash' => 200000, 'price_gateway' => 207000, 'available' => false],
    ]],
]];
$applied = apply_sheet_overlay($base, ['A1' => ['price_cash' => 110000, 'price_gateway' => 114000, 'available' => false]]);
expect($applied['products'][0]['variants'][0] === ['sku' => 'A1', 'price_cash' => 110000, 'price_gateway' => 114000, 'available' => false]
    && $applied['products'][0]['variants'][1] === $base['products'][0]['variants'][1], 'hoja: aplica precio y disponibilidad solo al SKU de la hoja');

$plan = sheet_sync_plan($base, [], [
    'A1' => ['price_cash' => 105000, 'price_gateway' => 109000, 'available' => true],
    'B2' => ['price_cash' => 200000, 'price_gateway' => 207000, 'available' => true],
    'ZZ' => ['price_cash' => 1000, 'price_gateway' => 1100, 'available' => true],
], 0.15);
expect($plan['abort'] === null && isset($plan['overlay']['A1'], $plan['overlay']['B2']) && !isset($plan['overlay']['ZZ'])
    && count($plan['changes']) === 2 && count($plan['warnings']) === 1, 'hoja: cambio chico y disponibilidad se aplican; SKU desconocido avisa', $plan);
$plan = sheet_sync_plan($base, [], ['A1' => ['price_cash' => 10000, 'price_gateway' => 10400, 'available' => true]], 0.15);
expect(!isset($plan['overlay']['A1']) && $plan['changes'] === [] && str_contains($plan['warnings'][0] ?? '', 'permitido'), 'hoja: un precio que salta más del 15 % no se aplica', $plan);
$plan = sheet_sync_plan($base, [], ['A1' => ['price_cash' => 105000, 'price_gateway' => 100000, 'available' => true]], 0.15);
expect(!isset($plan['overlay']['A1']) && str_contains($plan['warnings'][0] ?? '', 'pasarela'), 'hoja: pasarela menor que contado no se aplica', $plan);
$current = ['A1' => ['price_cash' => 101000, 'price_gateway' => 105000, 'available' => true]];
$plan = sheet_sync_plan($base, $current, ['B2' => ['price_cash' => 200000, 'price_gateway' => 207000, 'available' => true]], 0.15);
expect(($plan['overlay']['A1'] ?? null) === $current['A1'] && str_contains(implode(' ', $plan['warnings']), 'ya no aparece'), 'hoja: SKU que sale de la hoja conserva su último valor', $plan);
$plan = sheet_sync_plan($base, [], ['A1' => ['price_cash' => 100000, 'price_gateway' => 104000, 'available' => false]], 0.15);
expect($plan['abort'] !== null, 'hoja: todo agotado de golpe se toma como error y no se aplica');
expect(sheet_sync_plan($base, [], [], 0.15)['abort'] !== null, 'hoja: hoja vacía no se aplica');

// Filas por color (SKU-COLOR): solo "disponible", y mandan sobre el "available" del color.
$colorBase = ['products' => [
    ['slug' => 'q', 'name' => 'Q', 'colors' => [['name' => 'Negro'], ['name' => 'Rosa', 'available' => false], ['name' => 'Borgoña']],
        'variants' => [
            ['sku' => 'Q1', 'storage' => '128 GB', 'price_cash' => 100000, 'price_gateway' => 104000],
            ['sku' => 'Q1-BUR', 'storage' => '128 GB', 'color' => 'Borgoña', 'price_cash' => 110000, 'price_gateway' => 114000],
        ]],
]];
$colorIndex = sheet_color_index($colorBase);
expect(array_keys($colorIndex) === ['Q1-NEGRO', 'Q1-ROSA'] && $colorIndex['Q1-ROSA']['available'] === false,
    'hoja: filas por color solo para colores sin variante propia, con el id del feed', $colorIndex);
$plan = sheet_sync_plan($colorBase, [], [
    'Q1' => ['price_cash' => 100000, 'price_gateway' => 104000, 'available' => true],
    'Q1-NEGRO' => ['price_cash' => 1, 'price_gateway' => 1, 'available' => false],
    'Q1-ROSA' => ['price_cash' => 100000, 'price_gateway' => 104000, 'available' => true],
], 0.15);
expect($plan['abort'] === null && ($plan['overlay']['Q1-NEGRO'] ?? null) === ['sku' => 'Q1', 'color' => 'Negro', 'available' => false]
    && ($plan['overlay']['Q1-ROSA']['available'] ?? null) === true && count($plan['changes']) === 2 && $plan['warnings'] === [],
    'hoja: fila por color cambia solo la disponibilidad (ignora su precio)', $plan);
$applied = apply_sheet_overlay($colorBase, $plan['overlay']);
expect($applied['products'][0]['variants'][0]['color_available'] === ['Negro' => false, 'Rosa' => true]
    && $applied['products'][0]['variants'][0]['price_cash'] === 100000 && !isset($applied['products'][0]['variants'][1]['color_available']),
    'hoja: la fila por color llega a la variante como color_available', $applied);
$overlayFile = tempnam(sys_get_temp_dir(), 'tt');
file_put_contents($overlayFile, json_encode(['skus' => $plan['overlay']]));
expect(load_sheet_overlay($overlayFile) === $plan['overlay'], 'hoja: el archivo guardado conserva las filas por color');
@unlink($overlayFile);
$plan = sheet_sync_plan($colorBase, ['Q1-NEGRO' => ['sku' => 'Q1', 'color' => 'Negro', 'available' => false]],
    ['Q1' => ['price_cash' => 100000, 'price_gateway' => 104000, 'available' => true]], 0.15);
expect(($plan['overlay']['Q1-NEGRO']['available'] ?? null) === false && str_contains(implode(' ', $plan['warnings']), 'Q 128 GB Negro'),
    'hoja: fila por color que sale de la hoja conserva su último valor', $plan);

// Sin fila general: el precio sale de las filas por color y la variante queda disponible si algún color lo está.
$plan = sheet_sync_plan($colorBase, [], [
    'Q1-NEGRO' => ['price_cash' => 105000, 'price_gateway' => 109000, 'available' => false],
    'Q1-ROSA' => ['price_cash' => 105000, 'price_gateway' => 109000, 'available' => true],
], 0.15);
expect($plan['abort'] === null && ($plan['overlay']['Q1'] ?? null) === ['price_cash' => 105000, 'price_gateway' => 109000, 'available' => true]
    && ($plan['overlay']['Q1-NEGRO']['available'] ?? null) === false && !str_contains(implode(' ', $plan['warnings']), 'ya no aparece'),
    'hoja: solo filas por color, el precio de la variante sale de ellas', $plan);
$plan = sheet_sync_plan($colorBase, [], [
    'Q1-NEGRO' => ['price_cash' => 105000, 'price_gateway' => 109000, 'available' => false],
    'Q1-ROSA' => ['price_cash' => 106000, 'price_gateway' => 110000, 'available' => true],
], 0.15);
expect(($plan['overlay']['Q1']['price_cash'] ?? null) === 100000 && ($plan['overlay']['Q1']['available'] ?? null) === true
    && str_contains(implode(' ', $plan['warnings']), 'precios distintos'), 'hoja: colores con precios distintos dejan el precio actual y avisan', $plan);

$realCatalog = load_json_file(APP_PATH . '/data/products.json');
$ip16 = null;
foreach ($realCatalog['products'] as $pi => $p) {
    if ($p['slug'] === 'iphone-16') {
        $ip16 = $pi;
    }
}
$withColors = apply_sheet_overlay($realCatalog, [
    'IP16-128-NEGRO' => ['sku' => 'IP16-128', 'color' => 'Negro', 'available' => false],
    'IP16-128-ROSA' => ['sku' => 'IP16-128', 'color' => 'Rosa', 'available' => true],
]);
$report = (new ProductValidator((array) config('categories', []), (array) config('brands', [])))->validateCatalog($withColors);
$p16 = null;
foreach ($report['products'] as $entry) {
    if (($entry['product']['slug'] ?? null) === 'iphone-16') {
        $p16 = $entry['product'];
    }
}
$m16 = $p16 !== null ? product_presenter()->detail($p16)['client']['m'] : [];
$byColor16 = array_column($m16, 'available', 'color');
expect($ip16 !== null && ($byColor16['Negro'] ?? null) === false && ($byColor16['Rosa'] ?? null) === true && ($byColor16['Blanco'] ?? null) === true,
    'hoja: en la ficha real, Negro agotado y Rosa disponible por sus filas de color', $byColor16);

expect(sheet_sync_email(['ok' => true, 'changes' => [], 'warnings' => [], 'error' => null, 'written' => false]) === null
    && str_contains(sheet_sync_email(['ok' => false, 'changes' => [], 'warnings' => [], 'error' => 'x', 'written' => false])['subject'], 'FALLÓ'), 'hoja: correo solo si hay algo que contar');


// GTIN (código de barras de la caja): columna gtin de la hoja, por id del feed.
expect(gtin_problem('195949036514') === null && gtin_problem('4006381333931') === null && gtin_problem('96385074') === null
    && gtin_problem('0' . '4006381333931') === null, 'gtin: acepta UPC-12, EAN-13, GTIN-8 y GTIN-14 con dígito de control bueno');
expect(str_contains((string) gtin_problem('195949036515'), 'control') && str_contains((string) gtin_problem('19594903651'), '11 dígitos')
    && str_contains((string) gtin_problem('19594903651X'), 'números') && str_contains((string) gtin_problem('2000000000015'), 'interno')
    && str_contains((string) gtin_problem('400000000015'), 'interno'), 'gtin: rechaza control malo, largo raro, letras y prefijos reservados (2, 04 en UPC)');
expect(gtin_normalize(' 0 19594-9036514 ') === '0195949036514', 'gtin: quita espacios y guiones');
$parsed = parse_sheet_csv("sku,precio_venta,precio_pasarela,disponible,gtin
A1,100000,104000,Sí,1959 4903 6514
B2,#N/A,#N/A,#N/A,195949036521
C3,200000,207000,No,
");
expect($parsed['gtins'] === ['A1' => '195949036514', 'B2' => '195949036521', 'C3' => ''] && array_keys($parsed['rows']) === ['A1', 'C3'],
    'gtin: la hoja lee el GTIN aunque el precio de la fila esté ilegible', $parsed['gtins']);
expect(parse_sheet_csv("sku,precio_venta,precio_pasarela,disponible
A1,100000,104000,Sí")['gtins'] === null, 'gtin: sin columna gtin no se toca nada');
$gtinBase = ['products' => [['slug' => 'g', 'name' => 'G', 'variants' => array_map(
    static fn (string $sku): array => ['sku' => $sku, 'price_cash' => 100000, 'price_gateway' => 104000], ['A1', 'B2', 'C3', 'D4', 'E5'])]]];
$gp = sheet_gtin_plan($gtinBase, ['C3' => '195949036538', 'D4' => '195949036545'], [
    'A1' => '195949036514', 'B2' => '195949036515', 'C3' => '', 'ZZ' => '195949036552',
]);
expect($gp['gtins'] === ['A1' => '195949036514', 'D4' => '195949036545'] && count($gp['changes']) === 2 && count($gp['warnings']) === 1
    && str_contains($gp['warnings'][0], 'control'), 'gtin: nuevo entra, inválido avisa, celda vacía lo quita y fila ausente conserva el suyo', $gp);
$gp = sheet_gtin_plan($gtinBase, [], ['A1' => '195949036514', 'B2' => '195949036514', 'C3' => '195949036538']);
expect($gp['gtins'] === ['C3' => '195949036538'] && str_contains(implode(' ', $gp['warnings']), 'repetido'), 'gtin: repetido entre filas se descarta en ambas', $gp);
$gtinNow = ['A1' => '195949036514', 'B2' => '195949036521', 'C3' => '195949036538', 'D4' => '195949036545'];
$gp = sheet_gtin_plan($gtinBase, $gtinNow, ['A1' => '195949036521', 'B2' => '195949036538', 'C3' => '195949036545', 'D4' => '195949036514', 'E5' => '195949036552']);
expect($gp['gtins'] === $gtinNow && $gp['changes'] === [] && str_contains(implode(' ', $gp['warnings']), 'ordenó'), 'gtin: 3 o más GTIN publicados que cambian a la vez no se aplican (columna ordenada)', $gp);
$gp = sheet_gtin_plan($gtinBase, $gtinNow, ['A1' => '195949036521', 'B2' => '195949036514', 'E5' => '195949036552']);
expect($gp['gtins'] === ['A1' => '195949036521', 'B2' => '195949036514', 'C3' => '195949036538', 'D4' => '195949036545', 'E5' => '195949036552'] && count($gp['changes']) === 3,
    'gtin: hasta 2 cambios de GTIN publicados se aplican', $gp);
expect(sheet_gtin_plan($gtinBase, $gtinNow, null)['gtins'] === $gtinNow, 'gtin: hoja sin columna gtin conserva los publicados');
$gtinFile = tempnam(sys_get_temp_dir(), 'tt');
sheet_write_overlay($gtinFile, ['A1' => ['price_cash' => 100000, 'price_gateway' => 104000, 'available' => true]], ['A1' => '195949036514']);
expect(load_sheet_gtins($gtinFile) === ['A1' => '195949036514'] && isset(load_sheet_overlay($gtinFile)['A1']), 'gtin: se guarda en "gtins" junto a los precios');
@unlink($gtinFile);
foreach (glob(dirname($gtinFile) . '/history/sheet-prices-*.json') ?: [] as $stale) {
    @unlink($stale);
}


// --- Feed de Google Merchant ---------------------------------------------------------
product_repository(new \Taptop\Repositories\JsonProductRepository($inStockPath, APP_PATH . '/data/specs.json', $validator));
$feedItems = static function (): array {
    ob_start();
    @page_merchant_feed();
    $xml = simplexml_load_string((string) ob_get_clean());
    $items = [];
    foreach ($xml !== false ? $xml->channel->item : [] as $item) {
        $g = $item->children('http://base.google.com/ns/1.0');
        $items[(string) $g->id] = ['title' => (string) $item->title, 'description' => (string) $item->description, 'link' => (string) $item->link, 'g' => $g];
    }
    return $items;
};
$feed = $feedItems();
$lav = $feed['IP17-256-LAVANDA'] ?? null;
expect($lav !== null && $lav['title'] === 'Apple iPhone 17 256 GB Lavanda', 'feed: título con marca, modelo, capacidad y color', $lav['title'] ?? array_keys($feed));
expect(($feed['SGS26U-512-NEGRO']['title'] ?? null) === 'Samsung Galaxy S26 Ultra 512 GB Negro', 'feed: sin marca repetida si el nombre ya la trae', $feed['SGS26U-512-NEGRO']['title'] ?? null);
$genericTitle = feed_title(product(['name' => 'Cargador para iPhone', 'brand' => 'generico', 'category' => 'adaptadores']), null, ['storage' => null]);
expect($genericTitle === 'Cargador para iPhone', 'feed: el genérico no lleva marca en el título', $genericTitle);
// Google no admite en descripción, destacados ni detalles: envío, garantía/políticas, precio ni el nombre de la tienda.
$storeText = '/env[ií]o|garant[ií]a|gratis|\$|taptop|compra /iu';
expect($lav !== null && str_starts_with($lav['description'], 'El iPhone 17 tiene pantalla de 6,3 pulgadas a 120 Hz') && preg_match($storeText, $lav['description']) !== 1,
    'feed: descripción del producto (intro de la ficha sin envío, garantía ni tienda)', $lav['description'] ?? null);
$storeDescriptions = array_keys(array_filter($feed, static fn (array $i): bool => $i['description'] === '' || preg_match($storeText, $i['description']) === 1));
expect($feed !== [] && $storeDescriptions === [], 'feed: ninguna descripción vacía ni con envío, garantía, precio o la tienda', $storeDescriptions);
$watchDescription = feed_description(product_repository()->findBySlug('apple-watch-series-12'));
expect($watchDescription === 'Apple Watch Series 12 original: caja de 42 o 46 mm, hasta 24 h de batería y resistente al agua hasta 50 m.', 'feed: sin intro, la descripción sale de la meta sin el precio', $watchDescription);
$gList = static fn (?array $item, string $field): array => $item !== null ? array_map('strval', iterator_to_array($item['g']->{$field}, false)) : [];
$highlights = $gList($lav, 'product_highlight');
expect($highlights === ['Pantalla de 6,3 pulgadas a 120 Hz', 'Chip A19', 'Cámara Fusion de 48 MP', 'Hasta 30 h de video'], 'feed: destacados = puntos de la ficha, sin garantía ni la tienda', $highlights);
$badHighlights = [];
foreach ($feed as $id => $item) {
    $list = $gList($item, 'product_highlight');
    $wrong = array_filter($list, static fn (string $h): bool => mb_strlen($h) > 150 || preg_match($storeText, $h) === 1);
    if (count($list) === 1 || count($list) > 6 || $wrong !== []) {
        $badHighlights[] = $id;
    }
}
expect($badHighlights === [], 'feed: destacados ausentes o entre 2 y 6 (Google rechaza menos de 2), cortos y sin la tienda', $badHighlights);
expect(feed_highlights(['slides' => [['title' => 'Chip A19']]]) === [], 'feed: con un solo punto no se envían destacados');
$wordy = feed_highlights(['slides' => [['title' => 'Cámara'], ['title' => 'Chip A19'], ['title' => 'Diseño ultradelgado']]]);
expect($wordy === ['Chip A19', 'Diseño ultradelgado'], 'feed: un título de una sola palabra ("Cámara") no es un destacado', $wordy);
$detailsOf = static function (?array $item): array {
    $out = [];
    foreach ($item !== null ? $item['g']->product_detail : [] as $d) {
        $out[(string) $d->attribute_name] = (string) $d->attribute_value;
    }
    return $out;
};
$lavDetails = $detailsOf($lav);
expect(($lavDetails['Chip'] ?? null) === 'A19, CPU de 6 núcleos, GPU de 5 núcleos, Neural Engine de 16 núcleos' && ($lavDetails['Peso'] ?? null) === '177 g' && !isset($lavDetails['Almacenamiento']),
    'feed: detalles = ficha técnica de la página, sin repetir la capacidad (va en talla)', $lavDetails);
$mbaDetails = $detailsOf($feed['MBA-M5-16-512-PLATA'] ?? null);
expect(isset($mbaDetails['Chip']) && !isset($mbaDetails['Almacenamiento']) && !isset($mbaDetails['Memoria unificada']), 'feed: en Mac la memoria y el almacenamiento van en la talla, no en detalles', array_keys($mbaDetails));
$pmDetails = $detailsOf($feed['IP17PM-256-ESIM-PLA'] ?? null);
expect(($pmDetails['Versión'] ?? null) === 'eSIM' && !isset($pmDetails['SIM']), 'feed: la versión (eSIM) reemplaza el texto de "dos versiones" de la ficha', $pmDetails);
$badDetails = [];
foreach ($feed as $id => $item) {
    foreach ($detailsOf($item) as $name => $value) {
        if ($value === '' || mb_strlen($value) > 150 || preg_match($storeText, $value) === 1) {
            $badDetails[] = "{$id}: {$name}";
        }
    }
}
expect($badDetails === [], 'feed: detalles de 150 caracteres o menos y sin texto de la tienda', $badDetails);
$watchItems = array_values(array_filter($feed, static fn (array $i): bool => str_starts_with((string) $i['g']->id, 'AW-S12-')));
$watchColors = array_map(static fn (array $i): string => (string) $i['g']->color, $watchItems);
expect(count($watchItems) === 2 && in_array('Oro claro/Arena', $watchColors, true) && count(array_unique($watchColors)) === 2
    && (string) $watchItems[0]['g']->size === '42 mm' && (string) $watchItems[0]['g']->material === 'Aluminio',
    'feed: las configuraciones del reloj se distinguen por color (caja/correa), talla y material', $watchColors);
expect(shipping_cost_for(149999) === (int) config('shipping_cost') && shipping_cost_for(150000) === 0, 'envío: una sola regla de costo por precio (la usan carrito, feed y schema)');
$cfgMinFeed = config('free_shipping_min');
config_override('free_shipping_min', 3500000); // entre contado (3.450.000) y en línea (3.564.000) del iPhone 17
$feedEdge = $feedItems();
config_override('free_shipping_min', 3600000); // por encima del precio en línea
$feedAbove = $feedItems();
config_override('free_shipping_min', $cfgMinFeed);
$shipOf = static fn (array $f): string => (string) ($f['IP17-256-LAVANDA']['g']->shipping->price ?? '');
expect($shipOf($feed) === '0 COP' && $shipOf($feedEdge) === '0 COP' && $shipOf($feedAbove) === config('shipping_cost') . ' COP',
    'feed: envío según el precio en línea, que es el precio del feed (regla del carrito)', [$shipOf($feedEdge), $shipOf($feedAbove)]);

// --- Schema de la ficha: grupo de variantes (resultados de comerciante en Google) ---------
$pageLd = static function (string $slug, array $get = []): array {
    $saved = $_GET;
    $_GET = $get;
    ob_start();
    @page_product($slug);
    $html = (string) ob_get_clean();
    $_GET = $saved;
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    foreach ($m[1] as $json) {
        $data = json_decode($json, true);
        if (in_array($data['@type'] ?? null, ['Product', 'ProductGroup'], true)) {
            return $data;
        }
    }
    return [];
};
$group = $pageLd('iphone-17');
$variantIds = array_column($group['hasVariant'] ?? [], 'sku');
sort($variantIds);
$feed17 = array_values(array_filter(array_keys($feed), static fn (string $id): bool => str_starts_with($id, 'IP17-256-')));
sort($feed17);
expect(($group['@type'] ?? null) === 'ProductGroup' && ($group['productGroupID'] ?? null) === 'iphone-17' && $variantIds === $feed17 && ($group['variesBy'] ?? null) === ['https://schema.org/color'],
    'schema: la ficha publica un ProductGroup con las mismas variantes (sku) que el feed', [$group['@type'] ?? null, $variantIds, $group['variesBy'] ?? null]);
expect(($group['description'] ?? null) === feed_description(product_repository()->findBySlug('iphone-17')) && !str_contains((string) json_encode($group), 'AggregateOffer'),
    'schema: descripción del producto (igual al feed) y sin AggregateOffer para variantes');
$lavLd = array_values(array_filter($group['hasVariant'] ?? [], static fn (array $v): bool => ($v['sku'] ?? '') === 'IP17-256-LAVANDA'))[0] ?? [];
expect(($lavLd['offers']['@type'] ?? null) === 'Offer' && ($lavLd['offers']['price'] ?? 0) . ' COP' === (string) ($lav['g']->price ?? '') && ($lavLd['color'] ?? null) === 'Lavanda' && ($lavLd['size'] ?? null) === '256 GB'
    && ($lavLd['offers']['url'] ?? null) === ($lav['link'] ?? '-') && !empty($lavLd['image']) && !empty($lavLd['name'])
    && ($lavLd['offers']['shippingDetails']['shippingRate']['value'] ?? null) === 0 && isset($lavLd['offers']['hasMerchantReturnPolicy']),
    'schema: cada variante con su Offer (mismo precio y enlace que el feed, envío y devoluciones)', $lavLd);
$pm18 = $pageLd('iphone-18-pro-max');
$feed18 = array_filter(array_keys($feed), static fn (string $id): bool => str_starts_with($id, 'IP18PM-'));
expect(($pm18['variesBy'] ?? null) === ['https://schema.org/color', 'https://schema.org/size'] && count($pm18['hasVariant'] ?? []) === count($feed18), 'schema: varía por color y capacidad cuando hay varias', [$pm18['variesBy'] ?? null, count($pm18['hasVariant'] ?? [])]);
$s26 = $pageLd('samsung-galaxy-s26-ultra');
$feedS26 = array_filter(array_keys($feed), static fn (string $id): bool => str_starts_with($id, 'SGS26U-'));
$noImage = array_filter($s26['hasVariant'] ?? [], static fn (array $v): bool => empty($v['image']));
expect(count($s26['hasVariant'] ?? []) === count($feedS26) && $noImage === [], 'schema: como el feed, sin las variantes que no tienen foto (Google exige imagen)', [count($s26['hasVariant'] ?? []), count($feedS26)]);
$single = $pageLd('apple-watch-ultra-4');
expect(($single['@type'] ?? null) === 'Product' && ($single['offers']['@type'] ?? null) === 'Offer' && ($single['sku'] ?? null) === 'AW-U4-49-TI-NEGRO-NEGRO-SM-CEL', 'schema: con una sola variante, Product con su Offer', $single['@type'] ?? null);
$picked = $pageLd('iphone-17', ['config' => 'IP17-256', 'color' => 'lavanda']);
expect(($picked['@type'] ?? null) === 'Product' && ($picked['sku'] ?? null) === 'IP17-256-LAVANDA' && ($picked['inProductGroupWithID'] ?? null) === 'iphone-17' && ($picked['color'] ?? null) === 'Lavanda'
    && ($picked['offers']['@type'] ?? null) === 'Offer' && ($picked['offers']['price'] ?? 0) . ' COP' === (string) ($lav['g']->price ?? ''),
    'schema: la URL del feed (?config=&color=) describe esa variante y su grupo', $picked);
// GTIN publicado: en el feed reemplaza identifier_exists=no y en el schema va en el Product de su variante (gtin12/gtin13).
$gtinFile = tempnam(sys_get_temp_dir(), 'tt');
file_put_contents($gtinFile, json_encode(['skus' => [], 'gtins' => ['IP17-256-LAVANDA' => '195949036514', 'AW-U4-49-TI-NEGRO-NEGRO-SM-CEL' => '4006381333931']]));
config_override('sheet_sync.overlay_file', $gtinFile);
$feedG = $feedItems();
$groupG = $pageLd('iphone-17');
$lavG = array_values(array_filter($groupG['hasVariant'] ?? [], static fn (array $v): bool => ($v['sku'] ?? '') === 'IP17-256-LAVANDA'))[0] ?? [];
$otherG = array_values(array_filter($groupG['hasVariant'] ?? [], static fn (array $v): bool => ($v['sku'] ?? '') !== 'IP17-256-LAVANDA'))[0] ?? [];
$pickedG = $pageLd('iphone-17', ['config' => 'IP17-256', 'color' => 'lavanda']);
$singleG = $pageLd('apple-watch-ultra-4');
config_override('sheet_sync.overlay_file', '');
@unlink($gtinFile);
$lavFeedG = $feedG['IP17-256-LAVANDA']['g'] ?? null;
expect($lavFeedG !== null && (string) $lavFeedG->gtin === '195949036514' && !isset($lavFeedG->identifier_exists)
    && (string) ($feedG['SGS26U-512-NEGRO']['g']->identifier_exists ?? '') === 'no' && !isset($feedG['SGS26U-512-NEGRO']['g']->gtin),
    'feed: con GTIN manda g:gtin y quita identifier_exists; sin GTIN sigue identifier_exists=no');
expect(($lavG['gtin12'] ?? null) === '195949036514' && !isset($lavG['offers']['gtin12']) && !isset($otherG['gtin12']) && !isset($groupG['gtin12'])
    && ($pickedG['gtin12'] ?? null) === '195949036514' && ($singleG['gtin13'] ?? null) === '4006381333931',
    'schema: el GTIN va en el Product de su variante con la propiedad de su largo, no en el Offer ni en el grupo', [$lavG['gtin12'] ?? null, $pickedG['gtin12'] ?? null, $singleG['gtin13'] ?? null]);

$policy = merchant_return_policy_jsonld();
expect(($policy['returnFees'] ?? null) === 'https://schema.org/ReturnFeesCustomerResponsibility' && str_ends_with((string) ($policy['merchantReturnLink'] ?? ''), '/garantia#retracto') && !isset($policy['returnShippingFeesAmount']),
    'schema: devolución por cuenta del cliente y enlace a la página de garantía y devoluciones', $policy);

echo "\n{$passed} pasaron, {$failed} fallaron\n";
exit($failed === 0 ? 0 : 1);
