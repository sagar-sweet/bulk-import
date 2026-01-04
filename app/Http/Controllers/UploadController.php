<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Services\ChunkedUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class UploadController extends Controller
{
    public function __construct(
        private ChunkedUploadService $uploadService
    ) {}

   
    public function initialize(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'filename' => ['required', 'string', 'max:255'],
            'total_size' => ['required', 'integer', 'min:1', 'max:524288000'], // Max 500MB
            'checksum_sha256' => ['required', 'string', 'size:64', 'regex:/^[a-f0-9]{64}$/i'],
            'mime_type' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $upload = $this->uploadService->initializeUpload(
                filename: $validated['filename'],
                totalSize: $validated['total_size'],
                checksumSha256: $validated['checksum_sha256'],
                mimeType: $validated['mime_type'] ?? null
            );

            return response()->json([
                'success' => true,
                'message' => 'Upload initialized successfully',
                'data' => [
                    'upload_id' => $upload->id,
                    'status' => $upload->status,
                    'uploaded_size' => $upload->uploaded_size,
                    'total_size' => $upload->total_size,
                ],
            ], 201);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to initialize upload',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

   
    public function uploadChunk(Request $request, string $uploadId): JsonResponse
    {
        
        $offset = $request->header('Upload-Offset');
        $contentLength = $request->header('Content-Length');

        if ($offset === null || !is_numeric($offset)) {
            return response()->json([
                'success' => false,
                'message' => 'Upload-Offset header is required and must be numeric',
            ], 422);
        }

        if ($contentLength === null || !is_numeric($contentLength)) {
            return response()->json([
                'success' => false,
                'message' => 'Content-Length header is required',
            ], 422);
        }

        $offset = (int) $offset;
        $expectedLength = (int) $contentLength;

        try {
            $upload = Upload::findOrFail($uploadId);

            $chunkData = $request->getContent();
            $actualLength = strlen($chunkData);

            if ($actualLength !== $expectedLength) {
                return response()->json([
                    'success' => false,
                    'message' => "Content-Length mismatch. Expected {$expectedLength}, got {$actualLength}",
                ], 422);
            }

            $upload = $this->uploadService->processChunk($upload, $offset, $chunkData);

            return response()->json([
                'success' => true,
                'message' => 'Chunk uploaded successfully',
                'data' => [
                    'upload_id' => $upload->id,
                    'status' => $upload->status,
                    'uploaded_size' => $upload->uploaded_size,
                    'total_size' => $upload->total_size,
                    'progress_percentage' => $upload->getProgressPercentage(),
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to process chunk',
                'error' => $e->getMessage(),
            ], 422);
        }
    }

    public function complete(Request $request, string $uploadId): JsonResponse
    {
        try {
            $upload = Upload::findOrFail($uploadId);
            $upload = $this->uploadService->completeUpload($upload);

            return response()->json([
                'success' => true,
                'message' => 'Upload completed successfully',
                'data' => [
                    'upload_id' => $upload->id,
                    'status' => $upload->status,
                    'storage_path' => $upload->storage_path,
                    'completed_at' => $upload->completed_at,
                ],
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to complete upload',
                'error' => $e->getMessage(),
            ], 422);
        }
    }


    public function status(string $uploadId): JsonResponse
    {
        try {
            $status = $this->uploadService->getUploadStatus($uploadId);

            return response()->json([
                'success' => true,
                'data' => $status,
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Upload not found',
            ], 404);
        }
    }

    public function cancel(string $uploadId): JsonResponse
    {
        try {
            $upload = Upload::findOrFail($uploadId);
            $cancelled = $this->uploadService->cancelUpload($upload);

            if (!$cancelled) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cannot cancel completed upload',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'message' => 'Upload cancelled successfully',
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to cancel upload',
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}