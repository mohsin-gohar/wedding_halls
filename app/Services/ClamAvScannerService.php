<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

class ClamAvScannerService
{
    public const EICAR_TEST_STRING = 'X5O!P%@AP[4\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

    /**
     * Scan a file for malware.
     *
     * @return array{clean: bool, status: string, message: string}
     */
    public function scan(UploadedFile|string $file): array
    {
        $filePath = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        $originalName = $file instanceof UploadedFile ? $file->getClientOriginalName() : basename($filePath);

        if (! is_string($filePath) || ! is_file($filePath) || ! is_readable($filePath)) {
            return [
                'clean' => false,
                'status' => 'FILE_UNREADABLE',
                'message' => "The uploaded file '{$originalName}' is missing or unreadable.",
            ];
        }

        $fileSize = File::size($filePath);
        $maxSize = (int) Config::get('services.clamav.max_file_size', 25165824);

        if ($fileSize > $maxSize) {
            return [
                'clean' => false,
                'status' => 'SIZE_EXCEEDED',
                'message' => sprintf(
                    "The uploaded file '%s' (%s MB) exceeds the maximum scanning size limit of %s MB.",
                    $originalName,
                    number_format($fileSize / 1048576, 2),
                    number_format($maxSize / 1048576, 2)
                ),
            ];
        }

        // Always check EICAR standard test signature across all scan modes
        $content = File::get($filePath);
        if (str_contains($content, self::EICAR_TEST_STRING)) {
            $this->quarantineAndLog($filePath, $originalName, 'EICAR-Test-Signature');

            return [
                'clean' => false,
                'status' => 'INFECTED',
                'message' => "Malware signature 'EICAR-Test-Signature' detected in file '{$originalName}'. File quarantined.",
            ];
        }

        $enabled = (bool) Config::get('services.clamav.enabled', false);
        $failClosed = (bool) Config::get('services.clamav.fail_closed', true);
        $mode = (string) Config::get('services.clamav.mode', 'daemon');
        // The new private HTTPS transport always requires a trustworthy verdict.
        $failClosed = $failClosed || $mode === 'https';

        if (! $enabled) {
            return [
                'clean' => true,
                'status' => 'SCANNER_DISABLED',
                'message' => "Malware scanner is disabled in configuration. File '{$originalName}' passed baseline check.",
            ];
        }

        if ($mode === 'mock') {
            if (str_contains($content, 'VIRUS_SIMULATION_PAYLOAD')) {
                $this->quarantineAndLog($filePath, $originalName, 'Simulated-Test-Virus');

                return [
                    'clean' => false,
                    'status' => 'INFECTED',
                    'message' => "Simulated virus signature detected in file '{$originalName}'. File quarantined.",
                ];
            }

            return [
                'clean' => true,
                'status' => 'CLEAN',
                'message' => "File '{$originalName}' scanned clean (mock mode).",
            ];
        }

        // Live ClamAV scanner execution (daemon, socket, or CLI binary)
        try {
            $scanResult = $this->executeClamScan($filePath, $mode);

            if ($scanResult['status'] === 'INFECTED') {
                $signature = (string) ($scanResult['virus'] ?? '');
                if ($signature === 'Heuristics.Limits.Exceeded' || str_starts_with($signature, 'Heuristics.Limits.Exceeded.')) {
                    Log::warning('ClamAV declined to complete a scan within its engine limits.');

                    return [
                        'clean' => false,
                        'status' => 'SCAN_INCOMPLETE',
                        'message' => 'File security scanning could not complete within its limits. Use a smaller or simpler file; this upload was not accepted.',
                    ];
                }

                $this->quarantineAndLog($filePath, $originalName, $scanResult['virus'] ?? 'Unknown-Threat');

                return [
                    'clean' => false,
                    'status' => 'INFECTED',
                    'message' => "Malware signature '{$scanResult['virus']}' detected in file '{$originalName}'. Upload rejected and quarantined.",
                ];
            }

            if ($scanResult['status'] === 'CLEAN') {
                return [
                    'clean' => true,
                    'status' => 'CLEAN',
                    'message' => "File '{$originalName}' passed ClamAV malware scan.",
                ];
            }

            // Scanner error / unreachable
            if ($failClosed) {
                Log::error("ClamAV scanner error on '{$originalName}': ".$scanResult['message']);

                return [
                    'clean' => false,
                    'status' => 'SCANNER_UNAVAILABLE',
                    'message' => 'Malware scanner service is currently unavailable. Upload rejected per fail-closed security policy.',
                ];
            }

            Log::warning("ClamAV scanner unavailable, permitting upload under fail-open fallback for '{$originalName}'.");

            return [
                'clean' => true,
                'status' => 'SCANNER_BYPASSED',
                'message' => 'Malware scanner service unavailable. Upload accepted under fail-open fallback.',
            ];
        } catch (Throwable $e) {
            Log::error("ClamAV execution exception on '{$originalName}': ".$e->getMessage());

            if ($failClosed) {
                return [
                    'clean' => false,
                    'status' => 'SCANNER_ERROR',
                    'message' => "Malware scanner exception: {$e->getMessage()}. Upload rejected per fail-closed security policy.",
                ];
            }

            return [
                'clean' => true,
                'status' => 'SCANNER_BYPASSED',
                'message' => 'Scanner exception bypassed under fail-open policy.',
            ];
        }
    }

