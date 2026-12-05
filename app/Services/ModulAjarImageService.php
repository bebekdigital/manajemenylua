<?php

namespace App\Services;

use App\Models\RppAiSetting;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Provides educational illustrations from Pixabay, Wikimedia Commons, or
 * Cloudflare Workers AI, and stores normalized local Modul Ajar images on disk.
 */
class ModulAjarImageService
{
    public const STORAGE_DIR = 'modul-ajar-images';

    public const ROUTE_PREFIX = '/pembelajaran/perangkat/rpp/images/';

    private const WIKIMEDIA_USER_AGENT = 'DataCenterYLUA/1.0 (https://data.ulilalbabkra.sch.id; pendidikan@ulilalbabkra.sch.id)';

    /**
     * Strict host allowlist to guard remote image imports against SSRF.
     *
     * @var array<int, string>
     */
    private const TRUSTED_IMPORT_HOSTS = [
        'upload.wikimedia.org',
        'thumb.wikimedia.org',
        'commons.wikimedia.org',
        'pixabay.com',
        'cdn.pixabay.com',
    ];

    /**
     * Catalog of supported 1-click Modul Ajar image sources.
     *
     * @return array<string, array{label: string, requires_key: bool, note: string}>
     */
    public static function imageProvidersCatalog(): array
    {
        return [
            'pixabay' => [
                'label' => 'Pixabay Stock & Ilustrasi (Disarankan — Cepat & Gratis)',
                'requires_key' => true,
                'note' => 'Mengambil ilustrasi vektor atau foto bersih dari Pixabay (100 req/menit), otomatis fallback ke Wikimedia Commons jika tidak ditemukan.',
            ],
            'wikimedia' => [
                'label' => 'Wikimedia Commons (100% Gratis Tanpa API Key)',
                'requires_key' => false,
                'note' => 'Diagram sains, peta, anatomi, dan foto edukasi terbuka tanpa perlu mendaftar API key.',
            ],
            'cloudflare' => [
                'label' => 'Cloudflare Workers AI (Generate AI Kustom)',
                'requires_key' => true,
                'note' => 'Membuat gambar baru dengan AI generatif FLUX/SDXL (butuh Account ID & Token Cloudflare Workers AI).',
            ],
        ];
    }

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
     * Resolve an illustration for Modul Ajar using the configured 1-click provider.
     *
     * @return array{filename: string, url: string, model: string, source: string, credit?: string, size_bytes: int}
     */
    public function generateFromPrompt(
        RppAiSetting $setting,
        string $prompt,
        ?string $caption = null,
        ?string $keywords = null,
        ?string $imageType = null
    ): array {
        $provider = in_array($setting->image_provider, ['pixabay', 'wikimedia', 'cloudflare'], true)
            ? $setting->image_provider
            : 'cloudflare';

        $searchQuery = $this->resolveSearchQuery($keywords, $prompt, $caption);
        $resolvedType = in_array($imageType, ['photo', 'illustration', 'vector', 'all'], true)
            ? $imageType
            : 'illustration';

        if ($provider === 'pixabay') {
            $pixabayKey = trim((string) ($setting->getDecryptedPixabayApiKey() ?? ''));
            if ($pixabayKey !== '') {
                try {
                    $hits = $this->searchPixabay($pixabayKey, $searchQuery, $resolvedType, 6);
                    if ($hits === [] && $resolvedType !== 'all') {
                        $hits = $this->searchPixabay($pixabayKey, $searchQuery, 'all', 6);
                    }
                    foreach (array_slice($hits, 0, 4) as $chosen) {
                        try {
                            $saved = $this->importFromRemoteUrl($chosen['download_url'], $caption);
                            $saved['model'] = 'pixabay:'.$resolvedType;
                            $saved['source'] = 'pixabay';
                            $saved['credit'] = $chosen['credit'];

                            return $saved;
                        } catch (\Throwable) {
                            continue;
                        }
                    }
                } catch (\Throwable) {
                    // Fall through to Wikimedia Commons when Pixabay fails or rate-limits
                }
            }

            return $this->fetchBestWikimediaImage($searchQuery, $caption);
        }

        if ($provider === 'wikimedia') {
            return $this->fetchBestWikimediaImage($searchQuery, $caption);
        }

        $accountId = trim((string) $setting->cf_account_id);
        $apiToken = trim((string) ($setting->getDecryptedCfApiToken() ?? ''));

        if ($accountId === '' || $apiToken === '') {
            throw new RuntimeException('Account ID atau API Token Cloudflare belum diatur pada tab Pengaturan AI.');
        }

        $model = $this->resolveModel($setting->image_model);
        $rawBytes = $this->requestCloudflareImage($accountId, $apiToken, $model, $prompt);
        $saved = $this->storeNormalizedImageBytes($rawBytes);
        $saved['model'] = $model;
        $saved['source'] = 'cloudflare';

        return $saved;
    }

