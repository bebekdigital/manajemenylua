<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\KbmJournal;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use App\Models\Subject;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class KbmJournalController extends Controller
{
    public function index(Request $request): Response
    {
        $rawDate = $request->query('tanggal');
        try {
            $selectedDate = $rawDate ? Carbon::parse($rawDate)->toDateString() : now()->toDateString();
        } catch (\Throwable) {
            $selectedDate = now()->toDateString();
        }

        $activeYear = Schema::hasTable('academic_years') ? AcademicYear::current() : null;
        $tableReady = Schema::hasTable('kbm_journals');
        $hasPivotTable = Schema::hasTable('classroom_student');
        $hasHomeroomColumn = Schema::hasTable('classrooms')
            && Schema::hasColumn('classrooms', 'homeroom_teacher_id')
            && Schema::hasTable('employees');

        $classroomQuery = $activeYear
            ? Classroom::where('academic_year_id', $activeYear->id)
                ->orderBy('unit')
                ->orderBy('grade')
                ->orderBy('name')
            : null;
        if ($classroomQuery && $hasHomeroomColumn) {
            $classroomQuery->with('homeroomTeacher:id,nama,gelar_depan,gelar_belakang');
        }

        $formalClassrooms = $classroomQuery
            ? $classroomQuery->get()->filter(fn (Classroom $c): bool => ! $c->isPesantrenUnit())->values()
            : collect();

        $studentCountsByClassroom = $this->resolveActiveStudentCountsByClassroom(
            $activeYear?->id,
            $formalClassrooms->pluck('id')->all(),
            $hasPivotTable
        );

        $classrooms = $formalClassrooms->map(fn (Classroom $c): array => [
            'id' => $c->id,
            'name' => $c->name,
            'unit' => $c->unit,
            'jenjang' => $c->jenjang,
            'grade' => $c->grade,
            'homeroom_teacher_name' => $hasHomeroomColumn && $c->relationLoaded('homeroomTeacher') && $c->homeroomTeacher
                ? ($c->homeroomTeacher->nama_lengkap_gelar ?: $c->homeroomTeacher->nama)
                : null,
            'total_siswa' => $studentCountsByClassroom[$c->id] ?? 0,
        ])->values()->all();

        $dailyJournals = [];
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

        if ($tableReady) {
            $hasJamColumns = Schema::hasColumn('kbm_journals', 'jam_mulai');
            $journalQuery = KbmJournal::with([
                'classroom:id,name,grade,unit',
                'employee:id,nama,gelar_depan,gelar_belakang',
            ])
                ->whereDate('tanggal', $selectedDate);

            if ($hasJamColumns) {
                $journalQuery->orderByRaw('CASE WHEN jam_mulai IS NULL THEN 1 ELSE 0 END')
                    ->orderBy('jam_mulai');
            }

            $journalQuery->orderBy('jam_ke')
                ->orderBy('id');

            $dailyJournals = $journalQuery
                ->get()
                ->map(fn (KbmJournal $j): array => $this->formatJournalRow($j))
                ->values()
                ->all();

            $dbMapel = KbmJournal::query()
                ->whereNotNull('mapel')
                ->where('mapel', '!=', '')
                ->distinct()
                ->orderBy('mapel')
                ->pluck('mapel')
                ->all();

            $mapelSuggestions = Subject::resolveMapelSuggestions($mapelSuggestions, $dbMapel);
        } else {
            $mapelSuggestions = Subject::resolveMapelSuggestions($mapelSuggestions);
        }

        $employees = Schema::hasTable('employees')
            ? Employee::query()
                ->where(function ($q) {
                    $q->whereNull('status_keaktifan')
                        ->orWhereRaw("LOWER(TRIM(status_keaktifan)) = 'aktif'");
                })
                ->orderBy('nama')
                ->get(['id', 'nama', 'gelar_depan', 'gelar_belakang'])
                ->map(fn (Employee $e): array => [
                    'id' => (int) $e->id,
                    'name' => $e->nama_lengkap_gelar ?: $e->nama,
                ])
                ->values()
                ->all()
            : [];

        return Inertia::render('Pembelajaran/JurnalKbm', [
            'tableReady' => $tableReady,
            'selectedDate' => $selectedDate,
            'todayDate' => now()->toDateString(),
            'activeAcademicYear' => $activeYear ? [
                'id' => $activeYear->id,
                'name' => $activeYear->name,
                'semester' => $activeYear->semester,
            ] : null,
            'classrooms' => $classrooms,
            'dailyJournals' => $dailyJournals,
            'employees' => $employees,
            'mapelSuggestions' => $mapelSuggestions,
            'subjectsByUnit' => Subject::activeSubjectsByUnit(),
            'csrfToken' => csrf_token(),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $this->validateJournalPayload($request);
        $activeYear = AcademicYear::current();
        $guruName = $this->resolveGuruName($validated);
        $jumlahTotal = $validated['jumlah_total'] ?? $this->countStudentsInClassroom((int) $validated['classroom_id'], $activeYear?->id);
        $jamDetails = $this->resolveJamDetails($validated);

        $attributes = [
            'academic_year_id' => $activeYear?->id,
            'classroom_id' => (int) $validated['classroom_id'],
            'employee_id' => ! empty($validated['employee_id']) ? (int) $validated['employee_id'] : null,
            'guru_name' => $guruName,
            'tanggal' => $validated['tanggal'],
            'jam_ke' => $jamDetails['jam_ke'],
            'mapel' => $validated['mapel'],
            'materi' => $validated['materi'],
            'jumlah_hadir' => (int) $validated['jumlah_hadir'],
            'jumlah_total' => $jumlahTotal !== null ? (int) $jumlahTotal : null,
            'catatan' => $validated['catatan'] ?? null,
            'recorded_by' => $request->user()?->id,
        ];

        if (Schema::hasColumn('kbm_journals', 'jam_mulai')) {
            $attributes['jam_mulai'] = $jamDetails['jam_mulai'];
            $attributes['jam_selesai'] = $jamDetails['jam_selesai'];
            $attributes['durasi_jp'] = $jamDetails['durasi_jp'];
        }

        $journal = KbmJournal::create($attributes);
        $journal->load(['classroom:id,name,grade,unit', 'employee:id,nama,gelar_depan,gelar_belakang']);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Jurnal KBM berhasil dicatat.',
                'journal' => $this->formatJournalRow($journal),
            ], 201);
        }

        return redirect()->back()->with('success', 'Jurnal KBM berhasil dicatat.');
    }

    public function update(Request $request, KbmJournal $kbmJournal): RedirectResponse|JsonResponse
    {
        $validated = $this->validateJournalPayload($request);
        $guruName = $this->resolveGuruName($validated);
        $jamDetails = $this->resolveJamDetails($validated);

        $attributes = [
            'classroom_id' => (int) $validated['classroom_id'],
            'employee_id' => ! empty($validated['employee_id']) ? (int) $validated['employee_id'] : null,
            'guru_name' => $guruName,
            'tanggal' => $validated['tanggal'],
            'jam_ke' => $jamDetails['jam_ke'],
            'mapel' => $validated['mapel'],
            'materi' => $validated['materi'],
            'jumlah_hadir' => (int) $validated['jumlah_hadir'],
            'jumlah_total' => isset($validated['jumlah_total']) ? (int) $validated['jumlah_total'] : $kbmJournal->jumlah_total,
            'catatan' => $validated['catatan'] ?? null,
        ];

        if (Schema::hasColumn('kbm_journals', 'jam_mulai')) {
            $attributes['jam_mulai'] = $jamDetails['jam_mulai'];
            $attributes['jam_selesai'] = $jamDetails['jam_selesai'];
            $attributes['durasi_jp'] = $jamDetails['durasi_jp'];
        }

        $kbmJournal->update($attributes);
        $kbmJournal->load(['classroom:id,name,grade,unit', 'employee:id,nama,gelar_depan,gelar_belakang']);

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Jurnal KBM berhasil diperbarui.',
                'journal' => $this->formatJournalRow($kbmJournal),
            ]);
        }

        return redirect()->back()->with('success', 'Jurnal KBM berhasil diperbarui.');
    }

    public function destroy(Request $request, KbmJournal $kbmJournal): RedirectResponse|JsonResponse
    {
        $deletedId = $kbmJournal->id;
        $kbmJournal->delete();

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Catatan Jurnal KBM berhasil dihapus.',
                'deleted_id' => $deletedId,
            ]);
        }

        return redirect()->back()->with('success', 'Catatan Jurnal KBM berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateJournalPayload(Request $request): array
    {
        return $request->validate([
            'classroom_id' => ['required', 'integer', 'exists:classrooms,id'],
            'tanggal' => ['required', 'date'],
            'jam_ke' => ['nullable', 'string', 'max:40'],
            'jam_mulai' => ['nullable', 'integer', 'min:1', 'max:16'],
            'jam_selesai' => ['nullable', 'integer', 'min:1', 'max:16', 'gte:jam_mulai'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'guru_name' => ['required_without:employee_id', 'nullable', 'string', 'max:150'],
            'mapel' => ['required', 'string', 'max:150'],
            'materi' => ['required', 'string', 'max:2000'],
            'jumlah_hadir' => ['required', 'integer', 'min:0', 'max:1000'],
            'jumlah_total' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'classroom_id.required' => 'Kelas wajib dipilih.',
            'tanggal.required' => 'Tanggal KBM wajib diisi.',
            'jam_selesai.gte' => 'Jam selesai tidak boleh lebih kecil dari jam mulai.',
            'guru_name.required_without' => 'Guru pengajar wajib dipilih atau diisi.',
            'mapel.required' => 'Mata pelajaran wajib diisi.',
            'materi.required' => 'Materi pembelajaran wajib diisi.',
            'jumlah_hadir.required' => 'Jumlah kehadiran siswa wajib diisi.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{jam_mulai: ?int, jam_selesai: ?int, durasi_jp: ?int, jam_ke: ?string}
     */
    private function resolveJamDetails(array $validated): array
    {
        $jamMulai = isset($validated['jam_mulai']) && $validated['jam_mulai'] !== ''
            ? (int) $validated['jam_mulai']
            : null;
        $jamSelesai = isset($validated['jam_selesai']) && $validated['jam_selesai'] !== ''
            ? (int) $validated['jam_selesai']
            : null;

        if ($jamMulai !== null && $jamSelesai === null) {
            $jamSelesai = $jamMulai;
        } elseif ($jamSelesai !== null && $jamMulai === null) {
            $jamMulai = $jamSelesai;
        }

        if ($jamMulai !== null && $jamSelesai !== null) {
            if ($jamSelesai < $jamMulai) {
                $jamSelesai = $jamMulai;
            }

            return [
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
                'durasi_jp' => ($jamSelesai - $jamMulai) + 1,
                'jam_ke' => $jamMulai === $jamSelesai ? (string) $jamMulai : "{$jamMulai}-{$jamSelesai}",
            ];
        }

        $rawJamKe = isset($validated['jam_ke']) ? trim((string) $validated['jam_ke']) : '';
        if ($rawJamKe !== '' && preg_match('/^(\d{1,2})\s*(?:[-–]|s\.?d\.?)\s*(\d{1,2})$/i', $rawJamKe, $matches)) {
            $start = (int) $matches[1];
            $end = max($start, (int) $matches[2]);

            return [
                'jam_mulai' => $start,
                'jam_selesai' => $end,
                'durasi_jp' => ($end - $start) + 1,
                'jam_ke' => $start === $end ? (string) $start : "{$start}-{$end}",
            ];
        }

        if ($rawJamKe !== '' && preg_match('/^(\d{1,2})$/', $rawJamKe, $matches)) {
            $single = (int) $matches[1];

            return [
                'jam_mulai' => $single,
                'jam_selesai' => $single,
                'durasi_jp' => 1,
                'jam_ke' => (string) $single,
            ];
        }

        return [
            'jam_mulai' => null,
            'jam_selesai' => null,
            'durasi_jp' => null,
            'jam_ke' => $rawJamKe !== '' ? $rawJamKe : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveGuruName(array $validated): ?string
    {
        if (! empty($validated['employee_id']) && Schema::hasTable('employees')) {
            $employee = Employee::find((int) $validated['employee_id']);
            if ($employee) {
                return $employee->nama_lengkap_gelar ?: $employee->nama;
            }
        }

        $manual = trim((string) ($validated['guru_name'] ?? ''));

        return $manual !== '' ? $manual : null;
    }

    /**
     * @param  array<int, int>  $classroomIds
     * @return array<int, int>
     */
    private function resolveActiveStudentCountsByClassroom(?int $academicYearId, array $classroomIds, bool $hasPivotTable): array
    {
        if (! $academicYearId || empty($classroomIds) || ! Schema::hasTable('students')) {
            return [];
        }

        $activeStudentIds = Student::query()
            ->where(function ($q) {
                $q->whereNull('status_keaktifan')
                    ->orWhereRaw("LOWER(TRIM(status_keaktifan)) = 'aktif'");
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->flip()
            ->all();

        $members = [];

        if (Schema::hasTable('student_academic_records')) {
            $records = StudentAcademicRecord::query()
                ->where('academic_year_id', $academicYearId)
                ->whereIn('classroom_id', $classroomIds)
                ->get(['classroom_id', 'student_id']);

            foreach ($records as $rec) {
                $sid = (int) $rec->student_id;
                $cid = (int) $rec->classroom_id;
                if (isset($activeStudentIds[$sid])) {
                    $members[$cid][$sid] = true;
                }
            }
        }

        if ($hasPivotTable) {
            $pivots = DB::table('classroom_student')
                ->where('academic_year_id', $academicYearId)
                ->whereIn('classroom_id', $classroomIds)
                ->get(['classroom_id', 'student_id']);

            foreach ($pivots as $piv) {
                $sid = (int) $piv->student_id;
                $cid = (int) $piv->classroom_id;
                if (isset($activeStudentIds[$sid])) {
                    $members[$cid][$sid] = true;
                }
            }
        }

        $counts = [];
        foreach ($members as $cid => $studentSet) {
            $counts[(int) $cid] = count($studentSet);
        }

        return $counts;
    }

    private function countStudentsInClassroom(int $classroomId, ?int $academicYearId): ?int
    {
        if (! $academicYearId) {
            return null;
        }

        $counts = $this->resolveActiveStudentCountsByClassroom(
            $academicYearId,
            [$classroomId],
            Schema::hasTable('classroom_student')
        );

        return $counts[$classroomId] ?? 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatJournalRow(KbmJournal $j): array
    {
        $guruName = $j->relationLoaded('employee') && $j->employee
            ? ($j->employee->nama_lengkap_gelar ?: $j->employee->nama)
            : $j->guru_name;

        $jamMulai = $j->jam_mulai !== null ? (int) $j->jam_mulai : null;
        $jamSelesai = $j->jam_selesai !== null ? (int) $j->jam_selesai : null;
        $durasiJp = $j->durasi_jp !== null ? (int) $j->durasi_jp : null;

        if ($jamMulai === null && $j->jam_ke) {
            if (preg_match('/^(\d{1,2})\s*(?:[-–]|s\.?d\.?)\s*(\d{1,2})$/i', trim($j->jam_ke), $matches)) {
                $jamMulai = (int) $matches[1];
                $jamSelesai = max($jamMulai, (int) $matches[2]);
                $durasiJp = ($jamSelesai - $jamMulai) + 1;
            } elseif (preg_match('/^(\d{1,2})$/', trim($j->jam_ke), $matches)) {
                $jamMulai = (int) $matches[1];
                $jamSelesai = $jamMulai;
                $durasiJp = 1;
            }
        } elseif ($jamMulai !== null && $jamSelesai !== null && $durasiJp === null) {
            $durasiJp = max(1, ($jamSelesai - $jamMulai) + 1);
        }

        return [
            'id' => $j->id,
            'classroom_id' => $j->classroom_id ? (int) $j->classroom_id : null,
            'classroom_name' => $j->classroom?->name,
            'classroom_unit' => $j->classroom?->unit,
            'classroom_grade' => $j->classroom?->grade,
            'employee_id' => $j->employee_id ? (int) $j->employee_id : null,
            'guru_name' => $guruName,
            'tanggal' => $j->tanggal?->format('Y-m-d'),
            'tanggal_human' => $j->tanggal?->translatedFormat('d M Y'),
            'jam_ke' => $j->jam_ke,
            'jam_mulai' => $jamMulai,
            'jam_selesai' => $jamSelesai,
            'durasi_jp' => $durasiJp,
            'mapel' => $j->mapel,
            'materi' => $j->materi,
            'jumlah_hadir' => (int) $j->jumlah_hadir,
            'jumlah_total' => $j->jumlah_total !== null ? (int) $j->jumlah_total : null,
            'catatan' => $j->catatan,
        ];
    }
}
