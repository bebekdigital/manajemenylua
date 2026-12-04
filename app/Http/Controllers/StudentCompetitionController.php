<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Employee;
use App\Models\SchoolUnit;
use App\Models\Student;
use App\Models\StudentCompetition;
use App\Models\StudentCompetitionParticipant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudentCompetitionController extends Controller
{
    public function index(Request $request): Response
    {
        $tableReady = Schema::hasTable('student_competitions')
            && Schema::hasTable('student_competition_participants');

        $allAcademicYears = Schema::hasTable('academic_years')
            ? AcademicYear::orderByDesc('name')->orderBy('semester')->get(['id', 'name', 'semester', 'start_date', 'end_date'])
            : collect();

        $currentYear = Schema::hasTable('academic_years')
            ? (AcademicYear::current() ?? $allAcademicYears->first())
            : null;

        $requestedYearId = $request->query('academic_year_id');
        $selectedYearId = $requestedYearId === 'all'
            ? 'all'
            : ($requestedYearId ? (int) $requestedYearId : ($currentYear?->id ?? 'all'));

        $competitions = [];
        $hasPembinaColumn = $tableReady && Schema::hasColumn('student_competitions', 'pembina_id');
        if ($tableReady) {
            $eagerLoads = [
                'academicYear:id,name,semester',
                'participants' => fn ($q) => $q->orderByDesc('is_winner')->orderBy('id'),
                'participants.student:id,nama,nisn,jk,unit,unit_pesantren',
                'participants.student.currentRecord.classroom:id,name,unit',
            ];
            if ($hasPembinaColumn && Schema::hasTable('employees')) {
                $eagerLoads[] = 'pembina:id,nama,gelar_depan,gelar_belakang';
            }

            $query = StudentCompetition::with($eagerLoads)
                ->orderByDesc('tanggal_mulai')
                ->orderByDesc('id');

            if ($selectedYearId !== 'all' && is_int($selectedYearId)) {
                $query->where(function ($q) use ($selectedYearId) {
                    $q->where('academic_year_id', $selectedYearId)
                        ->orWhereNull('academic_year_id');
                });
            }

            $competitions = $query
                ->get()
                ->map(fn (StudentCompetition $c): array => $this->formatCompetition($c))
                ->values()
                ->all();
        }

        // Daftar siswa aktif untuk pemilih peserta
        $students = Schema::hasTable('students')
            ? Student::with(['currentRecord.classroom:id,name,unit'])
                ->where(function ($q) {
                    $q->whereNull('status_keaktifan')
                        ->orWhereRaw("LOWER(TRIM(status_keaktifan)) = 'aktif'");
                })
                ->orderBy('nama')
                ->get(['id', 'nama', 'nisn', 'jk', 'unit', 'unit_pesantren', 'program'])
                ->map(fn (Student $s): array => [
                    'id' => $s->id,
                    'nama' => $s->nama,
                    'nisn' => $s->nisn,
                    'jk' => $s->jk,
                    'unit' => $s->unit,
                    'unit_pesantren' => $s->unit_pesantren,
                    'program' => $s->program,
                    'kelas' => $s->currentRecord?->classroom?->name,
                ])
                ->values()
                ->all()
            : [];

        $availableUnits = $this->resolveAvailableUnits($students);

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

        return Inertia::render('Kesiswaan/PrestasiSiswa', [
            'tableReady' => $tableReady,
            'competitions' => $competitions,
            'students' => $students,
            'employees' => $employees,
            'availableUnits' => $availableUnits,
            'kategoriOptions' => StudentCompetition::KATEGORI_OPTIONS,
            'tingkatOptions' => StudentCompetition::TINGKAT_OPTIONS,
            'academicYears' => $allAcademicYears->map(fn (AcademicYear $y): array => [
                'id' => $y->id,
                'name' => $y->name,
                'semester' => $y->semester,
                'is_active' => $currentYear ? (int) $y->id === (int) $currentYear->id : false,
            ])->values()->all(),
            'selectedAcademicYearId' => $selectedYearId,
            'activeAcademicYear' => $currentYear ? [
                'id' => $currentYear->id,
                'name' => $currentYear->name,
                'semester' => $currentYear->semester,
            ] : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateCompetitionPayload($request);
        $activeYear = AcademicYear::current();

        $payload = [
            'academic_year_id' => $validated['academic_year_id'] ?? $activeYear?->id,
            'unit' => $validated['unit'],
            'nama_lomba' => $validated['nama_lomba'],
            'penyelenggara' => $validated['penyelenggara'] ?? null,
            'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
            'is_berjenjang' => (bool) $validated['is_berjenjang'],
            'tingkat' => $validated['tingkat'],
            'kategori' => $validated['kategori'],
            'lokasi' => $validated['lokasi'] ?? null,
            'catatan' => $validated['catatan'] ?? null,
            'created_by' => $request->user()?->id,
        ];

        if (Schema::hasColumn('student_competitions', 'mata_lomba')) {
            $payload['mata_lomba'] = $validated['mata_lomba'] ?? null;
        }
        if (Schema::hasColumn('student_competitions', 'pembina_id')) {
            $payload['pembina_id'] = ! empty($validated['pembina_id']) ? (int) $validated['pembina_id'] : null;
        }

        $competition = StudentCompetition::create($payload);

        return redirect()->back()->with('success', "Data lomba \"{$competition->nama_lomba}\" berhasil ditambahkan.");
    }

    public function update(Request $request, StudentCompetition $competition): RedirectResponse
    {
        $validated = $this->validateCompetitionPayload($request);

        $updateData = [
            'academic_year_id' => $validated['academic_year_id'] ?? $competition->academic_year_id,
            'unit' => $validated['unit'],
            'nama_lomba' => $validated['nama_lomba'],
            'penyelenggara' => $validated['penyelenggara'] ?? null,
            'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $validated['tanggal_selesai'] ?? null,
            'is_berjenjang' => (bool) $validated['is_berjenjang'],
            'tingkat' => $validated['tingkat'],
            'kategori' => $validated['kategori'],
            'lokasi' => $validated['lokasi'] ?? null,
            'catatan' => $validated['catatan'] ?? null,
        ];

        if (Schema::hasColumn('student_competitions', 'mata_lomba')) {
            $updateData['mata_lomba'] = $validated['mata_lomba'] ?? null;
        }
        if (Schema::hasColumn('student_competitions', 'pembina_id')) {
            $updateData['pembina_id'] = ! empty($validated['pembina_id']) ? (int) $validated['pembina_id'] : null;
        }

        $competition->update($updateData);

        return redirect()->back()->with('success', "Data lomba \"{$competition->nama_lomba}\" berhasil diperbarui.");
    }

    public function destroy(StudentCompetition $competition): RedirectResponse
    {
        $name = $competition->nama_lomba;
        $competition->delete();

        return redirect()->back()->with('success', "Data lomba \"{$name}\" berhasil dihapus.");
    }

    public function storeParticipant(Request $request, StudentCompetition $competition): RedirectResponse
    {
        $validated = $this->validateParticipantPayload($request);
        $isWinner = (bool) $validated['is_winner'];

        $studentIds = collect($validated['student_ids'] ?? [])
            ->when(! empty($validated['student_id'] ?? null), fn ($c) => $c->push($validated['student_id']))
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values();

        $existingIds = $competition->participants()
            ->whereIn('student_id', $studentIds->all())
            ->pluck('student_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $newIds = $studentIds->reject(fn (int $id): bool => in_array($id, $existingIds, true))->values();

        foreach ($newIds as $sid) {
            $competition->participants()->create([
                'student_id' => $sid,
                'cabang_lomba' => $validated['cabang_lomba'] ?? null,
                'is_winner' => $isWinner,
                'peringkat' => $isWinner ? ($validated['peringkat'] ?? null) : null,
                'catatan' => $validated['catatan'] ?? null,
            ]);
        }

        $count = $newIds->count();
        $message = $count > 1
            ? "{$count} peserta lomba berhasil ditambahkan."
            : ($count === 1 ? 'Peserta lomba berhasil ditambahkan.' : 'Semua siswa terpilih sudah terdaftar pada lomba ini.');

        return redirect()->back()->with('success', $message);
    }

    public function updateParticipant(
        Request $request,
        StudentCompetition $competition,
        StudentCompetitionParticipant $participant
    ): RedirectResponse {
        if ((int) $participant->competition_id !== (int) $competition->id) {
            abort(404);
        }

        $validated = $this->validateParticipantPayload($request, isUpdate: true);
        $isWinner = (bool) $validated['is_winner'];

        $participant->update([
            'student_id' => isset($validated['student_id']) ? (int) $validated['student_id'] : $participant->student_id,
            'cabang_lomba' => $validated['cabang_lomba'] ?? null,
            'is_winner' => $isWinner,
            'peringkat' => $isWinner ? ($validated['peringkat'] ?? null) : null,
            'catatan' => $validated['catatan'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Data peserta lomba berhasil diperbarui.');
    }

    public function destroyParticipant(
        StudentCompetition $competition,
        StudentCompetitionParticipant $participant
    ): RedirectResponse {
        if ((int) $participant->competition_id !== (int) $competition->id) {
            abort(404);
        }

        $participant->delete();

        return redirect()->back()->with('success', 'Peserta berhasil dihapus dari lomba.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCompetitionPayload(Request $request): array
    {
        return $request->validate([
            'academic_year_id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'unit' => ['required', 'string', 'max:120'],
            'nama_lomba' => ['required', 'string', 'max:180'],
            'mata_lomba' => ['nullable', 'string', 'max:150'],
            'penyelenggara' => ['nullable', 'string', 'max:150'],
            'pembina_id' => ['nullable', 'integer', 'exists:employees,id'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'is_berjenjang' => ['required', 'boolean'],
            'tingkat' => ['required', 'string', 'max:60'],
            'kategori' => ['required', 'string', Rule::in(StudentCompetition::KATEGORI_OPTIONS)],
            'lokasi' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [
            'unit.required' => 'Unit wajib dipilih.',
            'nama_lomba.required' => 'Nama lomba wajib diisi.',
            'pembina_id.exists' => 'Pembina yang dipilih tidak ditemukan.',
            'tingkat.required' => 'Tingkat lomba wajib dipilih.',
            'kategori.required' => 'Kategori lomba wajib dipilih.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateParticipantPayload(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'cabang_lomba' => ['nullable', 'string', 'max:150'],
            'is_winner' => ['required', 'boolean'],
            'peringkat' => [
                Rule::requiredIf(fn () => $request->boolean('is_winner')),
                'nullable',
                'string',
                'max:80',
            ],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];

        if ($isUpdate) {
            $rules['student_id'] = ['sometimes', 'integer', 'exists:students,id'];
        } else {
            $rules['student_id'] = ['required_without:student_ids', 'nullable', 'integer', 'exists:students,id'];
            $rules['student_ids'] = ['required_without:student_id', 'nullable', 'array', 'min:1'];
            $rules['student_ids.*'] = ['integer', 'exists:students,id'];
        }

        return $request->validate($rules, [
            'student_id.required_without' => 'Minimal pilih 1 siswa peserta.',
            'student_ids.required_without' => 'Minimal pilih 1 siswa peserta.',
            'student_ids.min' => 'Minimal pilih 1 siswa peserta.',
            'peringkat.required' => 'Peringkat / juara wajib diisi jika siswa adalah pemenang.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCompetition(StudentCompetition $c): array
    {
        $participants = $c->participants->map(fn (StudentCompetitionParticipant $p): array => [
            'id' => $p->id,
            'student_id' => $p->student_id,
            'student_name' => $p->student?->nama ?? 'Siswa Terhapus',
            'student_nisn' => $p->student?->nisn,
            'student_jk' => $p->student?->jk,
            'student_unit' => $p->student?->unit,
            'student_kelas' => $p->student?->currentRecord?->classroom?->name,
            'cabang_lomba' => $p->cabang_lomba,
            'is_winner' => (bool) $p->is_winner,
            'peringkat' => $p->peringkat,
            'catatan' => $p->catatan,
        ])->values()->all();

        $winners = array_values(array_filter($participants, fn (array $p): bool => $p['is_winner']));

        return [
            'id' => $c->id,
            'academic_year_id' => $c->academic_year_id,
            'academic_year_label' => $c->academicYear
                ? "{$c->academicYear->name} ({$c->academicYear->semester})"
                : null,
            'unit' => $c->unit,
            'nama_lomba' => $c->nama_lomba,
            'mata_lomba' => $c->mata_lomba ?? null,
            'penyelenggara' => $c->penyelenggara,
            'pembina_id' => $c->pembina_id ? (int) $c->pembina_id : null,
            'pembina_name' => $c->relationLoaded('pembina') && $c->pembina
                ? ($c->pembina->nama_lengkap_gelar ?: $c->pembina->nama)
                : null,
            'tanggal_mulai' => $c->tanggal_mulai?->format('Y-m-d'),
            'tanggal_mulai_human' => $c->tanggal_mulai?->translatedFormat('d M Y'),
            'tanggal_selesai' => $c->tanggal_selesai?->format('Y-m-d'),
            'tanggal_selesai_human' => $c->tanggal_selesai?->translatedFormat('d M Y'),
            'is_berjenjang' => (bool) $c->is_berjenjang,
            'tingkat' => $c->tingkat,
            'kategori' => $c->kategori,
            'lokasi' => $c->lokasi,
            'catatan' => $c->catatan,
            'participants_count' => count($participants),
            'winners_count' => count($winners),
            'participants' => $participants,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $students
     * @return list<string>
     */
    private function resolveAvailableUnits(array $students): array
    {
        $units = [];

        if (Schema::hasTable('school_units')) {
            $units = SchoolUnit::orderBy('name')->pluck('name')->filter()->values()->all();
        }

        foreach ($students as $s) {
            if (! empty($s['unit'])) {
                $units[] = $s['unit'];
            }
            if (! empty($s['unit_pesantren'])) {
                $units[] = $s['unit_pesantren'];
            }
        }

        if (Schema::hasTable('student_competitions')) {
            $compUnits = StudentCompetition::distinct()->pluck('unit')->filter()->all();
            $units = array_merge($units, $compUnits);
        }

        $units = array_values(array_unique(array_filter(array_map(fn ($u) => trim((string) $u), $units))));
        if (empty($units)) {
            return ['SDIT Ulil Albab', 'SMPIT Ulil Albab', 'SMAIT Ulil Albab', 'PPTQ Ulil Albab'];
        }

        sort($units);

        return $units;
    }
}
