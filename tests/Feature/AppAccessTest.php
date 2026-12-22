<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserToken;
use Database\Seeders\BaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AppAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = BaseSeeder::class;

    private User $operator;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->operator = User::factory()->withRole('warehouse_operator')->create(['password' => 'old-password']);
        $this->admin = User::factory()->withRole('system_admin')->create();
    }

    private function assertRevoked(string $token): void
    {
        $this->withToken($token)->getJson('/api/v1/app/auth/me')
            ->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_panel_password_change_revokes_only_that_users_app_tokens(): void
    {
        [$phone] = UserToken::issue($this->operator);
        [$tablet] = UserToken::issue($this->operator);
        [$other] = UserToken::issue($this->admin);

        $this->actingAs($this->operator)->put(route('password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('password.edit'))->assertSessionHas('success');

        $this->assertAuthenticatedAs($this->operator);
        $this->assertTrue(Hash::check('new-password', $this->operator->fresh()->password));
        $this->assertRevoked($phone);
        $this->assertRevoked($tablet);
        $this->withToken($other)->getJson('/api/v1/app/auth/me')->assertOk()->assertJsonPath('data.id', $this->admin->id);
        $this->postJson('/api/v1/app/auth/login', [
            'email' => $this->operator->email, 'password' => 'new-password',
        ])->assertOk()->assertJsonPath('data.user.id', $this->operator->id);
    }

    public function test_admin_password_reset_revokes_only_target_users_app_tokens(): void
    {
        [$phone] = UserToken::issue($this->operator);
        [$tablet] = UserToken::issue($this->operator);
        [$other] = UserToken::issue($this->admin);

        $this->actingAs($this->admin)->put(route('users.password', $this->operator), [
            'new_password' => 'reset-password',
            'new_password_confirmation' => 'reset-password',
        ])->assertRedirect(route('users.index'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('reset-password', $this->operator->fresh()->password));
        $this->assertRevoked($phone);
        $this->assertRevoked($tablet);
        $this->withToken($other)->getJson('/api/v1/app/auth/me')->assertOk()->assertJsonPath('data.id', $this->admin->id);
    }

    public function test_rejected_password_changes_preserve_app_access(): void
    {
        [$phone] = UserToken::issue($this->operator);
        $this->actingAs($this->operator)->put(route('password.update'), [
            'current_password' => 'incorrect',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertSessionHasErrors('current_password');
        $this->actingAs($this->admin)->put(route('users.password', $this->operator), [
            'new_password' => 'short', 'new_password_confirmation' => 'short',
        ])->assertSessionHasErrorsIn('reset', 'new_password');
        $this->withToken($phone)->getJson('/api/v1/app/auth/me')->assertOk()->assertJsonPath('data.id', $this->operator->id);
    }

    public function test_toggling_account_off_then_on_does_not_restore_old_app_access(): void
    {
        [$phone] = UserToken::issue($this->operator);
        $this->actingAs($this->admin)->patch(route('users.toggle', $this->operator))->assertSessionHas('success');
        $this->assertFalse($this->operator->fresh()->is_active);
        $this->withToken($phone)->getJson('/api/v1/app/auth/me')
            ->assertForbidden()->assertJsonPath('error.code', 'user_inactive');
        $this->actingAs($this->admin)->patch(route('users.toggle', $this->operator))->assertSessionHas('success');
        $this->assertTrue($this->operator->fresh()->is_active);
        $this->assertRevoked($phone);
    }

    public function test_editing_account_off_then_on_does_not_restore_old_app_access(): void
    {
        [$phone] = UserToken::issue($this->operator);
        $edit = fn (bool $active) => $this->actingAs($this->admin)->put(route('users.update', $this->operator),
            $this->operator->only('name', 'email', 'role_id') + ['is_active' => $active]
        )->assertSessionHas('success');
        $edit(true);
        $this->withToken($phone)->getJson('/api/v1/app/auth/me')->assertOk();
        $edit(false);
        $this->assertFalse($this->operator->fresh()->is_active);
        $this->withToken($phone)->getJson('/api/v1/app/auth/me')
            ->assertForbidden()->assertJsonPath('error.code', 'user_inactive');
        $edit(true);
        $this->assertTrue($this->operator->fresh()->is_active);
        $this->assertRevoked($phone);
    }
}
