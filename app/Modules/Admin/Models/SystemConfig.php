<?php

namespace App\Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class SystemConfig extends Model
{
    use HasFactory, HasUuids;

    protected $connection = 'admin';
    protected $table = 'system_configs';

    protected $fillable = [
        'key',
        'value',
        'type',
        'description',
        'is_encrypted',
        'updated_by',
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
    ];

    /**
     * The admin who last updated this config value.
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'updated_by');
    }

    /**
     * Retrieve the typed, decrypted value for a config key.
     *
     * Results are cached in Redis for 60 minutes. Cache is busted
     * by ConfigService::set() on every write.
     *
     * @param  string  $key      Dot-notation key: kyc.max_pending_days
     * @param  mixed   $default  Fallback if key does not exist
     * @return mixed
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $cacheKey = "system_config:{$key}";

        return Cache::remember($cacheKey, 3600, function () use ($key, $default) {
            $config = static::where('key', $key)->first();

            if (!$config) {
                return $default;
            }

            return $config->typedValue();
        });
    }

    /**
     * Get the value cast to the configured type, with decryption if needed.
     *
     * @return mixed
     */
    public function typedValue(): mixed
    {
        $raw = $this->is_encrypted ? decrypt($this->value) : $this->value;

        return match ($this->type) {
            'boolean' => filter_var($raw, FILTER_VALIDATE_BOOLEAN),
            'integer' => (int) $raw,
            'float'   => (float) $raw,
            'json'    => json_decode($raw, true),
            default   => $raw,
        };
    }
}
