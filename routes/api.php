<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\InventoryController;
use App\Http\Middleware\ApiToken;
Route::middleware(ApiToken::class)->group(function(){
    Route::get('/tasks',[TaskController::class,'index']);
    Route::post('/tasks',[TaskController::class,'store']);
    Route::get('/tasks/{id}',[TaskController::class,'show'])->whereNumber('id');
    Route::patch('/tasks/{id}',[TaskController::class,'update'])->whereNumber('id');
    Route::delete('/tasks/{id}',[TaskController::class,'destroy'])->whereNumber('id');
});

// Independent, versioned inventory resource API.
Route::middleware(ApiToken::class)->prefix('v1')->group(function () {
    Route::get('/products', [InventoryController::class, 'index']);
    Route::post('/products', [InventoryController::class, 'store']);
    Route::get('/products/{id}', [InventoryController::class, 'show'])->whereNumber('id');
    Route::patch('/products/{id}', [InventoryController::class, 'update'])->whereNumber('id');
    Route::delete('/products/{id}', [InventoryController::class, 'destroy'])->whereNumber('id');
    Route::get('/products/{id}/stock-movements', [InventoryController::class, 'movements'])->whereNumber('id');
    Route::post('/products/{id}/stock-movements', [InventoryController::class, 'move'])->whereNumber('id');
});