    /**
     * Execute scan against ClamAV daemon socket or CLI binary.
     */
    protected function executeClamScan(string $filePath, string $mode): array
    {
        if ($mode === 'https') {
            return app(PrivateClamAvHttpsScanner::class)->scan($filePath);
        }

        if ($mode === 'binary') {
            $binary = (string) Config::get('services.clamav.binary', 'clamdscan');
            $cmd = escapeshellcmd($binary).' --no-summary '.escapeshellarg($filePath);
            $output = [];
            $code = 0;
            @exec($cmd, $output, $code);

            if ($code === 1) { // Exit code 1 indicates virus found
                $virusName = 'ClamAV.Threat';
                foreach ($output as $line) {
                    if (str_contains($line, 'FOUND')) {
                        $parts = explode(':', $line);
                        $virusName = trim(str_replace('FOUND', '', end($parts)));
                    }
                }

                return ['status' => 'INFECTED', 'virus' => $virusName];
            }

            if ($code === 0) {
                return ['status' => 'CLEAN'];
            }

            return ['status' => 'ERROR', 'message' => "Binary execution returned exit code {$code}"];
        }

        if ($mode === 'socket') {
            $path = (string) Config::get('services.clamav.socket', '/var/run/clamav/clamd.ctl');
            if (! str_starts_with($path, '/')) {
                return ['status' => 'ERROR', 'message' => 'ClamAV Unix socket must be an absolute path.'];
            }

            $socket = @stream_socket_client('unix://'.$path, $errno, $errstr, 2.0);
        } elseif ($mode === 'daemon') {
            $host = (string) Config::get('services.clamav.host', '127.0.0.1');
            $port = (int) Config::get('services.clamav.port', 3310);
            $socket = @fsockopen($host, $port, $errno, $errstr, 2.0);
        } else {
            return ['status' => 'ERROR', 'message' => 'Unsupported ClamAV mode.'];
        }

        if (! $socket) {
            return ['status' => 'ERROR', 'message' => "Failed to connect to ClamAV daemon: {$errstr}"];
        }

        try {
            stream_set_timeout($socket, 5);
            $handle = @fopen($filePath, 'rb');
            if (! $handle) {
                return ['status' => 'ERROR', 'message' => 'Could not open file for scanning.'];
            }

            try {
                if (! $this->writeAll($socket, "nINSTREAM\n")) {
                    return ['status' => 'ERROR', 'message' => 'Could not start ClamAV scan.'];
                }

                while (! feof($handle)) {
                    $chunk = fread($handle, 8192);
                    if ($chunk === false || ($chunk === '' && ! feof($handle))) {
                        return ['status' => 'ERROR', 'message' => 'Could not read file for scanning.'];
                    }

                    if ($chunk !== '' && ! $this->writeAll($socket, pack('N', strlen($chunk)).$chunk)) {
                        return ['status' => 'ERROR', 'message' => 'Could not send upload to ClamAV.'];
                    }
                }
            } finally {
                fclose($handle);
            }

            if (! $this->writeAll($socket, pack('N', 0))) {
                return ['status' => 'ERROR', 'message' => 'Could not finish upload to ClamAV.'];
            }

            $response = @fgets($socket, 4096);
        } finally {
            fclose($socket);
        }

        if ($response === false || ! str_ends_with($response, "\n")) {
            return ['status' => 'ERROR', 'message' => 'Incomplete ClamAV daemon response.'];
        }

        $response = rtrim($response, "\r\n");
        if (preg_match('/^stream: (.+) FOUND$/D', $response, $matches) === 1) {
            return ['status' => 'INFECTED', 'virus' => $matches[1]];
        }

        if ($response === 'stream: OK') {
            return ['status' => 'CLEAN'];
        }

        return ['status' => 'ERROR', 'message' => 'Unexpected ClamAV daemon response.'];
    }

    /** @param resource $socket */
    private function writeAll($socket, string $bytes): bool
    {
        while ($bytes !== '') {
            $written = @fwrite($socket, $bytes);
            if ($written === false || $written === 0) {
                return false;
            }

            $bytes = substr($bytes, $written);
        }

        return true;
    }

    /**
     * Quarantine infected file and record security audit log.
     */
    protected function quarantineAndLog(string $filePath, string $originalName, string $virusSignature): void
    {
        $quarantineDir = (string) Config::get('services.clamav.quarantine_dir', storage_path('app/quarantine'));

        if (! File::exists($quarantineDir)) {
            File::makeDirectory($quarantineDir, 0750, true, true);
        }

        $hashName = date('Ymd_His').'_'.hash('sha256', $originalName.microtime()).'.quarantine';
        $quarantinePath = $quarantineDir.'/'.$hashName;

        try {
            File::copy($filePath, $quarantinePath);
            File::put($quarantinePath.'.meta', json_encode([
                'original_name' => $originalName,
                'virus_signature' => $virusSignature,
                'timestamp' => date('Y-m-d H:i:s'),
                'sha256' => hash_file('sha256', $filePath),
            ], JSON_PRETTY_PRINT));
        } catch (Throwable $e) {
            Log::error("Failed to quarantine file '{$originalName}': ".$e->getMessage());
        }

        try {
            AuditLog::log(
                'SYSTEM_MALWARE_DETECTED',
                "Malware signature '{$virusSignature}' detected in file upload '{$originalName}'. Quarantined as {$hashName}.",
                null,
                self::class,
                $virusSignature
            );
        } catch (Throwable) {
            // Ignore audit log error on malware detection
        }

        Log::warning("SECURITY ALERT: Malware '{$virusSignature}' detected in upload '{$originalName}'. Quarantined.");
    }
}
