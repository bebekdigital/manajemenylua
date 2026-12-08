<?php

namespace App\Http\Controllers;

use App\Models\Agenda;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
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

    public function __construct(
        private readonly StatisticsController $statisticsController
    ) {
    }

    /**
     * Display the Beranda dashboard with synced agenda, info, student, and employee statistics.
     */
    public function index(): Response
    {
        return Inertia::render('Dashboard', [
            'upcomingAgendas' => Cache::remember('dashboard_upcoming_agendas', 120, fn (): array => $this->getUpcomingAgendas()),
            'announcements' => Cache::remember('dashboard_announcements', 120, fn (): array => $this->getAnnouncements()),
            'studentStats' => Cache::remember('dashboard_student_stats', 180, fn (): array => $this->statisticsController->getDashboardStudentSummary()),
            'employeeStats' => Cache::remember('dashboard_employee_stats', 180, fn (): array => $this->statisticsController->getDashboardEmployeeSummary()),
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

        $today = Carbon::today('Asia/Jakarta')->toDateString();

        return Agenda::query()
            ->whereDate('start_date', '>', $today)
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
}
