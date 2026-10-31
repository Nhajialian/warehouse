<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReservationResource;
use App\Models\StockReservation;
use App\Services\ReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * endpointهای رزرو. منطق اصلی در ReservationService است؛
 * این Controller فقط ورودی را بررسی می‌کند، سرویس را صدا می‌زند و جواب را شکل می‌دهد.
 */
class ReservationController extends Controller
{
    public function __construct(private ReservationService $reservations)
    {
    }

    /**
     * POST /api/v1/reservations
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_id' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.sku' => ['required', 'string', 'max:64'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        // کلید یکتا از هدر می‌آید، نه از بدنه
        $key = Validator::make(
            ['idempotency_key' => $request->header('Idempotency-Key')],
            ['idempotency_key' => ['required', 'string', 'max:100']]
        )->validate()['idempotency_key'];

        $items = array_map(
            fn ($item) => ['sku' => $item['sku'], 'quantity' => (int) $item['quantity']],
            $validated['items']
        );

        $reservation = $this->reservations->reserve(
            $request->attributes->get('api_client'),
            $validated['order_id'],
            $items,
            $key
        );

        // رزرو تازه → 201؛ تکرار همان درخواست → 200 با همان رزرو
        $status = $reservation->wasRecentlyCreated ? 201 : 200;

        return $this->respond($reservation, $status);
    }

    /**
     * GET /api/v1/reservations/{id}
     */
    public function show(Request $request, int $id)
    {
        return $this->respond($this->findOwn($request, $id));
    }

    /**
     * POST /api/v1/reservations/{id}/finalize
     */
    public function finalize(Request $request, int $id)
    {
        return $this->respond($this->reservations->finalize($this->findOwn($request, $id)));
    }

    /**
     * POST /api/v1/reservations/{id}/release
     */
    public function release(Request $request, int $id)
    {
        return $this->respond($this->reservations->release($this->findOwn($request, $id)));
    }

    // هر فروشگاه فقط رزروهای خودش را پیدا می‌کند؛ رزرو دیگران برایش «وجود ندارد» (404)
    private function findOwn(Request $request, int $id): StockReservation
    {
        return StockReservation::where('api_client_id', $request->attributes->get('api_client')->id)
            ->findOrFail($id);
    }

    private function respond(StockReservation $reservation, int $status = 200)
    {
        $reservation->loadMissing(['items.product', 'issueDocument']);

        return response()->json([
            'success' => true,
            'data' => new ReservationResource($reservation),
        ], $status);
    }
}