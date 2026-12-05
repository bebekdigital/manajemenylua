<?php

namespace App\Services;

use App\Models\RppAiSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Generates educational illustrations via Cloudflare Workers AI Free Tier
 * and stores/optimizes local Modul Ajar images on the private 'local' disk.
 */
class ModulAjarImageService
{
    public const STORAGE_DIR = 'modul-ajar-images';

    public const ROUTE_PREFIX = '/pembelajaran/perangkat/rpp/images/';

    /**
     * Catalog of recommended Cloudflare Workers AI image models.
     *
     * @return array<string, array{label: string, steps: int, est_neurons: int, note: string}>
     */
    public static function modelsCatalog(): array
    {
        return [
            '@cf/black-forest-labs/flux-1-schnell' => [
                'label' => 'FLUX.1 Schnell (Disarankan — Paling Tajam & Cepat)',
                'steps' => 4,
                'est_neurons' => 173,
                'note' => 'Kualitas ilustrasi terbaik; ~50+ gambar/hari di Free Tier (10.000 Neurons).',
            ],
            '@cf/bytedance/stable-diffusion-xl-lightning' => [
                'label' => 'SDXL Lightning (Sangat Cepat)',
                'steps' => 4,
                'est_neurons' => 110,
                'note' => 'Cepat untuk ilustrasi umum & sketsa materi.',
            ],
            '@cf/stabilityai/stable-diffusion-xl-base-1.0' => [
                'label' => 'Stable Diffusion XL Base 1.0',
                'steps' => 12,
                'est_neurons' => 250,
                'note' => 'Model klasik SDXL; waktu generate sedikit lebih lama.',
            ],
        ];
    }

    /**
     * Generate an illustration via Cloudflare Workers AI and store it locally.
     *
     * @return array{filename: string, url: string, model: string, size_bytes: int}
     */
    public function generateFromPrompt(RppAiSetting $setting, string $prompt, ?string $caption = null): array
    {
        $accountId = trim((string) $setting->cf_account_id);
        $apiToken = trim((string) ($setting->getDecryptedCfApiToken() ?? ''));

        if ($accountId === '' || $apiToken === '') {
            throw new RuntimeException('Account ID atau API Token Cloudflare belum diatur pada tab Pengaturan AI.');
        }

        $model = $this->resolveModel($setting->image_model);
        $rawBytes = $this->requestCloudflareImage($accountId, $apiToken, $model, $prompt);
        $saved = $this->storeNormalizedImageBytes($rawBytes);
        $saved['model'] = $model;

        return $saved;
    }

    /**
     * Store a manually uploaded image (JPEG/PNG/WEBP) after resizing and compressing.
     *
     * @return array{filename: string, url: string, size_bytes: int}
     */
    public function storeUploadedImage(UploadedFile $file): array
    {
        $raw = @file_get_contents($file->getRealPath());
        if (! is_string($raw) || $raw === '') {
            throw new RuntimeException('Berkas gambar yang diunggah tidak dapat dibaca.');
        }

        return $this->storeNormalizedImageBytes($raw);
    }

    /**
     * Validate Cloudflare Account ID + API Token + model by running a tiny smoke generation.
     *
     * @return array{ok: bool, model: string, message: string}
     */
    public function testConnection(string $accountId, string $apiToken, ?string $model = null): array
    {
        $resolvedModel = $this->resolveModel($model);
        $bytes = $this->requestCloudflareImage(
            trim($accountId),
            trim($apiToken),
            $resolvedModel,
            'Minimalist flat vector illustration of an open book and pencil on light cream background, clean educational icon, no text labels'
        );

        if (strlen($bytes) < 500) {
            throw new RuntimeException('Respons gambar dari Cloudflare Workers AI tidak valid.');
        }

        return [
            'ok' => true,
            'model' => $resolvedModel,
            'message' => 'Koneksi Cloudflare Workers AI Image berhasil & siap digunakan.',
        ];
    }

    /**
     * Safely resolve a Modul Ajar image URL or filename to a verified local filesystem path.
     */
    public static function resolveLocalPath(string $urlOrFilename): ?string
    {
        $trimmed = trim($urlOrFilename);
        if ($trimmed === '') {
            return null;
        }

        $pathPart = parse_url($trimmed, PHP_URL_PATH);
        $candidate = is_string($pathPart) ? basename($pathPart) : basename($trimmed);

        if (! preg_match('/^[a-zA-Z0-9_-]+\.(?:jpe?g|png|webp)$/', $candidate)) {
            return null;
        }

        $relative = self::STORAGE_DIR.'/'.$candidate;
        $disk = Storage::disk('local');
        if (! $disk->exists($relative)) {
            return null;
        }

        return $disk->path($relative);
    }

