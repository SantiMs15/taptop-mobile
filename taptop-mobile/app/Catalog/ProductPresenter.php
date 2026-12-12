<?php

declare(strict_types=1);

namespace Taptop\Catalog;

/**
 * Convierte un producto del repositorio en lo que necesitan las vistas.
 *
 * Calcula en el servidor la matriz color × opción (capacidad/nota) con precios, envío,
 * disponibilidad y el enlace de WhatsApp ya armado. El JavaScript solo elige entre
 * esas entradas: nunca calcula un precio (sección 8 y 10.7 del brief).
 */
final class ProductPresenter
{
    public const LABEL_CASH = 'Consignación o transferencia';
    public const LABEL_GATEWAY = 'Con tarjeta / pasarela de pago';
    public const CTA_CONFIRM = 'Confirmar disponibilidad';
    public const CTA_ASK = 'Preguntar por disponibilidad';

    public function __construct(
        private readonly string $soldOutMode = 'mark',
        private readonly bool $showPlaceholders = true,
    ) {
    }

    /** Tarjeta del listado. null si el modo 'hide' deja el producto sin nada disponible. */
    public function card(array $product, string $page): ?array
    {
        return $this->build($product, 'tarjeta', $page, $this->soldOutMode, null);
    }

    /**
     * Detalle: nunca se oculta (un enlace compartido no debe romperse), a lo sumo se marca agotado.
     * $preferredSku (de ?config=) abre en esa variante (configuración o capacidad) si existe y está
     * disponible; $preferredColor (slug de ?color=) en ese color. Así cada enlace del feed de Google
     * Merchant abre con el precio y la foto de su variante.
     */
    public function detail(array $product, ?string $preferredSku = null, ?string $preferredColor = null): array
    {
        $view = $this->build($product, 'detalle', 'detalle', $this->soldOutMode, $preferredSku, $preferredColor)
            ?? $this->build($product, 'detalle', 'detalle', 'mark', $preferredSku, $preferredColor);
        $view['slides'] = $this->slides($product, $view);
        // Fotos de los slides por color, para que color-swatches.js las cambie junto con la principal.
        $view['client']['slides'] = array_map(
            static fn (array $s): array => ['title' => $s['title'], 'byColor' => $s['byColor']],
            $view['slides']
        );
        $view['client']['gallery'] = $this->gallery($product, $view);
        $view['gallery'] = $view['client']['gallery'][$view['selected']['color'] ?? 0] ?? [];
        $view['sizes'] = $product['sizes'] ?? [];
        $view['specs'] = $product['specs'];
        $view['specs_status'] = $product['specs_status'];
        $view['question_wa'] = whatsapp_link(wa_message_question($product));
        $view['client']['srcsets'] = self::srcsets($view['client']);
        return $view;
    }

    /**
     * srcset de cada foto que color-swatches.js puede mostrar (principal por color, slides,
     * miniaturas), para que al cambiar de color también use la versión liviana.
     * @return array<string, string> src => srcset
     */
    private static function srcsets(array $client): array
    {
        $map = [];
        array_walk_recursive($client, static function (mixed $value) use (&$map): void {
            if (is_string($value) && str_starts_with($value, '/assets/images/') && !isset($map[$value])) {
                $srcset = image_srcset($value);
                if ($srcset !== '') {
                    $map[$value] = $srcset;
                }
            }
        });
        return $map;
    }

    public function showPlaceholders(): bool
    {
        return $this->showPlaceholders;
    }

