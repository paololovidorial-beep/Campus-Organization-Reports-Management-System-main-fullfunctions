<?php

namespace Tests\Feature;

use App\Mail\AccountInvitationMail;
use App\Models\AcademicYear;
use App\Models\College;
use App\Models\InvitationToken;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountInvitationAndDirectoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_pending_adviser_invitation(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $college = College::create(['name' => 'College Test', 'is_active' => true]);
        $organization = Organization::create([
            'name' => 'CSC', 'is_active' => true, 'college_id' => $college->id,
            'college' => $college->name,
        ]);
        AcademicYear::create(['name' => '2026-2027', 'is_active' => true]);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Adviser Test',
            'email' => 'adviser@example.com',
            'role' => User::ROLE_ADVISER,
            'organization_id' => $organization->id,
            'school_year' => '2026-2027',
        ])->assertRedirect(route('admin.users.index'))->assertSessionHasNoErrors();

        $user = User::where('email', 'adviser@example.com')->firstOrFail();
        $this->assertSame('pending_invitation', $user->account_status);
        $this->assertDatabaseHas('invitation_tokens', ['user_id' => $user->id]);
        Mail::assertSent(AccountInvitationMail::class);
    }

    public function test_invitation_can_be_used_once_and_activates_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create([
            'role' => User::ROLE_SECRETARY,
            'account_status' => 'pending_invitation',
        ]);

        $plainToken = bin2hex(random_bytes(32));
        $invitation = InvitationToken::create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addHours(72),
            'created_by' => $admin->id,
        ]);

        $url = URL::temporarySignedRoute('account.invitation.activate', now()->addHours(72), ['token' => $plainToken]);

        $this->get($url)->assertOk();
        $this->post(URL::temporarySignedRoute('account.invitation.store', now()->addHours(72), ['token' => $plainToken]), [
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $invitation->refresh();
        $this->assertSame('active', $user->account_status);
        $this->assertNotNull($invitation->accepted_at);

        $this->post(URL::temporarySignedRoute('account.invitation.store', now()->addHours(72), ['token' => $plainToken]), [
            'password' => 'StrongPassword123',
            'password_confirmation' => 'StrongPassword123',
        ])->assertStatus(410);
    }

    public function test_official_directory_seeder_is_idempotent_and_exact(): void
    {
        $this->seed(\Database\Seeders\OfficialDirectorySeeder::class);
        $this->seed(\Database\Seeders\OfficialDirectorySeeder::class);

        $this->assertSame(31, Organization::count());
        $this->assertSame(7, College::count());
        $this->assertSame(31, Organization::distinct()->count('name'));
        $this->assertSame(7, College::distinct()->count('name'));
    }

    public function test_pending_account_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('StrongPassword123'),
            'account_status' => 'pending_invitation',
            'email_verified_at' => null,
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'StrongPassword123',
            'captcha' => 'not-needed-by-controller-test',
        ])->assertSessionHasErrors();
    }
}
