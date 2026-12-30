<?php

namespace App\Services;

use App\Exceptions\StockOperationException;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\TransactionType;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * تنها جایی که موجودی کالا تغییر می‌کند.
 * هر تغییر موجودی: داخل تراکنش دیتابیس + قفل ردیف کالا + ثبت در stock_movements.
 */
class StockService
{
    // برای کالای غیرفعال فقط این دو نوع بسته‌اند (ورود تازه و فروش).
    // ضایعات، مصرف داخلی، انتقال و اصلاح موجودی باز می‌مانند تا موجودی باقی‌مانده قفسه درست بماند.
    public const BLOCKED_FOR_INACTIVE = ['purchase_receipt', 'offline_sale'];

    /**
     * ساخت سند ورود یا خروج.
     * $items نمونه: [['product_id' => 1, 'quantity' => 10, 'unit_price' => 150000], ...]
     * اگر نوع سند تأیید لازم نداشته باشد، یا $approveNow درست باشد (سند خود مدیر انبار)،
     * همان لحظه و در همان تراکنش تأیید و روی موجودی اعمال می‌شود.
     */
    public function createDocument(
        string $typeCode,
        array $items,
        User $user,
        ?string $notes = null,
        string $source = 'manual',
        ?string $counterparty = null,
        bool $approveNow = false
    ): InventoryTransaction {
        return DB::transaction(function () use ($typeCode, $items, $user, $notes, $source, $counterparty, $approveNow) {
            // تا پایان ثبت سند، تنظیم تأیید همان نوع ثابت می‌ماند.
            $type = TransactionType::where('code', $typeCode)->where('is_active', true)
                ->sharedLock()->first();

            if (! $type) {
                throw new StockOperationException('invalid_type', 'نوع عملیات نامعتبر است.');
            }

            $this->validateItems($items);

            if (in_array($typeCode, self::BLOCKED_FOR_INACTIVE, true)) {
                $this->ensureProductsActive(array_column($items, 'product_id'));
            }

            $document = InventoryTransaction::create([
                'document_number' => (string) Str::uuid(),   // شمارهٔ موقت تا مشخص شدن شناسهٔ سند
                'document_date' => now()->toDateString(),
                'transaction_type_id' => $type->id,
                'status' => 'pending_approval',
                'source' => $source,
                'counterparty' => $counterparty,
                'created_by' => $user->id,
                'notes' => $notes,
            ]);

            // شماره سند خوانا و یکتا بر اساس id، مثل WH-000012
            $document->update(['document_number' => sprintf('WH-%06d', $document->id)]);

            foreach ($items as $item) {
                $document->items()->create([
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'] ?? null,
                ]);
            }

            // تأیید خودکار: نوع سند تأیید نمی‌خواهد، یا ثبت‌کننده خودش تأییدکننده است (مدیر انبار).
            // اگر تأیید خطا بدهد (مثلاً موجودی کافی نباشد)، کل تراکنش برمی‌گردد و سندی هم ساخته نمی‌شود.
            if (! $type->requires_approval || $approveNow) {
                return $this->applyApproval($document, $user, InventoryTransaction::APPROVAL_AUTOMATIC);
            }

            return $document->load(['items', 'type']);
        }, 3);
    }

    /**
     * تأیید سند و اعمال آن روی موجودی.
     */
    public function approve(InventoryTransaction $document, User $approver): InventoryTransaction
    {
        return $this->applyApproval($document, $approver, InventoryTransaction::APPROVAL_MANUAL);
    }

