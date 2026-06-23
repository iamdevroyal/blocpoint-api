<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\Http\Resources\SystemConfigResource;
use App\Modules\Admin\Models\AdminUser;
use App\Modules\Admin\Models\SystemConfig;
use App\Modules\Admin\Services\ConfigService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ConfigController extends Controller
{
    use ApiResponse;

    public function __construct(protected ConfigService $configService)
    {
    }

    /**
     * List all system config keys.
     *
     * Supports optional ?group=fee query param to filter by key prefix.
     * Encrypted values appear as "[ENCRYPTED]" in the response.
     *
     * @param  Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SystemConfig::class);

        $query = SystemConfig::with('updatedBy')->orderBy('key');

        // Filter by group prefix: ?group=fee returns all keys starting with "fee."
        if ($request->filled('group')) {
            $group = rtrim($request->input('group'), '.') . '.';
            $query->where('key', 'like', $group . '%');
        }

        return $this->success(SystemConfigResource::collection($query->get()));
    }

    /**
     * Create a new system config key.
     *
     * Used by the admin Pricing Engine UI when adding a custom rule.
     * Delegates to ConfigService::createKey() which enforces uniqueness.
     *
     * @param  Request $request  Expects: key, value, type, description, is_encrypted (optional)
     * @return JsonResponse
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', SystemConfig::class);

        $data = $request->validate([
            'key'          => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.]+$/'],
            'value'        => ['required'],
            'type'         => ['sometimes', 'string', 'in:string,boolean,integer,float,json'],
            'description'  => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_encrypted' => ['sometimes', 'boolean'],
        ]);

        /** @var AdminUser $actor */
        $actor = $request->user('admin');

        $config = $this->configService->createKey($data, $actor);

        return $this->success(new SystemConfigResource($config), 201);
    }

    /**
     * Update a system config value.
     *
     * @param  string  $key  Dot-notation key: transfer.daily_limit_override
     * @return JsonResponse
     */
    public function update(Request $request, string $key): JsonResponse
    {
        $this->authorize('update', SystemConfig::firstWhere('key', $key) ?? new SystemConfig());

        $request->validate(['value' => 'required']);

        /** @var AdminUser $actor */
        $actor = $request->user('admin');

        $config = $this->configService->set($key, $request->input('value'), $actor);

        return $this->success(new SystemConfigResource($config));
    }

    /**
     * Flush Redis cache for all pricing-related config keys.
     *
     * Called by the admin "Publish Changes" button on the Pricing Engine page.
     * This forces all services to read fresh values from the database on next use.
     *
     * Groups flushed: fee.*, rate.*, tax.*, commission.*, stablecoin.*, virtualcard.*, lending.*
     *
     * @return JsonResponse
     */
    public function flushPricingCache(Request $request): JsonResponse
    {
        $this->authorize('update', new SystemConfig());

        $pricingGroups = ['fee', 'rate', 'tax', 'commission', 'stablecoin', 'virtualcard', 'lending'];

        $flushed = 0;
        $configs = SystemConfig::whereIn(
            \Illuminate\Support\Facades\DB::raw('SPLIT_PART(key, \'.\', 1)'),
            $pricingGroups
        )->get();

        // Bust Redis cache for each matching config key
        foreach ($configs as $config) {
            Cache::forget("system_config:{$config->key}");
            $flushed++;
        }

        // Fallback: also delete by prefix pattern if supported
        // Cache::tags not used since we use the Redis driver with key-based cache
        // The loop above is sufficient for correctness.

        return $this->success([
            'flushed_keys' => $flushed,
            'groups'       => $pricingGroups,
            'message'      => "Pricing cache flushed. {$flushed} keys cleared. Services will reload on next request.",
        ]);
    }
}
