<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\WebPushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'url', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
            'notify_agenda' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $endpoint = trim($validated['endpoint']);
        $hash = hash('sha256', $endpoint);

        $subscription = PushSubscription::updateOrCreate(
            ['endpoint_hash' => $hash],
            [
                'user_id' => $user->id,
                'endpoint' => $endpoint,
                'p256dh' => $validated['keys']['p256dh'],
                'auth' => $validated['keys']['auth'],
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 250),
                'notify_agenda' => (bool) ($validated['notify_agenda'] ?? true),
                'last_used_at' => now(),
            ]
        );

        return response()->json([
            'ok' => true,
            'message' => 'Notifikasi Agenda berhasil diaktifkan di perangkat ini.',
            'subscription_id' => $subscription->id,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2000'],
        ]);

        $hash = hash('sha256', trim($validated['endpoint']));

        PushSubscription::query()
            ->where('user_id', $request->user()->id)
            ->where('endpoint_hash', $hash)
            ->delete();

        return response()->json([
            'ok' => true,
            'message' => 'Notifikasi Agenda dinonaktifkan untuk perangkat ini.',
        ]);
    }

    public function sendTest(Request $request, WebPushService $webPush): JsonResponse
    {
        if (! $webPush->isConfigured()) {
            return response()->json([
                'ok' => false,
                'message' => 'Kunci VAPID Web Push belum dikonfigurasi di server.',
            ], 422);
        }

        $subscriptions = PushSubscription::query()
            ->where('user_id', $request->user()->id)
            ->get();

        if ($subscriptions->isEmpty()) {
            return response()->json([
                'ok' => false,
                'message' => 'Perangkat ini belum mengaktifkan notifikasi.',
            ], 422);
        }

        $result = $webPush->sendBatch($subscriptions, [
            'title' => 'Tes Notifikasi Agenda YLUA',
            'body' => 'Push notification aktif! Anda akan menerima pengingat 30 menit sebelum agenda dimulai.',
            'url' => '/agenda',
            'tag' => 'agenda-test',
        ]);

        if ($result['sent'] === 0) {
            return response()->json([
                'ok' => false,
                'message' => 'Pengiriman notifikasi uji gagal. Coba aktifkan ulang izin notifikasi browser.',
            ], 502);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Notifikasi uji berhasil dikirim ke perangkat Anda.',
        ]);
    }
}
