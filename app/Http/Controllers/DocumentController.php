<?php

namespace App\Http\Controllers;

use App\Exceptions\StockOperationException;
use App\Http\Requests\DocumentRequest;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\TransactionType;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    // زبانه‌های فهرست اسناد: کلید در آدرس ← [عنوان، وضعیت در دیتابیس]
    private const TABS = [
        'pending' => ['در انتظار تأیید', 'pending_approval'],
        'approved' => ['تأییدشده', 'approved'],
        'rejected' => ['ردشده', 'rejected'],
        'all' => ['همه', null],
    ];

    public function __construct(private StockService $stock)
    {
    }

    // فهرست اسناد ورود و خروج
    public function index(Request $request)
    {
        $user = $request->user();
        $isManager = $user->role->name === 'warehouse_manager';

        // مدیر انبار به‌طور پیش‌فرض «در انتظار تأیید» را می‌بیند (کار او بررسی است)، اپراتور «همه»
        $default = $isManager ? 'pending' : 'all';
        $tab = array_key_exists($request->query('tab'), self::TABS) ? $request->query('tab') : $default;
        $search = trim((string) $request->query('search', ''));

        $base = $this->visibleTo($request)
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('document_number', 'like', "%{$search}%")
                ->orWhere('counterparty', 'like', "%{$search}%")));

        $counts = [];
        foreach (self::TABS as $key => [, $status]) {
            $counts[$key] = (clone $base)->when($status, fn ($q) => $q->where('status', $status))->count();
        }

        $documents = (clone $base)
            ->when(self::TABS[$tab][1], fn ($q, $status) => $q->where('status', $status))
            ->with(['type', 'creator'])
            ->withCount('items')
            ->withSum('items', 'quantity')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $tabs = array_map(fn ($t) => $t[0], self::TABS);

        return view('documents.index', compact('documents', 'counts', 'tabs', 'tab', 'search', 'isManager'));
    }

    // فرم ثبت ورود یا خروج کالا
    // ?type=purchase_receipt ← فرم ورود    ?direction=out ← فرم خروج    &product=SKU ← آن کالا از اول در فهرست باشد
    public function create(Request $request)
    {
        $isIssue = $request->query('direction') === 'out'
            || in_array($request->query('type'), DocumentRequest::ISSUE_TYPES, true);

        $types = TransactionType::whereIn('code', $isIssue ? DocumentRequest::ISSUE_TYPES : DocumentRequest::RECEIPT_TYPES)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        $selectedType = old('type', $types->firstWhere('code', $request->query('type'))?->code ?? $types->first()?->code);

        // همه کالاها برای جستجوی سریع در خود صفحه (بدون رفت‌وبرگشت به سرور)
        $products = Product::with(['unit:id,name', 'images' => fn ($q) => $q->limit(1)])
            // فرم ورود فقط کالاهای فعال؛ فرم خروج همه (برای ضایعات، مصرف داخلی و انتقالِ کالای غیرفعال)
            ->when(! $isIssue, fn ($q) => $q->where('is_active', true))
            ->orderBy('sku')
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'brand' => $p->brand,
                'unit' => $p->unit->name,
                'image' => $p->images->first()?->url,
                'physical' => $p->physical_stock,
                'reserved' => $p->reserved_stock,
                'available' => $p->available_stock,
                'min' => $p->min_stock,
                'active' => $p->is_active,
            ]);

        // ردیف‌های اولیه: بعد از خطای اعتبارسنجی همان ردیف‌های قبلی، یا کالایی که در آدرس آمده
        $lines = old('items');
        if ($lines === null) {
            $lines = [];
            $sku = $request->query('product');
            $preset = filled($sku)
                ? Product::where('sku', $sku)->when(! $isIssue, fn ($q) => $q->where('is_active', true))->first()
                : null;
            if ($preset) {
                                // &qty= ← تعداد پیشنهادی (مثلاً از گزارش پیش‌بینی اتمام موجودی)
                $lines[] = ['product_id' => $preset->id, 'quantity' => $request->integer('qty') > 0 ? (string) $request->integer('qty') : ''];
            }
        }

        // پیشنهاد کالاهای کم‌موجودی در فرم ورود
        $lowStock = $isIssue ? collect() : $products
            ->filter(fn ($p) => $p['active'] && $p['available'] <= $p['min'])
            ->sortBy('available')
            ->take(5)
            ->values();

        $isManager = $request->user()->role->name === 'warehouse_manager';

        return view('documents.create', compact('isIssue', 'types', 'selectedType', 'products', 'lines', 'lowStock', 'isManager'));
    }

    // ذخیره سند. سند مدیر انبار همان لحظه تأیید می‌شود؛ تأیید سند اپراتور تابع تنظیم نوع سند است
    public function store(DocumentRequest $request)
    {
        $user = $request->user();
        $isManager = $user->role->name === 'warehouse_manager';

        try {
            $document = $this->stock->createDocument(
                $request->validated('type'),
                $request->documentItems(),
                $user,
                $request->validated('notes'),
                'manual',
                $request->validated('counterparty'),
                approveNow: $isManager,
            );
        } catch (StockOperationException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $message = $document->status === 'approved'
            ? __('سند :number ثبت و تأیید شد؛ موجودی همین حالا به‌روز شد.', ['number' => $document->document_number])
            : __('سند :number ثبت شد و پس از تأیید مدیر انبار روی موجودی اعمال می‌شود.', ['number' => $document->document_number]);

        if ($document->status === 'pending_approval' && $document->type->direction === 'out') {
            $message .= ' '.__('تا تأیید سند، کالا را تحویل ندهید.');
        }

        return redirect()->route('documents.index', ['tab' => 'all'])
            ->with('success', $message)
            ->with('highlight', $document->id);
    }

    // جزئیات یک سند
    public function show(Request $request, InventoryTransaction $document)
    {
        // اپراتور فقط اسناد خودش را می‌بیند
        abort_unless($this->canSee($request, $document), 403);

        $document->load(['type', 'creator', 'approver', 'items.product.images', 'items.product.unit']);

        // موجودی بعد از اعمال سند (از جدول گردش) برای اسناد تأییدشده
        $after = $document->status === 'approved'
            ? StockMovement::where('inventory_transaction_id', $document->id)->pluck('on_hand_after', 'product_id')
            : collect();

        $isManager = $request->user()->role->name === 'warehouse_manager';

        return view('documents.show', compact('document', 'after', 'isManager'));
    }

    // تأیید سند توسط مدیر انبار؛ موجودی همین لحظه تغییر می‌کند
    public function approve(Request $request, InventoryTransaction $document)
    {
        try {
            $this->stock->approve($document, $request->user());
        } catch (StockOperationException $e) {
            // مثلاً موجودی بین ثبت و تأیید کم شده باشد
            return back()->with('error', __('سند :number تأیید نشد: :reason', ['number' => $document->document_number, 'reason' => $e->getMessage()]));
        }

        return back()->with('success', __('سند :number تأیید شد و موجودی به‌روز شد.', ['number' => $document->document_number]));
    }

    // رد سند با ذکر علت؛ موجودی تغییر نمی‌کند
    public function reject(Request $request, InventoryTransaction $document)
    {
        $data = $request->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => __('علت رد سند را بنویسید.')]
        );

        try {
            $this->stock->reject($document, $request->user(), $data['reason']);
        } catch (StockOperationException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', __('سند :number رد شد.', ['number' => $document->document_number]));
    }

    // اسنادی که این کاربر اجازه دیدنشان را دارد
    private function visibleTo(Request $request): Builder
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
}