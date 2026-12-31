<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientStatementController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvidenceTemplateController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentReceptionController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ServiceOrderController;
use App\Http\Controllers\ServiceOrderBreakdownController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TicketController; // Importar el controlador
use App\Http\Controllers\TaskTemplateController; // IMPORTANTE: Agregado
use App\Http\Controllers\UserController;
use App\Http\Controllers\PortalClientesController;
use App\Http\Controllers\PortalPaymentController;
use App\Http\Controllers\WarehouseReconciliationController; // <-- NUEVO CONTROLADOR ALMACÉN
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Illuminate\Support\Facades\Artisan;
use App\Http\Controllers\SystemTypeController;
use App\Http\Controllers\SystemTypeProductController;
use App\Http\Controllers\TechnicalVisitController;
use App\Http\Controllers\ServiceDocumentationController;
use App\Http\Controllers\ProcessFlowController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AttendanceLocationController;
use App\Http\Controllers\AppUpdateController;

// Ruta Raíz: Muestra el estado de carga (animación)
Route::get('/', function () {
    return Inertia::render('Loading');
});

// Token CSRF fresco para peticiones axios (se usa si la sesión/token expiró).
Route::get('/csrf-token', function () {
    return response()
        ->json(['token' => csrf_token()])
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
})->name('csrf.token');

