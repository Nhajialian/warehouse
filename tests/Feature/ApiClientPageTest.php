<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\ApiLog;
use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiClientPageTest extends TestCase
{
    use RefreshDatabase;

    // سیدر پیش‌فرض (با کالاهای نمونه): این کلاس به ترتیب حروف اول اجرا می‌شود و
    // داده‌های seed شده برای کلاس‌های بعدی هم باقی می‌ماند
    protected bool $seed = true;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    private function admin(): User
    {
        return $this->userWithRole('system_admin');
    }

    private function store(): ApiClient
    {
        return ApiClient::where('name', 'online-store')->firstOrFail();
    }

    public function test_only_system_admin_can_open_pages(): void
    {
        $this->actingAs($this->admin())->get(route('api-clients.index'))->assertOk()->assertSee('online-store');
        $this->get(route('api-logs.index'))->assertOk();

        foreach (['warehouse_manager', 'warehouse_operator'] as $role) {
            $this->actingAs($this->userWithRole($role))->get(route('api-clients.index'))->assertForbidden();
            $this->actingAs($this->userWithRole($role))->get(route('api-logs.index'))->assertForbidden();
            $this->actingAs($this->userWithRole($role))->post(route('api-clients.token', $this->store()))->assertForbidden();
        }
    }

    public function test_new_client_gets_a_token_that_works_once_shown(): void
    {
        $this->actingAs($this->admin())->post(route('api-clients.store'), [
            'name' => 'Second-Store ', 'is_active' => '1',
        ])->assertRedirect(route('api-clients.index'))->assertSessionHas('new_token');

        $token = session('new_token')['token'];
        $client = ApiClient::where('name', 'second-store')->firstOrFail();   // کوچک و بدون فاصله

        // فقط هش ذخیره شده، نه خود توکن
        $this->assertSame(hash('sha256', $token), $client->token_hash);
        $this->assertNotSame($token, $client->token_hash);

        // توکن در صفحه بعدی یک بار نمایش داده می‌شود و بعد دیگر نه
        $this->get(route('api-clients.index'))->assertSee($token);
        $this->get(route('api-clients.index'))->assertDontSee($token);

        // و با آن می‌شود به API وصل شد
        $this->withToken($token)->getJson('/api/v1/categories')->assertOk();
    }

    public function test_regenerated_token_replaces_the_old_one(): void
    {
        $client = $this->store();
        $oldHash = $client->token_hash;

        $this->actingAs($this->admin())->post(route('api-clients.token', $client))->assertSessionHas('new_token');
        $token = session('new_token')['token'];

        $this->assertNotSame($oldHash, $client->fresh()->token_hash);
        $this->withToken($token)->getJson('/api/v1/categories')->assertOk();
        $this->withToken('wrong-token')->getJson('/api/v1/categories')->assertUnauthorized();
    }

    public function test_name_validation(): void
    {
        $before = ApiClient::count();

        $this->actingAs($this->admin())->post(route('api-clients.store'), ['name' => 'فروشگاه من'])->assertSessionHasErrors('name');
        $this->post(route('api-clients.store'), ['name' => 'online-store'])->assertSessionHasErrors('name');
        $this->assertSame($before, ApiClient::count());
    }

    public function test_webhook_is_saved_encrypted_and_kept_when_left_blank(): void
    {
        $client = $this->store();
        $this->actingAs($this->admin());

        // آدرس بدون توکن قبول نمی‌شود
        $this->put(route('api-clients.update', $client), [
            'name' => 'online-store', 'webhook_url' => 'https://shop.example.ir/api/events', 'is_active' => '1',
        ])->assertSessionHasErrors('webhook_token');

        $this->put(route('api-clients.update', $client), [
            'name' => 'online-store', 'webhook_url' => 'https://shop.example.ir/api/events', 'webhook_token' => 'shop-secret', 'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertSame('https://shop.example.ir/api/events', $client->webhook_url);
        $this->assertSame('shop-secret', $client->webhook_token);
        $this->assertNotSame('shop-secret', $client->getRawOriginal('webhook_token'));   // رمزنگاری‌شده در دیتابیس

        // توکن در صفحه ویرایش نمایش داده نمی‌شود
        $this->get(route('api-clients.edit', $client))->assertOk()->assertDontSee('shop-secret');

        // توکن خالی = همان توکن قبلی
        $this->put(route('api-clients.update', $client), [
            'name' => 'online-store', 'webhook_url' => 'https://shop.example.ir/api/v2/events', 'webhook_token' => '', 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('shop-secret', $client->fresh()->webhook_token);
    }

    public function test_clearing_webhook_stops_pending_events(): void
    {
        $client = $this->store();
        $client->update(['webhook_url' => 'https://shop.example.ir/api/events', 'webhook_token' => 'x']);
        SyncEvent::create(['api_client_id' => $client->id, 'event_type' => 'stock_changed', 'payload' => ['sku' => 'A'], 'status' => 'pending']);

        $this->actingAs($this->admin())->put(route('api-clients.update', $client), [
            'name' => 'online-store', 'clear_webhook' => '1', 'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $client->refresh();
        $this->assertNull($client->webhook_url);
        $this->assertNull($client->webhook_token);
        $this->assertSame(0, $client->syncEvents()->where('status', 'pending')->count());
    }

    public function test_toggle_blocks_api_access(): void
    {
        $client = $this->store();
        $this->actingAs($this->admin())->post(route('api-clients.token', $client));
        $token = session('new_token')['token'];

        $this->patch(route('api-clients.toggle', $client))->assertSessionHas('success');
        $this->assertFalse($client->fresh()->is_active);
        $this->withToken($token)->getJson('/api/v1/categories')->assertForbidden();

        $this->patch(route('api-clients.toggle', $client));
        $this->withToken($token)->getJson('/api/v1/categories')->assertOk();
    }

    public function test_failed_events_can_be_retried(): void
    {
        $client = $this->store();
        $client->update(['webhook_url' => 'https://shop.example.ir/api/events', 'webhook_token' => 'x']);
        $event = SyncEvent::create([
            'api_client_id' => $client->id, 'event_type' => 'stock_changed', 'payload' => ['sku' => 'A'],
            'status' => 'failed', 'attempts' => 5, 'last_error' => 'HTTP 500',
        ]);

        $this->actingAs($this->admin())->get(route('api-clients.index'))->assertSee('HTTP 500');
        $this->post(route('api-clients.retry', $client))->assertSessionHas('success');

        $event->refresh();
        $this->assertSame('pending', $event->status);
        $this->assertSame(0, $event->attempts);
    }

    public function test_retry_sends_current_data_not_the_old_snapshot(): void
    {
        $client = $this->store();
        $client->update(['webhook_url' => 'https://shop.example.ir/api/events', 'webhook_token' => 'x']);
        $product = \App\Models\Product::where('sku', 'DRK-001')->firstOrFail();
        $event = SyncEvent::create([
            'api_client_id' => $client->id, 'event_type' => 'stock_changed', 'product_id' => $product->id,
            'payload' => ['sku' => 'DRK-001', 'available_stock' => 999], 'status' => 'failed', 'attempts' => 5,
        ]);

        $this->actingAs($this->admin())->post(route('api-clients.retry', $client))->assertSessionHas('success');

        $this->assertSame($product->available_stock, $event->fresh()->payload['available_stock']);
    }

    public function test_api_log_page_filters(): void
    {
        $client = $this->store();
        ApiLog::create(['api_client_id' => $client->id, 'direction' => 'inbound', 'method' => 'GET', 'endpoint' => '/api/v1/products', 'status_code' => 200, 'duration_ms' => 12]);
        ApiLog::create(['api_client_id' => $client->id, 'direction' => 'inbound', 'method' => 'POST', 'endpoint' => '/api/v1/reservations', 'status_code' => 409, 'error_code' => 'insufficient_stock']);
        ApiLog::create(['api_client_id' => $client->id, 'direction' => 'outbound', 'method' => 'POST', 'endpoint' => 'https://shop.example.ir/hooks/stock', 'status_code' => null, 'error_code' => 'webhook_unreachable']);

        $this->actingAs($this->admin());

        $this->get(route('api-logs.index'))->assertOk()
            ->assertSee('/api/v1/products')->assertSee('insufficient_stock')
            ->assertSee('/hooks/stock')->assertDontSee('shop.example.ir');   // آدرس کامل سایت مقابل نشان داده نمی‌شود

        $this->get(route('api-logs.index', ['result' => 'error']))
            ->assertSee('insufficient_stock')->assertDontSee('/api/v1/products');

        $this->get(route('api-logs.index', ['direction' => 'outbound']))
            ->assertSee('/hooks/stock')->assertDontSee('/api/v1/reservations');

        $this->get(route('api-logs.index', ['search' => 'reserv']))
            ->assertSee('/api/v1/reservations')->assertDontSee('/api/v1/products');
    }
}