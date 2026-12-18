<?php

namespace App\Http\Controllers;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ReadinessController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $cacheKey = 'ops-readiness:'.Str::uuid();
        $storagePath = 'healthchecks/'.Str::uuid().'.txt';
        $cacheWritten = false;
        $fileWritten = false;

        try {
            // Probe limits must not depend on the database/cache being checked.
            // Deployments with multiple web nodes should also limit at the edge.
            $limiter = new RateLimiter(Cache::store('file'));
            $limitKey = 'ops-readiness-limit:'.sha1((string) $request->ip());
            if ($limiter->tooManyAttempts($limitKey, config('rate-limits.readiness_per_minute', 60))) {
                return response()->json(['status' => 'rate_limited'], 429)
                    ->header('Retry-After', (string) $limiter->availableIn($limitKey));
            }
            $limiter->hit($limitKey, 60);

            DB::select('SELECT 1');

            $cacheWritten = Cache::put($cacheKey, 'ok', 5);
            if (! $cacheWritten || Cache::get($cacheKey) !== 'ok') {
                throw new RuntimeException('Shared cache readiness check failed.');
            }

            $lock = Cache::store(config('booking.lock_store'))->lock($cacheKey, 5);
            if (! $lock->get() || ! $lock->release()) {
                throw new RuntimeException('Booking lock store readiness check failed.');
            }

            $disk = Storage::disk('local');
            $fileWritten = $disk->put($storagePath, 'ok');
            if (! $fileWritten || $disk->get($storagePath) !== 'ok') {
                throw new RuntimeException('Private filesystem readiness check failed.');
            }

            return response()->json(['status' => 'ready']);
        } catch (Throwable $exception) {
            error_log('Readiness check failed: '.get_class($exception));

            return response()->json(['status' => 'not_ready'], 503);
        } finally {
            try {
                if ($cacheWritten) {
                    Cache::forget($cacheKey);
                }
            } catch (Throwable) {
                // The probe key already expires.
            }

            try {
                if ($fileWritten) {
                    Storage::disk('local')->delete($storagePath);
                }
            } catch (Throwable) {
                // Do not expose cleanup details to the health-check client.
            }
        }
    }
}