Route::get('/inicio', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

// Anexo 2 público: plantilla en blanco para imprimir/guardar, sin autenticación
// y sin relación con órdenes de servicio.
Route::get('/anexo2-publico', function () {
    return Inertia::render('Anexo2Publico');
})->name('anexo2.publico');

// ---------------------------- RECURSOS HUMANOS: ASISTENCIAS Y CONTROL DE JORNADA --------------------------------
Route::middleware('auth')->prefix('recursos-humanos')->group(function () {
    // La propia jornada requiere attendance.clock; gestionar a terceros requiere attendance.manage.
    Route::get('/asistencias', [AttendanceController::class, 'index'])
        ->middleware('permission:attendance.clock|attendance.manage|attendance.index')
        ->name('attendance.index');

    Route::post('/asistencias/entrada', [AttendanceController::class, 'checkIn'])
        ->middleware('permission:attendance.clock|attendance.manage')
        ->name('attendance.check-in');

    Route::post('/asistencias/salida', [AttendanceController::class, 'checkOut'])
        ->middleware('permission:attendance.clock|attendance.manage')
        ->name('attendance.check-out');

    Route::post('/asistencias/break/inicio', [AttendanceController::class, 'breakStart'])
        ->middleware('permission:attendance.clock|attendance.manage')
        ->name('attendance.break-start');

    Route::post('/asistencias/break/fin', [AttendanceController::class, 'breakEnd'])
        ->middleware('permission:attendance.clock|attendance.manage')
        ->name('attendance.break-end');

    Route::get('/asistencias/exportar/excel', [AttendanceController::class, 'exportExcel'])
        ->middleware('permission:attendance.export')
        ->name('attendance.export.excel');

    Route::get('/asistencias/exportar/pdf', [AttendanceController::class, 'exportPdf'])
        ->middleware('permission:attendance.export')
        ->name('attendance.export.pdf');

    Route::get('/asistencias/{attendance}/evidencia/{type}', [AttendanceController::class, 'evidence'])
        ->name('attendance.evidence');
});

// ---------------------------- ACTUALIZACIONES DEL SISTEMA --------------------------------
Route::middleware('auth')->prefix('actualizaciones')->group(function () {
    Route::get('/', [AppUpdateController::class, 'index'])
        ->middleware('permission:updates.index')
        ->name('updates.index');

    Route::post('/', [AppUpdateController::class, 'store'])
        ->middleware('permission:updates.create')
        ->name('updates.store');

    Route::post('/{appUpdate}', [AppUpdateController::class, 'update'])
        ->middleware('permission:updates.edit')
        ->name('updates.update');

    Route::delete('/{appUpdate}', [AppUpdateController::class, 'destroy'])
        ->middleware('permission:updates.delete')
        ->name('updates.destroy');

    Route::post('/{appUpdate}/visto', [AppUpdateController::class, 'markAsViewed'])
        ->middleware('permission:updates.index')
        ->name('updates.mark-viewed');
});

// ---------------------------- CONFIGURACIONES GENERALES --------------------------------
Route::middleware(['auth', 'permission:settings.general'])->prefix('configuraciones')->group(function () {
    Route::get('/generales', [App\Http\Controllers\SettingController::class, 'generalIndex'])
        ->name('settings.general.index');
    Route::put('/generales', [App\Http\Controllers\SettingController::class, 'generalUpdate'])
        ->name('settings.general.update');
});

// ---------------------------- CONFIGURACIONES: UBICACIONES DE ASISTENCIAS --------------------------------
Route::middleware(['auth', 'permission:attendance.manage_locations'])
    ->prefix('configuraciones/ubicaciones-asistencias')
    ->group(function () {
        Route::post('/', [AttendanceLocationController::class, 'store'])->name('attendance-locations.store');
        Route::put('/{attendanceLocation}', [AttendanceLocationController::class, 'update'])->name('attendance-locations.update');
        Route::delete('/{attendanceLocation}', [AttendanceLocationController::class, 'destroy'])->name('attendance-locations.destroy');
    });

// ---------------------------- RUTA PARA CAMBIAR SUCURSAL DESDE APPLAYOUT (BRANCH CONTEXT) --------------------------------
Route::post('/branch/switch', [App\Http\Controllers\BranchContextController::class, 'switch'])->name('branch.switch')->middleware('auth');


// --- RUTA PÚBLICA PARA SOLICITAR RESTABLECIMIENTO (NOTIFICACIÓN) ---
Route::post('/solicitar-restablecimiento', [NotificationController::class, 'requestPasswordReset'])
    ->name('password.request.notification');

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    // Rutas de Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/tareas', [DashboardController::class, 'dayTasks'])->name('dashboard.dayTasks');

    // --- RUTAS DE NOTIFICACIONES (PARA EL DROPDOWN) ---
    Route::patch('/notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
    Route::post('/notifications/destroy-selected', [NotificationController::class, 'destroySelected'])->name('notifications.destroy-selected');

    // ---------------------------- NUEVO: RUTAS DE CONFIGURACIÓN / ROLES ----------------------------
    // Se recomienda proteger esto con un middleware tipo 'role:admin' o similar
    Route::resource('roles', RoleController::class)->except(['show', 'create', 'edit']);
    
    // Rutas extra para CRUD de permisos (Solo Developer ID 1 validado en controlador)
    Route::post('/permissions', [RoleController::class, 'storePermission'])->name('permissions.store');
    Route::put('/permissions/{permission}', [RoleController::class, 'updatePermission'])->name('permissions.update');
    Route::delete('/permissions/{permission}', [RoleController::class, 'destroyPermission'])->name('permissions.destroy');

    // ---------------------------- // RUTAS DE GESTIÓN DE PLANTILLAS DE TAREAS Y EVIDENCIAS ----------------------------
    Route::resource('task-templates', TaskTemplateController::class)->except(['create', 'show', 'edit']);
    Route::resource('evidence-templates', EvidenceTemplateController::class)->only(['store', 'update', 'destroy']);
    Route::post('/evidence-templates/reorder', [EvidenceTemplateController::class, 'reorder'])->name('evidence-templates.reorder');
    Route::post('/task-templates/reorder', [TaskTemplateController::class, 'reorder'])->name('task-templates.reorder');

    // Diagrama del proceso operativo (solo administradores, validado en el controlador)
    Route::get('/diagrama-procesos', [ProcessFlowController::class, 'index'])->name('process-flow.index');


    // Gestión de Tipos de Sistema
    Route::post('/system-types', [SystemTypeController::class, 'store'])->name('system-types.store');
    Route::put('/system-types/{systemType}', [SystemTypeController::class, 'update'])->name('system-types.update');
    Route::delete('/system-types/{systemType}', [SystemTypeController::class, 'destroy'])->name('system-types.destroy');
    Route::post('/system-type-products', [SystemTypeProductController::class, 'store'])->name('system-type-products.store');
    Route::delete('/system-type-products/{system_type}/{product}', [SystemTypeProductController::class, 'destroy'])->name('system-type-products.destroy');
    Route::put('/system-type-products/{system_type}/{product}', [SystemTypeProductController::class, 'update'])->name('system-type-products.update');
    Route::post('/system-types/{system_type}/products/reorder', [SystemTypeProductController::class, 'reorder'])->name('system-type-products.reorder');

    // NUEVO: Ruta segura para ejecutar la sincronización manualmente una sola vez desde el navegador
    Route::get('/ejecutar-sincronizacion', function (\Illuminate\Http\Request $request) {
        app(ServiceOrderController::class)->syncEvidences($request);
        return response('¡Sincronización de evidencias completada con éxito! Ya puedes cerrar esta pestaña y volver a tu sistema.', 200)
               ->header('Content-Type', 'text/plain; charset=utf-8');
    });
});


// ---------------------------- Rutas de productos --------------------------------
Route::get('/products/search', [ProductController::class, 'search'])->name('products.search');
Route::get('/products/organize-data', [ProductController::class, 'organizeData'])
    ->name('products.organize_data')->middleware('auth');
Route::post('/products/organize-assign', [ProductController::class, 'organizeAssign'])
    ->name('products.organize_assign')->middleware('auth');
Route::post('/products/{product}/adjust-stock', [ProductController::class, 'adjustStock'])->name('products.adjust_stock');
Route::get('/products/{product}/history', [ProductController::class, 'getHistory'])->name('products.history');
Route::patch('/products/{product}/subcategory', [ProductController::class, 'updateSubcategory'])
    ->name('products.update_subcategory')->middleware('auth');
Route::post('/productos/{product}/restore', [ProductController::class, 'restore'])
    ->name('products.restore')->middleware('auth')->withTrashed();
