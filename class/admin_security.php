<?php
function sa_admin_session(): void {
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    $secure=(!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off') || ($_SERVER['SERVER_PORT']??'')==='443';
    session_set_cookie_params(['lifetime'=>0,'path'=>rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME']??'/')),'/').'/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
    if(!isset($_SESSION['sa_csrf'])) $_SESSION['sa_csrf']=bin2hex(random_bytes(32));
    if(($_SERVER['REQUEST_METHOD']??'')==='POST' && (!is_string($_POST['sa_csrf']??null) || !hash_equals($_SESSION['sa_csrf'],$_POST['sa_csrf']))) {http_response_code(403);exit('Invalid CSRF token.');}
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
}
function sa_csrf_field(): string {return '<input type="hidden" name="sa_csrf" value="'.htmlspecialchars($_SESSION['sa_csrf'],ENT_QUOTES,'UTF-8').'">';}
function sa_write_config(string $path,array $config): void {
    $tmp=dirname($path).'/.sa-config-'.bin2hex(random_bytes(16)).'.php';
    $handle=fopen($tmp,'xb');if(!$handle)throw new RuntimeException('Unable to write configuration.');fclose($handle);
    try {
        chmod($tmp,0600);
        $data="<?php\nreturn ".var_export($config,true).";\n";
        if(file_put_contents($tmp,$data,LOCK_EX)!==strlen($data)||!rename($tmp,$path)) throw new RuntimeException('Unable to save configuration.');
    } finally {if(is_file($tmp)) unlink($tmp);}
}
