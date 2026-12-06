<?php

namespace App\Services\Admin;

use App\Models\Banner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BannerService
{
    private const VERSION_KEY = 'customer:banner:version';

    private const TTL_SECONDS = 300;

    /**
     * List all banner campaigns ordered with active banner first.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listBanners(): array
    {
        return Banner::query()
            ->orderByDesc('is_active')
            ->orderBy('banner_id')
            ->get()
            ->map(fn (Banner $banner): array => $this->formatBanner($banner))
            ->all();
    }

    /**
     * Get a single banner campaign by ID.
     *
     * @return array<string, mixed>
     */
    public function getBanner(int $bannerId): array
    {
        $banner = Banner::find($bannerId);
        if ($banner === null) {
            abort(404, 'Banner campaign not found.');
        }

        return $this->formatBanner($banner);
    }

    /**
     * Get the currently active banner campaign cached with an ETag for the Customer Homepage.
     *
     * @return array{data: array<string, mixed>|null, etag: string}
     */
    public function getActiveBannerCached(): array
    {
        $version = $this->getCacheVersion();

        return Cache::remember("customer:active_banner:v{$version}", self::TTL_SECONDS, function (): array {
            $banner = Banner::query()
                ->where('is_active', true)
                ->orderBy('banner_id')
                ->first();

            if ($banner === null) {
                $banner = Banner::query()->orderBy('banner_id')->first();
            }

            $formatted = $banner !== null ? $this->formatBanner($banner) : null;
            $etag = '"'.md5((string) json_encode($formatted)).'"';

            return [
                'data' => $formatted,
                'etag' => $etag,
            ];
        });
    }

    /**
     * Create a new banner campaign.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createBanner(array $payload): array
    {
        $attributes = $this->normalizeBannerAttributes($payload);

        $banner = DB::transaction(function () use ($attributes): Banner {
            $hasAnyBanner = Banner::query()->lockForUpdate()->exists();
            $shouldActivate = (bool) ($attributes['is_active'] ?? false) || ! $hasAnyBanner;
            $attributes['is_active'] = $shouldActivate;

            if ($shouldActivate) {
                Banner::query()->where('is_active', true)->update(['is_active' => false]);
            }

            return Banner::create($attributes);
        });

        $this->invalidateCache();

        return $this->formatBanner($banner);
    }

    /**
     * Update an existing banner campaign; optionally publish as the active banner.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateBanner(int $bannerId, array $payload): array
    {
        $banner = DB::transaction(function () use ($bannerId, $payload): Banner {
            $existing = Banner::where('banner_id', $bannerId)->lockForUpdate()->first();
            if ($existing === null) {
                abort(404, 'Banner campaign not found.');
            }

            $merged = array_merge($this->extractEditableAttributes($existing), $payload);
            $attributes = $this->normalizeBannerAttributes($merged);

            $requestedActive = array_key_exists('is_active', $payload)
                ? (bool) $payload['is_active']
                : (bool) $existing->is_active;

            if ($requestedActive) {
                Banner::query()
                    ->where('banner_id', '!=', $bannerId)
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
                $attributes['is_active'] = true;
            } elseif ($existing->is_active) {
                // Keep at least one active banner if this was the only active campaign
                $hasAnotherActive = Banner::query()
                    ->where('banner_id', '!=', $bannerId)
                    ->where('is_active', true)
                    ->exists();
                $attributes['is_active'] = ! $hasAnotherActive;
            } else {
                $attributes['is_active'] = false;
            }

            $existing->fill($attributes);
            $existing->save();
            $existing->refresh();

            return $existing;
        });

        $this->invalidateCache();

        return $this->formatBanner($banner);
    }

    /**
     * Atomically activate a specific banner campaign for the Customer Homepage.
     *
     * @return array<string, mixed>
     */
    public function activateBanner(int $bannerId): array
    {
        $banner = DB::transaction(function () use ($bannerId): Banner {
            $existing = Banner::where('banner_id', $bannerId)->lockForUpdate()->first();
            if ($existing === null) {
                abort(404, 'Banner campaign not found.');
            }

            Banner::query()
                ->where('banner_id', '!=', $bannerId)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $existing->is_active = true;
            $existing->save();
            $existing->refresh();

            return $existing;
        });

        $this->invalidateCache();

        return $this->formatBanner($banner);
    }

    /**
     * Delete a banner campaign while keeping at least one campaign in the system.
     *
     * @return array{deleted_id: int, active_banner_id: int|null}
     */
    public function deleteBanner(int $bannerId): array
    {
        $result = DB::transaction(function () use ($bannerId): array {
            $totalCount = Banner::query()->lockForUpdate()->count();
            $target = Banner::where('banner_id', $bannerId)->lockForUpdate()->first();

            if ($target === null) {
                abort(404, 'Banner campaign not found.');
            }

            if ($totalCount <= 1) {
                throw ValidationException::withMessages([
                    'banner_id' => ['At least one banner campaign must remain.'],
                ]);
            }

            $wasActive = (bool) $target->is_active;
            $target->delete();

            $activeBannerId = null;
            if ($wasActive) {
                $replacement = Banner::query()->orderBy('banner_id')->first();
                if ($replacement !== null) {
                    $replacement->is_active = true;
                    $replacement->save();
                    $activeBannerId = (int) $replacement->banner_id;
                }
            } else {
                $activeBannerId = Banner::query()->where('is_active', true)->value('banner_id');
                $activeBannerId = $activeBannerId !== null ? (int) $activeBannerId : null;
            }

            return [
                'deleted_id' => $bannerId,
                'active_banner_id' => $activeBannerId,
            ];
        });

        $this->invalidateCache();

        return $result;
    }

    public function invalidateCache(): void
    {
        $version = $this->getCacheVersion();
        Cache::forever(self::VERSION_KEY, $version + 1);
    }

    private function getCacheVersion(): int
    {
        $version = Cache::get(self::VERSION_KEY);
        if (! is_int($version) || $version < 1) {
            $version = 1;
            Cache::forever(self::VERSION_KEY, $version);
        }

        return $version;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeBannerAttributes(array $payload): array
    {
        $sourceType = strtoupper((string) ($payload['source_type'] ?? 'CUSTOM'));
        if (! in_array($sourceType, ['PRODUCT', 'COMBO', 'CUSTOM'], true)) {
            $sourceType = 'CUSTOM';
        }

        $productId = $sourceType === 'PRODUCT' && isset($payload['product_id']) ? (int) $payload['product_id'] : null;
        $productSizeId = $sourceType === 'PRODUCT' && isset($payload['product_size_id']) ? (int) $payload['product_size_id'] : null;
        $comboId = $sourceType === 'COMBO' && isset($payload['combo_id']) ? (int) $payload['combo_id'] : null;

        if ($productId !== null && $productSizeId !== null) {
            $belongs = DB::table('product_sizes')
                ->where('product_size_id', $productSizeId)
                ->where('product_id', $productId)
                ->exists();

            if (! $belongs) {
                throw ValidationException::withMessages([
                    'product_size_id' => ['Selected product size does not belong to the linked product.'],
                ]);
            }
        }

        return [
            'banner_title' => trim((string) ($payload['banner_title'] ?? 'New Banner Campaign')),
            'is_active' => (bool) ($payload['is_active'] ?? false),
            'source_type' => $sourceType,
            'product_id' => $productId,
            'product_size_id' => $productSizeId,
            'combo_id' => $comboId,
            'hero_badge' => trim((string) ($payload['hero_badge'] ?? '')),
            'headline_main' => trim((string) ($payload['headline_main'] ?? '')),
            'headline_highlight' => trim((string) ($payload['headline_highlight'] ?? '')),
            'headline_sub' => trim((string) ($payload['headline_sub'] ?? '')),
            'description' => isset($payload['description']) ? trim((string) $payload['description']) : null,
            'primary_cta_text' => trim((string) ($payload['primary_cta_text'] ?? 'Order Online Now')),
            'primary_cta_link' => trim((string) ($payload['primary_cta_link'] ?? '#menu-section')),
            'secondary_cta_text' => trim((string) ($payload['secondary_cta_text'] ?? 'View Deals & Combos')),
            'secondary_cta_link' => trim((string) ($payload['secondary_cta_link'] ?? '#hot-combos')),
            'delivery_subtext' => trim((string) ($payload['delivery_subtext'] ?? '25 Min Fast Delivery')),
            'quality_subtext' => trim((string) ($payload['quality_subtext'] ?? '100% Fresh Ingredients')),
            'featured_badge' => trim((string) ($payload['featured_badge'] ?? 'Featured Today')),
            'featured_name' => trim((string) ($payload['featured_name'] ?? '')),
            'image' => isset($payload['image']) && trim((string) $payload['image']) !== '' ? trim((string) $payload['image']) : null,
            'price' => round((float) ($payload['price'] ?? 0), 2),
            'original_price' => round((float) ($payload['original_price'] ?? 0), 2),
            'tag' => strtolower(trim((string) ($payload['tag'] ?? 'hot'))),
            'status' => strtoupper(trim((string) ($payload['status'] ?? 'AVAILABLE'))),
            'review_count' => max(0, (int) ($payload['review_count'] ?? 0)),
            'total_rating' => max(0, (int) ($payload['total_rating'] ?? 0)),
            'top_promo_enabled' => (bool) ($payload['top_promo_enabled'] ?? true),
            'top_promo_text' => isset($payload['top_promo_text']) ? trim((string) $payload['top_promo_text']) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractEditableAttributes(Banner $banner): array
    {
        return [
            'banner_title' => $banner->banner_title,
            'is_active' => $banner->is_active,
            'source_type' => $banner->source_type,
            'product_id' => $banner->product_id,
            'product_size_id' => $banner->product_size_id,
            'combo_id' => $banner->combo_id,
            'hero_badge' => $banner->hero_badge,
            'headline_main' => $banner->headline_main,
            'headline_highlight' => $banner->headline_highlight,
            'headline_sub' => $banner->headline_sub,
            'description' => $banner->description,
            'primary_cta_text' => $banner->primary_cta_text,
            'primary_cta_link' => $banner->primary_cta_link,
            'secondary_cta_text' => $banner->secondary_cta_text,
            'secondary_cta_link' => $banner->secondary_cta_link,
            'delivery_subtext' => $banner->delivery_subtext,
            'quality_subtext' => $banner->quality_subtext,
            'featured_badge' => $banner->featured_badge,
            'featured_name' => $banner->featured_name,
            'image' => $banner->image,
            'price' => $banner->price,
            'original_price' => $banner->original_price,
            'tag' => $banner->tag,
            'status' => $banner->status,
            'review_count' => $banner->review_count,
            'total_rating' => $banner->total_rating,
            'top_promo_enabled' => $banner->top_promo_enabled,
            'top_promo_text' => $banner->top_promo_text,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatBanner(Banner $banner): array
    {
        $updatedAt = $banner->updated_at !== null
            ? CarbonImmutable::parse($banner->updated_at->toDateTimeString())
            : CarbonImmutable::now();

        return [
            'banner_id' => (int) $banner->banner_id,
            'banner_title' => (string) $banner->banner_title,
            'is_active' => (bool) $banner->is_active,
            'source_type' => (string) $banner->source_type,
            'product_id' => $banner->product_id !== null ? (int) $banner->product_id : null,
            'product_size_id' => $banner->product_size_id !== null ? (int) $banner->product_size_id : null,
            'combo_id' => $banner->combo_id !== null ? (int) $banner->combo_id : null,
            'hero_badge' => (string) $banner->hero_badge,
            'headline_main' => (string) $banner->headline_main,
            'headline_highlight' => (string) $banner->headline_highlight,
            'headline_sub' => (string) $banner->headline_sub,
            'description' => $banner->description ?? '',
            'primary_cta_text' => (string) $banner->primary_cta_text,
            'primary_cta_link' => (string) $banner->primary_cta_link,
            'secondary_cta_text' => (string) $banner->secondary_cta_text,
            'secondary_cta_link' => (string) $banner->secondary_cta_link,
            'delivery_subtext' => (string) $banner->delivery_subtext,
            'quality_subtext' => (string) $banner->quality_subtext,
            'featured_badge' => (string) $banner->featured_badge,
            'featured_name' => (string) $banner->featured_name,
            'image' => $banner->image ?? '',
            'price' => round((float) $banner->price, 2),
            'original_price' => round((float) $banner->original_price, 2),
            'tag' => (string) $banner->tag,
            'status' => (string) $banner->status,
            'review_count' => (int) $banner->review_count,
            'total_rating' => (int) $banner->total_rating,
            'top_promo_enabled' => (bool) $banner->top_promo_enabled,
            'top_promo_text' => $banner->top_promo_text ?? '',
            'updated_at' => $updatedAt->format('M d, Y H:i'),
            'updated_at_iso' => $updatedAt->toISOString(),
        ];
    }
}