Route::delete('/productos/{product}/force', [ProductController::class, 'forceDestroy'])
    ->name('products.force_destroy')->middleware('auth')->withTrashed();
Route::resource('productos', ProductController::class)->names('products')
    ->parameters(['productos' => 'product'])->middleware('auth');
// ... dentro de tu middleware de autenticación:
Route::get('/products/search', [ProductController::class, 'search'])->name('products.search');


// ---------------------------------- RUTAS DE ÓRDENES DE SERVICIO ----------------------------------
Route::patch('ordenes-servicio/{serviceOrder}/status', [ServiceOrderController::class, 'updateStatus'])->name('service-orders.update-status');
// Archivos Generales
Route::post('ordenes-servicio/{serviceOrder}/media', [ServiceOrderController::class, 'uploadMedia'])->name('service-orders.upload-media');
// Evidencias Específicas Requeridas
Route::post('/service-order-evidences/{evidence}/media', [ServiceOrderController::class, 'uploadEvidenceMedia'])->name('service-orders.evidences.upload');

// Regresamos a POST la original por si en un futuro decides colocar un botón en el sistema para dispararla
Route::post('/ordenes-servicio/sync-evidences', [ServiceOrderController::class, 'syncEvidences'])->name('service-orders.sync-evidences')->middleware('auth');

// API: Proyección de pagos y recordatorios
Route::get('/api/service-orders/{serviceOrder}/payment-projection', [ServiceOrderController::class, 'paymentProjection'])
    ->name('api.service-orders.payment-projection')
    ->middleware('auth');
Route::post('/api/service-orders/{serviceOrder}/send-reminder', [ServiceOrderController::class, 'sendPaymentReminder'])
    ->name('api.service-orders.send-reminder')
    ->middleware('auth');
// Actualizar método de pago de una orden
Route::patch('/api/service-orders/{serviceOrder}/payment-method', [ServiceOrderController::class, 'updatePaymentMethod'])
    ->name('api.service-orders.update-payment-method')
    ->middleware('auth');
// Actualizar precio de mantenimiento por módulo
Route::patch('/api/service-orders/{serviceOrder}/maintenance-price', [ServiceOrderController::class, 'updateMaintenancePrice'])
    ->name('api.service-orders.update-maintenance-price')
    ->middleware('auth');
// Actualizar notas operativas de la orden
Route::patch('/api/service-orders/{serviceOrder}/notes', [ServiceOrderController::class, 'updateNotes'])
    ->name('api.service-orders.update-notes')
    ->middleware('auth');
// Actualizar cantidades de equipos instalados (microinversores y paneles)
Route::patch('/api/service-orders/{serviceOrder}/equipment', [ServiceOrderController::class, 'updateEquipment'])
    ->name('api.service-orders.update-equipment')
    ->middleware('auth');
// Actualizar coordenadas (latitud/longitud) de la instalación
Route::patch('/api/service-orders/{serviceOrder}/coordinates', [ServiceOrderController::class, 'updateCoordinates'])
    ->name('api.service-orders.update-coordinates')
    ->middleware('auth');
// API: Guardar números de serie de los paneles instalados
Route::patch('/api/service-orders/{serviceOrder}/panel-serials', [ServiceOrderController::class, 'updatePanelSerials'])
    ->name('api.service-orders.update-panel-serials')
    ->middleware('auth');
// API: Guardar credenciales del sistema de monitoreo
Route::patch('/api/service-orders/{serviceOrder}/monitoring-credentials', [ServiceOrderController::class, 'updateMonitoringCredentials'])
    ->name('api.service-orders.update-monitoring-credentials')
    ->middleware('auth');
// API: Guardar datos editables del diagrama unifilar (series de paneles y microinversores)
Route::patch('/api/service-orders/{serviceOrder}/diagram-data', [ServiceOrderController::class, 'updateDiagramData'])
    ->name('api.service-orders.update-diagram')
    ->middleware('auth');
// API: Obtener cuotas proyectadas desde la BD
Route::get('/api/service-orders/{serviceOrder}/installments', [ServiceOrderController::class, 'getInstallments'])
    ->name('api.service-orders.installments')
    ->middleware('auth');
// API: Crear cuota manual (solo Personalizado)
Route::post('/api/service-orders/{serviceOrder}/installments', [ServiceOrderController::class, 'storeInstallment'])
    ->name('api.service-orders.store-installment')
    ->middleware('auth');
// API: Actualizar una cuota individual (fecha, monto)
Route::patch('/api/installments/{installment}', [ServiceOrderController::class, 'updateInstallment'])
    ->name('api.installments.update')
    ->middleware('auth');
// API: Eliminar una cuota proyectada (solo Personalizado y sin pago)
Route::delete('/api/installments/{installment}', [ServiceOrderController::class, 'destroyInstallment'])
    ->name('api.installments.destroy')
    ->middleware('auth');
// API: Pagar una cuota específica
Route::post('/api/installments/{installment}/pay', [ServiceOrderController::class, 'payInstallment'])
    ->name('api.installments.pay')
    ->middleware('auth');
