<?php

namespace Tests\Feature;

use App\Models\Agenda;
use App\Models\PushSubscription;
use App\Models\User;
use App\Services\WebPushService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebPushTest extends TestCase
{
    use RefreshDatabase;

    public function test_push_subscription_lifecycle_and_30m_agenda_reminder(): void
    {
        $service = app(WebPushService::class);
        $keys = $service->generateVapidKeys();
        config([
            'webpush.public_key' => $keys['public_key'],
            'webpush.private_key' => $keys['private_key'],
            'webpush.subject' => 'mailto:admin@ulilalbabkra.sch.id',
        ]);

        // Generate a dummy subscriber P-256 public key
        $subscriberKeys = $service->generateVapidKeys();
        $authSecret = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');

        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)
            ->postJson('/push-subscriptions', [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/device-active',
                'keys' => [
                    'p256dh' => $subscriberKeys['public_key'],
                    'auth' => $authSecret,
                ],
                'notify_agenda' => true,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Add a second expired subscription (410) to verify auto-pruning
        PushSubscription::create([
            'user_id' => $user->id,
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/device-expired',
            'endpoint_hash' => hash('sha256', 'https://fcm.googleapis.com/fcm/send/device-expired'),
            'p256dh' => $subscriberKeys['public_key'],
            'auth' => $authSecret,
            'notify_agenda' => true,
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 8, 7, 30, 0, 'Asia/Jakarta'));

        // Agenda starting in 28 minutes (07:58 WIB) -> SHOULD notify
        $upcoming = Agenda::create([
            'title' => 'Rapat Kurikulum',
            'category' => 'Rapat',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-08',
            'is_full_day' => false,
            'time_start' => '07:58',
            'time_end' => '09:30',
            'time_label' => '07:58 - 09:30 WIB',
            'location' => 'Ruang Rapat',
        ]);

        // Agenda starting in 2 hours (09:30 WIB) -> SHOULD NOT notify yet
        $later = Agenda::create([
            'title' => 'Koordinasi PSB',
            'category' => 'Rapat',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-08',
            'is_full_day' => false,
            'time_start' => '09:30',
            'time_end' => '11:00',
            'time_label' => '09:30 - 11:00 WIB',
            'location' => 'Aula',
        ]);

        Http::fake([
            'https://fcm.googleapis.com/fcm/send/device-active' => Http::response('', 201),
            'https://fcm.googleapis.com/fcm/send/device-expired' => Http::response('', 410),
        ]);

        $this->artisan('agenda:send-reminders')->assertSuccessful();

        $this->assertNotNull($upcoming->fresh()->reminded_30m_at);
        $this->assertNull($later->fresh()->reminded_30m_at);
        $this->assertDatabaseMissing('push_subscriptions', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/device-expired',
        ]);
        $this->assertDatabaseHas('push_subscriptions', [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/device-active',
        ]);

        // Re-running does NOT double-send for $upcoming
        Http::assertSentCount(2);
        $this->artisan('agenda:send-reminders')->assertSuccessful();
        Http::assertSentCount(2);

        // User can unsubscribe cleanly
        $this->actingAs($user)
            ->deleteJson('/push-subscriptions', [
                'endpoint' => 'https://fcm.googleapis.com/fcm/send/device-active',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(0, PushSubscription::count());

        Carbon::setTestNow();
    }
}
