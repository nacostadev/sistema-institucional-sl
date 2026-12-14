<?php

namespace App\Console\Commands;

use App\Support\ClienteMysql;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * R-01 (A.8.13 / A.5.30) y R-13 (DRP): restauración de prueba en OTRA base de datos.
 *
 * Acepta un .sql o un .sql.7z cifrado (pide la clave de BACKUP_7Z_PASSWORD). Mide el tiempo
 * de restauración (RTO) y la antigüedad del respaldo (RPO) y compara el número de filas de
 * cada tabla con la base principal. Nunca restaura sobre la base principal.
 */
class RestaurarRespaldoPrueba extends Command
{
    protected $signature = 'respaldo:restaurar-prueba
        {archivo? : Ruta del .sql o .sql.7z (por defecto, el .sql más reciente de la carpeta de respaldos)}
        {--bd= : Base de datos de prueba (por defecto BACKUP_RESTORE_DB o <bd>_restauracion_prueba)}';

    protected $description = 'Restaura un respaldo en una base de datos de prueba y mide RTO/RPO';

    public function handle(): int
    {
        $inicio = microtime(true);
        $temporal = null;

        try {
            $cliente = new ClienteMysql();
            $principal = $cliente->baseDatos();
            $prueba = (string) ($this->option('bd') ?: config('respaldo.bd_prueba') ?: $principal . '_restauracion_prueba');

            if (! preg_match('/^[A-Za-z0-9_]+$/', $prueba) || strcasecmp($prueba, $principal) === 0) {
                $this->error('La base de prueba debe tener un nombre válido y distinto de la base principal.');

                return self::FAILURE;
            }

            $archivo = $this->argument('archivo') ?: $this->ultimoRespaldo();
            if (! $archivo || ! is_file($archivo)) {
                $this->error('No se encontró el archivo de respaldo.');

                return self::FAILURE;
            }

            $sql = $archivo;
            if (str_ends_with(strtolower($archivo), '.7z')) {
                [$sql, $temporal] = $this->descifrar($archivo);
            }

            // Los triggers del respaldo llevan DEFINER=`root`@`localhost`: el usuario de la aplicación
            // no puede recrearlos con ese dueño (SET_USER_ID), así que se importan sin esa cláusula.
            $temporal ??= $this->carpetaTemporal();
            $sql = $this->sinDefiner($sql, $temporal);

            $this->info("Restaurando {$archivo} en la base de prueba `{$prueba}`...");
            $crear = $cliente->ejecutar([
                config('respaldo.mysql'), $cliente->opcionCredenciales(), '-e',
                "DROP DATABASE IF EXISTS `{$prueba}`; CREATE DATABASE `{$prueba}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;",
            ]);
            if (! $crear->isSuccessful()) {
                return $this->fallo('No se pudo crear la base de prueba: ' . trim($crear->getErrorOutput()));
            }

            $entrada = fopen($sql, 'rb');
            $importar = $cliente->ejecutar([config('respaldo.mysql'), $cliente->opcionCredenciales(), $prueba], $entrada);
            if (is_resource($entrada)) {
                fclose($entrada);
            }
            if (! $importar->isSuccessful()) {
                return $this->fallo('La importación falló: ' . trim($importar->getErrorOutput()));
            }

            $rto = round(microtime(true) - $inicio, 1);
            $comparacion = $this->comparar($principal, $prueba);
            $this->table(['Tabla', "Filas en {$principal}", "Filas restauradas en {$prueba}"], $comparacion);

            $fechaRespaldo = $this->fechaDelRespaldo($archivo);
            $rpoHoras = round($fechaRespaldo->diffInMinutes(now()) / 60, 2);

            $this->info('Tablas restauradas: ' . count($comparacion));
            $this->info("Tiempo de restauración (RTO medido): {$rto} s");
            $this->info("Antigüedad del respaldo (RPO): {$rpoHoras} h (respaldo del {$fechaRespaldo->format('Y-m-d H:i:s')})");
            $this->line('RPO dentro del objetivo de 24 h: ' . ($rpoHoras <= 24 ? 'SÍ' : 'NO'));

            Log::channel('respaldos')->info('RESTAURACION_PRUEBA_OK', [
                'archivo' => $archivo,
                'bd_prueba' => $prueba,
                'tablas' => count($comparacion),
                'rto_segundos' => $rto,
                'rpo_horas' => $rpoHoras,
            ]);

            return self::SUCCESS;
        } catch (Throwable $e) {
            return $this->fallo($e->getMessage());
        } finally {
            if ($temporal) {
                File::deleteDirectory($temporal);
            }
        }
    }