// API: Liquidar todas las cuotas pendientes de una orden
Route::post('/api/service-orders/{serviceOrder}/liquidate', [ServiceOrderController::class, 'liquidateOrder'])
    ->name('api.service-orders.liquidate')
    ->middleware('auth');
// API: Reporte de cartera de deuda
Route::get('/api/clients/debt-report', [ClientController::class, 'apiDebtReport'])
    ->name('api.clients.debt-report')
    ->middleware('auth');

Route::resource('ordenes-servicio', ServiceOrderController::class)->names('service-orders')->parameters(['ordenes-servicio' => 'serviceOrder'])->middleware('auth');
Route::post('/service-orders/{serviceOrder}/items', [ServiceOrderController::class, 'addItems'])->name('service-orders.add-items'); 
Route::patch('/service-orders/items/{item}/quantity', [ServiceOrderController::class, 'updateItemQuantity'])->name('service-orders.update-item-quantity')->middleware('auth');
Route::delete('/service-orders/items/{item}', [ServiceOrderController::class, 'removeItem'])->name('service-orders.remove-item');

Route::post('service-orders/{serviceOrder}/confirm-installation', [ServiceOrderController::class, 'confirmInstallation'])
    ->name('service-orders.confirm-installation')
    ->middleware('auth');

// ---------------------------- Despiece de materiales y conformidad del cliente ----------------------------
Route::middleware('auth')->group(function () {
    Route::put('service-orders/{serviceOrder}/breakdown', [ServiceOrderBreakdownController::class, 'saveItems'])
        ->name('service-orders.breakdown.save');
    Route::post('service-orders/{serviceOrder}/breakdown/submit', [ServiceOrderBreakdownController::class, 'submit'])
        ->name('service-orders.breakdown.submit');
    Route::post('service-orders/{serviceOrder}/breakdown/confirm', [ServiceOrderBreakdownController::class, 'confirm'])
        ->name('service-orders.breakdown.confirm');
    Route::post('service-orders/{serviceOrder}/breakdown/correct', [ServiceOrderBreakdownController::class, 'correct'])
        ->name('service-orders.breakdown.correct');
    Route::post('service-orders/{serviceOrder}/breakdown/client-sign', [ServiceOrderBreakdownController::class, 'signClient'])
        ->name('service-orders.breakdown.client-sign');
    Route::post('service-orders/{serviceOrder}/breakdown/internal-sign', [ServiceOrderBreakdownController::class, 'signInternal'])
        ->name('service-orders.breakdown.internal-sign');
    Route::get('service-orders/{serviceOrder}/breakdown/client-format', [ServiceOrderBreakdownController::class, 'clientFormat'])
        ->name('service-orders.breakdown.client-format');
    Route::get('service-orders/{serviceOrder}/breakdown/client-pdf', [ServiceOrderBreakdownController::class, 'clientFormatPdf'])
        ->name('service-orders.breakdown.client-pdf');
    Route::get('despieces-pendientes', [ServiceOrderBreakdownController::class, 'pending'])
        ->name('service-orders.breakdowns.pending');
});

// Formato de conformidad público (enlace con token, sin inicio de sesión).
Route::post('formato-conformidad/{serviceOrder}/{token}/firmar', [ServiceOrderBreakdownController::class, 'publicSignClient'])
    ->name('public.service-orders.breakdown.client-sign');
Route::get('formato-conformidad/{serviceOrder}/{token}/pdf', [ServiceOrderBreakdownController::class, 'publicClientFormatPdf'])
    ->name('public.service-orders.breakdown.client-pdf');
Route::get('formato-conformidad/{serviceOrder}/{token}', [ServiceOrderBreakdownController::class, 'publicClientFormat'])
    ->name('public.service-orders.breakdown.client-format');

// --- RUTAS DE ACONDICIONAMIENTO PREVIO (CONDITIONINGS) ---
Route::post('service-orders/{serviceOrder}/conditionings', [ServiceOrderController::class, 'storeConditioning'])
    ->name('service-orders.conditionings.store')
    ->middleware('auth');
Route::patch('service-orders/conditionings/{conditioning}', [ServiceOrderController::class, 'updateConditioning'])
    ->name('service-orders.conditionings.update')
    ->middleware('auth');
Route::delete('service-orders/conditionings/{conditioning}', [ServiceOrderController::class, 'destroyConditioning'])
    ->name('service-orders.conditionings.destroy')
    ->middleware('auth');
Route::post('service-orders/conditionings/{conditioning}/media', [ServiceOrderController::class, 'uploadConditioningMedia'])
    ->name('service-orders.conditionings.media.upload')
    ->middleware('auth');
Route::delete('service-orders/conditionings/{conditioning}/media/{media}', [ServiceOrderController::class, 'deleteConditioningMedia'])
    ->name('service-orders.conditionings.media.delete')
    ->middleware('auth');


// ---------------------------- DOCUMENTACIÓN DE SERVICIO (configuración + generación) ----------------------------
// Configuración de pasos/documentos (sidenav > Configuraciones)
Route::get('/documentacion-servicio', [ServiceDocumentationController::class, 'index'])
    ->name('service-documentation.index')->middleware('auth');
