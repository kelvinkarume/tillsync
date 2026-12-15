<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\FinancialTransaction;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FinancialApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_requires_authentication(): void
    {
        $response = $this->getJson('/api/businesses');

        $response->assertUnauthorized();
    }

    public function test_payment_is_idempotent_and_auto_matches_a_unique_exact_amount_sale(): void
    {
        [$user, $business] = $this->createTenant();
        Sanctum::actingAs($user);
        $soldAt = now()->subMinutes(8)->toISOString();

        $saleResponse = $this->postJson("/api/businesses/{$business->id}/sales", [
            'reference' => 'SALE-1001',
            'amount' => 2500,
            'sold_at' => $soldAt,
            'customer_name' => 'Jane Wanjiku',
        ]);
        $saleResponse->assertCreated()->assertJsonPath('data.reference', 'SALE-1001');

        $payload = [
            'transaction_code' => 'QBK82H7K4M',
            'amount' => 2500,
            'payer_name' => 'Jane Wanjiku',
            'payer_phone' => '254712345678',
            'occurred_at' => $soldAt,
        ];

        $first = $this->withHeader('Idempotency-Key', 'daraja-callback-1001')
            ->postJson("/api/businesses/{$business->id}/transactions", $payload);
        $first->assertCreated()->assertJsonPath('data.status', 'matched');

        $repeat = $this->withHeader('Idempotency-Key', 'daraja-callback-1001')
            ->postJson("/api/businesses/{$business->id}/transactions", $payload);
        $repeat->assertOk()->assertJsonPath('data.id', $first->json('data.id'));

        $changedRetry = $this->withHeader('Idempotency-Key', 'daraja-callback-1001')
            ->postJson("/api/businesses/{$business->id}/transactions", [...$payload, 'amount' => 2600]);
        $changedRetry->assertConflict();

        $this->assertDatabaseCount('financial_transactions', 1);
        $this->assertSame(
            $saleResponse->json('data.id'),
            FinancialTransaction::firstOrFail()->sale_id,
        );
    }

    public function test_business_path_cannot_be_used_to_read_or_write_another_tenant(): void
    {
        [$user] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);

        $this->getJson("/api/businesses/{$otherBusiness->id}/sales")->assertNotFound();
        $this->postJson("/api/businesses/{$otherBusiness->id}/sales", [
            'reference' => 'FOREIGN-1',
            'amount' => 800,
            'sold_at' => now()->subMinute()->toISOString(),
        ])->assertNotFound();

        $this->assertDatabaseMissing('sales', ['reference' => 'FOREIGN-1']);
    }

    public function test_ambiguous_exact_amount_sales_are_sent_for_review(): void
    {
        [$user, $business] = $this->createTenant();
        Sanctum::actingAs($user);
        $soldAt = now()->subMinutes(5);

        foreach (['SALE-A', 'SALE-B'] as $reference) {
            Sale::create([
                'business_id' => $business->id,
                'recorded_by' => $user->id,
                'reference' => $reference,
                'amount' => 4300,
                'currency' => 'KES',
                'sold_at' => $soldAt,
            ]);
        }

        $response = $this->postJson("/api/businesses/{$business->id}/transactions", [
            'transaction_code' => 'QBKAMBIGUOUS',
            'amount' => 4300,
            'occurred_at' => $soldAt->toISOString(),
        ]);

        $response->assertCreated()->assertJsonPath('data.status', 'review');
        $this->assertNull(FinancialTransaction::firstOrFail()->sale_id);
    }

    /** @return array{User, Business} */
    private function createTenant(): array
    {
        $user = User::factory()->create();
        $business = Business::create([
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(),
        ]);
        $business->users()->attach($user, ['role' => 'owner']);

        return [$user, $business];
    }
}
