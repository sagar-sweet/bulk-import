<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

class GenerateMockImages extends Command
{
    protected $signature = 'generate:mock-images {count=100}';
    protected $description = 'Generate mock images for testing';

   public function handle(): int
    {
        $count = (int) $this->argument('count');

        $this->info("Generating {$count} mock images...");

        Storage::disk('local')->makeDirectory('mock-images');

        for ($i = 1; $i <= $count; $i++) {
            $this->generateImage($i);

            if ($i % 10 === 0) {
                $this->info("Generated {$i} images...");
            }
        }

        $this->info("✅ Generated {$count} mock images!");
        $this->info("📁 Location: storage/app/mock-images/");

        return self::SUCCESS;
    }

    private function generateImage(int $index): void
    {
        $width = rand(800, 2000);
        $height = rand(600, 1500);

        $image = Image::create($width, $height);
        
        $r = rand(100, 255);
        $g = rand(100, 255);
        $b = rand(100, 255);
        
        $image->fill("rgb({$r}, {$g}, {$b})");

        $image->text("Image #{$index}", $width / 2, $height / 2, function ($font) {
            $font->size(48);
            $font->color('#ffffff');
            $font->align('center');
            $font->valign('middle');
        });

        $filename = "image-{$index}.jpg";
        $path = Storage::disk('local')->path('mock-images/' . $filename);
        
        $image->toJpeg(85)->save($path);
    }
}
