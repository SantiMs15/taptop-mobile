<?php
/**
 * Guía de categoría: Samsung (/samsung). Va debajo de la cuadrícula.
 * Keywords del spec: celulares gama alta, celulares de gama alta, precios de celulares samsung,
 * celulares samsung gama alta (marcas de celulares buenos pasó al tip marcas-de-celulares).
 * Datos del tip iphone-vs-samsung, con sus fuentes: samsung.com/co/smartphones/galaxy-s26-ultra (S Pen, Pantalla de
 * Privacidad), samsung.com/latin/smartphones/galaxy-s26-ultra/faq (S Pen integrado; One UI 8.5 basado en Android 16);
 * el Z Flip8 se dobla a lo alto. Los Galaxy usan Android con One UI, la capa de Samsung.
 * specs.json (texto que coincide con la ficha): pantallas de 6,9" a 120 Hz, 200 MP, teleobjetivo 5x, cuatro cámaras
 * traseras, 5000 mAh, carga de 60 W (S26) y 45 W (S25), procesadores, IP68; Z Flip8: 6,9", FlexWindow 4,1",
 * 50 MP + 12 MP, 4300 mAh, IP48. Precios solo con {precio}.
 */
return [
    'key' => 'samsung',
    'h1' => 'Celulares Samsung de gama alta: precios en Colombia',
    'updated' => '2026-12-13',
    'keywords' => [
        'celulares gama alta',
        'celulares de gama alta',
        'precios de celulares samsung',
        'celulares samsung gama alta',
        'celulares android gama alta',
    ],
    'blocks' => [
        ['h2' => 'Celulares gama alta de Samsung'],
        ['p' => 'En nuestro catálogo hay tres celulares Samsung de gama alta: el {producto:samsung-galaxy-s26-ultra}, el {producto:samsung-galaxy-s25-ultra} y el plegable {producto:samsung-galaxy-z-flip8}. Los precios de celulares Samsung de las tarjetas son de contado (transferencia o consignación); con tarjeta, PSE o Nequi suben un poco.'],
        ['p' => 'Los tres son celulares Android: funcionan con One UI, la capa de Samsung sobre Android, y bajas tus apps desde Google Play. Si vienes de otro Android, la forma de usarlos te va a resultar conocida.'],
        ['h2' => 'Galaxy S26 Ultra o S25 Ultra'],
        ['p' => 'Los dos Ultra comparten pantalla de 6,9 pulgadas a 120 Hz, cámara principal de 200 MP con teleobjetivo de 5x, S Pen integrado y batería de 5000 mAh. Ese teleobjetivo se nota si fotografías conciertos o partidos.'],
        ['p' => 'El S26 Ultra es el más reciente. Trae el procesador Snapdragon 8 Elite Gen 5 for Galaxy, Pantalla de Privacidad y carga de 60 W por cable, frente a 45 W del S25 Ultra, que usa el Snapdragon 8 Elite.'],
        ['h2' => 'Plegable: Galaxy Z Flip8'],
        ['p' => 'El Z Flip8 se dobla a lo alto, como una concha. Abierto tiene una pantalla de 6,9 pulgadas y cerrado usas la pantalla externa FlexWindow de 4,1 pulgadas. A cambio, tiene dos cámaras traseras (principal de 50 MP y ultra gran angular de 12 MP), batería de 4300 mAh y resistencia IP48, frente a la IP68 de los Ultra.'],
        ['p' => 'Si estás comparando marcas de celulares buenos, en la guía iPhone vs Samsung ponemos lado a lado los celulares de gama alta de las dos. Todos los de nuestro catálogo son originales, con 1 año de garantía con Taptop Mobile y envío a toda Colombia.'],
    ],
    'faq' => [
        ['q' => '¿Cuál es el mejor Samsung de gama alta?', 'a' => 'Depende de lo que busques. Para zoom, S Pen y batería, un Galaxy Ultra; entre los dos, el S26 Ultra es el más reciente, con Snapdragon 8 Elite Gen 5 for Galaxy y carga de 60 W. Si quieres un celular que se doble, el Galaxy Z Flip8.'],
        ['q' => '¿Plegable o de barra?', 'a' => 'El Galaxy Z Flip8 se dobla por la mitad y tiene una pantalla externa para usarlo cerrado. Los de barra, como el S26 Ultra y el S25 Ultra, suman S Pen, cuatro cámaras traseras, 5000 mAh y resistencia IP68, frente a dos cámaras, 4300 mAh e IP48 del Flip8.'],
        ['q' => '¿Cuánto valen los celulares Samsung de gama alta?', 'a' => 'Precios de contado en nuestro catálogo. Galaxy S26 Ultra: {precio:samsung-galaxy-s26-ultra}. Galaxy S25 Ultra: {precio:samsung-galaxy-s25-ultra}. Galaxy Z Flip8: {precio:samsung-galaxy-z-flip8}. Con tarjeta, PSE o Nequi el valor sube un poco.'],
    ],
    'related' => ['iphone-vs-samsung'],
];
