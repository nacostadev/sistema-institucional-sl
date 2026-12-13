<?php

/*
| Copias de seguridad de MySQL (informe: R-01, R-11 y R-13; controles A.8.13, A.8.24 y A.5.30).
|
| - El volcado .sql queda en la carpeta de respaldos del servidor.
| - La copia que sale del servidor se cifra con 7-Zip (AES-256) y se deja en la
|   carpeta externa (por ejemplo, la carpeta sincronizada con Google Drive institucional).
| - La restauración de prueba se hace en otra base de datos, nunca en la principal.
*/

return [
    // Carpeta del servidor donde mysqldump deja el archivo .sql.
    'carpeta' => env('BACKUP_DIR') ?: storage_path('app' . DIRECTORY_SEPARATOR . 'respaldos'),

    // Carpeta fuera del servidor (Google Drive institucional sincronizado o unidad externa).
    'carpeta_externa' => env('BACKUP_OFFSITE_DIR'),

    // Contraseña del archivo .7z (AES-256). Se guarda solo en el .env.
    'clave_7z' => env('BACKUP_7Z_PASSWORD'),

    // Ejecutables (en Ubuntu basta con el nombre; en Windows, la ruta completa).
    'mysqldump' => env('MYSQLDUMP_BIN', 'mysqldump'),
    'mysql' => env('MYSQL_BIN', 'mysql'),
    '7z' => env('SEVENZIP_BIN', '7z'),

    // Hora diaria de la tarea programada (RPO de 24 horas del BIA).
    'hora' => env('BACKUP_HORA', '02:00'),

    // Base de datos donde se prueba la restauración.
    'bd_prueba' => env('BACKUP_RESTORE_DB'),
];
