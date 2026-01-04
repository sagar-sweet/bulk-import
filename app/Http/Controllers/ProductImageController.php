<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Upload;
use App\Services\ImageProcessingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ProductImageController extends Controller
{
    public function __construct(
        private ImageProcessingService $imageService
    ) {}


    public function setPrimaryImage(Request $request, Product $product): JsonResponse
    {
        $validated = $request->validate([
            'upload_id' => ['required', 'uuid', 'exists:uploads,id'],
        ]);

        try {
            return DB::transaction(function () use ($product, $validated) {
                $product = Product::where('id', $product->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $upload = Upload::where('id', $validated['upload_id'])
                    ->where('status', 'completed')
                    ->firstOrFail();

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

                $wasAlreadyPrimary = $product->primary_image_id === $image->id;
                
                if (!$wasAlreadyPrimary) {
                    $product->update(['primary_image_id' => $image->id]);
                }

                return response()->json([
                    'success' => true,
                    'message' => $wasAlreadyPrimary ? 'Image is already the primary image' : 'Primary image set successfully',
                    'data' => [
                        'product_id' => $product->id,
                        'image_id' => $image->id,
                        'was_already_primary' => $wasAlreadyPrimary,
                    ],
                ], 200);
            });

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to set primary image',
                'error' => $e->getMessage(),
            ], 422);
        }
    }
}