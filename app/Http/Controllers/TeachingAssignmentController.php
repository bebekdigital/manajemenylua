<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\Subject;
use App\Models\TeachingAssignment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class TeachingAssignmentController extends Controller
{
    /**
     * Susun payload lengkap untuk Tab Pembagian JP di halaman Pembelajaran.
     *
     * @return array<string, mixed>
     */
    public static function buildIndexPayload(?AcademicYear $activeYear = null): array
    {
        $tableReady = Schema::hasTable('teaching_assignments');
        $units = Subject::resolveFormalUnitConfigs();

        $academicYears = [];
        if (Schema::hasTable('academic_years')) {
            $academicYears = AcademicYear::query()
                ->orderByDesc('name')
                ->orderByRaw("CASE WHEN semester = 'Ganjil' THEN 1 ELSE 2 END")
                ->get()
                ->map(function (AcademicYear $year): array {
                    $bounds = TeachingAssignment::resolveAcademicYearBounds($year);

                    return [
                        'id' => (int) $year->id,
                        'name' => $year->name,
                        'semester' => $year->semester,
                        'start_date' => $bounds['start'],
                        'end_date' => $bounds['end'],
                    ];
                })
                ->values()
                ->all();
        }

        $allClassrooms = [];
        if (Schema::hasTable('classrooms')) {
            $allClassrooms = Classroom::query()
                ->orderBy('unit')
                ->orderBy('grade')
                ->orderBy('name')
                ->get()
                ->filter(fn (Classroom $c): bool => ! $c->isPesantrenUnit())
                ->map(fn (Classroom $c): array => [
                    'id' => (int) $c->id,
                    'academic_year_id' => (int) $c->academic_year_id,
                    'unit' => $c->unit,
                    'jenjang' => $c->jenjang,
                    'grade' => (int) $c->grade,
                    'name' => $c->name,
                ])
                ->values()
                ->all();
        }

        $employeesByUnit = [];
        if (Schema::hasTable('employees') && Schema::hasTable('employee_positions')) {
            $today = now()->startOfDay();
            $employees = Employee::with(['positions' => fn ($q) => $q->orderByDesc('tmt_jabatan')])
                ->orderBy('nama')
                ->get();

            foreach ($employees as $emp) {
                $status = strtolower(trim((string) ($emp->status_keaktifan ?? 'Aktif')));
                if ($status !== '' && $status !== 'aktif') {
                    continue;
                }

                $validPositions = $emp->positions->filter(function (EmployeePosition $pos) use ($today): bool {
                    if (trim((string) $pos->unit_kerja) === '') {
                        return false;
                    }

                    return empty($pos->tst_jabatan) || $pos->tst_jabatan->copy()->startOfDay()->gte($today);
                });

                $groupedByUnit = $validPositions->groupBy(fn (EmployeePosition $p): string => trim((string) $p->unit_kerja));

                foreach ($groupedByUnit as $unitName => $unitPositions) {
                    $jabatans = $unitPositions
                        ->pluck('jabatan')
                        ->map(fn (?string $j): string => trim((string) $j))
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();

                    $employeesByUnit[$unitName][] = [
                        'id' => (int) $emp->id,
                        'name' => $emp->nama_lengkap_gelar ?: $emp->nama,
                        'nipy' => $emp->nipy,
                        'jabatan' => implode(', ', $jabatans),
                    ];
                }
            }
        }

        $assignments = [];
        if ($tableReady) {
            $query = TeachingAssignment::query()
                ->with([
                    'classroom:id,name,grade,unit,academic_year_id',
                    'employee:id,nama,gelar_depan,gelar_belakang,nipy',
                    'academicYear:id,name,semester',
                ])
                ->orderBy('academic_year_id')
                ->orderBy('classroom_id')
                ->orderBy('id');

            $assignments = $query->get()->map(fn (TeachingAssignment $a): array => [
                'id' => (int) $a->id,
                'academic_year_id' => (int) $a->academic_year_id,
                'academic_year_name' => $a->academicYear?->name,
                'semester' => $a->academicYear?->semester,
                'unit' => $a->unit,
                'classroom_id' => (int) $a->classroom_id,
                'classroom_name' => $a->classroom?->name,
                'employee_id' => (int) $a->employee_id,
                'employee_name' => $a->employee ? ($a->employee->nama_lengkap_gelar ?: $a->employee->nama) : '-',
                'employee_nipy' => $a->employee?->nipy,
                'subject_id' => $a->subject_id ? (int) $a->subject_id : null,
                'subject_name' => $a->subject_name,
                'jp' => (int) $a->jp,
                'no_sk' => $a->no_sk,
                'tanggal_sk' => $a->tanggal_sk?->format('Y-m-d'),
                'tmt' => $a->tmt?->format('Y-m-d'),
                'tst' => $a->tst?->format('Y-m-d'),
            ])->values()->all();
        }

        return [
            'tableReady' => $tableReady,
            'units' => $units,
            'academicYears' => $academicYears,
            'activeAcademicYearId' => $activeYear ? (int) $activeYear->id : null,
            'allClassrooms' => $allClassrooms,
            'employeesByUnit' => $employeesByUnit,
            'assignments' => $assignments,
        ];
    }

    /**
     * Simpan pembagian JP satu kelas/rombel pada TA-Semester tertentu secara atomik.
     */
    public function bulkSave(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'unit' => ['required', 'string', 'max:120'],
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'rows' => ['present', 'array'],
            'rows.*.id' => ['nullable', 'integer'],
            'rows.*.employee_id' => ['required', 'integer', 'exists:employees,id'],
            'rows.*.subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'rows.*.jp' => ['required', 'integer', 'min:1', 'max:40'],
            'rows.*.no_sk' => ['nullable', 'string', 'max:120'],
            'rows.*.tanggal_sk' => ['nullable', 'date'],
            'rows.*.tmt' => ['required', 'date'],
            'rows.*.tst' => ['required', 'date'],
        ], [
            'academic_year_id.required' => 'Tahun ajaran & semester spesifik wajib dipilih.',
            'classroom_id.required' => 'Rombel / kelas spesifik wajib dipilih.',
            'rows.*.employee_id.required' => 'Pegawai wajib dipilih.',
            'rows.*.subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'rows.*.jp.required' => 'Jumlah JP wajib diisi.',
            'rows.*.jp.min' => 'Jumlah JP minimal 1 JP.',
            'rows.*.tmt.required' => 'Tanggal TMT wajib diisi.',
            'rows.*.tst.required' => 'Tanggal TST wajib diisi.',
        ]);

        $unit = trim($validated['unit']);
        $academicYear = AcademicYear::findOrFail((int) $validated['academic_year_id']);
        $classroom = Classroom::findOrFail((int) $validated['classroom_id']);

        if ((int) $classroom->academic_year_id !== (int) $academicYear->id) {
            throw ValidationException::withMessages([
                'classroom_id' => 'Kelas/rombel tidak sesuai dengan Tahun Ajaran & Semester yang dipilih.',
            ]);
        }

        if (mb_strtolower(trim((string) $classroom->unit)) !== mb_strtolower($unit)) {
            throw ValidationException::withMessages([
                'classroom_id' => 'Kelas/rombel tidak termasuk dalam Unit yang dipilih.',
            ]);
        }

        $bounds = TeachingAssignment::resolveAcademicYearBounds($academicYear);
        $minDate = $bounds['start'];
        $maxDate = $bounds['end'];
        $rangeHuman = Carbon::parse($minDate)->translatedFormat('d M Y').' s.d. '.Carbon::parse($maxDate)->translatedFormat('d M Y');

        $unitSubjects = Subject::query()
            ->where('unit', $unit)
            ->get()
            ->keyBy('id');

        $jpTotalsBySubject = [];
        $seenEmployeeSubject = [];

        foreach ($validated['rows'] as $idx => $row) {
            $rowNum = $idx + 1;
            $subjectId = (int) $row['subject_id'];
            $employeeId = (int) $row['employee_id'];
            $subject = $unitSubjects->get($subjectId);

            if (! $subject) {
                throw ValidationException::withMessages([
                    "rows.{$idx}.subject_id" => "Baris #{$rowNum}: Mata pelajaran tidak terdaftar pada unit {$unit}.",
                ]);
            }

            $pairKey = "{$employeeId}:{$subjectId}";
            if (isset($seenEmployeeSubject[$pairKey])) {
                throw ValidationException::withMessages([
                    "rows.{$idx}.subject_id" => "Baris #{$rowNum}: Pegawai yang sama memiliki duplikasi mapel \"{$subject->name}\" di kelas {$classroom->name}. Gabungkan jumlah JP-nya dalam satu baris.",
                ]);
            }
            $seenEmployeeSubject[$pairKey] = true;

            $tmt = Carbon::parse((string) $row['tmt'])->format('Y-m-d');
            $tst = Carbon::parse((string) $row['tst'])->format('Y-m-d');

            if ($tmt < $minDate || $tmt > $maxDate) {
                throw ValidationException::withMessages([
                    "rows.{$idx}.tmt" => "Baris #{$rowNum}: TMT ({$tmt}) harus berada dalam rentang TA {$academicYear->name} Semester {$academicYear->semester} ({$rangeHuman}).",
                ]);
            }

            if ($tst < $minDate || $tst > $maxDate) {
                throw ValidationException::withMessages([
                    "rows.{$idx}.tst" => "Baris #{$rowNum}: TST ({$tst}) harus berada dalam rentang TA {$academicYear->name} Semester {$academicYear->semester} ({$rangeHuman}).",
                ]);
            }

            if ($tst < $tmt) {
                throw ValidationException::withMessages([
                    "rows.{$idx}.tst" => "Baris #{$rowNum}: TST ({$tst}) tidak boleh mendahului TMT ({$tmt}).",
                ]);
            }

            $jp = (int) $row['jp'];
            $jpTotalsBySubject[$subjectId] = ($jpTotalsBySubject[$subjectId] ?? 0) + $jp;
        }

        foreach ($jpTotalsBySubject as $subjectId => $totalAssignedJp) {
            $subject = $unitSubjects->get($subjectId);
            if ($subject && $totalAssignedJp > (int) $subject->jp_per_week) {
                throw ValidationException::withMessages([
                    'rows' => "Total pembagian JP untuk mapel \"{$subject->name}\" di kelas {$classroom->name} ({$totalAssignedJp} JP) melebihi ketentuan Atur Mapel ({$subject->jp_per_week} JP).",
                ]);
            }
        }

        DB::transaction(function () use ($validated, $academicYear, $classroom, $unit, $unitSubjects): void {
            $existingRows = TeachingAssignment::query()
                ->where('academic_year_id', $academicYear->id)
                ->where('classroom_id', $classroom->id)
                ->get()
                ->keyBy('id');

            $keptIds = [];

            foreach ($validated['rows'] as $row) {
                $subject = $unitSubjects->get((int) $row['subject_id']);
                $payload = [
                    'academic_year_id' => (int) $academicYear->id,
                    'unit' => $unit,
                    'classroom_id' => (int) $classroom->id,
                    'employee_id' => (int) $row['employee_id'],
                    'subject_id' => (int) $row['subject_id'],
                    'subject_name' => $subject ? $subject->name : '',
                    'jp' => (int) $row['jp'],
                    'no_sk' => isset($row['no_sk']) && trim((string) $row['no_sk']) !== '' ? trim((string) $row['no_sk']) : null,
                    'tanggal_sk' => ! empty($row['tanggal_sk']) ? Carbon::parse((string) $row['tanggal_sk'])->format('Y-m-d') : null,
                    'tmt' => Carbon::parse((string) $row['tmt'])->format('Y-m-d'),
                    'tst' => Carbon::parse((string) $row['tst'])->format('Y-m-d'),
                ];

                $rowId = ! empty($row['id']) ? (int) $row['id'] : null;
                if ($rowId && $existingRows->has($rowId)) {
                    $existing = $existingRows->get($rowId);
                    $existing->update($payload);
                    $keptIds[] = $existing->id;
                } else {
                    $created = TeachingAssignment::create($payload);
                    $keptIds[] = $created->id;
                }
            }

            TeachingAssignment::query()
                ->where('academic_year_id', $academicYear->id)
                ->where('classroom_id', $classroom->id)
                ->when(! empty($keptIds), fn ($q) => $q->whereNotIn('id', $keptIds))
                ->delete();
        });

        $message = "Pembagian JP kelas {$classroom->name} ({$academicYear->name} {$academicYear->semester}) berhasil disimpan.";

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'ok' => true,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    public function destroy(TeachingAssignment $teachingAssignment): RedirectResponse
    {
        $teachingAssignment->delete();

        return back()->with('success', 'Data pembagian JP berhasil dihapus.');
    }
}
