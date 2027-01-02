<?php

namespace App\Services\Experimental;

use App\Models\Hall;
use App\Services\AttributionService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Testing-only guest inquiry persistence; not a production backend. */
final class D1ListingInquiry
{
    public function save(Hall $hall, string $requestKey, string $name, string $phone, ?string $email, string $message): void
    {
        $origin = config('d1_qa.listing_inquiry_origin');
        $key = config('d1_qa.listing_inquiry_signing_key');
        $scopeKey = config('d1_qa.listing_inquiry_scope_key');
        if (! app()->environment('testing') || config('d1_qa.listing_inquiry_enabled') !== true
            || config('app.timezone') !== 'UTC' || auth()->check() || ! Str::isUuid($requestKey)
            || ! in_array(request()->ip(), ['127.0.0.1', '::1'], true)
            || ($email !== null && ! preg_match('/^[^\s@]+@[^\s@]+\.test$/iD', $email))
            || ! is_string($origin) || ! preg_match('#^http://127\.0\.0\.1:([1-9][0-9]{0,4})$#D', $origin, $match)
            || (int) $match[1] > 65535 || ! is_string($key) || ! preg_match('/^[a-fA-F0-9]{64}$/D', $key)
            || ! is_string($scopeKey) || ! preg_match('/^[a-fA-F0-9]{64}$/D', $scopeKey)
            || hash_equals(strtolower($key), strtolower($scopeKey))) {
            throw new RuntimeException('Inquiry QA not available.');
        }

        try {
            require_once base_path('experiments/cloudflare-d1/bridge-signer.php');
            // Same normalized session attribution used by recordLead; never accept
            // actor/tenant/attribution or request scope from editable form fields.
            $current = app(AttributionService::class)->current();
            $attribution = [];
            foreach (['source','referral_code','utm_source','utm_medium','utm_campaign','utm_term','utm_content','landing_page','referrer'] as $field) {
                $attribution[$field] = $current[$field] ?? null;
            }
            foreach (['first_touch','last_touch'] as $field) {
                $attribution[$field] = (object) $current[$field];
            }
            foreach (['first_touched_at','last_touched_at'] as $field) {
                $attribution[$field] = isset($current[$field])
                    ? \Illuminate\Support\Carbon::parse($current[$field])->utc()->format('Y-m-d H:i:s')
                    : null;
            }

            $path = '/internal/v1/listing-inquiry';
            $body = json_encode([
                'requestKey' => $requestKey,
                'scope' => hash_hmac('sha256', 'riwaj-inquiry-v1:'.session()->getId(), hex2bin($scopeKey)),
                'hallId' => (string) $hall->getKey(),
                'tenantId' => (string) $hall->tenant_id,
                'name' => $name, 'phone' => $phone, 'email' => $email, 'message' => $message,
                'ip' => request()->ip(), 'attribution' => $attribution,
            ], JSON_THROW_ON_ERROR);
            $headers = \RiwajD1BridgeSigner::sign($key, 'backend', $path, $body, time(), bin2hex(random_bytes(16)));
            $response = Http::withHeaders($headers)->withOptions(['allow_redirects'=>false,'proxy'=>''])
                ->connectTimeout(1)->timeout(3)->withBody($body, 'application/json')->post($origin.$path);
            $json = $response->status() === 200 && strlen($response->body()) <= 1024 ? $response->json() : null;
            $data = is_array($json) && count($json) === 2 && ($json['code'] ?? null) === 'ok' ? ($json['data'] ?? null) : null;
            if (! is_array($data) || count($data) !== 3 || ($data['saved'] ?? null) !== true
                || ! is_string($data['inquiryId'] ?? null) || ! Str::isUuid($data['inquiryId'])
                || ! is_bool($data['replayed'] ?? null)) {
                throw new RuntimeException();
            }
        } catch (Throwable) {
            // Unknown outcome must retain the same idempotency key and form state.
            // Never report or log transport errors that may include inquiry data.
            throw new RuntimeException('Inquiry could not be confirmed.');
        }
    }
}