Route::post('/documentacion-servicio', [ServiceDocumentationController::class, 'store'])
    ->name('service-documentation.store')->middleware('auth');
Route::put('/documentacion-servicio/{step}', [ServiceDocumentationController::class, 'update'])
    ->name('service-documentation.update')->middleware('auth');
Route::delete('/documentacion-servicio/{step}', [ServiceDocumentationController::class, 'destroy'])
    ->name('service-documentation.destroy')->middleware('auth');
Route::post('/documentacion-servicio/reorder', [ServiceDocumentationController::class, 'reorder'])
    ->name('service-documentation.reorder')->middleware('auth');
Route::post('/documentacion-servicio/defaults', [ServiceDocumentationController::class, 'defaults'])
    ->name('service-documentation.defaults')->middleware('auth');

// Asistente y generación desde la orden de servicio
Route::get('/ordenes-servicio/{serviceOrder}/documentacion/wizard', [ServiceDocumentationController::class, 'wizard'])
    ->name('service-orders.documentation.wizard')->middleware('auth');
Route::post('/ordenes-servicio/{serviceOrder}/documentacion/upload', [ServiceDocumentationController::class, 'upload'])
    ->name('service-orders.documentation.upload')->middleware('auth');
Route::post('/ordenes-servicio/{serviceOrder}/documentacion/link', [ServiceDocumentationController::class, 'link'])
    ->name('service-orders.documentation.link')->middleware('auth');
Route::delete('/ordenes-servicio/{serviceOrder}/documentacion/attachments/{attachment}', [ServiceDocumentationController::class, 'removeAttachment'])
    ->name('service-orders.documentation.attachment.destroy')->middleware('auth');
Route::get('/ordenes-servicio/{serviceOrder}/documentacion/imprimir', [ServiceDocumentationController::class, 'printDocumentation'])
    ->name('service-orders.documentation.print')->middleware('auth');

// Diagrama unifilar (se abre en pestaña nueva) y su vinculación a la orden como PDF
Route::get('/ordenes-servicio/{serviceOrder}/diagrama-unifilar', [ServiceOrderController::class, 'unifilarDiagram'])
    ->name('service-orders.diagram-unifilar')->middleware('auth');
Route::post('/ordenes-servicio/{serviceOrder}/diagrama-unifilar/vincular', [ServiceOrderController::class, 'linkUnifilarDiagram'])
    ->name('service-orders.diagram-unifilar.link')->middleware('auth');

// Solicitud Arco CFE (carta editable, pestaña nueva) y su vinculación a la orden como PDF
Route::get('/ordenes-servicio/{serviceOrder}/solicitud-arco-cfe', [ServiceOrderController::class, 'solicitudArcoCfe'])
    ->name('service-orders.solicitud-arco-cfe')->middleware('auth');
Route::post('/ordenes-servicio/{serviceOrder}/solicitud-arco-cfe/vincular', [ServiceOrderController::class, 'linkSolicitudArcoCfe'])
    ->name('service-orders.solicitud-arco-cfe.link')->middleware('auth');

// Carta Poder (carta editable + hojas de INE, pestaña nueva) y su vinculación como PDF
Route::get('/ordenes-servicio/{serviceOrder}/carta-poder', [ServiceOrderController::class, 'cartaPoder'])
    ->name('service-orders.carta-poder')->middleware('auth');
Route::post('/ordenes-servicio/{serviceOrder}/carta-poder/vincular', [ServiceOrderController::class, 'linkCartaPoder'])
    ->name('service-orders.carta-poder.link')->middleware('auth');

// Cambio de Nombre (solicitud de contrato por cambio de titular, pestaña nueva) y su vinculación como PDF
Route::get('/ordenes-servicio/{serviceOrder}/cambio-de-nombre', [ServiceOrderController::class, 'cambioDeNombre'])
    ->name('service-orders.cambio-de-nombre')->middleware('auth');
Route::post('/ordenes-servicio/{serviceOrder}/cambio-de-nombre/vincular', [ServiceOrderController::class, 'linkCambioDeNombre'])
    ->name('service-orders.cambio-de-nombre.link')->middleware('auth');

// Anexo 2 (solicitud de interconexión, pestaña nueva) y su vinculación como PDF
Route::get('/ordenes-servicio/{serviceOrder}/anexo-2', [ServiceOrderController::class, 'anexo2'])
    ->name('service-orders.anexo2')->middleware('auth');
Route::post('/ordenes-servicio/{serviceOrder}/anexo-2/vincular', [ServiceOrderController::class, 'linkAnexo2'])
    ->name('service-orders.anexo2.link')->middleware('auth');

// Worker de pdf.js servido por Laravel en desarrollo (mismo origen que la página,
// el navegador bloquea workers cross-origin desde el dev server de Vite).
// En producción se usa el asset emitido por Vite en public/build.
if (app()->environment('local')) {
    Route::get('/pdf-worker.mjs', function () {
        $path = base_path('node_modules/pdfjs-dist/build/pdf.worker.min.mjs');
        abort_unless(is_file($path), 404);
        return response(file_get_contents($path), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
        ]);
    })->name('pdf.worker');
}


