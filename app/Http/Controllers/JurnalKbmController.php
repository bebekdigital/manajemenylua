<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Employee;
use App\Models\PptqHafalanJournal;
use App\Models\Student;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class JurnalKbmController extends Controller
{
    public function index(Request $request): Response
    {
        $rawDate = $request->query('tanggal');
        try {
            $selectedDate = $rawDate ? Carbon::parse($rawDate)->toDateString() : now()->toDateString();
        } catch (\Throwable) {
            $selectedDate = now()->toDateString();
        }

        $rawMonth = $request->query('bulan');
        try {
            $selectedMonthCarbon = $rawMonth && preg_match('/^\d{4}-\d{2}$/', $rawMonth)
                ? Carbon::createFromFormat('Y-m', $rawMonth)->startOfMonth()
                : Carbon::parse($selectedDate)->startOfMonth();
        } catch (\Throwable) {
            $selectedMonthCarbon = Carbon::parse($selectedDate)->startOfMonth();
        }
        $selectedMonth = $selectedMonthCarbon->format('Y-m');
        $monthStart = $selectedMonthCarbon->copy()->startOfMonth()->toDateString();
        $monthEnd = $selectedMonthCarbon->copy()->endOfMonth()->toDateString();

        $activeYear = AcademicYear::current();
        $tableReady = Schema::hasTable('pptq_hafalan_journals');
        $hasPivotTable = Schema::hasTable('classroom_student');
        $hasHomeroomColumn = Schema::hasColumn('classrooms', 'homeroom_teacher_id') && Schema::hasTable('employees');

        $eagerLoads = [
            $hasHomeroomColumn
                ? 'currentRecord.classroom:id,name,grade,unit,homeroom_teacher_id'
                : 'currentRecord.classroom:id,name,grade,unit',
        ];
        if ($hasHomeroomColumn) {
            $eagerLoads[] = 'currentRecord.classroom.homeroomTeacher:id,nama,gelar_depan,gelar_belakang';
        }
        if ($hasPivotTable) {
            $eagerLoads['classrooms'] = function ($q) use ($activeYear, $hasHomeroomColumn) {
                $q->wherePivot('academic_year_id', $activeYear?->id);
                if ($hasHomeroomColumn) {
                    $q->with('homeroomTeacher:id,nama,gelar_depan,gelar_belakang');
                }
            };
        }

        // Ambil siswa aktif unit PPTQ (unit/unit_pesantren PPTQ, kelas PPTQ, atau program Boarding/Tahfidz)
        $pptqStudents = Student::with($eagerLoads)
            ->where(function ($q) {
                $q->whereNull('status_keaktifan')
                    ->orWhereRaw("LOWER(TRIM(status_keaktifan)) = 'aktif'");
            })
            ->where(function ($q) use ($hasPivotTable) {
                $q->where('unit', 'like', '%PPTQ%')
                    ->orWhere('unit_pesantren', 'like', '%PPTQ%')
                    ->orWhere('program', 'like', '%Boarding%')
                    ->orWhere('program', 'like', '%Tahfidz%')
                    ->orWhereHas('currentRecord.classroom', function ($cq) {
                        $cq->where('unit', 'like', '%PPTQ%');
                    });

                if ($hasPivotTable) {
                    $q->orWhereHas('classrooms', function ($cq) {
                        $cq->where('unit', 'like', '%PPTQ%');
                    });
                }
            })
            ->orderBy('nama')
            ->get()
            ->map(function (Student $s) use ($hasPivotTable, $hasHomeroomColumn) {
                $record = $s->currentRecord;
                $classroom = $record?->classroom;

                $studentClassrooms = $hasPivotTable
                    ? $s->classrooms->values()
                    : collect();

                if ($classroom && ! $studentClassrooms->contains('id', $classroom->id)) {
                    $studentClassrooms->prepend($classroom);
                }

                $halaqahClassrooms = $studentClassrooms
                    ->filter(fn (Classroom $c) => $c->isPesantrenUnit())
                    ->values();
                $preferredHalaqah = $halaqahClassrooms->first();

                $pembimbingNames = $hasHomeroomColumn
                    ? $halaqahClassrooms
                        ->map(fn (Classroom $c) => $c->relationLoaded('homeroomTeacher') && $c->homeroomTeacher
                            ? ($c->homeroomTeacher->nama_lengkap_gelar ?: $c->homeroomTeacher->nama)
                            : null)
                        ->filter()
                        ->unique()
                        ->values()
                    : collect();

                return [
                    'id' => $s->id,
                    'nisn' => $s->nisn,
                    'nama' => $s->nama,
                    'jk' => $s->jk,
                    'angkatan' => $s->angkatan,
                    'unit' => $s->unit,
                    'unit_pesantren' => $s->unit_pesantren,
                    'program' => $record?->program ?? $s->program,
                    'classroom_id' => $preferredHalaqah?->id,
                    'classroom_ids' => $halaqahClassrooms->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                    'classroom_unit' => $preferredHalaqah?->unit,
                    'kelas' => $halaqahClassrooms->isNotEmpty()
                        ? $halaqahClassrooms->pluck('name')->join(', ')
                        : null,
                    'tingkat' => $preferredHalaqah?->grade,
                    'pembimbing_name' => $pembimbingNames->isNotEmpty() ? $pembimbingNames->join(', ') : null,
                ];
            })
            ->values();

        $classroomQuery = $activeYear
            ? Classroom::where('academic_year_id', $activeYear->id)
                ->orderBy('unit')
                ->orderBy('grade')
                ->orderBy('name')
            : null;
        if ($classroomQuery && $hasHomeroomColumn) {
            $classroomQuery->with('homeroomTeacher:id,nama,gelar_depan,gelar_belakang');
        }

        $classrooms = $classroomQuery
            ? $classroomQuery
                ->get()
                ->filter(fn (Classroom $c) => $c->isPesantrenUnit())
                ->map(fn (Classroom $c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'unit' => $c->unit,
                    'jenjang' => $c->jenjang,
                    'grade' => $c->grade,
                    'homeroom_teacher_name' => $hasHomeroomColumn && $c->relationLoaded('homeroomTeacher') && $c->homeroomTeacher
                        ? ($c->homeroomTeacher->nama_lengkap_gelar ?: $c->homeroomTeacher->nama)
                        : null,
                ])
                ->values()
                ->all()
            : [];

        $studentIds = $pptqStudents->pluck('id')->all();

        $dailyJournals = [];
        $latestByStudent = [];
        $setoranByStudent = [];
        $stats30dByStudent = [];
        $monthlyRekapByStudent = [];

        if ($tableReady && count($studentIds) > 0) {
            $dailyJournals = PptqHafalanJournal::with(['student:id,nama,nisn,jk', 'classroom:id,name,grade'])
                ->where('tanggal', $selectedDate)
                ->whereIn('student_id', $studentIds)
                ->orderByDesc('id')
                ->get()
                ->map(fn (PptqHafalanJournal $j) => $this->formatJournalRow($j))
                ->values()
                ->all();

            // Capaian terakhir & riwayat setoran hadir tiap santri (1 query efisien)
            $allHadir = PptqHafalanJournal::query()
                ->whereIn('student_id', $studentIds)
                ->where('hadir', true)
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->get([
                    'id',
                    'student_id',
                    'tanggal',
                    'jenis',
                    'surah_mulai',
                    'ayat_mulai',
                    'surah_selesai',
                    'ayat_selesai',
                    'juz',
                    'jumlah_halaman',
                    'jumlah_baris',
                    'predikat',
                ]);

            foreach ($allHadir->unique('student_id') as $j) {
                $latestByStudent[$j->student_id] = [
                    'tanggal' => $j->tanggal?->format('Y-m-d'),
                    'tanggal_human' => $j->tanggal?->translatedFormat('d M Y'),
                    'jenis' => $j->jenis,
                    'surah_mulai' => $j->surah_mulai,
                    'ayat_mulai' => $j->ayat_mulai,
                    'surah_selesai' => $j->surah_selesai,
                    'ayat_selesai' => $j->ayat_selesai,
                    'juz' => $j->juz,
                    'predikat' => $j->predikat,
                ];
            }

            foreach ($allHadir->groupBy('student_id') as $sid => $grp) {
                $setoranByStudent[$sid] = $grp->map(fn (PptqHafalanJournal $j) => [
                    'tanggal' => $j->tanggal?->format('Y-m-d'),
                    'jenis' => $j->jenis,
                    'surah_mulai' => $j->surah_mulai,
                    'ayat_mulai' => $j->ayat_mulai,
                    'surah_selesai' => $j->surah_selesai,
                    'ayat_selesai' => $j->ayat_selesai,
                    'juz' => $j->juz,
                    'hadir' => true,
                ])->values()->all();

                $monthRows = $grp
                    ->filter(function (PptqHafalanJournal $j) use ($monthStart, $monthEnd) {
                        $tgl = $j->tanggal?->format('Y-m-d');

                        return $tgl !== null && $tgl >= $monthStart && $tgl <= $monthEnd;
                    })
                    ->reverse()
                    ->values();

                $tahsinCount = $monthRows->where('jenis', 'Tahsin')->count();
                $hafalanRows = $monthRows
                    ->filter(fn (PptqHafalanJournal $j) => $j->jenis !== 'Tahsin' && ! empty($j->surah_mulai))
                    ->values();
                $hafalanCount = $hafalanRows->count();
                $firstHafalan = $hafalanRows->first();
                $lastHafalan = $hafalanRows->last();

                $monthlyRekapByStudent[$sid] = [
                    'tahsin_count' => $tahsinCount,
                    'hafalan_count' => $hafalanCount,
                    'hafalan_summary' => $firstHafalan && $lastHafalan ? [
                        'surah_mulai' => $firstHafalan->surah_mulai,
                        'ayat_mulai' => $firstHafalan->ayat_mulai,
                        'surah_selesai' => $lastHafalan->surah_selesai ?: $lastHafalan->surah_mulai,
                        'ayat_selesai' => $lastHafalan->ayat_selesai,
                    ] : null,
                    'jumlah_halaman' => round((float) $monthRows->sum('jumlah_halaman'), 1),
                    'jumlah_baris' => (int) $monthRows->sum('jumlah_baris'),
                ];
            }

            // Rekap 30 hari terakhir tiap santri
            $since30 = now()->subDays(30)->toDateString();
            $rows30 = PptqHafalanJournal::query()
                ->whereIn('student_id', $studentIds)
                ->where('tanggal', '>=', $since30)
                ->get(['student_id', 'tanggal', 'jenis', 'hadir', 'jumlah_halaman', 'jumlah_baris']);

            foreach ($rows30->groupBy('student_id') as $sid => $grp) {
                $hadirRows = $grp->where('hadir', true);
                $ziyadahRows = $hadirRows->where('jenis', 'Ziyadah');

                $stats30dByStudent[$sid] = [
                    'total_setoran' => $hadirRows->count(),
                    'hari_setor' => $hadirRows->pluck('tanggal')->map(fn ($d) => $d?->format('Y-m-d'))->unique()->count(),
                    'ziyadah_halaman' => round((float) $ziyadahRows->sum('jumlah_halaman'), 1),
                    'ziyadah_baris' => (int) $ziyadahRows->sum('jumlah_baris'),
                    'tidak_setor' => $grp->where('hadir', false)->count(),
                ];
            }
        }

        $musyrifSuggestions = Schema::hasTable('employees')
            ? Employee::where('status_keaktifan', 'Aktif')
                ->orderBy('nama')
                ->pluck('nama')
                ->values()
                ->all()
            : [];

        return Inertia::render('Pembelajaran/JurnalHalaqah', [
            'tableReady' => $tableReady,
            'selectedDate' => $selectedDate,
            'todayDate' => now()->toDateString(),
            'selectedMonth' => $selectedMonth,
            'todayMonth' => now()->format('Y-m'),
            'activeAcademicYear' => $activeYear ? [
                'id' => $activeYear->id,
                'name' => $activeYear->name,
                'semester' => $activeYear->semester,
            ] : null,
            'students' => $pptqStudents->all(),
            'classrooms' => $classrooms,
            'dailyJournals' => $dailyJournals,
            'latestByStudent' => $latestByStudent,
            'setoranByStudent' => $setoranByStudent,
            'stats30dByStudent' => $stats30dByStudent,
            'monthlyRekapByStudent' => $monthlyRekapByStudent,
            'musyrifSuggestions' => $musyrifSuggestions,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateJournalPayload($request);
        $hasHomeroomColumn = Schema::hasColumn('classrooms', 'homeroom_teacher_id') && Schema::hasTable('employees');
        $studentLoads = $hasHomeroomColumn
            ? ['currentRecord.classroom.homeroomTeacher:id,nama,gelar_depan,gelar_belakang']
            : ['currentRecord.classroom'];

        $student = Student::with($studentLoads)->findOrFail($validated['student_id']);
        $activeYear = AcademicYear::current();

        $pptqClassroom = $student->currentRecord?->classroom?->isPesantrenUnit()
            ? $student->currentRecord->classroom
            : null;
        if (Schema::hasTable('classroom_student')) {
            $pivotQuery = $student->classrooms()
                ->wherePivot('academic_year_id', $activeYear?->id);
            if ($hasHomeroomColumn) {
                $pivotQuery->with('homeroomTeacher:id,nama,gelar_depan,gelar_belakang');
            }
            $pptqMatch = $pivotQuery->get()->first(fn (Classroom $c) => $c->isPesantrenUnit());
            if ($pptqMatch) {
                $pptqClassroom = $pptqMatch;
            }
        }

        $pptqClassroomId = $pptqClassroom?->id;
        $pptqClassroomPembimbing = $hasHomeroomColumn && $pptqClassroom?->relationLoaded('homeroomTeacher') && $pptqClassroom->homeroomTeacher
            ? ($pptqClassroom->homeroomTeacher->nama_lengkap_gelar ?: $pptqClassroom->homeroomTeacher->nama)
            : null;

        $hadir = (bool) $validated['hadir'];
        $isTahsin = $validated['jenis'] === 'Tahsin';
        $hasSurahDetail = $hadir && ! $isTahsin;
        $musyrifName = array_key_exists('musyrif_name', $validated)
            ? (trim((string) ($validated['musyrif_name'] ?? '')) ?: null)
            : $pptqClassroomPembimbing;

        PptqHafalanJournal::create([
            'academic_year_id' => $activeYear?->id,
            'student_id' => $student->id,
            'classroom_id' => $pptqClassroomId,
            'tanggal' => $validated['tanggal'],
            'sesi' => $validated['sesi'],
            'jenis' => $validated['jenis'],
            'surah_mulai' => $hasSurahDetail ? ($validated['surah_mulai'] ?? null) : null,
            'ayat_mulai' => $hasSurahDetail ? ($validated['ayat_mulai'] ?? null) : null,
            'surah_selesai' => $hasSurahDetail ? (($validated['surah_selesai'] ?? null) ?: ($validated['surah_mulai'] ?? null)) : null,
            'ayat_selesai' => $hasSurahDetail ? ($validated['ayat_selesai'] ?? null) : null,
            'juz' => $hasSurahDetail ? ($validated['juz'] ?? null) : null,
            'jumlah_baris' => $hasSurahDetail ? ($validated['jumlah_baris'] ?? null) : null,
            'jumlah_halaman' => $hasSurahDetail ? ($validated['jumlah_halaman'] ?? null) : null,
            'predikat' => $hadir ? (($validated['predikat'] ?? null) ?: 'Lancar') : 'Tidak Setor',
            'hadir' => $hadir,
            'musyrif_name' => $musyrifName,
            'catatan' => $validated['catatan'] ?? null,
            'recorded_by' => $request->user()?->id,
        ]);

        return redirect()->back()->with('success', "Capaian {$student->nama} berhasil dicatat.");
    }

    public function update(Request $request, PptqHafalanJournal $journal): RedirectResponse
    {
        $validated = $this->validateJournalPayload($request, isUpdate: true);
        $hadir = (bool) $validated['hadir'];
        $isTahsin = $validated['jenis'] === 'Tahsin';
        $hasSurahDetail = $hadir && ! $isTahsin;
        $musyrifName = array_key_exists('musyrif_name', $validated)
            ? (trim((string) ($validated['musyrif_name'] ?? '')) ?: null)
            : $journal->musyrif_name;

        $journal->update([
            'tanggal' => $validated['tanggal'],
            'sesi' => $validated['sesi'],
            'jenis' => $validated['jenis'],
            'surah_mulai' => $hasSurahDetail ? ($validated['surah_mulai'] ?? null) : null,
            'ayat_mulai' => $hasSurahDetail ? ($validated['ayat_mulai'] ?? null) : null,
            'surah_selesai' => $hasSurahDetail ? (($validated['surah_selesai'] ?? null) ?: ($validated['surah_mulai'] ?? null)) : null,
            'ayat_selesai' => $hasSurahDetail ? ($validated['ayat_selesai'] ?? null) : null,
            'juz' => $hasSurahDetail ? ($validated['juz'] ?? null) : null,
            'jumlah_baris' => $hasSurahDetail ? ($validated['jumlah_baris'] ?? null) : null,
            'jumlah_halaman' => $hasSurahDetail ? ($validated['jumlah_halaman'] ?? null) : null,
            'predikat' => $hadir ? (($validated['predikat'] ?? null) ?: 'Lancar') : 'Tidak Setor',
            'hadir' => $hadir,
            'musyrif_name' => $musyrifName,
            'catatan' => $validated['catatan'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Capaian berhasil diperbarui.');
    }

    public function destroy(PptqHafalanJournal $journal): RedirectResponse
    {
        $journal->delete();

        return redirect()->back()->with('success', 'Catatan hafalan berhasil dihapus.');
    }

    public function studentHistory(Student $student): JsonResponse
    {
        if (! Schema::hasTable('pptq_hafalan_journals')) {
            return response()->json([
                'entries' => [],
                'progress_entries' => [],
            ]);
        }

        $entries = PptqHafalanJournal::with('classroom:id,name,grade')
            ->where('student_id', $student->id)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(fn (PptqHafalanJournal $j) => $this->formatJournalRow($j))
            ->values();

        $progressEntries = PptqHafalanJournal::query()
            ->where('student_id', $student->id)
            ->where('hadir', true)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get(['jenis', 'surah_mulai', 'ayat_mulai', 'surah_selesai', 'ayat_selesai', 'juz', 'hadir'])
            ->map(fn (PptqHafalanJournal $j) => [
                'jenis' => $j->jenis,
                'surah_mulai' => $j->surah_mulai,
                'ayat_mulai' => $j->ayat_mulai,
                'surah_selesai' => $j->surah_selesai,
                'ayat_selesai' => $j->ayat_selesai,
                'juz' => $j->juz,
                'hadir' => (bool) $j->hadir,
            ])
            ->values();

        return response()->json([
            'entries' => $entries,
            'progress_entries' => $progressEntries,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateJournalPayload(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'tanggal' => ['required', 'date'],
            'sesi' => ['required', 'string', 'in:Pagi,Siang,Sore,Malam,Harian'],
            'jenis' => ['required', 'string', "in:Tahsin,Ziyadah,Murojaah,Tasmi'"],
            'hadir' => ['required', 'boolean'],
            'surah_mulai' => [
                Rule::requiredIf(fn () => $request->boolean('hadir') && $request->input('jenis') !== 'Tahsin'),
                'nullable',
                'string',
                'max:80',
            ],
            'ayat_mulai' => ['nullable', 'integer', 'min:1', 'max:300'],
            'surah_selesai' => ['nullable', 'string', 'max:80'],
            'ayat_selesai' => ['nullable', 'integer', 'min:1', 'max:300'],
            'juz' => ['nullable', 'integer', 'min:1', 'max:30'],
            'jumlah_baris' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'jumlah_halaman' => ['nullable', 'numeric', 'min:0', 'max:604'],
            'predikat' => ['nullable', 'string', 'in:Mumtaz,Lancar,Kurang Lancar,Mengulang,Tidak Setor'],
            'musyrif_name' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];

        if (! $isUpdate) {
            $rules['student_id'] = ['required', 'integer', 'exists:students,id'];
        }

        return $request->validate($rules, [
            'student_id.required' => 'Santri wajib dipilih.',
            'tanggal.required' => 'Tanggal capaian wajib diisi.',
            'surah_mulai.required' => 'Surah wajib dipilih jika santri setor hafalan.',
            'surah_mulai.required_if' => 'Surah wajib dipilih jika santri setor hafalan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatJournalRow(PptqHafalanJournal $j): array
    {
        return [
            'id' => $j->id,
            'student_id' => $j->student_id,
            'student_name' => $j->student?->nama,
            'student_nisn' => $j->student?->nisn,
            'student_jk' => $j->student?->jk,
            'classroom_name' => $j->classroom?->name,
            'tanggal' => $j->tanggal?->format('Y-m-d'),
            'tanggal_human' => $j->tanggal?->translatedFormat('d M Y'),
            'sesi' => $j->sesi,
            'jenis' => $j->jenis,
            'surah_mulai' => $j->surah_mulai,
            'ayat_mulai' => $j->ayat_mulai,
            'surah_selesai' => $j->surah_selesai,
            'ayat_selesai' => $j->ayat_selesai,
            'juz' => $j->juz,
            'jumlah_baris' => $j->jumlah_baris,
            'jumlah_halaman' => $j->jumlah_halaman,
            'predikat' => $j->predikat,
            'hadir' => (bool) $j->hadir,
            'musyrif_name' => $j->musyrif_name,
            'catatan' => $j->catatan,
        ];
    }
}
