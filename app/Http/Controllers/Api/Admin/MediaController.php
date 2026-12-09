<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadBannerImageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    public function uploadImage(UploadBannerImageRequest $request): JsonResponse
    {
        $folder = match ($request->input('folder')) {
            'banners' => 'banners',
            'products' => 'catalog/products',
            'combos' => 'catalog/combos',
            'addons' => 'catalog/addons',
            default => 'catalog',
        };

        $path = $request->file('image')->store($folder, 'public');
        $host = rtrim($request->getSchemeAndHttpHost(), '/');
        $url = $host !== ''
            ? $host.'/storage/'.ltrim($path, '/')
            : Storage::disk('public')->url($path);

        return response()->json([
            'message' => 'Image uploaded successfully.',
            'data' => [
                'path' => $path,
                'url' => $url,
            ],
        ], 201);
    }
}
