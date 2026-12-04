<?php

use App\Http\Controllers\VinotintoApiController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/index.html');

Route::get('/api/session', [VinotintoApiController::class, 'session']);
Route::post('/api/login', [VinotintoApiController::class, 'login']);

Route::middleware('auth')->prefix('api')->group(function () {
    Route::post('/logout', [VinotintoApiController::class, 'logout']);
    Route::get('/productos', [VinotintoApiController::class, 'adminProducts']);
    Route::patch('/productos/{producto}/estado', [VinotintoApiController::class, 'updateProductStatus']);
    Route::get('/historial', [VinotintoApiController::class, 'salesHistory']);
    Route::get('/pagos', [VinotintoApiController::class, 'paymentAccounts']);
    Route::post('/pedidos/{pedido}/pagos', [VinotintoApiController::class, 'storePayment']);
    Route::get('/data/{resource}', [VinotintoApiController::class, 'data'])
        ->whereIn('resource', ['menu', 'pedidos', 'reservas', 'novedades']);
    Route::put('/data/{resource}', [VinotintoApiController::class, 'sync'])
        ->whereIn('resource', ['menu', 'pedidos', 'reservas', 'novedades']);
    Route::get('/dashboard', [VinotintoApiController::class, 'dashboard']);
});
