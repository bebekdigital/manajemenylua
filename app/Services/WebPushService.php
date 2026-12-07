<?php

namespace App\Services;

use App\Models\PushSubscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use RuntimeException;

class WebPushService
{
    private const P256_SPKI_PREFIX_HEX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public function isConfigured(): bool
    {
        return trim((string) config('webpush.public_key')) !== ''
            && trim((string) config('webpush.private_key')) !== '';
    }

    /**
     * Generate a new P-256 VAPID keypair encoded in base64url.
     *
     * @return array{public_key: string, private_key: string}
     */
    public function generateVapidKeys(): array
    {
        $key = $this->createEcKeyPair();
        $details = openssl_pkey_get_details($key);

        if (! is_array($details) || empty($details['ec']['x']) || empty($details['ec']['y']) || empty($details['ec']['d'])) {
            throw new RuntimeException('Gagal membaca detail kunci EC P-256 dari OpenSSL.');
        }

        $x = str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        $d = str_pad($details['ec']['d'], 32, "\x00", STR_PAD_LEFT);

        return [
            'public_key' => $this->base64UrlEncode("\x04".$x.$y),
            'private_key' => $this->base64UrlEncode($d),
        ];
    }

    /**
     * Send a Web Push notification to a collection of subscriptions and prune expired endpoints.
     *
     * @param  Collection<int, PushSubscription>  $subscriptions
     * @param  array{title: string, body: string, url?: string, tag?: string, icon?: string, badge?: string}  $payload
     * @return array{sent: int, failed: int, pruned: int}
     */
    public function sendBatch(Collection $subscriptions, array $payload): array
    {
        if (! $this->isConfigured() || $subscriptions->isEmpty()) {
            return ['sent' => 0, 'failed' => 0, 'pruned' => 0];
        }

        $jsonPayload = json_encode([
            'title' => $payload['title'],
            'body' => $payload['body'],
            'url' => $payload['url'] ?? '/agenda',
            'tag' => $payload['tag'] ?? 'ylua-agenda',
            'icon' => $payload['icon'] ?? '/images/icons/icon-192x192.png',
            'badge' => $payload['badge'] ?? '/images/icons/icon-192x192.png',
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $sent = 0;
        $failed = 0;
        $pruned = 0;

        foreach ($subscriptions as $subscription) {
            $status = $this->sendSingle($subscription, $jsonPayload);

            if ($status >= 200 && $status < 300) {
                $sent++;
                $subscription->forceFill(['last_used_at' => now()])->save();
            } elseif (in_array($status, [404, 410], true)) {
                $subscription->delete();
                $pruned++;
            } else {
                $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'pruned' => $pruned];
    }

    public function sendSingle(PushSubscription $subscription, string $jsonPayload): int
    {
        $endpoint = trim((string) $subscription->endpoint);
        $parts = parse_url($endpoint);
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return 410;
        }

        $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $jwt = $this->createVapidJwt($audience);
        $encryptedBody = $this->encryptPayload(
            $jsonPayload,
            (string) $subscription->p256dh,
            (string) $subscription->auth
        );

        $publicKey = trim((string) config('webpush.public_key'));

        try {
            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => "vapid t={$jwt}, k={$publicKey}",
                    'Content-Encoding' => 'aes128gcm',
                    'TTL' => '86400',
                    'Urgency' => 'normal',
                ])
                ->withBody($encryptedBody, 'application/octet-stream')
                ->post($endpoint);

            return $response->status();
        } catch (\Throwable) {
            return 500;
        }
    }

