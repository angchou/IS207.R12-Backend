<?php

namespace App\Services\Storage;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MediaStorageService
{
    /**
     * Store an uploaded image in Supabase Storage when configured,
     * falling back to Laravel's local public disk for local dev and tests.
     *
     * @return array{path: string, url: string}
     */
    public function storeUploadedImage(UploadedFile $file, string $folder, Request $request): array
    {
        $supabaseUrl = rtrim((string) config('services.supabase.url', ''), '/');
        $serviceKey = trim((string) config('services.supabase.service_role_key', ''));
        $bucket = trim((string) config('services.supabase.bucket', 'logicfood-media'), '/');

        if ($supabaseUrl !== '' && $serviceKey !== '' && ! app()->runningUnitTests()) {
            $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
            $filename = Str::uuid()->toString().'.'.$extension;
            $objectPath = trim($folder, '/').'/'.$filename;
            $endpoint = "{$supabaseUrl}/storage/v1/object/{$bucket}/{$objectPath}";

            try {
                $contents = file_get_contents($file->getRealPath());
                if ($contents !== false) {
                    $response = Http::withHeaders([
                        'Authorization' => "Bearer {$serviceKey}",
                        'apikey' => $serviceKey,
                        'x-upsert' => 'true',
                    ])
                        ->withBody($contents, $file->getMimeType() ?: 'application/octet-stream')
                        ->timeout(15)
                        ->post($endpoint);

                    if ($response->successful()) {
                        return [
                            'path' => $objectPath,
                            'url' => "{$supabaseUrl}/storage/v1/object/public/{$bucket}/{$objectPath}",
                        ];
                    }

                    Log::warning('Supabase Storage upload failed; falling back to local public disk.', [
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                }
            } catch (Throwable $e) {
                Log::warning('Supabase Storage exception; falling back to local public disk.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $path = $file->store($folder, 'public');
        $host = rtrim($request->getSchemeAndHttpHost(), '/');
        $url = $host !== ''
            ? $host.'/storage/'.ltrim($path, '/')
            : Storage::disk('public')->url($path);

        return [
            'path' => $path,
            'url' => $url,
        ];
    }
}
