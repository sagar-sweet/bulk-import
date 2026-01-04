<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class GenerateMockProductsCsv extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'generate:products-csv {rows=10000} {--with-images}';
    protected $description = 'Generate mock products CSV file with specified number of rows';

    /**
     * Execute the console command.
     */
    public function handle()
    {
       $rows = (int) $this->argument('rows');
        $withImages = $this->option('with-images');

        $this->info("Generating CSV with {$rows} product rows...");

        $filename = 'mock-products-' . $rows . '-' . now()->format('Y-m-d-His') . '.csv';
        $path = 'imports/' . $filename;

        Storage::disk('local')->makeDirectory('imports');
        $fullPath = Storage::disk('local')->path($path);

        $file = fopen($fullPath, 'w');

        // Write header
        fputcsv($file, ['sku', 'name', 'price_cents', 'description', 'primary_upload_id']);

        // Generate rows
        for ($i = 1; $i <= $rows; $i++) {
            $sku = 'SKU-' . str_pad($i, 8, '0', STR_PAD_LEFT);
            $name = $this->generateProductName($i);
            $priceCents = rand(100, 99999);
            $description = $this->generateDescription($i);
            $uploadId = $withImages ? '' : '';

            fputcsv($file, [$sku, $name, $priceCents, $description, $uploadId]);

            if ($i % 1000 === 0) {
                $this->info("Generated {$i} rows...");
            }
        }

        fclose($file);

        $this->info("✅ CSV generated successfully!");
        $this->info("📁 Location: storage/app/{$path}");
        $this->info("📊 Total rows: {$rows}");

        return self::SUCCESS;
    }

    private function generateProductName(int $index): string
    {
        $adjectives = ['Premium', 'Luxury', 'Professional', 'Classic', 'Modern', 'Vintage', 'Deluxe', 'Essential'];
        $products = ['Laptop', 'Monitor', 'Keyboard', 'Mouse', 'Headphones', 'Camera', 'Speaker', 'Tablet'];
        
        $adj = $adjectives[$index % count($adjectives)];
        $prod = $products[($index * 3) % count($products)];
        
        return "{$adj} {$prod} Model-{$index}";
    }

    private function generateDescription(int $index): string
    {
        $descriptions = [
            'High-quality product with advanced features',
            'Designed for professionals and enthusiasts',
            'Perfect combination of style and functionality',
            'Industry-leading performance and reliability',
            'Engineered with precision and attention to detail',
        ];

        return $descriptions[$index % count($descriptions)];
    }
}
