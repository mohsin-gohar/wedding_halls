<?php

namespace App\Console\Commands;

use App\Mail\MailDiagnostic;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DiagnoseMailCommand extends Command
{
    protected $signature = 'mail:diagnose
                            {--send= : Recipient address for a live test message}';

    protected $description = 'Show the active mail configuration and optionally send a test message';

    public function handle(): int
    {
        $default = (string) config('mail.default');
        $mailer = (array) config("mail.mailers.{$default}", []);

        $this->table(['Setting', 'Value'], [
            ['Mailer', $default],
            ['Transport', (string) ($mailer['transport'] ?? 'unknown')],
            ['Host', (string) ($mailer['host'] ?? 'n/a')],
            ['Port', (string) ($mailer['port'] ?? 'n/a')],
            ['Encryption', (string) ($mailer['encryption'] ?? $mailer['scheme'] ?? 'n/a')],
            ['From address', (string) config('mail.from.address')],
            ['From name', (string) config('mail.from.name')],
        ]);

        if (in_array($default, ['log', 'array'], true)) {
            $this->warn("MAIL_MAILER={$default} does not deliver real email. Configure SMTP (or a transactional provider) for production.");
        }

        $recipient = $this->option('send');

        if (! is_string($recipient) || $recipient === '') {
            $this->line('No test message sent. Re-run with --send=you@example.com to verify live delivery.');

            return self::SUCCESS;
        }

        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $this->error("Invalid recipient address: {$recipient}");

            return self::FAILURE;
        }

        try {
            Mail::to($recipient)->send(new MailDiagnostic);

            $this->info("Test message accepted by the [{$default}] mailer for {$recipient}.");
            $this->line('If it does not arrive, check the provider dashboard, spam folder, and application logs.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Mail delivery failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
