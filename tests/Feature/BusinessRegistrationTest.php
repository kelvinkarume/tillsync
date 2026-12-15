<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BusinessRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_creates_an_owner_and_business_and_signs_them_in(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Mary Njeri',
            'email' => 'mary@example.test',
            'business_name' => 'Karibu Stores',
            'phone' => '+254712345678',
            'password' => 'securePass123',
            'password_confirmation' => 'securePass123',
            'terms' => '1',
        ]);

        $user = User::where('email', 'mary@example.test')->firstOrFail();

        $response->assertRedirect(route('account.review'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1, Business::count());
        $this->assertSame('Karibu Stores', $user->businesses()->firstOrFail()->name);
        $this->assertSame('pending', $user->businesses()->firstOrFail()->approval_status);
        $this->assertSame('owner', $user->businesses()->firstOrFail()->pivot->role);
        $this->assertSame('KES', $user->businesses()->firstOrFail()->currency);
        $this->assertSame('trial', $user->businesses()->firstOrFail()->subscription->status);
        $this->assertNotNull($user->businesses()->firstOrFail()->subscription->trial_ends_at);
    }

    public function test_invalid_registration_does_not_create_an_account_or_business(): void
    {
        $response = $this->from(route('register'))->post(route('register.store'), [
            'name' => '',
            'email' => 'not-an-email',
            'business_name' => '',
            'password' => 'short',
            'password_confirmation' => 'different',
        ]);

        $response->assertRedirect(route('register'));
        $response->assertSessionHasErrors(['name', 'email', 'business_name', 'password', 'terms']);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('businesses', 0);
    }

    public function test_an_active_business_from_another_tenant_is_replaced_with_a_membership(): void
    {
        $user = User::factory()->create();
        $ownBusiness = Business::create(['name' => 'Own Shop', 'slug' => 'own-shop']);
        $otherBusiness = Business::create(['name' => 'Other Shop', 'slug' => 'other-shop']);
        $ownBusiness->users()->attach($user, ['role' => 'owner']);

        Route::get('/_test/business-context', fn () => response()->json([
            'business_id' => request()->attributes->get('currentBusiness')->id,
        ]))->middleware(['web', 'auth', 'business.member']);

        $response = $this->actingAs($user)
            ->withSession(['active_business_id' => $otherBusiness->id])
            ->get('/_test/business-context');

        $response->assertOk()->assertJson(['business_id' => $ownBusiness->id]);
        $this->assertSame($ownBusiness->id, session('active_business_id'));
    }

    public function test_a_user_can_switch_only_to_a_business_where_they_are_a_member(): void
    {
        $user = User::factory()->create();
        $first = Business::create(['name' => 'First Shop', 'slug' => 'first-shop']);
        $second = Business::create(['name' => 'Second Shop', 'slug' => 'second-shop']);
        $foreign = Business::create(['name' => 'Foreign Shop', 'slug' => 'foreign-shop']);
        $first->users()->attach($user, ['role' => 'owner']);
        $second->users()->attach($user, ['role' => 'cashier']);

        $this->actingAs($user)->withSession(['active_business_id' => $first->id])
            ->post('/business/active', ['business_id' => $second->id])
            ->assertRedirect(route('dashboard'));
        $this->assertSame($second->id, session('active_business_id'));
        $this->get(route('dashboard'))->assertOk()->assertSee('data-business-name="Second Shop"', false);

        $this->post('/business/active', ['business_id' => $foreign->id])->assertNotFound();
        $this->assertSame($second->id, session('active_business_id'));
    }
}
