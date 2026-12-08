<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Employee;
use App\Models\RolePermission;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class StatisticsController extends Controller
{
    /**
     * Display the statistics page with student counts, gender distribution, and classroom breakdown.
     */
    public function index(Request $request): Response
    {
        Cache::remember('classroom_jenjang_autofix_v1', 3600, function (): bool {
            Classroom::where('unit', 'LIKE', '%SMP%')->where('jenjang', 'SD')->update(['jenjang' => 'SMP']);
            Classroom::where('unit', 'LIKE', '%SD%')->where('jenjang', 'SMP')->update(['jenjang' => 'SD']);

            return true;
        });

        // 1. Ambil seluruh data tahun ajaran dari DB (database-agnostic)
        $allAcademicYears = AcademicYear::all(['id', 'name', 'semester', 'start_date', 'end_date'])
            ->sortBy([
                ['name', 'desc'],
                ['semester', 'asc'],
            ])
            ->values();

        $availableYearNames = $allAcademicYears->pluck('name')->unique()->values()->all();

        $currentYear = AcademicYear::current() ?? AcademicYear::first();
        $defaultYearName = $currentYear?->name ?? ($availableYearNames[0] ?? '2026/2027');
        $defaultSemester = 'Semua';

        // Tangkap parameter filter tahun ajaran dan semester dari request (default Semester: Semua)
        $requestedYearName = $request->query('academic_year') ?? $request->query('ta');
        $requestedSemester = $request->query('semester');

        $isAllTime = strcasecmp(trim((string) $requestedYearName), 'Semua') === 0;

        $selectedYearName = $isAllTime
            ? 'Semua'
            : (($requestedYearName && (in_array($requestedYearName, $availableYearNames) || empty($availableYearNames)))
                ? $requestedYearName
                : $defaultYearName);

        $allowedSemesters = ['Semua', 'Ganjil', 'Genap'];
        $selectedSemester = $isAllTime
            ? 'Semua'
            : (($requestedSemester && in_array($requestedSemester, $allowedSemesters))
                ? $requestedSemester
                : $defaultSemester);

        session([
            'selected_academic_year_name' => $selectedYearName,
            'selected_semester' => $selectedSemester,
        ]);

        // Cari record Tahun Ajaran yang sesuai untuk query data kelas & siswa
        $matchingYears = $isAllTime
            ? collect()
            : $allAcademicYears->filter(function ($y) use ($selectedYearName, $selectedSemester) {
                if ($y->name !== $selectedYearName) {
                    return false;
                }
                if ($selectedSemester !== 'Semua' && $y->semester !== $selectedSemester) {
                    return false;
                }

                return true;
            });

        if (! $isAllTime && $matchingYears->isEmpty()) {
            $matchingYears = $allAcademicYears->filter(fn ($y) => $y->name === $selectedYearName);
        }

        $matchingYearIds = $matchingYears->pluck('id')->all();
        $firstMatch = $matchingYears->first();

        $selectedYearData = [
            'id' => $firstMatch?->id,
            'name' => $selectedYearName,
            'semester' => $selectedSemester,
            'start_date' => $matchingYears->min('start_date') ? (is_string($matchingYears->min('start_date')) ? $matchingYears->min('start_date') : $matchingYears->min('start_date')->format('Y-m-d')) : null,
            'end_date' => $matchingYears->max('end_date') ? (is_string($matchingYears->max('end_date')) ? $matchingYears->max('end_date') : $matchingYears->max('end_date')->format('Y-m-d')) : null,
        ];

        $studentCacheVersion = Student::cacheVersion();
        $cacheKeyPeriod = 'stats_period_v'.$studentCacheVersion.'_'.md5($selectedYearName.'|'.$selectedSemester);
        $cacheKeyChart = 'stats_all_chart_v'.$studentCacheVersion;

        $cachedPeriod = null;
        $resolvePeriodData = function () use (&$cachedPeriod, $cacheKeyPeriod, $matchingYearIds, $selectedYearData): array {
            if ($cachedPeriod !== null) {
                return $cachedPeriod;
            }

            return $cachedPeriod = Cache::remember($cacheKeyPeriod, 180, fn (): array => $this->buildPeriodStudentStats($matchingYearIds, $selectedYearData));
        };

        $resolveAllStudentsChart = function () use ($cacheKeyChart): array {
            return Cache::remember($cacheKeyChart, 180, function (): array {
                return Student::query()
                    ->with('currentRecord:id,student_id,program')
                    ->select(['id', 'nama', 'jk', 'status_keaktifan', 'status_registrasi', 'unit', 'unit_pesantren', 'jenjang', 'angkatan', 'tanggal_diterima'])
                    ->get()
                    ->map(function ($s) {
                        return [
                            'id' => $s->id,
                            'nama' => $s->nama,
                            'jk' => strtoupper(trim((string) ($s->jk ?? ''))),
                            'status_keaktifan' => $s->status_keaktifan,
                            'status_registrasi' => $s->status_registrasi ?: 'Siswa Baru',
                            'unit' => $s->unit,
                            'unit_pesantren' => $s->unit_pesantren,
                            'program' => $s->currentRecord?->program,
                            'jenjang' => $s->jenjang,
                            'angkatan' => $s->angkatan,
                            'tanggal_diterima' => $s->tanggal_diterima ? $s->tanggal_diterima->format('Y-m-d') : null,
                        ];
                    })
                    ->toArray();
            });
        };

        $periodData = $resolvePeriodData();

        return Inertia::render('Statistics/StudentStatistics', [
            'students' => $periodData['students'],
            'allStudents' => $resolveAllStudentsChart(),
            'studentsPerClass' => $periodData['studentsPerClass'],
            'educationUnits' => fn () => Department::satuanPendidikanUnits(),
            'selectedAcademicYear' => $selectedYearData,
            'currentAcademicYear' => $currentYear ? [
                'id' => $currentYear->id,
                'name' => $currentYear->name,
                'semester' => $currentYear->semester,
                'start_date' => $currentYear->start_date ? (is_string($currentYear->start_date) ? $currentYear->start_date : $currentYear->start_date->format('Y-m-d')) : null,
                'end_date' => $currentYear->end_date ? (is_string($currentYear->end_date) ? $currentYear->end_date : $currentYear->end_date->format('Y-m-d')) : null,
            ] : null,
            'availableAcademicYears' => $availableYearNames,
            'allAcademicYears' => $allAcademicYears->map(fn ($y) => [
                'id' => $y->id,
                'name' => $y->name,
                'semester' => $y->semester,
                'start_date' => $y->start_date ? (is_string($y->start_date) ? $y->start_date : $y->start_date->format('Y-m-d')) : null,
                'end_date' => $y->end_date ? (is_string($y->end_date) ? $y->end_date : $y->end_date->format('Y-m-d')) : null,
            ])->values()->toArray(),
        ]);
    }

    /**
     * Build cached student and classroom statistics for a given academic period.
     *
     * @param  array<int, int>  $matchingYearIds
     * @param  array<string, mixed>  $selectedYearData
     * @return array{students: array<int, array<string, mixed>>, studentsPerClass: array<int, array<string, mixed>>}
     */
    private function buildPeriodStudentStats(array $matchingYearIds, array $selectedYearData): array
    {
        $studentsPerClass = [];

        if (! empty($matchingYearIds)) {
            // A. Ambil kelas yang sudah diplot (ber-classroom_id)
            $classedRecords = StudentAcademicRecord::query()
                ->leftJoin('students', 'students.id', '=', 'student_academic_records.student_id')
                ->whereIn('student_academic_records.academic_year_id', $matchingYearIds)
                ->where('student_academic_records.student_status', 'aktif')
                ->whereNotNull('student_academic_records.classroom_id')
                ->select(
                    'student_academic_records.classroom_id',
                    DB::raw('COUNT(DISTINCT student_academic_records.student_id) as total'),
                    DB::raw("COUNT(DISTINCT CASE WHEN UPPER(COALESCE(students.jk, '')) = 'L' THEN student_academic_records.student_id END) as male"),
                    DB::raw("COUNT(DISTINCT CASE WHEN UPPER(COALESCE(students.jk, '')) = 'P' THEN student_academic_records.student_id END) as female")
                )
                ->groupBy('student_academic_records.classroom_id')
                ->with('classroom:id,name,unit,jenjang,grade')
                ->get()
                ->map(function ($record) {
                    return [
                        'classroom_name' => $record->classroom?->name ?? '-',
                        'unit' => $record->classroom?->unit ?? '-',
                        'jenjang' => $record->classroom?->jenjang ?? '-',
                        'grade' => $record->classroom?->grade ?? 0,
                        'total' => (int) $record->total,
                        'male' => (int) ($record->male ?? 0),
                        'female' => (int) ($record->female ?? 0),
                    ];
                });

            // B. Ambil rekap per tingkat untuk siswa yang belum diplot ke rombel (classroom_id is NULL)
            $unclassedRecords = StudentAcademicRecord::query()
                ->leftJoin('students', 'students.id', '=', 'student_academic_records.student_id')
                ->whereIn('student_academic_records.academic_year_id', $matchingYearIds)
                ->where('student_academic_records.student_status', 'aktif')
                ->whereNull('student_academic_records.classroom_id')
                ->select(
                    'student_academic_records.tingkat',
                    'student_academic_records.unit',
                    'student_academic_records.jenjang',
                    DB::raw('COUNT(DISTINCT student_academic_records.student_id) as total'),
                    DB::raw("COUNT(DISTINCT CASE WHEN UPPER(COALESCE(students.jk, '')) = 'L' THEN student_academic_records.student_id END) as male"),
                    DB::raw("COUNT(DISTINCT CASE WHEN UPPER(COALESCE(students.jk, '')) = 'P' THEN student_academic_records.student_id END) as female")
                )
                ->groupBy('student_academic_records.tingkat', 'student_academic_records.unit', 'student_academic_records.jenjang')
                ->get()
                ->map(function ($record) {
                    $grade = (int) ($record->tingkat ?? 0);
                    $name = $grade > 0 ? "Kelas {$grade}" : 'Belum Diplot';

                    return [
                        'classroom_name' => $name,
                        'unit' => $record->unit ?? '-',
                        'jenjang' => $record->jenjang ?? '-',
                        'grade' => $grade,
                        'total' => (int) $record->total,
                        'male' => (int) ($record->male ?? 0),
                        'female' => (int) ($record->female ?? 0),
                    ];
                });

            $studentsPerClass = $classedRecords->concat($unclassedRecords)
                ->sortBy([
                    ['unit', 'asc'],
                    ['grade', 'asc'],
                    ['classroom_name', 'asc'],
                ])
                ->values()
                ->toArray();
        }

        $studentsQuery = Student::query();

        if (! empty($matchingYearIds)) {
            $studentsQuery->where(function ($query) use ($matchingYearIds, $selectedYearData) {
                $query->whereHas('academicRecords', function ($sub) use ($matchingYearIds) {
                    $sub->whereIn('academic_year_id', $matchingYearIds);
                });

                // Fallback: Siswa baru yang tanggal diterimanya masuk dalam rentang periode TA / Semester ini
                if (! empty($selectedYearData['start_date']) && ! empty($selectedYearData['end_date'])) {
                    $query->orWhere(function ($sub) use ($selectedYearData) {
                        $sub->whereNotNull('tanggal_diterima')
                            ->whereBetween('tanggal_diterima', [$selectedYearData['start_date'], $selectedYearData['end_date']]);
                    });
                }
            });
        }

        $students = $studentsQuery
            ->select([
                'id',
                'nama',
                'nisn',
                'nipd',
                'unit',
                'unit_pesantren',
                'jenjang',
                'angkatan',
                'jk',
                'status_keaktifan',
                'keterangan_tidak_aktif',
                'tanggal_lulus',
                'program',
                'status_registrasi',
                'tanggal_diterima',
                'sekolah_asal',
                'dusun',
                'kecamatan',
                'kabupaten',
                'provinsi',
                'desa',
            ])
            ->with([
                'academicRecords' => function ($query) use ($matchingYearIds) {
                    $query->select([
                        'id',
                        'student_id',
                        'academic_year_id',
                        'classroom_id',
                        'unit',
                        'unit_pesantren',
                        'jenjang',
                        'tingkat',
                        'program',
                        'ket_tidak_aktif',
                    ]);
                    if (! empty($matchingYearIds)) {
                        $query->whereIn('academic_year_id', $matchingYearIds)->with('classroom:id,name,unit,jenjang,grade');
                    } else {
                        $query->latest('id')->limit(1)->with('classroom:id,name,unit,jenjang,grade');
                    }
                },
                'currentRecord:id,student_id,classroom_id,unit,unit_pesantren,jenjang,tingkat,program,ket_tidak_aktif',
                'currentRecord.classroom:id,name,unit,jenjang,grade',
            ])
            ->orderBy('unit')
            ->orderBy('nama')
            ->get()
            ->map(function (Student $student) use ($selectedYearData) {
                $record = $student->academicRecords->first() ?: $student->currentRecord;

                // Cek status keaktifan dari master student dan catatan ket_tidak_aktif pada record semester
                $masterStatus = strtolower(trim((string) ($student->status_keaktifan ?: 'aktif')));
                $recordKet = $record?->ket_tidak_aktif;
                $selectedEndDate = $selectedYearData['end_date'] ?? null;

                $lulusBelumTerjadi = $masterStatus === 'lulus'
                    && $student->tanggal_lulus
                    && $selectedEndDate
                    && $student->tanggal_lulus->format('Y-m-d') > $selectedEndDate;

                $isInactive = ! $lulusBelumTerjadi && (
                    $masterStatus === 'tidak aktif'
                    || str_contains($masterStatus, 'tidak')
                    || $masterStatus === 'lulus'
                    || (! empty($recordKet) && strcasecmp($recordKet, 'aktif') !== 0)
                );

                $normalizedStatus = $isInactive ? 'tidak_aktif' : 'aktif';
                $displayStatusKeaktifan = $lulusBelumTerjadi ? 'Aktif' : ($student->status_keaktifan ?: ($normalizedStatus === 'aktif' ? 'Aktif' : 'Tidak Aktif'));
                $keteranganTidakAktif = $lulusBelumTerjadi ? null : ($recordKet ?: $student->keterangan_tidak_aktif);

                $tanggalDiterima = $student->tanggal_diterima;
                $taMasuk = null;
                if ($tanggalDiterima) {
                    $entryYear = $tanggalDiterima->month >= 7
                        ? $tanggalDiterima->year
                        : ($tanggalDiterima->year - 1);
                    $taMasuk = $entryYear.'/'.($entryYear + 1);
                }

                return [
                    'id' => $student->id,
                    'nama' => $student->nama,
                    'nisn' => $student->nisn,
                    'nipd' => $student->nipd,
                    'unit' => $record?->unit ?? $student->unit ?? $record?->classroom?->unit ?? '-',
                    'unit_pesantren' => $record?->unit_pesantren ?? $student->unit_pesantren,
                    'jenjang' => $record?->jenjang ?? $student->jenjang ?? $record?->classroom?->jenjang ?? '-',
                    'angkatan' => $student->angkatan,
                    'tingkat' => $record?->tingkat,
                    'jk' => strtoupper(trim((string) ($student->jk ?? ''))),
                    'student_status' => $normalizedStatus,
                    'status_keaktifan' => $displayStatusKeaktifan,
                    'keterangan_tidak_aktif' => $keteranganTidakAktif,
                    'program' => $record?->program ?: ($student->getAttribute('program') ?: 'Umum'),
                    'kelas' => $record?->classroom?->name ?? ($record?->tingkat ? "Kelas {$record->tingkat}" : '-'),
                    'status_registrasi' => $student->status_registrasi ?: 'Siswa Baru',
                    'tanggal_diterima' => $tanggalDiterima ? $tanggalDiterima->format('Y-m-d') : null,
                    'ta_masuk' => $taMasuk,
                    'sekolah_asal' => $student->sekolah_asal,
                    'dusun' => $student->dusun,
                    'kecamatan' => $student->kecamatan,
                    'kabupaten' => $student->kabupaten,
                    'provinsi' => $student->provinsi,
                    'desa' => $student->desa,
                ];
            })
            ->values()
            ->toArray();

        return [
            'students' => $students,
            'studentsPerClass' => $studentsPerClass,
        ];
    }

    /**
     * Display the employee statistics page with counts by unit, gender, and status.
     */
    public function staffIndex(Request $request): Response
    {
        $user = auth()->user();
        $canView = $user?->role === 'superadmin'
            || RolePermission::canAccess($user, 'employee_directory', 'view')
            || (bool) ($user?->can_view_employee ?? false);

        if (! $canView) {
            abort(403, 'Akses ditolak: Anda tidak memiliki izin untuk melihat statistik pegawai.');
        }

        $empCacheKey = 'stats_staff_page_v'.Employee::cacheVersion();
        $cachedStaffData = null;
        $resolveStaffData = function () use (&$cachedStaffData, $empCacheKey): array {
            if ($cachedStaffData !== null) {
                return $cachedStaffData;
            }

            return $cachedStaffData = Cache::remember($empCacheKey, 180, fn (): array => $this->buildStaffStatisticsPayload());
        };

        $staffData = $resolveStaffData();

        return Inertia::render('Statistics/EmployeeStatistics', [
            'employees' => $staffData['employees'],
            'metrics' => $staffData['metrics'],
            'unitStats' => $staffData['unitStats'],
            'employmentTypeStats' => $staffData['employmentTypeStats'],
        ]);
    }

    /**
     * Build cached employee statistics payload for StaffStatistics page.
     *
     * @return array{employees: array<int, array<string, mixed>>, metrics: array<string, int>, unitStats: array<int, array<string, mixed>>, employmentTypeStats: array<int, array<string, mixed>>}
     */
    private function buildStaffStatisticsPayload(): array
    {

        $with = [];
        if (Schema::hasTable('employee_positions')) {
            $with[] = 'positions';
        }
        if (Schema::hasTable('employee_records')) {
            $with[] = 'records';
        }
        if (Schema::hasTable('employee_education_histories')) {
            $with[] = 'educationHistories';
        }

        $employeeCollection = Employee::with($with)
            ->orderBy('nama')
            ->get();

        $totalEmployees = $employeeCollection->count();
        $activeEmployees = $employeeCollection
            ->filter(fn (Employee $e): bool => strtolower(trim((string) ($e->status_keaktifan ?? 'aktif'))) === 'aktif')
            ->count();
        $inactiveEmployees = $totalEmployees - $activeEmployees;

        // Rekap Jenis Kelamin
        $genderL = $employeeCollection->filter(fn (Employee $e): bool => strtoupper(trim((string) $e->jk)) === 'L')->count();
        $genderP = $employeeCollection->filter(fn (Employee $e): bool => strtoupper(trim((string) $e->jk)) === 'P')->count();

        // Rekap per Unit Kerja dari EmployeePosition
        $unitPositions = Schema::hasTable('employee_positions')
            ? DB::table('employee_positions')
                ->select('unit_kerja', DB::raw('COUNT(DISTINCT employee_id) as total'))
                ->whereNotNull('unit_kerja')
                ->where('unit_kerja', '!=', '')
                ->groupBy('unit_kerja')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row) => [
                    'unit' => $row->unit_kerja,
                    'total' => (int) $row->total,
                ])
            : collect();

        // Rekap Jenis Kepegawaian (Tenaga Pendidik, Tenaga Kependidikan, dsb)
        $employmentTypes = Schema::hasTable('employee_positions')
            ? DB::table('employee_positions')
                ->select('jenis_kepegawaian', DB::raw('COUNT(DISTINCT employee_id) as total'))
                ->whereNotNull('jenis_kepegawaian')
                ->where('jenis_kepegawaian', '!=', '')
                ->groupBy('jenis_kepegawaian')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($row) => [
                    'type' => $row->jenis_kepegawaian,
                    'total' => (int) $row->total,
                ])
            : collect();

        $employees = $employeeCollection
            ->map(function (Employee $e): array {
                $activePositions = $e->relationLoaded('positions') ? $e->activePositions() : collect();
                $primaryPos = $activePositions->first();
                $latestRecord = $e->relationLoaded('records')
                    ? $e->records->sortByDesc('tmt_kenaikan_jenjang')->first()
                    : null;
                $latestEducation = $e->relationLoaded('educationHistories')
                    ? $e->educationHistories->sortByDesc('tahun_lulus')->first()
                    : null;

                $units = $activePositions
                    ->pluck('unit_kerja')
                    ->map(fn ($u) => trim((string) $u))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $tmtDate = $e->tmt_pengangkatan ? $e->tmt_pengangkatan->format('Y-m-d') : null;
                $tahunMasuk = $e->tmt_pengangkatan ? (string) $e->tmt_pengangkatan->format('Y') : null;

                return [
                    'id' => $e->id,
                    'nipy' => $e->nipy,
                    'nama' => $e->nama,
                    'nama_lengkap_gelar' => $e->nama_lengkap_gelar,
                    'jk' => $e->jk ? strtoupper(trim((string) $e->jk)) : null,
                    'status_keaktifan' => $e->status_keaktifan ?: 'Aktif',
                    'tmt_pengangkatan' => $tmtDate,
                    'tahun_masuk' => $tahunMasuk,
                    'unit_kerja' => $primaryPos?->unit_kerja ?: ($units[0] ?? null),
                    'units' => $units,
                    'jabatan' => $primaryPos?->jabatan,
                    'jenis_kepegawaian' => $primaryPos?->jenis_kepegawaian,
                    'jenjang_kepegawaian' => $latestRecord?->jenjang_kepegawaian,
                    'pendidikan_terakhir' => $latestEducation?->jenjang_pendidikan,
                ];
            })
            ->values()
            ->all();

        return [
            'employees' => $employees,
            'metrics' => [
                'total' => $totalEmployees,
                'active' => $activeEmployees,
                'inactive' => $inactiveEmployees,
                'male' => $genderL,
                'female' => $genderP,
            ],
            'unitStats' => $unitPositions->values()->all(),
            'employmentTypeStats' => $employmentTypes->values()->all(),
        ];
    }

    /**
     * Build active student summary synchronized directly with StudentStatistics.
     *
     * @return array{academicYear: ?string, educationUnits: array<int, string>, students: array<int, array{id: int, jk: string, unit: string, unit_pesantren: ?string, program: string}>}
     */
    public function getDashboardStudentSummary(): array
    {
        $educationUnits = Schema::hasTable('departments')
            ? Department::satuanPendidikanUnits()
            : [
                'SDIT Ulil Albab',
                'SMP IT TQ Ulil Albab',
                'PPTQ Ulil Albab',
                'SMA IT UAGS',
            ];

        if (! Schema::hasTable('students')) {
            return [
                'academicYear' => null,
                'educationUnits' => $educationUnits,
                'students' => [],
            ];
        }

        $allAcademicYears = AcademicYear::all(['id', 'name', 'semester', 'start_date', 'end_date'])
            ->sortBy([
                ['name', 'desc'],
                ['semester', 'asc'],
            ])
            ->values();

        $currentYear = AcademicYear::current() ?? $allAcademicYears->first();
        $selectedYearName = $currentYear?->name;

        $matchingYears = $selectedYearName
            ? $allAcademicYears->filter(fn (AcademicYear $y): bool => $y->name === $selectedYearName)
            : collect();

        $matchingYearIds = $matchingYears->pluck('id')->all();
        $selectedEndDate = $matchingYears->max('end_date')
            ? (is_string($matchingYears->max('end_date')) ? $matchingYears->max('end_date') : $matchingYears->max('end_date')->format('Y-m-d'))
            : null;
        $selectedStartDate = $matchingYears->min('start_date')
            ? (is_string($matchingYears->min('start_date')) ? $matchingYears->min('start_date') : $matchingYears->min('start_date')->format('Y-m-d'))
            : null;

        $studentsQuery = Student::query();

        if (! empty($matchingYearIds)) {
            $studentsQuery->where(function ($query) use ($matchingYearIds, $selectedStartDate, $selectedEndDate): void {
                $query->whereHas('academicRecords', function ($sub) use ($matchingYearIds): void {
                    $sub->whereIn('academic_year_id', $matchingYearIds);
                });

                if (! empty($selectedStartDate) && ! empty($selectedEndDate)) {
                    $query->orWhere(function ($sub) use ($selectedStartDate, $selectedEndDate): void {
                        $sub->whereNotNull('tanggal_diterima')
                            ->whereBetween('tanggal_diterima', [$selectedStartDate, $selectedEndDate]);
                    });
                }
            });
        }

        $students = $studentsQuery
            ->select([
                'id',
                'jk',
                'unit',
                'unit_pesantren',
                'program',
                'status_keaktifan',
                'tanggal_lulus',
            ])
            ->with([
                'academicRecords' => function ($query) use ($matchingYearIds): void {
                    $query->select([
                        'id',
                        'student_id',
                        'academic_year_id',
                        'classroom_id',
                        'unit',
                        'unit_pesantren',
                        'program',
                        'ket_tidak_aktif',
                    ]);
                    if (! empty($matchingYearIds)) {
                        $query->whereIn('academic_year_id', $matchingYearIds)->with('classroom:id,unit');
                    } else {
                        $query->latest('id')->limit(1)->with('classroom:id,unit');
                    }
                },
                'currentRecord:id,student_id,classroom_id,unit,unit_pesantren,program,ket_tidak_aktif',
                'currentRecord.classroom:id,unit',
            ])
            ->get()
            ->map(function (Student $student) use ($selectedEndDate): ?array {
                $record = $student->academicRecords->first() ?: $student->currentRecord;

                $masterStatus = strtolower(trim((string) ($student->status_keaktifan ?: 'aktif')));
                $recordKet = $record?->ket_tidak_aktif;

                $lulusBelumTerjadi = $masterStatus === 'lulus'
                    && $student->tanggal_lulus
                    && $selectedEndDate
                    && $student->tanggal_lulus->format('Y-m-d') > $selectedEndDate;

                $isInactive = ! $lulusBelumTerjadi && (
                    $masterStatus === 'tidak aktif'
                    || str_contains($masterStatus, 'tidak')
                    || $masterStatus === 'lulus'
                    || (! empty($recordKet) && strcasecmp($recordKet, 'aktif') !== 0)
                );

                if ($isInactive) {
                    return null;
                }

                return [
                    'id' => (int) $student->id,
                    'jk' => strtoupper(trim((string) ($student->jk ?? ''))),
                    'unit' => (string) ($record?->unit ?? $student->unit ?? $record?->classroom?->unit ?? '-'),
                    'unit_pesantren' => $record?->unit_pesantren ?? $student->unit_pesantren,
                    'program' => (string) ($record?->program ?: ($student->getAttribute('program') ?: 'Umum')),
                ];
            })
            ->filter()
            ->values()
            ->all();

        return [
            'academicYear' => $selectedYearName,
            'educationUnits' => $educationUnits,
            'students' => $students,
        ];
    }

    /**
     * Build employee summary synchronized directly with StaffStatistics.
     *
     * @return array{total: int, active: int, inactive: int, genderL: int, genderP: int, unitPositions: array<int, array{unit: string, total: int}>, employmentTypes: array<int, array{type: string, total: int}>}
     */
    public function getDashboardEmployeeSummary(): array
    {
        if (! Schema::hasTable('employees')) {
            return [
                'total' => 0,
                'active' => 0,
                'inactive' => 0,
                'genderL' => 0,
                'genderP' => 0,
                'unitPositions' => [],
                'employmentTypes' => [],
            ];
        }

        $employeeCollection = Employee::query()->get(['id', 'jk', 'status_keaktifan']);
        $totalEmployees = $employeeCollection->count();
        $activeEmployees = $employeeCollection
            ->filter(fn (Employee $e): bool => strtolower(trim((string) ($e->status_keaktifan ?? 'aktif'))) === 'aktif')
            ->count();
        $inactiveEmployees = $totalEmployees - $activeEmployees;

        $genderL = $employeeCollection->filter(fn (Employee $e): bool => strtoupper(trim((string) $e->jk)) === 'L')->count();
        $genderP = $employeeCollection->filter(fn (Employee $e): bool => strtoupper(trim((string) $e->jk)) === 'P')->count();

        $unitPositions = Schema::hasTable('employee_positions')
            ? DB::table('employee_positions')
                ->select('unit_kerja', DB::raw('COUNT(DISTINCT employee_id) as total'))
                ->whereNotNull('unit_kerja')
                ->where('unit_kerja', '!=', '')
                ->groupBy('unit_kerja')
                ->orderByDesc('total')
                ->limit(4)
                ->get()
                ->map(fn (object $row): array => [
                    'unit' => (string) $row->unit_kerja,
                    'total' => (int) $row->total,
                ])
                ->values()
                ->all()
            : [];

        $employmentTypes = Schema::hasTable('employee_positions')
            ? DB::table('employee_positions')
                ->select('jenis_kepegawaian', DB::raw('COUNT(DISTINCT employee_id) as total'))
                ->whereNotNull('jenis_kepegawaian')
                ->where('jenis_kepegawaian', '!=', '')
                ->groupBy('jenis_kepegawaian')
                ->orderByDesc('total')
                ->limit(3)
                ->get()
                ->map(fn (object $row): array => [
                    'type' => (string) $row->jenis_kepegawaian,
                    'total' => (int) $row->total,
                ])
                ->values()
                ->all()
            : [];

        return [
            'total' => $totalEmployees,
            'active' => $activeEmployees,
            'inactive' => $inactiveEmployees,
            'genderL' => $genderL,
            'genderP' => $genderP,
            'unitPositions' => $unitPositions,
            'employmentTypes' => $employmentTypes,
        ];
    }
}
