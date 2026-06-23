<?php

namespace App\Modules\Compliance\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Agent\Repositories\AgentRepositoryInterface;
use App\Modules\Compliance\Http\Requests\StoreTaxConfigurationRequest;
use App\Modules\Compliance\Http\Requests\UpdateTaxConfigurationRequest;
use App\Modules\Compliance\Http\Resources\TaxConfigurationResource;
use App\Modules\Compliance\Repositories\TaxRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * AdminTaxConfigurationController — Admin CRUD for agent TaxConfiguration.
 *
 * All routes are guarded by the admin guard and require appropriate RBAC
 * (super_admin or finance/compliance roles).
 */
class AdminTaxConfigurationController extends Controller
{
    public function __construct(
        protected TaxRepositoryInterface   $taxRepository,
        protected AgentRepositoryInterface $agentRepository
    ) {
    }

    /**
     * List tax configurations with optional filters.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return AnonymousResourceCollection
     */
    public function index(\Illuminate\Http\Request $request): AnonymousResourceCollection
    {
        $this->authorize('compliance.view');

        $filters = [
            'agent_id'         => $request->query('agent_id'),
            'filing_frequency' => $request->query('filing_frequency'),
            'auto_remittance'  => $request->has('auto_remittance')
                ? $request->boolean('auto_remittance')
                : null,
        ];

        $perPage = (int) $request->query('per_page', 25);

        $configs = $this->taxRepository->paginateConfigurations($filters, $perPage);

        return TaxConfigurationResource::collection($configs);
    }

    /**
     * Show a single tax configuration.
     *
     * @param  string  $id
     * @return JsonResponse
     */
    public function show(string $id): JsonResponse
    {
        $this->authorize('compliance.view');

        $config = $this->taxRepository->findConfigurationById($id);

        if ($config === null) {
            return response()->json(['message' => 'Tax configuration not found.'], 404);
        }

        return response()->json([
            'data' => new TaxConfigurationResource($config),
        ]);
    }

    /**
     * Create a new tax configuration for an agent.
     *
     * @param  StoreTaxConfigurationRequest  $request
     * @return JsonResponse
     */
    public function store(StoreTaxConfigurationRequest $request): JsonResponse
    {
        $this->authorize('compliance.manage');

        $data = $request->validated();

        // Ensure agent exists via repository (core connection)
        $agent = $this->agentRepository->findOrFail($data['agent_id']);

        try {
            $config = $this->taxRepository->createConfiguration($agent->id, $data);

            return response()->json([
                'data' => new TaxConfigurationResource($config),
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Update an existing tax configuration.
     *
     * @param  UpdateTaxConfigurationRequest  $request
     * @param  string                         $id
     * @return JsonResponse
     */
    public function update(UpdateTaxConfigurationRequest $request, string $id): JsonResponse
    {
        $this->authorize('compliance.manage');

        $config = $this->taxRepository->updateConfigurationById($id, $request->validated());

        return response()->json([
            'data' => new TaxConfigurationResource($config),
        ]);
    }

    /**
     * Delete an existing tax configuration.
     *
     * @param  string  $id
     * @return JsonResponse
     */
    public function destroy(string $id): JsonResponse
    {
        $this->authorize('compliance.manage');

        $deleted = $this->taxRepository->deleteConfigurationById($id);

        if (!$deleted) {
            return response()->json(['message' => 'Tax configuration not found.'], 404);
        }

        return response()->json([
            'message' => 'Tax configuration deleted successfully.',
        ]);
    }
}


