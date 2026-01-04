<?php

namespace App\Services;

use App\Models\Image;
use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;

class ImageProcessingService
{
    private const VARIANT_SIZES = [256, 512, 1024];
    private const VARIANTS_DIRECTORY = 'uploads/variants';
    private const JPEG_QUALITY = 85;

    
    public function processUploadToImage(Upload $upload): Image
    {
        if (!$upload->isComplete()) {
            throw new \Exception('Upload must be completed before processing');
        }

        if ($upload->image) {
            return $upload->image;
        }

        return DB::transaction(function () use ($upload) {
            $originalPath = Storage::disk('local')->path($upload->storage_path);

            if (!file_exists($originalPath)) {
                throw new \Exception('Original file not found');
            }

            $originalImage = InterventionImage::read($originalPath);
            $width = $originalImage->width();
            $height = $originalImage->height();
            $format = $this->detectImageFormat($originalPath);

            $image = Image::create([
                'upload_id' => $upload->id,
                'original_path' => $upload->storage_path,
                'original_width' => $width,
                'original_height' => $height,
                'format' => $format,
            ]);

            
            $this->generateVariants($upload, $image, $originalPath);

            return $image->fresh();
        });
    }

    private function generateVariants(Upload $upload, Image $image, string $originalPath): void
    {
        Storage::disk('local')->makeDirectory(self::VARIANTS_DIRECTORY . '/' . $upload->id);

        foreach (self::VARIANT_SIZES as $size) {
            $variantPath = $this->generateVariant($upload, $originalPath, $size);
            
            $fieldName = "variant_{$size}_path";
            $image->$fieldName = $variantPath;
        }

        $image->save();
    }

    
    private function generateVariant(Upload $upload, string $originalPath, int $maxSize): string
    {
        $variantPath = self::VARIANTS_DIRECTORY . '/' . $upload->id . '/' . $maxSize . '.jpg';
        $fullVariantPath = Storage::disk('local')->path($variantPath);

        $image = InterventionImage::read($originalPath);

        $currentWidth = $image->width();
        $currentHeight = $image->height();

    
        if ($currentWidth > $currentHeight) {
            $newWidth = min($maxSize, $currentWidth);
            $newHeight = (int) round(($newWidth / $currentWidth) * $currentHeight);
        } else {
            $newHeight = min($maxSize, $currentHeight);
            $newWidth = (int) round(($newHeight / $currentHeight) * $currentWidth);
        }

       
        if ($currentWidth > $maxSize || $currentHeight > $maxSize) {
            $image->scale(width: $newWidth, height: $newHeight);
        }

        $image->toJpeg(quality: self::JPEG_QUALITY)->save($fullVariantPath);

        return $variantPath;
    }

    private function detectImageFormat(string $path): string
    {
        $imageInfo = getimagesize($path);
        
        if ($imageInfo === false) {
            return 'unknown';
        }

        return match ($imageInfo[2]) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
            default => 'unknown',
        };
    }


    public function deleteImageFiles(Image $image): void
    {
      
        if ($image->original_path && Storage::disk('local')->exists($image->original_path)) {
            Storage::disk('local')->delete($image->original_path);
        }


        $variantsDir = self::VARIANTS_DIRECTORY . '/' . $image->upload_id;
        if (Storage::disk('local')->exists($variantsDir)) {
            Storage::disk('local')->deleteDirectory($variantsDir);
        }
    }
}