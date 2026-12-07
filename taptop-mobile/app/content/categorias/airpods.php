<?php
/**
 * Guía de categoría: AirPods (/airpods). Va debajo de la cuadrícula.
 * Keywords del spec: audifonos de iphone, audifonos cancelacion de ruido, audifonos tipo c.
 * Datos del tip cuales-airpods-comprar, con sus fuentes: apple.com/co/airpods/compare/ (existe una versión de AirPods 4
 * sin cancelación) y apple.com/co/airpods-pro/ (Pro 3: almohadillas en cinco tallas).
 * specs.json (borrador, igual a la ficha): los dos con chip H2 y cancelación activa de ruido; AirPods 4: hasta 5 h por carga
 * (4 h con cancelación), 30 h con el estuche, IP54, estuche con USB-C, Qi y cargador del Apple Watch; Pro 3: hasta 8 h con
 * cancelación, 24 h con el estuche, IP57, sensor de ritmo cardíaco, estuche con MagSafe, cargador del Apple Watch, Qi y USB-C.
 * Android: tip como-conectar-airpods, fuente support.apple.com/es-lamr/guide/airpods/dev499c9718b/web (escuchar y hablar, sin Siri).
 * USB-C en los iPhone del catálogo: tip cargador-iphone-original (support.apple.com/es-la/125091 y 102574).
 * AirPods 5 no se venden: no se mencionan. Precios solo con {precio}.
 */
return [
    'key' => 'airpods',
    'h1' => 'AirPods originales: audífonos de iPhone con cancelación de ruido',
    'updated' => '2026-12-07',
    'keywords' => ['audifonos de iphone', 'audifonos cancelacion de ruido', 'audifonos tipo c'],
    'blocks' => [
        ['h2' => 'Qué AirPods elegir'],
        ['p' => 'Los AirPods son los audífonos de iPhone que fabrica Apple. En nuestro catálogo hay dos, los {producto:airpods-4-cancelacion-activa-de-ruido} y los {producto:airpods-pro-3}, y ambos son audífonos con cancelación de ruido y chip H2. El precio de cada tarjeta es de contado (transferencia o consignación); con tarjeta, PSE o Nequi sube un poco.'],
        ['h2' => 'AirPods 4 con cancelación activa de ruido'],
        ['p' => 'Duran hasta 5 horas por carga (hasta 4 con la cancelación activada) y hasta 30 horas con el estuche, y tienen resistencia IP54 al agua y al polvo. Para música, llamadas y el bus de todos los días, cumplen. Apple también hace unos AirPods 4 sin cancelación, así que fíjate en el nombre completo cuando compares precios.'],
        ['h2' => 'AirPods Pro 3'],
        ['p' => 'Dan hasta 8 horas por carga con cancelación de ruido, tienen resistencia IP57 y traen almohadillas en cinco tallas. Suman sensor de ritmo cardíaco para tus entrenamientos. Su estuche da hasta 24 horas en total, menos que el de los AirPods 4.'],
        ['h2' => 'Audífonos tipo C'],
        ['p' => 'Si buscas audífonos tipo C, el estuche de los dos modelos carga con cable USB-C, el mismo conector de los iPhone de nuestro catálogo. También cargan sin cable: los AirPods 4 con cargadores Qi o el del Apple Watch, y los Pro 3 además con MagSafe.'],
        ['p' => 'Los AirPods de nuestro catálogo son originales, con 3 meses de garantía con Taptop Mobile y envío a toda Colombia.'],
    ],
    'faq' => [
        ['q' => '¿Cuáles AirPods comprar?', 'a' => 'Para el día a día, llamadas y música, los AirPods 4 con cancelación activa de ruido, que cuestan menos. Si haces ejercicio con ellos o pasas muchas horas en lugares ruidosos, los AirPods Pro 3: duran más por carga, tienen IP57 y sensor de ritmo cardíaco.'],
        ['q' => '¿Los AirPods funcionan con Android?', 'a' => 'Sí, como audífonos Bluetooth. Según Apple, en un dispositivo de otro fabricante puedes escuchar y hablar, pero no usar Siri.'],
        ['q' => '¿Cuánto valen los AirPods en Colombia?', 'a' => 'Precios de contado en nuestro catálogo. AirPods 4 con cancelación activa de ruido: {precio:airpods-4-cancelacion-activa-de-ruido}. AirPods Pro 3: {precio:airpods-pro-3}. Con tarjeta, PSE o Nequi el valor sube un poco.'],
    ],
    'related' => ['cuales-airpods-comprar', 'como-conectar-airpods'],
];
