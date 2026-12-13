<?php
/** One authenticated request at a time per context; bounded state and no waiting. */
final class ArkJatsIngressGuard {
    public static function https() {
        $https=strtolower((string)((isset($_SERVER['HTTPS']) ? $_SERVER['HTTPS'] : '')));
        return in_array($https,['on','1'],true) || (string)((isset($_SERVER['SERVER_PORT']) ? $_SERVER['SERVER_PORT'] : ''))==='443'
            || strtolower((string)((isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : '')))==='https';
        // Never trust a client-controlled X-Forwarded-Proto header.
    }
    public static function acquire( $contextId) {
        $dir=trim((string)Config::getVar('files','files_dir'));
        $root=$dir!==''?realpath($dir):false;
        $doc=realpath((string)((isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '')));
        if ($contextId<=0 || !$root || !is_dir($root) || !is_writable($root)
            || ($doc && ($root===$doc || strpos($root,$doc.DIRECTORY_SEPARATOR)===0))) {
            throw new \RuntimeException('Private API admission directory unavailable.',503);
        }
        $path=$root.DIRECTORY_SEPARATOR.'.simplearkpubid-ingress-v2-'.$contextId;
        if(is_link($path)) throw new \RuntimeException('Invalid API admission file.',503);
        $old=umask(0077);
        try {$f=@fopen($path,'c+b');} finally {umask($old);}
        if(!$f) throw new \RuntimeException('API admission unavailable.',503);
        if(!@flock($f,LOCK_EX|LOCK_NB)) {fclose($f);throw new \RuntimeException('API context busy.',429);}
        if(!@chmod($path,0600)) {self::release($f);throw new \RuntimeException('API admission unavailable.',503);}
        return $f;
    }
    public static function charge($f, $now=null) {
        $now=(isset($now) ? $now : time()); rewind($f); $raw=stream_get_contents($f,513);
        if(!is_string($raw)||strlen($raw)>512) throw new \RuntimeException('Invalid API admission state.',503);
        $s=$raw===''?[0,0,0,0]:json_decode($raw,true,8);
        if(!is_array($s)||!(array_values($s) === $s)||count($s)!==4||count(array_filter($s,'is_int'))!==4||min($s)<0)
            throw new \RuntimeException('Invalid API admission state.',503);
        $minute=ArkPhp56::intdiv($now,60);$hour=ArkPhp56::intdiv($now,3600);
        if($s[0]!==$minute){$s[0]=$minute;$s[1]=0;}
        if($s[2]!==$hour){$s[2]=$hour;$s[3]=0;}
        if($s[1]>=60||$s[3]>=600) throw new \RuntimeException('API request limit reached.',429);
        $s[1]++;$s[3]++;$next=ArkPhp56::encode($s);
        rewind($f);if(!ftruncate($f,0)||fwrite($f,$next)!==strlen($next)||!fflush($f))
            throw new \RuntimeException('API admission unavailable.',503);
    }
    public static function release($f) {if(is_resource($f)){flock($f,LOCK_UN);fclose($f);}}
}
