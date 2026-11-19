<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * صفحه‌های خطای فارسی (۴۰۳ و ۴۰۴) و حذف مسیرهای آزمایشی.
 */
class ErrorPageTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_unknown_page_shows_persian_404(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('صفحه پیدا نشد');
    }

    public function test_forbidden_page_shows_persian_403(): void
    {
        $operator = User::where('email', 'operator@warehouse.test')->first();

        $this->actingAs($operator)->get(route('users.index'))->assertForbidden()->assertSee('عدم دسترسی');
    }

    public function test_test_routes_are_removed(): void
    {
        $admin = User::where('email', 'admin@warehouse.test')->first();

        $this->actingAs($admin)->get('/admin-test')->assertNotFound();
        $this->actingAs($admin)->get('/manager-test')->assertNotFound();
    }
}
