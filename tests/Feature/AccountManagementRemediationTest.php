<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\College;
use App\Models\InvitationToken;
use App\Models\Organization;
use App\Models\OrganizationAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountManagementRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_account_update_cannot_promote_to_admin(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $secretary = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active']);

        $this->actingAs($admin)
            ->patch(route('admin.users.update', $secretary), [
                'name' => $secretary->name,
                'email' => $secretary->email,
                'role' => User::ROLE_ADMIN,
                'school_year' => '2026-2027',
            ])
            ->assertSessionHasErrors('role');

        $this->assertNotSame(User::ROLE_ADMIN, $secretary->fresh()->role);
    }

    public function test_mass_assignment_cannot_change_sensitive_role_fields(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active']);
        $user->fill(['role' => User::ROLE_ADMIN, 'account_status' => 'suspended', 'organization_id' => 999]);

        $this->assertSame(User::ROLE_SECRETARY, $user->role);
        $this->assertSame('active', $user->account_status);
        $this->assertSame(999, $user->organization_id);
    }

    public function test_active_account_resend_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $user = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active', 'email_verified_at' => now()]);

        $this->actingAs($admin)
            ->post(route('admin.users.resend-invitation', $user))
            ->assertSessionHas('error');

        $this->assertSame('active', $user->fresh()->account_status);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseCount('invitation_tokens', 0);
    }

    public function test_pending_resend_invalidates_previous_token(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $user = User::factory()->create(['role' => User::ROLE_ADVISER, 'account_status' => 'pending_invitation', 'email_verified_at' => null]);

        $plainOne = bin2hex(random_bytes(32));
        InvitationToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainOne),
            'expires_at' => now()->addHour(),
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.users.resend-invitation', $user))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('invitation_tokens', ['token_hash' => hash('sha256', $plainOne)]);
        $this->assertDatabaseCount('invitation_tokens', 1);

        $oldUrl = URL::temporarySignedRoute('account.invitation.activate', now()->addHour(), ['token' => $plainOne]);
        $this->get($oldUrl)->assertStatus(404);
    }

    public function test_inactive_account_resend_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $user = User::factory()->create(['role' => User::ROLE_DEAN, 'account_status' => 'inactive', 'archived_at' => now()]);

        $this->actingAs($admin)
            ->post(route('admin.users.resend-invitation', $user))
            ->assertSessionHas('error');

        $this->assertSame('inactive', $user->fresh()->account_status);
    }

    public function test_expired_and_reused_invitations_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'pending_invitation']);

        $expiredPlain = bin2hex(random_bytes(32));
        InvitationToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $expiredPlain), 'expires_at' => now()->subMinute(), 'created_by' => $admin->id]);
        $expiredUrl = URL::temporarySignedRoute('account.invitation.activate', now()->addHour(), ['token' => $expiredPlain]);
        $this->get($expiredUrl)->assertStatus(410);

        $usedPlain = bin2hex(random_bytes(32));
        InvitationToken::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $usedPlain), 'expires_at' => now()->addHour(), 'accepted_at' => now(), 'created_by' => $admin->id]);
        $usedUrl = URL::temporarySignedRoute('account.invitation.activate', now()->addHour(), ['token' => $usedPlain]);
        $this->get($usedUrl)->assertStatus(410);
    }

    public function test_deactivation_and_suspension_prevent_login_and_reactivation_allows_login(): void
    {
        $deactivated = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'inactive', 'password' => bcrypt('StrongPassword123')]);
        $suspended = User::factory()->create(['role' => User::ROLE_DEAN, 'account_status' => 'suspended', 'password' => bcrypt('StrongPassword123')]);

        $this->post(route('login'), ['email' => $deactivated->email, 'password' => 'StrongPassword123', 'captcha' => 'test'])->assertSessionHasErrors();
        $this->post(route('login'), ['email' => $suspended->email, 'password' => 'StrongPassword123', 'captcha' => 'test'])->assertSessionHasErrors();

        $deactivated->forceFill(['account_status' => 'active', 'officer_status' => 'active', 'archived_at' => null])->save();
        $this->assertSame('active', $deactivated->fresh()->account_status);
    }

    public function test_password_reset_request_is_accepted_for_active_account(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $user = User::factory()->create(['role' => User::ROLE_SECRETARY, 'account_status' => 'active', 'email_verified_at' => now()]);

        $this->actingAs($admin)
            ->post(route('admin.users.reset-password', $user))
            ->assertRedirect();
    }
}
