<?php

namespace Tests\Feature;

use App\Services\ClamAvScannerService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ClamAvDaemonTransportTest extends TestCase
{
    public static function replies(): array
    {
        return [
            'clean Unix stream' => ['socket', "stream: OK\n", 'CLEAN'],
            'clean TCP stream' => ['daemon', "stream: OK\n", 'CLEAN'],
            'error is not a clean verdict' => ['daemon', "stream: failure (not OK) ERROR\n", 'SCANNER_UNAVAILABLE'],
            'engine scan limit TCP' => ['daemon', "stream: Heuristics.Limits.Exceeded.MaxFileSize FOUND\n", 'SCAN_INCOMPLETE'],
            'engine scan limit Unix' => ['socket', "stream: Heuristics.Limits.Exceeded FOUND\n", 'SCAN_INCOMPLETE'],
            'truncated reply' => ['daemon', 'stream: OK', 'SCANNER_UNAVAILABLE'],
        ];
    }

    #[DataProvider('replies')]
    public function test_clamd_instream_transport(string $mode, string $reply, string $expectedStatus): void
    {
        if ($mode === 'socket' && ! in_array('unix', stream_get_transports(), true)) {
            $this->markTestSkipped('Unix stream sockets are not supported on this host.');
        }

        $file = tempnam(sys_get_temp_dir(), 'rg-clamav-');
        $socketPath = $file.'.sock';
        $payload = str_repeat('benign upload fixture ', 500);
        file_put_contents($file, $payload);

        $fixture = <<<'FIXTURE'
            function readExactly($handle, int $length): string
            {
                $data = '';
                while (strlen($data) < $length) {
                    $chunk = fread($handle, $length - strlen($data));
                    if ($chunk === false || $chunk === '') {
                        exit(2);
                    }
                    $data .= $chunk;
                }

                return $data;
            }

            $server = stream_socket_server($argv[1]);
            echo stream_socket_get_name($server, false), "\n";
            fflush(STDOUT);
            $client = stream_socket_accept($server, 5);
            if (! $client || fgets($client) !== "nINSTREAM\n") {
                exit(3);
            }

            stream_set_timeout($client, 5);
            $data = '';
            while ($size = unpack('N', readExactly($client, 4))[1]) {
                if ($size > 8192) {
                    exit(4);
                }
                $data .= readExactly($client, $size);
            }
            if (hash('sha256', $data) !== $argv[2]) {
                exit(5);
            }
            fwrite($client, base64_decode($argv[3]));
            fclose($client);
            fclose($server);
            FIXTURE;

        $endpoint = $mode === 'socket' ? 'unix://'.$socketPath : 'tcp://127.0.0.1:0';
        $daemon = new Process([PHP_BINARY, '-r', $fixture, $endpoint, hash('sha256', $payload), base64_encode($reply)]);
        $daemon->setTimeout(10);

        try {
            if ($mode === 'socket') {
                $probe = @stream_socket_server($endpoint, $errno, $error);
                if (! $probe && preg_match('/not permitted|permission denied/i', $error)) {
                    $this->markTestSkipped('The execution sandbox does not permit Unix socket creation.');
                }
                $this->assertIsResource($probe, $error);
                fclose($probe);
                unlink($socketPath);
            }

            $daemon->start();
            $this->assertTrue($daemon->waitUntil(fn ($type, $output) => $type === Process::OUT && str_contains($output, "\n")));
            config([
                'services.clamav.enabled' => true,
                'services.clamav.fail_closed' => true,
                'services.clamav.mode' => $mode,
                'services.clamav.socket' => $socketPath,
                'services.clamav.host' => '127.0.0.1',
                'services.clamav.port' => $mode === 'daemon' ? (int) substr(strrchr(trim($daemon->getOutput()), ':'), 1) : 0,
            ]);

            $result = app(ClamAvScannerService::class)->scan($file);

            $this->assertSame(0, $daemon->wait(), $daemon->getOutput().$daemon->getErrorOutput());
            $this->assertSame($expectedStatus, $result['status']);
            $this->assertSame($expectedStatus === 'CLEAN', $result['clean']);
        } finally {
            $daemon->stop(0);
            if (file_exists($socketPath)) {
                unlink($socketPath);
            }
            unlink($file);
        }
    }
}
