<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\SchoolProgram;
use App\Models\SchoolUnit;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class PembelajaranController extends Controller
{
    public function classrooms(Request $request): Response
    {
        $academicYears = AcademicYear::orderByDesc('name')
            ->orderByRaw("CASE WHEN semester = 'Genap' THEN 1 ELSE 2 END")
            ->get()
            ->map(fn (AcademicYear $year) => [
                'id' => $year->id,
                'name' => $year->name,
                'semester' => $year->semester,
            ]);

        $classrooms = Classroom::orderBy('grade')
            ->orderBy('name')
            ->get()
            ->map(fn (Classroom $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'jenjang' => $c->jenjang,
                'grade' => $c->grade,
                'unit' => $c->unit,
                'capacity' => $c->capacity,
                'academic_year_id' => $c->academic_year_id,
            ]);

        // Gunakan Tahun Ajaran aktif saat ini (atau parameter ta eksplisit jika ada)
        $selectedAcademicYearId = $request->query('ta')
            ? (int) $request->query('ta')
            : (AcademicYear::current()?->id ?? ($academicYears->first()['id'] ?? null));

        if ($selectedAcademicYearId) {
            session(['selected_academic_year_id' => $selectedAcademicYearId]);
        }

        // Fetch students with their academic records for the selected TA
        $students = Student::with(['academicRecords' => function ($query) use ($selectedAcademicYearId) {
            $query->where('academic_year_id', $selectedAcademicYearId)
                ->with('classroom');
        }])
            ->orderBy('nama')
            ->get()
            ->map(function (Student $s) {
                $record = $s->academicRecords->first();
                $classroom = $record?->classroom;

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
                    'jenjang' => $s->jenjang ?? $classroom?->jenjang,
                    'status_keaktifan' => $s->status_keaktifan ?: 'Aktif',
                    'is_active_in_ta' => $isMasterActive && $isRecordActive,
                    'tingkat' => $classroom ? $classroom->grade : null,
                    'kelas' => $classroom ? $classroom->name : null,
                    'program' => $record ? $record->program : ($s->program ?? null),
                    'student_status' => $record ? $record->student_status : null,
                    'ket_tidak_aktif' => $record ? $record->ket_tidak_aktif : null,
                    'tanggal_tidak_aktif' => $record?->tanggal_tidak_aktif?->format('Y-m-d'),
                    'classroom_id' => $record ? $record->classroom_id : null,
                ];
            });

        $programs = Schema::hasTable('school_programs')
            ? SchoolProgram::orderBy('name')->pluck('name')->toArray()
            : [];

        $unitConfigs = Schema::hasTable('school_units')
            ? SchoolUnit::with(['levels' => fn ($q) => $q->orderBy('order')->orderBy('name')])
                ->orderBy('name')
                ->get()
                ->map(fn (SchoolUnit $u) => [
                    'name' => $u->name,
                    'levels' => $u->levels->pluck('name')->values()->toArray(),
                ])
                ->values()
                ->toArray()
            : [
                ['name' => 'SDIT', 'levels' => ['SD']],
                ['name' => 'SMPIT', 'levels' => ['SMP']],
                ['name' => 'SMAIT', 'levels' => ['SMA']],
                ['name' => 'PPTQ', 'levels' => ['SMP', 'SMA']],
            ];

        return Inertia::render('Pembelajaran/Classrooms', [
            'classrooms' => $classrooms,
            'academicYears' => $academicYears,
            'initialAcademicYearId' => (int) $selectedAcademicYearId,
            'students' => $students,
            'programs' => $programs,
            'unitConfigs' => $unitConfigs,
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
        ], [
            'academic_year_id.required' => 'Tahun ajaran wajib dipilih.',
            'unit.required' => 'Unit wajib dipilih.',
            'jenjang.required' => 'Jenjang wajib dipilih.',
            'grade.required' => 'Tingkat kelas wajib diisi.',
            'name.required' => 'Nama kelas wajib diisi.',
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

        $classroom = Classroom::create([
            'academic_year_id' => (int) $validated['academic_year_id'],
            'unit' => $normalizedUnit,
            'jenjang' => $normalizedJenjang,
            'grade' => (int) $validated['grade'],
            'name' => $normalizedName,
            'capacity' => $validated['capacity'] !== null && $validated['capacity'] !== '' ? (int) $validated['capacity'] : null,
        ]);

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
        ], [
            'unit.required' => 'Unit wajib dipilih.',
            'jenjang.required' => 'Jenjang wajib dipilih.',
            'grade.required' => 'Tingkat kelas wajib diisi.',
            'name.required' => 'Nama kelas wajib diisi.',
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
            $classroom->update([
                'unit' => $normalizedUnit,
                'jenjang' => $normalizedJenjang,
                'grade' => (int) $validated['grade'],
                'name' => $normalizedName,
                'capacity' => $validated['capacity'] !== null && $validated['capacity'] !== '' ? (int) $validated['capacity'] : null,
            ]);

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
        $program = $validated['program'] ?? 'Umum';
        $count = 0;

        $activeStudentIds = Student::whereIn('id', $validated['student_ids'])
            ->get()
            ->filter(fn (Student $s) => strtolower(trim((string) ($s->status_keaktifan ?: 'Aktif'))) === 'aktif')
            ->pluck('id')
            ->all();

        if (count($activeStudentIds) === 0) {
            return redirect()->back()->with('error', 'Tidak ada siswa berstatus Aktif yang dipilih.');
        }

        DB::beginTransaction();
        try {
            foreach ($activeStudentIds as $studentId) {
                StudentAcademicRecord::updateOrCreate(
                    [
                        'student_id' => $studentId,
                        'academic_year_id' => $validated['target_academic_year_id'],
                    ],
                    [
                        'classroom_id' => $classroom->id,
                        'unit' => $classroom->unit,
                        'jenjang' => $classroom->jenjang,
                        'tingkat' => $classroom->grade,
                        'program' => $program,
                        'student_status' => $status,
                    ]
                );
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

        $query = StudentAcademicRecord::whereIn('student_id', $validated['student_ids'])
            ->where('academic_year_id', $validated['academic_year_id']);

        if (! empty($validated['classroom_id'])) {
            $query->where('classroom_id', $validated['classroom_id']);
        }

        $count = $query->delete();

        return redirect()->back()->with('success', $count.' siswa berhasil dihapus dari kelas.');
    }

    public function destroyClassroom(Classroom $classroom): RedirectResponse
    {
        if (StudentAcademicRecord::where('classroom_id', $classroom->id)->count() > 0) {
            return redirect()->back()->with('error', 'Gagal menghapus kelas karena masih ada siswa yang terdata di dalamnya.');
        }

        $name = $classroom->name;
        $classroom->delete();

        return redirect()->back()->with('success', "Kelas {$name} berhasil dihapus.");
    }
}
