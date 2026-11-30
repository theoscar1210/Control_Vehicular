<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use App\Models\Alerta;
use App\Models\Usuario;
use Carbon\Carbon;

class EnviarAlertasSemanales extends Command
{
    /**
     * El nombre y la firma del comando de la consola.
     *
     * @var string
     */
    protected $signature = 'alertas:enviar-semanales';

    /**
     * La descripción del comando de consola.
     *
     * @var string
     */
    protected $description = 'Envía resumen semanal de alertas pendientes (documentos no renovados) por correo electrónico';

    /**
     * Ejecuta el comando de la consola.
     */
    public function handle()
    {
        $this->info('Iniciando envío de alertas semanales...');

        // Obtener todas las alertas activas (documentos no renovados)
        // Se envían hasta que el documento sea renovado (solucionada = true)
        // Mismos filtros que la pantalla de alertas (AlertaController)
        $alertas = Alerta::with([
            'documentoVehiculo.vehiculo.conductor',
            'documentoConductor.conductor',
            'vehiculo.conductor'
        ])
            ->activas() // Solo alertas no solucionadas (documento no renovado)
            ->whereNull('deleted_at')
            ->conDocumentoVigente() // Excluye documentos reemplazados y vehículos/conductores eliminados
            ->orderByRaw("CASE WHEN tipo_vencimiento = 'VENCIDO' THEN 0 ELSE 1 END")
            ->orderByDesc('fecha_alerta')
            ->get();

        if ($alertas->isEmpty()) {
            $this->info('No hay alertas pendientes. Todos los documentos están al día.');
            return 0;
        }

        // Obtener usuarios SST y PORTERIA activos para enviar correos (ADMIN excluido)
        $destinatarios = Usuario::whereIn('rol', ['SST', 'PORTERIA'])
            ->where('activo', 1)
            ->whereNotNull('email')
            ->get();

        if ($destinatarios->isEmpty()) {
            $this->warn('No hay destinatarios activos con correo configurado.');
            return 0;
        }

        // Preparar datos del correo
        $fecha = Carbon::now()->format('d/m/Y H:i');

        // Enviar correo a cada destinatario
        foreach ($destinatarios as $usuario) {
            // Solo las alertas visibles para el rol del destinatario
            $alertasUsuario = $alertas->filter(
                fn ($alerta) => in_array($alerta->visible_para, ['TODOS', $usuario->rol])
            );

            if ($alertasUsuario->isEmpty()) {
                continue;
            }

            $alertasPorTipo = $alertasUsuario->groupBy('tipo_vencimiento');
            $totalAlertas = $alertasUsuario->count();

            try {
                Mail::send('emails.alertas-semanales', [
                    'usuario' => $usuario,
                    'alertasPorTipo' => $alertasPorTipo,
                    'totalAlertas' => $totalAlertas,
                    'fecha' => $fecha
                ], function ($message) use ($usuario) {
                    $message->to($usuario->email, $usuario->nombre)
                        ->subject('Resumen Semanal de Alertas - Control Vehicular');
                });

                $this->info("✓ Correo enviado a: {$usuario->email}");
            } catch (\Exception $e) {
                $this->error("✗ Error enviando correo a {$usuario->email}: " . $e->getMessage());
            }
        }

        $this->info("Proceso completado. Total alertas: {$alertas->count()}");
        return 0;
    }
}
