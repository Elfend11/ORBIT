<?php

namespace App\Http\Resources\Public;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'location' => $this->location,
            'status' => $this->status,
            'schedules' => $this->schedules->map(fn ($schedule) => [
                'start_datetime' => $schedule->start_datetime?->toIso8601String(),
                'end_datetime' => $schedule->end_datetime?->toIso8601String(),
                'location' => $schedule->location,
            ]),
        ];
    }
}
