<?php

namespace App\Http\Controllers\Api\V1\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\AppDocumentRequest;
use App\Http\Requests\DocumentRequest;
use App\Models\InventoryTransaction;
use App\Models\TransactionType;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * اسناد ورود و خروج برای اپ.
 * همه قواعد (نقش‌ها، تأیید مدیر، قفل ردیف، قید موجودی) همان قواعد پنل‌اند چون از همان StockService استفاده می‌شود.
 */
class DocumentController extends Controller
{
    public function __construct(private StockService $stock)
    {
    }

    /** GET /api/v1/app/document-types ← نوع‌هایی که اپ می‌تواند ثبت کند */
    public function types()
    {
        $types = TransactionType::whereIn('code', [...DocumentRequest::RECEIPT_TYPES, ...DocumentRequest::ISSUE_TYPES])
            ->where('is_active', true)->orderBy('id')->get();

        return response()->json(['success' => true, 'data' => $types->map(fn ($t) => [
            'code' => $t->code,
            'name' => $t->name,
            'direction' => $t->direction,
            'requires_approval' => (bool) $t->requires_approval,
        ])->values()]);
    }

    /**
     * GET /api/v1/app/documents?status=pending_approval&type=purchase_receipt&search=&page=1
     * اپراتور فقط اسناد خودش را می‌بیند؛ مدیر انبار همه را.
     */
    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', Rule::in(['pending_approval', 'approved', 'rejected'])],
            'type' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],   // میلادی، مثل 2026-12-01
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $search = trim((string) $request->query('search', ''));

        $page = $this->visibleTo($request)
            ->with(['type', 'creator', 'approver', 'items.product'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('type'), fn ($q, $t) => $q->whereHas('type', fn ($w) => $w->where('code', $t)))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('document_number', 'like', "%{$search}%")
                ->orWhere('counterparty', 'like', "%{$search}%")))
            ->when($request->query('from'), fn ($q, $d) => $q->where('created_at', '>=', $d.' 00:00:00'))
            ->when($request->query('to'), fn ($q, $d) => $q->where('created_at', '<=', $d.' 23:59:59'))
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'success' => true,
            'data' => $page->getCollection()->map(fn ($d) => $this->data($d))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** GET /api/v1/app/documents/{document} */
    public function show(Request $request, InventoryTransaction $document)
    {
        abort_unless($this->canSee($request, $document), 403, 'شما به این سند دسترسی ندارید.');

        return response()->json(['success' => true, 'data' => $this->data($document->load(['type', 'creator', 'approver', 'items.product']))]);
    }

    /**
     * POST /api/v1/app/documents
     * بدنه: { "type": "purchase_receipt", "counterparty": "...", "notes": "...", "items": [{"sku": "DRK-001", "quantity": 5}] }
     * سند مدیر انبار همان لحظه تأیید می‌شود؛ روش تأیید سند اپراتور به تنظیم همان نوع سند بستگی دارد.
     */
    public function store(AppDocumentRequest $request)
    {
        $user = $request->user();

        $document = $this->stock->createDocument(
            $request->validated('type'),
            $request->documentItems(),
            $user,
            $request->validated('notes'),
            'manual',   // سند را یک کاربر واقعی ثبت کرده (source=api فقط برای فروشگاه است)
            $request->validated('counterparty'),
            approveNow: $user->role->name === 'warehouse_manager',
        );

        return response()->json(['success' => true, 'data' => $this->data($document->load(['type', 'creator', 'approver', 'items.product']))], 201);
    }

    /** POST /api/v1/app/documents/{document}/approve ← فقط مدیر انبار */
    public function approve(Request $request, InventoryTransaction $document)
    {
        $document = $this->stock->approve($document, $request->user());

        return response()->json(['success' => true, 'data' => $this->data($document->load(['type', 'creator', 'approver', 'items.product']))]);
    }

    /** POST /api/v1/app/documents/{document}/reject ← فقط مدیر انبار؛ بدنه: { "reason": "..." } */
    public function reject(Request $request, InventoryTransaction $document)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $document = $this->stock->reject($document, $request->user(), $data['reason']);

        return response()->json(['success' => true, 'data' => $this->data($document->load(['type', 'creator', 'approver', 'items.product']))]);
    }

    private function visibleTo(Request $request)
    {
        $user = $request->user();

        return InventoryTransaction::query()
            ->when($user->role->name !== 'warehouse_manager', fn ($q) => $q->where('created_by', $user->id));
    }

    private function canSee(Request $request, InventoryTransaction $document): bool
    {
        $user = $request->user();

        return $user->role->name === 'warehouse_manager' || $document->created_by === $user->id;
    }

    private function data(InventoryTransaction $d): array
    {
        return [
            'id' => $d->id,
            'document_number' => $d->document_number,
            'type' => ['code' => $d->type->code, 'name' => $d->type->name, 'direction' => $d->type->direction],
            'status' => $d->status,
            'counterparty' => $d->counterparty,
            'notes' => $d->notes,
            'created_by' => $d->creator?->name,
            'approved_by' => $d->approver?->name,
            'approval_mode' => $d->approval_mode,
            'created_at' => $d->created_at?->toIso8601String(),
            'approved_at' => $d->approved_at?->toIso8601String(),
            'items' => $d->items->map(fn ($i) => [
                'sku' => $i->product->sku,
                'name' => $i->product->name,
                'quantity' => $i->quantity,
            ])->values(),
        ];
    }
}
