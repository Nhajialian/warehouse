<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->withRole('warehouse_operator')->create(['password' => 'old-password']);
    }

    // کاربر واردنشده نمی‌تواند صفحه تغییر رمز را ببیند
    public function test_guest_cannot_open_password_page(): void
    {
        $this->get(route('password.edit'))->assertRedirect(route('login'));
    }

    // کاربر واردشده صفحه را می‌بیند
    public function test_user_can_open_password_page(): void
    {
        $this->actingAs($this->user)->get(route('password.edit'))->assertOk()->assertSee('رمز عبور فعلی');
    }

    // با رمز فعلی درست، رمز عوض می‌شود و هش‌شده ذخیره می‌شود
    public function test_user_can_change_password(): void
    {
        $this->actingAs($this->user)->put(route('password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect(route('password.edit'))->assertSessionHas('success');

        $hash = $this->user->fresh()->password;
        $this->assertNotSame('new-password-123', $hash);          // متن خام ذخیره نشده
        $this->assertTrue(Hash::check('new-password-123', $hash)); // ولی رمز جدید درست است
    }

    // رمز فعلی اشتباه رد می‌شود و رمز عوض نمی‌شود
    public function test_wrong_current_password_is_rejected(): void
    {
        $this->actingAs($this->user)->from(route('password.edit'))->put(route('password.update'), [
            'current_password' => 'wrong',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('old-password', $this->user->fresh()->password));
    }

    // تکرار نادرست، رمز کوتاه و رمز تکراری رد می‌شوند
    public function test_invalid_new_password_is_rejected(): void
    {
        $send = fn (array $data) => $this->actingAs($this->user)->from(route('password.edit'))
            ->put(route('password.update'), ['current_password' => 'old-password'] + $data);

        $send(['password' => 'new-password-123', 'password_confirmation' => 'something-else'])->assertSessionHasErrors('password');
        $send(['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $send(['password' => 'old-password', 'password_confirmation' => 'old-password'])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('old-password', $this->user->fresh()->password));
    }
}