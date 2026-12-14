<?php

namespace Tests\Feature;

use Tests\TestCase;

/** R-03: registro de accesos web en formato Combined para CrowdSec. */
class RegistroAccesosTest extends TestCase
{
    private string $archivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->archivo = sys_get_temp_dir() . '/accesos_test_' . uniqid() . '.log';
        config(['logging.channels.accesos.path' => $this->archivo]);
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        parent::tearDown();
    }

    /** @return list<string> */
    private function lineas(): array
    {
        return file($this->archivo, FILE_IGNORE_NEW_LINES) ?: [];
    }

    public function test_cada_peticion_deja_una_linea_en_formato_combined(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.4'])
            ->withHeaders(['User-Agent' => 'prueba-crowdsec'])
            ->get('/login')->assertOk();

        $lineas = $this->lineas();
        $this->assertCount(1, $lineas);
        $this->assertMatchesRegularExpression(
            '#^198\.51\.100\.4 - - \[\d{2}/\w{3}/\d{4}:\d{2}:\d{2}:\d{2} [+-]\d{4}\] "GET /login HTTP/1\.1" 200 \d+ "-" "prueba-crowdsec"$#',
            $lineas[0]
        );
    }

    public function test_la_consulta_con_inyeccion_sql_queda_registrada_para_crowdsec(): void
    {
        $this->get('/login?buscar=' . rawurlencode("' OR 1=1-- "));

        $this->assertStringContainsString('"GET /login?buscar=%27%20OR%201%3D1--%20 HTTP/1.1"', $this->lineas()[0]);
    }

    public function test_las_rutas_inexistentes_tambien_se_registran(): void
    {
        $this->get('/no-existe')->assertNotFound();

        $this->assertStringContainsString('"GET /no-existe HTTP/1.1" 404', $this->lineas()[0]);
    }

    public function test_el_token_de_recuperacion_no_queda_en_el_registro(): void
    {
        $token = str_repeat('a1', 32);
        $this->get('/recuperar-cuenta/' . $token);

        $this->assertStringNotContainsString($token, $this->lineas()[0]);
        $this->assertStringContainsString('/recuperar-cuenta/[token]', $this->lineas()[0]);
    }

    public function test_comillas_del_user_agent_no_rompen_la_linea(): void
    {
        $this->withHeaders(['User-Agent' => "malo\" 500 \"x\nfalsa"])->get('/login');

        $lineas = $this->lineas();
        $this->assertCount(1, $lineas);
        $this->assertStringEndsWith('"malo%22 500 %22xfalsa"', $lineas[0]);
    }
}
