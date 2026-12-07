<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationMemberFacebookUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_accepts_http_and_https_facebook_urls(): void
    {
        [$organization, $user] = $this->createOrganizationAndUser();

        $this->actingAs($user)
            ->get(route('organization.members.index'))
            ->assertOk()
            ->assertSee('Org Chart Members');

        foreach (['http://facebook.com/orgtrack', 'https://facebook.com/orgtrack'] as $url) {
            $this->actingAs($user)
                ->post(route('organization.members.store'), [
                    'name' => 'Organization Member',
                    'position' => 'President',
                    'facebook_url' => $url,
                ])
                ->assertRedirect(route('organization.members.index', absolute: false));
        }

        $this->assertDatabaseCount('organization_members', 2);
        $this->assertDatabaseHas('organization_members', [
            'organization_id' => $organization->id,
            'facebook_url' => 'https://facebook.com/orgtrack',
        ]);
    }

    public function test_store_rejects_javascript_data_and_unsupported_url_schemes(): void
    {
        [, $user] = $this->createOrganizationAndUser();

        foreach ([
            'javascript:alert(1)',
            'data:text/html,<script>alert(1)</script>',
            'ftp://facebook.com/orgtrack',
        ] as $url) {
            $this->actingAs($user)
                ->from(route('organization.members.index'))
                ->post(route('organization.members.store'), [
                    'name' => 'Organization Member',
                    'position' => 'President',
                    'facebook_url' => $url,
                ])
                ->assertSessionHasErrors('facebook_url');
        }

        $this->assertDatabaseCount('organization_members', 0);
    }

    public function test_update_rejects_unsafe_facebook_urls_without_changing_existing_value(): void
    {
        [$organization, $user] = $this->createOrganizationAndUser();
        $member = OrganizationMember::create([
            'organization_id' => $organization->id,
            'name' => 'Organization Member',
            'position' => 'President',
            'facebook_url' => 'https://facebook.com/orgtrack',
        ]);

        $this->actingAs($user)
            ->from(route('organization.members.index'))
            ->patch(route('organization.members.update', $member), [
                'name' => $member->name,
                'position' => $member->position,
                'facebook_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors('facebook_url');

        $this->assertDatabaseHas('organization_members', [
            'id' => $member->id,
            'facebook_url' => 'https://facebook.com/orgtrack',
        ]);
    }

    public function test_public_org_chart_never_renders_unsafe_facebook_urls_as_links(): void
    {
        [$organization] = $this->createOrganizationAndUser();
        OrganizationMember::create([
            'organization_id' => $organization->id,
            'name' => 'Safe Member',
            'position' => 'President',
            'facebook_url' => 'https://facebook.com/orgtrack',
        ]);
        OrganizationMember::create([
            'organization_id' => $organization->id,
            'name' => 'Legacy Unsafe Member',
            'position' => 'Treasurer',
            'facebook_url' => 'javascript:alert(1)',
        ]);

        $this->get(route('public.orgchart'))
            ->assertOk()
            ->assertSee('href="https://facebook.com/orgtrack"', false)
            ->assertDontSee('href="javascript:alert(1)"', false);
    }

    private function createOrganizationAndUser(): array
    {
        $organization = Organization::create([
            'name' => 'Campus Organization',
            'type' => 'Minor Student Organization',
            'college' => 'CICS',
            'is_active' => true,
        ]);
        $user = User::factory()->create([
            'role' => 'user',
            'organization_id' => $organization->id,
            'terms_accepted_at' => now(),
        ]);

        return [$organization, $user];
    }
}
