<?php
/**
 * Guía de categoría: Accesorios (/accesorios; incluye la categoría de datos "adaptadores"). Va debajo de la cuadrícula.
 * Keywords del spec: cargador apple, cargador para iphone, accesorios para celulares, accesorios celulares.
 * Cargadores, datos del tip cargador-iphone-original, con sus fuentes: support.apple.com/es-lamr/120548 (la caja del iPhone
 * ya no trae adaptador; el iPhone funciona con adaptadores de otros fabricantes que cumplan las normas de seguridad) y
 * support.apple.com/es-lamr/102574 (carga rápida: iPhone 16 con 20 W o más; iPhone 17 y 17 Pro Max con 40 W o más), y del mismo tip (sección "Qué pide la carga rápida en cada iPhone"): para el iPhone 18 Pro, 18 Pro Max y Duo,
 * Apple pide un adaptador con capacidad de 60 W o más y compatible con USB Power Delivery 3.2.
 * cargador-apple-original-iphone: original, fabricado por Apple. cargador-iphone-generico: genérico, NO es de Apple (dato de Santi,
 * 2026-12-07). adaptador-nicols: marca Nicols, sin más datos (se nombra fuera de "Cargador para iPhone": no se le atribuye uso, potencia ni compatibilidad). Ningún cargador
 * tiene potencia confirmada: no se escriben vatios para ellos.
 * Apple Pencil, datos del tip apple-pencil-compatibilidad, con su fuente support.apple.com/es-lamr/108937 (Pencil Pro con
 * iPad Pro M4/M5, iPad Air M2/M3/M4 e iPad mini A17 Pro/A20 Pro; iPad A16 con Apple Pencil USB-C, no con el Pro) y
 * apple.com/co/apple-pencil (se pega con imán al lateral del iPad, donde se enlaza y se carga). Precios solo con {precio}.
 */
return [
    'key' => 'accesorios',
    'h1' => 'Accesorios para iPhone y iPad: cargadores y Apple Pencil',
    'updated' => '2026-12-07',
    'keywords' => ['cargador apple', 'cargador para iphone', 'accesorios para celulares', 'accesorios celulares'],
    'blocks' => [
        ['h2' => 'Accesorios para iPhone y iPad'],
        ['p' => 'En nuestro catálogo de accesorios para celulares y iPad hay cargadores para iPhone, el {producto:adaptador-nicols} y el {producto:apple-pencil-pro}. El precio de cada tarjeta es de contado (transferencia o consignación); con tarjeta, PSE o Nequi sube un poco.'],
        ['h2' => 'Cargador para iPhone'],
        ['p' => 'Apple dejó de incluir el adaptador de corriente en la caja del iPhone, así que se compra aparte. Si buscas un cargador Apple, está el {producto:cargador-apple-original-iphone}, que fabrica Apple. El {producto:cargador-iphone-generico} es de otro fabricante, no de Apple.'],
        ['p' => 'Según Apple, el iPhone funciona con adaptadores de otros fabricantes que cumplan las normas de seguridad. La potencia cambia la velocidad: para la carga rápida, Apple pide 20 W o más en el iPhone 16 y 40 W o más en el iPhone 17. Para el iPhone 18 Pro, el 18 Pro Max y el Duo, Apple menciona un adaptador de 60 W o más compatible con USB Power Delivery 3.2. Con un adaptador de menos potencia carga igual, pero más despacio.'],
        ['h2' => 'Apple Pencil Pro'],
        ['p' => 'Funciona con el iPad Pro con M4 o M5, el iPad Air con M2, M3 o M4 y el iPad mini con A17 Pro o A20 Pro. No sirve con el iPad con chip A16, que usa el Apple Pencil (USB-C). Se pega con imán al lateral del iPad, y ahí se enlaza y se carga.'],
        ['p' => 'Los accesorios de nuestro catálogo tienen 3 meses de garantía con Taptop Mobile y envío a toda Colombia.'],
    ],
    'faq' => [
        ['q' => '¿Qué cargador necesita mi iPhone?', 'a' => 'El iPhone ya no trae adaptador en la caja. Según Apple, funciona con adaptadores de otros fabricantes que cumplan las normas de seguridad. Para la carga rápida, Apple pide 20 W o más en el iPhone 16 y 40 W o más en el iPhone 17 y el 17 Pro Max. Para el iPhone 18 Pro, el 18 Pro Max y el Duo menciona un adaptador de 60 W o más compatible con USB Power Delivery 3.2. Si no sabes cuál te sirve, escríbenos por WhatsApp.'],
        ['q' => '¿Qué Apple Pencil es compatible con mi iPad?', 'a' => 'Según Apple, el iPad Pro con M4 o M5 y el iPad Air con M2, M3 o M4 funcionan con el Apple Pencil Pro y con el Apple Pencil (USB-C). El iPad con chip A16 funciona con el Apple Pencil (USB-C), no con el Pro.'],
        ['q' => '¿El cargador genérico para iPhone es original de Apple?', 'a' => 'No. El cargador genérico no lo fabrica Apple. El original de Apple es el {producto:cargador-apple-original-iphone}.'],
        ['q' => '¿Cuánto vale un cargador de iPhone original?', 'a' => 'Precio de contado en nuestro catálogo. Cargador Apple original para iPhone (con NFC): {precio:cargador-apple-original-iphone}. Con tarjeta, PSE o Nequi el valor sube un poco.'],
    ],
    'related' => ['cargador-iphone-original', 'apple-pencil-compatibilidad'],
];
