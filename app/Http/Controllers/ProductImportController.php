<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ProductImportService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Models\ImportLog;

class ProductImportController extends Controller
{
    public function __construct(
        private ProductImportService $importService
    ) {}

    
    public function import(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:51200'], // Max 50MB
        ]);

        try {
           
            $path = $validated['csv_file']->store('imports', 'local');

            // Create an import log record and dispatch a queued job to do the work in background
            $importLog = ImportLog::create([
                'filename' => basename($path),
                'type' => 'products',
                'status' => 'pending',
                'started_at' => now(),
            ]);

            \App\Jobs\ProcessProductImport::dispatch($importLog->id, $path);

            return response()->json([
                'success' => true,
                'message' => 'Import queued successfully',
                'data' => [
                    'import_id' => $importLog->id,
                    'summary' => [
                        'total' => $importLog->total_rows ?? 0,
                        'imported' => $importLog->imported_rows ?? 0,
                        'updated' => $importLog->updated_rows ?? 0,
                        'invalid' => $importLog->invalid_rows ?? 0,
                        'duplicates' => $importLog->duplicate_rows ?? 0,
                    ],
                    'invalid_details' => $importLog->invalid_details ?? [],
                    'status' => $importLog->status,
                    'started_at' => $importLog->started_at,
                    'completed_at' => $importLog->completed_at,
                ],
            ], 202);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Import failed to queue',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Return import status and summary by import id
     */
    public function status(int $id): JsonResponse
    {
        $importLog = ImportLog::find($id);

        if (!$importLog) {
            return response()->json([
                'success' => false,
                'message' => 'Import not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'import_id' => $importLog->id,
                'summary' => [
                    'total' => $importLog->total_rows ?? 0,
                    'imported' => $importLog->imported_rows ?? 0,
                    'updated' => $importLog->updated_rows ?? 0,
                    'invalid' => $importLog->invalid_rows ?? 0,
                    'duplicates' => $importLog->duplicate_rows ?? 0,
                ],
                'invalid_details' => $importLog->invalid_details ?? [],
                'status' => $importLog->status,
                'started_at' => $importLog->started_at,
                'completed_at' => $importLog->completed_at,
            ],
        ], 200);
    }
}