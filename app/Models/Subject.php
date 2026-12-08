<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class Subject extends Model
{
    use HasFactory;

    protected $fillable = [
        'unit',
        'name',
        'category',
        'jp_per_week',
        'minutes_per_jp',
        'order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'jp_per_week' => 'integer',
            'minutes_per_jp' => 'integer',
            'order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (self $subject): void {
            if ($subject->wasChanged('name') && Schema::hasTable('teaching_assignments')) {
                TeachingAssignment::where('subject_id', $subject->id)
                    ->update(['subject_name' => $subject->name]);
            }
        });
    }

    /**
     * @return HasMany<SubjectMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(SubjectMaterial::class)
            ->orderBy('grade_level')
            ->orderBy('chapter_number')
            ->orderBy('id');
    }

    /**
     * Tentukan daftar tingkat kelas valid untuk suatu unit (mis. SMP -> ['7', '8', '9']).
     *
     * @param  array<int, string>  $levels
     * @return array<int, string>
     */
    public static function resolveGradeOptionsForUnit(string $unit, array $levels = []): array
    {
        $upperLevels = array_map(fn (string $l): string => strtoupper(trim($l)), $levels);
        $upperUnit = strtoupper($unit);
        $grades = [];

        if (in_array('TK', $upperLevels, true) || in_array('PAUD', $upperLevels, true) || in_array('KB', $upperLevels, true) || str_contains($upperUnit, 'TK') || str_contains($upperUnit, 'KB')) {
            $grades = array_merge($grades, ['A', 'B']);
        }
        if (in_array('SD', $upperLevels, true) || str_contains($upperUnit, 'SDIT') || str_contains($upperUnit, 'SD ')) {
            $grades = array_merge($grades, ['1', '2', '3', '4', '5', '6']);
        }
        if (in_array('SMP', $upperLevels, true) || str_contains($upperUnit, 'SMP')) {
            $grades = array_merge($grades, ['7', '8', '9']);
        }
        if (in_array('SMA', $upperLevels, true) || in_array('SMK', $upperLevels, true) || str_contains($upperUnit, 'SMA') || str_contains($upperUnit, 'SMK')) {
            $grades = array_merge($grades, ['10', '11', '12']);
        }

        if (Schema::hasTable('classrooms')) {
            $dbGrades = Classroom::query()
                ->where('unit', $unit)
                ->whereNotNull('grade')
                ->distinct()
                ->orderBy('grade')
                ->pluck('grade')
                ->map(fn ($g): string => (string) $g)
                ->all();

            foreach ($dbGrades as $g) {
                if ($g !== '' && ! in_array($g, $grades, true)) {
                    $grades[] = $g;
                }
            }
        }

        if (empty($grades)) {
            return ['7', '8', '9'];
        }

        return array_values(array_unique($grades));
    }

    /**
     * Tentukan kunci jenjang utama ('SD', 'SMP', atau 'SMA') dari unit.
     *
     * @param  array<int, string>  $levels
     */
    public static function resolveLevelKeyForUnit(string $unit, array $levels = []): string
    {
        $upperLevels = array_map(fn (string $l): string => strtoupper(trim($l)), $levels);
        $upperUnit = strtoupper($unit);

        if (in_array('SD', $upperLevels, true) || str_contains($upperUnit, 'SDIT') || str_contains($upperUnit, 'SD ')) {
            return 'SD';
        }

        if (in_array('SMA', $upperLevels, true) || in_array('SMK', $upperLevels, true) || str_contains($upperUnit, 'SMA') || str_contains($upperUnit, 'SMK')) {
            return 'SMA';
        }

        return 'SMP';
    }

    /**
     * Daftar mata pelajaran referensi SD Kurikulum Merdeka (Permendikbudristek No. 12 Tahun 2024, Fase A-C)
     * beserta Muatan Lokal & Kekhasan Sekolah Islam Terpadu (1 JP = 35 menit).
     *
     * @return array<int, array{name: string, category: string, jp_per_week: int, minutes_per_jp: int, order: int}>
     */
    public static function defaultSdSubjects(): array
    {
        return [
            ['name' => 'Pendidikan Agama Islam & Budi Pekerti', 'category' => 'Wajib', 'jp_per_week' => 4, 'minutes_per_jp' => 35, 'order' => 1],
            ['name' => 'Pendidikan Pancasila', 'category' => 'Wajib', 'jp_per_week' => 4, 'minutes_per_jp' => 35, 'order' => 2],
            ['name' => 'Bahasa Indonesia', 'category' => 'Wajib', 'jp_per_week' => 7, 'minutes_per_jp' => 35, 'order' => 3],
            ['name' => 'Matematika', 'category' => 'Wajib', 'jp_per_week' => 5, 'minutes_per_jp' => 35, 'order' => 4],
            ['name' => 'Ilmu Pengetahuan Alam & Sosial (IPAS)', 'category' => 'Wajib', 'jp_per_week' => 5, 'minutes_per_jp' => 35, 'order' => 5],
            ['name' => 'PJOK (Pendidikan Jasmani, Olahraga, & Kesehatan)', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 35, 'order' => 6],
            ['name' => 'Seni Budaya & Prakarya', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 35, 'order' => 7],
            ['name' => 'Bahasa Inggris', 'category' => 'Wajib', 'jp_per_week' => 2, 'minutes_per_jp' => 35, 'order' => 8],
            ['name' => 'Bahasa Jawa', 'category' => 'Muatan Lokal', 'jp_per_week' => 2, 'minutes_per_jp' => 35, 'order' => 9],
            ['name' => 'Bahasa Arab', 'category' => 'Khas Unit', 'jp_per_week' => 2, 'minutes_per_jp' => 35, 'order' => 10],
            ['name' => 'Al-Qur\'an Hadits / Tahfidz', 'category' => 'Khas Unit', 'jp_per_week' => 4, 'minutes_per_jp' => 35, 'order' => 11],
        ];
    }

    /**
     * Daftar mata pelajaran referensi SMP Kurikulum Merdeka (Permendikbudristek No. 12 Tahun 2024, Fase D)
     * beserta Muatan Lokal & Kekhasan Sekolah Islam Terpadu (1 JP = 40 menit).
     *
     * @return array<int, array{name: string, category: string, jp_per_week: int, minutes_per_jp: int, order: int}>
     */
    public static function defaultSmpSubjects(): array
    {
        return [
            ['name' => 'Pendidikan Agama Islam & Budi Pekerti', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 40, 'order' => 1],
            ['name' => 'Pendidikan Pancasila', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 40, 'order' => 2],
            ['name' => 'Bahasa Indonesia', 'category' => 'Wajib', 'jp_per_week' => 6, 'minutes_per_jp' => 40, 'order' => 3],
            ['name' => 'Matematika', 'category' => 'Wajib', 'jp_per_week' => 5, 'minutes_per_jp' => 40, 'order' => 4],
            ['name' => 'Ilmu Pengetahuan Alam (IPA)', 'category' => 'Wajib', 'jp_per_week' => 5, 'minutes_per_jp' => 40, 'order' => 5],
            ['name' => 'Ilmu Pengetahuan Sosial (IPS)', 'category' => 'Wajib', 'jp_per_week' => 4, 'minutes_per_jp' => 40, 'order' => 6],
            ['name' => 'Bahasa Inggris', 'category' => 'Wajib', 'jp_per_week' => 4, 'minutes_per_jp' => 40, 'order' => 7],
            ['name' => 'PJOK (Pendidikan Jasmani, Olahraga, & Kesehatan)', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 40, 'order' => 8],
            ['name' => 'Informatika', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 40, 'order' => 9],
            ['name' => 'Seni Budaya & Prakarya', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 40, 'order' => 10],
            ['name' => 'Bahasa Jawa', 'category' => 'Muatan Lokal', 'jp_per_week' => 2, 'minutes_per_jp' => 40, 'order' => 11],
            ['name' => 'Bahasa Arab', 'category' => 'Khas Unit', 'jp_per_week' => 2, 'minutes_per_jp' => 40, 'order' => 12],
            ['name' => 'Al-Qur\'an Hadits / Tahfidz', 'category' => 'Khas Unit', 'jp_per_week' => 2, 'minutes_per_jp' => 40, 'order' => 13],
        ];
    }

    /**
     * Daftar mata pelajaran referensi SMA Kurikulum Merdeka (Permendikbudristek No. 12 Tahun 2024, Fase E-F)
     * beserta Muatan Lokal & Kekhasan Sekolah Islam Terpadu (1 JP = 45 menit).
     *
     * @return array<int, array{name: string, category: string, jp_per_week: int, minutes_per_jp: int, order: int}>
     */
    public static function defaultSmaSubjects(): array
    {
        return [
            ['name' => 'Pendidikan Agama Islam & Budi Pekerti', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 45, 'order' => 1],
            ['name' => 'Pendidikan Pancasila', 'category' => 'Wajib', 'jp_per_week' => 2, 'minutes_per_jp' => 45, 'order' => 2],
            ['name' => 'Bahasa Indonesia', 'category' => 'Wajib', 'jp_per_week' => 4, 'minutes_per_jp' => 45, 'order' => 3],
            ['name' => 'Matematika', 'category' => 'Wajib', 'jp_per_week' => 4, 'minutes_per_jp' => 45, 'order' => 4],
            ['name' => 'Ilmu Pengetahuan Alam (Fisika, Kimia, Biologi)', 'category' => 'Wajib', 'jp_per_week' => 6, 'minutes_per_jp' => 45, 'order' => 5],
            ['name' => 'Ilmu Pengetahuan Sosial (Sosiologi, Ekonomi, Geografi)', 'category' => 'Wajib', 'jp_per_week' => 6, 'minutes_per_jp' => 45, 'order' => 6],
            ['name' => 'Sejarah', 'category' => 'Wajib', 'jp_per_week' => 2, 'minutes_per_jp' => 45, 'order' => 7],
            ['name' => 'Bahasa Inggris', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 45, 'order' => 8],
            ['name' => 'PJOK (Pendidikan Jasmani, Olahraga, & Kesehatan)', 'category' => 'Wajib', 'jp_per_week' => 3, 'minutes_per_jp' => 45, 'order' => 9],
            ['name' => 'Informatika', 'category' => 'Wajib', 'jp_per_week' => 2, 'minutes_per_jp' => 45, 'order' => 10],
            ['name' => 'Seni Budaya & Prakarya', 'category' => 'Wajib', 'jp_per_week' => 2, 'minutes_per_jp' => 45, 'order' => 11],
            ['name' => 'Bahasa Jawa', 'category' => 'Muatan Lokal', 'jp_per_week' => 2, 'minutes_per_jp' => 45, 'order' => 12],
            ['name' => 'Bahasa Arab', 'category' => 'Khas Unit', 'jp_per_week' => 2, 'minutes_per_jp' => 45, 'order' => 13],
            ['name' => 'Al-Qur\'an Hadits / Tahfidz', 'category' => 'Khas Unit', 'jp_per_week' => 2, 'minutes_per_jp' => 45, 'order' => 14],
        ];
    }

    /**
     * Ambil daftar mapel referensi sesuai jenjang ('SD', 'SMP', atau 'SMA').
     *
     * @return array<int, array{name: string, category: string, jp_per_week: int, minutes_per_jp: int, order: int}>
     */
    public static function defaultSubjectsForLevel(string $levelKey): array
    {
        return match (strtoupper(trim($levelKey))) {
            'SD' => self::defaultSdSubjects(),
            'SMA' => self::defaultSmaSubjects(),
            default => self::defaultSmpSubjects(),
        };
    }

    /**
     * Metadata & daftar referensi struktur kurikulum per jenjang (SD, SMP, SMA).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function referenceMetaByLevel(): array
    {
        return [
            'SD' => [
                'level_key' => 'SD',
                'level_label' => 'SD',
                'regulation' => 'Permendikbudristek No. 12 Tahun 2024 (Kurikulum Merdeka Fase A–C — SD)',
                'jp_minutes' => 35,
                'mandatory_intra_jp' => 26,
                'mandatory_p5_jp' => 7,
                'mandatory_total_jp' => 33,
                'mulok_max_jp' => 2,
                'template_items' => self::defaultSdSubjects(),
            ],
            'SMP' => [
                'level_key' => 'SMP',
                'level_label' => 'SMP',
                'regulation' => 'Permendikbudristek No. 12 Tahun 2024 (Kurikulum Merdeka Fase D — SMP)',
                'jp_minutes' => 40,
                'mandatory_intra_jp' => 29,
                'mandatory_p5_jp' => 10,
                'mandatory_total_jp' => 39,
                'mulok_max_jp' => 2,
                'template_items' => self::defaultSmpSubjects(),
            ],
            'SMA' => [
                'level_key' => 'SMA',
                'level_label' => 'SMA',
                'regulation' => 'Permendikbudristek No. 12 Tahun 2024 (Kurikulum Merdeka Fase E–F — SMA)',
                'jp_minutes' => 45,
                'mandatory_intra_jp' => 28,
                'mandatory_p5_jp' => 9,
                'mandatory_total_jp' => 37,
                'mulok_max_jp' => 2,
                'template_items' => self::defaultSmaSubjects(),
            ],
        ];
    }

    /**
     * Isi daftar mapel referensi sesuai jenjang unit tanpa menimpa mapel yang sudah ada.
     */
    public static function seedDefaultSubjectsForUnit(string $unit): int
    {
        $cleanUnit = trim($unit);
        if ($cleanUnit === '') {
            return 0;
        }

        $levelKey = self::resolveLevelKeyForUnit($cleanUnit);
        $inserted = 0;

        foreach (self::defaultSubjectsForLevel($levelKey) as $item) {
            $subject = self::firstOrCreate(
                [
                    'unit' => $cleanUnit,
                    'name' => $item['name'],
                ],
                [
                    'category' => $item['category'],
                    'jp_per_week' => $item['jp_per_week'],
                    'minutes_per_jp' => $item['minutes_per_jp'],
                    'order' => $item['order'],
                    'is_active' => true,
                ]
            );

            if ($subject->wasRecentlyCreated) {
                $inserted++;
            }
        }

        return $inserted;
    }

    /**
     * Isi daftar mapel referensi SMP ke suatu unit tanpa menimpa mapel yang sudah ada.
     */
    public static function seedDefaultSmpForUnit(string $unit): int
    {
        $cleanUnit = trim($unit);
        if ($cleanUnit === '') {
            return 0;
        }

        $inserted = 0;
        foreach (self::defaultSmpSubjects() as $item) {
            $subject = self::firstOrCreate(
                [
                    'unit' => $cleanUnit,
                    'name' => $item['name'],
                ],
                [
                    'category' => $item['category'],
                    'jp_per_week' => $item['jp_per_week'],
                    'minutes_per_jp' => $item['minutes_per_jp'],
                    'order' => $item['order'],
                    'is_active' => true,
                ]
            );

            if ($subject->wasRecentlyCreated) {
                $inserted++;
            }
        }

        return $inserted;
    }

    /**
     * Periksa apakah nama unit/jenjang merupakan unit pesantren (bukan sekolah formal).
     */
    public static function isPesantrenUnitName(?string $unit): bool
    {
        $upper = strtoupper(trim((string) $unit));

        return str_contains($upper, 'PPTQ')
            || str_contains($upper, 'PESANTREN')
            || str_contains($upper, 'PONDOK');
    }

    /**
     * Periksa apakah unit termasuk jenjang SMP.
     *
     * @param  array<int, string>  $levels
     */
    public static function isSmpUnit(string $unit, array $levels = []): bool
    {
        foreach ($levels as $lvl) {
            if (strtoupper(trim((string) $lvl)) === 'SMP') {
                return true;
            }
        }

        return str_contains(strtoupper($unit), 'SMP');
    }

    /**
     * Tentukan durasi default menit per 1 JP berdasarkan jenjang/nama unit.
     *
     * @param  array<int, string>  $levels
     */
    public static function resolveDefaultMinutesForUnit(string $unit, array $levels = []): int
    {
        $upperLevels = array_map(fn (string $l): string => strtoupper(trim($l)), $levels);
        $upperUnit = strtoupper($unit);

        if (in_array('SD', $upperLevels, true) || str_contains($upperUnit, 'SDIT') || str_contains($upperUnit, 'SD ')) {
            return 35;
        }

        if (in_array('SMA', $upperLevels, true) || in_array('SMK', $upperLevels, true) || str_contains($upperUnit, 'SMA') || str_contains($upperUnit, 'SMK')) {
            return 45;
        }

        if (in_array('TK', $upperLevels, true) || in_array('PAUD', $upperLevels, true) || in_array('KB', $upperLevels, true) || str_contains($upperUnit, 'TK') || str_contains($upperUnit, 'KB')) {
            return 30;
        }

        return 40;
    }

    /**
     * Ambil daftar konfigurasi unit formal yang tersedia di aplikasi.
     *
     * @return array<int, array{name: string, levels: array<int, string>, is_smp: bool, default_minutes: int}>
     */
    public static function resolveFormalUnitConfigs(): array
    {
        $configsByName = [];

        if (Schema::hasTable('school_units')) {
            $hasLevels = Schema::hasTable('school_levels') && Schema::hasTable('school_level_unit');
            $query = SchoolUnit::query()->orderBy('name');
            if ($hasLevels) {
                $query->with(['levels' => fn ($q) => $q->orderBy('order')->orderBy('name')]);
            }

            foreach ($query->get() as $unitModel) {
                if (self::isPesantrenUnitName($unitModel->name)) {
                    continue;
                }

                $levels = $hasLevels && $unitModel->relationLoaded('levels')
                    ? $unitModel->levels->pluck('name')->values()->all()
                    : [];

                $configsByName[$unitModel->name] = [
                    'name' => $unitModel->name,
                    'levels' => $levels,
                    'is_smp' => self::isSmpUnit($unitModel->name, $levels),
                    'default_minutes' => self::resolveDefaultMinutesForUnit($unitModel->name, $levels),
                ];
            }
        }

        if (Schema::hasTable('classrooms')) {
            $classroomUnits = Classroom::query()
                ->select(['unit', 'jenjang'])
                ->whereNotNull('unit')
                ->where('unit', '!=', '')
                ->distinct()
                ->orderBy('unit')
                ->get();

            foreach ($classroomUnits as $row) {
                $unitName = (string) $row->unit;
                if (self::isPesantrenUnitName($unitName)) {
                    continue;
                }

                if (! isset($configsByName[$unitName])) {
                    $levels = $row->jenjang ? [(string) $row->jenjang] : [];
                    $configsByName[$unitName] = [
                        'name' => $unitName,
                        'levels' => $levels,
                        'is_smp' => self::isSmpUnit($unitName, $levels),
                        'default_minutes' => self::resolveDefaultMinutesForUnit($unitName, $levels),
                    ];
                }
            }
        }

        if (Schema::hasTable('subjects')) {
            $subjectUnits = self::query()
                ->select('unit')
                ->whereNotNull('unit')
                ->where('unit', '!=', '')
                ->distinct()
                ->orderBy('unit')
                ->pluck('unit');

            foreach ($subjectUnits as $unitName) {
                $unitStr = (string) $unitName;
                if (self::isPesantrenUnitName($unitStr)) {
                    continue;
                }

                if (! isset($configsByName[$unitStr])) {
                    $configsByName[$unitStr] = [
                        'name' => $unitStr,
                        'levels' => self::isSmpUnit($unitStr) ? ['SMP'] : [],
                        'is_smp' => self::isSmpUnit($unitStr),
                        'default_minutes' => self::resolveDefaultMinutesForUnit($unitStr),
                    ];
                }
            }
        }

        if (empty($configsByName)) {
            return [
                ['name' => 'SDIT', 'levels' => ['SD'], 'is_smp' => false, 'default_minutes' => 35],
                ['name' => 'SMPIT', 'levels' => ['SMP'], 'is_smp' => true, 'default_minutes' => 40],
                ['name' => 'SMAIT', 'levels' => ['SMA'], 'is_smp' => false, 'default_minutes' => 45],
            ];
        }

        $configs = array_values($configsByName);

        // Urutkan unit secara berurutan: SDIT -> SMPIT -> SMAIT -> unit lainnya
        $unitOrder = static function (array $cfg): int {
            $level = self::resolveLevelKeyForUnit($cfg['name'], $cfg['levels'] ?? []);

            return match ($level) {
                'SD' => 1,
                'SMP' => 2,
                'SMA' => 3,
                default => 99,
            };
        };

        usort($configs, function (array $a, array $b) use ($unitOrder): int {
            $diff = $unitOrder($a) - $unitOrder($b);
            if ($diff !== 0) {
                return $diff;
            }

            return strcmp($a['name'], $b['name']);
        });

        return $configs;
    }

    /**
     * Ambil seluruh mapel aktif yang dikelompokkan berdasarkan nama unit.
     *
     * @return array<string, array<int, array{name: string, category: string, jp_per_week: int, minutes_per_jp: int}>>
     */
    public static function activeSubjectsByUnit(): array
    {
        if (! Schema::hasTable('subjects')) {
            return [];
        }

        $grouped = [];
        $rows = self::query()
            ->where('is_active', true)
            ->orderBy('unit')
            ->orderBy('order')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            $grouped[$row->unit][] = [
                'id' => (int) $row->id,
                'name' => $row->name,
                'category' => $row->category ?: 'Wajib',
                'jp_per_week' => (int) $row->jp_per_week,
                'minutes_per_jp' => (int) $row->minutes_per_jp,
            ];
        }

        return $grouped;
    }

    /**
     * Gabungkan daftar mapel dari master `subjects`, histori KBM, dan daftar bawaan.
     *
     * @param  array<int, string>  $fallback
     * @param  array<int, string>  $extraNames
     * @return array<int, string>
     */
    public static function resolveMapelSuggestions(array $fallback = [], array $extraNames = []): array
    {
        $configuredNames = Schema::hasTable('subjects')
            ? self::query()
                ->where('is_active', true)
                ->orderBy('order')
                ->pluck('name')
                ->all()
            : [];

        $merged = array_values(array_unique(array_filter(array_map(
            fn (string $v): string => trim($v),
            array_merge($configuredNames, $extraNames, $fallback)
        ))));

        sort($merged);

        return $merged;
    }
}
