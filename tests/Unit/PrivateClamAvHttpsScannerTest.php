<?php

namespace Tests\Unit;

use App\Rules\ClamAvClean;
use App\Services\ClamAvScannerService;
use App\Services\PrivateClamAvHttpsScanner;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class PrivateClamAvHttpsScannerTest extends TestCase
{
    private const URL = 'https://scanner.example.test/scan';

    private const TOKEN = 'synthetic-only-scanner-test-token-never-a-real-secret';

    private const CONTENT = 'Synthetic upload for private scanner tests.';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.clamav.enabled' => true,
            'services.clamav.mode' => 'https',
            'services.clamav.https_url' => self::URL,
            'services.clamav.https_token' => self::TOKEN,
            'services.clamav.fail_closed' => true,
        ]);
        Http::preventStrayRequests();
    }

    private function syntheticUpload(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('filename-not-sent.txt', self::CONTENT);
    }

    private function scanSynthetic(): array
    {
        $upload = $this->syntheticUpload();

        return app(PrivateClamAvHttpsScanner::class)->scan($upload->getRealPath());
    }

    public function test_exact_authenticated_body_and_bound_clean_verdict(): void
    {
        Http::fake([
            self::URL => fn (Request $request) => Http::response([
                'status' => 'CLEAN',
                'sha256' => hash('sha256', $request->body()),
            ]),
        ]);

        $this->assertTrue(ClamAvClean::verifiedScannerConfigured());
        $this->assertSame(['status' => 'CLEAN'], $this->scanSynthetic());
        Http::assertSent(fn (Request $request) => $request->url() === self::URL
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer '.self::TOKEN)
            && $request->hasHeader('Content-Type', 'application/octet-stream')
            && $request->body() === self::CONTENT);
        Http::assertSentCount(1);
    }

    public function test_untrusted_http_redirect_body_never_counts_as_success(): void
    {
        Http::fake([
            self::URL => Http::response(
                ['status' => 'CLEAN', 'sha256' => hash('sha256', self::CONTENT)],
                302,
                ['Location' => 'https://unapproved.example.test/scan']
            ),
        ]);

        $this->assertSame('ERROR', $this->scanSynthetic()['status']);
        Http::assertSentCount(1);
    }

    public function test_response_must_match_exact_uploaded_bytes_and_small_schema(): void
    {
        Http::fake([
            self::URL => Http::response([
                'status' => 'CLEAN',
                'sha256' => str_repeat('0', 64),
            ]),
        ]);

        $this->assertSame('ERROR', $this->scanSynthetic()['status']);
        Http::assertSentCount(1);
    }

    public function test_oversized_response_is_rejected(): void
    {
        Http::fake([
            self::URL => Http::response(str_repeat(' ', 2048), 200, ['Content-Type' => 'application/json']),
        ]);

        $this->assertSame('ERROR', $this->scanSynthetic()['status']);
        Http::assertSentCount(1);
    }

    public function test_worker_limit_exceeded_is_not_infected_or_clean_at_the_application_boundary(): void
    {
        Http::fake([
            self::URL => Http::response([
                'status' => 'SCAN_INCOMPLETE',
                'sha256' => hash('sha256', self::CONTENT),
            ]),
        ]);

        $result = app(ClamAvScannerService::class)->scan($this->syntheticUpload());
        $this->assertSame('SCAN_INCOMPLETE', $result['status']);
        $this->assertFalse($result['clean']);
        Http::assertSentCount(1);
    }

    public function test_explicit_detection_is_distinct_and_never_trusts_remote_error_strings(): void
    {
        Http::fake([
            self::URL => Http::response([
                'status' => 'INFECTED',
                'sha256' => hash('sha256', self::CONTENT),
            ]),
        ]);

        $this->assertSame(['status' => 'INFECTED', 'virus' => 'Private-ClamAV-Detection'], $this->scanSynthetic());
        Http::assertSentCount(1);
    }

    public function test_offline_https_never_bypasses_security_even_if_fail_open_configured(): void
    {
        config(['services.clamav.fail_closed' => false]);
        Http::fake([
            self::URL => Http::failedConnection(),
        ]);

        $result = app(ClamAvScannerService::class)->scan($this->syntheticUpload());
        $this->assertSame('SCANNER_UNAVAILABLE', $result['status']);
        $this->assertFalse($result['clean']);
        $this->assertStringNotContainsString(self::TOKEN, $result['message']);
    }

    public function test_http_bad_paths_and_weak_or_missing_tokens_are_rejected_without_request(): void
    {
        Http::fake();
        foreach ([
            ['http://scanner.example.test/scan', self::TOKEN],
            ['https://user:password@scanner.example.test/scan', self::TOKEN],
            ['https://scanner.example.test/scan?redirect=1', self::TOKEN],
            ['https://scanner.example.test/other', self::TOKEN],
            [self::URL, null],
            [self::URL, 'short'],
            [self::URL, self::TOKEN."\n"],
        ] as [$url, $token]) {
            config([
                'services.clamav.https_url' => $url,
                'services.clamav.https_token' => $token,
            ]);

            $this->assertFalse(ClamAvClean::verifiedScannerConfigured());
            $this->assertSame('ERROR', $this->scanSynthetic()['status']);
        }

        Http::assertNothingSent();
    }
}
