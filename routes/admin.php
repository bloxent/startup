<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use Startup\AdminController;

// /api/admin/extensions/startup: administrators only, the panel sees to it. A key of the API may look and changes nothing.
Route::get('/', [AdminController::class, 'show']);
Route::get('/servers', [AdminController::class, 'servers']);
Route::get('/eggs/{egg}', [AdminController::class, 'egg'])->whereNumber('egg');
Route::get('/presets', [AdminController::class, 'presets']);
Route::middleware(RequireSessionAuthentication::class)->group(function (): void {
    Route::put('/options', [AdminController::class, 'options']);
    Route::post('/servers/{id}/original', [AdminController::class, 'original'])->whereNumber('id');
    Route::delete('/servers/{id}/front/{front}', [AdminController::class, 'front'])->whereNumber('id')->whereAlpha('front');
    Route::put('/eggs/{egg}', [AdminController::class, 'rules'])->whereNumber('egg');
    Route::delete('/eggs/{egg}', [AdminController::class, 'general'])->whereNumber('egg');
    Route::post('/presets', [AdminController::class, 'preset']);
    Route::put('/presets/{preset}', [AdminController::class, 'preset'])->whereNumber('preset');
    Route::delete('/presets/{preset}', [AdminController::class, 'forget'])->whereNumber('preset');
});