    private function resolveModel(?string $configured): string
    {
        $trimmed = trim((string) $configured);
        if ($trimmed !== '') {
            return $trimmed;
        }

        return '@cf/black-forest-labs/flux-1-schnell';
    }

    private function requestCloudflareImage(string $accountId, string $apiToken, string $model, string $prompt): string
    {
        $cleanPrompt = trim(preg_replace('/\s+/', ' ', $prompt) ?? $prompt);
        if ($cleanPrompt === '') {
            throw new RuntimeException('Prompt gambar tidak boleh kosong.');
        }

        // Enforce clean no-text guidance to prevent garbled AI lettering on classroom diagrams
        if (! str_contains(strtolower($cleanPrompt), 'no text')) {
            $cleanPrompt .= ', clean educational textbook illustration, no text, no letters, no watermark';
        }

        $url = sprintf(
            'https://api.cloudflare.com/client/v4/accounts/%s/ai/run/%s',
            rawurlencode($accountId),
            ltrim($model, '/')
        );

        $catalog = self::modelsCatalog();
        $steps = $catalog[$model]['steps'] ?? 4;

        $payload = str_contains($model, 'flux')
            ? ['prompt' => $cleanPrompt, 'steps' => min(8, max(2, $steps))]
            : ['prompt' => $cleanPrompt, 'num_steps' => min(20, max(4, $steps))];

        @set_time_limit(65);

        try {
            $response = Http::timeout(45)
                ->withToken($apiToken)
                ->post($url, $payload);
        } catch (\Throwable $e) {
            throw new RuntimeException('Gagal menghubungi Cloudflare Workers AI: '.$e->getMessage());
        }

        if (! $response->successful()) {
            $cfErrors = $response->json('errors.0.message') ?: $response->json('error') ?: ('HTTP '.$response->status());
            if ($response->status() === 429) {
                throw new RuntimeException("Kuota harian Neurons Cloudflare Workers AI sedang penuh (429): {$cfErrors}");
            }

            throw new RuntimeException("Cloudflare Workers AI mengembalikan error ({$response->status()}): {$cfErrors}");
        }

        $contentType = strtolower((string) $response->header('Content-Type'));
        if (str_contains($contentType, 'application/json') || str_starts_with(ltrim($response->body()), '{')) {
            $base64Image = $response->json('result.image');
            if (! is_string($base64Image) || trim($base64Image) === '') {
                throw new RuntimeException('Cloudflare Workers AI tidak mengembalikan data gambar.');
            }
            $decoded = base64_decode($base64Image, true);
            if (! is_string($decoded) || $decoded === '') {
                throw new RuntimeException('Data base64 gambar dari Cloudflare tidak valid.');
            }

            return $decoded;
        }

        $bytes = $response->body();
        if ($bytes === '') {
            throw new RuntimeException('Respons biner gambar dari Cloudflare kosong.');
        }

        return $bytes;
    }

    /**
     * @return array{filename: string, url: string, model: string, size_bytes: int}
     */
    private function storeNormalizedImageBytes(string $rawBytes): array
    {
        $ext = 'jpg';
        $finalBytes = $rawBytes;

        if (extension_loaded('gd')) {
            $src = @imagecreatefromstring($rawBytes);
            if ($src === false) {
                throw new RuntimeException('Format gambar tidak valid atau rusak.');
            }

            $srcW = imagesx($src);
            $srcH = imagesy($src);
            $maxWidth = 900;

            if ($srcW > $maxWidth) {
                $outW = $maxWidth;
                $outH = max(1, (int) round(($srcH / max(1, $srcW)) * $maxWidth));
            } else {
                $outW = $srcW;
                $outH = $srcH;
            }

            $canvas = imagecreatetruecolor($outW, $outH);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagecopyresampled($canvas, $src, 0, 0, 0, 0, $outW, $outH, $srcW, $srcH);

            ob_start();
            imagejpeg($canvas, null, 85);
            $compressed = ob_get_clean();

            imagedestroy($src);
            imagedestroy($canvas);

            if (! is_string($compressed) || $compressed === '') {
                throw new RuntimeException('Gagal mengompresi gambar ke format JPEG.');
            }
            $finalBytes = $compressed;
        } else {
            // Detect PNG magic bytes fallback when GD is unavailable
            $ext = str_starts_with($rawBytes, "\x89PNG") ? 'png' : 'jpg';
        }

        $filename = 'img_'.now()->format('Ymd_His').'_'.Str::lower(Str::random(8)).'.'.$ext;
        $relative = self::STORAGE_DIR.'/'.$filename;
        Storage::disk('local')->put($relative, $finalBytes);

        return [
            'filename' => $filename,
            'url' => self::ROUTE_PREFIX.$filename,
            'model' => '@cf/black-forest-labs/flux-1-schnell',
            'size_bytes' => strlen($finalBytes),
        ];
    }
}
