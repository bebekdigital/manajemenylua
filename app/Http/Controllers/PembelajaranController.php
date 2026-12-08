<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\SchoolProgram;
use App\Models\SchoolUnit;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class PembelajaranController extends Controller
{
    public function classrooms(Request $request): Response
    {
        return $this->renderClassroomDirectory($request, 'formal');
    }

    public function halaqahs(Request $request): Response
    {
        return $this->renderClassroomDirectory($request, 'halaqah');
    }

    private function isPesantrenUnitName(?string $unit): bool
    {
        $upper = strtoupper(trim((string) $unit));

        return str_contains($upper, 'PPTQ')
            || str_contains($upper, 'PESANTREN')
            || str_contains($upper, 'PONDOK');
    }

    private function matchesMentorPosition(bool $isHalaqahScope, ?string $jabatan): bool
    {
        $norm = preg_replace('/\s+/', ' ', strtolower(trim((string) $jabatan))) ?: '';
        if ($norm === '') {
            return false;
        }

        if ($isHalaqahScope) {
            return str_contains($norm, 'pembimbing halaqah');
        }

        return str_contains($norm, 'wali kelas')
            || str_contains($norm, 'walikelas');
    }

    private function renderClassroomDirectory(Request $request, string $scope): Response
    {
        $isHalaqahScope = $scope === 'halaqah';
        $hasHomeroomColumn = Schema::hasColumn('classrooms', 'homeroom_teacher_id');

        $academicYears = AcademicYear::orderByDesc('name')
            ->orderByRaw("CASE WHEN semester = 'Genap' THEN 1 ELSE 2 END")
            ->get()
            ->map(fn (AcademicYear $year) => [
                'id' => $year->id,
                'name' => $year->name,
                'semester' => $year->semester,
            ]);

        $classroomQuery = Classroom::orderBy('grade')->orderBy('name');
        if ($hasHomeroomColumn && Schema::hasTable('employees')) {
            $classroomQuery->with('homeroomTeacher');
        }

        $classrooms = $classroomQuery
            ->get()
            ->filter(fn (Classroom $c) => $isHalaqahScope ? $c->isPesantrenUnit() : ! $c->isPesantrenUnit())
            ->map(fn (Classroom $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'jenjang' => $c->jenjang,
                'grade' => $c->grade,
                'unit' => $c->unit,
                'capacity' => $c->capacity,
                'academic_year_id' => $c->academic_year_id,
                'homeroom_teacher_id' => $hasHomeroomColumn && $c->homeroom_teacher_id ? (int) $c->homeroom_teacher_id : null,
                'homeroom_teacher_name' => $hasHomeroomColumn && $c->relationLoaded('homeroomTeacher') && $c->homeroomTeacher
                    ? ($c->homeroomTeacher->nama_lengkap_gelar ?: $c->homeroomTeacher->nama)
                    : null,
            ])
            ->values();

        // Gunakan Tahun Ajaran aktif saat ini (atau parameter ta eksplisit jika ada)
        $selectedAcademicYearId = $request->query('ta')
            ? (int) $request->query('ta')
            : (AcademicYear::current()?->id ?? ($academicYears->first()['id'] ?? null));

        if ($selectedAcademicYearId) {
            session(['selected_academic_year_id' => $selectedAcademicYearId]);
        }

        $hasPivotTable = Schema::hasTable('classroom_student');

        $eagerLoads = [
            'academicRecords' => function ($query) use ($selectedAcademicYearId) {
                $query->where('academic_year_id', $selectedAcademicYearId)
                    ->with('classroom');
            },
        ];
        if ($hasPivotTable) {
            $eagerLoads['classrooms'] = function ($query) use ($selectedAcademicYearId) {
                $query->wherePivot('academic_year_id', $selectedAcademicYearId);
            };
        }

        $studentsCacheKey = "pembelajaran_students_{$scope}_ta_{$selectedAcademicYearId}_v".Student::cacheVersion();

        // Fetch students with their academic records & multi-classroom pivots for the selected TA
        $students = Cache::remember($studentsCacheKey, 120, fn () => Student::with($eagerLoads)
            ->select([
                'id',
                'nisn',
                'nama',
                'nipd',
                'jk',
                'angkatan',
                'unit',
                'unit_pesantren',
                'jenjang',
                'status_keaktifan',
                'program',
            ])
            ->orderBy('nama')
            ->get()
            ->map(function (Student $s) use ($hasPivotTable, $isHalaqahScope) {
                $record = $s->academicRecords->first();
                $classroom = $record?->classroom;

                $studentClassrooms = $hasPivotTable
                    ? $s->classrooms->values()
                    : collect();

                if ($classroom && ! $studentClassrooms->contains('id', $classroom->id)) {
                    $studentClassrooms->prepend($classroom);
                }

                $primaryClassroom = $studentClassrooms->first(fn (Classroom $c) => ! $c->isPesantrenUnit())
                    ?? $classroom
                    ?? $studentClassrooms->first();

                $scopeClassrooms = $studentClassrooms->filter(
                    fn (Classroom $c) => $isHalaqahScope ? $c->isPesantrenUnit() : ! $c->isPesantrenUnit()
                )->values();

                $masterNorm = strtolower(trim((string) ($s->status_keaktifan ?: 'Aktif')));
                $isMasterActive = $masterNorm === 'aktif';

                $recordNorm = strtolower(trim((string) ($record?->student_status ?: 'aktif')));
                $isRecordActive = ! in_array($recordNorm, ['tidak aktif', 'tidak_aktif', 'tidak aktif-sebagian', 'mutasi_keluar', 'lulus', 'dropout'], true)
                    && ! str_contains($recordNorm, 'tidak');

                return [
                    'id' => $s->id,
                    'nisn' => $s->nisn,
                    'nama' => $s->nama,
                    'nipd' => $s->nipd,
                    'jk' => $s->jk,
                    'angkatan' => $s->angkatan,
                    'unit' => $s->unit,
                    'unit_pesantren' => $s->unit_pesantren ?? $record?->unit_pesantren,
                    'jenjang' => $s->jenjang ?? $primaryClassroom?->jenjang,
                    'status_keaktifan' => $s->status_keaktifan ?: 'Aktif',
                    'is_active_in_ta' => $isMasterActive && $isRecordActive,
                    'tingkat' => $record?->tingkat ?? $primaryClassroom?->grade,
                    'kelas' => $studentClassrooms->isNotEmpty() ? $studentClassrooms->pluck('name')->join(', ') : null,
                    'scope_kelas' => $scopeClassrooms->isNotEmpty() ? $scopeClassrooms->pluck('name')->join(', ') : null,
                    'program' => $s->program ?: ($record?->program ?? null),
                    'student_status' => $record ? $record->student_status : null,
                    'ket_tidak_aktif' => $record ? $record->ket_tidak_aktif : null,
                    'tanggal_tidak_aktif' => $record?->tanggal_tidak_aktif?->format('Y-m-d'),
                    'classroom_id' => $primaryClassroom?->id,
                    'classroom_ids' => $studentClassrooms->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'classrooms' => $studentClassrooms->map(fn (Classroom $c) => [
                        'id' => (int) $c->id,
                        'name' => $c->name,
                        'unit' => $c->unit,
                        'jenjang' => $c->jenjang,
                        'grade' => $c->grade,
                        'is_pesantren' => $c->isPesantrenUnit(),
                    ])->values()->all(),
                ];
            })
            ->values());

        $programs = Schema::hasTable('school_programs')
            ? SchoolProgram::orderBy('name')->pluck('name')->toArray()
            : [];

        $allUnitConfigs = Schema::hasTable('school_units')
            ? SchoolUnit::with(['levels' => fn ($q) => $q->orderBy('order')->orderBy('name')])
                ->orderBy('name')
                ->get()
                ->map(fn (SchoolUnit $u) => [
                    'name' => $u->name,
                    'levels' => $u->levels->pluck('name')->values()->toArray(),
                ])
                ->values()
                ->all()
            : [
                ['name' => 'SDIT', 'levels' => ['SD']],
                ['name' => 'SMPIT', 'levels' => ['SMP']],
                ['name' => 'SMAIT', 'levels' => ['SMA']],
                ['name' => 'PPTQ', 'levels' => ['SMP', 'SMA']],
            ];

        $unitConfigs = collect($allUnitConfigs)
            ->filter(fn (array $u) => $isHalaqahScope
                ? $this->isPesantrenUnitName($u['name'] ?? null)
                : ! $this->isPesantrenUnitName($u['name'] ?? null))
            ->values()
            ->all();

        if (empty($unitConfigs)) {
            $unitConfigs = $isHalaqahScope
                ? [['name' => 'PPTQ Ulil Albab', 'levels' => ['SMP', 'SMA']]]
                : [
                    ['name' => 'SDIT', 'levels' => ['SD']],
                    ['name' => 'SMPIT', 'levels' => ['SMP']],
                    ['name' => 'SMAIT', 'levels' => ['SMA']],
                ];
        }

        $mentorCandidates = [];
        if (Schema::hasTable('employees') && Schema::hasTable('employee_positions')) {
            $mentorCandidates = Employee::with(['positions' => fn ($q) => $q->latest('tmt_jabatan')])
                ->orderBy('nama')
                ->get()
                ->filter(fn (Employee $emp): bool => strtolower(trim((string) ($emp->status_keaktifan ?: 'Aktif'))) === 'aktif')
                ->map(function (Employee $emp) use ($isHalaqahScope): ?array {
                    $matchingPositions = $emp->positions
                        ->filter(fn (EmployeePosition $pos): bool => $pos->isCurrentlyActive() && $this->matchesMentorPosition($isHalaqahScope, $pos->jabatan))
                        ->values();

                    if ($matchingPositions->isEmpty()) {
                        return null;
                    }

                    return [
                        'id' => (int) $emp->id,
                        'name' => $emp->nama_lengkap_gelar ?: $emp->nama,
                        'assignments' => $matchingPositions->map(fn (EmployeePosition $pos): array => [
                            'unit_kerja' => trim((string) ($pos->unit_kerja ?? '')),
                            'jabatan' => trim((string) ($pos->jabatan ?? '')),
                        ])->values()->all(),
                    ];
                })
                ->filter()
                ->values()
                ->all();
        }

        return Inertia::render('Pembelajaran/Classrooms', [
            'scope' => $scope,
            'classrooms' => $classrooms,
            'academicYears' => $academicYears,
            'initialAcademicYearId' => (int) $selectedAcademicYearId,
            'students' => $students,
            'programs' => $programs,
            'unitConfigs' => $unitConfigs,
            'mentorCandidates' => $mentorCandidates,
        ]);
    }

    /**
     * Store a newly created classroom for the selected academic year.
     */
    public function storeClassroom(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'unit' => ['required', 'string', 'max:100'],
            'jenjang' => ['required', 'string', 'max:10'],
            'grade' => ['required', 'integer', 'min:1', 'max:12'],
            'name' => ['required', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'homeroom_teacher_id' => ['nullable', 'integer', 'exists:employees,id'],
        ], [
            'academic_year_id.required' => 'Tahun ajaran wajib dipilih.',
            'unit.required' => 'Unit wajib dipilih.',
            'jenjang.required' => 'Jenjang wajib dipilih.',
            'grade.required' => 'Tingkat kelas wajib diisi.',
            'name.required' => 'Nama kelas wajib diisi.',
            'homeroom_teacher_id.exists' => 'Pegawai yang dipilih tidak ditemukan.',
        ]);

        $normalizedName = trim($validated['name']);
        $normalizedUnit = trim($validated['unit']);
        $normalizedJenjang = strtoupper(trim($validated['jenjang']));

        $exists = Classroom::where('academic_year_id', $validated['academic_year_id'])
            ->where('unit', $normalizedUnit)
            ->where('name', $normalizedName)
            ->exists();

        if ($exists) {
            return redirect()->back()->withErrors([
                'name' => "Kelas {$normalizedName} pada unit {$normalizedUnit} dan Tahun Ajaran ini sudah ada.",
            ]);
        }

        $payload = [
            'academic_year_id' => (int) $validated['academic_year_id'],
            'unit' => $normalizedUnit,
            'jenjang' => $normalizedJenjang,
            'grade' => (int) $validated['grade'],
            'name' => $normalizedName,
            'capacity' => isset($validated['capacity']) && $validated['capacity'] !== '' ? (int) $validated['capacity'] : null,
        ];
        if (Schema::hasColumn('classrooms', 'homeroom_teacher_id')) {
            $payload['homeroom_teacher_id'] = ! empty($validated['homeroom_teacher_id']) ? (int) $validated['homeroom_teacher_id'] : null;
        }

        $classroom = Classroom::create($payload);

        return redirect()->back()->with('success', "Kelas {$classroom->name} berhasil ditambahkan.");
    }

    /**
     * Update an existing classroom and sync grade/unit/jenjang on attached student records.
     */
    public function updateClassroom(Request $request, Classroom $classroom): RedirectResponse
    {
        $validated = $request->validate([
            'unit' => ['required', 'string', 'max:100'],
            'jenjang' => ['required', 'string', 'max:10'],
            'grade' => ['required', 'integer', 'min:1', 'max:12'],
            'name' => ['required', 'string', 'max:100'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'homeroom_teacher_id' => ['nullable', 'integer', 'exists:employees,id'],
        ], [
            'unit.required' => 'Unit wajib dipilih.',
            'jenjang.required' => 'Jenjang wajib dipilih.',
            'grade.required' => 'Tingkat kelas wajib diisi.',
            'name.required' => 'Nama kelas wajib diisi.',
            'homeroom_teacher_id.exists' => 'Pegawai yang dipilih tidak ditemukan.',
        ]);

        $normalizedName = trim($validated['name']);
        $normalizedUnit = trim($validated['unit']);
        $normalizedJenjang = strtoupper(trim($validated['jenjang']));

        $duplicate = Classroom::where('academic_year_id', $classroom->academic_year_id)
            ->where('unit', $normalizedUnit)
            ->where('name', $normalizedName)
            ->where('id', '!=', $classroom->id)
            ->exists();

        if ($duplicate) {
            return redirect()->back()->withErrors([
                'name' => "Kelas {$normalizedName} pada unit {$normalizedUnit} dan Tahun Ajaran ini sudah ada.",
            ]);
        }

        DB::transaction(function () use ($classroom, $normalizedUnit, $normalizedJenjang, $normalizedName, $validated): void {
            $updateData = [
                'unit' => $normalizedUnit,
                'jenjang' => $normalizedJenjang,
                'grade' => (int) $validated['grade'],
                'name' => $normalizedName,
                'capacity' => isset($validated['capacity']) && $validated['capacity'] !== '' ? (int) $validated['capacity'] : null,
            ];
            if (Schema::hasColumn('classrooms', 'homeroom_teacher_id')) {
                $updateData['homeroom_teacher_id'] = ! empty($validated['homeroom_teacher_id']) ? (int) $validated['homeroom_teacher_id'] : null;
            }

            $classroom->update($updateData);

            StudentAcademicRecord::where('classroom_id', $classroom->id)->update([
                'unit' => $classroom->unit,
                'jenjang' => $classroom->jenjang,
                'tingkat' => $classroom->grade,
            ]);
        });

        return redirect()->back()->with('success', "Kelas {$classroom->name} berhasil diperbarui.");
    }

    /**
     * Bulk-add students to a classroom for a given academic year.
     */
    public function addStudents(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'required|exists:students,id',
            'target_academic_year_id' => 'required|integer',
            'target_classroom_id' => 'required|integer',
            'program' => 'nullable|string',
            'student_status' => 'nullable|string',
        ]);

        $classroom = Classroom::find($validated['target_classroom_id']);
        if (! $classroom) {
            return redirect()->back()->with('error', 'Kelas tidak ditemukan.');
        }

        $status = 'Aktif';
        $count = 0;

        $activeStudents = Student::whereIn('id', $validated['student_ids'])
            ->get()
            ->filter(fn (Student $s) => strtolower(trim((string) ($s->status_keaktifan ?: 'Aktif'))) === 'aktif');

        if ($activeStudents->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada siswa berstatus Aktif yang dipilih.');
        }

        $hasPivotTable = Schema::hasTable('classroom_student');
        $targetYearId = (int) $validated['target_academic_year_id'];

        DB::beginTransaction();
        try {
            foreach ($activeStudents as $activeStudent) {
                if ($hasPivotTable) {
                    DB::table('classroom_student')->insertOrIgnore([
                        'classroom_id' => $classroom->id,
                        'student_id' => $activeStudent->id,
                        'academic_year_id' => $targetYearId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                $existingRecord = StudentAcademicRecord::with('classroom')
                    ->where('student_id', $activeStudent->id)
                    ->where('academic_year_id', $targetYearId)
                    ->first();

                if (! $existingRecord) {
                    StudentAcademicRecord::create([
                        'student_id' => $activeStudent->id,
                        'academic_year_id' => $targetYearId,
                        'classroom_id' => $classroom->id,
                        'unit' => $classroom->unit,
                        'jenjang' => $classroom->jenjang,
                        'tingkat' => $classroom->grade,
                        'unit_pesantren' => $classroom->isPesantrenUnit() ? $classroom->unit : $activeStudent->unit_pesantren,
                        'program' => $activeStudent->program ?: 'Umum',
                        'student_status' => $status,
                    ]);
                } elseif ($classroom->isPesantrenUnit() && $existingRecord->classroom && ! $existingRecord->classroom->isPesantrenUnit()) {
                    $existingRecord->update([
                        'unit_pesantren' => $classroom->unit,
                        'program' => $activeStudent->program ?: ($existingRecord->program ?: 'Umum'),
                        'student_status' => $status,
                    ]);
                } else {
                    $existingRecord->update([
                        'classroom_id' => $classroom->id,
                        'unit' => $classroom->unit,
                        'jenjang' => $classroom->jenjang,
                        'tingkat' => $classroom->grade,
                        'unit_pesantren' => $classroom->isPesantrenUnit()
                            ? $classroom->unit
                            : ($existingRecord->unit_pesantren ?? $activeStudent->unit_pesantren),
                        'program' => $activeStudent->program ?: ($existingRecord->program ?: 'Umum'),
                        'student_status' => $status,
                    ]);
                }

                $count++;
            }

            DB::commit();

            return redirect()->back()->with('success', $count.' siswa berhasil ditambahkan ke kelas '.$classroom->name.'.');
        } catch (\Exception $e) {
            DB::rollBack();

            return redirect()->back()->with('error', 'Gagal menambahkan siswa: '.$e->getMessage());
        }
    }

    /**
     * Bulk-remove students from a classroom for a given academic year.
     */
    public function removeStudents(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'student_ids' => 'required|array|min:1',
            'student_ids.*' => 'required|exists:students,id',
            'academic_year_id' => 'required|integer',
            'classroom_id' => 'nullable|integer',
        ]);

        $academicYearId = (int) $validated['academic_year_id'];
        $classroomId = ! empty($validated['classroom_id']) ? (int) $validated['classroom_id'] : null;

        if (! Schema::hasTable('classroom_student')) {
            $query = StudentAcademicRecord::whereIn('student_id', $validated['student_ids'])
                ->where('academic_year_id', $academicYearId);

            if ($classroomId) {
                $query->where('classroom_id', $classroomId);
            }

            $count = $query->delete();

            return redirect()->back()->with('success', $count.' siswa berhasil dihapus dari kelas.');
        }

        $count = DB::transaction(function () use ($validated, $academicYearId, $classroomId): int {
            $pivotQuery = DB::table('classroom_student')
                ->whereIn('student_id', $validated['student_ids'])
                ->where('academic_year_id', $academicYearId);

            if ($classroomId) {
                $pivotQuery->where('classroom_id', $classroomId);
            }

            $deleted = $pivotQuery->delete();

            foreach ($validated['student_ids'] as $studentId) {
                $record = StudentAcademicRecord::where('student_id', $studentId)
                    ->where('academic_year_id', $academicYearId)
                    ->first();

                if (! $record) {
                    continue;
                }

                if ($classroomId && (int) $record->classroom_id !== $classroomId) {
                    continue;
                }

                $remainingIds = DB::table('classroom_student')
                    ->where('student_id', $studentId)
                    ->where('academic_year_id', $academicYearId)
                    ->pluck('classroom_id');

                if ($remainingIds->isEmpty()) {
                    $record->update(['classroom_id' => null]);

                    continue;
                }

                $remainingClassrooms = Classroom::whereIn('id', $remainingIds)->get();
                $fallback = $remainingClassrooms->first(fn (Classroom $c) => ! $c->isPesantrenUnit())
                    ?? $remainingClassrooms->first();

                if ($fallback) {
                    $record->update([
                        'classroom_id' => $fallback->id,
                        'unit' => $fallback->unit,
                        'jenjang' => $fallback->jenjang,
                        'tingkat' => $fallback->grade,
                    ]);
                } else {
                    $record->update(['classroom_id' => null]);
                }
            }

            return $deleted;
        });

        return redirect()->back()->with('success', $count.' siswa berhasil dikeluarkan dari kelas.');
    }

    public function destroyClassroom(Classroom $classroom): RedirectResponse
    {
        $hasPivotMembers = Schema::hasTable('classroom_student')
            && DB::table('classroom_student')->where('classroom_id', $classroom->id)->exists();

        if ($hasPivotMembers || StudentAcademicRecord::where('classroom_id', $classroom->id)->exists()) {
            return redirect()->back()->with('error', 'Gagal menghapus kelas karena masih ada siswa yang terdata di dalamnya.');
        }

        $name = $classroom->name;
        $classroom->delete();

        return redirect()->back()->with('success', "Kelas {$name} berhasil dihapus.");
    }
}
