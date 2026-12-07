<?php

namespace App\Console\Commands;

use App\Models\Agenda;
use App\Models\PushSubscription;
use App\Services\WebPushService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SendAgendaReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'agenda:send-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Kirim push notification untuk agenda yang dimulai 30 menit lagi (WIB)';

    public function handle(WebPushService $webPush): int
    {
        if (! Schema::hasTable('agendas') || ! Schema::hasTable('push_subscriptions')) {
            return self::SUCCESS;
        }

        if (! $webPush->isConfigured()) {
            $this->warn('VAPID keys belum dikonfigurasi.');

            return self::SUCCESS;
        }

        $subscriptions = PushSubscription::query()
            ->where('notify_agenda', true)
            ->get();

        if ($subscriptions->isEmpty()) {
            return self::SUCCESS;
        }

        $nowWib = Carbon::now('Asia/Jakarta');

        $candidates = Agenda::query()
            ->whereNull('reminded_30m_at')
            ->whereDate('start_date', '>=', $nowWib->copy()->subDay()->toDateString())
            ->whereDate('start_date', '<=', $nowWib->copy()->addDay()->toDateString())
            ->get();

        $totalNotified = 0;

        foreach ($candidates as $agenda) {
            $dateStr = $agenda->start_date?->format('Y-m-d');
            if (! $dateStr) {
                continue;
            }

            $timeStr = (! $agenda->is_full_day && ! empty($agenda->time_start))
                ? $agenda->time_start
                : '07:00';

            $startAtWib = Carbon::createFromFormat('Y-m-d H:i', "{$dateStr} {$timeStr}", 'Asia/Jakarta');
            $minutesUntilStart = $nowWib->diffInMinutes($startAtWib, false);

            // Kirim saat berada pada jendela 30 menit sebelum mulai hingga 5 menit setelah mulai
            // agar jadwal cron per 5 menit tidak melewatkan agenda.
            if ($minutesUntilStart <= 30 && $minutesUntilStart >= -5) {
                $timeInfo = $agenda->time_label ?: ($agenda->is_full_day ? '1 Hari Penuh' : "{$timeStr} WIB");
                $locationInfo = $agenda->location ?: 'Kampus Ulil Albab';

                $result = $webPush->sendBatch($subscriptions, [
                    'title' => 'Pengingat Agenda (30 Menit Lagi)',
                    'body' => "{$agenda->title} • {$timeInfo} • {$locationInfo}",
                    'url' => '/agenda',
                    'tag' => "agenda-{$agenda->id}",
                ]);

                $agenda->forceFill(['reminded_30m_at' => now()])->save();
                $totalNotified++;

                $this->info("Agenda #{$agenda->id} ({$agenda->title}): terkirim={$result['sent']}, pruned={$result['pruned']}");
            }
        }

        if ($totalNotified === 0) {
            $this->line('Tidak ada agenda yang perlu diingatkan saat ini.');
        }

        return self::SUCCESS;
    }
}
