<?php

namespace Tests\Unit;

use App\Console\Commands\RestaurarRespaldoPrueba;
use PHPUnit\Framework\TestCase;

class QuitarDefinerTest extends TestCase
{
    public function test_quita_el_definer_de_un_trigger_de_mysqldump(): void
    {
        $linea = "/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER `trg_asistencia_bi` BEFORE INSERT ON `asistencia` FOR EACH ROW BEGIN\n";

        $this->assertSame(
            "/*!50003 CREATE*/ /*!50003 TRIGGER `trg_asistencia_bi` BEFORE INSERT ON `asistencia` FOR EACH ROW BEGIN\n",
            RestaurarRespaldoPrueba::quitarDefiner($linea)
        );
    }

    public function test_quita_el_definer_de_una_vista_o_rutina(): void
    {
        $this->assertSame(
            'CREATE ALGORITHM=UNDEFINED SQL SECURITY DEFINER VIEW `v` AS select 1',
            RestaurarRespaldoPrueba::quitarDefiner('CREATE ALGORITHM=UNDEFINED DEFINER=`app`@`%` SQL SECURITY DEFINER VIEW `v` AS select 1')
        );
    }

    public function test_no_cambia_las_lineas_de_datos(): void
    {
        $linea = "INSERT INTO `t` VALUES (1,'texto con DEFINER sin comillas');\n";

        $this->assertSame($linea, RestaurarRespaldoPrueba::quitarDefiner($linea));
    }
}
