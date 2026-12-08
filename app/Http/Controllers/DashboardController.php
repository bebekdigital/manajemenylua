<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Models\Agenda;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Student;
use App\Models\StudentAcademicRecord;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Short Indonesian month names for agenda date formatting.
     *
     * @var array<int, string>
     */
    private const MONTH_NAMES_SHORT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * Display the Beranda dashboard with synced agenda, info, student, and employee statistics.
     */
    public function index(): Response
    {
        return Inertia::render('Dashboard', [
            'upcomingAgendas' => $this->getUpcomingAgendas(),
            'announcements' => $this->getAnnouncements(),
            'studentStats' => $this->getStudentStats(),
            'employeeStats' => $this->getEmployeeStats(),
        ]);
    }

    /**
     * Display the Info page synchronized with Beranda announcements.
     */
    public function info(): Response
    {
        return Inertia::render('Info', [
            'announcements' => $this->getAnnouncements(),
        ]);
    }

    /**
     * Fetch upcoming agendas from the agendas table.
     *
     * @return array<int, array{id: int, title: string, category: string, meta: string, date: string}>
     */
    private function getUpcomingAgendas(): array
    {
        if (! Schema::hasTable('agendas')) {
            return [];
        }

        $today = Carbon::today()->toDateString();

        return Agenda::query()
            ->where(function ($query) use ($today): void {
                $query->whereDate('end_date', '>=', $today)
                    ->orWhere(function ($sub) use ($today): void {
                        $sub->whereNull('end_date')
                            ->whereDate('start_date', '>=', $today);
                    });
            })
            ->orderBy('start_date')
            ->orderByDesc('is_full_day')
            ->orderBy('time_start')
            ->limit(6)
            ->get()
            ->map(function (Agenda $agenda): array {
                $start = $agenda->start_date ? Carbon::parse($agenda->start_date) : Carbon::today();
                $dateLabel = $start->day.' '.(self::MONTH_NAMES_SHORT[$start->month] ?? $start->format('M'));

                $timeText = 'Seharian';
                if (! $agenda->is_full_day) {
                    $startTime = $agenda->time_start ? substr((string) $agenda->time_start, 0, 5) : null;
                    $endTime = $agenda->time_end ? substr((string) $agenda->time_end, 0, 5) : null;

                    if ($startTime && $endTime) {
                        $timeText = "{$startTime} - {$endTime} WIB";
                    } elseif ($startTime) {
                        $timeText = "{$startTime} WIB - Selesai";
                    } elseif (! empty($agenda->time_label)) {
                        $timeText = (string) $agenda->time_label;
                    } else {
                        $timeText = 'Terjadwal';
                    }
                }

                $metaParts = [$dateLabel, $timeText];
                if (! empty($agenda->location)) {
                    $metaParts[] = (string) $agenda->location;
                }

                return [
                    'id' => (int) $agenda->id,
                    'title' => (string) $agenda->title,
                    'category' => (string) ($agenda->category ?? 'Umum'),
                    'date' => $dateLabel,
                    'meta' => implode(' · ', $metaParts),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Fetch announcements shared between Beranda and Menu Info.
     *
     * @return array<int, array{id: int, title: string, category: string, date: string, excerpt: string, content: string, author: string, pinned: bool}>
     */
    private function getAnnouncements(): array
    {
        if (! Schema::hasTable('announcements')) {
            return [];
        }

        return DB::table('announcements')
            ->orderByDesc('pinned')
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'title' => (string) ($row->title ?? ''),
                'category' => (string) ($row->category ?? 'Informasi'),
                'date' => (string) ($row->date ?? ''),
                'excerpt' => (string) ($row->excerpt ?? ''),
                'content' => (string) ($row->content ?? ''),
                'author' => (string) ($row->author ?? 'Admin'),
                'pinned' => (bool) ($row->pinned ?? false),
            ])
            ->values()
            ->all();
    }

    /**
     * Build active student statistics synchronized with StudentStatistics.
     *
     * @return array{academicYear: ?string, educationUnits: array<int, string>, students: array<int, array{id: int, jk: string, unit: string, unit_pesantren: string, program: string}>}
     */
    private function getStudentStats(): array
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

        $currentYear = Schema::hasTable('academic_years')
            ? (AcademicYear::current() ?? AcademicYear::query()->orderByDesc('name')->first())
            : null;
        $academicYearName = $currentYear?->name;

        $matchingYearIds = $academicYearName && Schema::hasTable('academic_years')
            ? AcademicYear::query()->where('name', $academicYearName)->pluck('id')->all()
            : [];

        $students = [];

        if (! empty($matchingYearIds) && Schema::hasTable('student_academic_records')) {
            $students = StudentAcademicRecord::query()
                ->join('students', 'students.id', '=', 'student_academic_records.student_id')
                ->whereIn('student_academic_records.academic_year_id', $matchingYearIds)
                ->where('student_academic_records.student_status', 'aktif')
                ->select([
                    'students.id as id',
                    'students.jk as jk',
                    DB::raw('COALESCE(student_academic_records.unit, students.unit) as unit'),
                    'students.unit_pesantren as unit_pesantren',
                    DB::raw('COALESCE(student_academic_records.program, students.program) as program'),
                ])
                ->get()
                ->unique('id')
                ->map(fn (object $row): array => [
                    'id' => (int) $row->id,
                    'jk' => strtoupper(trim((string) ($row->jk ?? ''))),
                    'unit' => (string) ($row->unit ?? ''),
                    'unit_pesantren' => (string) ($row->unit_pesantren ?? ''),
                    'program' => (string) ($row->program ?? ''),
                ])
                ->values()
                ->all();
        } else {
            $students = Student::query()
                ->where(function ($query): void {
                    $query->whereNull('status_siswa')
                        ->orWhereRaw('LOWER(status_siswa) = ?', ['aktif']);
                })
                ->get(['id', 'jk', 'unit', 'unit_pesantren', 'program'])
                ->map(fn (Student $student): array => [
                    'id' => (int) $student->id,
                    'jk' => strtoupper(trim((string) ($student->jk ?? ''))),
                    'unit' => (string) ($student->unit ?? ''),
                    'unit_pesantren' => (string) ($student->unit_pesantren ?? ''),
                    'program' => (string) ($student->program ?? ''),
                ])
                ->values()
                ->all();
        }

        return [
            'academicYear' => $academicYearName,
            'educationUnits' => $educationUnits,
            'students' => $students,
        ];
    }

    /**
     * Build employee statistics synchronized with StatisticsController::staffIndex.
     *
     * @return array{total: int, active: int, inactive: int, genderL: int, genderP: int, unitPositions: array<int, array{unit: string, total: int}>, employmentTypes: array<int, array{type: string, total: int}>}
     */
    private function getEmployeeStats(): array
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

        $employees = Employee::query()->get(['id', 'jk', 'status_keaktifan']);
        $total = $employees->count();
        $active = $employees
            ->filter(fn (Employee $employee): bool => strtolower(trim((string) ($employee->status_keaktifan ?? 'aktif'))) === 'aktif')
            ->count();
        $inactive = $total - $active;
        $genderL = $employees->filter(fn (Employee $employee): bool => strtoupper(trim((string) $employee->jk)) === 'L')->count();
        $genderP = $employees->filter(fn (Employee $employee): bool => strtoupper(trim((string) $employee->jk)) === 'P')->count();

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
            'total' => $total,
            'active' => $active,
            'inactive' => $inactive,
            'genderL' => $genderL,
            'genderP' => $genderP,
            'unitPositions' => $unitPositions,
            'employmentTypes' => $employmentTypes,
        ];
    }
}
