<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CalendarEventResource extends JsonResource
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
            'title' => $this->title,
            'start' => $this->start ? $this->start->toIso8601String() : null,
            'end' => $this->end ? $this->end->toIso8601String() : null,
            // The dates the series was saved with: edit forms must use these, because
            // start/end above are those of one occurrence.
            'series_start' => $this->resource->getOriginal('start')?->toIso8601String(),
            'series_end' => $this->resource->getOriginal('end')?->toIso8601String(),
            'description' => $this->description,
            'user_id' => $this->user_id,
            'color' => $this->color ?? '#00698f',
            'organizer' => $this->organizer,
            'location' => $this->location,
            'location_info' => $this->location_link_info,
            'recurrence' => $this->recurrence ?? ['once'],
            'formatted_recurrence' => $this->formatted_recurrence,
            'repeat_label' => $this->resource->repeat_label,
            'is_featured' => (bool) $this->is_featured,
            'is_hero' => (bool) $this->is_hero,
            'created_at' => $this->created_at ? $this->created_at->toIso8601String() : null,
            'updated_at' => $this->updated_at ? $this->updated_at->toIso8601String() : null,
        ];
    }
}
