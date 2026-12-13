<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
function sa_api_out(int $http,string $code,array $result=[]): void {
  http_response_code($http);
  echo json_encode(array_merge(['ok'=>$http<400,'code'=>$code],$result),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
  exit;
}
if(($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');sa_api_out(405,'method_not_allowed');}
// Only trust server-side TLS indicators, never client-provided forwarded headers.
if(!in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true) && (string)($_SERVER['SERVER_PORT']??'')!=='443' && strtolower((string)($_SERVER['REQUEST_SCHEME']??''))!=='https')sa_api_out(403,'https_required');
if((int)($_SERVER['CONTENT_LENGTH']??0)>1500000)sa_api_out(413,'request_too_large');
$auth=(string)($_SERVER['HTTP_AUTHORIZATION']??($_SERVER['REDIRECT_HTTP_AUTHORIZATION']??''));
if(!preg_match('/^Bearer ([a-fA-F0-9]{64})$/D',$auth,$m))sa_api_out(401,'invalid_token');
if(!is_file(dirname(__DIR__).'/installed.flag'))sa_api_out(503,'not_installed');
$cfg=include dirname(__DIR__).'/config.php';
require dirname(__DIR__).'/class/simpleark.php';
try{
  $service=new SimpleArk($cfg);
  if(!$service->apiAuthorized($m[1]))sa_api_out(401,'invalid_token');
  $body=file_get_contents('php://input',false,null,0,1500001);
  if($body===false || strlen($body)>1500000)sa_api_out(413,'request_too_large');
  $input=json_decode($body,true,16);
  if(!is_array($input)||$input===array_values($input))sa_api_out(400,'invalid_json');
  if(!is_string($input['naan']??null)||!is_string($input['action']??null))sa_api_out(400,'invalid_request');
  $naan=$input['naan'];
  if(!preg_match('/^[0-9]{5}$/D',$service->apiNaan()))sa_api_out(409,'naan_not_configured');
  if($naan!==$service->apiNaan())sa_api_out(403,'naan_mismatch');
  $action=$input['action'];
  $items=0;
  if(in_array($action,['sync','import_bindings'],true)){
    if(!is_array($input['bindings']??null)||count($input['bindings'])<1||count($input['bindings'])>500)sa_api_out(422,'invalid_batch');
    $items=count($input['bindings']);
  }elseif(in_array($action,['mint','mint_v2'],true))$items=1;
  $service->apiAdmit($items);
  if($action==='check')sa_api_out(200,'connected',['naan'=>$naan,'formats'=>['modern','classic'],'protocol'=>2,'mode'=>$service->apiMode()]);
  if($action==='import_bindings')sa_api_out(200,'imported',$service->apiImportBindings($input['bindings']??[]));
  if($action==='sync')sa_api_out(200,'synced',$service->apiImportBindings($input['bindings']??[],true));
  if($action==='mint_v2')sa_api_out(200,'minted',$service->apiMint($input));
  if($action==='mint' && $service->apiIsLegacy())sa_api_out(200,'minted',$service->apiMint($input));
  sa_api_out(400,'invalid_action');
}catch(InvalidArgumentException $e){sa_api_out(422,'invalid_request',['message'=>$e->getMessage()]);}
catch(PDOException $e){
  $sqliteCode=(int)($e->errorInfo[1]??0);
  if(in_array($sqliteCode & 255,[5,6],true)){header('Retry-After: 5');sa_api_out(503,'storage_busy');}
  error_log('[Simple ARK API] storage error code='.$sqliteCode);
  sa_api_out(500,'storage_error');
}
catch(Throwable $e){
  $code=(int)$e->getCode();
  if(in_array($code,[401,409,429,503],true)){
    if($code===429||$code===503)header('Retry-After: '.($code===429?'60':'5'));
    sa_api_out($code,[401=>'invalid_token',409=>'assignment_conflict',429=>'rate_limited',503=>'service_busy'][$code]);
  }
  error_log('[Simple ARK API] '.get_class($e).' code='.$code);
  sa_api_out(500,'operation_failed');
}
