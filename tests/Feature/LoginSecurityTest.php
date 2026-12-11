<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Password login: wrong passwords, unknown usernames, lockout, inactive accounts.
 * Runs inside a transaction (nothing is saved).
 */
class LoginSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost', 'agas.admin_2fa' => true]);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
    }

    private function staff(array $extra = []): User
    {
        $user = User::where('role', 'staff')->where('status', 'active')->firstOrFail();
        $user->forceFill(['password_hash' => Hash::make('Secret-123'), 'failed_login_attempts' => 0, 'locked_at' => null] + $extra)->save();
        return $user;
    }

    public function test_correct_password_opens_the_users_dashboard(): void
    {
        $staff = $this->staff();
        $this->post('/login', ['username' => $staff->username, 'password' => 'Secret-123'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_wrong_password_and_unknown_username_show_the_same_message(): void
    {
        $staff = $this->staff();
        $this->from('/login')->post('/login', ['username' => $staff->username, 'password' => 'Wrong-123'])
            ->assertSessionHas('error', 'Incorrect username or password.');
        $this->from('/login')->post('/login', ['username' => 'no_such_user_xyz', 'password' => 'Wrong-123'])
            ->assertSessionHas('error', 'Incorrect username or password.');
        $this->assertGuest();
    }

    public function test_five_wrong_passwords_lock_the_account(): void
    {
        $staff = $this->staff();
        for ($i = 0; $i < User::MAX_LOGIN_ATTEMPTS; $i++) {
            $this->from('/login')->post('/login', ['username' => $staff->username, 'password' => 'Wrong-123']);
        }
        $this->assertTrue($staff->fresh()->isLocked());

        // Even the right password is refused now.
        $this->from('/login')->post('/login', ['username' => $staff->username, 'password' => 'Secret-123'])
            ->assertSessionHas('locked', true);
        $this->assertGuest();
    }

    public function test_inactive_account_cannot_sign_in(): void
    {
        $staff = $this->staff(['status' => 'inactive']);
        $this->from('/login')->post('/login', ['username' => $staff->username, 'password' => 'Secret-123']);
        $this->assertGuest();
    }

    public function test_password_is_stored_hashed(): void
    {
        $staff = $this->staff();
        $this->assertNotSame('Secret-123', $staff->password_hash);
        $this->assertTrue(Hash::check('Secret-123', $staff->password_hash));
    }
}
