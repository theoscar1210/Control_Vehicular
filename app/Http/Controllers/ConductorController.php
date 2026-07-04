<?php

namespace App\Http\Controllers;

use App\Models\Conductor;
use App\Models\Vehiculo;
use App\Models\DocumentoConductor;
use App\Models\Alerta;
use App\Services\GoogleDriveService;
use App\Traits\SanitizesSearchInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use App\Http\Requests\StoreConductorRequest;
use App\Http\Requests\UpdateConductorRequest;

class ConductorController extends Controller
{
    use SanitizesSearchInput;
    /**
     * Mostrar listado de conductores.
     */
    public function index(Request $request)
    {
        $query = Conductor::with(['vehiculosAsignados', 'vehiculos', 'documentosConductor'])
            ->orderBy('nombre');

        // Filtro opcional por clasificacion
        if ($request->filled('clasificacion') && in_array($request->clasificacion, Conductor::CLASIFICACIONES)) {
            $query->clasificacion($request->clasificacion);
        }

        // Búsqueda (sanitizada contra caracteres especiales LIKE)
        if ($request->filled('search')) {
            $searchSanitized = $this->sanitizeForLike($request->search);
            $search = '%' . $searchSanitized . '%';
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', $search)
                    ->orWhere('apellido', 'like', $search)
                    ->orWhere('identificacion', 'like', $search)
                    ->orWhereRaw("CONCAT(nombre, ' ', apellido) LIKE ?", [$search]);
            });
        }

        $conductores = $query->paginate(15)->withQueryString();
        $eliminadosCount = Conductor::onlyTrashed()->count();

        return view('conductores.index', compact('conductores', 'eliminadosCount'));
    }

    /**
     * Mostrar conductores eliminados (papelera)
     */
    public function trashed(Request $request)
    {
        $query = Conductor::onlyTrashed();

        // Búsqueda (sanitizada)
        if ($request->filled('search')) {
            $search = $this->prepareLikeSearch($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', $search)
                    ->orWhere('apellido', 'like', $search)
                    ->orWhere('identificacion', 'like', $search);
            });
        }

        $conductores = $query->orderBy('deleted_at', 'desc')->paginate(15);

        return view('conductores.trashed', compact('conductores'));
    }

    /**
     * Mostrar formulario de creación de conductor.
     */
    public function create(Request $request)
    {
        $vehiculos = Vehiculo::orderBy('placa')->get();
        $clasificaciones = Conductor::CLASIFICACIONES;

        return view('conductores.create', compact('vehiculos', 'clasificaciones'));
    }

    /**
     * Guardar un nuevo conductor.
     */
    public function store(StoreConductorRequest $request)
    {
        $validated = $request->validated();

        // Crear el conductor
        $conductor = Conductor::create([
            'nombre' => $validated['nombre'],
            'apellido' => $validated['apellido'],
            'tipo_doc' => $validated['tipo_doc'],
            'identificacion' => $validated['identificacion'],
            'telefono' => $validated['telefono'] ?? null,
            'telefono_emergencia' => $validated['telefono_emergencia'] ?? null,
            'activo' => $request->has('activo') ? boolval($request->input('activo')) : true,
            'clasificacion' => $validated['clasificacion'] ?? 'EMPLEADO',
            'observaciones' => $validated['observaciones'] ?? null,
            'creado_por' => Auth::id(),
        ]);

        // Asignar vehículos (si se seleccionaron) usando tabla pivote
        if (!empty($validated['vehiculos_ids'])) {
            $esPrimero = true;
            foreach ($validated['vehiculos_ids'] as $idVehiculo) {
                $vehiculo = Vehiculo::find($idVehiculo);
                if (!$vehiculo) continue;

                // Mantener compatibilidad legacy con el primer vehículo
                if ($esPrimero) {
                    $vehiculo->id_conductor = $conductor->id_conductor;
                    $vehiculo->save();
                }

                $conductor->vehiculosAsignados()->syncWithoutDetaching([
                    $idVehiculo => [
                        'es_principal' => $esPrimero,
                        'fecha_asignacion' => now(),
                        'activo' => true,
                    ]
                ]);
                $esPrimero = false;
            }
        }

        // Guardar datos del documento (sin archivo)
        if (!empty($validated['documento_numero'])) {
            // Procesar categorías adicionales
            $categoriasAdicionales = null;
            if (!empty($validated['categorias_adicionales'])) {
                // Filtrar para no incluir la categoría principal
                $adicionales = array_filter($validated['categorias_adicionales'], function($cat) use ($validated) {
                    return $cat !== ($validated['categoria_licencia'] ?? '');
                });
                if (!empty($adicionales)) {
                    $categoriasAdicionales = implode(',', $adicionales);
                }
            }

            // Procesar vencimientos por categoría
            // En Colombia, la licencia tiene una sola fecha de expedición pero cada categoría tiene su propio vencimiento
            $fechasPorCategoria = [];

            // Agregar vencimiento de la categoría principal
            if (!empty($validated['categoria_licencia'])) {
                $fechasPorCategoria[$validated['categoria_licencia']] = [
                    'fecha_vencimiento' => $validated['documento_fecha_vencimiento'] ?? null,
                ];
            }

            // Agregar vencimientos de categorías adicionales
            if (!empty($validated['fechas_categoria'])) {
                foreach ($validated['fechas_categoria'] as $cat => $fechas) {
                    if (!empty($fechas['fecha_vencimiento'])) {
                        $fechasPorCategoria[$cat] = [
                            'fecha_vencimiento' => $fechas['fecha_vencimiento'],
                        ];
                    }
                }
            }

            // Calcular la fecha de vencimiento más próxima de todas las categorías
            $fechaVencimientoFinal = $validated['documento_fecha_vencimiento'] ?? null;

            if (!empty($fechasPorCategoria)) {
                $fechaMinima = null;
                foreach ($fechasPorCategoria as $cat => $fechas) {
                    if (!empty($fechas['fecha_vencimiento'])) {
                        $fecha = \Carbon\Carbon::parse($fechas['fecha_vencimiento']);
                        if ($fechaMinima === null || $fecha->lt($fechaMinima)) {
                            $fechaMinima = $fecha;
                        }
                    }
                }
                if ($fechaMinima) {
                    $fechaVencimientoFinal = $fechaMinima->format('Y-m-d');
                }
            }

            // Calcular estado basado en fecha de vencimiento más próxima
            $estado = 'VIGENTE';
            if (!empty($fechaVencimientoFinal)) {
                $fechaVenc = \Carbon\Carbon::parse($fechaVencimientoFinal);
                if (now()->greaterThan($fechaVenc)) {
                    $estado = 'VENCIDO';
                } elseif (now()->diffInDays($fechaVenc, false) <= 20) {
                    $estado = 'POR_VENCER';
                }
            }

            // Determinar categorías a monitorear (por defecto solo la principal)
            $categoriasMonitoreadas = null;
            if (!empty($validated['categorias_monitoreadas'])) {
                $categoriasMonitoreadas = $validated['categorias_monitoreadas'];
            } elseif (!empty($validated['categoria_licencia'])) {
                // Si no se especifica, monitorear solo la categoría principal
                $categoriasMonitoreadas = [$validated['categoria_licencia']];
            }

            $documento = DocumentoConductor::create([
                'id_conductor' => $conductor->id_conductor,
                'tipo_documento' => $validated['documento_tipo'] ?? 'LICENCIA CONDUCCION',
                'categoria_licencia' => $validated['categoria_licencia'] ?? null,
                'categorias_adicionales' => $categoriasAdicionales,
                'fechas_por_categoria' => !empty($fechasPorCategoria) ? $fechasPorCategoria : null,
                'categorias_monitoreadas' => $categoriasMonitoreadas,
                'numero_documento' => $validated['documento_numero'],
                'entidad_emisora' => $validated['entidad_emisora'] ?? null,
                'fecha_emision' => $validated['documento_fecha_emision'] ?? null,
                'fecha_vencimiento' => $fechaVencimientoFinal,
                'estado' => $estado,
                'activo' => 1,
                'creado_por' => Auth::id(),
                'version' => 1,
                'fecha_registro' => now(),
            ]);

            // Generar alertas si el documento está vencido o próximo a vencer
            $documento->load('conductor');
            Alerta::generarAlertasDocumentoConductor($documento);

            // Subir archivo a Google Drive si se adjuntó (solo SST/ADMIN + EMPLEADO)
            if ($request->hasFile('archivo')
                && in_array(Auth::user()->rol, ['ADMIN', 'SST'])
                && ($validated['clasificacion'] ?? 'EMPLEADO') === 'EMPLEADO'
            ) {
                $request->validate(['archivo' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx']);
                $this->subirArchivoConductorADrive($documento, $request->file('archivo'), $conductor->identificacion);
            }
        }

        return redirect()->route('conductores.index')->with('success', 'Conductor creado correctamente.');
    }

    /**
     * Sube un archivo de conductor a Google Drive.
     */
    private function subirArchivoConductorADrive(DocumentoConductor $documento, $archivo, string $identificacion): void
    {
        $driveService = app(GoogleDriveService::class);

        if (!$driveService->isConfigured()) {
            Log::warning('Google Drive no configurado, se omite la subida del archivo.');
            return;
        }

        try {
            $result = $driveService->upload($archivo, 'conductor', $identificacion, $documento->tipo_documento);
            $documento->update([
                'ruta_archivo' => $result['url'],
                'google_drive_file_id' => $result['file_id'],
            ]);
        } catch (\Exception $e) {
            Log::error('Error al subir archivo a Google Drive', [
                'documento_id' => $documento->id_doc_conductor,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Mostrar formulario de edición del conductor.
     */
    public function edit(Conductor $conductor)
    {
        // Lista de vehículos disponibles
        $vehiculos = Vehiculo::orderBy('placa')->get();

        // Historial de documentos del conductor
        $documentos = $conductor->documentosConductor()
            ->orderBy('tipo_documento')
            ->get();

        return view('conductores.edit', compact('conductor', 'vehiculos', 'documentos'));
    }

    /**
     * Actualizar conductor existente.
     */
    public function update(UpdateConductorRequest $request, Conductor $conductor)
    {
        $validated = $request->validated();

        try {
        // Transacción para consistencia
        DB::transaction(function () use ($validated, $request, $conductor) {
            // 1) Actualizar datos básicos
            $conductor->update([
                'nombre' => $validated['nombre'],
                'apellido' => $validated['apellido'],
                'tipo_doc' => $validated['tipo_doc'],
                'identificacion' => auth()->user()->rol === 'ADMIN'
                    ? $validated['identificacion']
                    : $conductor->identificacion,
                'telefono' => $validated['telefono'] ?? null,
                'telefono_emergencia' => $validated['telefono_emergencia'] ?? null,
                'clasificacion' => $validated['clasificacion'] ?? $conductor->clasificacion ?? 'EMPLEADO',
                'activo' => $request->has('activo') ? boolval($request->input('activo')) : $conductor->activo,
            ]);

            // 2) Manejo de vehículos asignados (usando tabla pivote)
            if (array_key_exists('vehiculos_ids', $validated)) {
                $nuevosIds = array_filter((array) ($validated['vehiculos_ids'] ?? []));

                // Desactivar vehículos que ya no están en la nueva lista
                $asignacionesActivas = DB::table('conductor_vehiculo')
                    ->where('id_conductor', $conductor->id_conductor)
                    ->where('activo', true)
                    ->pluck('id_vehiculo')
                    ->toArray();

                $desasignar = array_diff($asignacionesActivas, $nuevosIds);
                if (!empty($desasignar)) {
                    DB::table('conductor_vehiculo')
                        ->where('id_conductor', $conductor->id_conductor)
                        ->whereIn('id_vehiculo', $desasignar)
                        ->update(['activo' => false, 'fecha_desasignacion' => now()]);

                    Vehiculo::whereIn('id_vehiculo', $desasignar)
                        ->where('id_conductor', $conductor->id_conductor)
                        ->update(['id_conductor' => null]);
                }

                // Asignar o reactivar nuevos vehículos
                $esPrimero = true;
                foreach ($nuevosIds as $idVehiculo) {
                    $existe = DB::table('conductor_vehiculo')
                        ->where('id_conductor', $conductor->id_conductor)
                        ->where('id_vehiculo', $idVehiculo)
                        ->first();

                    if ($existe) {
                        DB::table('conductor_vehiculo')
                            ->where('id_conductor', $conductor->id_conductor)
                            ->where('id_vehiculo', $idVehiculo)
                            ->update(['activo' => true, 'es_principal' => $esPrimero, 'fecha_desasignacion' => null]);
                    } else {
                        DB::table('conductor_vehiculo')->insert([
                            'id_conductor' => $conductor->id_conductor,
                            'id_vehiculo' => $idVehiculo,
                            'es_principal' => $esPrimero,
                            'fecha_asignacion' => now(),
                            'activo' => true,
                        ]);
                    }

                    // Compatibilidad legacy con el primer vehículo
                    if ($esPrimero) {
                        $veh = Vehiculo::find($idVehiculo);
                        if ($veh) {
                            $veh->id_conductor = $conductor->id_conductor;
                            $veh->save();
                        }
                    }
                    $esPrimero = false;
                }

                // Si no hay vehículos, limpiar todo
                if (empty($nuevosIds)) {
                    Vehiculo::where('id_conductor', $conductor->id_conductor)
                        ->update(['id_conductor' => null]);
                }
            }

            // 3) Actualizar categorías monitoreadas (se puede hacer sin crear nueva versión)
            if (array_key_exists('categorias_monitoreadas', $validated)) {
                // Buscar el documento de licencia activo del conductor
                $licencia = DocumentoConductor::where('id_conductor', $conductor->id_conductor)
                    ->where('tipo_documento', 'LICENCIA CONDUCCION')
                    ->where('activo', 1)
                    ->first();

                if ($licencia) {
                    $licencia->update([
                        'categorias_monitoreadas' => $validated['categorias_monitoreadas'],
                    ]);
                }
            }

            // 4) Manejo de documentos (solo metadata)
            $action = $validated['documento_action'] ?? 'none';

            if ($action === 'update_existing' && !empty($validated['documento_id'])) {
                // Actualizar documento existente
                $doc = DocumentoConductor::find($validated['documento_id']);
                if ($doc && $doc->id_conductor == $conductor->id_conductor) {
                    $updateData = [
                        'tipo_documento' => $validated['documento_tipo'] ?? $doc->tipo_documento,
                        'numero_documento' => $validated['documento_numero'] ?? $doc->numero_documento,
                        'fecha_emision' => $validated['documento_fecha_emision'] ?? $doc->fecha_emision,
                        'fecha_vencimiento' => $validated['documento_fecha_vencimiento'] ?? $doc->fecha_vencimiento,
                        'estado' => ($doc->fecha_vencimiento && now()->greaterThan($doc->fecha_vencimiento))
                            ? 'VENCIDO'
                            : 'VIGENTE',
                    ];
                    // Agregar categoría si el documento es una licencia
                    if (($validated['documento_tipo'] ?? $doc->tipo_documento) === 'LICENCIA CONDUCCION' && !empty($validated['categoria_licencia'])) {
                        $updateData['categoria_licencia'] = $validated['categoria_licencia'];
                    }
                    // Actualizar categorías monitoreadas si se proporcionaron
                    if (array_key_exists('categorias_monitoreadas', $validated)) {
                        $updateData['categorias_monitoreadas'] = $validated['categorias_monitoreadas'];
                    }
                    $doc->update($updateData);
                }
            } elseif ($action === 'create_version') {
                // Crear nueva versión del documento (sin archivo)
                $tipo = $validated['documento_tipo'] ?? 'LICENCIA CONDUCCION';

                $last = DocumentoConductor::where('id_conductor', $conductor->id_conductor)
                    ->where('tipo_documento', $tipo)
                    ->orderByDesc('version')
                    ->first();

                $newVersion = $last ? $last->version + 1 : 1;

                $newDocData = [
                    'id_conductor' => $conductor->id_conductor,
                    'tipo_documento' => $tipo,
                    'numero_documento' => $validated['documento_numero'] ?? null,
                    'fecha_emision' => $validated['documento_fecha_emision'] ?? null,
                    'fecha_vencimiento' => $validated['documento_fecha_vencimiento'] ?? null,
                    'estado' => (!empty($validated['documento_fecha_vencimiento']) && now()->greaterThan($validated['documento_fecha_vencimiento']))
                        ? 'VENCIDO'
                        : 'VIGENTE',
                    'activo' => 1,
                    'creado_por' => Auth::id(),
                    'fecha_registro' => now(),
                    'version' => $newVersion,
                ];
                // Agregar categoría si el documento es una licencia
                if ($tipo === 'LICENCIA CONDUCCION' && !empty($validated['categoria_licencia'])) {
                    $newDocData['categoria_licencia'] = $validated['categoria_licencia'];
                }
                $newDoc = DocumentoConductor::create($newDocData);

                // Marcar anterior como histórico
                if ($last) {
                    $last->update([
                        'activo' => 0,
                        'reemplazado_por' => $newDoc->id_doc_conductor,
                    ]);

                    // Marcar alertas del documento anterior como solucionadas
                    Alerta::solucionarPorDocumentoConductor(
                        $last->id_doc_conductor,
                        'DOCUMENTO_RENOVADO'
                    );
                }

                // Generar alertas si el nuevo documento está vencido o próximo a vencer
                $newDoc->load('conductor');
                Alerta::generarAlertasDocumentoConductor($newDoc);
            }
        });
        } catch (\Exception $e) {
            return redirect()
                ->route('conductores.edit', $conductor)
                ->withInput()
                ->with('error', 'Ocurrió un error al actualizar el conductor. Por favor intenta de nuevo.');
        }

        return redirect()->route('conductores.index')->with('success', 'Conductor actualizado correctamente.');
    }

    /**
     * Eliminar conductor (soft delete).
     * El conductor y sus documentos permanecen 6 meses antes de ser eliminados definitivamente.
     */
    public function destroy(Conductor $conductor)
    {
        try {
            DB::transaction(function () use ($conductor) {
                // 1) Desasignar vehículos en tabla pivote
                DB::table('conductor_vehiculo')
                    ->where('id_conductor', $conductor->id_conductor)
                    ->where('activo', true)
                    ->update([
                        'activo' => false,
                        'fecha_desasignacion' => now(),
                    ]);

                // 2) Limpiar campo legacy id_conductor en vehículos
                Vehiculo::where('id_conductor', $conductor->id_conductor)
                    ->update(['id_conductor' => null]);

                // 3) Soft delete de documentos del conductor
                $conductor->documentosConductor()->delete();

                // 4) Soft delete del conductor
                $conductor->delete();
            });

            return redirect()->route('conductores.index')
                ->with('success', 'Conductor eliminado correctamente. Permanecerá en el sistema por 6 meses antes de ser eliminado definitivamente.');
        } catch (\Exception $e) {
            return redirect()->route('conductores.index')
                ->with('error', 'Error al eliminar el conductor: ' . $e->getMessage());
        }
    }

    /**
     * Restaurar conductor eliminado.
     */
    public function restore($id)
    {
        try {
            $conductor = Conductor::onlyTrashed()->findOrFail($id);

            DB::transaction(function () use ($conductor) {
                // 1) Restaurar conductor
                $conductor->restore();

                // 2) Restaurar documentos del conductor
                $conductor->documentosConductor()->onlyTrashed()->restore();
            });

            return redirect()->route('conductores.index')
                ->with('success', 'Conductor restaurado correctamente.');
        } catch (\Exception $e) {
            return redirect()->route('conductores.index')
                ->with('error', 'Error al restaurar el conductor: ' . $e->getMessage());
        }
    }
}
