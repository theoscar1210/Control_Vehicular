@php
$navbarEspecial = true;
$ocultarNavbar = true;
$sinPadding = true;

// Documentos activos e históricos
$documentosActivos = $historial->where('activo', 1);
$documentosHistoricos = $historial->where('activo', 0);

// Conteo
$vigentes = $documentosActivos->where('estado','VIGENTE')->count();
$porVencer = $documentosActivos->where('estado','POR_VENCER')->count();
$vencidos = $documentosActivos->where('estado','VENCIDO')->count();
@endphp

@extends('layouts.app')
@section('title','Documentos del Vehículo')

@section('content')
<div class="container-fluid py-4">

    {{-- ================= ENCABEZADO ================= --}}
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item">
                <a href="{{ route('vehiculos.index') }}" style="color:#5B8238;">Vehículos</a>
            </li>
            <li class="breadcrumb-item active">Documentos {{ $vehiculo->placa }}</li>
        </ol>
    </nav>

    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2 mb-4">
        <div>
            <h3 class="fw-bold">
                <i class="fa-solid fa-file-lines me-2"></i>
                Documentos del Vehículo
            </h3>
            <p class="text-muted mb-0">
                <strong>{{ $vehiculo->placa }}</strong> — {{ $vehiculo->marca }} {{ $vehiculo->modelo }}
            </p>
        </div>
        <a href="{{ route('vehiculos.index') }}" class="btn btn-secondary px-3 py-2" style="border-radius:12px;">
            <i class="fa-solid fa-arrow-left me-1"></i> Volver
        </a>
    </div>

    {{-- ================= ALERTAS ================= --}}
    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <h6 class="alert-heading"><i class="fa-solid fa-circle-exclamation me-2"></i>Errores de validación:</h6>
        <ul class="mb-0">
            @foreach($errors->all() as $error)
            <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    {{-- ================= RESUMEN ================= --}}
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card shadow border-0 text-center">
                <div class="card-body">
                    <h2 class="mb-0 fw-bold text-success">{{ $vigentes }}</h2>
                    <small class="text-muted">Documentos Vigentes</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow border-0 text-center">
                <div class="card-body">
                    <h2 class="mb-0 fw-bold text-warning">{{ $porVencer }}</h2>
                    <small class="text-muted">Por Vencer (≤20 días)</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow border-0 text-center">
                <div class="card-body">
                    <h2 class="mb-0 fw-bold text-danger">{{ $vencidos }}</h2>
                    <small class="text-muted">Vencidos</small>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card shadow border-0 text-center">
                <div class="card-body">
                    <h2 class="mb-0 fw-bold" style="color:#5B8238;">{{ $documentosActivos->count() }}</h2>
                    <small class="text-muted">Total Activos</small>
                </div>
            </div>
        </div>
    </div>

    {{-- ================= DOCUMENTOS ACTIVOS ================= --}}
    <div class="card shadow-lg border-0 mb-4">
        <div class="card-header text-white d-flex justify-content-between align-items-center" style="background-color:#5B8238;">
            <h5 class="mb-0">
                <i class="fa-solid fa-file-circle-check me-2"></i>
                Documentos Activos
            </h5>
            @if(in_array(auth()->user()->rol, ['ADMIN', 'SST']))
            <button type="button" class="btn btn-sm btn-light text-success fw-semibold"
                data-bs-toggle="modal" data-bs-target="#modalAgregarDocumento">
                <i class="fa-solid fa-plus me-1"></i>Agregar documento
            </button>
            @endif
        </div>

        <div class="card-body p-4">
            @php
                $tieneTecnomecanica = $documentosActivos->where('tipo_documento', 'TECNOMECANICA')->isNotEmpty();
                $tieneSoat = $documentosActivos->where('tipo_documento', 'SOAT')->isNotEmpty();
                $requiereTecnoHist = $vehiculo->requiereTecnomecanica();
                $fechaPrimeraRevHist = $vehiculo->fechaPrimeraTecnomecanica();
                $esVehiculoNuevoHist = $vehiculo->fecha_matricula && !$requiereTecnoHist;
            @endphp

            <div class="row">
                @foreach($documentosActivos as $doc)
                {{-- SOAT --}}
                @if($doc->tipo_documento === 'SOAT')
                @include('vehiculos.documentos.partials.card-soat', [
                'doc' => $doc,
                'vehiculo' => $vehiculo
                ])
                @endif

                {{-- TECNOMECÁNICA --}}
                @if($doc->tipo_documento === 'TECNOMECANICA')
                @include('vehiculos.documentos.partials.card-tecnomecanica', [
                'doc' => $doc,
                'vehiculo' => $vehiculo
                ])
                @endif

                {{-- OTROS DOCUMENTOS --}}
                @if(!in_array($doc->tipo_documento, ['SOAT', 'TECNOMECANICA']))
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="card h-100 border-info" style="border-width: 2px;">
                        <div class="card-header bg-info text-white">
                            <h6 class="mb-0 fw-bold">
                                <i class="fa-solid fa-file-alt me-1"></i>
                                {{ str_replace('_', ' ', $doc->tipo_documento) }}
                            </h6>
                        </div>
                        <div class="card-body">
                            <p class="mb-2">
                                <strong>Número:</strong> {{ $doc->numero_documento }}
                            </p>
                            @if($doc->fecha_emision)
                            <p class="mb-2">
                                <strong>Emisión:</strong> {{ \Carbon\Carbon::parse($doc->fecha_emision)->format('d/m/Y') }}
                            </p>
                            @endif
                            @if($doc->entidad_emisora)
                            <p class="mb-0">
                                <strong>Entidad:</strong> {{ $doc->entidad_emisora }}
                            </p>
                            @endif
                        </div>
                        <div class="card-footer bg-light text-center">
                            <span class="badge bg-info">
                                <i class="fa-solid fa-info-circle me-1"></i> Documento Permanente
                            </span>

                            @if(auth()->user()->rol === 'ADMIN')
                            <form action="{{ route('vehiculos.documentos.destroy', ['vehiculo' => $vehiculo->id_vehiculo, 'documento' => $doc->id_doc_vehiculo]) }}"
                                method="POST" class="mt-2"
                                onsubmit="return confirm('¿Eliminar este documento ({{ $doc->tipo_documento }} N° {{ $doc->numero_documento }})? Esta acción no se puede deshacer.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                    <i class="fa-solid fa-trash me-1"></i>Eliminar documento
                                </button>
                            </form>
                            @endif

                            @if(!$doc->google_drive_file_id && in_array(auth()->user()->rol, ['ADMIN', 'SST']))
                            <form action="{{ route('vehiculos.documentos.adjuntar', [$vehiculo->id_vehiculo, $doc->id_doc_vehiculo]) }}"
                                method="POST" enctype="multipart/form-data" class="mt-2">
                                @csrf
                                <div class="input-group input-group-sm">
                                    <input type="file" name="archivo" class="form-control form-control-sm"
                                        accept=".pdf,.jpg,.jpeg,.png" required>
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                        <i class="fa-solid fa-paperclip"></i> Adjuntar
                                    </button>
                                </div>
                            </form>
                            @elseif($doc->google_drive_file_id)
                            <div class="mt-2">
                                <a href="{{ $doc->ruta_archivo }}" target="_blank" class="btn btn-sm btn-outline-success">
                                    <i class="fa-brands fa-google-drive me-1"></i> Ver en Drive
                                </a>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
                @endif
                @endforeach

                {{-- SOAT - Sin registro --}}
                @if(!$tieneSoat)
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="card h-100 border-warning" style="border-width: 2px;">
                        <div class="card-header bg-warning text-dark">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-bold">
                                    <i class="fa-solid fa-shield-halved me-1"></i> SOAT
                                </h6>
                                <span class="badge bg-dark text-warning">
                                    <i class="fa-solid fa-exclamation-triangle me-1"></i> SIN REGISTRO
                                </span>
                            </div>
                        </div>
                        <div class="card-body text-center">
                            <i class="fa-solid fa-shield-halved fa-3x text-warning mb-3" style="opacity: 0.6;"></i>
                            <h6 class="text-warning fw-bold mb-2">Sin SOAT Registrado</h6>
                            <p class="small text-muted mb-0">
                                El vehículo no tiene SOAT activo en el sistema.
                            </p>
                        </div>
                        <div class="card-footer bg-light text-center">
                            @if(in_array(auth()->user()->rol, ['ADMIN', 'SST']))
                            <button type="button"
                                class="btn btn-warning w-100 text-dark"
                                data-bs-toggle="modal"
                                data-bs-target="#modalAgregarSoat">
                                <i class="fa-solid fa-plus-circle me-1"></i> Agregar SOAT
                            </button>
                            @else
                            <span class="badge bg-warning text-dark py-2 px-3">
                                <i class="fa-solid fa-info-circle me-1"></i> Contacta al SST o Admin
                            </span>
                            @endif
                        </div>
                    </div>
                </div>
                @endif

                {{-- TECNOMECÁNICA - Vehículo Nuevo (Exención por tiempo) --}}
                @if(!$tieneTecnomecanica && $esVehiculoNuevoHist)
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="card h-100 border-success" style="border-width: 2px;">
                        <div class="card-header bg-success text-white">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-bold">
                                    <i class="fa-solid fa-car-side me-1"></i> Tecnomecánica
                                </h6>
                                <span class="badge bg-white text-success">
                                    <i class="fa-solid fa-shield-check me-1"></i> EXENTO
                                </span>
                            </div>
                        </div>
                        <div class="card-body text-center">
                            <i class="fa-solid fa-clock fa-3x text-success mb-3" style="opacity: 0.6;"></i>
                            <h6 class="text-success fw-bold mb-2">Vehículo "Nuevo"</h6>
                            <p class="small text-success mb-3">(Exención por tiempo)</p>

                            <div class="bg-light rounded p-3 mb-3">
                                <p class="mb-1 small text-muted">Primera revisión obligatoria:</p>
                                <h5 class="text-success mb-1">{{ $fechaPrimeraRevHist?->format('d/m/Y') }}</h5>
                                <p class="mb-0 small text-muted">
                                    ({{ $vehiculo->anos_primera_revision }} años desde matrícula)
                                </p>
                            </div>

                            <p class="small text-muted mb-0">
                                <i class="fa-solid fa-calendar me-1"></i>
                                Días restantes: <strong class="text-success">{{ now()->diffInDays($fechaPrimeraRevHist) }}</strong>
                            </p>
                        </div>
                        <div class="card-footer bg-light text-center">
                            <span class="badge bg-success py-2 px-3">
                                <i class="fa-solid fa-check-circle me-1"></i> No requiere revisión aún
                            </span>
                        </div>
                    </div>
                </div>
                @endif

                {{-- TECNOMECÁNICA - Requiere registro (ya pasó el tiempo de exención) --}}
                @if(!$tieneTecnomecanica && !$esVehiculoNuevoHist && $vehiculo->fecha_matricula)
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="card h-100 border-danger" style="border-width: 2px;">
                        <div class="card-header bg-danger text-white">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-bold">
                                    <i class="fa-solid fa-car-side me-1"></i> Tecnomecánica
                                </h6>
                                <span class="badge bg-white text-danger">
                                    <i class="fa-solid fa-exclamation-triangle me-1"></i> REQUERIDA
                                </span>
                            </div>
                        </div>
                        <div class="card-body text-center">
                            <i class="fa-solid fa-exclamation-circle fa-3x text-danger mb-3" style="opacity: 0.6;"></i>
                            <h6 class="text-danger fw-bold mb-2">Documento Requerido</h6>
                            <p class="small text-muted mb-3">
                                El vehículo ya superó los {{ $vehiculo->anos_primera_revision }} años desde su matrícula.
                            </p>
                            <p class="small text-danger mb-0">
                                <i class="fa-solid fa-calendar-xmark me-1"></i>
                                Debió presentar revisión desde: {{ $fechaPrimeraRevHist?->format('d/m/Y') }}
                            </p>
                        </div>
                        <div class="card-footer bg-light">
                            <button type="button"
                                class="btn btn-danger w-100"
                                data-bs-toggle="modal"
                                data-bs-target="#modalAgregarTecnomecanica">
                                <i class="fa-solid fa-plus-circle me-1"></i> Agregar Tecnomecánica
                            </button>
                        </div>
                    </div>
                </div>
                @endif

                {{-- TECNOMECÁNICA - Sin fecha de matrícula registrada --}}
                @if(!$tieneTecnomecanica && !$esVehiculoNuevoHist && !$vehiculo->fecha_matricula)
                <div class="col-md-6 col-lg-4 mb-3">
                    <div class="card h-100 border-secondary" style="border-width: 2px;">
                        <div class="card-header bg-secondary text-white">
                            <div class="d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-bold">
                                    <i class="fa-solid fa-car-side me-1"></i> Tecnomecánica
                                </h6>
                                <span class="badge bg-white text-secondary">
                                    <i class="fa-solid fa-question me-1"></i> PENDIENTE
                                </span>
                            </div>
                        </div>
                        <div class="card-body text-center">
                            <i class="fa-solid fa-calendar-days fa-3x text-secondary mb-3" style="opacity: 0.5;"></i>
                            <h6 class="text-secondary fw-bold mb-2">Fecha de Matrícula Requerida</h6>
                            <p class="small text-muted mb-0">
                                Registra la fecha de matrícula del vehículo para determinar si requiere Tecnomecánica.
                            </p>
                        </div>
                        <div class="card-footer bg-light text-center">
                            <a href="{{ route('vehiculos.edit', $vehiculo->id_vehiculo) }}" class="btn btn-secondary w-100">
                                <i class="fa-solid fa-pen-to-square me-1"></i> Editar Vehículo
                            </a>
                        </div>
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ================= MODALES DE RENOVACIÓN (SOLO VENCIDOS) ================= --}}
    @foreach($documentosActivos->whereIn('estado', ['VENCIDO', 'POR_VENCER']) as $doc)
    @if($doc->tipo_documento === 'SOAT')
    @include('vehiculos.documentos.partials.modal-renovar-soat', [
    'doc' => $doc,
    'vehiculo' => $vehiculo,
    'modalId' => 'modalRenovarSOAT_' . $doc->id_doc_vehiculo
    ])
    @endif

    @if($doc->tipo_documento === 'TECNOMECANICA')
    @include('vehiculos.documentos.partials.modal-renovar-tecnomecanica', [
    'doc' => $doc,
    'vehiculo' => $vehiculo,
    'modalId' => 'modalRenovarTecno_' . $doc->id_doc_vehiculo
    ])
    @endif
    @endforeach

    {{-- ================= MODAL AGREGAR TECNOMECÁNICA (Primera vez) ================= --}}
    @if(!$tieneTecnomecanica && $requiereTecnoHist)
    <div class="modal fade" id="modalAgregarTecnomecanica" tabindex="-1" aria-labelledby="modalAgregarTecnomecanicaLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title" id="modalAgregarTecnomecanicaLabel">
                        <i class="fa-solid fa-plus-circle me-2"></i>
                        Agregar Tecnomecánica
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form action="{{ route('vehiculos.documentos.store', $vehiculo->id_vehiculo) }}" method="POST">
                    @csrf
                    <input type="hidden" name="tipo_documento" value="TECNOMECANICA">
                    <input type="hidden" name="_from" value="historial">

                    <div class="modal-body">
                        <div class="alert alert-info mb-3">
                            <i class="fa-solid fa-info-circle me-1"></i>
                            <strong>{{ $vehiculo->placa }}</strong> - {{ $vehiculo->marca }} {{ $vehiculo->modelo }}
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Número de Certificado <span class="text-danger">*</span></label>
                            <input type="text" name="numero_documento" class="form-control" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Centro de Diagnóstico (CDA)</label>
                            <input type="text" name="entidad_emisora" class="form-control" placeholder="Ej: CDA Fontibón">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Fecha de Revisión <span class="text-danger">*</span></label>
                            <input type="date" name="fecha_emision" class="form-control" required max="{{ now()->toDateString() }}">
                            <small class="text-muted">La fecha de vencimiento se calcula automáticamente (+1 año)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Nota (Opcional)</label>
                            <textarea name="nota" class="form-control" rows="2" placeholder="Observaciones adicionales..."></textarea>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fa-solid fa-save me-1"></i> Guardar Tecnomecánica
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    {{-- ================= MODAL AGREGAR SOAT (Primera vez) ================= --}}
    @if(!$tieneSoat)
    <div class="modal fade" id="modalAgregarSoat" tabindex="-1" aria-labelledby="modalAgregarSoatLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header text-white" style="background-color:#5B8238;">
                    <h5 class="modal-title" id="modalAgregarSoatLabel">
                        <i class="fa-solid fa-shield-halved me-2"></i>
                        Agregar SOAT
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form action="{{ route('vehiculos.documentos.store', $vehiculo->id_vehiculo) }}" method="POST">
                    @csrf
                    <input type="hidden" name="tipo_documento" value="SOAT">
                    <input type="hidden" name="_from" value="historial">

                    <div class="modal-body">
                        <div class="alert alert-info mb-3">
                            <i class="fa-solid fa-info-circle me-1"></i>
                            <strong>{{ $vehiculo->placa }}</strong> - {{ $vehiculo->marca }} {{ $vehiculo->modelo }}
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Número de Póliza <span class="text-danger">*</span></label>
                            <input type="text" name="numero_documento" class="form-control text-uppercase" required placeholder="Ej: 123456789">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Aseguradora</label>
                            <input type="text" name="entidad_emisora" class="form-control text-uppercase" placeholder="Ej: SURA, Liberty, Mapfre">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Fecha de Vigencia <span class="text-danger">*</span></label>
                            <input type="date" name="fecha_emision" id="soat_fecha_emision_modal" class="form-control" required max="{{ now()->toDateString() }}">
                            <small class="text-muted">La fecha de vencimiento se calcula automáticamente (+1 año)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Nota (Opcional)</label>
                            <textarea name="nota" class="form-control" rows="2" placeholder="Observaciones adicionales..."></textarea>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn text-white" style="background-color:#5B8238;">
                            <i class="fa-solid fa-save me-1"></i> Guardar SOAT
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif

    {{-- ================= MODAL AGREGAR DOCUMENTO GENÉRICO (ADMIN/SST) ================= --}}
    @if(in_array(auth()->user()->rol, ['ADMIN', 'SST']))
    <div class="modal fade" id="modalAgregarDocumento" tabindex="-1" aria-labelledby="modalAgregarDocumentoLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header text-white" style="background-color:#5B8238;">
                    <h5 class="modal-title" id="modalAgregarDocumentoLabel">
                        <i class="fa-solid fa-plus-circle me-2"></i>Agregar documento
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <form action="{{ route('vehiculos.documentos.store', $vehiculo->id_vehiculo) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="_from" value="historial">
                    <div class="modal-body">
                        <div class="alert alert-info py-2 small mb-3">
                            <i class="fa-solid fa-info-circle me-1"></i>
                            <strong>{{ $vehiculo->placa }}</strong> — {{ $vehiculo->marca }} {{ $vehiculo->modelo }}
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Tipo de documento <span class="text-danger">*</span></label>
                            <select name="tipo_documento" class="form-select" required>
                                <option value="">-- Seleccione --</option>
                                @foreach(\App\Models\DocumentoVehiculo::TIPOS as $tipo)
                                <option value="{{ $tipo }}">{{ str_replace('_', ' ', $tipo) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Número de documento <span class="text-danger">*</span></label>
                            <input type="text" name="numero_documento" class="form-control text-uppercase" required placeholder="Número, póliza o código">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Entidad / Aseguradora / CDA</label>
                            <input type="text" name="entidad_emisora" class="form-control" placeholder="Opcional">
                        </div>

                        <div class="mb-3" id="campoFechaEmision">
                            <label class="form-label fw-semibold">Fecha de emisión / vigencia <span class="text-danger">*</span></label>
                            <input type="date" name="fecha_emision" class="form-control" max="{{ now()->toDateString() }}">
                            <small class="text-muted">La fecha de vencimiento se calcula automáticamente según el tipo.</small>
                        </div>

                        <div class="mb-3" id="campoFechaMatricula" style="display:none;">
                            <label class="form-label fw-semibold">Fecha de matrícula del vehículo <span class="text-danger">*</span></label>
                            @if($vehiculo->fecha_matricula)
                            <input type="date" name="fecha_matricula" class="form-control"
                                value="{{ $vehiculo->fecha_matricula }}" readonly>
                            <small class="text-muted">Tomada del registro del vehículo.</small>
                            @else
                            <input type="date" name="fecha_matricula" class="form-control" max="{{ now()->toDateString() }}">
                            <small class="text-muted">Ingrese la fecha de matrícula del vehículo.</small>
                            @endif
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Nota (Opcional)</label>
                            <textarea name="nota" class="form-control" rows="2" placeholder="Observaciones adicionales..."></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Archivo adjunto (Opcional)</label>
                            <input type="file" name="archivo" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                            <small class="text-muted">PDF, JPG o PNG — máx. 10 MB. Se sube a Google Drive.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn text-white" style="background-color:#5B8238;">
                            <i class="fa-solid fa-save me-1"></i>Guardar documento
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
    (function () {
        const tipoSelect = document.querySelector('#modalAgregarDocumento [name="tipo_documento"]');
        const campoEmision = document.getElementById('campoFechaEmision');
        const campoMatricula = document.getElementById('campoFechaMatricula');
        const inputEmision = campoEmision.querySelector('input');

        const tiposConVencimiento = ['SOAT', 'TECNOMECANICA', 'POLIZA'];

        tipoSelect.addEventListener('change', function () {
            const tipo = this.value;
            const esTarjeta = tipo === 'TARJETA PROPIEDAD';
            const requiereEmision = tiposConVencimiento.includes(tipo);

            campoMatricula.style.display = esTarjeta ? '' : 'none';
            inputEmision.required = requiereEmision || (!esTarjeta && tipo !== '');
        });
    })();
    </script>
    @endif

    {{-- ================= HISTÓRICO (COLAPSABLE) ================= --}}
    @if($documentosHistoricos->isNotEmpty())
    <div class="card shadow-lg border-0">
        <div class="card-header bg-secondary text-white">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fa-solid fa-box-archive me-2"></i>
                    Documentos Históricos ({{ $documentosHistoricos->count() }} versiones reemplazadas)
                </h5>
                <button class="btn btn-sm btn-outline-light"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#collapseHistorico">
                    <i class="fa-solid fa-chevron-down"></i> Ver/Ocultar
                </button>
            </div>
        </div>
        <div class="collapse" id="collapseHistorico">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead class="table-light">
                            <tr>
                                <th>Tipo</th>
                                <th>Versión</th>
                                <th>Número</th>
                                <th>Emisión</th>
                                <th>Vencimiento</th>
                                <th>Estado</th>
                                <th>Reemplazado</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($documentosHistoricos->sortByDesc('created_at') as $h)
                            <tr>
                                <td>{{ str_replace('_', ' ', $h->tipo_documento) }}</td>
                                <td><span class="badge bg-secondary">v{{ $h->version }}</span></td>
                                <td>{{ $h->numero_documento }}</td>
                                <td>{{ $h->fecha_emision ? \Carbon\Carbon::parse($h->fecha_emision)->format('d/m/Y') : 'N/A' }}</td>
                                <td>
                                    @if($h->fecha_vencimiento)
                                    {{ \Carbon\Carbon::parse($h->fecha_vencimiento)->format('d/m/Y') }}
                                    @else
                                    <span class="text-muted">N/A</span>
                                    @endif
                                </td>
                                <td><span class="badge bg-secondary">{{ $h->estado }}</span></td>
                                <td>{{ \Carbon\Carbon::parse($h->updated_at)->format('d/m/Y') }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- FOOTER --}}
    <footer class="text-center mt-5 mb-3 text-muted small">
        © 2025 Club Campestre Altos del Chicalá. Todos los derechos reservados.
    </footer>

</div>

{{-- ESTILOS --}}
<style>
    .card {
        transition: transform 0.2s ease-in-out, box-shadow 0.2s ease-in-out;
    }

    .card:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 12px rgba(0, 0, 0, 0.15) !important;
    }
</style>


@endsection