// ---------------------------------- RUTAS DE VISITAS TECNICAS ----------------------------------
Route::resource('visitas-tecnicas', TechnicalVisitController::class)->names('technical-visits')->parameters(['visitas-tecnicas' => 'technicalVisit'])->middleware('auth');
// Acciones rápidas desde el índice (Reprogramar / Rechazar / Aceptar / Terminar)
Route::patch('/visitas-tecnicas/{technicalVisit}/quick-update', [TechnicalVisitController::class, 'quickUpdate'])->name('technical-visits.quick-update')->middleware('auth');
// Actualizar notas internas desde el Show
Route::patch('/visitas-tecnicas/{technicalVisit}/update-notes', [TechnicalVisitController::class, 'updateNotes'])->name('technical-visits.update-notes')->middleware('auth');
// Actualizar voltaje desde el Show
Route::patch('/visitas-tecnicas/{technicalVisit}/update-voltage', [TechnicalVisitController::class, 'updateVoltage'])->name('technical-visits.update-voltage')->middleware('auth');
// Subir evidencias del checklist
Route::post('/visitas-tecnicas/{technicalVisit}/upload-evidence', [TechnicalVisitController::class, 'uploadEvidence'])->name('technical-visits.upload-evidence')->middleware('auth');
// Subir archivos adicionales
Route::post('/visitas-tecnicas/{technicalVisit}/upload-additional', [TechnicalVisitController::class, 'uploadAdditionalEvidence'])->name('technical-visits.upload-additional')->middleware('auth');
// Actualizar sistema de interés inline
Route::patch('/visitas-tecnicas/{technicalVisit}/update-system-type', [TechnicalVisitController::class, 'updateSystemType'])->name('technical-visits.update-system-type')->middleware('auth');
// Convertir prospecto de visita a cliente + crear orden de servicio
Route::post('/visitas-tecnicas/{technicalVisit}/convert-to-client', [TechnicalVisitController::class, 'convertToClient'])->name('technical-visits.convert-to-client')->middleware('auth');
// Crear orden de servicio desde visita técnica
Route::post('/visitas-tecnicas/{technicalVisit}/create-service-order', [TechnicalVisitController::class, 'createServiceOrder'])->name('technical-visits.create-service-order')->middleware('auth');


// ---------------------------------- RUTAS DE CONTACTOS (CRUD) ----------------------------------
Route::post('/contactos', [ContactController::class, 'store'])->name('contacts.store')->middleware('auth');
Route::patch('/contactos/{contact}', [ContactController::class, 'update'])->name('contacts.update')->middleware('auth');
Route::delete('/contactos/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy')->middleware('auth');


// ---------------------------- RUTAS DE ALMACÉN E INVENTARIO --------------------------------
Route::middleware('auth')->group(function () {
    Route::get('/almacen/conciliaciones', [WarehouseReconciliationController::class, 'index'])->name('warehouse.reconciliations.index');
    Route::post('/almacen/conciliaciones/{serviceOrder}/approve', [WarehouseReconciliationController::class, 'approve'])->name('warehouse.reconciliations.approve');
});

// ---------------------------- PORTAL DE CLIENTES: HUB Y VALIDACIÓN DE ABONOS --------------------------
Route::middleware(['auth', 'permission:validar_abonos'])->group(function () {
    // Hub del portal: tarjetas de módulos (por ahora solo Pagos)
    Route::get('/portal-clientes', [PortalClientesController::class, 'index'])->name('portal-clientes.index');

    Route::get('/portal-abonos', [PortalPaymentController::class, 'index'])->name('portal-abonos.index');
    Route::post('/portal-abonos/{portalPayment}/aprobar', [PortalPaymentController::class, 'approve'])->name('portal-abonos.approve');
    Route::post('/portal-abonos/{portalPayment}/rechazar', [PortalPaymentController::class, 'reject'])->name('portal-abonos.reject');
});


// ---------------------------- Rutas de Tickets (Soporte) --------------------------------
// Ruta para AGREGAR RESPUESTA/COMENTARIO (Reply)
Route::post('/tickets/{ticket}/reply', [TicketController::class, 'reply'])->name('tickets.reply');
// Ruta para actualización rápida de estatus
Route::patch('/tickets/{ticket}/status', [TicketController::class, 'updateStatus'])->name('tickets.update-status');
// Resource principal
Route::resource('tickets', TicketController::class)->names('tickets')
    ->parameters(['tickets' => 'ticket'])->middleware('auth');


// ---------------------------- Rutas de Tareas (PMS) --------------------------------
Route::resource('tareas', TaskController::class)
    ->only(['index', 'store', 'update', 'destroy']) // <-- Agregamos 'index' aquí
    ->parameters(['tareas' => 'task'])
    ->names('tasks')
    ->middleware('auth');


// Ruta para Comentarios Generales
Route::post('/comments', [CommentController::class, 'store'])->name('comments.store')->middleware('auth');


