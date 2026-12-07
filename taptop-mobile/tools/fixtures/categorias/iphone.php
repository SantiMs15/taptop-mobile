<?php
/**
 * Guía de categoría de prueba para tools/selftest.php y la prueba de navegador (config categories_dir).
 * No vive en app/content/categorias: nunca se publica. Usa los tipos de bloque admitidos (todos salvo 'products').
 */
return [
    'key' => 'iphone',
    'h1' => 'iPhone en Colombia: precios y modelos',
    'updated' => '2026-12-07',
    'keywords' => ['iphone precio colombia', 'modelos de iphone'],
    'blocks' => [
        ['h2' => 'Guía de prueba de iPhone'],
        ['p' => 'Texto de prueba de la guía. El {producto:iphone-17-pro-max} está {precio:iphone-17-pro-max} de contado.'],
        ['ul' => ['Pantalla: {spec:iphone-17-pro-max:Pantalla}.', 'Capacidad según cuántas fotos y videos guardas.']],
        ['ol' => ['Elige el modelo.', 'Elige la capacidad.']],
        ['dl' => ['Batería' => '{spec:iphone-17-pro-max:Batería}']],
    ],
    'faq' => [
        ['q' => '¿Pregunta de prueba uno?', 'a' => 'Respuesta uno: {precio:iphone-17-pro-max}.'],
        ['q' => '¿Pregunta de prueba dos?', 'a' => 'Respuesta dos.'],
        ['q' => '¿Pregunta de prueba tres?', 'a' => 'Respuesta tres.'],
    ],
    'related' => ['cual-es-el-mejor-iphone'],
];
