<?php

namespace Tests\Feature;

use App\Models\College;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OrganizationAccountCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_an_organization_requires_term_school_year_and_college(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('admin.organizations.store'), [
                'name' => 'Campus Organization',
                'type' => 'Major Student Organization',
                'secretary_name' => 'Organization Secretary',
                'secretary_email' => 'secretary@example.com',
                'secretary_password' => 'Password123',
                'secretary_password_confirmation' => 'Password123',
            ])
            ->assertSessionHasErrors(['term', 'school_year', 'college_id', 'adviser_user_id']);
    }

    public function test_school_year_must_end_one_year_after_it_begins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $college = College::create(['name' => 'CICS']);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER]);

        $this->actingAs($admin)
            ->post(route('admin.organizations.store'), [
                'name' => 'Campus Organization',
                'type' => 'Major Student Organization',
                'college_id' => $college->id,
                'adviser_user_id' => $adviser->id,
                'term' => '1st Term',
                'school_year' => '2026-2028',
                'secretary_name' => 'Organization Secretary',
                'secretary_email' => 'secretary@example.com',
                'secretary_password' => 'Password123',
                'secretary_password_confirmation' => 'Password123',
            ])
            ->assertSessionHasErrors('school_year');
    }

    public function test_admin_can_create_organization_account_with_standard_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $college = College::create(['name' => 'CICS']);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER]);

        $this->actingAs($admin)
            ->post(route('admin.organizations.store'), [
                'name' => 'Campus Organization',
                'type' => 'Major Student Organization',
                'college_id' => $college->id,
                'adviser_user_id' => $adviser->id,
                'sc_president' => '',
                'description' => '',
                'term' => '1st Term',
                'school_year' => '2025-2026',
                'secretary_name' => 'Organization Secretary',
                'secretary_email' => 'secretary@example.com',
                'secretary_password' => 'Password123',
                'secretary_password_confirmation' => 'Password123',
            ])
            ->assertRedirect(route('admin.organizations.index'))
            ->assertSessionHasNoErrors();

        $secretary = User::query()->where('email', 'secretary@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('Password123', $secretary->password));
        $this->assertNull($secretary->email_verified_at);
    }

    public function test_admin_assignment_forms_render(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $college = College::create(['name' => 'CICS']);
        $adviser = User::factory()->create(['role' => User::ROLE_ADVISER]);
        $secretary = User::factory()->create(['role' => User::ROLE_SECRETARY]);
        $organization = Organization::create([
            'name' => 'Campus Organization',
            'type' => 'Major Student Organization',
            'college' => $college->name,
            'college_id' => $college->id,
            'term' => '1st Term',
            'school_year' => '2026-2027',
            'is_active' => true,
        ]);
        $secretary->update(['organization_id' => $organization->id]);

        $this->actingAs($admin)
            ->get(route('admin.colleges.create'))
            ->assertOk()
            ->assertSee('Add College');

        $this->get(route('admin.organizations.edit', $organization))
            ->assertOk()
            ->assertSee('Assigned Secretary')
            ->assertSee('Assigned Adviser');
    }
}