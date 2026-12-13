<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Ejecuta mysqldump / mysql con las credenciales del .env sin ponerlas en la línea de comandos:
 * se escriben en un archivo temporal de opciones (--defaults-extra-file) que se borra al terminar.
 */
final class ClienteMysql
{
    private string $archivoOpciones;

    public function __construct(private readonly string $conexion = 'mysql')
    {
        $config = config("database.connections.{$conexion}");
        if (($config['driver'] ?? null) !== 'mysql' && ($config['driver'] ?? null) !== 'mariadb') {
            throw new RuntimeException('La conexión de respaldo debe ser MySQL.');
        }

        $this->archivoOpciones = tempnam(sys_get_temp_dir(), 'mycnf');
        chmod($this->archivoOpciones, 0600);
        file_put_contents($this->archivoOpciones, implode(PHP_EOL, [
            '[client]',
            'host=' . $this->valor($config['host'] ?? '127.0.0.1'),
            'port=' . $this->valor($config['port'] ?? 3306),
            'user=' . $this->valor($config['username'] ?? ''),
            'password=' . $this->valor($config['password'] ?? ''),
            'default-character-set=utf8mb4',
            '',
        ]));
    }

    public function __destruct()
    {
        if (is_file($this->archivoOpciones)) {
            @unlink($this->archivoOpciones);
        }
    }

    public function baseDatos(): string
    {
        return (string) config("database.connections.{$this->conexion}.database");
    }

    /** Opción que debe ir PRIMERO en mysqldump / mysql. */
    public function opcionCredenciales(): string
    {
        return '--defaults-extra-file=' . $this->archivoOpciones;
    }

    public function ejecutar(array $comando, $entrada = null, int $tiempoMaximo = 3600): Process
    {
        $proceso = new Process($comando, base_path(), null, $entrada, $tiempoMaximo);
        $proceso->run();

        return $proceso;
    }

    private function valor(mixed $valor): string
    {
        // Comillas para admitir caracteres especiales en la contraseña.
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $valor) . '"';
    }
}
