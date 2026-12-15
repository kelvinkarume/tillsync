<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_business_cannot_open_dashboard_or_financial_api(): void
    {
        [$user, $business] = $this->createPendingBusiness();
        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('account.review'));

        $this->withHeaders(['Accept' => 'application/json'])
            ->getJson("/api/businesses/{$business->id}/dashboard")
            ->assertStatus(423)
            ->assertJsonPath('code', 'business_pending');
    }

    public function test_allowlisted_admin_can_approve_pending_business_and_audits_decision(): void
    {
        config()->set('tillsync.admin_emails', ['admin@example.test']);
        $admin = User::factory()->create(['email' => 'admin@example.test']);
        [, $business] = $this->createPendingBusiness();

        $this->actingAs($admin)->get(route('admin.business-reviews.index'))->assertOk()->assertSee($business->name);
        $this->post(route('admin.business-reviews.update', $business), ['decision' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame('approved', $business->fresh()->approval_status);
        $this->assertSame($admin->id, $business->fresh()->reviewed_by);
        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'actor_id' => $admin->id,
            'event' => 'business.approved',
        ]);
    }

    public function test_non_admin_cannot_review_businesses(): void
    {
        config()->set('tillsync.admin_emails', ['admin@example.test']);
        $this->actingAs(User::factory()->create())->get(route('admin.business-reviews.index'))->assertForbidden();
    }

    /** @return array{User, Business} */
    private function createPendingBusiness(): array
    {
        $user = User::factory()->create();
        $business = Business::create([
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
            'approval_status' => 'pending',
        ]);
        $business->users()->attach($user, ['role' => 'owner']);

        return [$user, $business];
    }
}