    private function build(array $product, string $placement, string $page, string $mode, ?string $preferredSku, ?string $preferredColor = null): ?array
    {
        $kind = placeholder_kind($product);
        $hasColors = $product['colors'] !== [];
        $colors = $hasColors ? $product['colors'] : [null];
        $configurable = ($product['options'] ?? []) !== [];

        // Con options (configurador) cada variante es su propia opción; si no, se agrupan por capacidad/nota.
        $options = [];
        foreach ($product['variants'] as $variant) {
            $attrs = $variant['attrs'] ?? null;
            $key = $attrs !== null ? 'sku:' . $variant['sku'] : ($variant['storage'] ?? '') . '|' . ($variant['note'] ?? '');
            $options[$key] ??= ['storage' => $variant['storage'], 'note' => $variant['note'], 'sku' => $attrs !== null ? $variant['sku'] : null, 'attrs' => $attrs];
        }
        $options = array_values($options);

        // 1) Matriz completa con disponibilidad.
        $raw = [];
        foreach ($colors as $ci => $color) {
            foreach ($options as $oi => $option) {
                $variant = $this->resolveVariant($product['variants'], $option, $color['name'] ?? null);
                if ($variant === null) {
                    continue;
                }
                $available = $mode === 'show'
                    || ($product['available'] && $variant['available']
                        // La fila SKU-COLOR de la hoja manda sobre el "available" del color en products.json.
                        && ($color === null || ($variant['color_available'][$color['name']] ?? ($color['available'] ?? true))));
                if ($mode === 'hide' && !$available) {
                    continue;
                }
                $raw[$ci][$oi] = ['variant' => $variant, 'available' => $available];
            }
        }
        if ($raw === []) {
            return null;
        }

        // 2) Colores y opciones que quedan (en 'hide' se podan los vacíos) con índices nuevos.
        $keptColors = array_keys($raw);
        $keptOptions = [];
        foreach ($raw as $row) {
            foreach (array_keys($row) as $oi) {
                $keptOptions[$oi] = true;
            }
        }
        ksort($keptOptions);
        $keptOptions = array_keys($keptOptions);
        $optionMap = array_flip($keptOptions);

        $viewOptions = [];
        foreach ($keptOptions as $newOi => $oi) {
            $option = $options[$oi];
            $viewOptions[] = [
                'index' => $newOi,
                'storage' => $option['storage'],
                'note' => $option['note'],
                'attrs' => $option['attrs'],
                'label' => $option['attrs'] !== null ? config_label($option['attrs']) : ($option['storage'] ?? $option['note'] ?? 'Única'),
                'sub' => $option['storage'] !== null ? $option['note'] : null,
            ];
        }

        $trackBase = track_product_params($product, $placement, $page);
        $entries = [];
        $viewColors = [];
        $best = null;
        $bestAny = null;
        $availablePrices = [];
        $allPrices = [];
        foreach ($keptColors as $newCi => $ci) {
            $color = $colors[$ci];
            $colorName = $color['name'] ?? null;
            $colorHasStock = false;
            foreach ($raw[$ci] as $oi => $cell) {
                $newOi = $optionMap[$oi];
                $variant = $cell['variant'];
                $available = $cell['available'];
                $shipping = shipping_info($variant['price_cash'], $variant['price_gateway']);
                $entry = [
                    'sku' => $variant['sku'],
                    'available' => $available,
                    'cash' => $variant['price_cash'],
                    'gw' => $variant['price_gateway'],
                    'cash_f' => format_price($variant['price_cash']),
                    'gw_f' => format_price($variant['price_gateway']),
                    'ship' => $shipping['label'],
                    'ship_free' => $shipping['free'] || $shipping['partial'],
                    'wa' => whatsapp_link($available
                        ? wa_message_confirm($product, $colorName, $variant)
                        : wa_message_sold_out($product, $colorName, $variant)),
                    'cta' => $available ? self::CTA_CONFIRM : self::CTA_ASK,
                    'buy' => $available ? buy_path($product['slug'], $variant['sku'], $colorName) : null,
                    'color' => $colorName,
                    'storage' => ($variant['attrs'] ?? null) !== null ? config_label($variant['attrs']) : ($variant['storage'] ?? $variant['note']),
                    'img' => $variant['image'] ?? null,
                ];
                $key = ($hasColors ? (string) $newCi : '_') . '|' . $newOi;
                $entries[$key] = $entry;
                $allPrices[$variant['price_cash']] = true;
                // Inicial: el más barato entre los colores con foto propia; sin fotos, el más barato.
                $candidate = [
                    $variant['sku'] === $preferredSku ? 0 : 1,
                    $preferredColor !== null && $colorName !== null && color_slug($colorName) !== $preferredColor ? 1 : 0,
                    ($color['image'] ?? null) === null ? 1 : 0, $variant['price_cash'], $newCi, $newOi,
                ];
                if ($bestAny === null || $candidate < $bestAny) {
                    $bestAny = $candidate;
                }
                if ($available) {
                    $colorHasStock = true;
                    $availablePrices[$variant['price_cash']] = true;
                    if ($best === null || $candidate < $best) {
                        $best = $candidate;
                    }
                }
            }
            if ($color !== null) {
                $viewColors[] = [
                    'index' => $newCi,
                    'name' => $color['name'],
                    'hex' => $color['hex'],
                    'image' => $color['image'],
                    'available' => $colorHasStock,
                ];
            }
        }

        $allSoldOut = $best === null;
        [, , , , $selColor, $selOption] = $best ?? $bestAny;
        $selectedKey = ($hasColors ? (string) $selColor : '_') . '|' . $selOption;
        $current = $entries[$selectedKey];
        // "Desde" solo cuando lo mostrado es lo más barato: no si ?config= eligió otra configuración.
        $from = count($allSoldOut ? $allPrices : $availablePrices) > 1 && $current['sku'] !== $preferredSku && $preferredColor === null;

        // Opciones disponibles para el color inicial (el JS las recalcula al cambiar de color).
        foreach ($viewOptions as &$option) {
            $entry = $entries[($hasColors ? (string) $selColor : '_') . '|' . $option['index']] ?? null;
            $option['exists'] = $entry !== null;
            $option['available'] = $entry !== null && $entry['available'];
        }
        unset($option);

        $selectedColor = $hasColors ? $viewColors[$selColor] : null;
        $hex = $selectedColor['hex'] ?? placeholder_default_hex($kind);
        $image = $selectedColor['image'] ?? null;
        $subjectSuffix = $selectedColor['name'] ?? null;
        if ($configurable) {
            // Configurador: la foto es la de la configuración; sin foto, la silueta con el color de la caja.
            $image = $current['img'];
            $subjectSuffix = $current['storage'];
            $variantAttrs = $options[$keptOptions[$selOption]]['attrs'];
            foreach ($product['options'] as $axis) {
                if (($axis['hex'] ?? null) !== null) {
                    $hex = $axis['hex'][$variantAttrs[$axis['name']]];
                    break;
                }
            }
        }

        $singleOption = !$configurable && count($viewOptions) === 1 ? $viewOptions[0] : null;

        return [
            'slug' => $product['slug'],
            'name' => $product['name'],
            'brand' => $product['brand'],
            'brand_label' => brand_label($product['brand']),
            'brand_original' => brand_is_original($product['brand']),
            'category' => $product['category'],
            'category_label' => category_label($product['category']),
            'url' => url('/productos/' . $product['slug']),
            'placement' => $placement,
            'kind' => $kind,
            'colors' => $viewColors,
            'options' => $viewOptions,
            'single_option' => $singleOption !== null && ($singleOption['storage'] !== null || $singleOption['note'] !== null)
                ? trim($singleOption['label'] . ($singleOption['sub'] !== null ? ', ' . $singleOption['sub'] : ''))
                : null,
            'selected' => ['color' => $hasColors ? $selColor : null, 'option' => $selOption],
            'current' => $current,
            'from' => $from,
            'all_sold_out' => $allSoldOut,
            'media' => [
                'image' => $image,
                'hex' => $hex,
                'placeholder' => $image === null && $this->showPlaceholders,
                'alt' => $configurable
                    ? ($image === null ? 'Imagen de referencia de ' : '') . $product['name'] . ' ' . $subjectSuffix
                    : $this->altText($product['name'], $subjectSuffix, $image === null),
            ],
            'track' => $trackBase,
            'client' => [
                'colors' => array_map(static fn (array $c): array => [
                    'name' => $c['name'],
                    'hex' => $c['hex'],
                    'image' => $c['image'],
                    'available' => $c['available'],
                ], $viewColors),
                'options' => array_map(static fn (array $o): array => ['label' => $o['label'], 'sub' => $o['sub']], $viewOptions),
                'm' => $entries,
                'sel' => ['c' => $hasColors ? $selColor : null, 'o' => $selOption],
                'from' => $from,
                'name' => $product['name'],
                'placeholderAlt' => 'Imagen de referencia de ' . $product['name'],
            ] + ($configurable ? ['cfg' => $this->configurator($product, $viewOptions)] : []),
        ];
    }

