<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = BaseSeeder::class;

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($q) => $q->where('name', $role))->firstOrFail();
    }

    private function admin(): User
    {
        return $this->userWithRole('system_admin');
    }

    private function roleId(string $name): int
    {
        return Role::where('name', $name)->value('id');
    }

    private function newUser(array $data = []): User
    {
        return User::create($data + [
            'name' => 'کاربر آزمایشی', 'email' => 'tester@warehouse.test', 'password' => 'secret-pass-1',
            'role_id' => $this->roleId('warehouse_operator'), 'is_active' => true,
        ]);
    }

    public function test_only_system_admin_can_manage_users(): void
    {
        $this->actingAs($this->admin())->get(route('users.index'))->assertOk()->assertSee('manager@warehouse.test');

        foreach (['warehouse_manager', 'warehouse_operator'] as $role) {
            $user = $this->userWithRole($role);
            $this->actingAs($user)->get(route('users.index'))->assertForbidden();
            $this->actingAs($user)->get(route('users.create'))->assertForbidden();
            $this->actingAs($user)->post(route('users.store'), [])->assertForbidden();
        }
    }

    public function test_search_and_role_filter(): void
    {
        $this->newUser(['name' => 'زهرا رضایی', 'email' => 'zahra@warehouse.test']);

        $this->actingAs($this->admin())->get(route('users.index', ['search' => 'zahra']))
            ->assertOk()->assertSee('زهرا رضایی')->assertDontSee('manager@warehouse.test');

        $this->actingAs($this->admin())->get(route('users.index', ['role' => 'warehouse_manager']))
            ->assertOk()->assertSee('manager@warehouse.test')->assertDontSee('operator@warehouse.test');
    }

    public function test_admin_creates_user_who_can_log_in(): void
    {
        $this->actingAs($this->admin())->post(route('users.store'), [
            'name' => 'علی محمدی', 'email' => ' Ali@Warehouse.TEST ', 'role_id' => $this->roleId('warehouse_operator'),
            'is_active' => '1', 'password' => 'new-pass-123', 'password_confirmation' => 'new-pass-123',
        ])->assertRedirect(route('users.index'))->assertSessionHas('success');

        $user = User::where('email', 'ali@warehouse.test')->firstOrFail();   // ایمیل کوچک و بدون فاصله ذخیره شده
        $this->assertSame('warehouse_operator', $user->role->name);
        $this->assertTrue(Hash::check('new-pass-123', $user->password));      // رمز هش شده، نه متن ساده
         
        $this->post(route('logout'));   // خروج مدیر سیستم، بعد ورود با کاربر جدید
        $this->post('/login', ['email' => 'ali@warehouse.test', 'password' => 'new-pass-123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_create_validation(): void
    {
        $before = User::count();

        $this->actingAs($this->admin())->from(route('users.create'))->post(route('users.store'), [
            'name' => '', 'email' => 'manager@warehouse.test', 'role_id' => 999,
            'password' => 'short', 'password_confirmation' => 'other',
        ])->assertRedirect(route('users.create'))
            ->assertSessionHasErrors(['name', 'email', 'role_id', 'password']);

        $this->assertSame($before, User::count());
    }

    public function test_admin_edits_user_and_password_cannot_be_changed_from_edit_form(): void
    {
        $user = $this->newUser();

        $this->actingAs($this->admin())->get(route('users.edit', $user))->assertOk()->assertSee('tester@warehouse.test');

        $this->put(route('users.update', $user), [
            'name' => 'کاربر ویرایش‌شده', 'email' => 'tester@warehouse.test',   // ایمیل خودش تکراری حساب نمی‌شود
            'role_id' => $this->roleId('warehouse_manager'), 'is_active' => '1',
        ])->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('کاربر ویرایش‌شده', $user->name);
        $this->assertSame('warehouse_manager', $user->role->name);

        $this->put(route('users.update', $user), [
            'name' => 'x', 'email' => 'tester@warehouse.test', 'role_id' => $user->role_id, 'is_active' => '1', 'password' => 'hacked-123',
        ])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('secret-pass-1', $user->fresh()->password));
    }

    public function test_admin_cannot_lock_himself_out(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role_id' => $this->roleId('warehouse_manager'), 'is_active' => '0',
        ])->assertSessionHasErrors(['role_id', 'is_active']);

        $this->patch(route('users.toggle', $admin))->assertSessionHas('error');

        $admin->refresh();
        $this->assertTrue($admin->is_active);
        $this->assertSame('system_admin', $admin->role->name);
    }

    public function test_admin_can_deactivate_another_admin_but_system_keeps_one(): void
    {
        $first = $this->admin();
        $second = $this->newUser(['email' => 'admin2@warehouse.test', 'role_id' => $this->roleId('system_admin')]);

        // تا وقتی دو مدیر سیستم فعال هست، یکی می‌تواند دیگری را غیرفعال کند
        $this->assertFalse($first->isLastActiveAdmin());
        $this->actingAs($second)->patch(route('users.toggle', $first))->assertSessionHas('success');
        $this->assertFalse($first->fresh()->is_active);

        // حالا second تنها مدیر سیستم فعال است و خودش هم نمی‌تواند خودش را کنار بگذارد
        $this->assertTrue($second->fresh()->isLastActiveAdmin());
        $this->patch(route('users.toggle', $second))->assertSessionHas('error');
        $this->assertTrue($second->fresh()->is_active);
    }

    public function test_deactivated_user_is_logged_out_and_cannot_log_in(): void
    {
        $user = $this->newUser();

        $this->actingAs($this->admin())->patch(route('users.toggle', $user))->assertSessionHas('success');
        $this->assertFalse($user->fresh()->is_active);

        // اگر وارد مانده بود، در درخواست بعدی بیرون می‌رود
        $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post('/login', ['email' => 'tester@warehouse.test', 'password' => 'secret-pass-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_admin_resets_password(): void
    {
        $user = $this->newUser();

        $this->actingAs($this->admin())->from(route('users.edit', $user))->put(route('users.password', $user), [
            'new_password' => 'short', 'new_password_confirmation' => 'short',
        ])->assertSessionHasErrorsIn('reset', 'new_password');

        $this->put(route('users.password', $user), [
            'new_password' => 'brand-new-456', 'new_password_confirmation' => 'brand-new-456',
        ])->assertRedirect(route('users.index'))->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('brand-new-456', $user->password));
        $this->assertFalse(Hash::check('secret-pass-1', $user->password));

        // مدیر سیستم رمز خودش را از این مسیر عوض نمی‌کند (باید رمز فعلی را بدهد)
        $admin = $this->admin();
        $this->put(route('users.password', $admin), ['new_password' => 'x-x-x-x-x1', 'new_password_confirmation' => 'x-x-x-x-x1'])
            ->assertRedirect(route('password.edit'));
        $this->assertFalse(Hash::check('x-x-x-x-x1', $admin->fresh()->password));
    }

    public function test_internal_system_account_is_locked(): void
    {
        $system = User::where('email', User::SYSTEM_EMAIL)->firstOrFail();
        $this->actingAs($this->admin());

        $this->get(route('users.edit', $system))->assertRedirect(route('users.index'))->assertSessionHas('error');
        $this->patch(route('users.toggle', $system))->assertSessionHas('error');
        $this->put(route('users.password', $system), ['new_password' => 'take-over-1', 'new_password_confirmation' => 'take-over-1'])
            ->assertSessionHas('error');
        $this->put(route('users.update', $system), [
            'name' => 'x', 'email' => 'changed@warehouse.test', 'role_id' => $system->role_id, 'is_active' => '1',
        ])->assertSessionHas('error');

        $system->refresh();
        $this->assertFalse($system->is_active);
        $this->assertSame(User::SYSTEM_EMAIL, $system->email);
        $this->assertFalse(Hash::check('take-over-1', $system->password));
    }
}