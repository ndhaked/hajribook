<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function admin(array $attributes = []): Admin
    {
        return Admin::create(array_merge([
            'name' => 'Priya',
            'email' => 'priya@hajribook.test',
            'password' => 'secret-pass',
            'role' => Admin::ROLE_SUPPORT,
        ], $attributes));
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/')->assertRedirect(route('admin.login'));
        $this->get('/login')->assertOk()->assertSee('Welcome back');
    }

    public function test_admin_can_log_in_and_see_the_dashboard(): void
    {
        $admin = $this->admin();

        Livewire::test('pages::admin.login')
            ->set('email', 'Priya@HajriBook.test ')
            ->set('password', 'secret-pass')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
        $this->assertNotNull($admin->fresh()->last_login_at);

        $this->get('/')->assertOk()->assertSee('Priya')->assertSee('Support');
    }

    public function test_wrong_password_is_rejected_and_locks_after_five_tries(): void
    {
        $this->admin();

        foreach (range(1, 5) as $try) {
            Livewire::test('pages::admin.login')
                ->set('email', 'priya@hajribook.test')
                ->set('password', 'wrong')
                ->call('login')
                ->assertHasErrors(['email']);
        }

        // Even the right password is refused while locked
        Livewire::test('pages::admin.login')
            ->set('email', 'priya@hajribook.test')
            ->set('password', 'secret-pass')
            ->call('login')
            ->assertSee('locked');

        $this->assertGuest('admin');
    }

    public function test_disabled_admin_cannot_log_in(): void
    {
        $this->admin(['is_active' => false]);

        Livewire::test('pages::admin.login')
            ->set('email', 'priya@hajribook.test')
            ->set('password', 'secret-pass')
            ->call('login')
            ->assertSee('disabled');

        $this->assertGuest('admin');
    }

    public function test_admin_disabled_while_signed_in_is_logged_out(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin, 'admin');

        $admin->update(['is_active' => false]);

        $this->get('/')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_admin_can_log_out(): void
    {
        $this->actingAs($this->admin(), 'admin');

        $this->post('/logout')->assertRedirect(route('admin.login'));
        $this->assertGuest('admin');
    }

    public function test_hajri_admin_command_creates_an_admin(): void
    {
        $this->artisan('hajri:admin', ['email' => 'Ravi@hajribook.test', '--name' => 'Ravi', '--role' => 'admin', '--password' => 'longpassword'])
            ->assertSuccessful();

        $admin = Admin::where('email', 'ravi@hajribook.test')->first();
        $this->assertTrue($admin->isAdmin());
    }
}
