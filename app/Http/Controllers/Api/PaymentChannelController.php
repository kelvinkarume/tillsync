<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PaymentChannel;
use App\Services\DarajaCallbackUrl;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Rule;

class PaymentChannelController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $business = $request->attributes->get('currentBusiness');

        return response()->json([
            'data' => $business->paymentChannels()->withCount('financialTransactions')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var Business $business */
        $business = $request->attributes->get('currentBusiness');
        $type = $request->input('type');

        $validated = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('payment_channels', 'name')->where(fn (Builder $query) => $query->where('business_id', $business->id)),
            ],
            'type' => ['required', Rule::in(['mpesa_till', 'mpesa_paybill', 'bank', 'cash'])],
            'account_reference' => [
                'required_if:type,mpesa_till,mpesa_paybill', 'nullable', 'string', 'max:100',
                Rule::unique('payment_channels', 'account_reference')->where(fn (Builder $query) => $query
                    ->where('business_id', $business->id)->where('type', $type)),
            ],
        ]);

        $channel = $business->paymentChannels()->create([...$validated, 'is_active' => true]);

        return response()->json(['data' => $channel->loadCount('financialTransactions')], 201);
    }

    public function update(Request $request, string $business, string $channel): JsonResponse
    {
        /** @var Business $currentBusiness */
        $currentBusiness = $request->attributes->get('currentBusiness');
        /** @var PaymentChannel $paymentChannel */
        $paymentChannel = $currentBusiness->paymentChannels()->whereKey($channel)->firstOrFail();
        $type = $request->input('type', $paymentChannel->type);

        $validated = $request->validate([
            'name' => [
                'sometimes', 'required', 'string', 'max:120',
                Rule::unique('payment_channels', 'name')->ignore($paymentChannel->id)->where(fn (Builder $query) => $query->where('business_id', $currentBusiness->id)),
            ],
            'type' => ['sometimes', 'required', Rule::in(['mpesa_till', 'mpesa_paybill', 'bank', 'cash'])],
            'account_reference' => [
                'sometimes', 'required_if:type,mpesa_till,mpesa_paybill', 'nullable', 'string', 'max:100',
                Rule::unique('payment_channels', 'account_reference')->ignore($paymentChannel->id)->where(fn (Builder $query) => $query
                    ->where('business_id', $currentBusiness->id)->where('type', $type)),
            ],
            'is_active' => ['sometimes', 'required', 'boolean'],
        ]);

        if (isset($validated['type']) && $validated['type'] !== $paymentChannel->type && $paymentChannel->financialTransactions()->exists()) {
            return response()->json(['message' => 'A channel with transaction history cannot change type.'], 409);
        }

        $effectiveReference = $validated['account_reference'] ?? $paymentChannel->account_reference;
        if (isset($validated['type']) && $validated['type'] !== $paymentChannel->type && $effectiveReference !== null) {
            $referenceIsUsed = $currentBusiness->paymentChannels()
                ->where('type', $validated['type'])
                ->where('account_reference', $effectiveReference)
                ->where('payment_channels.id', '<>', $paymentChannel->id)
                ->exists();

            if ($referenceIsUsed) {
                return response()->json([
                    'message' => 'This account reference is already configured for that channel type.',
                    'errors' => ['account_reference' => ['Choose a different account reference.']],
                ], 422);
            }
        }

        $paymentChannel->update($validated);

        return response()->json(['data' => $paymentChannel->refresh()->loadCount('financialTransactions')]);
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
