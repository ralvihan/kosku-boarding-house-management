<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_does_not_reveal_whether_an_email_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->post(route('password.email'), ['email' => $user->email]);
        $knownStatus = session('status');
        $this->flushSession();
        $unknown = $this->post(route('password.email'), ['email' => 'nobody@example.com']);

        $known->assertSessionHasNoErrors();
        $unknown->assertSessionHasNoErrors();
        $this->assertSame($knownStatus, session('status'));
    }

    public function test_forgot_password_is_rate_limited(): void
    {
        foreach (range(1, 3) as $attempt) {
            $this->post(route('password.email'), ['email' => 'nobody@example.com']);
        }

        $this->post(route('password.email'), ['email' => 'nobody@example.com'])->assertTooManyRequests();
    }

    public function test_registration_is_rate_limited(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('register.store'), []);
        }

        $this->post(route('register.store'), [])->assertTooManyRequests();
    }

    public function test_login_is_rate_limited_per_ip_across_emails(): void
    {
        foreach (range(1, 20) as $attempt) {
            $this->post(route('login.store'), ['email' => "user{$attempt}@example.com", 'password' => 'wrong']);
        }

        $this->post(route('login.store'), ['email' => 'other@example.com', 'password' => 'wrong'])
            ->assertTooManyRequests();
    }

    public function test_session_is_logged_out_after_password_changes_elsewhere(): void
    {
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('profile.edit'))->assertOk();

        $user->forceFill(['password' => 'a-different-password'])->save();
        $this->app['auth']->forgetGuards();

        $this->get(route('profile.edit'))->assertRedirect(route('login'));
    }

    public function test_current_session_survives_its_own_password_change(): void
    {
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
        $this->get(route('profile.edit'))->assertOk();

        $this->put(route('user-password.update'), [
            'current_password' => 'password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->get(route('profile.edit'))->assertOk();
    }

    public function test_phone_must_look_like_a_phone_number(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '<script>x</script>',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors('phone');
    }
}
