<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\TaskController;
use App\Http\Middleware\ApiToken;
Route::middleware(ApiToken::class)->group(function(){
    Route::get('/tasks',[TaskController::class,'index']);
    Route::post('/tasks',[TaskController::class,'store']);
    Route::get('/tasks/{id}',[TaskController::class,'show'])->whereNumber('id');
    Route::patch('/tasks/{id}',[TaskController::class,'update'])->whereNumber('id');
    Route::delete('/tasks/{id}',[TaskController::class,'destroy'])->whereNumber('id');
});
