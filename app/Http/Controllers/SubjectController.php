<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function index(Request $request): Response
    {
        $tableReady = Schema::hasTable('subjects');
        $activeYear = Schema::hasTable('academic_years') ? AcademicYear::current() : null;
        $unitConfigs = Subject::resolveFormalUnitConfigs();

        $requestedUnit = trim((string) $request->query('unit', ''));
        $availableUnitNames = array_column($unitConfigs, 'name');
        $selectedUnit = ($requestedUnit !== '' && in_array($requestedUnit, $availableUnitNames, true))
            ? $requestedUnit
            : ($unitConfigs[0]['name'] ?? 'SMPIT');

        $subjects = [];
        $unitCounts = [];

        if ($tableReady) {
            $allSubjects = Subject::query()
                ->orderBy('unit')
                ->orderBy('order')
                ->orderBy('id')
                ->get();

            foreach ($allSubjects as $sub) {
                $unitCounts[$sub->unit] = ($unitCounts[$sub->unit] ?? 0) + 1;
            }

            $subjects = $allSubjects
                ->map(fn (Subject $s): array => [
                    'id' => (int) $s->id,
                    'unit' => $s->unit,
                    'name' => $s->name,
                    'category' => $s->category ?: 'Wajib',
                    'jp_per_week' => (int) $s->jp_per_week,
                    'minutes_per_jp' => (int) $s->minutes_per_jp,
                    'order' => (int) $s->order,
                    'is_active' => (bool) $s->is_active,
                ])
                ->values()
                ->all();
        }

        $unitTabs = array_map(fn (array $cfg): array => [
            'name' => $cfg['name'],
            'levels' => $cfg['levels'],
            'is_smp' => $cfg['is_smp'],
            'default_minutes' => $cfg['default_minutes'],
            'count' => (int) ($unitCounts[$cfg['name']] ?? 0),
        ], $unitConfigs);

        return Inertia::render('Pembelajaran/Subjects', [
            'tableReady' => $tableReady,
            'activeAcademicYear' => $activeYear ? [
                'id' => (int) $activeYear->id,
                'name' => $activeYear->name,
                'semester' => $activeYear->semester,
            ] : null,
            'unitTabs' => $unitTabs,
            'initialUnit' => $selectedUnit,
            'subjects' => $subjects,
            'smpReferenceMeta' => [
                'regulation' => 'Permendikbudristek No. 12 Tahun 2024 (Kurikulum Merdeka Fase D — SMP)',
                'jp_minutes' => 40,
                'mandatory_intra_jp' => 29,
                'mandatory_p5_jp' => 10,
                'mandatory_total_jp' => 39,
                'mulok_max_jp' => 2,
                'template_items' => Subject::defaultSmpSubjects(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'unit' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'in:Wajib,Muatan Lokal,Khas Unit'],
            'jp_per_week' => ['required', 'integer', 'min:1', 'max:40'],
            'minutes_per_jp' => ['required', 'integer', 'min:15', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'unit.required' => 'Unit pendidikan wajib dipilih.',
            'name.required' => 'Nama mata pelajaran wajib diisi.',
            'name.max' => 'Nama mata pelajaran maksimal 150 karakter.',
            'category.in' => 'Kategori mapel harus Wajib, Muatan Lokal, atau Khas Unit.',
            'jp_per_week.required' => 'Jumlah JP per minggu wajib diisi.',
            'jp_per_week.min' => 'Jumlah JP minimal 1 JP.',
            'jp_per_week.max' => 'Jumlah JP maksimal 40 JP.',
            'minutes_per_jp.required' => 'Durasi menit per JP wajib diisi.',
            'minutes_per_jp.min' => 'Durasi per JP minimal 15 menit.',
            'minutes_per_jp.max' => 'Durasi per JP maksimal 120 menit.',
        ]);

        $unit = trim($validated['unit']);
        $name = preg_replace('/\s+/', ' ', trim($validated['name'])) ?: '';

        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Nama mata pelajaran tidak boleh kosong.',
            ]);
        }

        $exists = Subject::query()
            ->where('unit', $unit)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => "Mata pelajaran \"{$name}\" sudah terdaftar pada unit ini.",
            ]);
        }

        $nextOrder = ((int) Subject::query()->where('unit', $unit)->max('order')) + 1;

        Subject::create([
            'unit' => $unit,
            'name' => $name,
            'category' => $validated['category'],
            'jp_per_week' => (int) $validated['jp_per_week'],
            'minutes_per_jp' => (int) $validated['minutes_per_jp'],
            'order' => $nextOrder,
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return back()->with('success', "Mata pelajaran \"{$name}\" berhasil ditambahkan.");
    }

    public function update(Request $request, Subject $subject): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category' => ['required', 'string', 'in:Wajib,Muatan Lokal,Khas Unit'],
            'jp_per_week' => ['required', 'integer', 'min:1', 'max:40'],
            'minutes_per_jp' => ['required', 'integer', 'min:15', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'name.required' => 'Nama mata pelajaran wajib diisi.',
            'category.in' => 'Kategori mapel harus Wajib, Muatan Lokal, atau Khas Unit.',
            'jp_per_week.min' => 'Jumlah JP minimal 1 JP.',
            'jp_per_week.max' => 'Jumlah JP maksimal 40 JP.',
            'minutes_per_jp.min' => 'Durasi per JP minimal 15 menit.',
            'minutes_per_jp.max' => 'Durasi per JP maksimal 120 menit.',
        ]);

        $name = preg_replace('/\s+/', ' ', trim($validated['name'])) ?: '';
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => 'Nama mata pelajaran tidak boleh kosong.',
            ]);
        }

        $exists = Subject::query()
            ->where('unit', $subject->unit)
            ->where('id', '!=', $subject->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => "Mata pelajaran \"{$name}\" sudah ada pada unit {$subject->unit}.",
            ]);
        }

        $subject->update([
            'name' => $name,
            'category' => $validated['category'],
            'jp_per_week' => (int) $validated['jp_per_week'],
            'minutes_per_jp' => (int) $validated['minutes_per_jp'],
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $subject->is_active,
            'order' => array_key_exists('order', $validated) && $validated['order'] !== null
                ? (int) $validated['order']
                : $subject->order,
        ]);

        return back()->with('success', "Perubahan pada mapel \"{$name}\" berhasil disimpan.");
    }

    public function bulkUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'unit' => ['required', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:subjects,id'],
            'items.*.name' => ['required', 'string', 'max:150'],
            'items.*.category' => ['required', 'string', 'in:Wajib,Muatan Lokal,Khas Unit'],
            'items.*.jp_per_week' => ['required', 'integer', 'min:1', 'max:40'],
            'items.*.minutes_per_jp' => ['required', 'integer', 'min:15', 'max:120'],
            'items.*.is_active' => ['nullable', 'boolean'],
            'items.*.order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'items.required' => 'Tidak ada daftar mapel yang dikirim.',
            'items.*.name.required' => 'Setiap baris wajib memiliki nama mata pelajaran.',
            'items.*.jp_per_week.min' => 'Jumlah JP minimal 1.',
            'items.*.jp_per_week.max' => 'Jumlah JP maksimal 40.',
            'items.*.minutes_per_jp.min' => 'Menit per JP minimal 15.',
            'items.*.minutes_per_jp.max' => 'Menit per JP maksimal 120.',
        ]);

        $unit = trim($validated['unit']);
        $seenNames = [];

        foreach ($validated['items'] as $idx => $item) {
            $cleanName = preg_replace('/\s+/', ' ', trim($item['name'])) ?: '';
            $lower = mb_strtolower($cleanName);
            if ($cleanName === '') {
                throw ValidationException::withMessages([
                    "items.{$idx}.name" => 'Nama mata pelajaran tidak boleh kosong.',
                ]);
            }
            if (isset($seenNames[$lower])) {
                throw ValidationException::withMessages([
                    "items.{$idx}.name" => "Nama mata pelajaran \"{$cleanName}\" terduplikasi pada daftar.",
                ]);
            }
            $seenNames[$lower] = true;
        }

        $ids = array_column($validated['items'], 'id');
        $subjects = Subject::query()
            ->where('unit', $unit)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        if ($subjects->count() !== count($ids)) {
            throw ValidationException::withMessages([
                'items' => 'Sebagian data mapel tidak cocok dengan unit yang dipilih.',
            ]);
        }

        DB::transaction(function () use ($validated, $subjects): void {
            foreach ($validated['items'] as $index => $item) {
                $subject = $subjects->get((int) $item['id']);
                if (! $subject) {
                    continue;
                }

                $cleanName = preg_replace('/\s+/', ' ', trim($item['name'])) ?: '';
                $subject->update([
                    'name' => $cleanName,
                    'category' => $item['category'],
                    'jp_per_week' => (int) $item['jp_per_week'],
                    'minutes_per_jp' => (int) $item['minutes_per_jp'],
                    'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                    'order' => array_key_exists('order', $item) && $item['order'] !== null
                        ? (int) $item['order']
                        : ($index + 1),
                ]);
            }
        });

        return back()->with('success', 'Seluruh perubahan daftar mata pelajaran & JP berhasil disimpan.');
    }

    public function seedSmpTemplate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'unit' => ['required', 'string', 'max:120'],
        ], [
            'unit.required' => 'Unit pendidikan wajib dipilih.',
        ]);

        $unit = trim($validated['unit']);
        $inserted = Subject::seedDefaultSmpForUnit($unit);

        if ($inserted > 0) {
            return back()->with('success', "Berhasil menambahkan {$inserted} mata pelajaran referensi SMP (Kurikulum Merdeka) untuk unit {$unit}.");
        }

        return back()->with('success', "Seluruh mata pelajaran referensi SMP sudah lengkap pada unit {$unit}.");
    }

    public function destroy(Subject $subject): RedirectResponse
    {
        $name = $subject->name;
        $subject->delete();

        return back()->with('success', "Mata pelajaran \"{$name}\" berhasil dihapus.");
    }
}