    /**
     * Datos del configurador para color-swatches.js: los ejes con todos sus valores, por cada
     * opción (configuración) el índice de su valor en cada eje, y el enlace de WhatsApp para
     * preguntar por una combinación sin variante ({CONFIG} lo reemplaza el JS con 'label' llenada).
     * @return array{axes: list<array{name: string, values: list<string>}>, opts: list<list<int>>, label: string, ask: string}
     */
    private function configurator(array $product, array $viewOptions): array
    {
        $opts = [];
        foreach ($viewOptions as $option) {
            $opts[] = array_map(
                static fn (array $axis): int => (int) array_search($option['attrs'][$axis['name']], $axis['values'], true),
                $product['options']
            );
        }
        return [
            'axes' => $product['options'],
            'opts' => $opts,
            'label' => config_label_template(array_column($product['options'], 'name')),
            'ask' => whatsapp_link(wa_message_config_ask($product)),
        ];
    }

    /** Variante para una opción y un color: primero la de precio propio del color, luego la general. */
    private function resolveVariant(array $variants, array $option, ?string $colorName): ?array
    {
        if ($option['sku'] !== null) {
            foreach ($variants as $variant) {
                if ($variant['sku'] === $option['sku']) {
                    return $variant;
                }
            }
            return null;
        }
        $generic = null;
        foreach ($variants as $variant) {
            if ($variant['storage'] !== $option['storage'] || $variant['note'] !== $option['note']) {
                continue;
            }
            if ($colorName !== null && $variant['color'] === $colorName) {
                return $variant;
            }
            if ($variant['color'] === null) {
                $generic ??= $variant;
            }
        }
        return $generic;
    }

