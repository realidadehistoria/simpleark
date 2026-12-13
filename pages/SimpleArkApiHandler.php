<?php
namespace APP\plugins\pubIds\simplearkpubid\pages;
use APP\handler\Handler;
use APP\plugins\pubIds\simplearkpubid\classes\ArkJatsIngressGuard;
require_once dirname(__DIR__).'/classes/ArkJatsIngressGuard.php';
use APP\plugins\pubIds\simplearkpubid\SimpleArkPubIdPlugin;
class SimpleArkApiHandler extends Handler {
    private SimpleArkPubIdPlugin $plugin;
    public function __construct(SimpleArkPubIdPlugin $plugin){
        parent::__construct();
        $this->plugin=$plugin;
        // This endpoint authenticates with its own journal-scoped bearer token.
        // OJS site-session restrictions must not intercept token-authenticated API requests.
        // The API still checks plugin/context availability and the token before any mutation.
        $this->setEnforceRestrictedSite(false);
    }
    private function reply(int $http,string $code,array $body=[]): void {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(array_merge(['ok'=>$http<400,'code'=>$code],$body),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        exit;
    }
    public function api($args,$request){
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');$this->reply(405,'method_not_allowed');}
        if(!ArkJatsIngressGuard::https())$this->reply(403,'https_required');
        $context=$request?$request->getContext():null;
        $contextId=$context?(int)$context->getId():0;
        if(!$contextId||!$this->plugin->getEnabled($contextId)){$this->reply(404,'not_found');}
        $auth=(string)($_SERVER['HTTP_AUTHORIZATION']??($_SERVER['REDIRECT_HTTP_AUTHORIZATION']??''));
        if(!preg_match('/^Bearer ([0-9a-fA-F]{64})$/D',$auth,$m)||!$this->plugin->verifyJatsToken($contextId,$m[1])){$this->reply(401,'invalid_token');}
        if((int)($_SERVER['CONTENT_LENGTH']??0)>4096)$this->reply(413,'request_too_large');
        $json=file_get_contents('php://input',false,null,0,4097);
        if(!is_string($json)||strlen($json)>4096)$this->reply(413,'request_too_large');
        $data=json_decode($json,true,16);
        if(!is_array($data)||(array_values($data) === $data))$this->reply(400,'invalid_json');
        if(($data['action']??'')!=='mint_article')$this->reply(400,'invalid_action');
        $id=$data['submission_id']??null;
        if(!is_int($id)||$id<=0)$this->reply(422,'invalid_submission_id');
        try {
            $admission=ArkJatsIngressGuard::acquire($contextId);
            register_shutdown_function([ArkJatsIngressGuard::class,'release'],$admission);
            ArkJatsIngressGuard::charge($admission);
        } catch (\Throwable $e) {
            $status=(int)$e->getCode()===429?429:503;
            header('Retry-After: '.($status===429?'60':'5'));
            $this->reply($status,$status===429?'rate_limited_or_busy':'admission_unavailable');
        }
        if(!$this->plugin->verifyJatsToken($contextId,$m[1]))$this->reply(401,'invalid_token');
        try{
            $pid=$data['publication_id']??null;
            if ($pid!==null && (!is_int($pid)||$pid<=0)) $this->reply(422,'invalid_publication_id');
            $ark=$this->plugin->mintArticleBySubmissionId($contextId,$id,$pid);
            $this->reply(200,'assigned',array_merge(['ark'=>$ark,'submission_id'=>$id],
                $pid!==null?['publication_id'=>$pid]:[], [
                'resolver_base_url'=>$this->plugin->getArkResolverBaseUrlForApi($contextId),
                'resolving_url'=>$this->plugin->getResolvingURL($contextId,$ark)]));
        }catch(\Throwable $e){
            $code=(int)$e->getCode();
            $status=in_array($code,[429,502,503,504],true)?$code:409;
            if($status!==409)header('Retry-After: 5');
            error_log('[Simple ARK (PubID) ingress] context='.$contextId.' status='.$status.' exception='.get_class($e));
            $this->reply($status,'assignment_failed');
        }
    }
}
