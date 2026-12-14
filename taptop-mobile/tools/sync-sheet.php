<?php
/**
 * Trae precios y disponibilidad de la hoja de Santi (pestaña "Web") y los publica en la web.
 * Lo corre el cron de Hostinger cada noche a las 11:30 p. m. de Colombia (04:30 UTC), a través de
 * tools/cron-sync-sheet.sh, que guarda lo que imprime en app/logs/sync-sheet.log:
 *
 *   /bin/sh /home/u555341304/domains/taptopmobile.com/tools/cron-sync-sheet.sh
 *
 * Opciones:
 *   --dry-run           muestra lo que cambiaría, sin guardar ni enviar correo
 *   --csv=archivo.csv   usa un CSV local en vez de descargar la hoja (pruebas)
 *   --no-mail           no envía el correo de aviso
 *
 * Detalle y protecciones: app/helpers/sheet-sync.php. Sale con código 1 si falla.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

$args = array_slice($argv, 1);
$dryRun = in_array('--dry-run', $args, true);
$noMail = $dryRun || in_array('--no-mail', $args, true);
$csv = null;
foreach ($args as $arg) {
    if (str_starts_with($arg, '--csv=')) {
        $path = substr($arg, 6);
        $csv = is_file($path) ? (string) file_get_contents($path) : null;
        if ($csv === null) {
            fwrite(STDERR, "No existe {$path}\n");
            exit(2);
        }
    }
}

$result = sheet_sync_run($dryRun, $csv);

echo ($dryRun ? '[PRUEBA] ' : '') . date('Y-m-d H:i') . ' sincronización con la hoja: ' . ($result['ok'] ? 'OK' : 'FALLÓ') . "\n";
if ($result['error'] !== null) {
    echo '  Error: ' . $result['error'] . "\n";
}
foreach ($result['changes'] as $change) {
    echo '  Cambio: ' . $change . "\n";
}
foreach ($result['warnings'] as $warning) {
    echo '  Aviso: ' . $warning . "\n";
}
if ($result['ok'] && $result['changes'] === []) {
    echo "  Sin cambios de precio ni disponibilidad.\n";
}
echo $result['written'] ? "  Guardado.\n" : '';

if (!$noMail) {
    $email = sheet_sync_email($result);
    if ($email !== null) {
        $to = (string) config('sheet_sync.notify', config('orders_email', ''));
        $sent = $to !== '' && send_mail($to, $email['subject'], $email['body']);
        echo $sent ? "  Correo enviado a {$to}.\n" : "  No se pudo enviar el correo (ver app/logs).\n";
    }
}

exit($result['ok'] ? 0 : 1);
