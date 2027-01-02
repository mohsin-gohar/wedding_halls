<?php

declare(strict_types=1);

require __DIR__.'/principal-client.php';
$called = 0;
$transport = function ($path, $headers, $body) use (&$called) {
    $called++;
    if ($path !== '/internal/v1/authorize-principal' || $headers['X-Riwaj-Key-Id'] !== 'backend'
        || json_decode($body, true, flags: JSON_THROW_ON_ERROR) !== [
            'userId'=>101,'scope'=>'tenant','tenantId'=>'ta','locationId'=>null,'permission'=>'payments.record',
        ]) {
        throw new RuntimeException('Unexpected decision request');
    }
    return ['status'=>200,'body'=>'{"code":"ok","data":{"allowed":true}}'];
};
$allows = fn($enabled,$transport) => RiwajD1PrincipalClient::allows($enabled,$transport,str_repeat('11',32),101,'tenant','ta',null,'payments.record');
if ($allows(false,$transport) || $called !== 0 || !$allows(true,$transport) || $called !== 1) {
    throw new RuntimeException('Default-off or valid response test failed');
}
foreach ([
    ['status'=>503,'body'=>'{"code":"ok","data":{"allowed":true}}'],
    ['status'=>200,'body'=>'{"code":"ok","data":{"allowed":false}}'],
    ['status'=>200,'body'=>'{"code":"ok","data":{"allowed":"true"}}'],
    ['status'=>200,'body'=>'invalid'],
    ['status'=>200,'body'=>'{"code":"ok","data":{"allowed":true,"secret":"unexpected"}}'],
] as $response) {
    if ($allows(true,fn()=>$response)) throw new RuntimeException('Malformed or negative response accepted');
}
if ($allows(true,fn()=>throw new RuntimeException('provider unavailable'))) throw new RuntimeException('Provider outage accepted');
echo "PHP principal adapter default-off and fail-closed tests passed.\n";
