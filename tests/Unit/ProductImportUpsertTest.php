<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Services\ProductImportService;
use App\Services\ImageProcessingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductImportUpsertTest extends TestCase
{
    use RefreshDatabase;

    private ProductImportService $importService;

    protected function setUp(): void
    {
        parent::setUp();
        
        Storage::fake('local');
        
        $imageService = $this->createMock(ImageProcessingService::class);
        $this->importService = new ProductImportService($imageService);
    }

    /** @test */
    public function it_creates_new_product_on_first_import(): void
    {
        // Arrange
        $csvContent = "sku,name,price_cents,description\n";
        $csvContent .= "TEST-001,Test Product,1999,Test Description\n";
        
        Storage::disk('local')->put('test-import.csv', $csvContent);

        // Act
        $importLog = $this->importService->importFromCsv('test-import.csv');

        // Assert
        $this->assertEquals(1, $importLog->total_rows);
        $this->assertEquals(1, $importLog->imported_rows);
        $this->assertEquals(0, $importLog->updated_rows);
        $this->assertEquals(0, $importLog->invalid_rows);
        $this->assertEquals(0, $importLog->duplicate_rows);

        $this->assertDatabaseHas('products', [
            'sku' => 'TEST-001',
            'name' => 'Test Product',
            'price_cents' => 1999,
            'description' => 'Test Description',
        ]);
    }

    /** @test */
    public function it_updates_existing_product_on_second_import(): void
    {
        // Arrange - Create initial product
        Product::create([
            'sku' => 'TEST-001',
            'name' => 'Original Name',
            'price_cents' => 1000,
            'description' => 'Original Description',
        ]);

        // Import updated data
        $csvContent = "sku,name,price_cents,description\n";
        $csvContent .= "TEST-001,Updated Name,2999,Updated Description\n";
        
        Storage::disk('local')->put('test-import.csv', $csvContent);

        // Act
        $importLog = $this->importService->importFromCsv('test-import.csv');

        // Assert
        $this->assertEquals(1, $importLog->total_rows);
        $this->assertEquals(0, $importLog->imported_rows);
        $this->assertEquals(1, $importLog->updated_rows);

        $this->assertDatabaseHas('products', [
            'sku' => 'TEST-001',
            'name' => 'Updated Name',
            'price_cents' => 2999,
            'description' => 'Updated Description',
        ]);

        // Ensure only one product exists with this SKU
        $this->assertEquals(1, Product::where('sku', 'TEST-001')->count());
    }

    /** @test */
    public function it_handles_invalid_rows_without_stopping_import(): void
    {
        // Arrange
        $csvContent = "sku,name,price_cents,description\n";
        $csvContent .= "VALID-001,Valid Product,1999,Description\n";
        $csvContent .= ",Invalid Product,2999,Missing SKU\n"; // Invalid - missing SKU
        $csvContent .= "VALID-002,,3999,Missing Name\n"; // Invalid - missing name
        $csvContent .= "VALID-003,Another Valid,abc,Invalid Price\n"; // Invalid - non-numeric price
        $csvContent .= "VALID-004,Valid Product 2,4999,Description 2\n";
        
        Storage::disk('local')->put('test-import.csv', $csvContent);

        // Act
        $importLog = $this->importService->importFromCsv('test-import.csv');

        // Assert
        $this->assertEquals(5, $importLog->total_rows);
        $this->assertEquals(2, $importLog->imported_rows); // VALID-001 and VALID-004
        $this->assertEquals(3, $importLog->invalid_rows);
        $this->assertEquals(0, $importLog->duplicate_rows);

        $this->assertDatabaseHas('products', ['sku' => 'VALID-001']);
        $this->assertDatabaseHas('products', ['sku' => 'VALID-004']);
        $this->assertDatabaseMissing('products', ['sku' => 'VALID-002']);
    }

    /** @test */
    public function it_counts_duplicate_skus_within_same_csv(): void
    {
        // Arrange
        $csvContent = "sku,name,price_cents,description\n";
        $csvContent .= "DUP-001,First Occurrence,1999,Description 1\n";
        $csvContent .= "DUP-001,Second Occurrence,2999,Description 2\n";
        $csvContent .= "DUP-001,Third Occurrence,3999,Description 3\n";
        $csvContent .= "UNIQUE-001,Unique Product,4999,Description 4\n";
        
        Storage::disk('local')->put('test-import.csv', $csvContent);

        // Act
        $importLog = $this->importService->importFromCsv('test-import.csv');

        // Assert
        $this->assertEquals(4, $importLog->total_rows);
        $this->assertEquals(2, $importLog->imported_rows); // DUP-001 (first) and UNIQUE-001
        $this->assertEquals(2, $importLog->duplicate_rows); // DUP-001 (second and third)

        // Only first occurrence should be imported
        $this->assertEquals(1, Product::where('sku', 'DUP-001')->count());
        $this->assertDatabaseHas('products', [
            'sku' => 'DUP-001',
            'name' => 'First Occurrence',
        ]);
    }

    /** @test */
    public function it_handles_missing_required_columns_gracefully(): void
    {
        // Arrange - CSV missing 'description' column
        $csvContent = "sku,name,price_cents\n";
        $csvContent .= "TEST-001,Product 1,1999\n";
        $csvContent .= "TEST-002,Product 2,2999\n";
        
        Storage::disk('local')->put('test-import.csv', $csvContent);

        // Act
        $importLog = $this->importService->importFromCsv('test-import.csv');

        // Assert
        $this->assertEquals(2, $importLog->total_rows);
        $this->assertEquals(0, $importLog->imported_rows);
        $this->assertEquals(2, $importLog->invalid_rows);
        
        $this->assertArrayHasKey('missing_columns', $importLog->invalid_details);
        $this->assertContains('description', $importLog->invalid_details['missing_columns']);
    }
}