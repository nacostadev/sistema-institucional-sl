<?php

namespace App\Console\Commands;

use App\Support\ClienteMysql;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * R-01 (A.8.13) y R-11 (A.8.24): copia lógica diaria de MySQL.
 *
 * 1. mysqldump genera el .sql en la carpeta de respaldos del servidor.
 * 2. Se comprueba que el archivo exista, pese más de 0 bytes y termine con "Dump completed".
 * 3. Se cifra con 7-Zip (AES-256, nombres de archivo también cifrados) y la copia .7z
 *    se deja en la carpeta externa (Google Drive institucional / unidad externa).
 * Cada ejecución queda en storage/logs/respaldos.log.
 */
class RespaldarBaseDatos extends Command
{
    protected $signature = 'respaldo:mysql';

    protected $description = 'Genera el respaldo .sql de MySQL con mysqldump, lo cifra con 7-Zip AES-256 y guarda la copia fuera del servidor';

    public function handle(): int
    {
        $inicio = microtime(true);
        $carpeta = (string) config('respaldo.carpeta');
        File::ensureDirectoryExists($carpeta, 0750);

        try {
            $cliente = new ClienteMysql();
            $baseDatos = $cliente->baseDatos();
            $nombre = $baseDatos . '_' . now()->format('Ymd_His');
            $sql = $carpeta . DIRECTORY_SEPARATOR . $nombre . '.sql';

            // 1. Volcado lógico con estructura, datos, vistas, triggers, rutinas y eventos.
            $proceso = $cliente->ejecutar([
                config('respaldo.mysqldump'),
                $cliente->opcionCredenciales(),
                '--single-transaction',
                '--routines',
                '--triggers',
                '--events',
                '--no-tablespaces',
                '--result-file=' . $sql,
                $baseDatos,
            ]);
            if (! $proceso->isSuccessful()) {
                return $this->fallo('mysqldump terminó con error: ' . trim($proceso->getErrorOutput()), $sql);
            }

            // 2. Verificación del archivo generado.
            clearstatcache(true, $sql);
            $bytes = is_file($sql) ? filesize($sql) : 0;
            if ($bytes === 0 || ! str_contains($this->finalDelArchivo($sql), 'Dump completed')) {
                return $this->fallo('El archivo .sql está vacío o incompleto.', $sql);
            }
            @chmod($sql, 0640);
            $this->info("Respaldo generado: {$sql} (" . $this->legible($bytes) . ')');

            // 3. Copia cifrada fuera del servidor.
            $externa = $this->copiaExterna($sql, $nombre);
            if ($externa === null) {
                return self::FAILURE;
            }

            $segundos = round(microtime(true) - $inicio, 1);
            Log::channel('respaldos')->info('RESPALDO_OK', [
                'archivo_sql' => $sql,
                'bytes_sql' => $bytes,
                'copia_externa_7z' => $externa,
                'bytes_7z' => filesize($externa),
                'segundos' => $segundos,
            ]);
            $this->info("Copia cifrada (AES-256) fuera del servidor: {$externa}");
            $this->info("Respaldo completado en {$segundos} s.");

            return self::SUCCESS;
        } catch (Throwable $e) {
            return $this->fallo($e->getMessage());
        }
    }

    private function copiaExterna(string $sql, string $nombre): ?string
    {
        $destino = (string) config('respaldo.carpeta_externa');
        $clave = (string) config('respaldo.clave_7z');

        if ($destino === '') {
            $this->fallo('BACKUP_OFFSITE_DIR no está configurado: falta la copia fuera del servidor.', $sql);

            return null;
        }
        if (mb_strlen($clave) < 12) {
            $this->fallo('BACKUP_7Z_PASSWORD no está configurada o tiene menos de 12 caracteres.', $sql);

            return null;
        }

        File::ensureDirectoryExists($destino, 0750);
        $archivo7z = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $destino), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $nombre . '.sql.7z';

        // -mhe=on cifra también la lista de archivos; 7-Zip usa AES-256 en el formato .7z.
        $proceso = new Process([
            config('respaldo.7z'), 'a', '-t7z', '-mhe=on', '-mx=7', '-p' . $clave, $archivo7z, $sql,
        ], base_path(), null, null, 3600);
        $proceso->run();

        if (! $proceso->isSuccessful() || ! is_file($archivo7z) || filesize($archivo7z) === 0) {
            $this->fallo('7-Zip no pudo crear la copia cifrada: ' . trim($proceso->getErrorOutput() ?: $proceso->getOutput()), $sql);

            return null;
        }

        return $archivo7z;
    }

    private function finalDelArchivo(string $ruta): string
    {
        $manejador = fopen($ruta, 'rb');
        fseek($manejador, max(0, filesize($ruta) - 200));
        $fin = (string) fread($manejador, 200);
        fclose($manejador);

        return $fin;
    }

    private function fallo(string $motivo, ?string $archivo = null): int
    {
        Log::channel('respaldos')->error('RESPALDO_FALLIDO', ['motivo' => $motivo, 'archivo_sql' => $archivo]);
        $this->error($motivo);

        return self::FAILURE;
    }

    private function legible(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 2) . ' MB' : round($bytes / 1024, 1) . ' KB';
    }
}
