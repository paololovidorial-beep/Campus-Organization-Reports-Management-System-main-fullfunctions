<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->post('/forgot-password', ['email' => $user->email]);

        $response->assertSessionHas('status', __('passwords.sent'));
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            $this->assertSame('Reset your OrgTrack password', $mail->subject);
            $this->assertSame('Reset Password', $mail->actionText);
            $this->assertStringContainsString('60 minutes', implode(' ', array_merge($mail->introLines, $mail->outroLines)));

            return true;
        });
    }

    public function test_password_reset_modal_returns_to_the_landing_page_with_success_status(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $landingResetUrl = '/?orgtrack_modal=forgot-password';

        $this->from($landingResetUrl)
            ->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect($landingResetUrl)
            ->assertSessionHas('status', __('passwords.sent'));

        $this->get($landingResetUrl)
            ->assertOk()
            ->assertSee('data-initial-mode="forgot-password"', false)
            ->assertSee(__('passwords.sent'));

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_password_reset_modal_returns_to_the_landing_page_with_validation_errors(): void
    {
        Notification::fake();

        $landingResetUrl = '/?orgtrack_modal=forgot-password';

        $this->from($landingResetUrl)
            ->post('/forgot-password', ['email' => 'unknown@example.test'])
            ->assertRedirect($landingResetUrl)
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('status');

        $this->get($landingResetUrl)
            ->assertOk()
            ->assertSee('data-initial-mode="forgot-password"', false)
            ->assertSee('password-reset-modal-email-error', false);

        Notification::assertNothingSent();
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_reset_password_screen_displays_live_password_controls(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response
                ->assertOk()
                ->assertSee('password-strength-label', false)
                ->assertSee('password-match-status', false)
                ->assertSee('password-requirements', false);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'))
                ->assertSessionHas('status', __('passwords.reset'));

            return true;
        });
    }

    public function test_weak_password_is_rejected_and_compliant_password_can_reset_account(): void
    {
        Notification::fake();

        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->from('/reset-password/'.$token)->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'abcdefgh',
            'password_confirmation' => 'abcdefgh',
        ])->assertSessionHasErrors('password');

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));
    }

    public function test_login_page_displays_session_status(): void
    {
        $this->withSession(['status' => 'Your password has been reset.'])
            ->get('/login')
            ->assertOk()
            ->assertSee('Your password has been reset.');
    }

    public function test_unknown_email_receives_an_error_without_a_notification(): void
    {
        Notification::fake();

        $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => 'unknown@example.test']);

        $response
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('status');
        Notification::assertNothingSent();
    }

    public function test_archived_officer_can_still_request_a_password_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create(['officer_status' => 'archived']);

        $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);

        $response->assertSessionHas('status', __('passwords.sent'));
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_mail_transport_exception_returns_an_error(): void
    {
        $user = User::factory()->create();

        Password::shouldReceive('sendResetLink')
            ->once()
            ->with(['email' => $user->email])
            ->andThrow(new RuntimeException('Transport failure details must not be shown or logged.'));

        Log::shouldReceive('error')
            ->once()
            ->with('Password reset email could not be sent.', ['exception' => RuntimeException::class]);

        $response = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);

        $response
            ->assertRedirect('/forgot-password')
            ->assertSessionHasErrors([
                'email' => 'We could not send the reset email right now. Please try again later.',
            ])
            ->assertSessionMissing('status');
    }

    public function test_invalid_reset_token_is_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->from('/reset-password/invalid')->post('/reset-password', [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertSessionHasErrors('email');
    }

    public function test_expired_reset_token_is_rejected(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = Password::broker()->createToken($user);

        $this->travelTo(now()->addMinutes(61));

        $this->from('/reset-password/'.$token)->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertSessionHasErrors('email');
    }
}