// ---------------------------- Rutas de ordenes de compras --------------------------------
Route::resource('ordenes-compra', PurchaseOrderController::class)->names('purchases')
    ->parameters(['ordenes-compra' => 'purchaseOrder'])->middleware('auth');
// Ruta adicional para cambio rápido de status (ej. recibir o cancelar desde el index)
Route::patch('/ordenes-compras/{purchaseOrder}/status', [PurchaseOrderController::class, 'changeStatus'])->name('purchases.status')->middleware('auth');
Route::get('/purchases/{purchaseOrder}/print', [PurchaseOrderController::class, 'printOrder'])->name('purchases.print');


// ---------------------------- Rutas de proveedores --------------------------------
Route::resource('proveedores', SupplierController::class)->names('suppliers')
    ->parameters(['proveedores' => 'supplier'])->middleware('auth');
    // --- RUTA PARA CARGA ASÍNCRONA DE PRODUCTOS EN SHOW ---
Route::get('/proveedores/{supplier}/fetch-available', [SupplierController::class, 'fetchAvailableProducts'])
    ->name('suppliers.products.fetch');
// Rutas Específicas para la asignación de productos (UI Show)
Route::post('/proveedores/{supplier}/products', [SupplierController::class, 'assignProduct'])->name('suppliers.products.assign');
Route::delete('/proveedores/{supplier}/products/{product}', [SupplierController::class, 'detachProduct'])->name('suppliers.products.detach');
Route::get('/suppliers/{supplier}/assigned-products', [PurchaseOrderController::class, 'getSupplierProducts'])->name('suppliers.products.assigned');
// Ruta para recuperar los productos asignados al proveedor en la creación de orden de compra
Route::get('/suppliers/{supplier}/assigned-products', [SupplierController::class, 'fetchAssignedProducts'])->name('suppliers.products.assigned');


// ---------------------------- Rutas de Clientes --------------------------------
// Reporte de cartera de deuda (DEBE ir antes del resource para no colisionar con {cliente})
Route::get('/clientes/reporte-cartera', [ClientController::class, 'debtReport'])
    ->name('clients.debt-report')
    ->middleware('auth');
Route::resource('clientes', ClientController::class)->names('clients')
->parameters(['clientes' => 'client'])->middleware('auth');

// ---------------------------- ESTADO DE CUENTA DEL CLIENTE (vista + PDF igual al del portal) -------------
Route::get('/clientes/{client}/estado-cuenta', [ClientStatementController::class, 'view'])
    ->name('clients.statement.view')->middleware('auth');
Route::get('/clientes/{client}/estado-cuenta/descargar', [ClientStatementController::class, 'downloadAll'])
    ->name('clients.statement.download-all')->middleware('auth');
Route::get('/clientes/{client}/estado-cuenta/servicios/{serviceOrder}', [ClientStatementController::class, 'download'])
    ->name('clients.statement.service')->middleware('auth');
// API interna para obtener detalles del cliente (Dirección para Orden de Servicio)
Route::get('/api/clients/{client}/details', [ClientController::class, 'getClientDetails'])
    ->name('api.clients.details'); 
// Actualizar coordenadas (latitud/longitud) de un cliente
Route::patch('/api/clients/{client}/coordinates', [ClientController::class, 'updateCoordinates'])
    ->name('api.clients.update-coordinates')
    ->middleware('auth');
// API interna para el componente Vue (obtener deudas)
Route::get('/api/clients/{client}/pending-orders', [PaymentController::class, 'getPendingOrders'])
->name('api.clients.pending-orders');
// API interna: pagos del cliente agrupados por orden de servicio (cartera de deuda)
Route::get('/api/clients/{client}/payments', [ClientController::class, 'apiClientPayments'])
    ->name('api.clients.payments')
    ->middleware('auth');
Route::post('/clients/{client}/documents', [ClientController::class, 'uploadDocument'])->name('clients.documents.store');


// ---------------------------- Rutas de categorías --------------------------------
Route::post('categories/reorder', [CategoryController::class, 'reorder'])
    ->name('categories.reorder');
Route::get('categories/{category}/products', [CategoryController::class, 'products'])
    ->name('categories.products');
Route::resource('categories', CategoryController::class);
Route::post('subcategories/reorder', [\App\Http\Controllers\SubcategoryController::class, 'reorder'])
    ->name('subcategories.reorder');
Route::get('subcategories/{subcategory}/products', [\App\Http\Controllers\SubcategoryController::class, 'products'])
    ->name('subcategories.products');
Route::resource('subcategories', \App\Http\Controllers\SubcategoryController::class)
    ->only(['store', 'destroy']);


// ---------------------------- Rutas de Pagos --------------------------------
Route::resource('/payments', PaymentController::class)->middleware('auth');