    private function ultimoRespaldo(): ?string
    {
        $archivos = glob(rtrim((string) config('respaldo.carpeta'), '\\/') . DIRECTORY_SEPARATOR . '*.sql') ?: [];
        usort($archivos, fn ($a, $b) => filemtime($b) <=> filemtime($a));

        return $archivos[0] ?? null;
    }

    private function carpetaTemporal(): string
    {
        $temporal = storage_path('app/restauracion_' . bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($temporal, 0700);

        return $temporal;
    }

    /** Copia el .sql quitando las cláusulas DEFINER de triggers, vistas y rutinas. */
    public static function quitarDefiner(string $linea): string
    {
        $linea = preg_replace('~/\*!50017 DEFINER=`[^`]*`@`[^`]*`\*/ ?~', '', $linea);

        return preg_replace('~ DEFINER=`[^`]*`@`[^`]*`~', '', $linea);
    }

    private function sinDefiner(string $sql, string $temporal): string
    {
        $destino = $temporal . DIRECTORY_SEPARATOR . 'restaurar_sin_definer.sql';
        $entrada = fopen($sql, 'rb');
        $salida = fopen($destino, 'wb');
        while (($linea = fgets($entrada)) !== false) {
            fwrite($salida, self::quitarDefiner($linea));
        }
        fclose($entrada);
        fclose($salida);

        return $destino;
    }

    /** @return array{0: string, 1: string} Ruta del .sql descifrado y carpeta temporal. */
    private function descifrar(string $archivo7z): array
    {
        $temporal = $this->carpetaTemporal();

        $proceso = new Process([
            config('respaldo.7z'), 'e', '-y', '-p' . config('respaldo.clave_7z'), '-o' . $temporal, $archivo7z,
        ], base_path(), null, null, 3600);
        $proceso->run();

        $sql = glob($temporal . DIRECTORY_SEPARATOR . '*.sql')[0] ?? null;
        if (! $proceso->isSuccessful() || ! $sql) {
            File::deleteDirectory($temporal);
            throw new \RuntimeException('No se pudo descifrar el .7z (¿contraseña correcta?).');
        }

        return [$sql, $temporal];
    }

    private function comparar(string $principal, string $prueba): array
    {
        $tablas = DB::select(
            'SELECT TABLE_NAME AS t FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? ORDER BY TABLE_NAME',
            [$prueba, 'BASE TABLE']
        );

        return array_map(function ($fila) use ($principal, $prueba): array {
            $tabla = str_replace('`', '', $fila->t);
            $contar = fn (string $bd) => rescue(
                fn () => DB::selectOne("SELECT COUNT(*) AS n FROM `{$bd}`.`{$tabla}`")->n,
                '—',
                false
            );

            return [$tabla, $contar($principal), $contar($prueba)];
        }, $tablas);
    }

    private function fechaDelRespaldo(string $archivo): \Illuminate\Support\Carbon
    {
        if (preg_match('/_(\d{8}_\d{6})\.sql/', basename($archivo), $m)) {
            return \Illuminate\Support\Carbon::createFromFormat('Ymd_His', $m[1]);
        }

        return \Illuminate\Support\Carbon::createFromTimestamp(filemtime($archivo));
    }

    private function fallo(string $motivo): int
    {
        Log::channel('respaldos')->error('RESTAURACION_PRUEBA_FALLIDA', ['motivo' => $motivo]);
        $this->error($motivo);

        return self::FAILURE;
    }
}
