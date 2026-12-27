<?php

namespace Tests\Feature;

use App\Services\ClamAvScannerService;
use Illuminate\Support\Facades\File;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClamAvScanLimitTest extends TestCase
{
    public static function limits(): array
    {
        return [
            'exact refusal fail closed' => ['Heuristics.Limits.Exceeded', true],
            'qualified refusal fail closed' => ['Heuristics.Limits.Exceeded.MaxFileSize', true],
            'exact refusal fail open' => ['Heuristics.Limits.Exceeded', false],
            'qualified refusal fail open' => ['Heuristics.Limits.Exceeded.MaxScanSize', false],
        ];
    }

    #[DataProvider('limits')]
    public function test_engine_limit_is_refused_without_malware_quarantine(string $signature, bool $failClosed): void
    {
        $path = tempnam(sys_get_temp_dir(), 'riwaj-scan-limit-');

        try {
            File::put($path, 'Harmless scanning limit fixture.');
            config(['services.clamav.enabled' => true, 'services.clamav.mode' => 'daemon', 'services.clamav.fail_closed' => $failClosed]);

            $scanner = Mockery::mock(ClamAvScannerService::class)->makePartial()->shouldAllowMockingProtectedMethods();
            $scanner->shouldReceive('executeClamScan')->once()->with($path, 'daemon')->andReturn(['status' => 'INFECTED', 'virus' => $signature]);
            $scanner->shouldNotReceive('quarantineAndLog');

            $result = $scanner->scan($path);
            $this->assertFalse($result['clean']);
            $this->assertSame('SCAN_INCOMPLETE', $result['status']);
            $this->assertStringContainsString('not accepted', $result['message']);
        } finally {
            File::delete($path);
        }
    }
}
