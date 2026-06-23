<?php

namespace App\Modules\Reporting\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'agent_id' => $this->agent_id,
            'type' => $this->type,
            'status' => $this->status,
            'parameters' => $this->parameters,
            // If completed, provide a temporary signed download link to the file.
            // S3 would use Storage::disk('s3')->temporaryUrl(...). 
            // For local we can return a route to download it.
            'download_url' => ($this->status === 'completed' && $this->file_path) 
                ? route(
                    str_starts_with($request->route() ? $request->route()->getName() : '', 'admin.') 
                        ? 'admin.reporting.download' 
                        : 'reporting.download',
                    ['report' => $this->id]
                )
                : null,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
