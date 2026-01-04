<?php

namespace App\Jobs;

use App\Services\ProductImportService;
use App\Models\ImportLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class ProcessProductImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 0;

    /**
     * Number of times to attempt the job on failure.
     * @var int
     */
    public int $tries = 3;

    /**
     * Backoff seconds between retry attempts.
     * @var array<int>
     */
    public array $backoff = [5, 10];

    public function __construct(private int $importLogId, private string $filePath)
    {
    }

    public function handle(ProductImportService $importService): void
    {
    
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $importLog = ImportLog::find($this->importLogId);

        if (!$importLog) {
            Log::error("ImportLog not found: {$this->importLogId}");
            return;
        }

        try {
            // Set SQLite pragmas on this connection to reduce locking issues
            try {
                DB::statement('PRAGMA journal_mode = ' . (config('database.connections.sqlite.journal_mode') ? config('database.connections.sqlite.journal_mode') : 'WAL'));
            } catch (\Exception $e) {
                // ignore if not sqlite or already set
            }

            try {
                $busy = (int) (config('database.connections.sqlite.busy_timeout') ?? 5000);
                DB::statement("PRAGMA busy_timeout = {$busy}");
            } catch (\Exception $e) {
                // ignore if not supported
            }

            $importService->importFromCsvBackground($this->filePath, $importLog);
        } catch (\Exception $e) {
            Log::error('Import job failed: ' . $e->getMessage());
            // Re-throw so the queue worker can retry according to $tries/$backoff
            throw $e;
        }
    }
}
