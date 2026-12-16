<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * EasyKash Direct Pay (hosted payment page), step 63. Documentation: easykash.gitbook.io/easykash-apis-documentation
 * → Direct Payment (Hosted): Pay API, Callback Service (+ verification) and Payment Inquiry.
 *
 *   createLink()  POST {base}/api/directpayv1/pay, header "authorization: <API key>": returns the EasyKash page to send
 *                 the guest to. "amount" is in "currency" (EGP, USD, …), so an EGP booking is charged the EGP
 *                 figure the guest saw, never converted again by EasyKash.
 *   inquire()     POST {base}/api/cash-api/inquire {customerReference}: status NEW, PAID, FAILED, EXPIRED, CANCELED,
 *                 REFUNDED, DELIVERED. Used when the guest comes back, since the redirect's own "status" is for
 *                 display only.
 *   verify()      the callback's signatureHash: HMAC-SHA512 (hex) with the HMAC secret of ProductCode, Amount,
 *                 ProductType, PaymentMethod, status, easykashRef and customerReference joined with nothing between.
 *
 * Off (enabled() false) until both the API key and the HMAC secret are set (config services.easykash).
 */
class EasyKash
{
    public const SIGNED_FIELDS = ['ProductCode', 'Amount', 'ProductType', 'PaymentMethod', 'status', 'easykashRef', 'customerReference'];

    public function enabled(): bool
    {
        return filled(config('services.easykash.api_key')) && filled(config('services.easykash.hmac_secret'));
    }

    /**
     * @param  array{amount: float, currency: string, name: string, email: string, mobile: string, redirectUrl: string, customerReference: string}  $payment
     * @return string the EasyKash page for the guest
     *
     * @throws RuntimeException when EasyKash refuses or can't be reached
     */
    public function createLink(array $payment): string
    {
        $body = $payment + array_filter([
            'paymentOptions' => config('services.easykash.payment_options') ?: null,
            'cashExpiry' => (int) config('services.easykash.cash_expiry_hours') ?: null,
        ]);

        $response = $this->client()->post('/api/directpayv1/pay', $body);
        $url = $response->json('redirectUrl');

        if (! $response->successful() || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new RuntimeException('EasyKash pay link refused (HTTP '.$response->status().'): '.mb_substr($response->body(), 0, 500));
        }

        return $url;
    }

    /**
     * @return array<string, mixed>|null EasyKash's record of the payment (status, Amount, PaymentMethod, easykashRef,
     *                                   …), null when it doesn't answer or doesn't know the reference
     */
    public function inquire(string $customerReference): ?array
    {
        try {
            $response = $this->client()->post('/api/cash-api/inquire', ['customerReference' => $customerReference]);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        return $response->successful() && is_array($response->json()) ? $response->json() : null;
    }

    /** The callback is from EasyKash: its signatureHash matches the HMAC of the signed fields. */
    public function verify(array $payload): bool
    {
        $secret = (string) config('services.easykash.hmac_secret');
        $signature = $payload['signatureHash'] ?? null;
        if ($secret === '' || ! is_string($signature) || $signature === '') {
            return false;
        }

        return hash_equals(self::signature($payload, $secret), strtolower($signature));
    }

    /** HMAC-SHA512 (hex) of the signed fields in their order, as EasyKash computes signatureHash. */
    public static function signature(array $payload, string $secret): string
    {
        $data = implode('', array_map(fn (string $field) => (string) ($payload[$field] ?? ''), self::SIGNED_FIELDS));

        return hash_hmac('sha512', $data, $secret);
    }

    private function client(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.easykash.base_url'), '/'))
            ->withHeaders(['authorization' => (string) config('services.easykash.api_key')])
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('services.easykash.timeout', 15));
    }
}
