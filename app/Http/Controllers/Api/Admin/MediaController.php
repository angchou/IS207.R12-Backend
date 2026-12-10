<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadBannerImageRequest;
use App\Services\Storage\MediaStorageService;
use Illuminate\Http\JsonResponse;

class MediaController extends Controller
{
    public function __construct(private readonly MediaStorageService $mediaStorageService) {}

    public function uploadImage(UploadBannerImageRequest $request): JsonResponse
    {
        $folder = match ($request->input('folder')) {
            'banners' => 'banners',
            'products' => 'catalog/products',
            'combos' => 'catalog/combos',
            'addons' => 'catalog/addons',
            default => 'catalog',
        };

        $stored = $this->mediaStorageService->storeUploadedImage(
            $request->file('image'),
            $folder,
            $request
        );

        return response()->json([
            'message' => 'Image uploaded successfully.',
            'data' => $stored,
        ], 201);
    }
}