    private function applyApproval(InventoryTransaction $document, User $approver, string $mode): InventoryTransaction
    {
        return DB::transaction(function () use ($document, $approver, $mode) {
            // قفل سند: اگر دو نفر هم‌زمان تأیید بزنند، دومی منتظر می‌ماند و بعد خطای وضعیت می‌گیرد
            $document = InventoryTransaction::with(['items', 'type'])
                ->lockForUpdate()
                ->findOrFail($document->id);

            if ($document->status !== 'pending_approval') {
                throw new StockOperationException('invalid_status', 'فقط سند «در انتظار تأیید» قابل تأیید است.');
            }

            $direction = $document->type->direction;   // in یا out
            $movementType = str_starts_with($document->type->code, 'adjustment_')
                ? 'adjustment'
                : ($direction === 'in' ? 'receipt' : 'issue');

            // قفل ردیف کالاها (به ترتیب id تا دو عملیات هم‌زمان قفل متقابل نشوند)
            $products = Product::whereIn('id', $document->items->pluck('product_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($document->items as $item) {
                $product = $products->get($item->product_id);

                if (! $product) {
                    throw new StockOperationException('product_not_found', 'کالای سند پیدا نشد.');
                }

                // ممکن است کالا بعد از ثبت سند غیرفعال شده باشد (ردیف کالا قفل است)
                if (! $product->is_active && in_array($document->type->code, self::BLOCKED_FOR_INACTIVE, true)) {
                    throw new StockOperationException('inactive_product', "کالای {$product->sku} غیرفعال است؛ ورود کالا و فروش حضوری برایش ثبت نمی‌شود.");
                }

                // خروج فقط از «موجودی قابل فروش»؛ موجودی رزروشده سفارش‌های فروشگاه دست نمی‌خورد
                if ($direction === 'out' && $item->quantity > $product->available_stock) {
                    throw new StockOperationException(
                        'insufficient_stock',
                        "موجودی قابل فروش کالای {$product->sku} کافی نیست (موجود: {$product->available_stock}، درخواستی: {$item->quantity})."
                    );
                }

                $change = $direction === 'in' ? $item->quantity : -$item->quantity;

                $product->physical_stock += $change;

                // هشدار هنگام ذخیره کالا محاسبه می‌شود. گردش همین سند هم باید در پیش‌بینی دیده شود.
                StockMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => $movementType,
                    'on_hand_change' => $change,
                    'reserved_change' => 0,
                    'on_hand_after' => $product->physical_stock,
                    'reserved_after' => $product->reserved_stock,
                    'inventory_transaction_id' => $document->id,
                    'user_id' => $approver->id,
                ]);
                $product->save();
            }

            $document->update([
                'status' => 'approved',
                'approval_mode' => $mode,
                'approved_by' => $approver->id,
                'approved_at' => now(),
            ]);

            return $document->fresh(['items', 'type']);
        }, 3);
    }

    /**
     * رد سند. موجودی تغییر نمی‌کند.
     */
    public function reject(InventoryTransaction $document, User $approver, ?string $reason = null): InventoryTransaction
    {
        return DB::transaction(function () use ($document, $approver, $reason) {
            $document = InventoryTransaction::lockForUpdate()->findOrFail($document->id);

            if ($document->status !== 'pending_approval') {
                throw new StockOperationException('invalid_status', 'فقط سند «در انتظار تأیید» قابل رد است.');
            }

            $document->update([
                'status' => 'rejected',
                'approved_by' => $approver->id,   // کسی که سند را بررسی کرد
                'approved_at' => now(),
                'notes' => trim(($document->notes ?? '')."\nعلت رد: ".($reason ?? '-')),
            ]);

            return $document;
        });
    }

    private function ensureProductsActive(array $productIds): void
    {
        $inactive = Product::whereIn('id', $productIds)->where('is_active', false)->value('sku');

        if ($inactive !== null) {
            throw new StockOperationException('inactive_product', "کالای {$inactive} غیرفعال است؛ ورود کالا و فروش حضوری برایش ثبت نمی‌شود.");
        }
    }

    private function validateItems(array $items): void
    {
        if ($items === []) {
            throw new StockOperationException('empty_items', 'سند باید حداقل یک قلم کالا داشته باشد.');
        }

        $productIds = array_column($items, 'product_id');

        if (count($productIds) !== count(array_unique($productIds))) {
            throw new StockOperationException('duplicate_product', 'هر کالا فقط یک‌بار در سند می‌آید.');
        }

        foreach ($items as $item) {
            if (! is_int($item['quantity'] ?? null) || $item['quantity'] <= 0) {
                throw new StockOperationException('invalid_quantity', 'تعداد هر قلم باید عدد صحیح مثبت باشد.');
            }
        }
    }
}
