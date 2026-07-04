<?php

namespace App\Http\Controllers;

use App\Models\DocumentoVehiculo;
use App\Models\Vehiculo;
use App\Services\DocumentoVehiculoService;
use App\Services\GoogleDriveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use App\Http\Requests\StoreDocumentoVehiculoRequest;

class DocumentoVehiculoController extends Controller
{
    private DocumentoVehiculoService $documentoService;

    public function __construct(DocumentoVehiculoService $documentoService)
    {
        $this->documentoService = $documentoService;
    }

    /**
     * ============================================
     * GUARDAR DOCUMENTO DE VEHÍCULO
     * ============================================
     */
    public function store(StoreDocumentoVehiculoRequest $request, $idVehiculo)
    {
        $validated = $request->validated();
        $vehiculo = Vehiculo::with(['propietario'])->findOrFail($idVehiculo);

        try {
            $nuevoDocumento = $this->documentoService->crearDocumento($vehiculo, $validated);

            // Subir archivo a Google Drive si se adjuntó (ya validado en StoreDocumentoVehiculoRequest)
            if ($request->hasFile('archivo')) {
                $this->subirArchivoADrive($nuevoDocumento, $request->file('archivo'), $vehiculo->placa);
            }

            $successMsg = "Documento {$nuevoDocumento->tipo_documento} guardado correctamente.";

            if ($request->input('_from') === 'historial') {
                return redirect()
                    ->route('vehiculos.documentos.historial.completo', $vehiculo->id_vehiculo)
                    ->with('success', $successMsg);
            }

            if (\Route::has('vehiculos.create')) {
                return redirect()
                    ->route('vehiculos.create', ['vehiculo' => $vehiculo->id_vehiculo])
                    ->with('success', $successMsg);
            }

            return redirect()
                ->route('vehiculos.index')
                ->with('success', $successMsg);
        } catch (\Exception $e) {
            Log::error('Error al guardar documento', [
                'vehiculo' => $idVehiculo,
                'tipo_documento' => $validated['tipo_documento'] ?? null,
                'error' => $e->getMessage(),
                'trace' => app()->isLocal() ? $e->getTraceAsString() : null,
            ]);

            return back()
                ->withInput()
                ->with('error', 'Ocurrió un error al guardar el documento. Por favor intenta de nuevo.');
        }
    }

