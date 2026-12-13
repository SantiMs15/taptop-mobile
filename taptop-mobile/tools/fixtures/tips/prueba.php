<?php
/**
 * Artículo de prueba para tools/selftest.php y la vista previa local (config tips_dir).
 * No vive en app/content/tips: nunca se publica.
 */
return [
    'slug' => 'prueba',
    'title' => 'Prueba',
    'seo_title' => 'Prueba',
    'description' => 'Artículo de prueba para revisar la vista, el schema y el sitemap de los tips.',
    'seo_description' => 'Prueba: hoy está {precio:iphone-17-pro-max} de contado.',
    'excerpt' => 'Artículo de prueba con todos los tipos de bloque.',
    'published' => '2026-12-06',
    'updated' => '2026-12-06',
    'products' => ['iphone-17-pro-max'],
    'blocks' => [
        ['p' => 'Hola {precio:iphone-17-pro-max}. El {producto:iphone-17-pro-max} es el modelo de referencia.'],
        ['h2' => 'Qué mirar antes de comprar'],
        ['ul' => ['Capacidad según cuántas fotos y videos guardas.', 'Pantalla: {spec:iphone-17-pro-max:Pantalla}.']],
        ['ol' => ['Elige el modelo.', 'Elige la capacidad.']],
        ['dl' => ['Batería' => '{spec:iphone-17-pro-max:Batería}', 'Peso' => '{spec:iphone-17-pro-max:Peso}']],
        ['colores' => 'iphone-17-pro-max'],
        ['products' => ['iphone-17-pro-max']],
    ],
    'faq' => [
        ['q' => '¿Cuánto cuesta el iPhone 17 Pro Max?', 'a' => 'Hoy está {precio:iphone-17-pro-max} en {producto:iphone-17-pro-max}.'],
    ],
];
