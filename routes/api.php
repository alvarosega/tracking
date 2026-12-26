<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AltaController;
use App\Http\Controllers\Api\AppModuleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvanceRutaController;
use App\Http\Controllers\Api\ClienteInventarioController;
use App\Http\Controllers\Api\EdicionController;
use App\Http\Controllers\Api\FronteraController;
use App\Http\Controllers\Api\PedidoRechazadoController;
use App\Http\Controllers\Api\PizarraController;
use App\Http\Controllers\Api\PlanRuteoController;
use App\Http\Controllers\Api\ProductoPrecioController;
use App\Http\Controllers\Api\SaneamientoController;
use App\Http\Controllers\Api\SugeridoController;
use App\Http\Controllers\Api\VisitaController;
use App\Http\Controllers\Api\WorkdayController;
use Illuminate\Support\Facades\Route;

// Autenticación pública (con límite de intentos contra fuerza bruta)
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Endpoints protegidos por token Sanctum y usuario activo
Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);

    // Control Dinámico de Módulos (Android App)
    Route::get('/app/modulos', [AppModuleController::class, 'index'])->middleware('api.etag');

    // Estado automático de horario laboral por ruta (route_schedules)
    Route::get('/workday/status', [WorkdayController::class, 'status'])->middleware('api.etag');

    // Descarga del plan de ruteo maestro unificado (Submódulo Ruteo / Saneamiento)
    Route::get('/plan-ruteo', [PlanRuteoController::class, 'index'])->middleware('api.etag');

    // Submódulo de Visitas: listado ligero de clientes y detalle puntual por cliente
    Route::get('/visitas/clientes', [VisitaController::class, 'clientes'])->middleware('api.etag');
    Route::get('/visitas/plan', [VisitaController::class, 'clientes'])->middleware('api.etag');
    Route::get('/visitas', [VisitaController::class, 'clientes'])->middleware('api.etag');
    Route::get('/visitas/clientes/{clienteId}', [VisitaController::class, 'clienteDetalle'])->whereNumber('clienteId')->middleware('api.etag');
    Route::get('/visitas/cliente/{clienteId}', [VisitaController::class, 'clienteDetalle'])->whereNumber('clienteId')->middleware('api.etag');

    // Módulo independiente: Pedido Sugerido por cliente (con precios unificados)
    Route::match(['get', 'post'], '/sugerido/clientes/{clienteId}', [SugeridoController::class, 'cliente'])->whereNumber('clienteId');
    Route::match(['get', 'post'], '/sugerido/cliente/{clienteId}', [SugeridoController::class, 'cliente'])->whereNumber('clienteId');
    Route::match(['get', 'post'], '/sugerido/{clienteId}', [SugeridoController::class, 'cliente'])->whereNumber('clienteId');
    // Alias de compatibilidad
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/sugerido', [SugeridoController::class, 'cliente']);
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/sugerido', [SugeridoController::class, 'cliente']);
    Route::match(['get', 'post'], '/visitas/{clienteId}/sugerido', [SugeridoController::class, 'cliente']);
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/detalle', [SugeridoController::class, 'cliente']);
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/detalle', [SugeridoController::class, 'cliente']);

    // Módulo independiente: Avance Mensual (ruta y por cliente)
    Route::match(['get', 'post'], '/avance/mensual', [AvanceRutaController::class, 'index']);
    Route::match(['get', 'post'], '/avance/mensual/clientes/{clienteId}', [AvanceRutaController::class, 'cliente'])->whereNumber('clienteId');
    // Alias de compatibilidad
    Route::match(['get', 'post'], '/ruta/avance', [AvanceRutaController::class, 'index']);
    Route::match(['get', 'post'], '/visitas/ruta/avance', [AvanceRutaController::class, 'index']);
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/avance', [AvanceRutaController::class, 'cliente']);
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/avance', [AvanceRutaController::class, 'cliente']);

    // Submódulo de Visitas: estado de las últimas visitas de un cliente (combinado App + ERP, por defecto últimas 4)
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/ultimas', [VisitaController::class, 'ultimasVisitasCliente']);
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/ultimas', [VisitaController::class, 'ultimasVisitasCliente']);
    Route::match(['get', 'post'], '/visitas/{clienteId}/ultimas', [VisitaController::class, 'ultimasVisitasCliente']);

    // Polígono de Frontera de la Ruta Comercial para Android (Mapas y Geocercas)
    Route::get('/fronteras/ruta', [FronteraController::class, 'ruta'])->middleware('api.etag');
    Route::get('/fronteras/rutas', [FronteraController::class, 'ruta'])->middleware('api.etag');
    Route::get('/visitas/frontera', [FronteraController::class, 'ruta'])->middleware('api.etag');
    Route::get('/ruteo/frontera', [FronteraController::class, 'ruta'])->middleware('api.etag');

    // Registro de Visitas en Campo (ambos alias para compatibilidad total con Retrofit)
    Route::post('/visitas', [VisitaController::class, 'store']);
    Route::post('/visitas/store', [VisitaController::class, 'store']);

    // Módulo independiente: Avance Diario (Preventas / Pizarra Modelo Unilever - solo avance del vendedor)
    Route::match(['get', 'post'], '/avance/diario', [PizarraController::class, 'resumen']);
    Route::match(['get', 'post'], '/pizarra', [PizarraController::class, 'resumen']);
    Route::match(['get', 'post'], '/pizarra/resumen', [PizarraController::class, 'resumen']);

    // Saneamiento de Clientes en Campo (Altas y Ediciones)
    Route::post('/saneamiento', [SaneamientoController::class, 'store']);
    Route::post('/saneamiento-base', [SaneamientoController::class, 'store']);
    Route::match(['get', 'post'], '/clientes/{clienteId}', [SaneamientoController::class, 'showCliente']);
    Route::match(['get', 'post'], '/saneamiento/cliente/{clienteId}', [SaneamientoController::class, 'showCliente']);

    // Módulo Ediciones de Clientes (Android App)
    foreach (['ediciones', 'edicion'] as $prefix) {
        Route::prefix($prefix)->group(function (): void {
            Route::match(['get', 'post'], '/cliente/{clienteId}', [EdicionController::class, 'showCliente']);
            Route::post('/', [EdicionController::class, 'store']);
            Route::post('/store', [EdicionController::class, 'store']);
        });
    }

    // Módulo Historial y Registro de Altas de Clientes (Android App)
    foreach (['altas', 'alta'] as $prefix) {
        Route::prefix($prefix)->group(function (): void {
            Route::get('/', [AltaController::class, 'historial']);
            Route::match(['get', 'post'], '/historial', [AltaController::class, 'historial']);
            Route::match(['get', 'post'], '/listar', [AltaController::class, 'historial']);
            Route::match(['get', 'post'], '/catalogos', [AltaController::class, 'catalogos']);
            Route::post('/', [AltaController::class, 'store']);
            Route::post('/store', [AltaController::class, 'store']);
        });
    }

    // Alias bajo saneamiento para compatibilidad Retrofit
    Route::match(['get', 'post'], '/saneamiento/altas', [AltaController::class, 'historial']);
    Route::match(['get', 'post'], '/saneamiento/altas/historial', [AltaController::class, 'historial']);
    Route::match(['get', 'post'], '/saneamiento/catalogos', [AltaController::class, 'catalogos']);

    // Módulo Pedidos Rechazados (Android App - Soporte plural, singular, guiones y guiones bajos para Retrofit)
    foreach (['pedidos-rechazados', 'pedidos_rechazados', 'pedido-rechazado', 'pedido_rechazado', 'rechazos', 'rechazo'] as $prefix) {
        Route::prefix($prefix)->group(function (): void {
            Route::match(['get', 'post'], '/motivos', [PedidoRechazadoController::class, 'motivos']);
            Route::match(['get', 'post'], '/distribuidores', [PedidoRechazadoController::class, 'distribuidores']);
            Route::match(['get', 'post'], '/repartidores', [PedidoRechazadoController::class, 'distribuidores']);
            Route::match(['get', 'post'], '/preventas-pendientes', [PedidoRechazadoController::class, 'preventasPendientes']);
            Route::match(['get', 'post'], '/preventas_pendientes', [PedidoRechazadoController::class, 'preventasPendientes']);
            Route::post('/', [PedidoRechazadoController::class, 'store']);
            Route::post('/store', [PedidoRechazadoController::class, 'store']);
            Route::match(['get', 'post'], '/historial', [PedidoRechazadoController::class, 'historial']);
        });
    }

    // Módulo Inventario de Clientes en PDV (Android App - Soporte plural y singular para Retrofit)
    foreach (['inventarios-cliente', 'inventario-cliente'] as $prefix) {
        Route::prefix($prefix)->group(function (): void {
            Route::get('/historial-productos/{clienteId}', [ClienteInventarioController::class, 'historialProductos']);
            Route::post('/', [ClienteInventarioController::class, 'store']);
            Route::post('/store', [ClienteInventarioController::class, 'store']);
            Route::get('/historial', [ClienteInventarioController::class, 'historial']);
        });
    }

    // Catálogo de precios unificados por producto (precio_lista y precio_marcaje)
    Route::match(['get', 'post'], '/productos/precios', [ProductoPrecioController::class, 'index'])->middleware('api.etag');
    Route::match(['get', 'post'], '/producto/precio', [ProductoPrecioController::class, 'index'])->middleware('api.etag');
    Route::match(['get', 'post'], '/precios', [ProductoPrecioController::class, 'index'])->middleware('api.etag');
});