    /**
     * Sube un archivo a Google Drive y actualiza el documento.
     */
    private function subirArchivoADrive(DocumentoVehiculo $documento, $archivo, string $placa): void
    {
        $driveService = app(GoogleDriveService::class);

        if (!$driveService->isConfigured()) {
            Log::warning('Google Drive no configurado, se omite la subida del archivo.');
            return;
        }

        try {
            $result = $driveService->upload($archivo, 'vehiculo', $placa, $documento->tipo_documento);
            $documento->update([
                'ruta_archivo' => $result['url'],
                'google_drive_file_id' => $result['file_id'],
            ]);
        } catch (\Exception $e) {
            Log::error('Error al subir archivo a Google Drive', [
                'documento_id' => $documento->id_doc_vehiculo,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ============================================
     * RENOVAR DOCUMENTO (CREA NUEVA VERSIÓN)
     * ============================================
     */
    public function update(Request $request, $idVehiculo, $idDocumento)
    {
        $vehiculo = Vehiculo::findOrFail($idVehiculo);
        $documentoAnterior = DocumentoVehiculo::where('id_doc_vehiculo', $idDocumento)
            ->where('id_vehiculo', $vehiculo->id_vehiculo)
            ->firstOrFail();

        if (!$this->documentoService->esRenovable($documentoAnterior)) {
            return back()->with('error', 'Solo se pueden renovar documentos vencidos o próximos a vencer.');
        }

        $validated = $request->validate([
            'numero_documento' => 'required|string|max:50',
            'entidad_emisora'  => 'nullable|string|max:100',
            'fecha_emision'    => 'required|date',
            'nota'             => 'nullable|string|max:255',
        ]);

        // Validar archivo antes de cualquier operación si viene en la petición
        if ($request->hasFile('archivo')) {
            $request->validate(['archivo' => 'file|max:10240|mimes:pdf,jpg,jpeg,png']);
        }

        try {
            $nuevoDocumento = $this->documentoService->renovarDocumento(
                $vehiculo,
                $documentoAnterior,
                $validated
            );

            if ($request->hasFile('archivo')) {
                $this->subirArchivoADrive($nuevoDocumento, $request->file('archivo'), $vehiculo->placa);
            }

            if (\Route::has('vehiculos.documentos.historial.completo')) {
                return redirect()
                    ->route('vehiculos.documentos.historial.completo', $vehiculo->id_vehiculo)
                    ->with('success', "¡Documento {$nuevoDocumento->tipo_documento} renovado correctamente!");
            }

            return redirect()
                ->route('vehiculos.index')
                ->with('success', "¡Documento {$nuevoDocumento->tipo_documento} renovado correctamente!");
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Exception $e) {
            Log::error('Error al renovar documento', [
                'documento' => $idDocumento,
                'vehiculo' => $idVehiculo,
                'error' => $e->getMessage(),
                'trace' => app()->isLocal() ? $e->getTraceAsString() : null,
            ]);

            return back()
                ->withInput()
                ->with('error', 'Ocurrió un error al renovar el documento. Por favor intenta de nuevo.');
        }
    }

    /**
     * ============================================
     * ADJUNTAR ARCHIVO A DOCUMENTO EXISTENTE SIN ARCHIVO
     * ============================================
     */
    public function adjuntarArchivo(Request $request, $idVehiculo, $idDocumento)
    {
        $vehiculo = Vehiculo::findOrFail($idVehiculo);
        $documento = DocumentoVehiculo::where('id_doc_vehiculo', $idDocumento)
            ->where('id_vehiculo', $vehiculo->id_vehiculo)
            ->firstOrFail();

        if ($documento->google_drive_file_id) {
            return back()->with('error', 'Este documento ya tiene un archivo adjunto en Google Drive.');
        }

        $request->validate(['archivo' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png']);

        $this->subirArchivoADrive($documento, $request->file('archivo'), $vehiculo->placa);

        return back()->with('success', 'Archivo adjuntado correctamente en Google Drive.');
    }

    /**
     * ============================================
     * ELIMINAR DOCUMENTO (solo ADMIN)
     * ============================================
     */
    public function destroy(Request $request, $idVehiculo, $idDocumento)
    {
        if (auth()->user()->rol !== 'ADMIN') {
            abort(403);
        }

        $vehiculo  = Vehiculo::findOrFail($idVehiculo);
        $documento = DocumentoVehiculo::where('id_doc_vehiculo', $idDocumento)
            ->where('id_vehiculo', $vehiculo->id_vehiculo)
            ->firstOrFail();

        // Si tiene archivo en Drive, desvincularlo del registro (el archivo queda en Drive)
        $tipo = $documento->tipo_documento;
        $numero = $documento->numero_documento;

        // Si este documento fue marcado como reemplazado por otro, limpiar esa referencia
        DocumentoVehiculo::where('reemplazado_por', $idDocumento)
            ->update(['reemplazado_por' => null]);

        $documento->delete();

        return redirect()
            ->route('vehiculos.documentos.historial.completo', $vehiculo->id_vehiculo)
            ->with('success', "Documento {$tipo} N° {$numero} eliminado correctamente.");
    }

    /**
     * ============================================
     * CORRECCIÓN DE TIPO DE DOCUMENTO (solo ADMIN)
     * ============================================
     */
    public function corregirTipo(Request $request, $idVehiculo, $idDocumento)
    {
        if (auth()->user()->rol !== 'ADMIN') {
            abort(403);
        }

        $vehiculo  = Vehiculo::findOrFail($idVehiculo);
        $documento = DocumentoVehiculo::where('id_doc_vehiculo', $idDocumento)
            ->where('id_vehiculo', $vehiculo->id_vehiculo)
            ->firstOrFail();

        $validated = $request->validate([
            'tipo_documento' => ['required', \Illuminate\Validation\Rule::in(DocumentoVehiculo::TIPOS)],
        ]);

        $tipoAnterior = $documento->tipo_documento;
        $documento->update(['tipo_documento' => $validated['tipo_documento']]);

        return redirect()
            ->route('vehiculos.documentos.historial.completo', $vehiculo->id_vehiculo)
            ->with('success', "Tipo corregido de «{$tipoAnterior}» a «{$validated['tipo_documento']}».");
    }

    /**
     * ============================================
     * FORMULARIO DE EDICIÓN/RENOVACIÓN
     * ============================================
     */
    public function edit($idVehiculo, $idDocumento)
    {
        $vehiculo = Vehiculo::findOrFail($idVehiculo);

        $documento = DocumentoVehiculo::where('id_doc_vehiculo', $idDocumento)
            ->where('id_vehiculo', $vehiculo->id_vehiculo)
            ->firstOrFail();

        $nuevaVersion = $documento->version + 1;

        return view('vehiculos.documentos.edit', compact('vehiculo', 'documento', 'nuevaVersion'));
    }

    /**
     * ============================================
     * HISTORIAL COMPLETO DE DOCUMENTOS DEL VEHÍCULO
     * ============================================
     */
    public function historial($idVehiculo, $tipoDocumento = null)
    {
        $vehiculo = Vehiculo::findOrFail($idVehiculo);

        $query = DocumentoVehiculo::where('id_vehiculo', $vehiculo->id_vehiculo)
            ->with('creador');

        if ($tipoDocumento) {
            $query->where('tipo_documento', $tipoDocumento);
        }

        $historial = $query->orderBy('tipo_documento')
            ->orderByDesc('version')
            ->get();

        return view('vehiculos.documentos.historial', compact('vehiculo', 'historial', 'tipoDocumento'));
    }

    /**
     * ============================================
     * HISTORIAL COMPLETO (ALIAS)
     * ============================================
     */
    public function historialCompleto($idVehiculo)
    {
        return $this->historial($idVehiculo);
    }
}
