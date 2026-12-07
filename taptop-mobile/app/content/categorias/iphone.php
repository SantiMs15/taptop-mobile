<?php
/**
 * Guía de categoría: iPhone (/iphone). Va debajo de la cuadrícula.
 * Keywords del spec: precio iphone 17, camara de iphone, celulares apple.
 * Datos de los tips cual-es-el-mejor-iphone y precio-iphone-17-pro-max-colombia, con sus fuentes:
 * apple.com/co/iphone/compare (cámaras de cada modelo), apple.com/co/iphone-18-pro/specs (tres cámaras de 48 MP y
 * apertura variable del 18 Pro), apple.com/co/iphone-duo/specs (pantallas de 5,4 y 7,6 pulgadas, chip A20 Pro, dos cámaras).
 * specs.json: pantallas, chips, horas de video del 16 y el 17 y tipo de SIM (este último con tokens {spec}).
 * Precios solo con {precio}. Contado por transferencia o consignación: igual que en los tips.
 */
return [
    'key' => 'iphone',
    'h1' => 'iPhone en Colombia: precios y modelos',
    'updated' => '2026-12-07',
    'keywords' => ['precio iphone 17', 'camara de iphone', 'celulares apple'],
    'blocks' => [
        ['h2' => 'Qué iPhone elegir'],
        ['p' => 'Los celulares Apple de nuestro catálogo van del {producto:iphone-16} al plegable {producto:iphone-duo}. Si buscas el precio del iPhone 17 o de otro, lo ves en su tarjeta: es de contado (transferencia o consignación); con tarjeta, PSE o Nequi sube un poco.'],
        ['p' => 'El iPhone 16 es el de entrada: chip A18 y pantalla de 6,1 pulgadas. El {producto:iphone-17} suma pantalla de 6,3 pulgadas a 120 Hz, cámara frontal Center Stage de 18 MP y hasta 30 horas de video, frente a 22 del iPhone 16.'],
        ['h2' => 'La cámara de iPhone, modelo por modelo'],
        ['p' => 'Si te importa la cámara, mira los Pro. El {producto:iphone-17-pro-max}, el {producto:iphone-18-pro} y el {producto:iphone-18-pro-max} tienen tres cámaras traseras de 48 MP, una de ellas teleobjetivo. En los 18 Pro la principal tiene apertura variable, para controlar mejor la luz y el desenfoque del fondo.'],
        ['p' => 'El iPhone 16, el iPhone 17 y el iPhone Duo tienen dos cámaras traseras, sin teleobjetivo aparte. La diferencia se nota en conciertos, partidos o cualquier cosa lejana.'],
        ['h2' => 'Tamaño de pantalla'],
        ['p' => 'El iPhone 18 Pro tiene 6,3 pulgadas, como el 17, y los dos Pro Max tienen 6,9. El Duo se abre como un libro: cerrado tiene una pantalla de 5,4 pulgadas y abierto una de 7,6, y usa el chip A20 Pro de los 18 Pro.'],
        ['p' => 'Todos los iPhone de nuestro catálogo son originales, con 1 año de garantía con Taptop Mobile y envío a toda Colombia.'],
    ],
    'faq' => [
        ['q' => '¿Cuánto vale un iPhone en Colombia?', 'a' => 'Depende del modelo. Precios de contado en nuestro catálogo. iPhone 16: {precio:iphone-16}. iPhone 17: {precio:iphone-17}. iPhone 18 Pro Max: {precio:iphone-18-pro-max}. Con tarjeta, PSE o Nequi el valor sube un poco.'],
        ['q' => '¿Qué iPhone tiene mejor cámara?', 'a' => 'Los que tienen tres cámaras traseras de 48 MP con teleobjetivo: el iPhone 17 Pro Max, el iPhone 18 Pro y el iPhone 18 Pro Max. Los dos 18 Pro suman apertura variable en la cámara principal.'],
        ['q' => '¿iPhone con eSIM o con SIM física?', 'a' => 'Con eSIM la línea se activa de forma digital, sin chip; antes de comprar, confirma con tu operador que te la activa. Cada modelo es distinto. iPhone 17: {spec:iphone-17:SIM}. iPhone 18 Pro: {spec:iphone-18-pro:SIM}. Lo ves en la ficha de cada uno.'],
    ],
    'related' => ['cual-es-el-mejor-iphone', 'precio-iphone-17-pro-max-colombia', 'iphone-vs-samsung'],
];
