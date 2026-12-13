<?php
/**
 * Configuración de Taptop Mobile.
 *
 * Vive FUERA de public_html: nada de esto es accesible por URL.
 * Los valores "[por completar]" son datos que el cliente aún no entrega. Con
 * 'environment' => 'production' el sitio se niega a arrancar mientras falten los
 * datos legales o el horario (ver assert_deployable() en helpers.php).
 * Lista completa de pendientes: `php tools/preflight.php`.
 */

declare(strict_types=1);

return [
    // 'staging' = dominio temporal (Etapa 0), 'production' = lanzamiento (Etapa 1), 'local' = desarrollo.
    'environment' => 'production',
    // true solo en local: muestra el detalle de los errores en pantalla.
    'debug' => false,

    // --- Negocio -----------------------------------------------------------------
    'business_name' => 'Taptop Mobile',
    'business_legal_name' => 'Sara Garzón', // razón social
    'business_nit' => '1029661063-6',
    'business_email' => 'servicioalcliente@taptopmobile.com',     // correo para reclamos y datos personales

    // --- Sitio ---------------------------------------------------------------------
    // Sin barra final. Se usa para canonical, sitemap, Open Graph y JSON-LD.
    'site_url' => 'https://taptopmobile.com',
    // Mientras site_url esté en uno de estos dominios, todo el sitio sale con noindex.
    'temporary_hosts' => ['hostingersite.com'],
    'force_noindex' => false,
    'timezone' => 'America/Bogota',

    // --- SEO básico (textos generales ⏳ por confirmar con el cliente) -------------
    'seo_title' => 'Taptop Mobile | Celulares Apple y Samsung originales en Colombia',
    // {envio_gratis_desde} = free_shipping_min con formato ("$150.000"): la promesa sigue al umbral real.
    'seo_description' => 'iPhone, Samsung Galaxy, MacBook, iPad, Apple Watch y AirPods 100 % originales. Garantía directa, envío gratis en compras desde {envio_gratis_desde} y asesoría por WhatsApp.',
    // 2026-12-13: descripción general nueva (auditoría de CTR); vuelve a true cuando el cliente la apruebe.
    'seo_texts_confirmed' => false,
    // Otros nombres con que buscan la tienda (WebSite.alternateName): "taptop" a secas compite con otra marca.
    'site_alternate_names' => ['Taptop'],

    // --- WhatsApp Business (único lugar donde vive el número) ----------------------
    'whatsapp_number' => '573208082188',
    'whatsapp_display' => '+57 320 808 2188',
    // Horario fijo, el mismo todos los días. Ejemplo: '8:00 a. m. a 8:00 p. m.'
    'support_hours_label' => '8:00 a. m. a 8:00 p. m.',
    'support_days_label' => 'Todos los días',
    'support_timezone_label' => 'hora de Colombia',

    // --- Redes -------------------------------------------------------------------
    // Perfil real: @taptop.mobile. Formato: https://www.instagram.com/usuario/
    'instagram_url' => 'https://www.instagram.com/taptop.mobile/',
    'instagram_placeholder_url' => 'https://www.instagram.com/',
    // Perfil de Empresa de Google (zona de servicio, sin dirección): enlace para compartir y enlace para reseñas.
    'google_profile_url' => 'https://www.google.com/maps?cid=3413867780070183749',
    'google_review_url' => 'https://g.page/r/CUUTPJWofmAvEAI/review',

    // --- Envíos ------------------------------------------------------------------
    'free_shipping_min' => 150000,
    'shipping_cost' => 15000, // envío por debajo de free_shipping_min (se suma al cobro en línea)
    'delivery_days' => [2, 5], // días hábiles de entrega, igual con o sin envío gratis
    'carrier_name' => '', // aún no definida: el sitio no nombra transportadora ni promete plazos
    // Cuando se definan: [['zone' => 'Ciudades principales', 'time' => '1 a 2 días hábiles', 'cost' => 'Gratis desde $150.000'], ...]
    'shipping_zones' => [],

    // --- Garantía ------------------------------------------------------------------
    // La cubre directamente Taptop Mobile (no la marca). Equipos: celulares, computadores,
    // iPad y relojes. Accesorios: las categorías de warranty_accessory_categories.
    'warranty_months' => 12,
    'warranty_accessory_months' => 3,
    'warranty_accessory_categories' => ['airpods', 'accesorios', 'adaptadores'],
    'warranty_exchange_days' => '30', // plazo máximo del cambio o del reembolso, en días hábiles
    // Retracto (art. 47 Ley 1480 de 2011): 5 días hábiles desde la entrega; el cliente paga el envío de vuelta;
    // el reembolso se hace dentro de 30 días calendario. Se publica en Términos, Garantía y el schema de la ficha.
    'retracto_days' => 5,
    'retracto_refund_days' => 30,
    'warranty_shipping_payer' =>'si confirmamos la falla, Taptop Mobile paga el envío de ida y vuelta; si no hay falla, lo paga el cliente', // quién asume el envío del cambio o la devolución

    // --- Pagos (Nivel 1: enlace de pago enviado por WhatsApp; sin código de pagos) ---
    // Parámetros de la comisión, solo para el botón "sugerir" del panel (Paso 2).
    'gateway_fee' => ['percent' => 2.65, 'fixed' => 700, 'vat' => 0.19, 'round_to' => 1000],
    // SPIKE: Wompi Web Checkout. Las llaves van SOLO en config.local.php (no va a Git).
    // Vacías = sin botón "Comprar ahora".
    'wompi' => ['public_key' => '', 'integrity_secret' => '', 'events_secret' => ''],

    // --- Correo de pedidos -------------------------------------------------------
    // Aviso interno cuando un pago queda aprobado. 'username' y 'password' van SOLO en
    // config.local.php (no va a Git). 'transport' => 'file' guarda los .eml en app/logs/mail/.
    'orders_email' => 'pedidos@taptopmobile.com',
    // --- Hoja de precios (tools/sync-sheet.php, cron 11:30 p. m.) ----------------------
    // 'csv_url': enlace de la pestaña "Web" publicada como CSV (Archivo > Compartir > Publicar en la web).
    // Sin enlace no se sincroniza nada. 'max_change': un precio que cambie más que esto no se aplica.
    'sheet_sync' => [
        'csv_url' => 'https://docs.google.com/spreadsheets/d/e/2PACX-1vRNmlNqHjDM21jxVF3B_BpvMeNiywItgjCJ_AboxX05wmkOjnku0Ei27dBzIxH65k2nxvJxkhR_Rg97/pub?gid=797680235&single=true&output=csv',
        'max_change' => 0.15,
        'notify' => 'pedidos@taptopmobile.com',
    ],
    'mail' => [
        'transport' => 'smtp',
        'host' => 'smtp.hostinger.com',
        'port' => 465,
        'username' => '',
        'password' => '',
        'from' => 'pedidos@taptopmobile.com',
        'from_name' => 'Taptop Mobile',
    ],

    // --- Catálogo ------------------------------------------------------------------
    'catalog_source' => 'json', // 'json' en la Etapa 0; 'mysql' cuando exista el panel
    // Qué hacer con colores y capacidades agotados: 'mark' (tachado y no seleccionable),
    // 'hide' (se ocultan) o 'show' (se ignora la disponibilidad).
    'sold_out_display' => 'mark',
    // true en la Etapa 0: dibuja siluetas de referencia donde aún no hay fotos propias.
    'show_placeholders' => true,
    // Destacados del Inicio, en orden. Se muestran los primeros 'home_featured_limit' que no
    // estén agotados: los de reserva al final solo entran si se agota uno de los de arriba.
    'home_featured' => [
        'iphone-18-pro',
        'iphone-18-pro-max',
        'samsung-galaxy-s26-ultra',
        'macbook-air-m5',
        'iphone-17-pro-max',
        'apple-watch-series-12',
        'airpods-4-cancelacion-activa-de-ruido',
        'ipad-pro-11-m5',
        // Reserva
        'iphone-17',
        'apple-watch-ultra-4',
        'airpods-pro-3',
    ],
    'home_featured_limit' => 8,
    // El orden es el orden en la web. 'includes': categorías de datos que agrupa el menú.
    // 'lede': texto bajo el título del catálogo; la frase de garantía y envío se agrega sola.
    'categories' => [
        'iphone' => ['path' => 'iphone', 'label' => 'iPhone', 'lede' => 'iPhone nuevos con el precio de hoy en Colombia: compara modelos, capacidad y colores.'],
        'samsung' => ['path' => 'samsung', 'label' => 'Samsung', 'lede' => 'Celulares Samsung Galaxy de gama alta con Android: el plegable Z Flip y la línea S.'],
        'mac' => ['path' => 'mac', 'label' => 'Mac', 'lede' => 'Computadores Apple: portátiles MacBook y Mac mini de escritorio, con su precio de hoy.'],
        'ipad' => ['path' => 'ipad', 'label' => 'iPad', 'lede' => 'Precio en Colombia de iPad Pro, iPad Air e iPad, para estudiar, trabajar o crear.'],
        'relojes' => ['path' => 'apple-watch', 'label' => 'Apple Watch', 'lede' => 'Apple Watch Series y Ultra con su precio en Colombia según caja, correa y tamaño.'],
        'airpods' => ['path' => 'airpods', 'label' => 'AirPods', 'lede' => 'Precios de AirPods con cancelación activa de ruido, para música, llamadas y deporte.'],
        'accesorios' => ['path' => 'accesorios', 'label' => 'Accesorios', 'lede' => 'Apple Pencil y cargadores (adaptadores de corriente) para tus equipos.', 'includes' => ['accesorios', 'adaptadores']],
        'adaptadores' => ['label' => 'Adaptadores', 'nav' => false],
    ],
    // Guía y preguntas frecuentes de cada categoría: un archivo <clave>.php por categoría (app/content/categories.php).
    'categories_dir' => APP_PATH . '/content/categorias',
    // Texto propio y preguntas frecuentes por producto (opcional): un archivo <slug>.php (app/content/product-guides.php).
    'product_guides_dir' => APP_PATH . '/content/productos',
    'brands' => [
        'apple' => 'Apple',
        'samsung' => 'Samsung',
        'nicols' => 'Nicols',
        // original => false: productos sin marca (p. ej. el cargador genérico). La ficha no muestra
        // "Producto 100 % original", el catálogo que los lista no dice "Originales" y el feed y el
        // schema no declaran marca.
        'generico' => ['label' => 'Genérico', 'original' => false],
    ],
    'brand_filters' => ['apple', 'samsung'],
    // Texto bajo el título del catálogo sin categoría: general y por marca.
    'catalog_lede' => 'Celulares, computadores, tabletas, relojes y audífonos de Apple y Samsung.',
    'brand_ledes' => [
        'apple' => 'iPhone, Mac, iPad, Apple Watch, AirPods y accesorios de Apple.',
        'samsung' => 'Celulares Samsung Galaxy: el plegable Z Flip y la línea Galaxy S.',
    ],

    // --- Analítica (vacíos = no se carga nada, ni se muestra el banner de cookies) ---
    'ga4_measurement_id' => 'G-3K5FYDF6TC',
    'meta_pixel_id' => '',
    'consent_cookie' => 'tt_consent',
    'consent_days' => 180,

    // --- Textos legales --------------------------------------------------------------
    'legal_updated_at' => '2026-10-15',
    'legal_version_label' => 'Versión inicial',

    // --- Base de datos (Paso 2: aún sin uso). Nunca subir credenciales a Git. ---------
    'db' => [
        'host' => 'localhost',
        'name' => '',
        'user' => '',
        'pass' => '',
        'charset' => 'utf8mb4',
    ],
];
