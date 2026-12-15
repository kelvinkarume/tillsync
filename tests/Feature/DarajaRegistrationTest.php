<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\PaymentChannel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class DarajaRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_adding_a_till_registers_signed_callbacks_and_saves_connection_state(): void
    {
        config()->set([
            'app.url' => 'https://tillsync.example',
            'daraja.environment' => 'sandbox',
            'daraja.consumer_key' => 'sandbox-key',
            'daraja.consumer_secret' => 'sandbox-secret',
            'daraja.c2b_register_path' => '/mpesa/c2b/v2/registerurl',
        ]);
        URL::forceRootUrl('https://tillsync.example');
        URL::forceScheme('https');
        Http::preventStrayRequests();
        Http::fake([
            'sandbox.safaricom.co.ke/oauth/v1/generate*' => Http::response(['access_token' => 'sandbox-token']),
            'sandbox.safaricom.co.ke/mpesa/c2b/v2/registerurl' => Http::response(['ResponseCode' => '0', 'ResponseDescription' => 'Success']),
        ]);

        [$user, $business] = $this->createApprovedBusiness();
        $this->actingAs($user)->postJson("/api/businesses/{$business->id}/payment-channels", [
            'name' => 'Shop Till',
            'type' => 'mpesa_till',
            'account_reference' => '123456',
        ])->assertCreated()->assertJsonPath('data.daraja_callback_status', 'registered');

        $channel = PaymentChannel::query()->where('business_id', $business->id)->firstOrFail();
        $this->assertSame('123456', $channel->daraja_shortcode);
        $this->assertNotNull($channel->daraja_callback_registered_at);
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials'
            && $request->hasHeader('Authorization'));
        Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://sandbox.safaricom.co.ke/mpesa/c2b/v2/registerurl'
            && $request['ShortCode'] === '123456'
            && str_starts_with($request['ConfirmationURL'], 'https://tillsync.example/api/daraja/c2b/'));
    }

    public function test_a_shortcode_cannot_be_registered_to_two_tenant_workspaces(): void
    {
        [$firstUser, $firstBusiness] = $this->createApprovedBusiness();
        [$secondUser, $secondBusiness] = $this->createApprovedBusiness();

        $this->actingAs($firstUser)->postJson("/api/businesses/{$firstBusiness->id}/payment-channels", [
            'name' => 'First Till', 'type' => 'mpesa_till', 'account_reference' => '123456',
        ])->assertCreated()->assertJsonPath('data.daraja_callback_status', 'awaiting_credentials');

        $this->actingAs($secondUser)->postJson("/api/businesses/{$secondBusiness->id}/payment-channels", [
            'name' => 'Second Till', 'type' => 'mpesa_till', 'account_reference' => '123456',
        ])->assertUnprocessable()->assertJsonValidationErrors('account_reference');
    }

    /** @return array{User, Business} */
    private function createApprovedBusiness(): array
    {
        $user = User::factory()->create();
        $business = Business::create(['name' => fake()->company(), 'slug' => fake()->unique()->slug()]);
        $business->users()->attach($user, ['role' => 'owner']);

        return [$user, $business];
    }
}
