<?php

use App\Http\Controllers\UploadController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProductImageController;
use Illuminate\Support\Facades\Route;

Route::get('/',function() {
    return view('welcome');
});

Route::prefix('uploads')->group(function () {
    Route::get('/', function () { return view('uploads.index'); });
    Route::post('initialize', [UploadController::class, 'initialize']);
    Route::put('{uploadId}/chunk', [UploadController::class, 'uploadChunk']);
    Route::post('{uploadId}/complete', [UploadController::class, 'complete']);
    Route::get('{uploadId}/status', [UploadController::class, 'status']);
    Route::delete('{uploadId}', [UploadController::class, 'cancel']);
});


Route::prefix('products')->group(function () {
    Route::post('import', [ProductImportController::class, 'import']);
    Route::post('{product}/primary-image', [ProductImageController::class, 'setPrimaryImage']);
});

// Import status endpoint
Route::get('imports/{id}', [ProductImportController::class, 'status']);
