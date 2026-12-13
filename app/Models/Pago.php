<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\RespuestaPasarela;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Pago extends Model
{
    private const CAMPOS_PASARELA = ['metodo_pago', 'transaccion_externa_id', 'respuesta_pasarela'];
    private const CAMPOS_BOLETA = ['boleta_envio_estado', 'boleta_enviada_en', 'boleta_envio_intentos'];

    protected static function booted(): void
    {
        static::updating(function (self $pago): void {
            $anterior = $pago->getRawOriginal('estado');
            $nuevo = $pago->estado;
            $modificados = array_keys($pago->getDirty());
            $porPasarela = $pago->getRawOriginal('pasarela') !== null;
            $permitidos = match (true) {
                $anterior === 'pendiente' && $nuevo === 'pendiente' => null,
                $anterior === 'pendiente' && $nuevo === 'validado' => array_merge(
                    ['estado', 'validado_por', 'validado_en'],
                    $porPasarela ? [...self::CAMPOS_PASARELA, 'fecha_pago', 'serie_comprobante', 'numero_comprobante'] : []
                ),
                $anterior === 'pendiente' && $nuevo === 'rechazado' && $porPasarela => ['estado', ...self::CAMPOS_PASARELA],
                $anterior === 'validado' && $nuevo === 'validado' => self::CAMPOS_BOLETA,
                in_array($anterior, ['pendiente', 'validado'], true) && $nuevo === 'anulado' => ['estado', 'motivo_anulacion'],
                default => [],
            };
            if ($permitidos === [] || ($permitidos !== null && array_diff($modificados, $permitidos))) {
                self::rechazar('Transición de estado no permitida o modificación de datos históricos del pago.');
            }
            if ($nuevo === 'anulado' && mb_strlen(trim((string) $pago->motivo_anulacion)) < 10) {
                self::rechazar('La anulación requiere una justificación de al menos 10 caracteres.');
            }
            if (
                $anterior === 'pendiente' && $nuevo === 'pendiente' && array_intersect($modificados, [
                'referencia_pago', 'pasarela', 'registrado_por', 'creado_en', 'validado_por', 'validado_en',
                'motivo_anulacion', ...self::CAMPOS_BOLETA,
                ])
            ) {
                self::rechazar('No se permite modificar la referencia, el registrador ni los datos de estado de un pago.');
            }
        });

        static::deleting(function (): void {
            self::rechazar('No se permite eliminar físicamente registros de pagos.');
        });
    }

    private static function rechazar(string $mensaje): never
    {
        throw ValidationException::withMessages(['estado' => $mensaje]);
    }

    protected $table = 'pago';
    protected $primaryKey = 'id_pago';
    public $timestamps = false;
    protected $fillable = [
        'matricula_id',
        'cargo_id',
        'monto',
        'moneda',
        'metodo_pago',
        'pasarela',
        'transaccion_externa_id',
        'respuesta_pasarela',
        'serie_comprobante',
        'numero_comprobante',
        'evidencia_ref',
        'fecha_pago',
        'estado',
        'registrado_por',
        'validado_por',
        'validado_en',
        'motivo_anulacion',
        'creado_en',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'respuesta_pasarela' => 'array',
            'fecha_pago' => 'datetime',
            'validado_en' => 'datetime',
            'boleta_enviada_en' => 'datetime',
            'boleta_envio_intentos' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    /** La respuesta de la pasarela se guarda sin datos de tarjeta. */
    protected function respuestaPasarela(): Attribute
    {
        return Attribute::set(fn (?array $valor) => $valor === null
            ? null
            : json_encode(RespuestaPasarela::sanitizar($valor), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id', 'id_matricula');
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(CargoAdicional::class, 'cargo_id', 'id_cargo');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por', 'id_usuario');
    }

    public function validadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validado_por', 'id_usuario');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PagoDetalle::class, 'pago_id', 'id_pago')->orderBy('registrado_en');
    }
}
