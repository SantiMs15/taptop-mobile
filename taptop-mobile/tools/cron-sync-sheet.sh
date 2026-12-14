#!/bin/sh
# Tarea programada de hPanel (Avanzado -> Tareas Cron, tipo Personalizado), todos los días a las 04:30 UTC,
# que son las 11:30 p. m. de Colombia:
#
#   /bin/sh /home/u555341304/domains/taptopmobile.com/tools/cron-sync-sheet.sh
#
# Corre la sincronización con la hoja (tools/sync-sheet.php) con el PHP 8.3 del servidor y agrega al final de
# app/logs/sync-sheet.log lo que imprime, errores incluidos. Así queda el historial de cada noche: "Ver salida"
# de hPanel solo guarda la última. Existe porque el formulario de tareas de hPanel no acepta ">>" ni "2>&1".
SITE="$HOME/domains/taptopmobile.com"
/opt/alt/php83/usr/bin/php "$SITE/tools/sync-sheet.php" >> "$SITE/app/logs/sync-sheet.log" 2>&1
