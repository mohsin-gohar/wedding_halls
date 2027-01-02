<?php
declare(strict_types=1);
require __DIR__.'/session-client.php';
$fail = fn($message) => throw new RuntimeException($message);
$keys = array_map(fn()=>bin2hex(random_bytes(32)),range(1,3));
$id = str_repeat('A',40);
$other = str_repeat('B',40);
$payload = 'Synthetic state only';
$last = null; $rows = []; $counter=0;
$transport = function ($path,$headers,$body) use (&$last,&$rows,&$counter,$fail,$id,$payload) {
    $counter++;
    if ($path !== '/internal/v1/session' || $headers['X-Riwaj-Key-Id'] !== 'session' || str_contains($body,$id) || str_contains($body,$payload)) $fail('Unexpected request body.');
    $q=json_decode($body,true, flags:JSON_THROW_ON_ERROR); $last=$q;
    $key=$q['id'];
    $data=match($q['op']){
        'create'=>isset($rows[$key])?['applied'=>false]:(function()use(&$rows,$key,$q){$rows[$key]=['found'=>true,'version'=>1,'ciphertext'=>$q['ciphertext'],'expiresAt'=>time()+7200];return ['applied'=>true,'version'=>1];})(),
        'read'=>$rows[$key]??['found'=>false],
        'write'=>($rows[$key]['version']??null)!==$q['version']?['applied'=>false]:(function()use(&$rows,$key,$q){$rows[$key]['ciphertext']=$q['ciphertext'];$rows[$key]['version']++;return ['applied'=>true,'version'=>$rows[$key]['version']];})(),
        'rotate'=>(function()use(&$rows,$key,$q){unset($rows[$key]);$rows[$q['newId']]=['found'=>true,'version'=>1,'ciphertext'=>$q['ciphertext'],'expiresAt'=>time()+7200];return ['applied'=>true,'version'=>1];})(),
        'revoke'=>(function()use(&$rows,$key){unset($rows[$key]);return ['applied'=>true];})(),
    };
    return ['status'=>200,'body'=>json_encode(['code'=>'ok','data'=>$data],JSON_THROW_ON_ERROR)];
};
$throws=function($f)use($fail){try{$f();}catch(RuntimeException){return;}$fail('Expected fail-closed exception.');};
$disabled = new RiwajD1SessionClient(false,$transport,...$keys);$throws(fn()=>$disabled->read($id));if($counter!==0)$fail('Disabled adapter called transport.');
$c=new RiwajD1SessionClient(true,$transport,...$keys);
if($c->read($id)!==null || !$c->create($id,$payload) || $c->read($id)!==['payload'=>$payload,'version'=>1])$fail('Session roundtrip failed.');
$key=$last['id'];$original=$rows[$key];$rows[$key]['version']=2;$throws(fn()=>$c->read($id));$rows[$key]=$original;
$bad=base64_decode($rows[$key]['ciphertext']);$bad[15]=chr(ord($bad[15])^1);$rows[$key]['ciphertext']=base64_encode($bad);$throws(fn()=>$c->read($id));$rows[$key]=$original;
if(!$c->write($id,1,'mfa complete')||$c->read($id)!==['payload'=>'mfa complete','version'=>2]||$c->write($id,1,'stale'))$fail('CAS failed.');
if(!$c->rotate($id,2,$other,'regenerated')||$c->read($id)!==null||$c->read($other)!==['payload'=>'regenerated','version'=>1]||!$c->revoke($other)||$c->read($other)!==null)$fail('Rotation/revocation failed.');
$throws(fn()=>$c->create($id,str_repeat('x',8001)));
$unavailable=new RiwajD1SessionClient(true,fn()=>['status'=>503,'body'=>'{}'],...$keys);$throws(fn()=>$unavailable->read($id));
echo "PHP session adapter: AEAD, tamper, version binding, disabled, stale write, rotation, revoke and outage checks passed.\n";
