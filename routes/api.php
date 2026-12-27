<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AltaController;
use App\Http\Controllers\Api\AppModuleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvanceRutaController;
use App\Http\Controllers\Api\ClienteInventarioController;
use App\Http\Controllers\Api\EdicionController;
use App\Http\Controllers\Api\FronteraController;
use App\Http\Controllers\Api\InnovacionController;
use App\Http\Controllers\Api\PedidoRechazadoController;
use App\Http\Controllers\Api\PizarraController;
use App\Http\Controllers\Api\PlanRuteoController;
use App\Http\Controllers\Api\ProductoPrecioController;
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

    // Submódulo de Visitas: estados de hoy para el mapa, listado ligero y detalle puntual por cliente
    Route::get('/visitas/hoy', [VisitaController::class, 'hoy'])->middleware('api.etag');
    Route::get('/visitas/clientes', [VisitaController::class, 'clientes'])->middleware('api.etag');
    Route::get('/visitas/plan', [VisitaController::class, 'clientes'])->middleware('api.etag');
    Route::get('/visitas', [VisitaController::class, 'clientes'])->middleware('api.etag');
    Route::get('/visitas/clientes/{clienteId}', [VisitaController::class, 'clienteDetalle'])->whereNumber('clienteId')->middleware('api.etag');
    Route::get('/visitas/cliente/{clienteId}', [VisitaController::class, 'clienteDetalle'])->whereNumber('clienteId')->middleware('api.etag');

    // Módulo independiente: Pedido Sugerido por cliente (con precios unificados)
    Route::match(['get', 'post'], '/sugerido/clientes/{clienteId}', [SugeridoController::class, 'cliente'])->whereNumber('clienteId')->middleware('api.etag');
    Route::match(['get', 'post'], '/sugerido/cliente/{clienteId}', [SugeridoController::class, 'cliente'])->whereNumber('clienteId')->middleware('api.etag');
    Route::match(['get', 'post'], '/sugerido/{clienteId}', [SugeridoController::class, 'cliente'])->whereNumber('clienteId')->middleware('api.etag');
    // Alias de compatibilidad
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/sugerido', [SugeridoController::class, 'cliente'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/sugerido', [SugeridoController::class, 'cliente'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/{clienteId}/sugerido', [SugeridoController::class, 'cliente'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/detalle', [SugeridoController::class, 'cliente'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/detalle', [SugeridoController::class, 'cliente'])->middleware('api.etag');

    // Módulo independiente: Avance Mensual (ruta y por cliente)
    Route::match(['get', 'post'], '/avance/mensual', [AvanceRutaController::class, 'index'])->middleware('api.etag');
    Route::match(['get', 'post'], '/avance/mensual/clientes/{clienteId}', [AvanceRutaController::class, 'cliente'])->whereNumber('clienteId')->middleware('api.etag');
    // Alias de compatibilidad
    Route::match(['get', 'post'], '/ruta/avance', [AvanceRutaController::class, 'index'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/ruta/avance', [AvanceRutaController::class, 'index'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/avance', [AvanceRutaController::class, 'cliente'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/avance', [AvanceRutaController::class, 'cliente'])->middleware('api.etag');

    // Submódulo de Visitas: estado de las últimas visitas de un cliente (combinado App + ERP, por defecto últimas 4)
    Route::match(['get', 'post'], '/visitas/clientes/{clienteId}/ultimas', [VisitaController::class, 'ultimasVisitasCliente'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/cliente/{clienteId}/ultimas', [VisitaController::class, 'ultimasVisitasCliente'])->middleware('api.etag');
    Route::match(['get', 'post'], '/visitas/{clienteId}/ultimas', [VisitaController::class, 'ultimasVisitasCliente'])->middleware('api.etag');

    // Polígono de Frontera de la Ruta Comercial para Android (Mapas y Geocercas)
    Route::get('/fronteras/ruta', [FronteraController::class, 'ruta'])->middleware('api.etag');
    Route::get('/fronteras/rutas', [FronteraController::class, 'ruta'])->middleware('api.etag');
    Route::get('/visitas/frontera', [FronteraController::class, 'ruta'])->middleware('api.etag');
    Route::get('/ruteo/frontera', [FronteraController::class, 'ruta'])->middleware('api.etag');

    // Registro de Visitas en Campo (ambos alias para compatibilidad total con Retrofit)
    Route::post('/visitas', [VisitaController::class, 'store']);
    Route::post('/visitas/store', [VisitaController::class, 'store']);

    // Módulo independiente: Avance Diario (Preventas / Pizarra Modelo Unilever - solo avance del vendedor)
    Route::match(['get', 'post'], '/avance/diario', [PizarraController::class, 'resumen'])->middleware('api.etag');
    Route::match(['get', 'post'], '/pizarra', [PizarraController::class, 'resumen'])->middleware('api.etag');
    Route::match(['get', 'post'], '/pizarra/resumen', [PizarraController::class, 'resumen'])->middleware('api.etag');

    // Módulo independiente: Ediciones de Clientes (Android App - Carga por niveles)
    foreach (['ediciones', 'edicion'] as $prefix) {
        Route::prefix($prefix)->group(function (): void {
            Route::get('/resumen', [EdicionController::class, 'resumen'])->middleware('api.etag');
            Route::get('/clientes', [EdicionController::class, 'clientes'])->middleware('api.etag');
            Route::get('/', [EdicionController::class, 'historial'])->middleware('api.etag');
            Route::match(['get', 'post'], '/historial', [EdicionController::class, 'historial'])->middleware('api.etag');
            Route::match(['get', 'post'], '/cliente/{clienteId}', [EdicionController::class, 'showCliente'])->middleware('api.etag');
            Route::post('/', [EdicionController::class, 'store']);
            Route::post('/store', [EdicionController::class, 'store']);
        });
    }

    // Módulo independiente: Altas de Clientes (Android App)
    foreach (['altas', 'alta'] as $prefix) {
        Route::prefix($prefix)->group(function (): void {
            Route::get('/', [AltaController::class, 'historial'])->middleware('api.etag');
            Route::match(['get', 'post'], '/historial', [AltaController::class, 'historial'])->middleware('api.etag');
            Route::match(['get', 'post'], '/listar', [AltaController::class, 'historial'])->middleware('api.etag');
            Route::match(['get', 'post'], '/catalogos', [AltaController::class, 'catalogos'])->middleware('api.etag');
            Route::post('/', [AltaController::class, 'store']);
            Route::post('/store', [AltaController::class, 'store']);
        });
    }

    // Módulo independiente: Pedidos Rechazados (Android App)
    Route::prefix('pedidos-rechazados')->group(function (): void {
        Route::get('/resumen', [PedidoRechazadoController::class, 'resumen'])->middleware('api.etag');
        Route::match(['get', 'post'], '/motivos', [PedidoRechazadoController::class, 'motivos'])->middleware('api.etag');
        Route::match(['get', 'post'], '/distribuidores', [PedidoRechazadoController::class, 'distribuidores'])->middleware('api.etag');
        Route::match(['get', 'post'], '/preventas-pendientes', [PedidoRechazadoController::class, 'preventasPendientes'])->middleware('api.etag');
        Route::post('/', [PedidoRechazadoController::class, 'store']);
        Route::post('/store', [PedidoRechazadoController::class, 'store']);
        Route::match(['get', 'post'], '/historial', [PedidoRechazadoController::class, 'historial'])->middleware('api.etag');
    });

    // Módulo Inventario de Clientes en PDV (Android App - Soporte plural y singular para Retrofit)
    foreach (['inventarios-cliente', 'inventario-cliente'] as $prefix) {
        Route::prefix($prefix)->group(function (): void {
            Route::get('/historial-productos/{clienteId}', [ClienteInventarioController::class, 'historialProductos']);
            Route::post('/', [ClienteInventarioController::class, 'store']);
            Route::post('/store', [ClienteInventarioController::class, 'store']);
            Route::get('/historial', [ClienteInventarioController::class, 'historial']);
        });
    }

    // Módulo independiente: Catálogo de precios unificados por producto (precio_lista, precio_marcaje y codigo_barra)
    Route::match(['get', 'post'], '/productos/precios', [ProductoPrecioController::class, 'index'])->middleware('api.etag');

    // Módulo independiente: Innovaciones del mes (fotografía y/o modelo 3D .glb)
    Route::get('/innovaciones', [InnovacionController::class, 'index'])->middleware('api.etag');
});
