<?php

use Illuminate\Support\Facades\Route;
use Startup\ServerController;

// /api/client/servers/{server}/extensions/startup
Route::get('/', [ServerController::class, 'show']);
Route::put('/', [ServerController::class, 'save']);
Route::get('/shelf', [ServerController::class, 'shelf']);
Route::post('/check', [ServerController::class, 'check']);
Route::post('/from', [ServerController::class, 'from']);
Route::post('/original', [ServerController::class, 'original']);
Route::post('/stay', [ServerController::class, 'stay']);
Route::get('/history', [ServerController::class, 'history']);
Route::get('/trial', [ServerController::class, 'look']);
Route::post('/trial', [ServerController::class, 'trial']);
Route::delete('/trial', [ServerController::class, 'cancel']);
Route::get('/variables', [ServerController::class, 'variables']);
Route::put('/variables', [ServerController::class, 'variable']);
Route::delete('/variables/{name}', [ServerController::class, 'drop'])->where('name', '\w{1,60}');
Route::get('/presets', [ServerController::class, 'presets']);
Route::post('/presets', [ServerController::class, 'keep']);
Route::post('/presets/apply', [ServerController::class, 'apply']);
Route::delete('/presets/{preset}', [ServerController::class, 'forget'])->whereNumber('preset');
