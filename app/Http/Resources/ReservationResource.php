<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * شکل خروجی رزرو در API. همه endpointهای رزرو همین شکل را برمی‌گردانند.
 */
class ReservationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'reservation_id' => $this->id,
            'order_id' => $this->external_order_id,
            'status' => $this->status,
            'expires_at' => $this->expires_at?->toIso8601ZuluString(),
            'finalized_at' => $this->finalized_at?->toIso8601ZuluString(),
            'released_at' => $this->released_at?->toIso8601ZuluString(),
            'document_number' => $this->issueDocument?->document_number,
            'items' => $this->items->map(fn ($item) => [
                'sku' => $item->product->sku,
                'quantity' => $item->quantity,
            ])->values(),
        ];
    }
}