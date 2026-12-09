<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBannerRequest;
use App\Http\Requests\Admin\UpdateBannerRequest;
use App\Http\Requests\Admin\UploadBannerImageRequest;
use App\Services\Admin\BannerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class BannerController extends Controller
{
    public function __construct(private readonly BannerService $bannerService) {}

    public function index(): JsonResponse
    {
        $banners = $this->bannerService->listBanners();

        return response()->json([
            'data' => $banners,
            'meta' => [
                'total' => count($banners),
            ],
        ]);
    }

    public function show(int $bannerId): JsonResponse
    {
        return response()->json([
            'data' => $this->bannerService->getBanner($bannerId),
        ]);
    }

    public function store(StoreBannerRequest $request): JsonResponse
    {
        $banner = $this->bannerService->createBanner($request->validated());

        return response()->json([
            'message' => "Created \"{$banner['banner_title']}\".",
            'data' => $banner,
        ], 201);
    }

    public function update(UpdateBannerRequest $request, int $bannerId): JsonResponse
    {
        $validated = $request->validated();
        $banner = $this->bannerService->updateBanner($bannerId, $validated);
        $published = (bool) ($validated['is_active'] ?? false);

        return response()->json([
            'message' => $published
                ? "Saved and published \"{$banner['banner_title']}\" to the Customer Homepage!"
                : "Saved changes to \"{$banner['banner_title']}\".",
            'data' => $banner,
        ]);
    }

    public function activate(int $bannerId): JsonResponse
    {
        $banner = $this->bannerService->activateBanner($bannerId);

        return response()->json([
            'message' => "\"{$banner['banner_title']}\" is now live on the Homepage!",
            'data' => $banner,
        ]);
    }

    public function destroy(int $bannerId): JsonResponse
    {
        $result = $this->bannerService->deleteBanner($bannerId);

        return response()->json([
            'message' => 'Banner campaign deleted successfully.',
            'data' => $result,
        ]);
    }

    public function uploadImage(UploadBannerImageRequest $request): JsonResponse
    {
        $path = $request->file('image')->store('banners', 'public');
        $host = rtrim($request->getSchemeAndHttpHost(), '/');
        $url = $host !== ''
            ? $host.'/storage/'.ltrim($path, '/')
            : Storage::disk('public')->url($path);

        return response()->json([
            'message' => 'Banner image uploaded successfully.',
            'data' => [
                'path' => $path,
                'url' => $url,
            ],
        ], 201);
    }
}