    /**
     * Search stock photos/illustrations from Wikimedia Commons or Pixabay.
     *
     * @return array<int, array{id: string, title: string, thumb_url: string, download_url: string, width: int, height: int, author: string, license: string, credit: string, source: string}>
     */
    public function searchCatalogImages(
        ?RppAiSetting $setting,
        string $source,
        string $query,
        string $imageType = 'all',
        int $perPage = 12
    ): array {
        $cleanQuery = trim(preg_replace('/\s+/', ' ', $query) ?? $query);
        if (mb_strlen($cleanQuery) < 2) {
            throw new RuntimeException('Kata kunci pencarian gambar minimal 2 karakter.');
        }

        if ($source === 'wikimedia') {
            return $this->searchWikimedia($cleanQuery, $perPage);
        }

        if ($source === 'pixabay') {
            $apiKey = trim((string) ($setting?->getDecryptedPixabayApiKey() ?? ''));
            if ($apiKey === '') {
                throw new RuntimeException('API Key Pixabay belum diatur. Buka tab Pengaturan AI atau gunakan tab Wikimedia Commons (tanpa API key).');
            }

            return $this->searchPixabay($apiKey, $cleanQuery, $imageType, $perPage);
        }

        throw new RuntimeException('Sumber pencarian gambar tidak dikenali.');
    }

