<?php

namespace App\Modules\Admin\Services;

use App\Modules\Admin\Events\ConfigUpdated;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\SystemConfig;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class ConfigService
{
    /**
     * Retrieve a config value by key with Redis cache fallback.
     *
     * Automatically decrypts encrypted values and casts to the declared type.
     *
     * @param  string  $key      Dot-notation key: transfer.daily_limit_override
     * @param  mixed   $default  Returned if the key does not exist
     * @return mixed
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return SystemConfig::get($key, $default);
    }

    /**
     * Set or update a system config value.
     *
     * Encrypts the value if the config key is marked is_encrypted.
     * Busts the Redis cache for this key.
     * Dispatches ConfigUpdated event for audit trail.
     *
     * @param  string     $key
     * @param  mixed      $value
     * @param  AdminUser  $actor  The admin making the change
     * @return SystemConfig
     *
     * @throws \Illuminate\Validation\ValidationException  If key not found
     */
    public function set(string $key, mixed $value, AdminUser $actor): SystemConfig
    {
        $config = SystemConfig::where('key', $key)->first();

        if (!$config) {
            throw ValidationException::withMessages([
                'key' => ["Config key '{$key}' does not exist. Use createKey() to add new keys."],
            ]);
        }

        $oldValue = $config->typedValue();

        $storedValue = $config->is_encrypted
            ? encrypt((string) $value)
            : (string) $value;

        $config->update([
            'value'      => $storedValue,
            'updated_by' => $actor->id,
        ]);

        // Bust cache so next get() fetches fresh value
        Cache::forget("system_config:{$key}");

        ConfigUpdated::dispatch($config, $actor);

        return $config->fresh();
    }

    /**
     * List all system config keys.
     *
     * Encrypted values are redacted in the API response.
     *
     * @return Collection
     */
    public function all(): Collection
    {
        return SystemConfig::with('updatedBy')->orderBy('key')->get();
    }

    /**
     * Create a new config key. Intended for initial seeding or admin setup only.
     *
     * @param  array  $data  key, value, type, description, is_encrypted
     * @return SystemConfig
     *
     * @throws \Illuminate\Validation\ValidationException  If key already exists
     */
    public function createKey(array $data, AdminUser $actor): SystemConfig
    {
        if (SystemConfig::where('key', $data['key'])->exists()) {
            throw ValidationException::withMessages([
                'key' => ["Config key '{$data['key']}' already exists."],
            ]);
        }

        $value = ($data['is_encrypted'] ?? false)
            ? encrypt((string) $data['value'])
            : (string) $data['value'];

        return SystemConfig::create([
            'key'          => $data['key'],
            'value'        => $value,
            'type'         => $data['type'] ?? 'string',
            'description'  => $data['description'] ?? null,
            'is_encrypted' => $data['is_encrypted'] ?? false,
            'updated_by'   => $actor->id,
        ]);
    }
}
