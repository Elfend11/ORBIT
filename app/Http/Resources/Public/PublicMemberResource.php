<?php

namespace App\Http\Resources\Public;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'photo_path' => $this->photo_path,
            'generation' => $this->generation,
            'division' => $this->division?->name,
            'position' => $this->position?->name,
            'public_bio' => $this->publication?->public_bio,
        ];
    }
}