// ---------------------------- Registro de pagos en efectivo con confirmación ----------------------------
Route::middleware('auth')->group(function () {
    Route::get('/api/payment-receptions/clients', [PaymentReceptionController::class, 'searchClients'])
        ->name('api.payment-receptions.clients');
    Route::get('/api/payment-receptions/recent-orders', [PaymentReceptionController::class, 'recentOrders'])
        ->name('api.payment-receptions.recent-orders');
    Route::get('/cobranza/confirmacion-de-pagos', [PaymentReceptionController::class, 'index'])
        ->name('payment-receptions.index');
    Route::post('/payment-receptions', [PaymentReceptionController::class, 'store'])
        ->name('payment-receptions.store');
    Route::get('/payment-receptions/{paymentReception}', [PaymentReceptionController::class, 'show'])
        ->name('payment-receptions.show');
    Route::delete('/payment-receptions/{paymentReception}', [PaymentReceptionController::class, 'destroy'])
        ->name('payment-receptions.destroy');
    Route::delete('/payment-receptions/{paymentReception}/cancel', [PaymentReceptionController::class, 'cancel'])
        ->name('payment-receptions.cancel');
    Route::post('/payment-receptions/{paymentReception}/gerencia-confirm', [PaymentReceptionController::class, 'confirmManagement'])
        ->name('payment-receptions.gerencia-confirm');
    Route::post('/payment-receptions/{paymentReception}/resolve', [PaymentReceptionController::class, 'resolve'])
        ->name('payment-receptions.resolve');
    Route::post('/payment-receptions/{paymentReception}/confirm', [PaymentReceptionController::class, 'confirm'])
        ->name('payment-receptions.confirm');
});

// ---------------------------- Cobranza: Cartera de deuda ----------------------------
Route::get('/cobranza/cartera-de-deuda', [ClientController::class, 'debtIndex'])
    ->name('clients.debt.index')
    ->middleware('auth');


// ---------------------------- Rutas de Usuarios --------------------------------
Route::middleware('auth')->group(function () {
    Route::patch('/usuarios/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status'); // Ruta específica para activar/desactivar usuario (Patch es ideal para actualizaciones parciales)
    Route::post('/usuarios/{user}/documents', [UserController::class, 'uploadDocuments'])->name('users.documents.store');
    Route::patch('/usuarios/{user}/ine', [UserController::class, 'updateIne'])->name('users.update-ine');
    Route::resource('usuarios', UserController::class)->names('users')->parameters(['usuarios' => 'user']);
});


// eliminacion de archivo desde componente FileView
Route::delete('/media/{media}', function (Media $media) {
    try {
        $media->delete(); // Elimina el archivo y su registro

        // return response()->json(['message' => 'Archivo eliminado correctamente.'], 200);
    } catch (\Exception $e) {
        return response()->json(['error' => 'Error al eliminar el archivo.'], 500);
    }
})->name('media.delete-file');

// ----------------------------- COMANDOS ARTISAN VIA WEB (USAR CON PRECAUCIÓN) -----------------------------

// Ruta para crear el enlace simbólico de storage (si no se ha creado aún)
Route::get('/storage-link', function () {
    Artisan::call('storage:link');
    return 'storage:link ejecutado correctamente';
});

Route::get('/clear-cache', function () {
    Artisan::call('cache:clear');
    Artisan::call('route:clear');
    Artisan::call('config:clear');
    Artisan::call('view:clear');

    return 'Cache, config, route y view limpiados correctamente ✔️';
});

// ----------------------------- RUTAS TEMPORALES DE MANTENIMIENTO -----------------------------

// Ruta temporal para completar tareas de Órdenes del 2025 HACIA ATRÁS masivamente
Route::get('/forzar-completar-tareas-antiguas', function () {
    // 1. Buscamos Órdenes de Servicio cuyo inicio programado/real (start_date) sea del año 2025 o anterior
    $ordenesAntiguas = \App\Models\ServiceOrder::whereYear('start_date', '<=', 2025)->get();

    $contadorTareas = 0;
    $contadorOrdenes = 0;

    foreach ($ordenesAntiguas as $orden) {
        // 2. Buscamos todas las tareas relacionadas a esta orden que no estén completadas
        $tareas = $orden->tasks()->where('status', '!=', 'Completado')->get();

        foreach ($tareas as $tarea) {
            $tarea->status = 'Completado';
            $tarea->finish_date = \Carbon\Carbon::now();
            $tarea->save(); // Se guarda saltando validaciones de evidencias
            $contadorTareas++;
        }

        // 3. Verificamos si la orden ya se puede dar por completada al no tener tareas pendientes
        $tareasIncompletas = $orden->tasks()->where('status', '!=', 'Completado')->count();
        if ($tareasIncompletas === 0 && !in_array($orden->status, ['Completado', 'Facturado', 'Cancelado'])) {
            $orden->status = 'Completado';
            $orden->completion_date = \Carbon\Carbon::now();
            $orden->save();
            $contadorOrdenes++;
        }
    }

    return response("====================================\n        PROCESO TERMINADO           \n====================================\n\nTareas completadas: {$contadorTareas}\nÓrdenes cerradas automáticamente: {$contadorOrdenes}\n\n====================================", 200)
           ->header('Content-Type', 'text/plain; charset=utf-8');
});