    /**
     * Build RFC 8292 VAPID ES256 JWT.
     */
    public function createVapidJwt(string $audience, ?int $expiration = null): string
    {
        $header = $this->base64UrlEncode((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = $this->base64UrlEncode((string) json_encode([
            'aud' => $audience,
            'exp' => $expiration ?? (time() + 43200),
            'sub' => (string) config('webpush.subject', 'mailto:admin@ulilalbabkra.sch.id'),
        ]));

        $signingInput = "{$header}.{$claims}";
        $privateKey = $this->loadVapidPrivateKey();

        $derSignature = '';
        if (! openssl_sign($signingInput, $derSignature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Gagal menandatangani token VAPID.');
        }

        $rawSignature = $this->derSignatureToRaw($derSignature);

        return "{$signingInput}.".$this->base64UrlEncode($rawSignature);
    }

    /**
     * Encrypt payload according to RFC 8291 (aes128gcm).
     */
    public function encryptPayload(string $payload, string $userPublicKeyB64u, string $authSecretB64u): string
    {
        $uaPublicRaw = $this->base64UrlDecode($userPublicKeyB64u);
        $authSecret = $this->base64UrlDecode($authSecretB64u);

        if (strlen($uaPublicRaw) !== 65 || $uaPublicRaw[0] !== "\x04") {
            throw new RuntimeException('Kunci publik p256dh subscriber tidak valid.');
        }
        if (strlen($authSecret) !== 16) {
            throw new RuntimeException('Auth secret subscriber tidak valid.');
        }

        $uaPublicKey = $this->loadP256PublicKeyFromRaw($uaPublicRaw);

        $ephemeral = $this->createEcKeyPair();
        $ephemeralDetails = openssl_pkey_get_details($ephemeral);
        if (! is_array($ephemeralDetails) || empty($ephemeralDetails['ec']['x']) || empty($ephemeralDetails['ec']['y'])) {
            throw new RuntimeException('Gagal membaca kunci ephemeral ECDH.');
        }

        $asPublicRaw = "\x04"
            .str_pad($ephemeralDetails['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            .str_pad($ephemeralDetails['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        $sharedSecret = openssl_pkey_derive($uaPublicKey, $ephemeral, 256);
        if (! is_string($sharedSecret) || strlen($sharedSecret) !== 32) {
            throw new RuntimeException('Gagal menghitung shared secret ECDH.');
        }

        $salt = random_bytes(16);
        $ikmInfo = "WebPush: info\x00".$uaPublicRaw.$asPublicRaw;
        $ikm = hash_hkdf('sha256', $sharedSecret, 32, $ikmInfo, $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $tag = '';
        $ciphertext = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if (! is_string($ciphertext) || strlen($tag) !== 16) {
            throw new RuntimeException('Gagal mengenkripsi payload Web Push.');
        }

        $header = $salt.pack('N', 4096).chr(strlen($asPublicRaw)).$asPublicRaw;

        return $header.$ciphertext.$tag;
    }

    private function createEcKeyPair(): OpenSSLAsymmetricKey
    {
        $options = [
            'curve_name' => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ];

        $key = @openssl_pkey_new($options);
        if ($key instanceof OpenSSLAsymmetricKey) {
            return $key;
        }

        $candidates = [
            getenv('OPENSSL_CONF') ?: '',
            dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'extras'.DIRECTORY_SEPARATOR.'ssl'.DIRECTORY_SEPARATOR.'openssl.cnf',
            'C:\\php\\extras\\ssl\\openssl.cnf',
        ];

        foreach ($candidates as $cnf) {
            if ($cnf !== '' && is_file($cnf)) {
                $key = @openssl_pkey_new($options + ['config' => $cnf]);
                if ($key instanceof OpenSSLAsymmetricKey) {
                    return $key;
                }
            }
        }

        throw new RuntimeException('OpenSSL gagal membuat pasangan kunci EC P-256.');
    }

    private function loadP256PublicKeyFromRaw(string $raw65): OpenSSLAsymmetricKey
    {
        $der = hex2bin(self::P256_SPKI_PREFIX_HEX).$raw65;
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);

        if (! $key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('Gagal memuat public key P-256.');
        }

        return $key;
    }

    private function loadVapidPrivateKey(): OpenSSLAsymmetricKey
    {
        $privRaw = str_pad($this->base64UrlDecode((string) config('webpush.private_key')), 32, "\x00", STR_PAD_LEFT);
        $pubRaw = $this->base64UrlDecode((string) config('webpush.public_key'));

        if (strlen($privRaw) !== 32 || strlen($pubRaw) !== 65) {
            throw new RuntimeException('Pasangan VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY tidak valid.');
        }

        $sec1Der = hex2bin('30770201010420')
            .$privRaw
            .hex2bin('a00a06082a8648ce3d030107a144034200')
            .$pubRaw;

        $pem = "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($sec1Der), 64, "\n")."-----END EC PRIVATE KEY-----\n";
        $key = openssl_pkey_get_private($pem);

        if (! $key instanceof OpenSSLAsymmetricKey) {
            throw new RuntimeException('Gagal memuat VAPID private key.');
        }

        return $key;
    }

    private function derSignatureToRaw(string $der): string
    {
        $offset = 0;
        if (ord($der[$offset++]) !== 0x30) {
            throw new RuntimeException('Format DER signature tidak valid.');
        }
        $seqLen = ord($der[$offset++]);
        if ($seqLen & 0x80) {
            $offset += ($seqLen & 0x7F);
        }

        $r = $this->readDerInteger($der, $offset);
        $s = $this->readDerInteger($der, $offset);

        return $r.$s;
    }

    private function readDerInteger(string $der, int &$offset): string
    {
        if (ord($der[$offset++]) !== 0x02) {
            throw new RuntimeException('Format DER integer tidak valid.');
        }
        $len = ord($der[$offset++]);
        $bytes = substr($der, $offset, $len);
        $offset += $len;

        $bytes = ltrim($bytes, "\x00");

        return str_pad($bytes, 32, "\x00", STR_PAD_LEFT);
    }

    private function base64UrlEncode(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $str): string
    {
        $padded = strtr($str, '-_', '+/').str_repeat('=', (4 - strlen($str) % 4) % 4);

        return (string) base64_decode($padded, true);
    }
}
