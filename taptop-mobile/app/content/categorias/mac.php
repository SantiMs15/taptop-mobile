<?php
/**
 * Guía de categoría: Mac (/mac). Va debajo de la cuadrícula.
 * Keywords del spec: macbook precio, macbook precio colombia, macbook mini.
 * Datos del tip macbook-neo-vs-macbook-air, con sus fuentes: apple.com/co/macbook-neo/specs (A18 Pro, 8 GB, 16 h de
 * video, 1,23 kg), apple.com/co/mac/compare, apple.com/co/macbook-air/specs (M5, 13,6", P3, 18 h, MagSafe 3, dos monitores).
 * support.apple.com/es-lamr/121555 (Mac mini 2024, M4 y M4 Pro): en la caja vienen el Mac mini y el cable de corriente;
 * admite hasta tres monitores a la vez.
 * specs.json (texto que coincide con la ficha): Mac mini de 12,7 × 12,7 cm; M4 con CPU de 10 núcleos y 2 USB-C al frente;
 * M4 Pro con CPU de 12 núcleos, GPU de 16 y 3 Thunderbolt 5. Precios solo con {precio}.
 */
return [
    'key' => 'mac',
    'h1' => 'MacBook y Mac mini: precios en Colombia',
    'updated' => '2026-12-07',
    'keywords' => ['macbook precio', 'macbook precio colombia', 'macbook mini'],
    'blocks' => [
        ['h2' => 'MacBook o Mac mini'],
        ['p' => 'Si buscas el precio de un MacBook en Colombia, en nuestro catálogo hay dos portátiles, el {producto:macbook-neo} y el {producto:macbook-air-m5}, y dos computadores de escritorio, el {producto:mac-mini-m4} y el {producto:mac-mini-m4-pro}. El precio de cada tarjeta es de contado (transferencia o consignación); con tarjeta, PSE o Nequi sube un poco.'],
        ['h2' => 'MacBook Neo o MacBook Air'],
        ['p' => 'El MacBook Neo, con chip A18 Pro y 8 GB de memoria, alcanza para estudiar, trabajar en documentos, navegar y ver series. El MacBook Air con chip M5 tiene al menos el doble de memoria, pantalla de 13,6 pulgadas con gama de color P3, hasta 18 horas de video frente a 16 del Neo, carga por MagSafe 3 y soporte para dos monitores. Te conviene si trabajas todo el día en él o editas fotos. Los dos pesan 1,23 kg.'],
        ['h2' => 'Mac mini: el Mac de escritorio'],
        ['p' => 'Si buscabas un "MacBook mini", lo que Apple tiene es el Mac mini: un computador de escritorio de 12,7 × 12,7 cm. No trae pantalla, teclado ni mouse.'],
        ['p' => 'El Mac mini M4 tiene CPU de 10 núcleos y dos puertos USB-C al frente. El M4 Pro sube a CPU de 12 núcleos y GPU de 16, con tres puertos Thunderbolt 5, y te sirve si editas video o trabajas con archivos pesados.'],
        ['p' => 'Todos los Mac de nuestro catálogo son originales, con 1 año de garantía con Taptop Mobile y envío a toda Colombia.'],
    ],
    'faq' => [
        ['q' => '¿Qué MacBook comprar?', 'a' => 'Si lo usas para clases, documentos y entretenimiento, el MacBook Neo. Si trabajas muchas horas, editas fotos o conectas dos monitores, el MacBook Air con M5.'],
        ['q' => '¿MacBook Neo o MacBook Air?', 'a' => 'El Air tiene chip M5, al menos 16 GB de memoria, pantalla de 13,6 pulgadas con gama P3, MagSafe 3 y soporte para dos monitores. El Neo tiene chip A18 Pro, 8 GB de memoria y pantalla de 13 pulgadas. Pesan lo mismo: 1,23 kg (el Air de 13 pulgadas).'],
        ['q' => '¿Cuánto vale un MacBook en Colombia?', 'a' => 'Precios de contado en nuestro catálogo. MacBook Neo: {precio:macbook-neo}. MacBook Air de 13 pulgadas con M5: {precio:macbook-air-m5}. Con tarjeta, PSE o Nequi el valor sube un poco.'],
        ['q' => '¿El Mac mini trae pantalla y teclado?', 'a' => 'No. Según Apple, en la caja vienen el Mac mini y el cable de corriente. Lo conectas a tu monitor, teclado y mouse, y admite hasta tres monitores a la vez.'],
    ],
    'related' => ['macbook-neo-vs-macbook-air'],
];
