<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\AuditLog;
use App\Models\DailyClosing;
use App\Models\Expense;
use App\Models\FinancialTransaction;
use App\Models\PaymentChannel;
use App\Models\Sale;
use App\Models\User;
use App\Services\DarajaCallbackUrl;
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
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'transaction.auto_matched',
            'subject_id' => $first->json('data.id'),
        ]);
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
        $this->assertDatabaseHas('audit_logs', [
            'event' => 'transaction.flagged_for_review',
            'subject_id' => FinancialTransaction::firstOrFail()->id,
        ]);
    }

    public function test_dashboard_summary_contains_only_the_current_business_activity(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);

        $channel = PaymentChannel::create([
            'business_id' => $business->id,
            'name' => 'Till 847291',
            'type' => 'mpesa_till',
            'account_reference' => '847291',
        ]);

        FinancialTransaction::create([
            'business_id' => $business->id,
            'payment_channel_id' => $channel->id,
            'source' => 'api',
            'external_id' => 'dashboard-local',
            'transaction_code' => 'QBKDASHBOARD',
            'amount' => 5200,
            'currency' => 'KES',
            'payer_name' => 'Jane Wanjiku',
            'status' => 'matched',
            'occurred_at' => now()->subMinutes(10),
        ]);

        FinancialTransaction::create([
            'business_id' => $otherBusiness->id,
            'source' => 'api',
            'external_id' => 'dashboard-foreign',
            'transaction_code' => 'QBKFOREIGN',
            'amount' => 90000,
            'currency' => 'KES',
            'payer_name' => 'Other Tenant',
            'status' => 'unmatched',
            'occurred_at' => now()->subMinutes(3),
        ]);

        $response = $this->getJson("/api/businesses/{$business->id}/dashboard?period=today");

        $response->assertOk()
            ->assertJsonPath('data.summary.received_total', 5200)
            ->assertJsonPath('data.summary.transaction_count', 1)
            ->assertJsonPath('data.summary.matched_count', 1)
            ->assertJsonPath('data.summary.reconciliation_rate', 100)
            ->assertJsonPath('data.recent_transactions.0.payer_name', 'Jane Wanjiku')
            ->assertJsonPath('data.channels.0.name', 'Till 847291');
    }

    public function test_payment_channels_are_tenant_scoped_and_preserve_transaction_history(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);

        $created = $this->postJson("/api/businesses/{$business->id}/payment-channels", [
            'name' => 'Main Till',
            'type' => 'mpesa_till',
            'account_reference' => '847291',
        ]);
        $created->assertCreated()->assertJsonPath('data.is_active', true);
        $channelId = $created->json('data.id');

        $this->getJson("/api/businesses/{$business->id}/payment-channels")
            ->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/businesses/{$otherBusiness->id}/payment-channels")->assertNotFound();
        $this->patchJson("/api/businesses/{$otherBusiness->id}/payment-channels/{$channelId}", [
            'is_active' => false,
        ])->assertNotFound();

        FinancialTransaction::create([
            'business_id' => $business->id,
            'payment_channel_id' => $channelId,
            'source' => 'api',
            'transaction_code' => 'QBKCHANNEL1',
            'amount' => 1000,
            'currency' => 'KES',
            'status' => 'unmatched',
            'occurred_at' => now()->subMinute(),
        ]);

        $this->patchJson("/api/businesses/{$business->id}/payment-channels/{$channelId}", [
            'type' => 'bank',
        ])->assertConflict();

        $this->patchJson("/api/businesses/{$business->id}/payment-channels/{$channelId}", [
            'is_active' => false,
        ])->assertOk()->assertJsonPath('data.is_active', false);

        $this->postJson("/api/businesses/{$business->id}/transactions", [
            'payment_channel_id' => $channelId,
            'amount' => 1200,
            'occurred_at' => now()->toISOString(),
        ])->assertUnprocessable();
    }

    public function test_daraja_c2b_callback_is_bound_to_the_channel_and_idempotent(): void
    {
        [$user, $business] = $this->createTenant();
        $channel = PaymentChannel::create([
            'business_id' => $business->id,
            'name' => 'Main Paybill',
            'type' => 'mpesa_paybill',
            'account_reference' => '402100',
            'is_active' => true,
        ]);
        config(['app.key' => 'test-daraja-signing-key']);

        $payload = [
            'TransactionType' => 'Pay Bill',
            'TransID' => 'QBK9ABCDEF',
            'TransTime' => now($business->timezone)->format('YmdHis'),
            'TransAmount' => '1450',
            'BusinessShortCode' => '402100',
            'BillRefNumber' => 'INV-55',
            'MSISDN' => '254712345678',
            'FirstName' => 'Jane',
            'MiddleName' => 'Wanjiku',
            'LastName' => 'Njeri',
        ];
        $urls = app(DarajaCallbackUrl::class)->forChannel($channel);

        Sanctum::actingAs($user);
        $this->getJson("/api/businesses/{$business->id}/payment-channels/{$channel->id}/daraja-callback-urls")
            ->assertOk()
            ->assertJsonPath('data.validation_url', $urls['validation_url'])
            ->assertJsonPath('data.confirmation_url', $urls['confirmation_url']);
        auth()->logout();

        $validation = $this->postJson($urls['validation_url'], $payload);
        $validation->assertOk()->assertJsonPath('ResultCode', 0);
        $this->assertDatabaseCount('financial_transactions', 0);

        $confirmation = $this->postJson($urls['confirmation_url'], $payload);
        $confirmation->assertOk()->assertJsonPath('ResultCode', 0);
        $this->assertDatabaseCount('financial_transactions', 1);
        $this->assertDatabaseHas('financial_transactions', [
            'business_id' => $business->id,
            'payment_channel_id' => $channel->id,
            'source' => 'daraja_c2b',
            'external_id' => 'QBK9ABCDEF',
            'amount' => 1450,
            'payer_name' => 'Jane Wanjiku Njeri',
        ]);

        $retry = $this->postJson($urls['confirmation_url'], $payload);
        $retry->assertOk()->assertJsonPath('ResultCode', 0);
        $this->assertDatabaseCount('financial_transactions', 1);

        $invalidUrl = preg_replace(
            '#/[a-f0-9]{64}/confirmation$#',
            '/'.str_repeat('0', 64).'/confirmation',
            $urls['confirmation_url'],
        );
        $this->postJson($invalidUrl, $payload)->assertNotFound();
    }

    public function test_daraja_callback_rejects_a_mismatched_business_shortcode(): void
    {
        [, $business] = $this->createTenant();
        $channel = PaymentChannel::create([
            'business_id' => $business->id,
            'name' => 'Main Till',
            'type' => 'mpesa_till',
            'account_reference' => '847291',
            'is_active' => true,
        ]);
        config(['app.key' => 'test-daraja-signing-key']);
        $url = app(DarajaCallbackUrl::class)->forChannel($channel)['confirmation_url'];

        $this->postJson($url, [
            'TransID' => 'QBKWRONGCODE',
            'TransTime' => now($business->timezone)->format('YmdHis'),
            'TransAmount' => 500,
            'BusinessShortCode' => '847292',
        ])->assertOk()->assertJsonPath('ResultCode', 1);

        $this->assertDatabaseCount('financial_transactions', 0);
    }

    public function test_manual_match_requires_same_tenant_equal_amount_and_records_an_audit_log(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);

        $payment = FinancialTransaction::create([
            'business_id' => $business->id,
            'source' => 'api',
            'external_id' => 'manual-match-payment',
            'transaction_code' => 'QBKMANUALMATCH',
            'amount' => 2400,
            'currency' => 'KES',
            'payer_name' => 'Mary Njeri',
            'status' => 'unmatched',
            'occurred_at' => now()->subHour(),
        ]);
        $sale = Sale::create([
            'business_id' => $business->id,
            'recorded_by' => $user->id,
            'reference' => 'SALE-MANUAL-1',
            'amount' => 2400,
            'currency' => 'KES',
            'sold_at' => now()->subDays(2),
        ]);
        $foreignSale = Sale::create([
            'business_id' => $otherBusiness->id,
            'reference' => 'SALE-FOREIGN-1',
            'amount' => 2400,
            'currency' => 'KES',
            'sold_at' => now()->subHour(),
        ]);

        $this->postJson("/api/businesses/{$business->id}/transactions/{$payment->id}/match", [
            'sale_id' => $foreignSale->id,
            'reason' => 'Customer receipt verified',
        ])->assertUnprocessable();

        $this->postJson("/api/businesses/{$business->id}/transactions/{$payment->id}/match", [
            'sale_id' => $sale->id,
            'reason' => 'Customer receipt verified against the sales book.',
        ])->assertOk()->assertJsonPath('data.status', 'matched');

        $this->assertDatabaseHas('financial_transactions', [
            'id' => $payment->id,
            'sale_id' => $sale->id,
            'status' => 'matched',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'actor_id' => $user->id,
            'event' => 'transaction.manually_matched',
            'subject_id' => $payment->id,
            'reason' => 'Customer receipt verified against the sales book.',
        ]);

        $this->postJson("/api/businesses/{$business->id}/transactions/{$payment->id}/match", [
            'sale_id' => $sale->id,
            'reason' => 'Attempt to match twice.',
        ])->assertConflict();
    }

    public function test_expenses_are_scoped_to_business_payment_channels_and_audited(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);

        $cash = PaymentChannel::create([
            'business_id' => $business->id,
            'name' => 'Front till cash',
            'type' => 'cash',
            'is_active' => true,
        ]);
        $foreignChannel = PaymentChannel::create([
            'business_id' => $otherBusiness->id,
            'name' => 'Other cash drawer',
            'type' => 'cash',
            'is_active' => true,
        ]);

        $response = $this->postJson("/api/businesses/{$business->id}/expenses", [
            'payment_channel_id' => $cash->id,
            'category' => 'supplies',
            'description' => 'Cleaning supplies',
            'amount' => 1250,
            'receipt_reference' => 'RCPT-18',
            'incurred_at' => now()->subHour()->format('Y-m-d H:i:s'),
        ]);

        $response->assertCreated()->assertJsonPath('data.amount', 1250);
        $this->postJson("/api/businesses/{$business->id}/expenses", [
            'payment_channel_id' => $foreignChannel->id,
            'category' => 'supplies',
            'description' => 'Foreign tenant expense',
            'amount' => 500,
            'incurred_at' => now()->subHour()->format('Y-m-d H:i:s'),
        ])->assertUnprocessable();

        $history = $this->getJson("/api/businesses/{$business->id}/expenses?period=month");
        $history->assertOk()
            ->assertJsonPath('data.summary.count', 1)
            ->assertJsonPath('data.summary.total', 1250)
            ->assertJsonPath('data.expenses.0.description', 'Cleaning supplies');

        $this->assertDatabaseHas('audit_logs', [
            'business_id' => $business->id,
            'actor_id' => $user->id,
            'event' => 'expense.recorded',
        ]);
        $this->assertDatabaseMissing('expenses', ['description' => 'Foreign tenant expense']);
    }

    public function test_daily_closing_saves_a_tenant_scoped_immutable_snapshot_once(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);
        $date = now($business->timezone)->toDateString();
        $channel = PaymentChannel::create(['business_id' => $business->id, 'name' => 'Till', 'type' => 'mpesa_till']);
        Sale::create(['business_id' => $business->id, 'recorded_by' => $user->id, 'reference' => 'CLOSE-SALE', 'amount' => 5000, 'currency' => 'KES', 'sold_at' => now($business->timezone)]);
        FinancialTransaction::create(['business_id' => $business->id, 'payment_channel_id' => $channel->id, 'source' => 'api', 'external_id' => 'close-payment', 'transaction_code' => 'CLOSEPAY1', 'amount' => 4500, 'currency' => 'KES', 'status' => 'unmatched', 'occurred_at' => now($business->timezone)]);
        Expense::create(['business_id' => $business->id, 'recorded_by' => $user->id, 'payment_channel_id' => $channel->id, 'category' => 'supplies', 'description' => 'Stock', 'amount' => 700, 'currency' => 'KES', 'incurred_at' => now($business->timezone)]);

        $this->getJson("/api/businesses/{$business->id}/daily-closing?date={$date}")->assertOk()
            ->assertJsonPath('data.summary.sales_total', 5000)
            ->assertJsonPath('data.summary.payments_total', 4500)
            ->assertJsonPath('data.summary.unmatched_count', 1)
            ->assertJsonPath('data.summary.expenses_total', 700)
            ->assertJsonPath('data.closing', null);

        $closed = $this->postJson("/api/businesses/{$business->id}/daily-closing", ['date' => $date, 'note' => 'Till checked']);
        $closed->assertCreated()->assertJsonPath('data.payments_total', 4500);
        $this->postJson("/api/businesses/{$business->id}/daily-closing", ['date' => $date])->assertConflict();
        $this->getJson("/api/businesses/{$otherBusiness->id}/daily-closing?date={$date}")->assertNotFound();

        $snapshot = DailyClosing::firstOrFail();
        $this->expectException(\LogicException::class);
        $snapshot->update(['note' => 'Edited']);
    }

    public function test_reports_are_tenant_scoped_and_exclude_duplicate_payments(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);
        $occurredAt = now($business->timezone);
        foreach ([['REPORT-A', 1800, 'matched', $business], ['REPORT-B', 1800, 'duplicate', $business], ['REPORT-X', 9900, 'matched', $otherBusiness]] as [$code, $amount, $status, $tenant]) {
            FinancialTransaction::create([
                'business_id' => $tenant->id,
                'source' => 'api',
                'external_id' => $code,
                'transaction_code' => $code,
                'amount' => $amount,
                'currency' => 'KES',
                'status' => $status,
                'occurred_at' => $occurredAt,
            ]);
        }

        $date = $occurredAt->toDateString();
        $this->getJson("/api/businesses/{$business->id}/reports?period=daily&date={$date}")
            ->assertOk()
            ->assertJsonPath('data.summary.payments_total', 1800)
            ->assertJsonPath('data.summary.payments_count', 1)
            ->assertJsonPath('data.summary.reconciliation_rate', 100)
            ->assertJsonCount(1, 'data.channels');
        $this->getJson("/api/businesses/{$otherBusiness->id}/reports?period=daily&date={$date}")->assertNotFound();
    }

    public function test_owner_can_manage_team_members_and_cashier_cannot_manage_staff_or_channels(): void
    {
        [$owner, $business] = $this->createTenant();
        $staff = User::factory()->create();
        Sanctum::actingAs($owner);

        $created = $this->postJson("/api/businesses/{$business->id}/team-members", [
            'email' => $staff->email,
            'role' => 'cashier',
        ]);
        $created->assertCreated()->assertJsonPath('data.role', 'cashier');
        $this->patchJson("/api/businesses/{$business->id}/team-members/{$staff->id}", ['role' => 'accountant'])
            ->assertOk()->assertJsonPath('data.role', 'accountant');
        $this->assertDatabaseHas('audit_logs', ['event' => 'team_member.role_updated', 'subject_id' => $staff->id]);

        Sanctum::actingAs($staff);
        $this->postJson("/api/businesses/{$business->id}/team-members", ['email' => $owner->email, 'role' => 'cashier'])->assertForbidden();
        $this->postJson("/api/businesses/{$business->id}/payment-channels", ['name' => 'Unauthorized Till', 'type' => 'mpesa_till', 'account_reference' => '123456'])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->deleteJson("/api/businesses/{$business->id}/team-members/{$owner->id}")->assertConflict();
        $this->deleteJson("/api/businesses/{$business->id}/team-members/{$staff->id}")->assertOk();
    }

    public function test_activity_log_is_filterable_and_scoped_to_the_active_business(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        Sanctum::actingAs($user);
        foreach ([[$business, 'expense.recorded', 'Office supplies'], [$business, 'daily_closing.recorded', 'Day closed'], [$otherBusiness, 'expense.recorded', 'Foreign entry']] as [$tenant, $event, $reason]) {
            AuditLog::create([
                'business_id' => $tenant->id,
                'actor_id' => $user->id,
                'event' => $event,
                'subject_type' => Business::class,
                'subject_id' => $tenant->id,
                'after_state' => ['reason' => $reason],
                'reason' => $reason,
            ]);
        }

        $this->getJson("/api/businesses/{$business->id}/activity-log?event=expense.recorded")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reason', 'Office supplies')
            ->assertJsonPath('data.0.actor_name', $user->name);
        $this->getJson("/api/businesses/{$business->id}/activity-log?event=invalid.event")->assertUnprocessable();
        $this->getJson("/api/businesses/{$otherBusiness->id}/activity-log")->assertNotFound();
    }

    public function test_unmatched_payment_creates_a_tenant_scoped_notification_that_can_be_marked_read(): void
    {
        [$user, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        $otherBusiness->users()->attach($user, ['role' => 'cashier']);
        Sanctum::actingAs($user);
        $response = $this->postJson("/api/businesses/{$business->id}/transactions", [
            'transaction_code' => 'QBKNEEDSREVIEW',
            'amount' => 870,
            'occurred_at' => now()->subMinute()->toISOString(),
        ]);
        $response->assertCreated()->assertJsonPath('data.status', 'unmatched');

        $notifications = $this->getJson("/api/businesses/{$business->id}/notifications");
        $notifications->assertOk()
            ->assertJsonPath('meta.unread_count', 1)
            ->assertJsonPath('data.0.event', 'payment.unmatched');
        $notificationId = $notifications->json('data.0.id');
        $this->getJson("/api/businesses/{$otherBusiness->id}/notifications")->assertOk()->assertJsonPath('meta.unread_count', 0);
        $this->postJson("/api/businesses/{$business->id}/notifications/{$notificationId}/read")->assertOk();
        $this->getJson("/api/businesses/{$business->id}/notifications")->assertJsonPath('meta.unread_count', 0);
    }

    public function test_financial_records_are_voided_by_immutable_audited_corrections(): void
    {
        [$user, $business] = $this->createTenant();
        Sanctum::actingAs($user);
        $channel = PaymentChannel::create(['business_id' => $business->id, 'name' => 'Cash', 'type' => 'cash']);
        $sale = Sale::create(['business_id' => $business->id, 'recorded_by' => $user->id, 'reference' => 'VOID-SALE', 'amount' => 3000, 'currency' => 'KES', 'sold_at' => now($business->timezone)]);
        $payment = FinancialTransaction::create(['business_id' => $business->id, 'payment_channel_id' => $channel->id, 'sale_id' => $sale->id, 'source' => 'manual', 'external_id' => 'void-payment', 'transaction_code' => 'QBKVOID01', 'amount' => 3000, 'currency' => 'KES', 'status' => 'matched', 'occurred_at' => now($business->timezone)]);
        $expense = Expense::create(['business_id' => $business->id, 'recorded_by' => $user->id, 'payment_channel_id' => $channel->id, 'category' => 'supplies', 'description' => 'Incorrect stock entry', 'amount' => 600, 'currency' => 'KES', 'incurred_at' => now($business->timezone)]);

        $base = "/api/businesses/{$business->id}";
        $this->postJson("{$base}/sales/{$sale->id}/void", ['reason' => 'Incorrectly entered sale'])->assertConflict();
        $this->postJson("{$base}/transactions/{$payment->id}/void", ['reason' => 'Duplicate payment record'])->assertCreated();
        $this->postJson("{$base}/sales/{$sale->id}/void", ['reason' => 'Incorrectly entered sale'])->assertCreated();
        $this->postJson("{$base}/expenses/{$expense->id}/void", ['reason' => 'Receipt was entered twice'])->assertCreated();
        $this->postJson("{$base}/expenses/{$expense->id}/void", ['reason' => 'Try again'])->assertConflict();

        $this->getJson("{$base}/reports?period=daily&date=".now($business->timezone)->toDateString())
            ->assertOk()
            ->assertJsonPath('data.summary.sales_total', 0)
            ->assertJsonPath('data.summary.payments_total', 0)
            ->assertJsonPath('data.summary.expenses_total', 0);
        $this->assertDatabaseHas('financial_transactions', ['id' => $payment->id, 'status' => 'matched', 'amount' => 3000]);
        $this->assertDatabaseCount('financial_corrections', 3);
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_subscription_status_is_available_to_owner_only_and_tenant_scoped(): void
    {
        [$owner, $business] = $this->createTenant();
        [, $otherBusiness] = $this->createTenant();
        $cashier = User::factory()->create();
        $business->users()->attach($cashier, ['role' => 'cashier']);
        $otherBusiness->users()->attach($owner, ['role' => 'cashier']);

        Sanctum::actingAs($owner);
        $this->getJson("/api/businesses/{$business->id}/subscription")
            ->assertOk()
            ->assertJsonPath('data.plan.key', 'trial')
            ->assertJsonPath('data.status', 'trial')
            ->assertJsonPath('data.paid_plans_configured', false);
        $this->getJson("/api/businesses/{$otherBusiness->id}/subscription")->assertForbidden();

        Sanctum::actingAs($cashier);
        $this->getJson("/api/businesses/{$otherBusiness->id}/subscription")->assertForbidden();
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
