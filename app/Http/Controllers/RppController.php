<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\KbmJournal;
use App\Models\RppAiSetting;
use App\Models\RppAiUsageLog;
use App\Models\RppLessonPlan;
use App\Models\Subject;
use App\Models\SubjectMaterial;
use App\Services\ModulAjarDocxService;
use App\Services\ModulAjarImageService;
use App\Services\ModulAjarPdfService;
use App\Services\RppAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RppController extends Controller
{
    public function __construct(private readonly RppAiService $aiService) {}

    public function index(Request $request): Response
    {
        $tablesReady = Schema::hasTable('rpp_lesson_plans')
            && Schema::hasTable('rpp_ai_settings')
            && Schema::hasTable('rpp_ai_usage_logs');

        $activeYear = Schema::hasTable('academic_years') ? AcademicYear::current() : null;
        $user = $request->user();
        $isSuperadmin = $user?->role === 'superadmin';

        $classrooms = [];
        if ($activeYear && Schema::hasTable('classrooms')) {
            $classrooms = Cache::remember('rpp_classrooms_ta_'.$activeYear->id, 120, function () use ($activeYear): array {
                return Classroom::where('academic_year_id', $activeYear->id)
                    ->orderBy('unit')
                    ->orderBy('grade')
                    ->orderBy('name')
                    ->get()
                    ->filter(fn (Classroom $c): bool => ! $c->isPesantrenUnit())
                    ->map(fn (Classroom $c): array => [
                        'id' => (int) $c->id,
                        'name' => $c->name,
                        'unit' => $c->unit,
                        'jenjang' => $c->jenjang,
                        'grade' => (int) $c->grade,
                        'fase' => $this->resolveFase((string) $c->jenjang, (int) $c->grade),
                    ])
                    ->values()
                    ->all();
            });
        }

        $mapelSuggestions = [
            'Matematika',
            'Bahasa Indonesia',
            'Bahasa Inggris',
            'Bahasa Arab',
            'IPA',
            'IPS',
            'PAI & Budi Pekerti',
            'Pendidikan Pancasila',
            'PJOK',
            'Seni Budaya',
            'Informatika',
            'Fiqih',
            'Aqidah Akhlak',
            'Al-Qur\'an Hadits',
        ];

        $kbmRefs = Cache::remember('rpp_kbm_refs_v1', 120, function () use ($mapelSuggestions): array {
            $recentTopics = [];
            if (Schema::hasTable('kbm_journals')) {
                $dbMapel = KbmJournal::query()
                    ->whereNotNull('mapel')
                    ->where('mapel', '!=', '')
                    ->distinct()
                    ->orderBy('mapel')
                    ->pluck('mapel')
                    ->all();

                $suggestions = Subject::resolveMapelSuggestions($mapelSuggestions, $dbMapel);

                $recentTopics = KbmJournal::with('classroom:id,name,unit')
                    ->orderByDesc('tanggal')
                    ->orderByDesc('id')
                    ->limit(15)
                    ->get()
                    ->map(fn (KbmJournal $j): array => [
                        'id' => (int) $j->id,
                        'classroom_id' => $j->classroom_id ? (int) $j->classroom_id : null,
                        'classroom_name' => $j->classroom?->name,
                        'unit' => $j->classroom?->unit,
                        'mapel' => $j->mapel,
                        'materi' => $j->materi,
                        'durasi_jp' => $j->durasi_jp,
                        'tanggal_human' => $j->tanggal?->translatedFormat('d M Y'),
                    ])
                    ->values()
                    ->all();
            } else {
                $suggestions = Subject::resolveMapelSuggestions($mapelSuggestions);
            }

            return [
                'suggestions' => $suggestions,
                'recentTopics' => $recentTopics,
            ];
        });

        $mapelSuggestions = $kbmRefs['suggestions'];
        $recentKbmTopics = $kbmRefs['recentTopics'];

        $setting = $tablesReady ? RppAiSetting::query()->first() : null;
        $hasImageColumns = $tablesReady && Schema::hasColumn('rpp_ai_settings', 'image_enabled') && Schema::hasColumn('rpp_ai_usage_logs', 'image_count');
        $hasPixabayColumn = $tablesReady && Schema::hasColumn('rpp_ai_settings', 'pixabay_api_key_encrypted');

        $usageRow = ($tablesReady && $user)
            ? RppAiUsageLog::where('user_id', $user->id)
                ->whereDate('usage_date', now()->toDateString())
                ->first()
            : null;

        $todayUsage = (int) ($usageRow?->count ?? 0);
        $todayImageUsage = $hasImageColumns ? (int) ($usageRow?->image_count ?? 0) : 0;

        $dailyLimit = $setting?->daily_limit_per_user ?? 10;
        $imageDailyLimit = $hasImageColumns ? (int) ($setting?->image_daily_limit_per_user ?? 5) : 5;
        $hasPrimaryKey = $setting ? ! empty($setting->getDecryptedApiKey()) : false;
        $imageProvider = $hasImageColumns && in_array($setting?->image_provider, ['pixabay', 'wikimedia', 'cloudflare'], true)
            ? $setting->image_provider
            : 'cloudflare';
        $hasCfKey = $hasImageColumns && $setting
            ? (! empty($setting->cf_account_id) && ! empty($setting->getDecryptedCfApiToken()))
            : false;
        $hasPixabayKey = $hasPixabayColumn && $setting
            ? ! empty($setting->getDecryptedPixabayApiKey())
            : false;
        $hasImageKey = match ($imageProvider) {
            'wikimedia' => true,
            'pixabay' => $hasPixabayKey,
            default => $hasCfKey,
        };

        $lessonPlans = [];
        if ($tablesReady) {
            $query = RppLessonPlan::query()
                ->orderByDesc('updated_at')
                ->orderByDesc('id');

            if (! $isSuperadmin && $user) {
                $query->where('user_id', $user->id);
            }

            $lessonPlans = $query
                ->limit(100)
                ->get()
                ->map(fn (RppLessonPlan $plan): array => $this->formatPlan($plan))
                ->values()
                ->all();
        }

        $aiConfig = [
            'is_enabled' => $setting ? (bool) $setting->is_enabled : true,
            'has_api_key' => $hasPrimaryKey,
            'provider' => $setting?->provider ?? 'gemini',
            'model' => $setting?->model ?? 'gemini-3.5-flash-lite',
            'daily_limit_per_user' => $dailyLimit,
            'used_today' => $todayUsage,
            'remaining_today' => max(0, $dailyLimit - $todayUsage),
            'providers_catalog' => RppAiService::providers(),
            'image_enabled' => $hasImageColumns && $setting ? (bool) $setting->image_enabled : false,
            'has_image_key' => $hasImageKey,
            'has_cf_key' => $hasCfKey,
            'has_pixabay_key' => $hasPixabayKey,
            'image_provider' => $imageProvider,
            'image_providers_catalog' => ModulAjarImageService::imageProvidersCatalog(),
            'image_model' => $hasImageColumns && $setting?->image_model ? $setting->image_model : '@cf/black-forest-labs/flux-1-schnell',
            'image_daily_limit_per_user' => $imageDailyLimit,
            'used_images_today' => $todayImageUsage,
            'remaining_images_today' => max(0, $imageDailyLimit - $todayImageUsage),
            'image_models_catalog' => ModulAjarImageService::modelsCatalog(),
        ];

        if ($isSuperadmin) {
            $aiConfig['masked_api_key'] = $setting?->getMaskedApiKey();
            $aiConfig['fallback_provider'] = $setting?->fallback_provider ?? '';
            $aiConfig['fallback_model'] = $setting?->fallback_model ?? '';
            $aiConfig['has_fallback_key'] = $setting ? ! empty($setting->getDecryptedFallbackApiKey()) : false;
            $aiConfig['masked_fallback_key'] = $setting?->getMaskedFallbackApiKey();
            $aiConfig['cf_account_id'] = $hasImageColumns ? ($setting?->cf_account_id ?? '') : '';
            $aiConfig['masked_cf_api_token'] = $hasImageColumns ? $setting?->getMaskedCfApiToken() : null;
            $aiConfig['masked_pixabay_api_key'] = $hasPixabayColumn ? $setting?->getMaskedPixabayApiKey() : null;
            $aiConfig['school_images_today'] = $hasImageColumns
                ? (int) RppAiUsageLog::whereDate('usage_date', now()->toDateString())->sum('image_count')
                : 0;
            $aiConfig['school_requests_today'] = $tablesReady
                ? (int) RppAiUsageLog::whereDate('usage_date', now()->toDateString())->sum('count')
                : 0;
        }

        $teacherDefaultName = $user?->employeeProfile()?->nama_lengkap_gelar ?: $user?->name;

        $subjectMaterialsBySubject = [];
        if (Schema::hasTable('subject_materials')) {
            $materials = SubjectMaterial::query()
                ->orderBy('subject_id')
                ->orderBy('grade_level')
                ->orderBy('chapter_number')
                ->get(['id', 'subject_id', 'grade_level', 'chapter_number', 'topic', 'subtopics']);

            foreach ($materials as $material) {
                $rawSubtopics = (string) ($material->subtopics ?? '');
                $subtopicLines = preg_split('/\r\n|\r|\n/', $rawSubtopics) ?: [];
                $subtopicList = array_values(array_filter(array_map(
                    fn (string $line): string => trim((string) preg_replace('/^[\-\•\*\s]+/', '', trim($line))),
                    $subtopicLines
                )));

                $subjectMaterialsBySubject[(string) $material->subject_id][] = [
                    'id' => (int) $material->id,
                    'grade_level' => (string) $material->grade_level,
                    'chapter_number' => (int) $material->chapter_number,
                    'topic' => (string) $material->topic,
                    'subtopics' => $rawSubtopics,
                    'subtopic_list' => $subtopicList,
                ];
            }
        }

        return Inertia::render('Pembelajaran/Index', [
            'tablesReady' => $tablesReady,
            'isSuperadmin' => $isSuperadmin,
            'activeAcademicYear' => $activeYear ? [
                'id' => (int) $activeYear->id,
                'name' => $activeYear->name,
                'semester' => $activeYear->semester,
            ] : null,
            'classrooms' => $classrooms,
            'mapelSuggestions' => $mapelSuggestions,
            'subjectsByUnit' => Subject::activeSubjectsByUnit(),
            'subjectMaterialsBySubject' => $subjectMaterialsBySubject,
            'pembagianJpData' => TeachingAssignmentController::buildIndexPayload($activeYear),
            'recentKbmTopics' => $recentKbmTopics,
            'lessonPlans' => $lessonPlans,
            'aiConfig' => $aiConfig,
            'teacherDefaultName' => $teacherDefaultName,
        ]);
    }

    public function checkAiAvailability(Request $request): JsonResponse
    {
        [$setting, $usage, $limit, $errorResponse] = $this->resolveAuthorizedAiContext($request);
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        try {
            $result = $this->aiService->testAvailability($setting);

            return response()->json([
                'ok' => true,
                'provider' => $result['provider'],
                'model' => $result['model'],
                'message' => 'Model AI siap digunakan untuk menyusun Modul Ajar.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage() ?: 'Layanan AI belum dapat digunakan saat ini. Silakan coba lagi beberapa saat.',
            ], 502);
        }
    }

    public function generateAi(Request $request): JsonResponse
    {
        if ($request->boolean('check_only')) {
            return $this->checkAiAvailability($request);
        }

        $validated = $request->validate([
            'unit' => ['required', 'string', 'max:120'],
            'jenjang' => ['nullable', 'string', 'max:40'],
            'kelas' => ['required', 'string', 'max:80'],
            'fase' => ['nullable', 'string', 'max:20'],
            'mapel' => ['required', 'string', 'max:150'],
            'topik_materi' => ['required', 'string', 'max:255'],
            'subtopik' => ['nullable', 'string', 'max:2000'],
            'alokasi_waktu' => ['required', 'string', 'max:80'],
            'model_pembelajaran' => ['nullable', 'string', 'max:120'],
            'catatan_tambahan' => ['nullable', 'string', 'max:500'],
            'include_illustration' => ['nullable', 'boolean'],
        ], [
            'unit.required' => 'Unit wajib dipilih.',
            'kelas.required' => 'Kelas wajib diisi.',
            'mapel.required' => 'Mata pelajaran wajib diisi.',
            'topik_materi.required' => 'Topik atau materi pokok wajib diisi.',
            'alokasi_waktu.required' => 'Alokasi waktu wajib diisi.',
        ]);

        [$setting, $usage, $limit, $errorResponse] = $this->resolveAuthorizedAiContext($request);
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $activeYear = Schema::hasTable('academic_years') ? AcademicYear::current() : null;

        try {
            $result = $this->aiService->generate($setting, [
                ...$validated,
                'semester' => $activeYear?->semester ?? 'Ganjil',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Terjadi kendala saat menyusun Modul Ajar via AI.',
            ], 502);
        }

        $usage->increment('count');
        $usage->update(['last_provider' => $result['provider']]);
        $usage->refresh();

        return response()->json([
            'message' => 'Draft Modul Ajar berhasil disusun oleh AI. Silakan tinjau, edit manual, atau sempurnakan dengan perintah lanjutan.',
            'draft' => $result['data'],
            'illustration' => $result['illustration'] ?? null,
            'ai_provider' => $result['provider'],
            'ai_model' => $result['model'],
            'used_today' => (int) $usage->count,
            'remaining_today' => max(0, $limit - (int) $usage->count),
        ]);
    }

    public function generateImage(Request $request, ModulAjarImageService $imageService): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'min:4', 'max:600'],
            'caption' => ['nullable', 'string', 'max:150'],
            'keywords' => ['nullable', 'string', 'max:120'],
            'image_type' => ['nullable', 'in:all,photo,illustration,vector'],
        ], [
            'prompt.required' => 'Deskripsi gambar wajib diisi.',
            'prompt.min' => 'Deskripsi gambar minimal 4 karakter.',
        ]);

        if (! Schema::hasTable('rpp_ai_settings') || ! Schema::hasTable('rpp_ai_usage_logs') || ! Schema::hasColumn('rpp_ai_settings', 'image_enabled')) {
            return response()->json(['message' => 'Fitur gambar AI belum tersedia (migrasi belum dijalankan).'], 503);
        }

        $setting = RppAiSetting::query()->first();
        if (! $setting || ! $setting->image_enabled) {
            return response()->json(['message' => 'Fitur ilustrasi gambar otomatis sedang dinonaktifkan oleh admin.'], 403);
        }

        $provider = in_array($setting->image_provider, ['pixabay', 'wikimedia', 'cloudflare'], true)
            ? $setting->image_provider
            : 'cloudflare';

        if ($provider === 'cloudflare' && (empty($setting->cf_account_id) || empty($setting->getDecryptedCfApiToken()))) {
            return response()->json(['message' => 'Account ID atau API Token Cloudflare Workers AI belum diatur di Pengaturan AI.'], 422);
        }

        if ($provider === 'pixabay' && empty($setting->getDecryptedPixabayApiKey())) {
            return response()->json(['message' => 'API Key Pixabay belum diatur di Pengaturan AI.'], 422);
        }

        $user = $request->user();
        $today = now()->toDateString();
        $usage = RppAiUsageLog::where('user_id', $user->id)
            ->whereDate('usage_date', $today)
            ->first();

        if (! $usage) {
            $usage = RppAiUsageLog::create([
                'user_id' => $user->id,
                'usage_date' => $today,
                'count' => 0,
                'image_count' => 0,
            ]);
        }

        $limit = max(1, (int) $setting->image_daily_limit_per_user);
        if ($user->role !== 'superadmin' && $provider !== 'wikimedia' && $usage->image_count >= $limit) {
            return response()->json([
                'message' => "Batas kuota harian ({$limit} gambar otomatis per hari) telah tercapai. Anda masih bisa mengunggah atau mencari gambar secara manual.",
            ], 429);
        }

        try {
            $saved = $imageService->generateFromPrompt(
                $setting,
                $validated['prompt'],
                $validated['caption'] ?? null,
                $validated['keywords'] ?? null,
                $validated['image_type'] ?? null
            );
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Gagal menyiapkan gambar ilustrasi materi.',
            ], 502);
        }

        $usage->increment('image_count');
        $usage->refresh();

        $schoolImagesToday = (int) RppAiUsageLog::whereDate('usage_date', $today)->sum('image_count');

        return response()->json([
            'message' => 'Gambar ilustrasi materi berhasil disiapkan.',
            'url' => $saved['url'],
            'filename' => $saved['filename'],
            'caption' => trim((string) ($validated['caption'] ?? '')) ?: 'Ilustrasi Materi Pembelajaran',
            'model' => $saved['model'],
            'source' => $saved['source'] ?? $provider,
            'credit' => $saved['credit'] ?? null,
            'used_images_today' => (int) $usage->image_count,
            'remaining_images_today' => max(0, $limit - (int) $usage->image_count),
            'school_images_today' => $schoolImagesToday,
        ]);
    }

    public function searchImages(Request $request, ModulAjarImageService $imageService): JsonResponse
    {
        $validated = $request->validate([
            'source' => ['required', 'in:wikimedia,pixabay'],
            'query' => ['required', 'string', 'min:2', 'max:120'],
            'image_type' => ['nullable', 'in:all,photo,illustration,vector'],
        ], [
            'query.required' => 'Masukkan kata kunci pencarian gambar.',
            'query.min' => 'Kata kunci minimal 2 karakter.',
        ]);

        $setting = Schema::hasTable('rpp_ai_settings') ? RppAiSetting::query()->first() : null;

        if ($validated['source'] === 'pixabay' && empty($setting?->getDecryptedPixabayApiKey())) {
            return response()->json([
                'message' => 'API Key Pixabay belum diatur. Silakan isi di tab Pengaturan AI atau gunakan tab Wikimedia Commons (tanpa API key).',
            ], 422);
        }

        try {
            $items = $imageService->searchCatalogImages(
                $setting,
                $validated['source'],
                $validated['query'],
                $validated['image_type'] ?? 'all',
                12
            );
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Gagal mencari gambar dari penyedia eksternal.',
            ], 502);
        }

        return response()->json([
            'source' => $validated['source'],
            'items' => $items,
        ]);
    }

    public function importImage(Request $request, ModulAjarImageService $imageService): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'url:https', 'max:1000'],
            'caption' => ['nullable', 'string', 'max:150'],
        ], [
            'url.required' => 'URL gambar tidak valid.',
            'url.url' => 'URL gambar harus menggunakan protokol HTTPS yang valid.',
        ]);

        try {
            $saved = $imageService->importFromRemoteUrl(
                $validated['url'],
                $validated['caption'] ?? null
            );
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Gagal mengimpor gambar ke penyimpanan Modul Ajar.',
            ], 422);
        }

        return response()->json([
            'message' => 'Gambar berhasil disimpan dan disisipkan ke Modul Ajar.',
            'url' => $saved['url'],
            'filename' => $saved['filename'],
            'caption' => trim((string) ($validated['caption'] ?? '')) ?: 'Ilustrasi Materi',
            'source' => $saved['source'] ?? 'remote',
        ], 201);
    }

    public function uploadImage(Request $request, ModulAjarImageService $imageService): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'caption' => ['nullable', 'string', 'max:150'],
        ], [
            'image.required' => 'Pilih berkas gambar terlebih dahulu.',
            'image.image' => 'Berkas harus berupa gambar (JPG, PNG, atau WEBP).',
            'image.max' => 'Ukuran gambar maksimal 4 MB.',
        ]);

        try {
            $saved = $imageService->storeUploadedImage($request->file('image'));
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Gagal memproses gambar yang diunggah.',
            ], 422);
        }

        return response()->json([
            'message' => 'Gambar berhasil diunggah dan disisipkan ke Modul Ajar.',
            'url' => $saved['url'],
            'filename' => $saved['filename'],
            'caption' => trim((string) ($validated['caption'] ?? '')) ?: 'Ilustrasi Materi',
        ], 201);
    }

    public function serveImage(string $filename): BinaryFileResponse
    {
        $path = ModulAjarImageService::resolveLocalPath($filename);
        if ($path === null) {
            abort(404);
        }

        return response()->file($path, [
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }

    public function refineAi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'instruction' => ['required', 'string', 'min:3', 'max:1000'],
            'target_section' => ['nullable', 'string', 'max:60'],
            'unit' => ['nullable', 'string', 'max:120'],
            'kelas' => ['nullable', 'string', 'max:80'],
            'fase' => ['nullable', 'string', 'max:20'],
            'mapel' => ['nullable', 'string', 'max:150'],
            'topik_materi' => ['nullable', 'string', 'max:255'],
            'alokasi_waktu' => ['nullable', 'string', 'max:80'],
            'model_pembelajaran' => ['nullable', 'string', 'max:120'],
            'capaian_pembelajaran' => ['nullable', 'string'],
            'tujuan_pembelajaran' => ['nullable', 'string'],
            'profil_pelajar' => ['nullable', 'string'],
            'sarana_prasarana' => ['nullable', 'string'],
            'pemahaman_bermakna' => ['nullable', 'string'],
            'pertanyaan_pemantik' => ['nullable', 'string'],
            'kegiatan_pendahuluan' => ['nullable', 'string'],
            'kegiatan_inti' => ['nullable', 'string'],
            'kegiatan_penutup' => ['nullable', 'string'],
            'asesmen' => ['nullable', 'string'],
            'lkpd_ringkas' => ['nullable', 'string'],
            'refleksi_guru' => ['nullable', 'string'],
            'include_illustration' => ['nullable', 'boolean'],
        ], [
            'instruction.required' => 'Tuliskan perintah lanjutan untuk AI terlebih dahulu.',
            'instruction.min' => 'Perintah lanjutan minimal 3 karakter.',
        ]);

        [$setting, $usage, $limit, $errorResponse] = $this->resolveAuthorizedAiContext($request);
        if ($errorResponse !== null) {
            return $errorResponse;
        }

        $canIncludeIllustration = (bool) ($validated['include_illustration'] ?? false)
            && Schema::hasColumn('rpp_ai_settings', 'image_enabled')
            && $setting->image_enabled
            && ! empty($setting->cf_account_id)
            && ! empty($setting->getDecryptedCfApiToken());

        try {
            $result = $this->aiService->refine(
                $setting,
                $validated,
                $validated['instruction'],
                (string) ($validated['target_section'] ?? 'all'),
                $canIncludeIllustration
            );
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Terjadi kendala saat menyempurnakan Modul Ajar via AI.',
            ], 502);
        }

        $usage->increment('count');
        $usage->update(['last_provider' => $result['provider']]);
        $usage->refresh();

        return response()->json([
            'message' => 'Modul Ajar berhasil disempurnakan oleh AI sesuai perintah Anda.',
            'draft' => $result['data'],
            'illustration' => $result['illustration'] ?? null,
            'ai_provider' => $result['provider'],
            'ai_model' => $result['model'],
            'used_today' => (int) $usage->count,
            'remaining_today' => max(0, $limit - (int) $usage->count),
        ]);
    }

    public function downloadPdf(Request $request, ModulAjarPdfService $pdfService): HttpResponse
    {
        [$validated, $yearLabel] = $this->resolveExportContext($request);
        $pdfBytes = $pdfService->generatePdf($validated, $yearLabel);
        $filename = $this->buildExportFilename($validated, 'pdf');

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function downloadDocx(Request $request, ModulAjarDocxService $docxService): HttpResponse
    {
        [$validated, $yearLabel] = $this->resolveExportContext($request);
        $docxBytes = $docxService->generateDocx($validated, $yearLabel);
        $filename = $this->buildExportFilename($validated, 'docx');

        return response($docxBytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function resolveExportContext(Request $request): array
    {
        $validated = $request->validate([
            'unit' => ['nullable', 'string', 'max:120'],
            'kelas' => ['nullable', 'string', 'max:80'],
            'fase' => ['nullable', 'string', 'max:20'],
            'mapel' => ['nullable', 'string', 'max:150'],
            'topik_materi' => ['nullable', 'string', 'max:255'],
            'alokasi_waktu' => ['nullable', 'string', 'max:80'],
            'model_pembelajaran' => ['nullable', 'string', 'max:120'],
            'guru_name' => ['nullable', 'string', 'max:150'],
            'capaian_pembelajaran' => ['nullable', 'string'],
            'tujuan_pembelajaran' => ['nullable', 'string'],
            'profil_pelajar' => ['nullable', 'string'],
            'sarana_prasarana' => ['nullable', 'string'],
            'pemahaman_bermakna' => ['nullable', 'string'],
            'pertanyaan_pemantik' => ['nullable', 'string'],
            'kegiatan_pendahuluan' => ['nullable', 'string'],
            'kegiatan_inti' => ['nullable', 'string'],
            'kegiatan_penutup' => ['nullable', 'string'],
            'asesmen' => ['nullable', 'string'],
            'lkpd_ringkas' => ['nullable', 'string'],
            'refleksi_guru' => ['nullable', 'string'],
        ]);

        $activeYear = Schema::hasTable('academic_years') ? AcademicYear::current() : null;
        $yearLabel = $activeYear ? "{$activeYear->name} ({$activeYear->semester})" : '-';

        return [$validated, $yearLabel];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function buildExportFilename(array $validated, string $extension): string
    {
        $rawSlug = trim(($validated['mapel'] ?? 'Modul_Ajar').'_'.($validated['kelas'] ?? '').'_'.($validated['topik_materi'] ?? ''));
        $safeSlug = trim((string) preg_replace('/[^a-zA-Z0-9_-]+/', '_', $rawSlug), '_');

        return 'Modul_Ajar_'.($safeSlug !== '' ? substr($safeSlug, 0, 75) : 'Dokumen').".{$extension}";
    }

    /**
     * @return array{0: ?RppAiSetting, 1: ?RppAiUsageLog, 2: int, 3: ?JsonResponse}
     */
    private function resolveAuthorizedAiContext(Request $request): array
    {
        if (! Schema::hasTable('rpp_ai_settings') || ! Schema::hasTable('rpp_ai_usage_logs')) {
            return [null, null, 0, response()->json(['message' => 'Tabel pengaturan AI Modul Ajar belum tersedia.'], 503)];
        }

        $setting = RppAiSetting::query()->first();
        if (! $setting || ! $setting->is_enabled) {
            return [null, null, 0, response()->json(['message' => 'Fitur AI Susun Modul Ajar saat ini sedang dinonaktifkan oleh admin.'], 403)];
        }

        if (empty($setting->getDecryptedApiKey())) {
            return [null, null, 0, response()->json(['message' => 'API Key AI belum diatur. Hubungi Superadmin untuk mengatur di tab Pengaturan AI.'], 422)];
        }

        $user = $request->user();
        $today = now()->toDateString();
        $usage = RppAiUsageLog::where('user_id', $user->id)
            ->whereDate('usage_date', $today)
            ->first();

        if (! $usage) {
            $usage = RppAiUsageLog::create([
                'user_id' => $user->id,
                'usage_date' => $today,
                'count' => 0,
            ]);
        }

        $limit = max(1, (int) $setting->daily_limit_per_user);
        if ($user->role !== 'superadmin' && $usage->count >= $limit) {
            return [
                null,
                null,
                $limit,
                response()->json([
                    'message' => "Batas kuota harian ({$limit}x susun Modul Ajar AI per hari) telah tercapai. Anda masih dapat menyusun/mengedit secara manual.",
                ], 429),
            ];
        }

        return [$setting, $usage, $limit, null];
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $this->validatePlan($request);
        $activeYear = Schema::hasTable('academic_years') ? AcademicYear::current() : null;

        $plan = RppLessonPlan::create([
            ...$validated,
            'academic_year_id' => $activeYear?->id,
            'user_id' => $request->user()?->id,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Modul Ajar berhasil disimpan ke arsip.',
                'plan' => $this->formatPlan($plan),
            ], 201);
        }

        return redirect()->back()->with('success', 'Modul Ajar berhasil disimpan ke arsip.');
    }

    public function update(Request $request, RppLessonPlan $rppLessonPlan): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if ($user?->role !== 'superadmin' && (int) $rppLessonPlan->user_id !== (int) $user?->id) {
            abort(403, 'Anda tidak memiliki izin mengubah Modul Ajar milik guru lain.');
        }

        $validated = $this->validatePlan($request);
        $rppLessonPlan->update($validated);
        $rppLessonPlan->refresh();

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Perubahan Modul Ajar berhasil disimpan.',
                'plan' => $this->formatPlan($rppLessonPlan),
            ]);
        }

        return redirect()->back()->with('success', 'Perubahan Modul Ajar berhasil disimpan.');
    }

    public function destroy(Request $request, RppLessonPlan $rppLessonPlan): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        if ($user?->role !== 'superadmin' && (int) $rppLessonPlan->user_id !== (int) $user?->id) {
            abort(403, 'Anda tidak memiliki izin menghapus Modul Ajar milik guru lain.');
        }

        $deletedId = (int) $rppLessonPlan->id;
        $rppLessonPlan->delete();

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Modul Ajar berhasil dihapus.',
                'deleted_id' => $deletedId,
            ]);
        }

        return redirect()->back()->with('success', 'Modul Ajar berhasil dihapus.');
    }

    public function updateSettings(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->user()?->role !== 'superadmin') {
            abort(403, 'Hanya Superadmin yang dapat mengatur konfigurasi AI RPP.');
        }

        $validated = $request->validate([
            'is_enabled' => ['required', 'boolean'],
            'provider' => ['required', 'in:gemini,groq,openrouter'],
            'model' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_api_key' => ['nullable', 'boolean'],
            'fallback_provider' => ['nullable', 'in:gemini,groq,openrouter'],
            'fallback_model' => ['nullable', 'string', 'max:120'],
            'fallback_api_key' => ['nullable', 'string', 'max:500'],
            'clear_fallback_key' => ['nullable', 'boolean'],
            'daily_limit_per_user' => ['required', 'integer', 'min:1', 'max:200'],
            'image_enabled' => ['nullable', 'boolean'],
            'image_provider' => ['nullable', 'in:pixabay,wikimedia,cloudflare'],
            'image_model' => ['nullable', 'string', 'max:120'],
            'cf_account_id' => ['nullable', 'string', 'max:120'],
            'cf_api_token' => ['nullable', 'string', 'max:500'],
            'clear_cf_token' => ['nullable', 'boolean'],
            'pixabay_api_key' => ['nullable', 'string', 'max:300'],
            'clear_pixabay_key' => ['nullable', 'boolean'],
            'image_daily_limit_per_user' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $setting = RppAiSetting::query()->first() ?? new RppAiSetting;
        $setting->is_enabled = (bool) $validated['is_enabled'];
        $setting->provider = $validated['provider'];
        $setting->model = trim((string) ($validated['model'] ?? '')) ?: null;
        $setting->fallback_provider = trim((string) ($validated['fallback_provider'] ?? '')) ?: null;
        $setting->fallback_model = trim((string) ($validated['fallback_model'] ?? '')) ?: null;
        $setting->daily_limit_per_user = (int) $validated['daily_limit_per_user'];
        $setting->updated_by = $request->user()?->id;

        if (! empty($validated['clear_api_key'])) {
            $setting->setPlainApiKey(null);
        } elseif (! empty(trim((string) ($validated['api_key'] ?? '')))) {
            $setting->setPlainApiKey($validated['api_key']);
        }

        if (! empty($validated['clear_fallback_key'])) {
            $setting->setPlainFallbackApiKey(null);
        } elseif (! empty(trim((string) ($validated['fallback_api_key'] ?? '')))) {
            $setting->setPlainFallbackApiKey($validated['fallback_api_key']);
        }

        $hasImageColumns = Schema::hasColumn('rpp_ai_settings', 'image_enabled');
        $hasPixabayColumn = Schema::hasColumn('rpp_ai_settings', 'pixabay_api_key_encrypted');
        if ($hasImageColumns) {
            $setting->image_enabled = (bool) ($validated['image_enabled'] ?? false);
            $setting->image_provider = in_array($validated['image_provider'] ?? null, ['pixabay', 'wikimedia', 'cloudflare'], true)
                ? $validated['image_provider']
                : ($setting->image_provider ?: 'cloudflare');
            $setting->image_model = trim((string) ($validated['image_model'] ?? '')) ?: '@cf/black-forest-labs/flux-1-schnell';
            $setting->cf_account_id = trim((string) ($validated['cf_account_id'] ?? '')) ?: null;
            $setting->image_daily_limit_per_user = (int) ($validated['image_daily_limit_per_user'] ?? 5);

            if (! empty($validated['clear_cf_token'])) {
                $setting->setPlainCfApiToken(null);
            } elseif (! empty(trim((string) ($validated['cf_api_token'] ?? '')))) {
                $setting->setPlainCfApiToken($validated['cf_api_token']);
            }

            if ($hasPixabayColumn) {
                if (! empty($validated['clear_pixabay_key'])) {
                    $setting->setPlainPixabayApiKey(null);
                } elseif (! empty(trim((string) ($validated['pixabay_api_key'] ?? '')))) {
                    $setting->setPlainPixabayApiKey($validated['pixabay_api_key']);
                }
            }
        }

        $setting->save();

        $hasCfKey = $hasImageColumns && ! empty($setting->cf_account_id) && ! empty($setting->getDecryptedCfApiToken());
        $hasPixabayKey = $hasPixabayColumn && ! empty($setting->getDecryptedPixabayApiKey());
        $activeImageProvider = $hasImageColumns ? $setting->image_provider : 'cloudflare';
        $hasImageKey = match ($activeImageProvider) {
            'wikimedia' => true,
            'pixabay' => $hasPixabayKey,
            default => $hasCfKey,
        };

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Pengaturan AI Modul Ajar berhasil disimpan.',
                'has_api_key' => ! empty($setting->getDecryptedApiKey()),
                'masked_api_key' => $setting->getMaskedApiKey(),
                'has_fallback_key' => ! empty($setting->getDecryptedFallbackApiKey()),
                'masked_fallback_key' => $setting->getMaskedFallbackApiKey(),
                'image_provider' => $activeImageProvider,
                'has_image_key' => $hasImageKey,
                'has_cf_key' => $hasCfKey,
                'has_pixabay_key' => $hasPixabayKey,
                'masked_cf_api_token' => $hasImageColumns ? $setting->getMaskedCfApiToken() : null,
                'masked_pixabay_api_key' => $hasPixabayColumn ? $setting->getMaskedPixabayApiKey() : null,
            ]);
        }

        return redirect()->back()->with('success', 'Pengaturan AI RPP berhasil disimpan.');
    }

    public function testImageSettings(Request $request, ModulAjarImageService $imageService): JsonResponse
    {
        if ($request->user()?->role !== 'superadmin') {
            abort(403, 'Hanya Superadmin yang dapat menguji koneksi gambar AI.');
        }

        $validated = $request->validate([
            'image_provider' => ['nullable', 'in:pixabay,wikimedia,cloudflare'],
            'pixabay_api_key' => ['nullable', 'string', 'max:300'],
            'cf_account_id' => ['nullable', 'string', 'max:120'],
            'cf_api_token' => ['nullable', 'string', 'max:500'],
            'image_model' => ['nullable', 'string', 'max:120'],
        ]);

        $setting = RppAiSetting::query()->first();
        $provider = $validated['image_provider'] ?? ($setting?->image_provider ?: 'cloudflare');

        if ($provider === 'wikimedia') {
            try {
                $result = $imageService->testWikimediaConnection();

                return response()->json([
                    'ok' => true,
                    'message' => $result['message'],
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage() ?: 'Tes koneksi Wikimedia Commons gagal.',
                ], 502);
            }
        }

        if ($provider === 'pixabay') {
            $pixabayKey = trim((string) ($validated['pixabay_api_key'] ?? '')) ?: trim((string) ($setting?->getDecryptedPixabayApiKey() ?? ''));
            if ($pixabayKey === '') {
                return response()->json(['message' => 'Masukkan API Key Pixabay terlebih dahulu.'], 422);
            }

            try {
                $result = $imageService->testPixabayConnection($pixabayKey);

                return response()->json([
                    'ok' => true,
                    'message' => $result['message'],
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'ok' => false,
                    'message' => $e->getMessage() ?: 'Tes koneksi Pixabay gagal.',
                ], 502);
            }
        }

        $accountId = trim((string) ($validated['cf_account_id'] ?? '')) ?: trim((string) ($setting?->cf_account_id ?? ''));
        $apiToken = trim((string) ($validated['cf_api_token'] ?? '')) ?: trim((string) ($setting?->getDecryptedCfApiToken() ?? ''));

        if ($accountId === '' || $apiToken === '') {
            return response()->json(['message' => 'Masukkan Account ID dan API Token Cloudflare terlebih dahulu.'], 422);
        }

        try {
            $result = $imageService->testConnection(
                $accountId,
                $apiToken,
                $validated['image_model'] ?? null
            );

            return response()->json([
                'ok' => true,
                'message' => "{$result['message']} (Model: {$result['model']})",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage() ?: 'Tes koneksi Cloudflare Workers AI gagal.',
            ], 502);
        }
    }

    public function testSettings(Request $request): JsonResponse
    {
        if ($request->user()?->role !== 'superadmin') {
            abort(403, 'Hanya Superadmin yang dapat menguji koneksi AI.');
        }

        $validated = $request->validate([
            'provider' => ['required', 'in:gemini,groq,openrouter'],
            'model' => ['nullable', 'string', 'max:120'],
            'api_key' => ['nullable', 'string', 'max:500'],
        ]);

        $setting = RppAiSetting::query()->first();
        $plainKey = trim((string) ($validated['api_key'] ?? ''));
        if ($plainKey === '' && $setting) {
            $plainKey = (string) ($setting->getDecryptedApiKey() ?? '');
        }

        if ($plainKey === '') {
            return response()->json(['message' => 'Masukkan API Key terlebih dahulu untuk menguji koneksi.'], 422);
        }

        try {
            $result = $this->aiService->testConnection(
                $validated['provider'],
                $validated['model'] ?? null,
                $plainKey
            );

            return response()->json([
                'ok' => true,
                'message' => "{$result['message']} (Model: {$result['model']})",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage() ?: 'Tes koneksi gagal.',
            ], 502);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePlan(Request $request): array
    {
        return $request->validate([
            'classroom_id' => ['nullable', 'integer', 'exists:classrooms,id'],
            'unit' => ['required', 'string', 'max:120'],
            'jenjang' => ['nullable', 'string', 'max:40'],
            'kelas' => ['required', 'string', 'max:80'],
            'fase' => ['nullable', 'string', 'max:20'],
            'mapel' => ['required', 'string', 'max:150'],
            'topik_materi' => ['required', 'string', 'max:255'],
            'subtopik' => ['nullable', 'string', 'max:2000'],
            'alokasi_waktu' => ['required', 'string', 'max:80'],
            'model_pembelajaran' => ['nullable', 'string', 'max:120'],
            'guru_name' => ['nullable', 'string', 'max:150'],
            'capaian_pembelajaran' => ['nullable', 'string', 'max:8000'],
            'tujuan_pembelajaran' => ['required', 'string', 'max:8000'],
            'profil_pelajar' => ['nullable', 'string', 'max:255'],
            'sarana_prasarana' => ['nullable', 'string', 'max:4000'],
            'pemahaman_bermakna' => ['nullable', 'string', 'max:4000'],
            'pertanyaan_pemantik' => ['nullable', 'string', 'max:4000'],
            'kegiatan_pendahuluan' => ['required', 'string', 'max:12000'],
            'kegiatan_inti' => ['required', 'string', 'max:20000'],
            'kegiatan_penutup' => ['required', 'string', 'max:12000'],
            'asesmen' => ['required', 'string', 'max:12000'],
            'lkpd_ringkas' => ['nullable', 'string', 'max:12000'],
            'refleksi_guru' => ['nullable', 'string', 'max:6000'],
            'generated_by_ai' => ['nullable', 'boolean'],
            'ai_provider' => ['nullable', 'string', 'max:40'],
            'ai_model' => ['nullable', 'string', 'max:120'],
        ], [
            'unit.required' => 'Unit wajib diisi.',
            'kelas.required' => 'Kelas wajib diisi.',
            'mapel.required' => 'Mata pelajaran wajib diisi.',
            'topik_materi.required' => 'Topik/materi wajib diisi.',
            'tujuan_pembelajaran.required' => 'Tujuan pembelajaran wajib diisi.',
            'kegiatan_pendahuluan.required' => 'Kegiatan pendahuluan wajib diisi.',
            'kegiatan_inti.required' => 'Kegiatan inti wajib diisi.',
            'kegiatan_penutup.required' => 'Kegiatan penutup wajib diisi.',
            'asesmen.required' => 'Asesmen wajib diisi.',
        ]);
    }

    private function resolveFase(string $jenjang, int $grade): string
    {
        $upper = strtoupper(trim($jenjang));
        if ($upper === 'TK' || $upper === 'PAUD' || $upper === 'KB') {
            return 'Fase Fondasi';
        }
        if ($upper === 'SD' || ($grade >= 1 && $grade <= 6)) {
            if ($grade <= 2) {
                return 'Fase A';
            }
            if ($grade <= 4) {
                return 'Fase B';
            }

            return 'Fase C';
        }
        if ($upper === 'SMP' || ($grade >= 7 && $grade <= 9)) {
            return 'Fase D';
        }
        if ($upper === 'SMA' || $upper === 'SMK' || $grade >= 10) {
            return $grade === 10 ? 'Fase E' : 'Fase F';
        }

        return 'Fase Umum';
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPlan(RppLessonPlan $plan): array
    {
        return [
            'id' => (int) $plan->id,
            'classroom_id' => $plan->classroom_id ? (int) $plan->classroom_id : null,
            'user_id' => $plan->user_id ? (int) $plan->user_id : null,
            'unit' => $plan->unit,
            'jenjang' => $plan->jenjang,
            'kelas' => $plan->kelas,
            'fase' => $plan->fase,
            'mapel' => $plan->mapel,
            'topik_materi' => $plan->topik_materi,
            'alokasi_waktu' => $plan->alokasi_waktu,
            'model_pembelajaran' => $plan->model_pembelajaran,
            'guru_name' => $plan->guru_name,
            'capaian_pembelajaran' => $plan->capaian_pembelajaran,
            'tujuan_pembelajaran' => $plan->tujuan_pembelajaran,
            'profil_pelajar' => $plan->profil_pelajar,
            'sarana_prasarana' => $plan->sarana_prasarana,
            'pemahaman_bermakna' => $plan->pemahaman_bermakna,
            'pertanyaan_pemantik' => $plan->pertanyaan_pemantik,
            'kegiatan_pendahuluan' => $plan->kegiatan_pendahuluan,
            'kegiatan_inti' => $plan->kegiatan_inti,
            'kegiatan_penutup' => $plan->kegiatan_penutup,
            'asesmen' => $plan->asesmen,
            'lkpd_ringkas' => $plan->lkpd_ringkas,
            'refleksi_guru' => $plan->refleksi_guru,
            'generated_by_ai' => (bool) $plan->generated_by_ai,
            'ai_provider' => $plan->ai_provider,
            'ai_model' => $plan->ai_model,
            'updated_at_human' => $plan->updated_at?->translatedFormat('d M Y, H:i'),
        ];
    }
}
