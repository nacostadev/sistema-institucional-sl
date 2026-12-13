<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AuditService
{
    private const SENSITIVE = [
        'access_token', 'apellidos_cifrados', 'api_token', 'correo', 'correo_cifrado', 'correo_hash',
        'dni', 'dni_cifrado', 'dni_hash', 'nombres', 'nombres_cifrados', 'password',
        'password_confirmation', 'refresh_token', 'remember_token', 'telefono', 'telefono_cifrado', 'fecha_nacimiento',
        'password_anterior', 'login_codigo_hash', 'recuperacion_token_hash', 'codigo', 'token', 'clave',
        'respuesta_pasarela',
    ];

    public function model(Model $model, string $action, ?array $before, ?array $after): void
    {
        $this->insert([
            'actor_usuario_id' => Auth::id(),
            'tabla' => $model->getTable(),
            'registro_id' => (int) $model->getKey(),
            'accion' => $action,
            'valores_anteriores' => $this->filtered($before),
            'valores_nuevos' => $this->filtered($after),
        ]);
    }

    public function security(string $action, ?int $actorId = null, array $context = []): void
    {
        $this->insert([
            'actor_usuario_id' => $actorId,
            'tabla' => 'seguridad',
            'registro_id' => $actorId ?? 0,
            'accion' => $action,
            'valores_anteriores' => null,
            'valores_nuevos' => $this->filtered($context),
        ]);
    }

    private function insert(array $event): void
    {
        if (! Schema::hasTable('audit_logs')) {
            return;
        }

        DB::table('audit_logs')->insert($event + [
            'creado_en' => now(),
            'ip_origen' => app()->bound('request') ? request()->ip() : null,
        ]);
    }

    private function filtered(?array $values): ?string
    {
        if ($values === null) {
            return null;
        }

        $safe = array_filter(
            $values,
            static fn (string $key): bool => ! in_array(strtolower($key), self::SENSITIVE, true),
            ARRAY_FILTER_USE_KEY
        );

        return json_encode($safe, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
