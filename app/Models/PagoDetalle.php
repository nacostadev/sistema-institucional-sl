<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Historial inmutable del pago; lo escriben los triggers de la tabla pago. */
class PagoDetalle extends Model
{
    protected $table = 'pago_detalle';
    protected $primaryKey = 'id_detalle';
    public $timestamps = false;
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::saving(fn () => throw new LogicException('El detalle de pagos sólo lo registra la base de datos.'));
        static::deleting(fn () => throw new LogicException('El detalle de pagos es inmutable.'));
    }

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'respuesta_pasarela' => 'array',
            'registrado_en' => 'datetime',
        ];
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'pago_id', 'id_pago');
    }
}
