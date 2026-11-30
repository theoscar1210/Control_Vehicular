<?php

namespace Tests\Feature;

use App\Models\Alerta;
use App\Models\DocumentoVehiculo;
use App\Models\Usuario;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnviarAlertasSemanalesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.default' => 'array']);
    }

    private function crearAlertaVehiculo(DocumentoVehiculo $doc, string $mensaje, string $visiblePara = 'TODOS'): Alerta
    {
        return Alerta::create([
            'tipo_alerta' => 'VEHICULO',
            'id_doc_vehiculo' => $doc->id_doc_vehiculo,
            'tipo_vencimiento' => 'VENCIDO',
            'mensaje' => $mensaje,
            'fecha_alerta' => now()->toDateString(),
            'leida' => false,
            'solucionada' => false,
            'visible_para' => $visiblePara,
        ]);
    }

    /**
     * Devuelve el HTML de los correos enviados, indexado por destinatario.
     */
    private function correosEnviados(): array
    {
        $correos = [];
        foreach (app('mailer')->getSymfonyTransport()->messages() as $sent) {
            $mensaje = $sent->getOriginalMessage();
            $correos[$mensaje->getTo()[0]->getAddress()] = $mensaje->getHtmlBody();
        }

        return $correos;
    }

    /**
     * Test: El correo semanal excluye documentos reemplazados y vehículos eliminados
     */
    public function test_correo_excluye_documentos_reemplazados_y_vehiculos_eliminados(): void
    {
        $sst = Usuario::factory()->create(['rol' => 'SST', 'activo' => true]);

        $vigente = DocumentoVehiculo::factory()->expired()->create();
        $this->crearAlertaVehiculo($vigente, 'Alerta documento vigente');

        // Igual que DocumentoVehiculoService al renovar un documento
        $nuevo = DocumentoVehiculo::factory()->create();
        $reemplazado = DocumentoVehiculo::factory()->expired()->create([
            'estado' => 'REEMPLAZADO',
            'activo' => 0,
            'reemplazado_por' => $nuevo->id_doc_vehiculo,
        ]);
        $this->crearAlertaVehiculo($reemplazado, 'Alerta documento reemplazado');

        $vehiculoEliminado = Vehiculo::factory()->create();
        $docEliminado = DocumentoVehiculo::factory()->expired()->create(['id_vehiculo' => $vehiculoEliminado->id_vehiculo]);
        $this->crearAlertaVehiculo($docEliminado, 'Alerta vehiculo eliminado');
        $vehiculoEliminado->delete();

        $this->artisan('alertas:enviar-semanales')->assertSuccessful();

        $html = $this->correosEnviados()[$sst->email];
        $this->assertStringContainsString('Alerta documento vigente', $html);
        $this->assertStringContainsString($vigente->vehiculo->placa, $html);
        $this->assertStringNotContainsString('Alerta documento reemplazado', $html);
        $this->assertStringNotContainsString('Alerta vehiculo eliminado', $html);
    }

    /**
     * Test: Cada destinatario recibe solo las alertas visibles para su rol
     */
    public function test_correo_respeta_visibilidad_por_rol(): void
    {
        $sst = Usuario::factory()->create(['rol' => 'SST', 'activo' => true]);
        $porteria = Usuario::factory()->create(['rol' => 'PORTERIA', 'activo' => true]);

        $this->crearAlertaVehiculo(DocumentoVehiculo::factory()->expired()->create(), 'Alerta para todos');
        $this->crearAlertaVehiculo(DocumentoVehiculo::factory()->expired()->create(), 'Alerta solo SST', 'SST');

        $this->artisan('alertas:enviar-semanales')->assertSuccessful();

        $correos = $this->correosEnviados();
        $this->assertStringContainsString('Alerta solo SST', $correos[$sst->email]);
        $this->assertStringContainsString('Alerta para todos', $correos[$porteria->email]);
        $this->assertStringNotContainsString('Alerta solo SST', $correos[$porteria->email]);
    }
}
