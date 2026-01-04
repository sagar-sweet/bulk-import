<?php

namespace Tests\Unit;

use App\Models\Upload;
use App\Models\Image;
use App\Services\ImageProcessingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image as InterventionImage;
use Tests\TestCase;

class ImageProcessingServiceTest extends TestCase
{
    use RefreshDatabase;

    private ImageProcessingService $imageService;

    protected function setUp(): void
    {
        parent::setUp();
        
        Storage::fake('local');
        $this->imageService = new ImageProcessingService();
    }

    /** @test */
    public function it_generates_three_variant_sizes_maintaining_aspect_ratio(): void
    {
        
        $originalWidth = 1200;
        $originalHeight = 800;
        $aspectRatio = $originalWidth / $originalHeight; 

        $image = InterventionImage::create($originalWidth, $originalHeight);
        $image->fill('rgb(100, 150, 200)');
        
        $uploadId = (string)\Illuminate\Support\Str::uuid();
        $originalPath = "uploads/original/{$uploadId}.jpg";
        
        Storage::disk('local')->makeDirectory('uploads/original');
        $fullPath = Storage::disk('local')->path($originalPath);
        $image->toJpeg(85)->save($fullPath);

        $upload = Upload::create([
            // 'id' => $uploadId,
            'original_filename' => 'test-image.jpg',
            'mime_type' => 'image/jpeg',
            'total_size' => filesize($fullPath),
            'uploaded_size' => filesize($fullPath),
            'checksum_sha256' => hash_file('sha256', $fullPath),
            'storage_path' => $originalPath,
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        $uploadId = (string) $upload->id;
        $processedImage = $this->imageService->processUploadToImage($upload);

        $this->assertInstanceOf(Image::class, $processedImage);
        $this->assertEquals($uploadId,(string) $processedImage->upload_id);
        $this->assertEquals($originalWidth, $processedImage->original_width);
        $this->assertEquals($originalHeight, $processedImage->original_height);

        $this->assertNotNull($processedImage->variant_256_path);
        $this->assertNotNull($processedImage->variant_512_path);
        $this->assertNotNull($processedImage->variant_1024_path);

     
        $this->assertTrue(Storage::disk('local')->exists($processedImage->variant_256_path));
        $this->assertTrue(Storage::disk('local')->exists($processedImage->variant_512_path));
        $this->assertTrue(Storage::disk('local')->exists($processedImage->variant_1024_path));

        
        $variant256 = InterventionImage::read(
            Storage::disk('local')->path($processedImage->variant_256_path)
        );
        $this->assertLessThanOrEqual(256, $variant256->width());
        $this->assertLessThanOrEqual(256, $variant256->height());
        $this->assertEqualsWithDelta(
            $aspectRatio, 
            $variant256->width() / $variant256->height(),
            0.01,
            'Aspect ratio should be maintained in 256px variant'
        );

        $variant512 = InterventionImage::read(
            Storage::disk('local')->path($processedImage->variant_512_path)
        );
        $this->assertLessThanOrEqual(512, $variant512->width());
        $this->assertLessThanOrEqual(512, $variant512->height());
        $this->assertEqualsWithDelta(
            $aspectRatio,
            $variant512->width() / $variant512->height(),
            0.01,
            'Aspect ratio should be maintained in 512px variant'
        );
    }

   
    public function it_is_idempotent_when_processing_same_upload_twice(): void
    {
       
        $image = InterventionImage::create(800, 600);
        $image->fill('rgb(200, 100, 50)');
        
        $uploadId = \Illuminate\Support\Str::uuid();
        $originalPath = "uploads/original/{$uploadId}.jpg";
        
        Storage::disk('local')->makeDirectory('uploads/original');
        $fullPath = Storage::disk('local')->path($originalPath);
        $image->toJpeg(85)->save($fullPath);

        $upload = Upload::create([
            // 'id' => $uploadId,
            'original_filename' => 'test.jpg',
            'mime_type' => 'image/jpeg',
            'total_size' => filesize($fullPath),
            'uploaded_size' => filesize($fullPath),
            'checksum_sha256' => hash_file('sha256', $fullPath),
            'storage_path' => $originalPath,
            'status' => 'completed',
            'completed_at' => now(),
        ]);
        $uploadId = (string)$upload->id;

       
        $firstImage = $this->imageService->processUploadToImage($upload);
        $secondImage = $this->imageService->processUploadToImage($upload);

        $this->assertEquals($firstImage->id, $secondImage->id);
        $this->assertEquals(1, Image::where('upload_id', $uploadId)->count());
    }
}