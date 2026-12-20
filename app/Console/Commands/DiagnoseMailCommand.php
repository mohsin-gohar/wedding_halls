<?php

namespace App\Console\Commands;

use App\Mail\MailDiagnostic;
use App\Support\MailDeliveryPath;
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
        $default = (string) (config('mail.driver') ?? config('mail.default'));
        $mailer = (array) config("mail.mailers.{$default}", []);

        $this->table(['Setting', 'Value'], [
            ['Mailer', $default],
            ['Transport', (string) ($mailer['transport'] ?? 'unknown')],
            ['Host', (string) ($mailer['host'] ?? 'n/a')],
            ['Port', (string) ($mailer['port'] ?? 'n/a')],
            ['Scheme', (string) ($mailer['scheme'] ?? 'auto')],
            ['From address', (string) config('mail.from.address')],
            ['From name', (string) config('mail.from.name')],
        ]);

        $canVerifyDelivery = MailDeliveryPath::isDeliveryOnly($default);
        if (! $canVerifyDelivery) {
            $this->warn("MAIL_MAILER={$default} does not guarantee a delivery transport. Configure direct SMTP or a delivery-only provider.");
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

        if (! $canVerifyDelivery) {
            $this->error('No live test sent: the configured mail path can discard the message or accept it without delivery.');

            return self::FAILURE;
        }

        try {
            if (Mail::to($recipient)->send(new MailDiagnostic) === null) {
                $this->error('The transport did not return an acceptance receipt.');

                return self::FAILURE;
            }

            $this->info("Test message accepted by the [{$default}] mailer for {$recipient}.");
            $this->line('Transport acceptance is not inbox delivery. Confirm receipt in the approved test inbox.');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Mail delivery failed: '.$e->getMessage());

            return self::FAILURE;
        }
    }
}
