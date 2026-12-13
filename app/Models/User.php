<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Cuenta de acceso. Los datos personales viven en Persona (1 persona → 0..1 usuario).
 *
 * Para no romper formularios ni seeders, los atributos dni, correo, nombres,
 * apellidos y telefono siguen pudiendo leerse y asignarse desde el usuario:
 * se delegan a su persona, que se guarda antes que el propio usuario.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use Notifiable;

    private const ATRIBUTOS_PERSONA = ['dni', 'correo', 'nombres', 'apellidos', 'telefono', 'tipo_persona'];

    protected $table = 'usuario';
    protected $primaryKey = 'id_usuario';
    public $timestamps = true;

    protected $fillable = [
        'nombre_usuario',
        'dni',
        'correo',
        'nombres',
        'apellidos',
        'telefono',
        'tipo_persona',
        'password',
        'estado',
    ];

    protected $hidden = [
        'password',
        'password_anterior',
        'remember_token',
        'login_codigo_hash',
        'recuperacion_token_hash',
    ];

    /** Persona aún no guardada (alta nueva) a la que se delegan los datos personales. */
    private ?Persona $personaPendiente = null;

    protected static function booted(): void
    {
        static::saving(function (User $user): void {
            $persona = $user->personaPendiente
                ?? ($user->relationLoaded('persona') ? $user->getRelation('persona') : null);

            if ($persona && (! $persona->exists || $persona->isDirty())) {
                $persona->tipo_persona ??= Persona::EMPLEADO;
                $persona->estado ??= 'activo';
                $persona->save();
                $user->setAttribute('persona_id', $persona->getKey());
                $user->setRelation('persona', $persona);
                $user->personaPendiente = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'ultimo_acceso_en' => 'datetime',
            'password_actualizado_en' => 'datetime',
            'login_codigo_expira_en' => 'datetime',
            'login_codigo_intentos' => 'integer',
            'recuperacion_expira_en' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'persona_id', 'id_persona');
    }

    public function empleado(): HasOne
    {
        return $this->hasOne(Empleado::class, 'id_persona', 'persona_id');
    }

    public function docente(): HasOne
    {
        return $this->hasOne(Docente::class, 'id_persona', 'persona_id');
    }

    public function estudiante(): HasOne
    {
        return $this->hasOne(Estudiante::class, 'id_persona', 'persona_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Rol::class, 'usuario_rol', 'usuario_id', 'rol_id')
            ->wherePivot('estado', 'activo')
            ->where('rol.estado', 'activo')
            ->withPivot(['id_usuario_rol', 'asignado_en', 'estado'])
            ->orderBy('usuario_rol.asignado_en');
    }

    public function getRolAttribute(): ?Rol
    {
        return $this->roles->first();
    }

    /** Etiqueta para selectores y tablas: usuario y nombre completo de la persona. */
    public function getEtiquetaUsuarioAttribute(): string
    {
        $nombre = trim(($this->nombres ?? '') . ' ' . ($this->apellidos ?? ''));

        return $nombre !== '' ? $this->nombre_usuario . ' · ' . $nombre : (string) $this->nombre_usuario;
    }

    /** Búsqueda por correo usando el HMAC almacenado en persona (nunca el texto plano). */
    public function scopeConCorreo(Builder $query, string $correo): Builder
    {
        return $query->whereHas('persona', fn (Builder $persona) => $persona->conCorreo($correo));
    }

    public function getAttribute($key)
    {
        if (in_array($key, self::ATRIBUTOS_PERSONA, true)) {
            return $this->personaActual()?->getAttribute($key);
        }

        return parent::getAttribute($key);
    }

    public function setAttribute($key, $value)
    {
        if (in_array($key, self::ATRIBUTOS_PERSONA, true)) {
            $persona = $this->personaEditable();
            // El tipo de persona sólo se fija en el alta; luego lo protege la base de datos.
            if ($key !== 'tipo_persona' || ! $persona->exists) {
                $persona->setAttribute($key, $value);
            }

            return $this;
        }

        return parent::setAttribute($key, $value);
    }

    public function getEmailForPasswordReset(): ?string
    {
        return $this->correo;
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->password;
    }

    private function personaActual(): ?Persona
    {
        if ($this->personaPendiente) {
            return $this->personaPendiente;
        }

        return $this->getAttributeFromArray('persona_id') ? $this->getRelationValue('persona') : null;
    }

    private function personaEditable(): Persona
    {
        return $this->personaActual() ?? ($this->personaPendiente = new Persona());
    }
}