    /**
     * Safely download an allowed remote image (Pixabay / Wikimedia) and store it locally.
     *
     * @return array{filename: string, url: string, model: string, source: string, size_bytes: int}
     */
    public function importFromRemoteUrl(string $remoteUrl, ?string $caption = null): array
    {
        $trimmed = trim($remoteUrl);
        $parsed = parse_url($trimmed);
        $scheme = is_array($parsed) ? strtolower((string) ($parsed['scheme'] ?? '')) : '';
        $host = is_array($parsed) ? strtolower((string) ($parsed['host'] ?? '')) : '';

        if ($scheme !== 'https' || $host === '' || ! in_array($host, self::TRUSTED_IMPORT_HOSTS, true)) {
            throw new RuntimeException('URL gambar harus HTTPS dari domain tepercaya (Pixabay atau Wikimedia Commons).');
        }

        @set_time_limit(45);

        $headers = ['Accept' => 'image/*,*/*;q=0.8'];
        if (str_ends_with($host, 'wikimedia.org')) {
            $headers['User-Agent'] = self::WIKIMEDIA_USER_AGENT;
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders($headers)
                ->withOptions([
                    'allow_redirects' => [
                        'max' => 3,
                        'strict' => true,
                        'protocols' => ['https'],
                    ],
                ])
                ->get($trimmed);
        } catch (\Throwable $e) {
            throw new RuntimeException('Gagal mengunduh gambar dari sumber eksternal: '.$e->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException("Sumber gambar mengembalikan status HTTP {$response->status()}.");
        }

        $body = $response->body();
        if (! is_string($body) || $body === '') {
            throw new RuntimeException('Berkas gambar yang diunduh kosong.');
        }
        if (strlen($body) > 8 * 1024 * 1024) {
            throw new RuntimeException('Ukuran berkas gambar melebihi batas 8 MB.');
        }

        $saved = $this->storeNormalizedImageBytes($body);
        $sourceLabel = str_ends_with($host, 'pixabay.com') ? 'pixabay' : 'wikimedia';
        $saved['model'] = $sourceLabel.':import';
        $saved['source'] = $sourceLabel;

        return $saved;
    }

    /**
     * Store a manually uploaded image (JPEG/PNG/WEBP) after resizing and compressing.
     *
     * @return array{filename: string, url: string, model: string, size_bytes: int}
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
     * Validate Pixabay API Key by performing a lightweight search query.
     *
     * @return array{ok: bool, message: string}
     */
    public function testPixabayConnection(string $apiKey): array
    {
        $hits = $this->searchPixabay(trim($apiKey), 'science laboratory book', 'illustration', 3);

        return [
            'ok' => true,
            'message' => 'Koneksi Pixabay API valid & aktif ('.count($hits).' sampel ilustrasi ditemukan).',
        ];
    }

    /**
     * Verify Wikimedia Commons search endpoint reachability (zero API key needed).
     *
     * @return array{ok: bool, message: string}
     */
    public function testWikimediaConnection(): array
    {
        $hits = $this->searchWikimedia('photosynthesis plant', 3);
        if ($hits === []) {
            throw new RuntimeException('Wikimedia Commons merespons tanpa hasil gambar.');
        }

        return [
            'ok' => true,
            'message' => 'Koneksi Wikimedia Commons aktif & siap digunakan tanpa API key ('.count($hits).' sampel gambar ditemukan).',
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

    private function resolveSearchQuery(?string $keywords, string $prompt, ?string $caption = null): string
    {
        $cleanKeywords = trim(preg_replace('/\s+/', ' ', strip_tags((string) $keywords)) ?? '');
        if ($cleanKeywords !== '') {
            return mb_substr($cleanKeywords, 0, 80);
        }

        $strippedPrompt = preg_replace(
            '/\b(flat vector|vector|educational|textbook|illustration|diagram|style|clean|minimalist|background|no text|no letters|no watermark|bright|white)\b/i',
            ' ',
            $prompt
        ) ?? $prompt;
        $strippedPrompt = preg_replace('/[^\p{L}\p{N}\s-]+/u', ' ', $strippedPrompt) ?? $strippedPrompt;
        $words = preg_split('/\s+/', trim($strippedPrompt)) ?: [];
        $words = array_values(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 3));

        if ($words !== []) {
            return mb_substr(implode(' ', array_slice($words, 0, 5)), 0, 80);
        }

        return mb_substr(trim((string) $caption) ?: 'science education', 0, 80);
    }

    /**
     * @return array{filename: string, url: string, model: string, source: string, credit: string, size_bytes: int}
     */
    private function fetchBestWikimediaImage(string $searchQuery, ?string $caption = null): array
    {
        $hits = $this->searchWikimedia($searchQuery, 8);
        if ($hits === []) {
            $words = preg_split('/\s+/', trim($searchQuery)) ?: [];
            if (count($words) > 2) {
                $hits = $this->searchWikimedia(implode(' ', array_slice($words, 0, 2)), 8);
            }
        }

        if ($hits === []) {
            throw new RuntimeException("Tidak ditemukan gambar yang cocok untuk \"{$searchQuery}\". Gunakan Unggah Lokal atau Cari Gambar manual.");
        }

        $lastError = null;
        foreach (array_slice($hits, 0, 4) as $chosen) {
            try {
                $saved = $this->importFromRemoteUrl($chosen['download_url'], $caption);
                $saved['model'] = 'wikimedia:commons';
                $saved['source'] = 'wikimedia';
                $saved['credit'] = $chosen['credit'];

                return $saved;
            } catch (\Throwable $e) {
                $lastError = $e;
            }
        }

        throw new RuntimeException($lastError?->getMessage() ?: 'Gagal mengunduh gambar dari Wikimedia Commons.');
    }

    /**
     * @return array<int, array{id: string, title: string, thumb_url: string, download_url: string, width: int, height: int, author: string, license: string, credit: string, source: string}>
     */
    private function searchPixabay(string $apiKey, string $query, string $imageType = 'all', int $perPage = 12): array
    {
        $normalizedType = in_array($imageType, ['all', 'photo', 'illustration', 'vector'], true)
            ? $imageType
            : 'all';
        $safePerPage = min(24, max(3, $perPage));

        $hits = $this->executePixabayQuery($apiKey, $query, $normalizedType, $safePerPage, 'en');
        if ($hits === []) {
            // Fallback to Indonesian tag lookup when English query returns zero hits
            $hits = $this->executePixabayQuery($apiKey, $query, $normalizedType, $safePerPage, 'id');
        }

        $results = [];
        foreach ($hits as $hit) {
            if (! is_array($hit)) {
                continue;
            }
            $thumbUrl = (string) ($hit['webformatURL'] ?? $hit['previewURL'] ?? '');
            $downloadUrl = (string) ($hit['webformatURL'] ?? $hit['largeImageURL'] ?? '');
            if ($thumbUrl === '' || $downloadUrl === '') {
                continue;
            }

            $author = trim((string) ($hit['user'] ?? 'Pixabay Contributor'));
            $tags = trim((string) ($hit['tags'] ?? 'Ilustrasi Materi'));
            $results[] = [
                'id' => (string) ($hit['id'] ?? Str::random(6)),
                'title' => mb_substr($tags !== '' ? ucfirst($tags) : 'Gambar Pixabay', 0, 90),
                'thumb_url' => $thumbUrl,
                'download_url' => $downloadUrl,
                'width' => (int) ($hit['webformatWidth'] ?? $hit['imageWidth'] ?? 640),
                'height' => (int) ($hit['webformatHeight'] ?? $hit['imageHeight'] ?? 480),
                'author' => $author,
                'license' => 'Pixabay License',
                'credit' => $author !== '' ? "Pixabay ({$author})" : 'Pixabay',
                'source' => 'pixabay',
            ];
        }

        return $results;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function executePixabayQuery(string $apiKey, string $query, string $imageType, int $perPage, string $lang): array
    {
        try {
            $response = Http::timeout(12)->get('https://pixabay.com/api/', [
                'key' => $apiKey,
                'q' => mb_substr($query, 0, 100),
                'image_type' => $imageType,
                'safesearch' => 'true',
                'per_page' => $perPage,
                'lang' => $lang,
            ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('Gagal menghubungi API Pixabay: '.$e->getMessage());
        }

        if ($response->status() === 429) {
            throw new RuntimeException('Batas permintaan Pixabay (100/menit) tercapai. Tunggu beberapa saat.');
        }

        if (! $response->successful()) {
            $body = trim($response->body());
            if ($response->status() === 400 && str_contains(strtolower($body), 'invalid')) {
                throw new RuntimeException('API Key Pixabay tidak valid. Periksa kembali key di Pengaturan AI.');
            }
            throw new RuntimeException("Pixabay API mengembalikan error ({$response->status()}).");
        }

        $hits = $response->json('hits');

        return is_array($hits) ? $hits : [];
    }

    /**
     * @return array<int, array{id: string, title: string, thumb_url: string, download_url: string, width: int, height: int, author: string, license: string, credit: string, source: string}>
     */
    private function searchWikimedia(string $query, int $perPage = 12): array
    {
        try {
            $response = Http::timeout(12)
                ->withHeaders([
                    'User-Agent' => self::WIKIMEDIA_USER_AGENT,
                    'Accept' => 'application/json',
                ])
                ->get('https://commons.wikimedia.org/w/api.php', [
                    'action' => 'query',
                    'generator' => 'search',
                    'gsrsearch' => mb_substr($query, 0, 120).' filetype:bitmap',
                    'gsrnamespace' => 6,
                    'gsrlimit' => min(24, max(4, $perPage)),
                    'prop' => 'imageinfo',
                    'iiprop' => 'url|size|mime|extmetadata',
                    'iiurlwidth' => 800,
                    'format' => 'json',
                ]);
        } catch (\Throwable $e) {
            throw new RuntimeException('Gagal menghubungi Wikimedia Commons: '.$e->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException("Wikimedia Commons mengembalikan error ({$response->status()}).");
        }

        $pages = $response->json('query.pages');
        if (! is_array($pages) || $pages === []) {
            return [];
        }

        $pageList = array_values($pages);
        usort($pageList, fn (array $a, array $b): int => ((int) ($a['index'] ?? 999)) <=> ((int) ($b['index'] ?? 999)));

        $results = [];
        foreach ($pageList as $page) {
            $info = $page['imageinfo'][0] ?? null;
            if (! is_array($info)) {
                continue;
            }

            $thumbUrl = (string) ($info['thumburl'] ?? '');
            $origUrl = (string) ($info['url'] ?? '');
            $downloadUrl = $thumbUrl !== '' ? $thumbUrl : $origUrl;
            $mime = strtolower((string) ($info['mime'] ?? ''));

            if ($downloadUrl === '' || (! str_starts_with($downloadUrl, 'https://'))) {
                continue;
            }
            if ($thumbUrl === '' && ! in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                continue;
            }

            $rawTitle = (string) ($page['title'] ?? 'File:Wikimedia Image');
            $cleanTitle = preg_replace('/^File:/i', '', $rawTitle) ?? $rawTitle;
            $cleanTitle = preg_replace('/\.[^.]+$/', '', $cleanTitle) ?? $cleanTitle;
            $cleanTitle = str_replace('_', ' ', $cleanTitle);

            $extMeta = is_array($info['extmetadata'] ?? null) ? $info['extmetadata'] : [];
            $authorRaw = (string) ($extMeta['Artist']['value'] ?? 'Wikimedia Commons');
            $author = trim(preg_replace('/\s+/', ' ', strip_tags($authorRaw)) ?? '');
            $licenseRaw = (string) ($extMeta['LicenseShortName']['value'] ?? 'CC / Public Domain');
            $license = trim(strip_tags($licenseRaw));

            $results[] = [
                'id' => (string) ($page['pageid'] ?? Str::random(6)),
                'title' => mb_substr(trim($cleanTitle), 0, 90),
                'thumb_url' => $downloadUrl,
                'download_url' => $downloadUrl,
                'width' => (int) ($info['thumbwidth'] ?? $info['width'] ?? 800),
                'height' => (int) ($info['thumbheight'] ?? $info['height'] ?? 600),
                'author' => mb_substr($author !== '' ? $author : 'Wikimedia Contributor', 0, 60),
                'license' => mb_substr($license !== '' ? $license : 'CC / Public Domain', 0, 40),
                'credit' => $license !== '' ? "Wikimedia ({$license})" : 'Wikimedia Commons',
                'source' => 'wikimedia',
                '_is_gif' => str_contains(strtolower($downloadUrl), '.gif') || $mime === 'image/gif',
            ];
        }

        // Prefer static JPEG/PNG/WEBP diagrams ahead of animated GIFs while preserving search relevance
        usort($results, fn (array $a, array $b): int => ((int) $a['_is_gif']) <=> ((int) $b['_is_gif']));

        return array_map(function (array $item): array {
            unset($item['_is_gif']);

            return $item;
        }, $results);
    }
}
