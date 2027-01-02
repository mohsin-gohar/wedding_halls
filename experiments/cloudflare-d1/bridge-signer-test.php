<?php

declare(strict_types=1);

require __DIR__.'/bridge-signer.php';

// Deliberately public synthetic protocol vector. Never use this key in service config.
$headers = RiwajD1BridgeSigner::sign(str_repeat('11', 32), 'scheduler', '/internal/v1/expire-holds',
    '{"limit":10}', 1798910000, str_repeat('22', 16));
if ($headers['X-Riwaj-Signature'] !== '9591e9ce9af1ccbd0bc2b17df786346b39e69177118df81d87143423eb1cf3af') {
    throw new RuntimeException('PHP bridge signature vector mismatch.');
}
try {
    RiwajD1BridgeSigner::sign(str_repeat('11', 32), 'backend', '/internal/v1/expire-holds',
        '{"limit":10}', 1798910000, str_repeat('22', 16));
    throw new RuntimeException('Backend key accepted for scheduler route.');
} catch (InvalidArgumentException) {
    // Required failure.
}
echo "PHP protocol signature and route-scope checks passed.\n";
