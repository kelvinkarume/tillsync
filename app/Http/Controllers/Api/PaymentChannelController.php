<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PaymentChannel;
use App\Services\DarajaC2bRegistrar;
use App\Services\DarajaCallbackUrl;
use App\Support\DateRange;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PaymentChannelController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $business = $request->attributes->get('currentBusiness');
        $channels = $business->paymentChannels();
        if (! $request->boolean('all')) {
            [$start, $end] = DateRange::forBusiness($request, $business);
            $channels->withCount(['financialTransactions' => fn ($query) => $query->whereBetween('occurred_at', [$start, $end])]);
        } else {
            $channels->withCount('financialTransactions');
        }

        return response()->json([
            'data' => $channels->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request, DarajaC2bRegistrar $daraja, DarajaCallbackUrl $callbackUrl): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $type = $request->input('type');
        $accountReferenceRules = ['required_if:type,mpesa_till,mpesa_paybill', 'nullable', 'string', 'max:100'];
        if (in_array($type, ['mpesa_till', 'mpesa_paybill'], true)) {
            $accountReferenceRules[] = 'regex:/^[0-9]{5,10}$/';
            $accountReferenceRules[] = Rule::unique('payment_channels', 'daraja_shortcode');
        }

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('payment_channels', 'name')->where(fn (Builder $query) => $query->where('business_id', $business->id)),
            ],
            'type' => ['required', Rule::in(['mpesa_till', 'mpesa_paybill', 'bank', 'cash'])],
            'account_reference' => $accountReferenceRules,
        ]);

        $channel = DB::transaction(function () use ($business, $validated) {
            $lockedBusiness = Business::query()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            if (str_starts_with($validated['type'], 'mpesa_') && $lockedBusiness->currency !== 'KES') {
                abort(422, 'M-Pesa channels require KES as the business currency.');
            }

            return $lockedBusiness->paymentChannels()->create([
                ...$validated,
                'daraja_shortcode' => in_array($validated['type'], ['mpesa_till', 'mpesa_paybill'], true) ? $validated['account_reference'] : null,
                'is_active' => true,
            ]);
        });

        if (str_starts_with($channel->type, 'mpesa_')) {
            $channel = $daraja->register($channel, $callbackUrl);
        }

        return response()->json(['data' => $channel->loadCount('financialTransactions')], 201);
    }

    public function registerDarajaCallbacks(
        Request $request,
        string $business,
        string $channel,
        DarajaC2bRegistrar $daraja,
        DarajaCallbackUrl $callbackUrl,
    ): JsonResponse {
        $currentBusiness = $request->attributes->get('currentBusiness');
        $paymentChannel = $currentBusiness->paymentChannels()->whereKey($channel)->firstOrFail();
        $registered = $daraja->register($paymentChannel, $callbackUrl);

        return response()->json([
            'data' => $registered->loadCount('financialTransactions'),
            'message' => $registered->daraja_callback_status === 'registered'
                ? 'Safaricom registered the callback URLs.'
                : ($registered->daraja_callback_error ?? 'Callback registration is incomplete.'),
        ]);
    }

    public function update(Request $request, string $business, string $channel): JsonResponse
    {
        /** @var Business $currentBusiness */
        $currentBusiness = $request->attributes->get('currentBusiness');
        $channelData = DB::transaction(function () use ($request, $currentBusiness, $channel) {
            $lockedBusiness = Business::query()->whereKey($currentBusiness->id)->lockForUpdate()->firstOrFail();
            $paymentChannel = $lockedBusiness->paymentChannels()->whereKey($channel)->lockForUpdate()->firstOrFail();
            $type = $request->input('type', $paymentChannel->type);
            $accountReferenceRules = ['sometimes', 'required_if:type,mpesa_till,mpesa_paybill', 'nullable', 'string', 'max:100'];
            if (in_array($type, ['mpesa_till', 'mpesa_paybill'], true)) {
                $accountReferenceRules[] = 'regex:/^[0-9]{5,10}$/';
                $accountReferenceRules[] = Rule::unique('payment_channels', 'daraja_shortcode')->ignore($paymentChannel->id);
            }

            $validated = $request->validate([
                'name' => [
                    'sometimes', 'required', 'string', 'max:120',
                    Rule::unique('payment_channels', 'name')->ignore($paymentChannel->id)->where(fn (Builder $query) => $query->where('business_id', $lockedBusiness->id)),
                ],
                'type' => ['sometimes', 'required', Rule::in(['mpesa_till', 'mpesa_paybill', 'bank', 'cash'])],
                'account_reference' => $accountReferenceRules,
                'is_active' => ['sometimes', 'required', 'boolean'],
            ]);

            if (str_starts_with($validated['type'] ?? $paymentChannel->type, 'mpesa_') && $lockedBusiness->currency !== 'KES') {
                abort(422, 'M-Pesa channels require KES as the business currency.');
            }

            if (isset($validated['type']) && $validated['type'] !== $paymentChannel->type
                && ($paymentChannel->financialTransactions()->exists() || $paymentChannel->daraja_callback_status === 'registered')) {
                abort(409, 'A channel with transaction history or registered Daraja callbacks cannot change type.');
            }

            if (array_key_exists('account_reference', $validated)
                && $validated['account_reference'] !== $paymentChannel->account_reference
                && $paymentChannel->daraja_callback_status === 'registered') {
                abort(409, 'This shortcode has registered Safaricom callbacks. Create a new channel to connect a different shortcode.');
            }

            $effectiveReference = $validated['account_reference'] ?? $paymentChannel->account_reference;
            $effectiveType = $validated['type'] ?? $paymentChannel->type;
            abort_if(in_array($effectiveType, ['mpesa_till', 'mpesa_paybill'], true) && ! filled($effectiveReference), 422, 'Enter the Till or Paybill shortcode before saving.');
            if (in_array($effectiveType, ['mpesa_till', 'mpesa_paybill'], true) && $effectiveReference !== null) {
                $referenceIsUsed = PaymentChannel::query()
                    ->where('daraja_shortcode', $effectiveReference)
                    ->where('id', '<>', $paymentChannel->id)
                    ->exists();

                if ($referenceIsUsed) {
                    abort(422, 'This account reference is already configured for that channel type.');
                }
            }

            $newType = $validated['type'] ?? $paymentChannel->type;
            $newReference = $validated['account_reference'] ?? $paymentChannel->account_reference;
            $paymentChannel->update([
                ...$validated,
                'daraja_shortcode' => in_array($newType, ['mpesa_till', 'mpesa_paybill'], true) ? $newReference : null,
            ]);

            return $paymentChannel->refresh()->loadCount('financialTransactions');
        });

        return response()->json(['data' => $channelData]);
    }

    public function darajaCallbackUrls(Request $request, string $business, string $channel, DarajaCallbackUrl $callbackUrls): JsonResponse
    {
        $currentBusiness = $request->attributes->get('currentBusiness');
        $paymentChannel = $currentBusiness->paymentChannels()->whereKey($channel)->firstOrFail();

        abort_unless(in_array($paymentChannel->type, ['mpesa_till', 'mpesa_paybill'], true), 422, 'Only M-Pesa channels have Daraja callbacks.');
        abort_unless(filled($paymentChannel->account_reference), 422, 'Set the business shortcode before configuring callbacks.');

        return response()->json([
            'data' => [
                'validation_url' => $callbackUrls->forChannel($paymentChannel)['validation_url'],
                'confirmation_url' => $callbackUrls->forChannel($paymentChannel)['confirmation_url'],
                'short_code' => $paymentChannel->account_reference,
            ],
        ]);
    }
}
