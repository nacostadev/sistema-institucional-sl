<?php

namespace App\Console\Commands;

use App\Models\Persona;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** UPDATE del correo de las personas con usuario: asigna al azar uno de los correos autorizados. */
class AsignarCorreosUsuarios extends Command
{
    public const CORREOS = [
        'nacostapl@ucvvirtual.edu.pe',
        'ancruzme@ucvvirtual.edu.pe',
        'errobleslo@ucvvirtual.edu.pe',
        'dsotoma@ucvvirtual.edu.pe',
    ];

    protected $signature = 'usuarios:asignar-correos {--force : Ejecutar sin confirmación}';

    protected $description = 'Asigna aleatoriamente los correos autorizados a todos los usuarios registrados';

    public function handle(): int
    {
        $personas = Persona::query()->whereHas('usuario');
        $total = $personas->count();

        if ($total === 0) {
            $this->warn('No hay usuarios registrados.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Se actualizará el correo de {$total} usuarios. ¿Continuar?")) {
            return self::FAILURE;
        }

        $conteo = array_fill_keys(self::CORREOS, 0);
        DB::transaction(function () use ($personas, &$conteo): void {
            $personas->chunkById(100, function ($lote) use (&$conteo): void {
                foreach ($lote as $persona) {
                    $correo = Arr::random(self::CORREOS);
                    $persona->correo = $correo;
                    $persona->save();
                    $conteo[$correo]++;
                }
            }, 'id_persona');
        });

        $this->table(['Correo', 'Usuarios'], collect($conteo)->map(fn (int $n, string $c) => [$c, $n])->values()->all());
        $this->info("Correos actualizados: {$total}.");

        return self::SUCCESS;
    }
}
