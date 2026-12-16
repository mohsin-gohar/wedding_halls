<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class LoadTestSimulationCommandTest extends TestCase
{
    public function test_load_test_simulation_command_executes_successfully(): void
    {
        $exitCode = Artisan::call('perf:load-test', [
            '--concurrency' => 100,
            '--scenarios' => 'all',
        ]);

        $this->assertEquals(0, $exitCode);
        $output = Artisan::output();
        $this->assertStringContainsString('Riwaj Grand — High-Concurrency Performance Engine', $output);
        $this->assertStringContainsString('LOAD TEST BENCHMARK RESULTS', $output);
    }
}
