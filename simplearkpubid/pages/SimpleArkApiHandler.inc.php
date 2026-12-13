<?php
require_once dirname(__DIR__).'/classes/ArkJatsIngressGuard.php';
import('classes.handler.Handler');
class SimpleArkApiHandler extends Handler {
    private $plugin;
    public function __construct($request = null){
        parent::__construct();
        $this->plugin = defined('SIMPLEARKPUBID_PLUGIN_NAME') ? PluginRegistry::getPlugin('pubIds', SIMPLEARKPUBID_PLUGIN_NAME) : null;
        // This endpoint authenticates with its own journal-scoped bearer token.
        // OJS site-session restrictions must not intercept token-authenticated API requests.
        // The API still checks plugin/context availability and the token before any mutation.

    }
    public function authorize($request, &$args, $roleAssignments, $enforceRestrictedSite = true) { return parent::authorize($request, $args, $roleAssignments, false); }
    private function reply( $http, $code, $body=[]) {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        echo json_encode(array_merge(['ok'=>$http<400,'code'=>$code],$body),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        exit;
    }
    public function api($args,$request){
        if(((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : ''))!=='POST'){header('Allow: POST');$this->reply(405,'method_not_allowed');}
        if(!ArkJatsIngressGuard::https())$this->reply(403,'https_required');
        $context=$request?$request->getContext():null;
        $contextId=$context?(int)$context->getId():0;
        if(!$contextId||!$this->plugin||!$this->plugin->getEnabled($contextId)){$this->reply(404,'not_found');}
        $auth=(string)((isset($_SERVER['HTTP_AUTHORIZATION']) ? $_SERVER['HTTP_AUTHORIZATION'] : ((isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION']) ? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] : ''))));
        if(!preg_match('/^Bearer ([0-9a-fA-F]{64})$/D',$auth,$m)||!$this->plugin->verifyJatsToken($contextId,$m[1])){$this->reply(401,'invalid_token');}
        if((int)((isset($_SERVER['CONTENT_LENGTH']) ? $_SERVER['CONTENT_LENGTH'] : 0))>4096)$this->reply(413,'request_too_large');
        $json=file_get_contents('php://input',false,null,0,4097);
        if(!is_string($json)||strlen($json)>4096)$this->reply(413,'request_too_large');
        $data=json_decode($json,true,16);
        if(!is_array($data)||(array_values($data) === $data))$this->reply(400,'invalid_json');
        if(((isset($data['action']) ? $data['action'] : ''))!=='mint_article')$this->reply(400,'invalid_action');
        $id=(isset($data['submission_id']) ? $data['submission_id'] : null);
        if(!is_int($id)||$id<=0)$this->reply(422,'invalid_submission_id');
        try {
            $admission=ArkJatsIngressGuard::acquire($contextId);
            register_shutdown_function([ArkJatsIngressGuard::class,'release'],$admission);
            ArkJatsIngressGuard::charge($admission);
        } catch (\Exception $e) {
            $status=(int)$e->getCode()===429?429:503;
            header('Retry-After: '.($status===429?'60':'5'));
            $this->reply($status,$status===429?'rate_limited_or_busy':'admission_unavailable');
        }
        if(!$this->plugin->verifyJatsToken($contextId,$m[1]))$this->reply(401,'invalid_token');
        try{
            $pid=(isset($data['publication_id']) ? $data['publication_id'] : null);
            if ($pid!==null) $this->reply(422,'unsupported_publication_id');
            $ark=$this->plugin->mintArticleBySubmissionId($contextId,$id);
            $this->reply(200,'assigned',['ark'=>$ark,'submission_id'=>$id,
                'resolver_base_url'=>$this->plugin->getArkResolverBaseUrlForApi($contextId),
                'resolving_url'=>$this->plugin->getResolvingURL($contextId,$ark)]);
        }catch (\Exception $e){
            $code=(int)$e->getCode();
            $status=in_array($code,[429,502,503,504],true)?$code:409;
            if($status!==409)header('Retry-After: 5');
            error_log('[Simple ARK (PubID) ingress] context='.$contextId.' status='.$status.' exception='.get_class($e));
            $this->reply($status,'assignment_failed');
        }
    }
}
