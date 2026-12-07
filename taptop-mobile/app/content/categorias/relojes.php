<?php
/**
 * Guía de categoría: Apple Watch (/apple-watch, clave relojes). Va debajo de la cuadrícula.
 * Keywords del spec: reloj apple watch, reloj inteligente apple, reloj de iphone, apple watch precio colombia,
 * apple watch ultra precio, reloj iphone precio.
 * Series 12 está 'pendiente' en specs.json: sin tokens de spec. Sus datos salen del tip comparar-apple-watch, con su fuente
 * apple.com/co/apple-watch-series-12/specs/ (cajas de 42 y 46 mm; aluminio, titanio o cerámica; GPS o GPS + celular;
 * hasta 24 h de uso normal; resistente al agua hasta 50 m). Se escriben como "Apple ofrece…" (opciones de configurador).
 * apple.com/co/apple-watch-series-12/specs/ (consultada 2026-12-07): requiere iPhone 11 o posterior con iOS 27 o posterior.
 * Ultra 4: specs.json (borrador) y tip comparar-apple-watch: titanio de 49 mm, cristal de zafiro, GPS de doble frecuencia,
 * hasta 50 h de uso normal, buceo recreativo hasta 40 m con app compatible; requisito iPhone 11 o posterior con iOS 27.
 * Plan celular: support.apple.com/es-lamr/119601 (operador compatible, mismo operador que el iPhone), vía el mismo tip.
 * Precios solo con {precio}. Sin conectividad, tamaños ni colores "que tenemos": dependen del stock.
 */
return [
    'key' => 'relojes',
    'h1' => 'Apple Watch en Colombia: precios del reloj de Apple',
    'updated' => '2026-12-07',
    'keywords' => ['reloj apple watch', 'reloj inteligente apple', 'reloj de iphone', 'apple watch precio colombia', 'apple watch ultra precio', 'reloj iphone precio'],
    'blocks' => [
        ['h2' => 'Qué Apple Watch elegir'],
        ['p' => 'El reloj Apple Watch es el reloj inteligente de Apple, y en nuestro catálogo hay dos: el {producto:apple-watch-series-12} y el {producto:apple-watch-ultra-4}. Si buscas el precio del Apple Watch en Colombia, el de cada tarjeta es de contado (transferencia o consignación); con tarjeta, PSE o Nequi sube un poco.'],
        ['h2' => 'Apple Watch Series 12: para el día a día'],
        ['p' => 'Es el reloj para notificaciones, salud, gimnasio y natación. Apple lo ofrece con caja de 42 o 46 mm, en aluminio, titanio o cerámica, y en versión GPS o GPS + celular, con hasta 24 horas de uso normal y resistencia al agua hasta 50 m.'],
        ['h2' => 'Apple Watch Ultra 4: para deportes al aire libre'],
        ['p' => 'El Ultra 4 es para trail, montaña y buceo recreativo hasta 40 m con una app compatible. Tiene caja de titanio de 49 mm, cristal de zafiro, GPS de doble frecuencia y hasta 50 horas de uso normal, más del doble que el Series 12.'],
        ['h2' => 'El reloj de tu iPhone'],
        ['p' => 'Según Apple, el Apple Watch se configura con un iPhone 11 o posterior con iOS 27 o posterior. En la versión GPS, las llamadas y los datos pasan por el iPhone; la GPS + celular funciona sin él si tu operador te da un plan para el reloj.'],
        ['p' => 'Los Apple Watch de nuestro catálogo son originales, con 1 año de garantía con Taptop Mobile y envío a toda Colombia.'],
    ],
    'faq' => [
        ['q' => '¿Cuánto vale un Apple Watch en Colombia?', 'a' => 'Precios de contado en nuestro catálogo. Apple Watch Series 12: {precio:apple-watch-series-12}. Apple Watch Ultra 4: {precio:apple-watch-ultra-4}. Con tarjeta, PSE o Nequi el valor sube un poco.'],
        ['q' => '¿El Apple Watch funciona con Android?', 'a' => 'No. Apple lo da como compatible con iPhone: para el Series 12 y el Ultra 4 pide un iPhone 11 o posterior con iOS 27 o posterior.'],
        ['q' => '¿Apple Watch GPS o GPS + celular?', 'a' => 'El GPS se apoya en tu iPhone para llamadas, mensajes y datos móviles. El GPS + celular tiene red móvil propia y, con un plan de tu operador, funciona sin el iPhone cerca; Apple pide que el operador sea compatible y el mismo de tu iPhone. En la ficha de cada reloj ves qué versión es.'],
    ],
    'related' => ['comparar-apple-watch'],
];
