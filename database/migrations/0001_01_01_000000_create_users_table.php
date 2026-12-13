<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Herencia: los datos personales viven en persona; usuario es sólo la cuenta.
        // El esquema completo (subtipos, cargos, triggers) está en database/sql/001_instalacion_nueva.sql.
        if (! Schema::hasTable('persona')) {
            Schema::create('persona', function (Blueprint $table) {
                $table->bigIncrements('id_persona');
                $table->enum('tipo_persona', ['EMPLEADO', 'ESTUDIANTE']);
                $table->enum('tipo_documento', ['DNI', 'CE', 'PASAPORTE'])->default('DNI');
                $table->text('dni_cifrado')->nullable();
                $table->char('dni_hash', 64)->nullable();
                $table->text('nombres_cifrados');
                $table->text('apellidos_cifrados');
                $table->text('correo_cifrado');
                $table->char('correo_hash', 64)->index();
                $table->text('telefono_cifrado')->nullable();
                $table->date('fecha_nacimiento')->nullable();
                $table->enum('estado', ['activo', 'inactivo'])->default('activo');
                $table->timestamps();
                $table->unique(['id_persona', 'tipo_persona']);
                $table->unique(['tipo_documento', 'dni_hash']);
            });
        }

        if (! Schema::hasTable('usuario')) {
            Schema::create('usuario', function (Blueprint $table) {
                $table->bigIncrements('id_usuario');
                $table->foreignId('persona_id')->unique()->constrained('persona', 'id_persona')->restrictOnDelete();
                $table->string('nombre_usuario', 80)->unique();
                $table->string('password');
                $table->rememberToken();
                $table->dateTime('ultimo_acceso_en')->nullable();
                $table->dateTime('password_actualizado_en')->nullable();
                $table->string('password_anterior')->nullable();
                $table->char('login_codigo_hash', 64)->nullable();
                $table->dateTime('login_codigo_expira_en')->nullable();
                $table->unsignedTinyInteger('login_codigo_intentos')->default(0);
                $table->char('recuperacion_token_hash', 64)->nullable()->unique();
                $table->dateTime('recuperacion_expira_en')->nullable();
                $table->enum('estado', ['activo', 'inactivo', 'bloqueado'])->default('activo');
                $table->timestamps();
            });
        }

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->char('correo_hash', 64)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('usuario');
        Schema::dropIfExists('persona');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
