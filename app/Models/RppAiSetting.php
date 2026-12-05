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
        'image_enabled',
        'image_provider',
        'image_model',
        'cf_account_id',
        'cf_api_token_encrypted',
        'pixabay_api_key_encrypted',
        'image_daily_limit_per_user',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'daily_limit_per_user' => 'integer',
            'image_enabled' => 'boolean',
            'image_daily_limit_per_user' => 'integer',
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

    public function getDecryptedCfApiToken(): ?string
    {
        return $this->decryptSecret($this->cf_api_token_encrypted);
    }

    public function getDecryptedPixabayApiKey(): ?string
    {
        return $this->decryptSecret($this->pixabay_api_key_encrypted);
    }

    public function setPlainApiKey(?string $plainKey): void
    {
        $this->setEncryptedColumn('api_key_encrypted', $plainKey);
    }

    public function setPlainFallbackApiKey(?string $plainKey): void
    {
        $this->setEncryptedColumn('fallback_api_key_encrypted', $plainKey);
    }

    public function setPlainCfApiToken(?string $plainToken): void
    {
        $this->setEncryptedColumn('cf_api_token_encrypted', $plainToken);
    }

    public function setPlainPixabayApiKey(?string $plainKey): void
    {
        $this->setEncryptedColumn('pixabay_api_key_encrypted', $plainKey);
    }

    public function getMaskedApiKey(): ?string
    {
        return $this->maskSecret($this->getDecryptedApiKey());
    }

    public function getMaskedFallbackApiKey(): ?string
    {
        return $this->maskSecret($this->getDecryptedFallbackApiKey());
    }

    public function getMaskedCfApiToken(): ?string
    {
        return $this->maskSecret($this->getDecryptedCfApiToken());
    }

    public function getMaskedPixabayApiKey(): ?string
    {
        return $this->maskSecret($this->getDecryptedPixabayApiKey());
    }

    private function setEncryptedColumn(string $column, ?string $plain): void
    {
        $trimmed = trim((string) $plain);
        $this->{$column} = $trimmed !== '' ? Crypt::encryptString($trimmed) : null;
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
