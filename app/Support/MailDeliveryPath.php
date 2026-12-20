<?php

namespace App\Support;

use Illuminate\Support\ConfigurationUrlParser;
use InvalidArgumentException;

class MailDeliveryPath
{
    /**
     * Whether acceptance can be attributed to a delivery transport.
     * A failover/round-robin return value does not identify which child sent it.
     *
     * @param  list<string>  $visited
     */
    public static function isDeliveryOnly(string $mailer, array $visited = []): bool
    {
        if ($mailer === '' || in_array($mailer, $visited, true)) {
            return false;
        }

        $legacy = config('mail.driver');
        $config = $legacy ? config('mail', []) : config("mail.mailers.{$mailer}", []);
        if (! is_array($config)) {
            return false;
        }

        if (isset($config['url'])) {
            try {
                $parsed = (new ConfigurationUrlParser)->parseConfiguration($config);
                $config = array_merge($config, $parsed);
                $config['transport'] = $parsed['driver'] ?? null;
            } catch (InvalidArgumentException) {
                return false;
            }
        }
        $transport = $config['transport'] ?? $legacy;

        if (in_array($transport, ['smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true)) {
            return true;
        }

        if (! in_array($transport, ['failover', 'roundrobin'], true)
            || empty($config['mailers']) || ! is_array($config['mailers'])) {
            return false;
        }

        $visited[] = $mailer;
        foreach ($config['mailers'] as $child) {
            if (! is_string($child) || ! self::isDeliveryOnly($child, $visited)) {
                return false;
            }
        }

        return true;
    }
}
