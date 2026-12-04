<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class RppAiSetting extends Model
{
    protected $fillable = [
        'is_enabled',
        'provider',
        'model',
        'api_key_encrypted',
        'fallback_provider',
        'fallback_model',
        'fallback_api_key_encrypted',
        'daily_limit_per_user',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'daily_limit_per_user' => 'integer',
        ];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getDecryptedApiKey(): ?string
    {
        return $this->decryptSecret($this->api_key_encrypted);
    }

    public function getDecryptedFallbackApiKey(): ?string
    {
        return $this->decryptSecret($this->fallback_api_key_encrypted);
    }

    public function setPlainApiKey(?string $plainKey): void
    {
        $trimmed = trim((string) $plainKey);
        $this->api_key_encrypted = $trimmed !== '' ? Crypt::encryptString($trimmed) : null;
    }

    public function setPlainFallbackApiKey(?string $plainKey): void
    {
        $trimmed = trim((string) $plainKey);
        $this->fallback_api_key_encrypted = $trimmed !== '' ? Crypt::encryptString($trimmed) : null;
    }

    public function getMaskedApiKey(): ?string
    {
        return $this->maskSecret($this->getDecryptedApiKey());
    }

    public function getMaskedFallbackApiKey(): ?string
    {
        return $this->maskSecret($this->getDecryptedFallbackApiKey());
    }

    private function decryptSecret(?string $encrypted): ?string
    {
        if (empty($encrypted)) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    private function maskSecret(?string $plain): ?string
    {
        if (empty($plain)) {
            return null;
        }

        $len = strlen($plain);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }

        return substr($plain, 0, 4).str_repeat('*', max(4, $len - 8)).substr($plain, -4);
    }
}
