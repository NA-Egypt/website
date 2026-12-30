<?php

namespace App\Http\Resources;

use App\Services\CommitteeReportAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommitteeReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);

        if (CommitteeReportAccess::isRestrictedConsumer(auth()->user())) {
            unset($data['review_notes']);
        }

        return $data;
    }
}
