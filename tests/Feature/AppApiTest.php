<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserToken;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * API اپ: ورود با ایمیل و رمز، توکن شخصی، ثبت و تأیید سند.
 */
class AppApiTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role, array $attributes = []): User
    {
        return User::factory()->withRole($role)->create($attributes);   // رمز پیش‌فرض کارخانه: password
    }

    private function product(int $physical = 10, bool $active = true): Product
    {
        $category = Category::firstOrCreate(['name' => 'دسته آزمایشی'], ['is_active' => true]);
        $product = Product::create([
            'sku' => 'APP-'.fake()->unique()->numberBetween(100, 999), 'name' => 'کالای آزمایشی', 'price' => 100000,
            'category_id' => $category->id, 'unit_id' => Unit::first()->id, 'min_stock' => 2, 'is_active' => $active,
        ]);
        $product->forceFill(['physical_stock' => $physical, 'is_active' => $active])->saveQuietly();

        return $product;
    }

    private function tokenFor(User $user): string
    {
        return UserToken::issue($user, 'test')[0];
    }

    private function document(User $user, Product $product, string $type = 'purchase_receipt', int $quantity = 5): array
    {
        return [$this->withToken($this->tokenFor($user))->postJson('/api/v1/app/documents', [
            'type' => $type,
            'items' => [['sku' => $product->sku, 'quantity' => $quantity]],
        ])];
    }

    // ---------- ورود ----------

    public function test_login_returns_token_and_stores_only_its_hash(): void
    {
        $user = $this->userWithRole('warehouse_operator');

        $response = $this->postJson('/api/v1/app/auth/login', ['email' => $user->email, 'password' => 'password', 'device_name' => 'گوشی'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'warehouse_operator')
            ->assertJsonPath('data.token_type', 'Bearer');

        $plain = $response->json('data.token');
        $this->assertDatabaseHas('user_tokens', ['user_id' => $user->id, 'token_hash' => hash('sha256', $plain)]);
        $this->assertDatabaseMissing('user_tokens', ['token_hash' => $plain]);
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $user = $this->userWithRole('warehouse_operator');

        $this->postJson('/api/v1/app/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'invalid_credentials');
        $this->assertDatabaseCount('user_tokens', 0);
    }

    public function test_inactive_and_system_accounts_cannot_login(): void
    {
        $inactive = $this->userWithRole('warehouse_operator', ['is_active' => false]);
        $this->postJson('/api/v1/app/auth/login', ['email' => $inactive->email, 'password' => 'password'])
            ->assertStatus(401)->assertJsonPath('error.code', 'invalid_credentials');

        $system = User::where('email', User::SYSTEM_EMAIL)->first();
        if ($system) {
            $system->forceFill(['password' => bcrypt('password'), 'is_active' => true])->save();
            $this->postJson('/api/v1/app/auth/login', ['email' => $system->email, 'password' => 'password'])
                ->assertStatus(401);
        }
    }

    public function test_login_validates_input_and_is_rate_limited(): void
    {
        $this->postJson('/api/v1/app/auth/login', ['email' => 'not-an-email'])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_error');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/app/auth/login', ['email' => 'a@b.com', 'password' => 'x']);
        }
        $this->postJson('/api/v1/app/auth/login', ['email' => 'a@b.com', 'password' => 'x'])
            ->assertStatus(429)->assertJsonPath('error.code', 'too_many_requests');
    }

    // ---------- توکن ----------

    public function test_me_requires_a_valid_token(): void
    {
        $this->getJson('/api/v1/app/auth/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
        $this->withToken('garbage')->getJson('/api/v1/app/auth/me')->assertStatus(401);

        $user = $this->userWithRole('warehouse_manager');
        $this->withToken($this->tokenFor($user))->getJson('/api/v1/app/auth/me')
            ->assertOk()->assertJsonPath('data.email', $user->email)->assertJsonPath('data.role', 'warehouse_manager');
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = $this->userWithRole('warehouse_operator');
        $plain = $this->tokenFor($user);
        UserToken::where('user_id', $user->id)->update(['expires_at' => now()->subMinute()]);

        $this->withToken($plain)->getJson('/api/v1/app/auth/me')->assertStatus(401);
    }

    public function test_token_of_deactivated_user_stops_working(): void
    {
        $user = $this->userWithRole('warehouse_operator');
        $plain = $this->tokenFor($user);
        $user->update(['is_active' => false]);

        $this->withToken($plain)->getJson('/api/v1/app/auth/me')
            ->assertStatus(403)->assertJsonPath('error.code', 'user_inactive');
    }

    public function test_logout_revokes_only_current_token(): void
    {
        $user = $this->userWithRole('warehouse_operator');
        $first = $this->tokenFor($user);
        $second = $this->tokenFor($user);

        $this->withToken($first)->postJson('/api/v1/app/auth/logout')->assertOk();

        $this->withToken($first)->getJson('/api/v1/app/auth/me')->assertStatus(401);
        $this->withToken($second)->getJson('/api/v1/app/auth/me')->assertOk();
    }

    public function test_each_user_keeps_at_most_five_tokens(): void
    {
        $user = $this->userWithRole('warehouse_operator');

        for ($i = 0; $i < UserToken::MAX_PER_USER + 2; $i++) {
            UserToken::issue($user, "device-$i");
        }

        $this->assertSame(UserToken::MAX_PER_USER, UserToken::where('user_id', $user->id)->count());
    }

    // ---------- دسترسی نقش‌ها ----------

    public function test_system_admin_cannot_use_warehouse_endpoints(): void
    {
        $admin = $this->userWithRole('system_admin');

        $this->withToken($this->tokenFor($admin))->getJson('/api/v1/app/products')
            ->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    }

    public function test_operator_cannot_approve_or_reject(): void
    {
        $operator = $this->userWithRole('warehouse_operator');
        $document = app(\App\Services\StockService::class)->createDocument('purchase_receipt', [['product_id' => $this->product()->id, 'quantity' => 3]], $operator);

        $this->withToken($this->tokenFor($operator))->postJson("/api/v1/app/documents/{$document->id}/approve")->assertStatus(403);
        $this->withToken($this->tokenFor($operator))->postJson("/api/v1/app/documents/{$document->id}/reject", ['reason' => 'x'])->assertStatus(403);
    }

    // ---------- کالا و نوع سند ----------

    public function test_products_list_with_stock_and_search(): void
    {
        $product = $this->product(7);
        $operator = $this->userWithRole('warehouse_operator');

        $this->withToken($this->tokenFor($operator))->getJson('/api/v1/app/products?search='.$product->sku)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', $product->sku)
            ->assertJsonPath('data.0.physical_stock', 7)
            ->assertJsonPath('data.0.available_stock', 7);
    }

    public function test_document_types_are_listed(): void
    {
        $operator = $this->userWithRole('warehouse_operator');

        $codes = collect($this->withToken($this->tokenFor($operator))->getJson('/api/v1/app/document-types')->assertOk()->json('data'))->pluck('code')->all();

        $this->assertEqualsCanonicalizing(['purchase_receipt', 'offline_sale', 'internal_use', 'damage', 'transfer_out'], $codes);
    }

    // ---------- ثبت سند ----------

    public function test_operator_document_waits_for_approval_and_does_not_change_stock(): void
    {
        $product = $this->product(10);
        $operator = $this->userWithRole('warehouse_operator');

        [$response] = $this->document($operator, $product, 'purchase_receipt', 5);

        $response->assertStatus(201)
            ->assertJsonPath('data.status', 'pending_approval')
            ->assertJsonPath('data.items.0.sku', $product->sku);
        $this->assertSame(10, $product->fresh()->physical_stock);
    }

    public function test_manager_document_is_approved_immediately(): void
    {
        $product = $this->product(10);
        $manager = $this->userWithRole('warehouse_manager');

        [$response] = $this->document($manager, $product, 'purchase_receipt', 5);

        $response->assertStatus(201)->assertJsonPath('data.status', 'approved');
        $this->assertSame(15, $product->fresh()->physical_stock);
    }

    public function test_unknown_sku_and_too_large_issue_are_rejected(): void
    {
        $product = $this->product(3);
        $manager = $this->userWithRole('warehouse_manager');
        $token = $this->tokenFor($manager);

        $this->withToken($token)->postJson('/api/v1/app/documents', ['type' => 'damage', 'items' => [['sku' => 'NOPE', 'quantity' => 1]]])
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_error');

        $this->withToken($token)->postJson('/api/v1/app/documents', ['type' => 'damage', 'items' => [['sku' => $product->sku, 'quantity' => 4]]])
            ->assertStatus(422);
        $this->assertSame(3, $product->fresh()->physical_stock);
    }

    public function test_receipt_for_inactive_product_is_rejected(): void
    {
        $product = $this->product(5, active: false);
        $manager = $this->userWithRole('warehouse_manager');

        [$response] = $this->document($manager, $product, 'purchase_receipt', 2);

        $response->assertStatus(422);
        $this->assertSame(5, $product->fresh()->physical_stock);
    }

    // ---------- تأیید و رد ----------

    public function test_manager_approves_operator_document_once(): void
    {
        $product = $this->product(10);
        $operator = $this->userWithRole('warehouse_operator');
        $manager = $this->userWithRole('warehouse_manager');
        [$created] = $this->document($operator, $product, 'purchase_receipt', 5);
        $id = $created->json('data.id');
        $token = $this->tokenFor($manager);

        $this->withToken($token)->postJson("/api/v1/app/documents/$id/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.approved_by', $manager->name);
        $this->assertSame(15, $product->fresh()->physical_stock);

        $this->withToken($token)->postJson("/api/v1/app/documents/$id/approve")
            ->assertStatus(409)->assertJsonPath('error.code', 'invalid_status');
        $this->assertSame(15, $product->fresh()->physical_stock);
    }

    public function test_manager_rejects_with_reason_and_stock_is_unchanged(): void
    {
        $product = $this->product(10);
        $operator = $this->userWithRole('warehouse_operator');
        $manager = $this->userWithRole('warehouse_manager');
        [$created] = $this->document($operator, $product, 'purchase_receipt', 5);
        $id = $created->json('data.id');
        $token = $this->tokenFor($manager);

        $this->withToken($token)->postJson("/api/v1/app/documents/$id/reject")
            ->assertStatus(422)->assertJsonPath('error.code', 'validation_error');

        $this->withToken($token)->postJson("/api/v1/app/documents/$id/reject", ['reason' => 'تعداد اشتباه است'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertSame(10, $product->fresh()->physical_stock);
        $this->assertStringContainsString('تعداد اشتباه است', InventoryTransaction::find($id)->notes);
    }

    public function test_approve_of_missing_document_is_404(): void
    {
        $manager = $this->userWithRole('warehouse_manager');

        $this->withToken($this->tokenFor($manager))->postJson('/api/v1/app/documents/999999/approve')
            ->assertStatus(404)->assertJsonPath('error.code', 'not_found');
    }

    // ---------- فهرست و مشاهده ----------

    public function test_operator_sees_only_own_documents_but_manager_sees_all(): void
    {
        $product = $this->product(10);
        $operatorA = $this->userWithRole('warehouse_operator');
        $operatorB = $this->userWithRole('warehouse_operator');
        $manager = $this->userWithRole('warehouse_manager');
        [$a] = $this->document($operatorA, $product);
        [$b] = $this->document($operatorB, $product);

        $this->withToken($this->tokenFor($operatorA))->getJson('/api/v1/app/documents')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $a->json('data.id'));

        // مدیر انبار همه اسناد را می‌بیند. تعداد دقیق را نمی‌شماریم، چون داده اولیه سامانه ممکن است سند نمونه داشته باشد؛
        // فقط بررسی می‌کنیم هر دو سند اپراتورها در فهرست او هستند.
        $ids = collect($this->withToken($this->tokenFor($manager))->getJson('/api/v1/app/documents')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($a->json('data.id')) && $ids->contains($b->json('data.id')));

        $this->withToken($this->tokenFor($operatorA))->getJson('/api/v1/app/documents/'.$b->json('data.id'))
            ->assertStatus(403)->assertJsonPath('error.code', 'forbidden');
    }

    public function test_documents_can_be_filtered_by_status(): void
    {
        $product = $this->product(10);
        $operator = $this->userWithRole('warehouse_operator');
        $manager = $this->userWithRole('warehouse_manager');
        [$pending] = $this->document($operator, $product);
        $this->document($manager, $product);   // این یکی همان لحظه تأیید می‌شود

        $this->withToken($this->tokenFor($manager))->getJson('/api/v1/app/documents?status=pending_approval')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->json('data.id'));

        $this->withToken($this->tokenFor($manager))->getJson('/api/v1/app/documents?status=invalid')
            ->assertStatus(422);
    }

    // ---------- افزوده‌های نسخه دوم ----------

    public function test_products_include_price_discount_and_final_price(): void
    {
        $product = $this->product();
        $product->update(['discount_percent' => 10]);

        $row = collect($this->withToken($this->tokenFor($this->userWithRole('warehouse_operator')))
            ->getJson('/api/v1/app/products?search='.$product->sku)->assertOk()->json('data'))->firstWhere('sku', $product->sku);

        $this->assertSame(100000, $row['price']);
        $this->assertSame(10, $row['discount_percent']);
        $this->assertSame(90000, $row['final_price']);
    }

    public function test_categories_list_for_operator(): void
    {
        $this->product();

        $this->withToken($this->tokenFor($this->userWithRole('warehouse_operator')))
            ->getJson('/api/v1/app/categories')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'is_active', 'products_count']]]);
    }

    public function test_movements_list_and_filter_by_product(): void
    {
        $manager = $this->userWithRole('warehouse_manager');
        $product = $this->product(0);
        $this->document($manager, $product, 'purchase_receipt', 7)[0]->assertCreated();

        $res = $this->withToken($this->tokenFor($manager))
            ->getJson('/api/v1/app/movements?product='.$product->sku)->assertOk();

        $this->assertSame('receipt', $res->json('data.0.kind'));
        $this->assertSame(7, $res->json('data.0.physical_change'));
        $this->assertSame(7, $res->json('data.0.physical_after'));
    }

    public function test_movements_reject_bad_kind(): void
    {
        $this->withToken($this->tokenFor($this->userWithRole('warehouse_manager')))
            ->getJson('/api/v1/app/movements?kind=nonsense')->assertStatus(422);
    }

    public function test_documents_date_filter(): void
    {
        $manager = $this->userWithRole('warehouse_manager');
        $this->document($manager, $this->product(0))[0]->assertCreated();
        $token = $this->tokenFor($manager);

        $today = now()->format('Y-m-d');
        $this->assertGreaterThan(0, $this->withToken($token)->getJson("/api/v1/app/documents?from={$today}&to={$today}")->assertOk()->json('meta.total'));
        $this->assertSame(0, $this->withToken($token)->getJson('/api/v1/app/documents?from=2000-01-01&to=2000-01-02')->assertOk()->json('meta.total'));
        $this->withToken($token)->getJson('/api/v1/app/documents?from=2026-12-05&to=2026-12-01')->assertStatus(422);
    }

    public function test_change_password_keeps_current_token_and_revokes_others(): void
    {
        $user = $this->userWithRole('warehouse_operator');
        $current = $this->tokenFor($user);
        $other = $this->tokenFor($user);

        $this->withToken($current)->postJson('/api/v1/app/auth/change-password', [
            'current_password' => 'password', 'password' => 'new-pass-1234', 'password_confirmation' => 'new-pass-1234',
        ])->assertOk();

        $this->withToken($current)->getJson('/api/v1/app/auth/me')->assertOk();
        $this->withToken($other)->getJson('/api/v1/app/auth/me')->assertStatus(401);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-pass-1234', $user->fresh()->password));
    }

    public function test_change_password_rejects_wrong_current_password(): void
    {
        $user = $this->userWithRole('warehouse_operator');

        $this->withToken($this->tokenFor($user))->postJson('/api/v1/app/auth/change-password', [
            'current_password' => 'wrong', 'password' => 'new-pass-1234', 'password_confirmation' => 'new-pass-1234',
        ])->assertStatus(422)->assertJsonPath('error.code', 'validation_error')->assertJsonStructure(['error' => ['details' => ['current_password']]]);
    }
}
