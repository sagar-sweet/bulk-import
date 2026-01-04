<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChunkedUploadService
{
    private const TEMP_DIRECTORY = 'uploads/temp';
    private const FINAL_DIRECTORY = 'uploads/original';

    
    public function initializeUpload(
        string $filename,
        int $totalSize,
        string $checksumSha256,
        ?string $mimeType = null
    ): Upload {
        
        $existing = Upload::where('checksum_sha256', $checksumSha256)
            ->where('total_size', $totalSize)
            ->where('status', 'completed')
            ->first();

        if ($existing && $existing->isComplete()) {
           
            return $existing;
        }

        $tempPath = self::TEMP_DIRECTORY . '/' . Str::uuid() . '.part';

        return Upload::create([
            'original_filename' => $filename,
            'mime_type' => $mimeType,
            'total_size' => $totalSize,
            'uploaded_size' => 0,
            'checksum_sha256' => strtolower($checksumSha256),
            'temp_path' => $tempPath,
            'status' => 'pending',
        ]);
    }

    public function processChunk(Upload $upload, int $offset, string $chunkData): Upload
    {
        return DB::transaction(function () use ($upload, $offset, $chunkData) {
            // Lock the upload record to prevent concurrent modifications
            $upload = Upload::where('id', $upload->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Validate upload state
            if ($upload->status === 'completed') {
                throw new \Exception('Upload already completed');
            }

            if ($upload->status === 'failed') {
                throw new \Exception('Upload has failed. Please reinitialize.');
            }

            if ($offset !== $upload->uploaded_size) {
                throw new \Exception("Offset mismatch. Expected {$upload->uploaded_size}, got {$offset}");
            }

            $chunkSize = strlen($chunkData);

            if (($upload->uploaded_size + $chunkSize) > $upload->total_size) {
                throw new \Exception('Chunk would exceed total file size');
            }

           
            Storage::disk('local')->makeDirectory(self::TEMP_DIRECTORY);

            // Append chunk to temporary file
            $tempFullPath = Storage::disk('local')->path($upload->temp_path);
            
            $handle = fopen($tempFullPath, 'c+b');
            if ($handle === false) {
                throw new \Exception('Cannot open temporary file');
            }

            if (fseek($handle, $offset) !== 0) {
                fclose($handle);
                throw new \Exception('Cannot seek to offset in temporary file');
            }

            $written = fwrite($handle, $chunkData);
            fflush($handle);
            fclose($handle);

            if ($written === false || $written !== $chunkSize) {
                throw new \Exception('Failed to write chunk data');
            }

            // Update upload record
            $upload->uploaded_size += $written;
            $upload->status = 'uploading';
            $upload->save();

            return $upload->fresh();
        });
    }

   
    public function completeUpload(Upload $upload): Upload
    {
        return DB::transaction(function () use ($upload) {
            // Lock the upload record
            $upload = Upload::where('id', $upload->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Check if already completed (idempotent)
            if ($upload->status === 'completed') {
                return $upload;
            }

           
            if ($upload->uploaded_size !== $upload->total_size) {
                throw new \Exception("Upload incomplete. Expected {$upload->total_size} bytes, got {$upload->uploaded_size}");
            }

            $tempFullPath = Storage::disk('local')->path($upload->temp_path);

            if (!file_exists($tempFullPath)) {
                throw new \Exception('Temporary file not found');
            }

            $actualChecksum = hash_file('sha256', $tempFullPath);

            if (strtolower($actualChecksum) !== strtolower($upload->checksum_sha256)) {
                $upload->status = 'failed';
                $upload->error_message = 'Checksum verification failed';
                $upload->save();

                throw new \Exception("Checksum mismatch. Expected: {$upload->checksum_sha256}, Got: {$actualChecksum}");
            }

            $extension = pathinfo($upload->original_filename, PATHINFO_EXTENSION);
            $finalPath = self::FINAL_DIRECTORY . '/' . $upload->id . '.' . $extension;

            Storage::disk('local')->makeDirectory(self::FINAL_DIRECTORY);
            Storage::disk('local')->move($upload->temp_path, $finalPath);

           
            $upload->storage_path = $finalPath;
            $upload->status = 'completed';
            $upload->completed_at = now();
            $upload->save();

            return $upload->fresh();
        });
    }

    public function cancelUpload(Upload $upload): bool
    {
        return DB::transaction(function () use ($upload) {
            $upload = Upload::where('id', $upload->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($upload->status === 'completed') {
                return false; 
            }

            // Delete file if exists
            if ($upload->temp_path && Storage::disk('local')->exists($upload->temp_path)) {
                Storage::disk('local')->delete($upload->temp_path);
            }

            $upload->status = 'cancelled';
            $upload->save();

            return true;
        });
    }

    public function getUploadStatus(string $uploadId): array
    {
        $upload = Upload::findOrFail($uploadId);

        return [
            'id' => $upload->id,
            'status' => $upload->status,
            'uploaded_size' => $upload->uploaded_size,
            'total_size' => $upload->total_size,
            'progress_percentage' => $upload->getProgressPercentage(),
            'is_complete' => $upload->isComplete(),
        ];
    }
}