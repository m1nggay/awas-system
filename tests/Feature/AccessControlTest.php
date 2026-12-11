<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Access control: who may open which page. Runs inside a transaction (nothing is saved).
 */
class AccessControlTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'http://localhost', 'agas.admin_2fa' => false]);
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
    }

    private function user(string $role): User
    {
        return User::where('role', $role)->where('status', 'active')->firstOrFail();
    }

    private function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession(['last_activity' => time()]);
    }

    public function test_guest_is_sent_to_the_login_page(): void
    {
        $this->get('/admin/dashboard')->assertRedirect(route('login'));
        $this->get('/resident/dashboard')->assertRedirect(route('login'));
    }

    public function test_resident_cannot_open_administrator_pages(): void
    {
        $resident = $this->user('resident');
        $this->signedIn($resident)->get('/admin/dashboard')->assertForbidden();
        $this->signedIn($resident)->get('/admin/users')->assertForbidden();
        $this->signedIn($resident)->get('/admin/backups')->assertForbidden();
    }

    public function test_meter_reader_cannot_open_administrator_only_pages(): void
    {
        $staff = $this->user('staff');
        $this->signedIn($staff)->get('/admin/users')->assertForbidden();
        $this->signedIn($staff)->get('/admin/settings')->assertForbidden();
        $this->signedIn($staff)->post('/admin/users', [])->assertForbidden();
    }

    public function test_administrator_cannot_record_readings_or_open_consumer_pages(): void
    {
        $admin = $this->user('admin');
        $this->signedIn($admin)->post('/admin/meter-readings', [])->assertForbidden();
        $this->signedIn($admin)->get('/resident/dashboard')->assertForbidden();
    }

    public function test_resident_cannot_print_another_residents_bill(): void
    {
        $bill = DB::table('water_bills as b')->join('consumers as c', 'c.consumer_id', '=', 'b.consumer_id')
            ->first(['b.bill_id', 'c.user_id']);
        $resident = $bill ? User::where('role', 'resident')->where('status', 'active')
            ->where('user_id', '!=', (int)$bill->user_id)->first() : null;
        if (!$resident) {
            $this->markTestSkipped('Needs a bill and a resident who does not own it.');
        }
        // Changing the number in the address must not open someone else's bill (IDOR).
        $this->signedIn($resident)->get("/bills/{$bill->bill_id}/print")->assertForbidden();
    }

    public function test_deactivated_account_is_signed_out_of_an_open_session(): void
    {
        $staff = $this->user('staff');
        $this->signedIn($staff)->get('/notifications')->assertOk();

        // An administrator deactivates the account while the meter reader is still signed in.
        $staff->forceFill(['status' => 'inactive'])->save();

        $this->get('/notifications')->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
