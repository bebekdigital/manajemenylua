<?php

namespace App\Services;

use App\Models\RppAiSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class RppAiService
{
    /**
     * @return array<string, array{label: string, default_model: string, suggested_models: array<int, string>, free_note: string}>
     */
    public static function providers(): array
    {
        return [
            'gemini' => [
                'label' => 'Google Gemini (Free Tier)',
                'default_model' => 'gemini-3.5-flash-lite',
                'suggested_models' => ['gemini-3.5-flash-lite', 'gemini-3.5-flash', 'gemini-2.5-flash-lite'],
                'free_note' => 'API Key gratis dari Google AI Studio (aistudio.google.com). Respons cepat & mendukung Free Tier.',
            ],
            'groq' => [
                'label' => 'Groq Cloud (Free Tier)',
                'default_model' => 'llama-3.3-70b-versatile',
                'suggested_models' => ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'qwen/qwen3-32b'],
                'free_note' => 'API Key gratis dari console.groq.com. Sangat cepat (2-5 detik).',
            ],
            'openrouter' => [
                'label' => 'OpenRouter (Model Gratis)',
                'default_model' => 'meta-llama/llama-3.3-70b-instruct:free',
                'suggested_models' => [
                    'meta-llama/llama-3.3-70b-instruct:free',
                    'google/gemma-3-27b-it:free',
                    'qwen/qwen3-14b:free',
                ],
                'free_note' => 'Gunakan model berakhiran :free dari openrouter.ai/keys.',
            ],
        ];
    }

    /**
     * Eksekusi prompt JSON bebas (mis. untuk generator materi kurikulum) menggunakan primary/fallback provider.
     *
     * @return array<string, mixed>
     */
    public function generateCustomJson(RppAiSetting $setting, string $prompt, int $timeoutSeconds = 30): array
    {
        $primaryKey = $setting->getDecryptedApiKey();
        if (empty($primaryKey)) {
            throw new RuntimeException('API Key AI belum diatur pada tab Pengaturan AI.');
        }

        $primaryProvider = $setting->provider ?: 'gemini';
        $primaryModel = $this->resolveModel($primaryProvider, $setting->model);

        try {
            $raw = $this->requestRawText($primaryProvider, $primaryModel, $primaryKey, $prompt, $timeoutSeconds);

            return $this->extractJsonObject($raw);
        } catch (RuntimeException $primaryException) {
            $fallbackKey = $setting->getDecryptedFallbackApiKey();
            $fallbackProvider = $setting->fallback_provider;

            if (! empty($fallbackProvider) && ! empty($fallbackKey)) {
                $fallbackModel = $this->resolveModel($fallbackProvider, $setting->fallback_model);
                $raw = $this->requestRawText($fallbackProvider, $fallbackModel, $fallbackKey, $prompt, $timeoutSeconds);

                return $this->extractJsonObject($raw);
            }

            throw $primaryException;
        }
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{data: array<string, string>, illustration: ?array{prompt: string, caption: string, target: string}, provider: string, model: string}
     */
    public function generate(RppAiSetting $setting, array $params): array
    {
        return $this->executeWithFallback($setting, $this->buildPrompt($params));
    }

    /**
     * @param  array<string, mixed>  $currentPlan
     * @return array{data: array<string, string>, illustration: ?array{prompt: string, caption: string, target: string}, provider: string, model: string}
     */
    public function refine(RppAiSetting $setting, array $currentPlan, string $instruction, string $targetSection = 'all', bool $includeIllustration = false): array
    {
        return $this->executeWithFallback($setting, $this->buildRefinePrompt($currentPlan, $instruction, $targetSection, $includeIllustration));
    }

    /**
     * @return array{data: array<string, string>, illustration: ?array{prompt: string, caption: string, target: string}, provider: string, model: string}
     */
    private function executeWithFallback(RppAiSetting $setting, string $prompt): array
    {
        $primaryKey = $setting->getDecryptedApiKey();
        if (empty($primaryKey)) {
            throw new RuntimeException('API Key AI belum diatur pada tab Pengaturan AI.');
        }

        $primaryProvider = $setting->provider ?: 'gemini';
        $primaryModel = $this->resolveModel($primaryProvider, $setting->model);

        try {
            $parsed = $this->callProvider($primaryProvider, $primaryModel, $primaryKey, $prompt);

            return [
                'data' => $parsed['data'],
                'illustration' => $parsed['illustration'],
                'provider' => $primaryProvider,
                'model' => $primaryModel,
            ];
        } catch (RuntimeException $primaryException) {
            $fallbackKey = $setting->getDecryptedFallbackApiKey();
            $fallbackProvider = $setting->fallback_provider;

            if (! empty($fallbackProvider) && ! empty($fallbackKey)) {
                $fallbackModel = $this->resolveModel($fallbackProvider, $setting->fallback_model);
                $parsed = $this->callProvider($fallbackProvider, $fallbackModel, $fallbackKey, $prompt);

                return [
                    'data' => $parsed['data'],
                    'illustration' => $parsed['illustration'],
                    'provider' => $fallbackProvider,
                    'model' => $fallbackModel,
                ];
            }

            throw $primaryException;
        }
    }

    /**
     * @return array{ok: bool, message: string, model: string}
     */
    public function testConnection(string $provider, ?string $model, string $apiKey): array
    {
        $resolvedModel = $this->resolveModel($provider, $model);
        $testPrompt = 'Balas hanya JSON valid berbentuk {"status":"ok","pesan":"Koneksi Modul Ajar AI berhasil"} tanpa teks tambahan.';

        $text = $this->requestRawText($provider, $resolvedModel, $apiKey, $testPrompt, 15);
        $decoded = $this->extractJsonObject($text);

        return [
            'ok' => true,
            'model' => $resolvedModel,
            'message' => $decoded['pesan'] ?? 'Koneksi ke layanan AI berhasil.',
        ];
    }

    /**
     * Periksa kesiapan model AI utama (serta cadangan bila dikonfigurasi) sebelum menyusun dokumen.
     *
     * @return array{ok: bool, provider: string, model: string, message: string}
     */
    public function testAvailability(RppAiSetting $setting): array
    {
        $primaryKey = $setting->getDecryptedApiKey();
        if (empty($primaryKey)) {
            throw new RuntimeException('API Key AI belum diatur pada tab Pengaturan AI.');
        }

        $primaryProvider = $setting->provider ?: 'gemini';
        $primaryModel = $this->resolveModel($primaryProvider, $setting->model);

        try {
            $result = $this->testConnection($primaryProvider, $primaryModel, $primaryKey);

            return [
                'ok' => true,
                'provider' => $primaryProvider,
                'model' => $result['model'],
                'message' => $result['message'],
            ];
        } catch (RuntimeException $primaryException) {
            $fallbackKey = $setting->getDecryptedFallbackApiKey();
            $fallbackProvider = $setting->fallback_provider;

            if (! empty($fallbackProvider) && ! empty($fallbackKey)) {
                $fallbackModel = $this->resolveModel($fallbackProvider, $setting->fallback_model);
                $result = $this->testConnection($fallbackProvider, $fallbackModel, $fallbackKey);

                return [
                    'ok' => true,
                    'provider' => $fallbackProvider,
                    'model' => $result['model'],
                    'message' => $result['message'],
                ];
            }

            throw $primaryException;
        }
    }

    private function resolveModel(string $provider, ?string $configuredModel): string
    {
        $trimmed = trim((string) $configuredModel);
        if (str_starts_with($trimmed, 'models/')) {
            $trimmed = substr($trimmed, strlen('models/'));
        }
        if ($trimmed !== '') {
            return $trimmed;
        }

        $providers = self::providers();

        return $providers[$provider]['default_model'] ?? 'gemini-3.5-flash-lite';
    }

    /**
     * @return array{data: array<string, string>, illustration: ?array{prompt: string, caption: string, target: string}}
     */
    private function callProvider(string $provider, string $model, string $apiKey, string $prompt): array
    {
        @set_time_limit(65);
        $rawText = $this->requestRawText($provider, $model, $apiKey, $prompt, 45);
        $json = $this->extractJsonObject($rawText);

        return [
            'data' => $this->normalizeRppPayload($json),
            'illustration' => $this->extractIllustrationMeta($json),
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return ?array{prompt: string, keywords: string, image_type: string, caption: string, target: string}
     */
    private function extractIllustrationMeta(array $raw): ?array
    {
        $prompt = trim((string) ($raw['illustration_prompt'] ?? ''));
        $keywords = trim((string) ($raw['illustration_keywords'] ?? ''));
        if ($prompt === '' && $keywords === '') {
            return null;
        }

        $caption = trim((string) ($raw['illustration_caption'] ?? ''));
        $target = trim((string) ($raw['illustration_target'] ?? 'lkpd_ringkas'));
        if (! in_array($target, ['kegiatan_inti', 'lkpd_ringkas', 'pemahaman_bermakna'], true)) {
            $target = 'lkpd_ringkas';
        }

        $imageType = strtolower(trim((string) ($raw['illustration_type'] ?? 'illustration')));
        if (! in_array($imageType, ['illustration', 'photo', 'vector'], true)) {
            $imageType = 'illustration';
        }

        $resolvedPrompt = $prompt !== '' ? $prompt : ($keywords !== '' ? $keywords : $caption);

        return [
            'prompt' => mb_substr($resolvedPrompt, 0, 500),
            'keywords' => mb_substr($keywords !== '' ? $keywords : $resolvedPrompt, 0, 100),
            'image_type' => $imageType,
            'caption' => mb_substr($caption !== '' ? $caption : 'Ilustrasi Materi Pembelajaran', 0, 140),
            'target' => $target,
        ];
    }

    private function requestRawText(string $provider, string $model, string $apiKey, string $prompt, int $timeoutSeconds): string
    {
        if ($provider === 'gemini') {
            return $this->callGemini($model, $apiKey, $prompt, $timeoutSeconds);
        }

        if ($provider === 'groq') {
            return $this->callOpenAiCompatible(
                'https://api.groq.com/openai/v1/chat/completions',
                $model,
                $apiKey,
                $prompt,
                $timeoutSeconds,
                true
            );
        }

        if ($provider === 'openrouter') {
            return $this->callOpenAiCompatible(
                'https://openrouter.ai/api/v1/chat/completions',
                $model,
                $apiKey,
                $prompt,
                $timeoutSeconds,
                false,
                [
                    'HTTP-Referer' => config('app.url', 'https://data.ulilalbabkra.sch.id'),
                    'X-Title' => config('app.name', 'Data Center YLUA'),
                ]
            );
        }

        throw new RuntimeException("Provider AI '{$provider}' tidak dikenali.");
    }

    private function callGemini(string $model, string $apiKey, string $prompt, int $timeoutSeconds): string
    {
        $url = sprintf(
            'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent?key=%s',
            urlencode($model),
            urlencode($apiKey)
        );

        try {
            $response = Http::timeout($timeoutSeconds)
                ->acceptJson()
                ->post($url, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.45,
                        'responseMimeType' => 'application/json',
                    ],
                ]);
        } catch (\Throwable $e) {
            throw new RuntimeException($this->formatProviderConnectionError('gemini', $e));
        }

        if (! $response->successful()) {
            $errorMsg = (string) ($response->json('error.message') ?: '');
            throw new RuntimeException($this->formatProviderHttpError('gemini', $response->status(), $errorMsg));
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('Layanan Google Gemini memberikan respons kosong. Silakan coba lagi beberapa saat.');
        }

        return $text;
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    private function callOpenAiCompatible(
        string $endpoint,
        string $model,
        string $apiKey,
        string $prompt,
        int $timeoutSeconds,
        bool $forceJsonObject,
        array $extraHeaders = []
    ): string {
        $provider = str_contains($endpoint, 'groq.com') ? 'groq' : 'openrouter';
        $payload = [
            'model' => $model,
            'temperature' => 0.45,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'Anda adalah asisten kurikulum sekolah Islam Terpadu Indonesia yang menyusun RPP / Modul Ajar Kurikulum Merdeka dalam JSON valid berbahasa Indonesia.',
                ],
                [
                    'role' => 'user',
                    'content' => $prompt,
                ],
            ],
        ];

        if ($forceJsonObject) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        try {
            $request = Http::timeout($timeoutSeconds)
                ->withToken($apiKey)
                ->acceptJson();

            if (! empty($extraHeaders)) {
                $request = $request->withHeaders($extraHeaders);
            }

            $response = $request->post($endpoint, $payload);
        } catch (\Throwable $e) {
            throw new RuntimeException($this->formatProviderConnectionError($provider, $e));
        }

        if (! $response->successful()) {
            $errorMsg = (string) ($response->json('error.message') ?: '');
            throw new RuntimeException($this->formatProviderHttpError($provider, $response->status(), $errorMsg));
        }

        $text = $response->json('choices.0.message.content');
        if (! is_string($text) || trim($text) === '') {
            $providerName = $this->providerDisplayName($provider);
            throw new RuntimeException("Layanan {$providerName} memberikan respons kosong. Silakan coba lagi beberapa saat.");
        }

        return $text;
    }

    private function providerDisplayName(string $provider): string
    {
        return match ($provider) {
            'gemini' => 'Google Gemini',
            'groq' => 'Groq Cloud',
            'openrouter' => 'OpenRouter',
            default => 'Layanan AI',
        };
    }

    private function formatProviderConnectionError(string $provider, \Throwable $e): string
    {
        $name = $this->providerDisplayName($provider);
        $raw = mb_strtolower($e->getMessage());

        if (str_contains($raw, 'timed out') || str_contains($raw, 'timeout') || str_contains($raw, 'curl error 28')) {
            return "Waktu tunggu koneksi ke {$name} habis (timeout). Pastikan koneksi internet lancar atau coba lagi beberapa saat.";
        }

        if (str_contains($raw, 'could not resolve host') || str_contains($raw, 'connection refused') || str_contains($raw, 'failed to connect')) {
            return "Tidak dapat terhubung ke server {$name}. Periksa koneksi internet server atau coba lagi nanti.";
        }

        if (str_contains($raw, 'ssl') || str_contains($raw, 'certificate')) {
            return "Terjadi gangguan sertifikat keamanan (SSL) saat menghubungi {$name}.";
        }

        return "Gagal terhubung ke layanan {$name}. Silakan coba lagi beberapa saat atau periksa pengaturan API.";
    }

    private function formatProviderHttpError(string $provider, int $statusCode, string $rawMessage): string
    {
        $name = $this->providerDisplayName($provider);
        $lower = mb_strtolower(trim($rawMessage));

        if (in_array($statusCode, [401, 403], true)
            || str_contains($lower, 'api key')
            || str_contains($lower, 'api_key')
            || str_contains($lower, 'invalid_api_key')
            || str_contains($lower, 'unauthorized')
            || str_contains($lower, 'permission denied')) {
            return "Kunci API (API Key) {$name} tidak valid atau akses ditolak. Silakan periksa kembali di tab Pengaturan AI.";
        }

        if ($statusCode === 404
            || str_contains($lower, 'not found')
            || str_contains($lower, 'does not exist')
            || str_contains($lower, 'not supported')
            || str_contains($lower, 'model_not_found')) {
            return "Model AI yang dipilih pada {$name} tidak ditemukan atau sedang tidak tersedia. Silakan ganti model di tab Pengaturan AI.";
        }

        if ($statusCode === 429
            || str_contains($lower, 'quota')
            || str_contains($lower, 'rate limit')
            || str_contains($lower, 'rate_limit')
            || str_contains($lower, 'resource has been exhausted')
            || str_contains($lower, 'too many requests')) {
            return "Kuota atau batas permintaan {$name} sedang penuh. Silakan tunggu beberapa menit lalu coba lagi, atau aktifkan API cadangan.";
        }

        if (str_contains($lower, 'billing')
            || str_contains($lower, 'credit')
            || str_contains($lower, 'insufficient')
            || str_contains($lower, 'payment')) {
            return "Saldo atau kuota akun {$name} telah habis. Silakan periksa akun penyedia API Anda.";
        }

        if (str_contains($lower, 'context length')
            || str_contains($lower, 'maximum context')
            || str_contains($lower, 'too large')
            || str_contains($lower, 'max_tokens')) {
            return "Teks permintaan terlalu panjang untuk diproses oleh model {$name}. Coba persingkat catatan tambahan atau topik.";
        }

        if (str_contains($lower, 'safety')
            || str_contains($lower, 'blocked')
            || str_contains($lower, 'content filter')) {
            return "Permintaan ditolak oleh filter keamanan {$name}. Silakan ubah rumusan topik atau catatan tambahan.";
        }

        if ($statusCode >= 500
            || str_contains($lower, 'overloaded')
            || str_contains($lower, 'unavailable')
            || str_contains($lower, 'internal error')) {
            return "Server layanan {$name} sedang sibuk atau mengalami gangguan sementara (Kode {$statusCode}). Silakan coba lagi beberapa saat.";
        }

        return "Layanan {$name} belum dapat digunakan saat ini (Kode {$statusCode}). Silakan coba lagi atau periksa tab Pengaturan AI.";
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function buildPrompt(array $params): string
    {
        $unit = (string) ($params['unit'] ?? 'Sekolah Islam Terpadu');
        $jenjang = (string) ($params['jenjang'] ?? '');
        $kelas = (string) ($params['kelas'] ?? '');
        $fase = (string) ($params['fase'] ?? '');
        $semester = (string) ($params['semester'] ?? 'Ganjil');
        $mapel = (string) ($params['mapel'] ?? '');
        $topik = (string) ($params['topik_materi'] ?? '');
        $subtopik = trim((string) ($params['subtopik'] ?? ''));
        $alokasi = (string) ($params['alokasi_waktu'] ?? '2 JP');
        $model = (string) ($params['model_pembelajaran'] ?? 'Problem Based Learning');
        $catatan = trim((string) ($params['catatan_tambahan'] ?? ''));

        $subtopikLine = $subtopik !== '' ? "\n- Sub-topik / Rincian Bahasan: {$subtopik}" : '';
        $extraLine = $catatan !== '' ? "\n- Konteks/Catatan Guru: {$catatan}" : '';
        $includeIllustration = ! empty($params['include_illustration']);

        $illustrationJsonKeys = $includeIllustration
            ? ",\n  \"illustration_prompt\": \"Prompt singkat bahasa Inggris (15-28 kata) untuk 1 gambar ilustrasi edukasi tematik yang bersih sesuai materi (gaya flat vector textbook illustration, no text labels, no letters, no watermark), atau string kosong jika topik murni hitungan tanpa ilustrasi\",\n  \"illustration_keywords\": \"2 sampai 4 kata kunci pencarian bahasa Inggris yang paling tepat untuk stok foto/diagram (contoh: human heart anatomy, photosynthesis plant diagram, geometric cube)\",\n  \"illustration_type\": \"illustration (untuk diagram/skema/vektor) atau photo (untuk objek alam/sejarah/benda nyata)\",\n  \"illustration_caption\": \"Judul singkat ilustrasi berbahasa Indonesia (maks 60 karakter)\",\n  \"illustration_target\": \"lkpd_ringkas atau kegiatan_inti\""
            : '';

        return <<<PROMPT
Susunlah Modul Ajar Kurikulum Merdeka lengkap, praktis, dan siap ajar untuk Sekolah Islam Terpadu (Yayasan Li Ulil Albab) berdasarkan data berikut:
- Unit/Satuan Pendidikan: {$unit} ({$jenjang})
- Kelas / Fase: {$kelas} / {$fase}
- Semester: {$semester}
- Mata Pelajaran: {$mapel}
- Topik / Materi Pokok: {$topik}{$subtopikLine}
- Alokasi Waktu: {$alokasi}
- Model / Pendekatan Pembelajaran: {$model}{$extraLine}

Kembalikan HANYA JSON valid (tanpa markdown fence, tanpa pengantar) dengan struktur key persis berikut:
{
  "capaian_pembelajaran": "Ringkasan Capaian Pembelajaran (CP) sesuai fase dan mapel",
  "tujuan_pembelajaran": "Daftar Tujuan Pembelajaran (TP) operasional bernomor 1, 2, 3",
  "profil_pelajar": "Dimensi Profil Pelajar Pancasila & nilai keislaman yang dikuatkan (1 baris ringkas)",
  "sarana_prasarana": "Alat, bahan, media, dan sumber belajar yang dibutuhkan",
  "pemahaman_bermakna": "Pemahaman bermakna yang dibawa siswa setelah belajar",
  "pertanyaan_pemantik": "2-3 pertanyaan pemantik bernomor untuk membuka rasa ingin tahu",
  "kegiatan_pendahuluan": "Langkah kegiatan awal (salam, doa/murajaah singkat, apersepsi, penyampaian tujuan) beserta estimasi menit",
  "kegiatan_inti": "Langkah rinci kegiatan inti sesuai sintaks {$model} bernomor jelas beserta estimasi menit dan aktivitas guru-siswa",
  "kegiatan_penutup": "Kesimpulan, refleksi siswa, umpan balik, doa penutup, dan estimasi menit",
  "asesmen": "Asesmen diagnostik, formatif (sikap/pengetahuan/keterampilan), dan rubrik ringkas",
  "lkpd_ringkas": "Instruksi atau 3-5 butir tugas/latihan singkat LKPD siap pakai",
  "refleksi_guru": "2-3 poin pertanyaan refleksi guru setelah pembelajaran"{$illustrationJsonKeys}
}

Setiap nilai field berupa teks string berbahasa Indonesia yang jelas, rapi dengan baris baru (\\n) jika bernomor. Jika menyertakan rubrik penilaian atau matriks kegiatan berbentuk tabel, gunakan format tabel Markdown standar (`| Kolom 1 | Kolom 2 |` dengan baris pemisah `| --- | --- |`). Untuk rumus matematika atau IPA, tuliskan menggunakan notasi LaTeX `$...$` (inline) atau `$$...$$` (blok) agar tampil rapi.
PROMPT;
    }

    /**
     * @param  array<string, mixed>  $currentPlan
     */
    private function buildRefinePrompt(array $currentPlan, string $instruction, string $targetSection = 'all', bool $includeIllustration = false): string
    {
        $meta = [
            'unit' => (string) ($currentPlan['unit'] ?? ''),
            'kelas' => (string) ($currentPlan['kelas'] ?? ''),
            'fase' => (string) ($currentPlan['fase'] ?? ''),
            'mapel' => (string) ($currentPlan['mapel'] ?? ''),
            'topik_materi' => (string) ($currentPlan['topik_materi'] ?? ''),
            'alokasi_waktu' => (string) ($currentPlan['alokasi_waktu'] ?? ''),
            'model_pembelajaran' => (string) ($currentPlan['model_pembelajaran'] ?? ''),
        ];

        $contentKeys = [
            'capaian_pembelajaran',
            'tujuan_pembelajaran',
            'profil_pelajar',
            'sarana_prasarana',
            'pemahaman_bermakna',
            'pertanyaan_pemantik',
            'kegiatan_pendahuluan',
            'kegiatan_inti',
            'kegiatan_penutup',
            'asesmen',
            'lkpd_ringkas',
            'refleksi_guru',
        ];

        $snapshot = [];
        foreach ($contentKeys as $k) {
            $snapshot[$k] = (string) ($currentPlan[$k] ?? '');
        }

        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE);
        $snapshotJson = json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        $focusLine = ($targetSection !== '' && $targetSection !== 'all')
            ? "Fokus utama penyempurnaan pada bagian: {$targetSection} (bagian lain tetap pertahankan kualitas dan selaraskan jika perlu)."
            : 'Perbaiki atau tingkatkan bagian yang diminta sambil menjaga keutuhan seluruh Modul Ajar.';

        $illustrationInstruction = $includeIllustration
            ? "\n- JIKA perintah guru meminta MEMBUAT, MENAMBAHKAN, MENGGANTI, atau MEMPERBAIKI GAMBAR / ILUSTRASI: JANGAN menulis placeholder teks kurung siku seperti `[Ilustrasi: ...]` atau pesan gagal memuat gambar! Sebagai gantinya, sertakan 5 key opsional berikut di dalam JSON: `illustration_prompt` (prompt bahasa Inggris 15-28 kata gaya flat vector educational textbook illustration, detail visual sesuai perintah guru, no text labels, no letters, no watermark), `illustration_keywords` (2-4 kata kunci pencarian bahasa Inggris untuk mencari di Pixabay/Wikimedia, contoh: `lung alveoli anatomy`), `illustration_type` (`illustration` atau `photo`), `illustration_caption` (keterangan gambar singkat bahasa Indonesia maks 70 karakter), dan `illustration_target` (`kegiatan_inti`, `lkpd_ringkas`, atau `pemahaman_bermakna` — sesuaikan dengan {$targetSection}). Sistem akan otomatis memanggil penyedia gambar aktif untuk menyiapkan file gambarnya. Jika perintah guru TIDAK meminta gambar, isi `illustration_prompt` dan `illustration_keywords` dengan string kosong `\"\"`."
            : '';

        return <<<PROMPT
Berikut adalah draft Modul Ajar Sekolah Islam Terpadu yang sudah disusun sebelumnya:
Identitas: {$metaJson}
Draft Saat Ini: {$snapshotJson}

PERINTAH LANJUTAN DARI GURU:
"{$instruction}"

{$focusLine}

ATURAN PENTING:
- Kembalikan HANYA JSON valid (tanpa markdown fence, tanpa teks lain) dengan KE-12 key yang sama persis (`capaian_pembelajaran`, `tujuan_pembelajaran`, `profil_pelajar`, `sarana_prasarana`, `pemahaman_bermakna`, `pertanyaan_pemantik`, `kegiatan_pendahuluan`, `kegiatan_inti`, `kegiatan_penutup`, `asesmen`, `lkpd_ringkas`, `refleksi_guru`).
- Pertahankan isi bagian yang tidak diminta diubah agar tidak hilang, dan pertahankan link gambar Markdown `![...](/pembelajaran/perangkat/rpp/images/...)` yang sudah ada kecuali diminta menghapus/menggantinya.
- Jika menyajikan tabel gunakan tabel Markdown (`| ... |` dengan baris pemisah `| --- |`), dan jika ada rumus matematika/IPA gunakan notasi LaTeX `$...$` atau `$$...$$`.{$illustrationInstruction}
PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractJsonObject(string $rawText): array
    {
        $cleaned = trim($rawText);
        if (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned) ?? $cleaned;
            $cleaned = preg_replace('/\s*```$/', '', $cleaned) ?? $cleaned;
        }

        $decoded = json_decode(trim($cleaned), true);
        if (is_array($decoded)) {
            return $decoded;
        }

        $start = strpos($cleaned, '{');
        $end = strrpos($cleaned, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $slice = substr($cleaned, $start, $end - $start + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new RuntimeException('Format jawaban AI tidak berupa JSON yang valid. Silakan coba susun ulang.');
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, string>
     */
    private function normalizeRppPayload(array $raw): array
    {
        $fields = [
            'capaian_pembelajaran',
            'tujuan_pembelajaran',
            'profil_pelajar',
            'sarana_prasarana',
            'pemahaman_bermakna',
            'pertanyaan_pemantik',
            'kegiatan_pendahuluan',
            'kegiatan_inti',
            'kegiatan_penutup',
            'asesmen',
            'lkpd_ringkas',
            'refleksi_guru',
        ];

        $normalized = [];
        foreach ($fields as $field) {
            $val = $raw[$field] ?? '';
            if (is_array($val)) {
                $lines = [];
                foreach ($val as $idx => $item) {
                    $line = is_array($item) ? implode(' — ', array_map('strval', $item)) : trim((string) $item);
                    if ($line !== '') {
                        $lines[] = is_int($idx) ? ($idx + 1).'. '.$line : $idx.': '.$line;
                    }
                }
                $normalized[$field] = implode("\n", $lines);
            } else {
                $normalized[$field] = trim((string) $val);
            }
        }

        return $normalized;
    }
}
