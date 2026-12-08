<?php

namespace App\Http\Controllers;

use App\Models\Agenda;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

class AgendaController extends Controller
{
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

    private const CATEGORY_BADGES = [
        'Rapat' => 'bg-blue-50 text-blue-800 border-blue-200',
        'Akademik' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'Deadline' => 'bg-orange-50 text-orange-800 border-orange-200',
        'Kegiatan Yayasan' => 'bg-purple-50 text-purple-800 border-purple-200',
        'Libur & Cuti' => 'bg-rose-50 text-rose-800 border-rose-200',
    ];

    public function index(): Response
    {
        $agendas = [];
        if (Schema::hasTable('agendas')) {
            $agendas = Agenda::query()
                ->orderByDesc('start_date')
                ->orderByDesc('time_start')
                ->orderByDesc('id')
                ->get()
                ->map(fn (Agenda $agenda): array => $this->formatAgenda($agenda))
                ->values()
                ->all();
        }

        $organizerOptions = [];
        if (Schema::hasTable('departments')) {
            $organizerOptions = Department::query()
                ->orderBy('order')
                ->orderBy('name')
                ->pluck('name')
                ->map(fn ($name): string => trim((string) $name))
                ->filter(fn (string $name): bool => $name !== '')
                ->unique()
                ->values()
                ->all();
        }

        return Inertia::render('Agenda', [
            'agendas' => $agendas,
            'organizerOptions' => $organizerOptions,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.category' => ['nullable', 'string', 'max:80'],
            'items.*.date' => ['required', 'date_format:Y-m-d'],
            'items.*.end_date' => ['nullable', 'date_format:Y-m-d'],
            'items.*.is_full_day' => ['nullable', 'boolean'],
            'items.*.time_start' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'items.*.time_end' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'items.*.location' => ['nullable', 'string', 'max:255'],
            'items.*.organizer' => ['nullable', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string', 'max:2000'],
        ], [
            'items.*.title.required' => 'Judul agenda wajib diisi.',
            'items.*.date.required' => 'Tanggal mulai agenda wajib diisi.',
        ]);

        $userId = $request->user()?->id;

        $created = DB::transaction(function () use ($validated, $userId): array {
            $list = [];
            foreach ($validated['items'] as $item) {
                $startDate = $item['date'];
                $endDate = ! empty($item['end_date']) && $item['end_date'] >= $startDate ? $item['end_date'] : $startDate;
                $isFullDay = (bool) ($item['is_full_day'] ?? false);
                $timeStart = $isFullDay ? null : ($item['time_start'] ?? null);
                $timeEnd = $isFullDay ? null : ($item['time_end'] ?? null);

                $agenda = Agenda::create([
                    'title' => trim($item['title']),
                    'category' => trim((string) ($item['category'] ?? 'Rapat')) ?: 'Rapat',
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'is_full_day' => $isFullDay,
                    'time_start' => $timeStart,
                    'time_end' => $timeEnd,
                    'time_label' => $this->resolveTimeLabel($isFullDay, $timeStart, $timeEnd),
                    'location' => trim((string) ($item['location'] ?? '')) ?: 'Kampus Ulil Albab',
                    'organizer' => trim((string) ($item['organizer'] ?? '')) ?: 'Yayasan Li Ulil Albab',
                    'attendees' => 'Pihak Terkait',
                    'description' => trim((string) ($item['description'] ?? '')) ?: '-',
                    'created_by' => $userId,
                ]);

                $list[] = $this->formatAgenda($agenda);
            }

            return $list;
        });

        return response()->json([
            'ok' => true,
            'message' => count($created) > 1
                ? count($created).' agenda berhasil disimpan.'
                : 'Agenda berhasil disimpan.',
            'agendas' => $created,
        ], 201);
    }

    public function update(Request $request, Agenda $agenda): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:80'],
            'date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'is_full_day' => ['nullable', 'boolean'],
            'time_start' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'time_end' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'location' => ['nullable', 'string', 'max:255'],
            'organizer' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'title.required' => 'Judul agenda wajib diisi.',
            'date.required' => 'Tanggal mulai agenda wajib diisi.',
        ]);

        $startDate = $validated['date'];
        $endDate = ! empty($validated['end_date']) && $validated['end_date'] >= $startDate ? $validated['end_date'] : $startDate;
        $isFullDay = (bool) ($validated['is_full_day'] ?? false);
        $timeStart = $isFullDay ? null : ($validated['time_start'] ?? null);
        $timeEnd = $isFullDay ? null : ($validated['time_end'] ?? null);

        $scheduleChanged = $agenda->start_date?->format('Y-m-d') !== $startDate
            || (string) ($agenda->time_start ?? '') !== (string) ($timeStart ?? '')
            || (bool) $agenda->is_full_day !== $isFullDay;

        $agenda->update([
            'title' => trim($validated['title']),
            'category' => trim((string) ($validated['category'] ?? 'Rapat')) ?: 'Rapat',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'is_full_day' => $isFullDay,
            'time_start' => $timeStart,
            'time_end' => $timeEnd,
            'time_label' => $this->resolveTimeLabel($isFullDay, $timeStart, $timeEnd),
            'location' => trim((string) ($validated['location'] ?? '')) ?: 'Kampus Ulil Albab',
            'organizer' => trim((string) ($validated['organizer'] ?? '')) ?: ($agenda->organizer ?: 'Yayasan Li Ulil Albab'),
            'description' => trim((string) ($validated['description'] ?? '')) ?: '-',
            'reminded_30m_at' => $scheduleChanged ? null : $agenda->reminded_30m_at,
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'Perubahan agenda berhasil disimpan.',
            'agenda' => $this->formatAgenda($agenda->fresh()),
        ]);
    }

    public function destroy(Agenda $agenda): JsonResponse
    {
        $agenda->delete();

        return response()->json([
            'ok' => true,
            'message' => 'Agenda berhasil dihapus.',
        ]);
    }

    private function resolveTimeLabel(bool $isFullDay, ?string $timeStart, ?string $timeEnd): string
    {
        if ($isFullDay) {
            return '1 Hari Penuh';
        }
        if ($timeStart && $timeEnd) {
            return "{$timeStart} - {$timeEnd} WIB";
        }
        if ($timeStart) {
            return "{$timeStart} - Selesai WIB";
        }

        return '1 Hari Penuh';
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAgenda(Agenda $agenda): array
    {
        $start = $agenda->start_date;
        $end = $agenda->end_date ?? $start;
        $startStr = $start ? $start->format('Y-m-d') : '';
        $endStr = $end ? $end->format('Y-m-d') : $startStr;
        $category = $agenda->category ?: 'Rapat';

        return [
            'id' => (int) $agenda->id,
            'title' => (string) $agenda->title,
            'category' => $category,
            'date' => $startStr,
            'end_date' => $endStr,
            'is_full_day' => (bool) $agenda->is_full_day,
            'time_start' => $agenda->time_start ?? '',
            'time_end' => $agenda->time_end ?? '',
            'day' => $start ? $start->format('d') : '01',
            'month' => $start ? (self::MONTH_NAMES_SHORT[(int) $start->format('n')] ?? 'Jan') : 'Jan',
            'year' => $start ? $start->format('Y') : date('Y'),
            'time' => $agenda->time_label ?: $this->resolveTimeLabel((bool) $agenda->is_full_day, $agenda->time_start, $agenda->time_end),
            'location' => $agenda->location ?: 'Kampus Ulil Albab',
            'organizer' => $agenda->organizer ?: 'Yayasan Li Ulil Albab',
            'attendees' => $agenda->attendees ?: 'Pihak Terkait',
            'description' => $agenda->description ?: '-',
            'badgeClass' => self::CATEGORY_BADGES[$category] ?? 'bg-emerald-50 text-emerald-800 border-emerald-200',
        ];
    }
}
