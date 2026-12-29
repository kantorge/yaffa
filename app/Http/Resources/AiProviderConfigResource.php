<?php

namespace App\Http\Resources;

use App\Models\AiProviderConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiProviderConfig */
class AiProviderConfigResource extends JsonResource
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
            'name' => $this->name,
            'provider' => $this->provider,
            'model' => $this->model,
            'base_url' => $this->base_url,
            'vision_enabled' => $this->vision_enabled,
            'can_read_images' => $this->canReadImages(),
            'is_default' => $this->is_default,
            'has_api_key' => $this->hasApiKey(),
            /** @var list<string> */
            'tasks' => [],
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
