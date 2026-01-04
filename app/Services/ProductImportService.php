<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Image;
use App\Models\Upload;
use App\Models\ImportLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Csv\Reader;
use League\Csv\Statement;

class ProductImportService
{
    private ImageProcessingService $imageService;
    private array $requiredColumns = ['sku', 'name', 'price_cents', 'description'];
    private array $optionalColumns = ['primary_upload_id'];

    public function __construct(ImageProcessingService $imageService)
    {
        $this->imageService = $imageService;
    }

   
    public function importFromCsv(string $filePath): ImportLog
    {
        $filename = basename($filePath);

        $importLog = ImportLog::create([
            'filename' => $filename,
            'type' => 'products',
            'status' => 'pending',
            'started_at' => now(),
        ]);

        try {
            $importLog->update(['status' => 'processing']);

            $result = $this->processCSV($filePath);

            $importLog->update([
                'total_rows' => $result['total'],
                'imported_rows' => $result['imported'],
                'updated_rows' => $result['updated'],
                'invalid_rows' => $result['invalid'],
                'duplicate_rows' => $result['duplicates'],
                'invalid_details' => $result['invalid_samples'] ?? [],
                'status' => 'completed',
                'completed_at' => now(),
            ]);

        } catch (\Exception $e) {
            $importLog->update([
                'status' => 'failed',
                'invalid_details' => ['error' => $e->getMessage()],
                'completed_at' => now(),
            ]);
            
            throw $e;
        }

        return $importLog;
    }

    /**
     * Background import variant that uses an existing ImportLog record
     * (useful when dispatching to a queue worker so the controller can return immediately).
     */
    public function importFromCsvBackground(string $filePath, ImportLog $importLog): void
    {
        $importLog->update(['status' => 'processing']);

        // Try to set SQLite pragmas for this connection to reduce locking
        try {
            DB::statement('PRAGMA journal_mode = ' . (config('database.connections.sqlite.journal_mode') ? config('database.connections.sqlite.journal_mode') : 'WAL'));
        } catch (\Exception $e) {
            // ignore if not sqlite or not supported
        }

        try {
            $busy = (int) (config('database.connections.sqlite.busy_timeout') ?? 5000);
            DB::statement("PRAGMA busy_timeout = {$busy}");
        } catch (\Exception $e) {
            // ignore if not supported
        }

        try {
            $result = $this->processCSV($filePath);

            $importLog->update([
                'total_rows' => $result['total'],
                'imported_rows' => $result['imported'],
                'updated_rows' => $result['updated'],
                'invalid_rows' => $result['invalid'],
                'duplicate_rows' => $result['duplicates'],
                'invalid_details' => $result['invalid_samples'] ?? [],
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        } catch (\Exception $e) {
            $importLog->update([
                'status' => 'failed',
                'invalid_details' => ['error' => $e->getMessage()],
                'completed_at' => now(),
            ]);

            throw $e;
        }
    }

    private function processCSV(string $filePath): array
    {
        $fullPath = Storage::disk('local')->path($filePath);

        // Read CSV
        $csv = Reader::createFromPath($fullPath, 'r');
        $csv->setHeaderOffset(0);

        $headers = $csv->getHeader();

        $missingColumns = array_diff($this->requiredColumns, $headers);
        
        if (!empty($missingColumns)) {
            $totalRows = count(iterator_to_array($csv->getRecords()));
            
            return [
                'total' => $totalRows,
                'imported' => 0,
                'updated' => 0,
                'invalid' => $totalRows,
                'duplicates' => 0,
                'invalid_samples' => [
                    'missing_columns' => $missingColumns,
                ],
            ];
        }

        
        $total = 0;
        $imported = 0;
        $updated = 0;
        $invalid = 0;
        $duplicates = 0;
        $processedSkus = []; 
        $invalidSamples = [];

        foreach ($csv->getRecords() as $rowNumber => $row) {
            $total++;

            // Validate row
            $validation = $this->validateRow($row);
            
            if (!$validation['valid']) {
                $invalid++;
                
                
                if (count($invalidSamples) < 10) {
                    $invalidSamples[] = [
                        'row' => $rowNumber + 2,
                        'reason' => $validation['errors'],
                        'data' => $row,
                    ];
                }
                
                continue;
            }

            $sku = trim($row['sku']);

            if (isset($processedSkus[$sku])) {
                $duplicates++;
                continue;
            }

            $processedSkus[$sku] = true;

            $wasCreated = $this->upsertProduct($row);
            
            if ($wasCreated) {
                $imported++;
            } else {
                $updated++;
            }
        }

        return [
            'total' => $total,
            'imported' => $imported,
            'updated' => $updated,
            'invalid' => $invalid,
            'duplicates' => $duplicates,
            'invalid_samples' => $invalidSamples,
        ];
    }

    private function validateRow(array $row): array
    {
        $errors = [];

       
        foreach ($this->requiredColumns as $column) {
            if (!isset($row[$column]) || trim($row[$column]) === '') {
                $errors[] = "Missing required column: {$column}";
            }
        }

        if (isset($row['sku']) && strlen(trim($row['sku'])) > 100) {
            $errors[] = "SKU too long (max 100 characters)";
        }

        if (isset($row['price_cents']) && !is_numeric($row['price_cents'])) {
            $errors[] = "price_cents must be numeric";
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    private function upsertProduct(array $row): bool
    {
        return DB::transaction(function () use ($row) {
            $sku = trim($row['sku']);
            $name = trim($row['name']);
            $description = $row['description'] ?? null;
            $priceCents = (int) $row['price_cents'];
            $primaryUploadId = isset($row['primary_upload_id']) ? trim($row['primary_upload_id']) : null;

            $product = Product::where('sku', $sku)
                ->lockForUpdate()
                ->first();

            $wasCreated = false;

            if ($product) {
               
                $product->update([
                    'name' => $name,
                    'description' => $description,
                    'price_cents' => $priceCents,
                ]);
            } else {
               
                $product = Product::create([
                    'sku' => $sku,
                    'name' => $name,
                    'description' => $description,
                    'price_cents' => $priceCents,
                ]);
                $wasCreated = true;
            }

    
            if ($primaryUploadId) {
                $this->attachPrimaryImage($product, $primaryUploadId);
            }

            return $wasCreated;
        });
    }

    
    private function attachPrimaryImage(Product $product, string $uploadId): void
    {
        try {
            $upload = Upload::where('id', $uploadId)
                ->where('status', 'completed')
                ->first();

            if (!$upload) {
                return;
            }

            $image = $this->imageService->processUploadToImage($upload);

            $alreadyAttached = DB::table('product_images')
                ->where('product_id', $product->id)
                ->where('image_id', $image->id)
                ->exists();

            if (!$alreadyAttached) {
                DB::table('product_images')->insert([
                    'product_id' => $product->id,
                    'image_id' => $image->id,
                    'is_primary' => false,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            
            if ($product->primary_image_id !== $image->id) {
                $product->update(['primary_image_id' => $image->id]);
            }

        } catch (\Exception $e) {
            
            Log::warning("Failed to attach image to product {$product->sku}: " . $e->getMessage());
        }
    }
}