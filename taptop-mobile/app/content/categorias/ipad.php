<?php
/**
 * Guía de categoría: iPad (/ipad). Va debajo de la cuadrícula.
 * Keywords del spec: apple ipad pro.
 * Datos del tip apple-pencil-compatibilidad, con sus fuentes: support.apple.com/es-lamr/108937 (iPad Pro M5 e iPad Air M4
 * con Apple Pencil Pro y Apple Pencil USB-C; iPad A16 con Apple Pencil USB-C, no con el Pro).
 * apple.com/co/ipad-air/specs (iPad Air 11" con M4: pantalla Liquid Retina IPS de 500 nits, Touch ID en el botón superior).
 * specs.json (texto que coincide con la ficha): iPad A16 con Liquid Retina de 11", Touch ID en el botón superior y USB-C;
 * iPad Pro M5 con Ultra Retina XDR tandem OLED, ProMotion 120 Hz, Face ID y LiDAR. Precios solo con {precio}.
 */
return [
    'key' => 'ipad',
    'h1' => 'iPad en Colombia: precios de iPad Pro, Air e iPad',
    'updated' => '2026-12-07',
    'keywords' => ['apple ipad pro'],
    'blocks' => [
        ['h2' => 'Qué iPad elegir'],
        ['p' => 'Entre el Apple iPad Pro, el iPad Air y el iPad de entrada, lo que cambia es la pantalla, el chip y el Apple Pencil que aceptan. En nuestro catálogo hay tres, todos de 11 pulgadas: el {producto:ipad-a16}, el {producto:ipad-air-11-m4} y el {producto:ipad-pro-11-m5}. El precio de cada tarjeta es de contado (transferencia o consignación); con tarjeta, PSE o Nequi sube un poco.'],
        ['h2' => 'iPad con chip A16: para clases y series'],
        ['p' => 'Para tomar notas, ver series, hacer videollamadas y tareas del colegio o la universidad, el iPad con chip A16 cumple. Tiene pantalla Liquid Retina de 11 pulgadas, Touch ID en el botón superior y puerto USB-C. Funciona con el Apple Pencil (USB-C), pero no con el Apple Pencil Pro.'],
        ['h2' => 'iPad Air con M4: el punto medio'],
        ['p' => 'El iPad Air tiene chip M4, de la misma familia que usan los Mac, y es compatible con el Apple Pencil Pro. Te conviene si dibujas, tomas muchas notas a mano o editas fotos.'],
        ['h2' => 'iPad Pro con M5'],
        ['p' => 'El iPad Pro suma pantalla Ultra Retina XDR tandem OLED con ProMotion a 120 Hz, Face ID y cámara trasera con escáner LiDAR. Es el único de los tres con pantalla OLED, y te conviene si dibujas o editas video en el iPad.'],
        ['p' => 'Los iPad de nuestro catálogo son originales, con 1 año de garantía con Taptop Mobile y envío a toda Colombia.'],
    ],
    'faq' => [
        ['q' => '¿Qué iPad comprar según el uso?', 'a' => 'Para estudiar, ver series y videollamadas, el iPad con chip A16. Si dibujas o tomas notas a mano y quieres el Apple Pencil Pro, el iPad Air con M4. Si editas video o quieres pantalla OLED a 120 Hz, el iPad Pro con M5.'],
        ['q' => '¿Qué Apple Pencil es compatible con cada iPad?', 'a' => 'Según Apple, el iPad Pro con M5 y el iPad Air con M4 funcionan con el Apple Pencil Pro y con el Apple Pencil (USB-C). El iPad con chip A16 funciona con el Apple Pencil (USB-C), no con el Pro.'],
        ['q' => '¿Cuánto vale un iPad en Colombia?', 'a' => 'Precios de contado en nuestro catálogo. iPad con chip A16: {precio:ipad-a16}. iPad Air de 11 pulgadas con M4: {precio:ipad-air-11-m4}. iPad Pro de 11 pulgadas con M5: {precio:ipad-pro-11-m5}. Con tarjeta, PSE o Nequi el valor sube un poco.'],
    ],
    'related' => ['apple-pencil-compatibilidad'],
];