    /**
     * Slides de descripción (6.2): foto propia + titular de la ficha. Cada slide puede tener una
     * foto por color ("images"); el color sin foto usa "image" y, si tampoco hay, la silueta teñida.
     * Sin ninguna foto propia el slider se omite, salvo en la Etapa 0 con placeholders activos.
     * Con menos de 2 slides no hay sección (el iPad A16 usa 2: solo tiene tres fotos).
     * 'byColor' (una ruta o null por color, en el orden de 'colors') lo usa color-swatches.js.
     */
    private function slides(array $product, array $view): array
    {
        $slides = [];
        $colors = $view['colors'];
        $selected = $view['selected']['color'];
        $selectedColor = $selected !== null ? $colors[$selected] : null;
        foreach ($product['slides'] as $slide) {
            $byColor = array_map(
                static fn (array $c): ?string => $slide['images'][$c['name']] ?? $slide['image'],
                $colors
            );
            $image = $selected !== null ? $byColor[$selected] : $slide['image'];
            $hasPhoto = $slide['image'] !== null || $slide['images'] !== [];
            if (!$hasPhoto && !$this->showPlaceholders) {
                continue;
            }
            $subject = $selectedColor !== null ? $product['name'] . ' en ' . $selectedColor['name'] : $product['name'];
            $slides[] = [
                'title' => $slide['title'],
                'image' => $image,
                'byColor' => $byColor,
                'hex' => $selectedColor['hex'] ?? placeholder_default_hex($view['kind']),
                'alt' => $image !== null
                    ? $subject . ': ' . $slide['title']
                    : 'Imagen de referencia de ' . $subject,
            ];
        }
        return count($slides) >= 2 ? $slides : [];
    }

    /**
     * Miniaturas del detalle, una lista por color (en el orden de 'colors'; sin colores, una sola):
     * la foto principal y las fotos de "En detalle" de ese color, sin repetir. El primer plano de la
     * cámara (toma "-camara") queda solo en "En detalle". Con menos de 2 fotos no hay galería.
     * @return list<list<array{src: string, alt: string}>>
     */
    private function gallery(array $product, array $view): array
    {
        $colors = $view['colors'] !== [] ? $view['colors'] : [null];
        $lists = [];
        foreach ($colors as $color) {
            $subject = $color !== null ? $product['name'] . ' en ' . $color['name'] : $view['media']['alt'];
            $main = $color !== null ? $color['image'] : $view['media']['image'];
            $items = $main !== null ? [$main => $subject] : [];
            foreach ($product['slides'] as $slide) {
                $src = $color !== null ? ($slide['images'][$color['name']] ?? $slide['image']) : $slide['image'];
                if ($src !== null && !isset($items[$src]) && !str_ends_with(pathinfo($src, PATHINFO_FILENAME), '-camara')) {
                    $items[$src] = $subject . ': ' . $slide['title'];
                }
            }
            $list = [];
            foreach ($items as $src => $alt) {
                $list[] = ['src' => $src, 'alt' => $alt];
            }
            $lists[] = count($list) >= 2 ? $list : [];
        }
        return $lists;
    }

    private function altText(string $name, ?string $color, bool $placeholder): string
    {
        $subject = $color !== null ? $name . ' en ' . $color : $name;
        return $placeholder ? 'Imagen de referencia de ' . $subject : $subject;
    }
}
