<?php

namespace App\Services;

use App\Models\LeadAttribution;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Server-side first/last-touch attribution.
 *
 * Browser-supplied form fields cannot override session attribution. Query
 * attribution is accepted only by the middleware while capturing a real GET
 * request, then normalised, truncated and persisted server-side.
 */
class AttributionService
{
    public const SESSION_KEY = 'riwaj.attribution';

    public const UTM_KEYS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    public function captureRequest(Request $request): void
    {
        if (! $request->isMethod('GET')) {
            return;
        }

        $query = $request->query();
        $hasAttribution = false;

        foreach ([...self::UTM_KEYS, 'ref', 'referral', 'referral_code', 'source'] as $key) {
            if (filled($query[$key] ?? null)) {
                $hasAttribution = true;
                break;
            }
        }

        $session = $request->session();
        $state = (array) $session->get(self::SESSION_KEY, []);
        $touch = $this->touchFromRequest($request);

        // Original referral/UTM links must not be erased by later plain visits.
        if ($state === []) {
            $state['first_touch'] = $touch;
            $state['first_touched_at'] = now()->toIso8601String();
            $session->put(self::SESSION_KEY, $state);
        }

        if ($hasAttribution) {
            $state['last_touch'] = $touch;
            $state['last_touched_at'] = now()->toIso8601String();
            $session->put(self::SESSION_KEY, $state);
        }

        $referralCode = $this->normalizeReferralCode((string) (
            $query['ref']
            ?? $query['referral']
            ?? $query['referral_code']
            ?? $state['referral_code']
            ?? ''
        ));

        if ($referralCode !== null) {
            $state['referral_code'] = $referralCode;
            $session->put(self::SESSION_KEY, $state);
        }
    }

    /** @return array<string, mixed> */
    public function current(?string $explicitReferralCode = null): array
    {
        $session = request()->hasSession() ? request()->session() : null;
        $state = $session ? (array) $session->get(self::SESSION_KEY, []) : [];
        $firstTouch = (array) ($state['first_touch'] ?? $this->touchFromRequest(request()));
        $lastTouch = (array) ($state['last_touch'] ?? $firstTouch);
        $referralCode = $this->normalizeReferralCode(
            $explicitReferralCode
            ?: (string) ($state['referral_code'] ?? $lastTouch['referral_code'] ?? $firstTouch['referral_code'] ?? '')
        );

        $utm = [];
        foreach (self::UTM_KEYS as $key) {
            $utm[$key] = $this->clean($lastTouch[$key] ?? $firstTouch[$key] ?? null, 150);
        }

        return [
            ...$utm,
            'referral_code' => $referralCode,
            'landing_page' => $this->clean($firstTouch['landing_page'] ?? $lastTouch['landing_page'] ?? null, 2048),
            'original_landing_page' => $this->clean($firstTouch['landing_page'] ?? null, 2048),
            'referrer' => $this->clean($lastTouch['referrer'] ?? $firstTouch['referrer'] ?? null, 2048),
            'first_touch' => $this->cleanTouch($firstTouch),
            'last_touch' => $this->cleanTouch($lastTouch),
            'first_touched_at' => $state['first_touched_at'] ?? null,
            'last_touched_at' => $state['last_touched_at'] ?? null,
            'source' => $this->clean($lastTouch['source'] ?? $firstTouch['source'] ?? null, 80),
        ];
    }

    /** @param array<string, mixed> $extra */
    public function recordLead(string $leadType, string $leadId, array $extra = []): LeadAttribution
    {
        $attribution = $this->current();
        $now = Carbon::now();

        return LeadAttribution::query()->updateOrCreate(
            ['lead_type' => $this->clean($leadType, 60), 'lead_id' => $this->clean($leadId, 80)],
            [
                'user_id' => $extra['user_id'] ?? auth()->id(),
                'tenant_id' => $extra['tenant_id'] ?? null,
                'source' => $attribution['source'] ?? ($extra['source'] ?? null),
                'referral_code' => $attribution['referral_code'],
                'utm_source' => $attribution['utm_source'],
                'utm_medium' => $attribution['utm_medium'],
                'utm_campaign' => $attribution['utm_campaign'],
                'utm_term' => $attribution['utm_term'],
                'utm_content' => $attribution['utm_content'],
                'landing_page' => $attribution['landing_page'],
                'referrer' => $attribution['referrer'],
                'first_touch' => $attribution['first_touch'],
                'last_touch' => $attribution['last_touch'],
                'first_touched_at' => $attribution['first_touched_at'] ?? $now,
                'last_touched_at' => $attribution['last_touched_at'] ?? $now,
                'converted_at' => $extra['converted_at'] ?? null,
            ]
        );
    }

    public function normalizeReferralCode(?string $code): ?string
    {
        $code = mb_strtoupper(trim((string) $code));
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if ($code === '' || ! preg_match('/^[A-Z0-9-]{4,32}$/', $code)) {
            return null;
        }

        return $code;
    }

    /** @return array<string, mixed> */
    private function touchFromRequest(Request $request): array
    {
        $query = $request->query();
        $referralCode = $this->normalizeReferralCode((string) ($query['ref'] ?? $query['referral'] ?? $query['referral_code'] ?? ''));
        $source = $this->clean($query['source'] ?? $query['utm_source'] ?? null, 80);

        return [
            'landing_page' => $this->safeLandingPage($request),
            'referrer' => $this->clean($request->headers->get('referer'), 2048),
            'referral_code' => $referralCode,
            'source' => $source,
            ...$this->queryAttribution($query),
        ];
    }

    /** @param array<string, mixed> $query @return array<string, string|null> */
    private function queryAttribution(array $query): array
    {
        $result = [];
        foreach (self::UTM_KEYS as $key) {
            $result[$key] = $this->clean($query[$key] ?? null, 150);
        }

        return $result;
    }

    /** @param array<string, mixed> $touch @return array<string, mixed> */
    private function cleanTouch(array $touch): array
    {
        return Arr::only($touch, [
            'landing_page', 'referrer', 'referral_code', 'source',
            ...self::UTM_KEYS,
        ]);
    }

    private function safeLandingPage(Request $request): string
    {
        // Keep original landing location but never persist query secrets.
        $path = '/'.ltrim($request->path(), '/');
        $safeQuery = array_intersect_key($request->query(), array_flip([...self::UTM_KEYS, 'ref', 'referral', 'referral_code', 'source']));
        $queryString = http_build_query($safeQuery);

        return mb_substr($path.($queryString !== '' ? '?'.$queryString : ''), 0, 2048);
    }

    private function clean(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
