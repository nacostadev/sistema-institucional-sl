<?php

namespace Tests\Unit;

use App\Models\Rol;
use App\Models\User;
use App\Services\AutorizacionAcademicaService;
use Illuminate\Support\Collection;
use Tests\TestCase;

class AutorizacionAcademicaServiceTest extends TestCase
{
    public function test_student_has_read_only_access_to_personal_academic_modules(): void
    {
        $student = $this->userWithRole('ALUMNO');
        $service = app(AutorizacionAcademicaService::class);

        $this->assertTrue($service->can($student, 'notas', 'view'));
        $this->assertFalse($service->can($student, 'notas', 'update'));
        $this->assertFalse($service->can($student, 'usuarios', 'view'));
        $this->assertFalse($service->can($student, 'pagos', 'view'));
    }

    public function test_teacher_can_manage_only_the_expected_learning_records(): void
    {
        $teacher = $this->userWithRole('DOCENTE');
        $service = app(AutorizacionAcademicaService::class);

        $this->assertTrue($service->can($teacher, 'evaluaciones', 'create'));
        $this->assertTrue($service->can($teacher, 'notas', 'update'));
        $this->assertFalse($service->can($teacher, 'notas', 'delete'));
        $this->assertFalse($service->can($teacher, 'matriculas', 'create'));
    }

    public function test_administrator_cannot_mutate_audit_records(): void
    {
        $admin = $this->userWithRole('ADMIN');
        $service = app(AutorizacionAcademicaService::class);

        $this->assertTrue($service->can($admin, 'auditoria', 'view'));
        $this->assertFalse($service->can($admin, 'auditoria', 'update'));
        $this->assertFalse($service->can($admin, 'auditoria', 'delete'));
    }

    private function userWithRole(string $code): User
    {
        $user = new User(['estado' => 'activo']);
        $role = new Rol(['codigo' => $code, 'descripcion' => $code, 'estado' => 'activo']);
        $user->setRelation('roles', new Collection([$role]));

        return $user;
    }
}
