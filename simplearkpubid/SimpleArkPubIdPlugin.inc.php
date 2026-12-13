<?php

/**
 * Copyright (c) 2026 Ismael Cáceres-Correa.
 * Affiliation: Realidad e Historia. GPL-2.0-only.
 *
 * @file plugins/pubIds/simplearkpubid/SimpleArkPubIdPlugin.inc.php
 *
 *
 */

use ArkOjs30Database as DB;

import('lib.pkp.classes.plugins.LazyLoadPlugin');
import('classes.plugins.PubIdPlugin');
import('classes.article.Article');
import('classes.article.PublishedArticle');
import('classes.issue.Issue');
import('lib.pkp.classes.linkAction.LinkAction');
import('lib.pkp.classes.linkAction.request.RemoteActionConfirmationModal');
import('lib.pkp.classes.core.JSONMessage');
require_once __DIR__.'/classes/ArkPhp56.php';
require_once __DIR__.'/classes/ArkOjs30Database.php';
require_once __DIR__.'/classes/ArkLegacyRoute.php';
foreach (['ArkQualifierResolver','ArkArticleVersions','ArkInstallationGuard','ArkCitationBridge','ArkLegacyCitationBridge','ArkErc','ArkInfoExtensions','ArkJatsIngressGuard','ArkNaanPolicy','ArkPublicApiTransport','ArkPublicHelp','ArkResolverQuery','ArkResourceInfo'] as $arkClass) {
    require_once __DIR__.'/classes/'.$arkClass.'.php';
}
class SimpleArkPubIdPlugin extends PubIdPlugin {

	private $citationBridge = null;
    // Validation props are passed by value by PKP; carry the actual candidate
    // into the subsequent repository edit in this same request.

	public function getEnabled($contextId = null) { return (bool)$this->getSetting($contextId === null ? $this->getCurrentContextId() : (int)$contextId, 'enabled'); }
    public function getTemplateResource($name) { return $this->getTemplatePath().'templates/'.$name; }
    public function citationBridge() { return ($this->citationBridge = isset($this->citationBridge) ? $this->citationBridge : new ArkCitationBridge($this)); }

	const DEFAULT_ARK_RESOLVER = 'https://n2t.net/';
	const CAICYT_ARK_RESOLVER_HOST = 'id.caicyt.gov.ar';

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
        if ($category !== 'pubIds' || $path !== 'plugins/pubIds/simplearkpubid') return false;
        if (PluginRegistry::getPlugin('pubIds', $this->getName())) return false;
		$success = parent::register($category, $path);
		if (!Config::getVar('general', 'installed') || defined('RUNNING_UPGRADE')) {
			return $success;
		}

		if ($success && $this->getEnabled($mainContextId)) {
            $this->addLocaleData();
			HookRegistry::register('issuedao::_deletepubid', [$this, 'guardNativeIssueClear']);
            HookRegistry::register('submissiondao::_deletepubid', [$this, 'guardNativeIssueClear']);
            HookRegistry::register('assignpublicidentifiersform::execute', [$this, 'executeLegacyAssignForm']);
            HookRegistry::register('publicidentifiersform::validate', [$this, 'validateLegacyIssueIdentifiersForm']);
			HookRegistry::register('publicidentifiersform::execute', [$this, 'executeLegacyIssueIdentifiersForm']);
            HookRegistry::register('Templates::Issue::Issue::Article', [$this, 'addArkToArticleSummary']);
			HookRegistry::register('TemplateManager::display', [$this, 'addStylesAndIconVars']);
            HookRegistry::register('TemplateManager::fetch', [new ArkLegacyCitationBridge($this), 'fetch']);
			HookRegistry::register('LoadHandler', [$this, 'setLocalResolverHandler']);
			HookRegistry::register('Templates::Common::Sidebar', [new \ArkPublicHelp($this), 'display']);

		}

		return $success;
	}

    public function guardNativeIssueClear($hookName, $args) {
        $params = (isset($args[1]) ? $args[1] : []);
        if (is_array($params) && ((isset($params[0]) ? $params[0] : '')) === 'pub-id::ark') ArkInstallationGuard::acquire();
        return false;
    }

    /** The 3.1 IssueDAO reads all settings, but rewrites all registered fields
     * on every metadata edit. ARK is managed solely by explicit plugin writes
     * and the native clear action, so do not register it for generic rewrites. */

public function getAdditionalFieldNames($hookName, $params) { return false; }
    public function isPublishedArkObject($obj) { return $obj instanceof Issue ? (bool)$obj->getPublished() : ($obj instanceof Submission && (int)$obj->getStatus()===STATUS_PUBLISHED); }
    public function getSetting($contextId, $name) {
        if (in_array($name, ['arkAlphaCounter','arkNumCounter'], true) && Config::getVar('general','installed')) {
            return DB::table('plugin_settings')->where(['context_id'=>(int)$contextId,'plugin_name'=>strtolower($this->getName()),'setting_name'=>$name])->value('setting_value');
        }
        return parent::getSetting($contextId,$name);
    }
    public function updateSetting($contextId, $name, $value, $type = null) {
        if (in_array($name, ['arkAlphaCounter','arkNumCounter'], true)) {
            ArkInstallationGuard::acquire();
            return DB::table('plugin_settings')->updateOrInsert(['context_id'=>(int)$contextId,'plugin_name'=>strtolower($this->getName()),'setting_name'=>$name],['setting_value'=>(string)(int)$value,'setting_type'=>'int']);
        }
        return parent::updateSetting($contextId,$name,$value,$type);
    }

	/**
	 * Register the journal-scoped local resolver and narrowly recover legacy
	 * pubIdResolver URLs that contain an ARK.
	 */
	public function setLocalResolverHandler($hookName, $args) {
		$page =& $args[0];
		$op =& $args[1];
		$handlerFile =& $args[2];
		$request = Application::getRequest();
		$router = $request ? $request->getRouter() : null;
        $context = $request ? $request->getContext() : null;
        if (!$router || !$context || !$context->getEnabled() || !$this->getEnabled((int)$context->getId())) return false;
		$requestedArgs = $router ? (array) $router->getRequestedArgs($request) : array();


		$isLocalResolver = ($page === 'simpleark' && in_array($op, array('resolve', 'status', 'api'), true));
        $isLegacyResolver = $page === 'gateway' && $op === 'plugin'
            && ArkLegacyRoute::extract($requestedArgs, (string)((isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '')), $request->getUserVar('ark')) !== null;
		if (!$isLocalResolver && !$isLegacyResolver) {
			return false;
		}

        $operation = $isLegacyResolver ? 'resolve' : $op;
        $handlerClass = $operation === 'api' ? 'SimpleArkApiHandler' : 'SimpleArkResolverHandler';
        if (defined('HANDLER_CLASS') && HANDLER_CLASS !== $handlerClass) return false;
		$page = 'simpleark';
		$op = $operation;
		require_once __DIR__.'/pages/SimpleArkResolverHandler.inc.php';
        require_once __DIR__.'/pages/SimpleArkApiHandler.inc.php';
        if (!defined('SIMPLEARKPUBID_PLUGIN_NAME')) define('SIMPLEARKPUBID_PLUGIN_NAME', $this->getName());
        if (!defined('HANDLER_CLASS')) define('HANDLER_CLASS', $handlerClass);
		return true;
	}

	/**
	 * Resolve an ARK only inside the active journal and only to published content.
	 * Returns an OJS-generated canonical URL, never a stored external URL.
	 */

public function resolveLocalArk($ark, $request, &$resource = null) {
    $resource=null;
    $context=$request?$request->getContext():null; $cid=$context?(int)$context->getId():0;
    if(!$cid || !$this->getEnabled($cid)) return null;
    $ark=trim(rawurldecode((string)$ark)); $ark=preg_replace('/[?#].*$/','',$ark); $ark=preg_replace('/^ark:/i','ark:',$ark);
    if(strlen($ark)>2048 || !preg_match('~^ark:/?[A-Za-z0-9]{1,32}/[^\x00-\x20\x7f]+$~D',$ark)) return null;
    $prefix=trim((string)$this->getSetting($cid,'arkPrefix'));
    if(preg_match('~^ark:/?([A-Za-z0-9]{1,32})$~D',$prefix,$a) && preg_match('~^ark:/?([A-Za-z0-9]{1,32})/(status|servicestatus)/?$~D',$ark,$b) && $a[1]===$b[1])
        return $request->url($context->getPath(),'simpleark','status');
    $candidates=ArkQualifierResolver::candidates($ark); if(!$candidates)return null;
    $keys=ArkQualifierResolver::lookupKeys($candidates);
    $articles=DB::table('submission_settings as a')->join('submissions as s','s.submission_id','=','a.submission_id')
        ->leftJoin('published_submissions as p','p.submission_id','=','s.submission_id')->leftJoin('issues as i','i.issue_id','=','p.issue_id')
        ->where('s.context_id',$cid)->where('a.setting_name','pub-id::ark')->whereIn(DB::raw("REPLACE(LOWER(TRIM(a.setting_value)), '-', '')"),$keys)
        ->get(['a.setting_value as ark','s.submission_id as object_id','s.status as object_status','p.published_submission_id','i.published as issue_published','i.journal_id as issue_context_id']);
    $issues=DB::table('issue_settings as a')->join('issues as i','i.issue_id','=','a.issue_id')->where('i.journal_id',$cid)->where('a.setting_name','pub-id::ark')
        ->whereIn(DB::raw("REPLACE(LOWER(TRIM(a.setting_value)), '-', '')"),$keys)->get(['a.setting_value as ark','i.issue_id as object_id','i.published as object_status']);
    $matches=[];$owners=[];
    foreach(['article'=>$articles,'issue'=>$issues] as $page=>$rows) foreach($rows as $row){$key=ArkArticleVersions::key((string)$row->ark);$owners[$key][$page.':'.$row->object_id]=true;($matches[$key] = isset($matches[$key]) ? $matches[$key] : [$page,$row]);}
    foreach($candidates as $candidate=>$suffix){
        $key=ArkArticleVersions::key($candidate); if(count((isset($owners[$key]) ? $owners[$key] : []))>1)return null;
        if(!isset($matches[$key]))continue; list($page,$row)=$matches[$key];
        if($page==='article') {if((int)$row->object_status!==STATUS_PUBLISHED || !(int)$row->published_submission_id || !(int)$row->issue_published || (int)$row->issue_context_id!==$cid)return null;}
        elseif(!(int)$row->object_status)return null;
        $anchor=(string)$row->ark;
        $parsed=ArkQualifierResolver::parse($suffix);
        $operation=ArkQualifierResolver::operation(ArkQualifierResolver::requestQuery());
        // OJS 3.0 has no public article versions. Numeric custom galley IDs
        // and genuine ancestor recovery are still supported, not invented versions.
        if($page==='article' && $parsed['version']!==null){
            if(is_int($parsed['version']))$parsed=ArkQualifierResolver::parse($suffix,false);
            else return null;
        }
        if($page==='issue' && is_int($parsed['version']))$parsed=ArkQualifierResolver::parse($suffix,false);
        if($page==='issue' && $parsed['version']!==null){
            $wanted=$parsed['version'];
            $siblings=DB::table('issues as i')->leftJoin('issue_settings as a',function($j){$j->on('a.issue_id','=','i.issue_id')->where('a.setting_name','=','pub-id::ark')->where('a.locale','=','');})
                ->where('i.journal_id',$cid)->where('i.published',1)->orderBy('i.date_published')->orderBy('i.issue_id')->get(['i.issue_id as object_id','i.date_published','a.setting_value as ark','i.current']);
            $family=[];foreach($siblings as $i)$family[(int)$i->object_id]=$i; $ordered=array_values($family); $index=null;$current=null;
            foreach($ordered as $k=>$i){if((int)$i->object_id===(int)$row->object_id)$index=$k;if((int)$i->current)$current=$i;}
            if($index===null)return null;
            switch($wanted){case 'current':$chosen=$current;break;case 'latest':$chosen=end($ordered);break;case 'first':$chosen=reset($ordered);break;case 'previous':$chosen=(isset($ordered[$index-1]) ? $ordered[$index-1] : null);break;case 'next':$chosen=(isset($ordered[$index+1]) ? $ordered[$index+1] : null);break;default:$chosen=null;}
            if(!$chosen)return null;
            if(trim((string)$chosen->ark)===''){if($operation!==null||$parsed['selectors'])return null;return $request->url($context->getPath(),'issue','view',[(int)$chosen->object_id]);}
            $row=$chosen;
        }
        $id=(int)$row->object_id; $resource=['page'=>$page,'id'=>$id,'ark'=>(string)$row->ark,'suffix'=>$suffix,'anchorArk'=>$anchor,'dynamic'=>$suffix!=='']; $path=[$id];
        if($operation==='versions') {$resource['versionsUnavailable']=true;}
        $primary=(string)$context->getPrimaryLocale(); $locale=ArkQualifierResolver::uiLocale($parsed['language'],(array)$context->getSupportedLocales(),$primary);
        if($parsed['selectors']||in_array($operation,['all','formats','languages'],true)){
            if($page==='article'){
                $galleys=DB::table('submission_galleys as g')->leftJoin('submission_files as sf',function($j)use($id){$j->on('sf.file_id','=','g.file_id')->where('sf.submission_id','=',$id);})
                    ->leftJoin('submission_files as newer',function($j){$j->on('newer.file_id','=','sf.file_id')->on('newer.revision','>','sf.revision');})
                    ->leftJoin('submission_galley_settings as gs',function($j){$j->on('gs.galley_id','=','g.galley_id')->where('gs.setting_name','=','pub-id::publisher-id')->where('gs.locale','=','');})
                    ->whereNull('newer.file_id')->where('g.submission_id',$id)->where(function($q){$q->whereNotNull('sf.file_id')->orWhere(function($r){$r->whereNotNull('g.remote_url')->where('g.remote_url','<>','');});})
                    ->get(['g.galley_id','g.locale','gs.setting_value as url_path','g.seq','g.remote_url','g.label','sf.file_type as mime']);
            }else{
                $galleys=DB::table('issue_galleys as g')->join('issue_files as f','f.file_id','=','g.file_id')->leftJoin('issue_galley_settings as gs',function($j){$j->on('gs.galley_id','=','g.galley_id')->where('gs.setting_name','=','pub-id::publisher-id')->where('gs.locale','=','');})
                    ->where('g.issue_id',$id)->where('f.issue_id',$id)->get(['g.galley_id','g.locale','gs.setting_value as url_path','g.seq','g.label','f.file_type as mime']);
            }
            $resource['representations']=ArkQualifierResolver::representationInventory($galleys);
            $galleyId=ArkQualifierResolver::selectGalley($parsed,$galleys,$primary);
            if($galleyId!==null){$galleyPath=$galleyId;foreach($galleys as $g)if((int)$g->galley_id===$galleyId){$galleyPath=$g->url_path?:$galleyId;break;}$path[]=$galleyPath;}
        }
        if($page==='article' && in_array($operation,['partof','all'],true)){
            $parent=DB::table('published_submissions as p')->join('issues as i','i.issue_id','=','p.issue_id')->leftJoin('issue_settings as a',function($j){$j->on('a.issue_id','=','i.issue_id')->where('a.setting_name','=','pub-id::ark')->where('a.locale','=','');})
                ->where('p.submission_id',$id)->where('i.journal_id',$cid)->where('i.published',1)->first(['i.issue_id','i.volume','i.number','i.year','a.setting_value as ark']);
            if($parent)$resource['partof']=['type'=>'issue','ark'=>$parent->ark?:null,'volume'=>$parent->volume,'number'=>$parent->number,'year'=>$parent->year,'url'=>$request->url($context->getPath(),'issue','view',[(int)$parent->issue_id])];
        }
        return $request->getDispatcher()->url($request,ROUTE_PAGE,$context->getPath(),$page,'view',$path,$locale!==null?['setLocale'=>$locale]:null);
    }
    return null;
}
	public function getDisplayName() {
		return __('plugins.pubIds.simplearkpubid.displayName');
	}

	/** @copydoc Plugin::getDescription() */
	public function getDescription() {
		return __('plugins.pubIds.simplearkpubid.description');
	}


    /** Context-specific connection state. Credentials are never sent to the settings form. */
    public function hasApiToken($contextId) {
        return trim((string)$this->getSetting((int)$contextId,'arkApiSecret')) !== '';
    }
    public function hasJatsToken($contextId) {
        return trim((string)$this->getSetting((int)$contextId,'jatsTokenHash')) !== '';
    }
    private function _secretKey() {
        $root = realpath((string) Config::getVar('files','files_dir'));
        $web = !empty($_SERVER['DOCUMENT_ROOT']) ? realpath($_SERVER['DOCUMENT_ROOT']) : false;
        $app = realpath(Core::getBaseDir());
        if (!$root || !is_dir($root) || !$app || $root===$app || strpos($root,$app.DIRECTORY_SEPARATOR)===0 || ($web && ($root===$web || strpos($root,$web.DIRECTORY_SEPARATOR)===0))) throw new Exception('Protected files directory unavailable.');
        $path = $root.DIRECTORY_SEPARATOR.'.simplearkpubid-api-key';
        if (is_link($path)) throw new Exception('Unsafe credential key path.');
        if (!is_file($path)) {
            $key=ArkPhp56::random_bytes(32); $old=umask(0077); $fh=@fopen($path,'x+b'); umask($old);
            if ($fh) {
                if (!@chmod($path,0600) || fwrite($fh,$key)!==32 || !fflush($fh)) {fclose($fh); @unlink($path); throw new Exception('Unable to protect API key.');}
                fclose($fh);
            }
        }
        clearstatcache(true,$path);
        if (is_link($path) || !is_file($path) || (fileperms($path)&0077)!==0) throw new Exception('Unsafe credential key permissions.');
        $key = @file_get_contents($path);
        if (!is_string($key) || strlen($key)!==32) throw new Exception('API credential key unavailable.');
        return $key;
    }
    private function _encryptApiToken($token) {
        if (!function_exists('openssl_encrypt') || !function_exists('hash_hmac')) throw new Exception('Authenticated credential encryption unavailable.');
        $key=$this->_secretKey(); $enc=hash_hmac('sha256','SimpleARK credential encryption v1',$key,true); $mac=hash_hmac('sha256','SimpleARK credential authentication v1',$key,true);
        $iv=ArkPhp56::random_bytes(16); $data=openssl_encrypt($token,'aes-256-cbc',$enc,OPENSSL_RAW_DATA,$iv);
        if ($data===false) throw new Exception('Unable to protect API credential.');
        $payload=$iv.$data; return 'v1-cbc:'.base64_encode($payload.hash_hmac('sha256','v1-cbc:'.$payload,$mac,true));
    }
    private function _decryptApiToken($contextId) {
        $stored=(string)$this->getSetting($contextId,'arkApiSecret');
        if (strpos($stored,'v1-cbc:')!==0) throw new Exception('API connection must be configured again.');
        $bytes=base64_decode(substr($stored,7),true);
        if (!is_string($bytes)||strlen($bytes)<64||(strlen($bytes)-48)%16!==0) throw new Exception('Invalid API credential.');
        $key=$this->_secretKey(); $enc=hash_hmac('sha256','SimpleARK credential encryption v1',$key,true); $mac=hash_hmac('sha256','SimpleARK credential authentication v1',$key,true);
        $payload=substr($bytes,0,-32); $tag=substr($bytes,-32);
        if (!hash_equals(hash_hmac('sha256','v1-cbc:'.$payload,$mac,true),$tag)) throw new Exception('Invalid API credential authentication.');
        $result=openssl_decrypt(substr($payload,16),'aes-256-cbc',$enc,OPENSSL_RAW_DATA,substr($payload,0,16));
        if (!is_string($result)||!preg_match('/^[a-fA-F0-9]{64}$/D',$result)) throw new Exception('Invalid API credential.');
        return $result;
    }
    private function _apiNaanForContext( $contextId) {
        $prefix=trim((string)$this->getSetting($contextId,'arkPrefix'));
        if (!preg_match('~^ark:/?([0-9]{5}|s[0-9]{7}[0-9xX])$~D',$prefix,$m)) throw new Exception('A valid NAAN is required.');
        return $m[1];
    }
    private function _safeApiUrl( $url) {
        $url=trim($url);
        if(strlen($url)>512 || !filter_var($url,FILTER_VALIDATE_URL) || strtolower((string)parse_url($url,PHP_URL_SCHEME))!=='https'
            || parse_url($url,PHP_URL_USER)!==null || parse_url($url,PHP_URL_PASS)!==null
            || parse_url($url,PHP_URL_FRAGMENT)!==null || parse_url($url,PHP_URL_QUERY)!==null
            || !preg_match('~/api/index\.php$~D',(string)parse_url($url,PHP_URL_PATH))) {
            throw new Exception('The Simple ARK API URL must be an absolute HTTPS address ending in /api/index.php.',422);
        }
        return $url;
    }
    /** Outbound calls reject redirects and enforce TLS verification. */
    private function _remoteApiRequest( $endpoint, $token, $body) {
        require_once __DIR__ . '/classes/ArkPublicApiTransport.php';
        list($response,$http,$contentType)= \ArkPublicApiTransport::post($this->_safeApiUrl($endpoint),$token,$body);
        $decoded=json_decode((string)$response,true);
        if(!is_array($decoded)) {
            // Record only the HTTP status and content type, never the response body or token.
            $safeType=substr(preg_replace('/[^a-zA-Z0-9+\/;=._ -]/','',$contentType),0,100);
            throw new Exception('Simple ARK API returned non-JSON data (HTTP '.$http.', Content-Type: '.$safeType.').',502);
        }
        if($http===401 && ((isset($decoded['code']) ? $decoded['code'] : ''))==='invalid_token') throw new Exception('API token is no longer valid.',401);
        if($http===403 && ((isset($decoded['code']) ? $decoded['code'] : ''))==='naan_mismatch') throw new Exception('NAAN mismatch.',403);
        if($http<200||$http>=300||empty($decoded['ok'])) {
            $apiCode=preg_replace('/[^a-z0-9_]/','',substr((string)((isset($decoded['code']) ? $decoded['code'] : 'request_failed')),0,64));
            throw new Exception('Simple ARK API HTTP '.$http.': '.$apiCode,($http>=400&&$http<600)?$http:0);
        }
        return $decoded;
    }
    /** Format is a presentation choice; the ARK name is invariant. */
    private function _formatRemoteArk( $contextId, $ark) {
        $naan=$this->_apiNaanForContext($contextId);
        if(!preg_match('~^ark:/?([0-9]{5}|s[0-9]{7}[0-9xX])/([^\\s]+)$~D',$ark,$m)||$m[1]!==$naan) throw new Exception('API returned an ARK for a different NAAN.');
        $prefix=rtrim((string)$this->getSetting($contextId,'arkPrefix'),'/');
        return $prefix.'/'.$m[2];
    }
    private function _apiBindingUrl( $contextId, $objectType, $objectId, $publicationId=0) {
        $request=Application::getRequest();
        $context=$request ? $request->getContext() : null;
        if(!$request||!$context||(int)$context->getId()!==$contextId)
            throw new Exception('Unable to determine the journal context for the canonical URL.');
        $page = $objectType === 'issue' ? 'issue' : 'article';
        
        $url = $this->_tsvCanonicalUrl($request,(string)$context->getPath(),$page,$objectId,null,$publicationId);
        if (!ArkCitationBridge::safeUrl($url)) throw new Exception('Unable to determine the public OJS URL.');
        return $url;
    }
    /**
     * An idempotency key identifies one API mint operation, not an OJS object.
     * Reuse it for identical retries within the current PHP request only. A
     * subsequent user-initiated mint (including after bulk deletion) receives
     * a fresh key, without touching previously issued identifiers or bindings.
     */
    private $apiMintRequestIds = [];
    private function _apiMintRequestId( $operation, $contextId, $objectType, $objectId, $publicationId) {
        // Unpublished objects may have identical payloads (no public URL).
        // Keep the resource identity local; only the random request ID is sent.
        $key=hash('sha256',ArkPhp56::encode([$contextId,$objectType,$objectId,$publicationId,$operation],JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        if(!isset($this->apiMintRequestIds[$key])) {
            $this->apiMintRequestIds[$key]=bin2hex(ArkPhp56::random_bytes(32));
        }
        return $this->apiMintRequestIds[$key];
    }
    private function _mintViaApi( $contextId, $objectType, $objectId,$obj,$submission) {
        if($objectId<=0) throw new Exception('An object identifier is required.');
        ArkInstallationGuard::acquire();
        try {
            $naan=$this->_apiNaanForContext($contextId);
            $url=trim((string)$this->getSetting($contextId,'arkApiUrl'));
            $token=$this->_decryptApiToken($contextId);
            $shoulder=$objectType==='issue' ? $this->_getEffectiveIssueShoulder($contextId,$obj) : $this->_getEffectiveShoulder($contextId,$obj,$submission);
            $style=(string)$this->getSetting($contextId,'arkMintStyle') ?: 'alphaSeq5cd';
            $isPublic=$objectType==='issue'
                ? DB::table('issues')->where('issue_id',$objectId)->where('journal_id',$contextId)->where('published',1)->exists()
                : $this->_publicArticleQuery($contextId)->where('s.submission_id',$objectId)->exists();
            $canonicalUrl=$isPublic?$this->_apiBindingUrl($contextId,$objectType,$objectId,0):'';
            $operation=[
                'action'=>'mint_v2','naan'=>$naan,'style'=>$style,'shoulder'=>(string)$shoulder,
                'object_type'=>$objectType,'url'=>$canonicalUrl
            ];
            $operation['request_id']=$this->_apiMintRequestId($operation,$contextId,$objectType,$objectId,0);
            $response=$this->_remoteApiRequest($url,$token,$operation);
            $ark = $this->_formatRemoteArk($contextId,(string)((isset($response['ark']) ? $response['ark'] : '')));
            if (!$this->_isArkCandidateUnique($ark, $obj, $contextId)) throw new Exception('Remote ARK is already assigned to another object.');
            return $ark;
        } catch (\Exception $e) {
            // Identifiers and error codes are safe to log; authorization secrets are not.
            error_log('[Simple ARK (PubID)] API mint context='.$contextId
                .' object='.$objectType.' id='.$objectId.' error='.$e->getMessage());
            throw $e;
        }
    }
    /** A mint failure is not necessarily a connection failure. */
    private function _apiMintErrorLabel( $e) {
        if ((int)$e->getCode()===503) return __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy');
        if ((int)$e->getCode()===401) return __('plugins.pubIds.simplearkpubid.manager.settings.api.expired');
        if ((int)$e->getCode()===403) return __('plugins.pubIds.simplearkpubid.manager.settings.api.naanMismatch');
        return __('plugins.pubIds.simplearkpubid.manager.settings.api.mintFailed');
    }
    /** Authenticate and import the same canonical links offered by TSV export. */
    private function _handleApiSettings( $verb,$request) {
        if(!$request || strtoupper((string)((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '')))!=='POST'
            || !method_exists($request,'checkCSRF') || !$request->checkCSRF()) {
            return new JSONMessage(false,__('plugins.pubIds.simplearkpubid.manager.settings.bulk.csrfFailed'));
        }
        $context=$request->getContext();$contextId=$context?(int)$context->getId():0;
        if(!$contextId || !$this->getEnabled($contextId)) return new JSONMessage(false,__('plugins.pubIds.simplearkpubid.manager.settings.bulk.contextError'));
        try {
            if(in_array($verb,['rotateJatsToken','revokeJatsToken'],true)){
                require_once __DIR__.'/classes/ArkJatsIngressGuard.php';
                $gate=\ArkJatsIngressGuard::acquire($contextId);
                try {
                    if($verb==='revokeJatsToken'){
                        $this->updateSetting($contextId,'jatsTokenHash','','string');
                        return new JSONMessage(true,['message'=>__('plugins.pubIds.simplearkpubid.manager.settings.jats.revoked')]);
                    }
                    $new=bin2hex(ArkPhp56::random_bytes(32));
                    $this->updateSetting($contextId,'jatsTokenHash',hash('sha256',$new),'string');
                    return new JSONMessage(true,['message'=>__('plugins.pubIds.simplearkpubid.manager.settings.jats.created'),'token'=>$new]);
                } finally {\ArkJatsIngressGuard::release($gate);}
            }
            $url=$this->_safeApiUrl((string)$request->getUserVar('arkApiUrl'));
            $token=trim((string)$request->getUserVar('arkApiToken'));
            if(!preg_match('/^[a-fA-F0-9]{64}$/D',$token)) throw new Exception('Invalid API token.');
            $protectedToken=$this->_encryptApiToken($token);
            $naan=$this->_apiNaanForContext($contextId);
            $check=$this->_remoteApiRequest($url,$token,['action'=>'check','naan'=>$naan]);
            if ((int)((isset($check['protocol']) ? $check['protocol'] : 0))!==2) throw new Exception('Simple ARK API protocol 2 required.',502);
            $lines=$this->_collectApiSyncRows($request);
            $rows=[];$count=0;
            foreach($lines as $line){
                $cols=explode("\t",rtrim($line,"\r\n"));
                if(count($cols)!==3) throw new Exception('Unexpected binding export format.');
                $rows[]=$cols;
                if(count($rows)===400){$this->_remoteApiRequest($url,$token,['action'=>'sync','naan'=>$naan,'bindings'=>$rows]);$count+=count($rows);$rows=[];}
            }
            if($rows){$this->_remoteApiRequest($url,$token,['action'=>'sync','naan'=>$naan,'bindings'=>$rows]);$count+=count($rows);}
            // Activate only after the connection and the initial import succeed.
            $this->updateSetting($contextId,'arkApiSecret',$protectedToken,'string');
            $this->updateSetting($contextId,'arkApiUrl',$url,'string');
            return new JSONMessage(true,['message'=>__('plugins.pubIds.simplearkpubid.manager.settings.api.connected'),'imported'=>$count]);
        } catch (\Exception $e){
            error_log('[Simple ARK (PubID)] API connection: '.$e->getMessage());
            $key='plugins.pubIds.simplearkpubid.manager.settings.api.connectionFailed';
            if($e->getCode()===401) $key='plugins.pubIds.simplearkpubid.manager.settings.api.expired';
            elseif($e->getCode()===403) $key='plugins.pubIds.simplearkpubid.manager.settings.api.naanMismatch';
            elseif($e->getCode()===422) $key='plugins.pubIds.simplearkpubid.manager.settings.api.invalidUrl';
            elseif($e->getCode()===502) $key='plugins.pubIds.simplearkpubid.manager.settings.api.invalidResponse';
            return new JSONMessage(false,__($key));
        }
    }
    /** Return the journal-selected global or custom NMA without replacing it. */
    public function getArkResolverBaseUrlForApi( $contextId) {
        return $this->_getArkResolverBaseUrl($contextId);
    }
    /** Inbound token grants access only within its own journal. */
    public function verifyJatsToken( $contextId, $token) {
        if(strlen($token)!==64 || !ctype_xdigit($token)) return false;
        $stored=(string)$this->getSetting($contextId,'jatsTokenHash');
        return strlen($stored)===64 && hash_equals($stored,hash('sha256',$token));
    }
    /** A JATS Studio request performs the same persisted assignment as OJS. */

public function mintArticleBySubmissionId( $contextId, $submissionId, $targetPublicationId=null) {
    if($targetPublicationId!==null) throw new Exception('OJS 3.0 does not support publication IDs.');
    if(!$this->getEnabled($contextId)||!$this->isObjectTypeEnabled('Submission',$contextId)) throw new Exception('ARK article identifiers are disabled.');
    ArkInstallationGuard::acquire();
    return DB::transaction(function()use($contextId,$submissionId){
        $row=DB::table('submissions')->where('submission_id',$submissionId)->where('context_id',$contextId)->lockForUpdate()->first();
        $article=$row?Application::getSubmissionDAO()->getById($submissionId,$contextId,false):null;
        if(!$article)throw new Exception('Unknown submission.');
        $existing=$this->_resolveStoredPubIdNormalized($article);
        if($existing!==''){if(!$this->_isExistingBindingUnambiguous($existing,$article))throw new Exception('Existing ARK conflicts with another object.',409);return $existing;}
        $mode=$this->_getArkAssignmentMode($contextId); if($mode==='manual')throw new Exception('Automatic assignment is disabled in manual mode.');
        $ark=$mode==='api'?$this->_mintViaApi($contextId,'article',$submissionId,$article,$article):$this->_buildFreshPublicationArkCandidate($contextId,$article,$article);
        if($ark==='')throw new Exception('Unable to mint ARK.');
        $this->_savePublicationArkById($submissionId,$ark);if($mode==='mint')$this->_advanceSequentialCounterForArk($contextId,$ark);return $ark;
    },3);
}
private function _publicArticleQuery( $contextId) {
    return DB::table('submissions as s')->join('published_submissions as p','p.submission_id','=','s.submission_id')->join('issues as i','i.issue_id','=','p.issue_id')
      ->where('s.context_id',$contextId)->where('s.status',STATUS_PUBLISHED)->where('i.journal_id',$contextId)->where('i.published',1);
}
	public function manage($args, $request) {
		// In OJS/PKP, the verb is usually provided as the first argument ($args[0]).
		// Fall back to request var for compatibility.
		$verb = (is_array($args) && isset($args[0])) ? $args[0] : null;
		if (!$verb && $request) {
			$verb = $request->getUserVar('verb');
		}
		if ($verb === 'exportBindings') {
			$this->_downloadBindingsTsv($request);
			return true; // Should not reach; _downloadBindingsTsv exits.
		}
		if ($verb === 'connectApi' || $verb === 'rotateJatsToken' || $verb === 'revokeJatsToken') {
            return $this->_handleApiSettings($verb, $request);
        }
		// The parent PKP handler also reads the request verb. Do not let an
        // inherited clear/assign action bypass the POST/CSRF bulk guard.
        $requestVerb = $request ? $request->getUserVar('verb') : null;
        if ($requestVerb === 'clearPubIds' || $requestVerb === 'assignPubIds') $verb = $requestVerb;
        if ($verb === 'assignPubIds') $verb = 'bulkAssign'; // also guard PKP's inherited bulk entry point
        if ($verb === 'clearPubIds') $verb = 'bulkDelete';
        if (in_array($verb, array('bulkAssign', 'bulkReassign', 'bulkDelete'), true)) {
			return $this->_handleBulkArkAction($verb, $request);
		}
		return parent::manage($args, $request);
	}

    /** Also cover the inherited PKP manage('assignPubIds') entry point. */
    protected function assignPubIds($request, $context) {
        return $this->_handleBulkArkAction('bulkAssign', $request);
    }

	/**
	 * Stream a TSV file with ARK bindings for the current journal context.
	 * Output is plain TSV only (no HTML).
	 */
	protected function _downloadBindingsTsv($request) {
        $context = $request ? $request->getContext() : null;
        if (!$context || !$this->getEnabled((int)$context->getId())) return;
        $lines = $this->_collectBindings($request, false);
        while (ob_get_level()) @ob_end_clean();
        $contextPathSafe = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string)$context->getPath());
        header('Content-Type: text/tab-separated-values; charset=utf-8');
        header('Content-Disposition: attachment; filename="simpleark_bindings_' . $contextPathSafe . '_' . date('Ymd') . '.tsv"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        echo implode('', $lines);
        exit;
    }

    /**
     * Verify a public page URL against the target journal's own enabled locales.
     * The OJS page router can use a different current-context state when this
     * URL is requested from an administrative component modal. Keep the native
     * URL unchanged unless the target journal itself is multilingual and the
     * language segment is missing.
     */
    public function ensureCanonicalContextLocaleUrl( $url, $context) {
        // OJS 3.0 uses setLocale, not a language segment in the route.
        return $url;
    }

    /** Build a public URL for the downloaded TSV using the journal's primary locale. */
    private function _tsvCanonicalUrl($request, $contextPath, $page, $id, $locale, $publicationId=0) {
        $url = (string) $request->getDispatcher()->url(
            $request,
            ROUTE_PAGE,
            $contextPath,
            $page,
            'view',
            array($id),
            null, null
        );
        $context = $request->getContext();
        if ($context && (string) $context->getPath() === $contextPath) {
            return $this->ensureCanonicalContextLocaleUrl($url, $context);
        }
        return $url;
    }

    /** One source for both the TSV download and authenticated API synchronization. */
    /** Include private reservations without ever constructing a private resource URL. */

private function _collectApiSyncRows($request) {
    $cid=(int)$request->getContext()->getId();$naan=$this->_apiNaanForContext($cid);
    $ids=DB::table('submission_settings as a')->join('submissions as s','s.submission_id','=','a.submission_id')->where('s.context_id',$cid)->where('a.setting_name','pub-id::ark')->pluck('a.setting_value');
    $issues=DB::table('issue_settings as a')->join('issues as i','i.issue_id','=','a.issue_id')->where('i.journal_id',$cid)->where('a.setting_name','pub-id::ark')->pluck('a.setting_value');
    $rows=[];foreach(array_merge($ids,$issues) as $id){$id=$this->_normalizeArk((string)$id);if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[ArkArticleVersions::key($id)]=$id."\tz OJS\t\n";}
    foreach($this->_collectBindings($request,true) as $line){$id=explode("\t",$line,2)[0];if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[ArkArticleVersions::key($id)]=$line;}return array_values($rows);
}

private function _collectBindings($request, $strict=false) {
    $ctx=$request->getContext();$cid=(int)$ctx->getId();$lines=[];
    $articles=$this->_publicArticleQuery($cid)->join('submission_settings as a','a.submission_id','=','s.submission_id')->where('a.setting_name','pub-id::ark')->where('a.locale','')->orderBy('s.submission_id')->get(['s.submission_id as id','a.setting_value as ark']);
    $issues=DB::table('issues as i')->join('issue_settings as a','a.issue_id','=','i.issue_id')->where('i.journal_id',$cid)->where('i.published',1)->where('a.setting_name','pub-id::ark')->where('a.locale','')->orderBy('i.issue_id')->get(['i.issue_id as id','a.setting_value as ark']);
    foreach(['article'=>$articles,'issue'=>$issues] as $type=>$rows)foreach($rows as $r){$ark=$this->_normalizeArk($r->ark);if(!$ark)continue;$url=$strict?$this->_apiBindingUrl($cid,$type,(int)$r->id):$this->_tsvCanonicalUrl($request,$ctx->getPath(),$type,(int)$r->id,null);$lines[]=$ark."\tz OJS\t".$url."\n";}
    return $lines;
}
	protected function _handleBulkArkAction($verb, $request) {
		if (!$request || strtoupper((string) ((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : ''))) !== 'POST') {
			return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.postRequired'));
		}
		if (!method_exists($request, 'checkCSRF') || !$request->checkCSRF()) {
			return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.csrfFailed'));
		}

		$context = $request->getContext();
		$contextId = $context ? (int) $context->getId() : 0;
		if (!$contextId || !$this->getEnabled($contextId)) {
			return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.contextError'));
		}

		if ($verb !== 'bulkDelete') {
			if (!in_array($this->_getArkAssignmentMode($contextId), array('mint','api'), true)) {
				return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.mintModeRequired'));
			}
			$prefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
			if (!preg_match('/^ark:\/?[A-Za-z0-9]{1,32}$/', $prefix)) {
				return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.prefixRequired'));
			}
			if (!$this->isObjectTypeEnabled('Submission', $contextId) && !$this->isObjectTypeEnabled('Issue', $contextId)) {
				return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.noObjectTypes'));
			}
		}

		if (function_exists('set_time_limit') && ((int)ini_get('max_execution_time')===0 || (int)ini_get('max_execution_time')>120)) {
			@set_time_limit(120);
		}

		try {
            ArkInstallationGuard::acquire();
			$result = DB::transaction(function() use ($contextId, $verb) {
				// Installation mutex acquired above, then keep the original journal transaction. Every object change and every
				// counter advance is committed atomically or rolled back together.
				DB::table('journals')
					->where('journal_id', $contextId)
					->lockForUpdate()
					->first();
				return $this->_executeBulkArkAction($contextId, $verb);
			}, 3);
		} catch (\Exception $e) {
			error_log('[Simple ARK (PubID)] Bulk ARK operation failed for context ' . $contextId . ': ' . $e->getMessage());
			return new JSONMessage(false, $e->getCode()===401
                ? __('plugins.pubIds.simplearkpubid.manager.settings.api.expired')
                : __('plugins.pubIds.simplearkpubid.manager.settings.bulk.failed'));
		}

		$messageKey = 'plugins.pubIds.simplearkpubid.manager.settings.bulk.completed.assign';
		if ($verb === 'bulkReassign') {
			$messageKey = 'plugins.pubIds.simplearkpubid.manager.settings.bulk.completed.reassign';
		} elseif ($verb === 'bulkDelete') {
			$messageKey = 'plugins.pubIds.simplearkpubid.manager.settings.bulk.completed.delete';
		}

		return new JSONMessage(true, array(
			'message' => __($messageKey, array(
				'articles' => (int) $result['articles'],
				'issues' => (int) $result['issues'],
				'skipped' => (int) $result['skipped'],
			)),
			'arkAlphaCounter' => (int) $this->getSetting($contextId, 'arkAlphaCounter'),
			'arkNumCounter' => (int) $this->getSetting($contextId, 'arkNumCounter'),
		));
	}

	/** Execute one atomic bulk operation for the active journal. */
	private function _executeBulkArkAction($contextId, $verb) {
		$result = array('articles' => 0, 'issues' => 0, 'skipped' => 0);
		if ($verb === 'bulkDelete') {
			return $this->_deleteAllContextArks($contextId);
		}

		$reassign = ($verb === 'bulkReassign');
		$forbiddenArks = $reassign ? $this->_collectContextArkSet($contextId) : array();
        if ($this->isObjectTypeEnabled('Submission', $contextId)) {
            $rows = DB::table('submissions')->where('context_id',$contextId)->orderBy('submission_id')->get(['submission_id']);
            foreach ($rows as $row) {
                $submissionId = (int)$row->submission_id;
                $publicationId = $submissionId;
                $publication = $submission = Application::getSubmissionDAO()->getById($submissionId,$contextId,false);
                if (!$publication || !$submission) throw new Exception('Unable to load publication target ' . $publicationId . '.');
                if (!$reassign && $this->_resolveStoredPubIdNormalized($publication) !== '') {
                    $result['skipped']++; continue;
                }
                $candidate = $this->_getArkAssignmentMode($contextId) === 'api'
                    ? $this->_mintViaApi($contextId, 'article', $submissionId, $publication, $submission)
                    : $this->_buildFreshPublicationArkCandidate($contextId, $publication, $submission, $forbiddenArks);
                if ($candidate === '' || isset($forbiddenArks[ArkArticleVersions::key($candidate)])) throw new Exception('Unable to mint a unique ARK for publication ' . $publicationId . '.');
                $this->_savePublicationArkById($publicationId, $candidate);
                if ($this->_getArkAssignmentMode($contextId) !== 'api') $this->_advanceSequentialCounterForArk($contextId, $candidate);
                $forbiddenArks[ArkArticleVersions::key($candidate)] = true;
                $result['articles']++;
            }
        }

		if ($this->isObjectTypeEnabled('Issue', $contextId)) {
			$issueIds = DB::table('issues')
				->where('journal_id', $contextId)
				->orderBy('issue_id')
				->pluck('issue_id');
			foreach ($issueIds as $issueIdValue) {
				$issueId = (int) $issueIdValue;
				$issue = DAORegistry::getDAO('IssueDAO')->getById($issueId,null,false);
				if (!$issue) {
					throw new Exception('Unable to load issue target ' . $issueId . '.');
				}
				$currentArk = $this->_resolveStoredPubIdNormalized($issue);
				if (!$reassign && $currentArk !== '') {
					$result['skipped']++;
					continue;
				}
				$candidate = ($this->_getArkAssignmentMode($contextId) === 'api')
                    ? $this->_mintViaApi($contextId, 'issue', $issueId, $issue, null)
                    : $this->_buildFreshIssueArkCandidate($contextId, $issue, $forbiddenArks);
				if ($candidate === '' || isset($forbiddenArks[ArkArticleVersions::key($candidate)])) {
					throw new Exception('Unable to mint a unique ARK for issue ' . $issueId . '.');
				}
				$this->_saveIssueArkById($issueId, $candidate);
                if ($this->_getArkAssignmentMode($contextId) !== 'api') $this->_advanceSequentialCounterForArk($contextId, $candidate);
				$forbiddenArks[ArkArticleVersions::key($candidate)] = true;
				$result['issues']++;
			}
		}

		return $result;
	}

	/** Remove every article and issue ARK in this journal. */
	private function _deleteAllContextArks($contextId) {
		$result = array('articles' => 0, 'issues' => 0, 'skipped' => 0);
		$publicationRows = DB::table('submission_settings as ps')
            ->join('submissions as s','s.submission_id','=','ps.submission_id')
			->where('s.context_id', $contextId)
			->where('ps.setting_name', 'pub-id::ark')
			->whereNotNull('ps.setting_value')
			->where('ps.setting_value', '<>', '')
			->get(array('s.submission_id'));
		$articleIds = array();
		foreach ($publicationRows as $row) {
			$this->_savePublicationArkById((int) $row->submission_id, '');
			$articleIds[(int) $row->submission_id] = true;
		}
		$result['articles'] = count($articleIds);

		$issueIds = DB::table('issue_settings as iss')
			->join('issues as i', 'i.issue_id', '=', 'iss.issue_id')
			->where('i.journal_id', $contextId)
			->where('iss.setting_name', 'pub-id::ark')
			->whereNotNull('iss.setting_value')
			->where('iss.setting_value', '<>', '')
			->distinct()
			->pluck('i.issue_id');
		foreach ($issueIds as $issueId) {
			$this->_saveIssueArkById((int) $issueId, '');
			$result['issues']++;
		}

		return $result;
	}

	/** Collect every existing ARK in the journal so reassign never reuses one. */
	private function _collectContextArkSet($contextId) {
		$arks = array();
		$publicationArks = DB::table('submission_settings as ps')
            ->join('submissions as s','s.submission_id','=','ps.submission_id')
			->where('s.context_id', $contextId)
			->where('ps.setting_name', 'pub-id::ark')
			->whereNotNull('ps.setting_value')
			->where('ps.setting_value', '<>', '')
			->pluck('ps.setting_value');
		$issueArks = DB::table('issue_settings as iss')
			->join('issues as i', 'i.issue_id', '=', 'iss.issue_id')
			->where('i.journal_id', $contextId)
			->where('iss.setting_name', 'pub-id::ark')
			->whereNotNull('iss.setting_value')
			->where('iss.setting_value', '<>', '')
			->pluck('iss.setting_value');
		foreach (array($publicationArks, $issueArks) as $values) {
			foreach ($values as $value) {
				$ark = $this->_normalizeArk((string) $value);
				if ($ark !== '') {
					$arks[ArkArticleVersions::key($ark)] = true;
				}
			}
		}
		return $arks;
	}

    /** Scoped persistence for OJS 3.0: use native typed submission and issue settings. */

private function _savePublicationArkById($id,$ark) {
    $id=(int)$id;$ark=$this->_normalizeArk((string)$ark);
    $article=$id?Application::getSubmissionDAO()->getById($id,null,false):null;if(!$article)throw new Exception('Invalid article target.');
    ArkInstallationGuard::acquire();$this->_assertBindingAvailable($ark,$article);
    $key=['submission_id'=>$id,'locale'=>'','setting_name'=>'pub-id::ark'];
    if($ark==='')DB::table('submission_settings')->where($key)->delete();else DB::table('submission_settings')->updateOrInsert($key,['setting_value'=>$ark,'setting_type'=>'string']);
    DB::flushCaches();return true;
}
	protected function _getArkResolverBaseUrl($contextId) {
		$resolver = trim((string) $this->getSetting((int) $contextId, 'arkResolver'));
		if (!ArkCitationBridge::safeUrl($resolver)) {
			$resolver = self::DEFAULT_ARK_RESOLVER;
		}
		return rtrim($resolver, '/') . '/';
	}

	/**
	 * Determine whether a resolver or resolving URL belongs to ARK CAICYT.
	 */
	public function isCaicytResolvingUrl($url) {
		$url = trim((string) $url);
		if ($url === '') {
			return false;
		}

		// Settings are expected to contain an absolute URL, but accepting a bare
		// host here keeps visual detection robust without altering the saved value.
		if (strpos($url, '//') === 0) {
			$url = 'https:' . $url;
		} elseif (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
			$url = 'https://' . ltrim($url, '/');
		}

		$host = parse_url($url, PHP_URL_HOST);
		return is_string($host)
			&& strcasecmp(rtrim($host, '.'), self::CAICYT_ARK_RESOLVER_HOST) === 0;
	}

	/**
	 * Determine whether the configured global ARK resolver is CAICYT.
	 */
	public function isCaicytResolver($contextId) {
		return $this->isCaicytResolvingUrl($this->_getArkResolverBaseUrl((int) $contextId));
	}

	/**
	 * CSS modifier for the ARK logo configured in a journal context.
	 */
	public function getArkLogoModifier($contextId) {
		return $this->isCaicytResolver((int) $contextId) ? 'arkcaicyt' : 'ark';
	}

	/**
	 * CSS modifier selected from the effective resolving URL.
	 */
	public function getArkLogoModifierForResolvingUrl($url) {
		return $this->isCaicytResolvingUrl($url) ? 'arkcaicyt' : 'ark';
	}

/**
 * Get a public URL to this plugin's styles/img assets.
 */
protected function _getPluginAssetUrl($relativePath) {
	$request = Application::getRequest();
	if (!$request) {
		return null;
	}

	return rtrim($request->getBaseUrl(), '/') . '/' . $this->getPluginPath() . '/' . ltrim($relativePath, '/');
}

/**
 * Convenience for templates: get the appropriate ARK logo URL for this context.
 */
public function getArkLogoUrl($contextId) {
	return $this->_getPluginAssetUrl('styles/img/' . $this->getArkLogoModifier((int) $contextId) . '.png');
}

/**
 * Convenience for templates: DOI logo URL.
 */
public function getDoiLogoUrl() {
	return $this->_getPluginAssetUrl('styles/img/doi.png');
}



/**
 * Add CSS and dynamic CSS variables for logos (ARK / ARK CAICYT / DOI).
 *
 * This is used both in backend (workflow, issue identifiers modal, etc.) and
 * frontend (issue TOC display).
 */
public function addStylesAndIconVars($hookName, $args) {
	$templateMgr = $args[0];
	$request = Application::getRequest();
	if (!$templateMgr || !$request) {
		return false;
	}

	$context = $request->getContext();
	$contextId = $context ? (int) $context->getId() : 0;
	if (!$contextId) {
		return false;
	}
	if (!$this->getEnabled($contextId)) {
		return false;
	}

	// Add stylesheet
	$cssUrl = $this->_getPluginAssetUrl('styles/ark.css');
	if ($cssUrl) {
		// Do not assume specific contexts; let PKP decide.
		$templateMgr->addStyleSheet('simplearkpubid-ark-css', $cssUrl);
	}

	// Dynamic logo URLs: ARK vs ARK CAICYT depends only on the resolver host.
	$arkLogoModifier = $this->getArkLogoModifier($contextId);
	$arkIconUrl = $this->_getPluginAssetUrl('styles/img/' . $arkLogoModifier . '.png');
	$doiIconUrl = $this->_getPluginAssetUrl('styles/img/doi.png');

	// Width differs for the CAICYT wordmark.
	$arkIconWidth = $arkLogoModifier === 'arkcaicyt' ? '64px' : '16px';

	if ($arkIconUrl && $doiIconUrl && method_exists($templateMgr, 'addHeader')) {
		$cssVars = ':root{'
			. '--simplearkpubid-ark-icon:url("' . $arkIconUrl . '");'
			. '--simplearkpubid-ark-icon-w:' . $arkIconWidth . ';'
			. '--simplearkpubid-doi-icon:url("' . $doiIconUrl . '");'
			. '}';
		$templateMgr->addHeader('simplearkpubid-icon-vars', '<style>' . $cssVars . '</style>');
	}

	$template = isset($args[1]) ? $args[1] : '';
	$isFrontendTemplate = is_string($template) && (strpos($template, 'frontend/') !== false);


	// Localized label used when DOI is shown as an external option.
	$externalLabel = __('plugins.pubIds.simplearkpubid.externalOption');
	if ($isFrontendTemplate && method_exists($templateMgr, 'addHeader')) {
		$templateMgr->addHeader(
			'simplearkpubid-priority-i18n',
			'<script>window.simplearkpubidExternalOption=' . json_encode($externalLabel) . ';</script>'
		);
	}

	// Optional: prefer ARK as the primary identifier in article summaries (TOC and other listings).
	$preferArkSummaries = $this->getSetting($contextId, 'preferArkInIssueToc');
	if (($preferArkSummaries === true || $preferArkSummaries === '1') && $isFrontendTemplate && method_exists($templateMgr, 'addHeader')) {
		$scriptUrl = $request->getBaseUrl() . '/' . $this->getPluginPath() . '/js/tocPriority.js';
		$templateMgr->addHeader(
			'simplearkpubid-summary-priority-js',
			'<script src="' . $scriptUrl . '"></script>'
		);
	}

	// Optional: prefer ARK as the primary identifier in the article page (under the title).
	$preferArkArticle = $this->getSetting($contextId, 'preferArkInArticlePage');
	$isArticlePage = is_string($template) && (strpos($template, 'frontend/pages/article') !== false);
	if (($preferArkArticle === true || $preferArkArticle === '1') && $isArticlePage && method_exists($templateMgr, 'addHeader')) {
		$scriptUrl = $request->getBaseUrl() . '/' . $this->getPluginPath() . '/js/articlePriority.js';
		$templateMgr->addHeader(
			'simplearkpubid-article-priority-js',
			'<script src="' . $scriptUrl . '"></script>'
		);
	}

	return false;
}

/**
	 * @copydoc PKPPubIdPlugin::constructPubId()
	 */
	public function constructPubId($pubIdPrefix, $pubIdSuffix, $contextId) {
		$pubIdPrefix = rtrim((string) $pubIdPrefix, '/');
		$pubIdSuffix = ltrim((string) $pubIdSuffix, '/');
		if ($pubIdPrefix === '' || $pubIdSuffix === '') {
			return null;
		}
		return $pubIdPrefix . '/' . $pubIdSuffix;
	}

	/**
	 * Override the default PubIdPlugin::getPubId().
	 *
	 * The base implementation expects a suffix-generation strategy setting
	 * (customId/pattern). Simple ARK uses explicit minting styles and strict
	 * shoulder rules, so we mint here and return the resulting ARK.
	 *
	 * This method only suggests an available candidate; the guarded write is
	 * authoritative and advances counters where appropriate.
	 */

public function getPubId($pubObject) {
    if(!($pubObject instanceof Submission)&&!($pubObject instanceof Issue))return null;
    $stored=$this->_resolveStoredPubIdNormalized($pubObject);if($stored!=='')return $stored;
    $cid=(int)$pubObject->getJournalId();$type=$this->getPubObjectType($pubObject);
    if(!$cid||!$this->isObjectTypeEnabled($type,$cid)||$this->_getArkAssignmentMode($cid)!=='mint')return null;
    return ($type==='Issue'?$this->_buildFreshIssueArkCandidate($cid,$pubObject):$this->_buildFreshPublicationArkCandidate($cid,$pubObject,$pubObject))?:null;
}
public function canBeAssigned($obj){
    if(!($obj instanceof Submission)&&!($obj instanceof Issue))return false;
    $cid=(int)$obj->getJournalId();return $this->isObjectTypeEnabled($this->getPubObjectType($obj),$cid)&&$this->_getArkAssignmentMode($cid)!=='manual'&&$this->_resolveStoredPubIdNormalized($obj)==='';
}
	public function getStoredPubIdNormalized($pubObject) {
		return $this->_resolveStoredPubIdNormalized($pubObject);
	}

	/**
	 * Resolve a stored ARK robustly for Publications and Issues.
	 *
	 * In legacy Issue identifier forms, the Issue object does not always expose
	 * the stored pub id through getStoredPubId(). When that happens, fall back to
	 * getData('pub-id::ark') and finally to issue_settings.
	 */

private function _resolveStoredPubIdNormalized($obj) {
    if(!($obj instanceof Submission)&&!($obj instanceof Issue))return '';
    if(ArkInstallationGuard::held() && $obj->getId())return $this->_normalizeArk($this->_readBinding($obj));
    $ark=$this->_normalizeArk((string)$obj->getStoredPubId('ark'));
    return $ark!==''?$ark:($obj->getId()?$this->_normalizeArk($this->_readBinding($obj)):'');
}
	private function _getStoredIssueArkById($issueId) {
		$issueId = (int) $issueId;
		if (!$issueId) {
			return '';
		}

		return $this->_normalizeArk((string)DB::table('issue_settings')->where(['issue_id'=>$issueId,'locale'=>'','setting_name'=>'pub-id::ark'])->value('setting_value'));
	}

	/**
	 * Detect an Issue object robustly across OJS interfaces.
	 */

private function _isIssueObject($obj){return $obj instanceof Issue;}
	private function _requestHasUserVar($request, $name) {
		if (!$request || !method_exists($request, 'getUserVars')) {
			return false;
		}
		$userVars = $request->getUserVars();
		return is_array($userVars) && array_key_exists($name, $userVars);
	}

	/**
	 * Detect the legacy Issue identifiers request safely.
	 */
	private function _isIssueIdentifiersRequest() {
		$request = Application::getRequest();
		if (!$request) {
			return false;
		}
		if (!(int) $request->getUserVar('issueId')) {
			return false;
		}
		if ($request->getUserVar('submissionId') || $request->getUserVar('representationId') || $request->getUserVar('fileId')) {
			return false;
		}

		$hasRelevantVar = (
			$this->_requestHasUserVar($request, 'pub-id::ark') ||
			$this->_requestHasUserVar($request, $this->getAssignFormFieldName()) ||
			$this->_requestHasUserVar($request, 'clearArk') ||
			$this->_requestHasUserVar($request, 'pubIdPlugIn')
		);
		if ($hasRelevantVar) {
			return true;
		}

		$op = method_exists($request, 'getRequestedOp') ? (string) $request->getRequestedOp() : '';
		return ($op !== '' && in_array($op, array('identifiers', 'updateIdentifiers', 'updateIssueIdentifiers', 'clearPubId', 'clearIssueObjectsPubIds')));
	}

	/**
	 * Truthy helper for checkbox-like request values.
	 */
	private function _isTruthy($value) {
		return ($value === '1' || $value === 1 || $value === true || $value === 'true' || $value === 'on');
	}

	/**
	 * Validate the Issue-only controls in the identifiers form.
	 *
	 * PKPPubIdPluginHelper intentionally refuses to change an identifier once it
	 * exists. Handle manual assignment and re-minting here, but only for an
	 * unpublished Issue. Other public identifier objects are left untouched.
	 */

public function validateLegacyIssueIdentifiersForm($hookName,$args) {
    $form=(isset($args[0]) ? $args[0] : null);if(!$form||!method_exists($form,'getPubObject'))return false;
    $obj=$form->getPubObject();if(!($obj instanceof Submission)&&!($obj instanceof Issue))return false;
    $cid=(int)$form->getContextId();$type=$this->getPubObjectType($obj);if(!$cid||!$this->isObjectTypeEnabled($type,$cid)||(int)$obj->getJournalId()!==$cid)return false;
    $request=Application::getRequest();$manual=$request->getUserVar('manualObjectArk');$assign=$this->_isTruthy($form->getData('assignArk'));$clear=$this->_isTruthy($request->getUserVar('clearArk'));
    if(!$assign&&!$clear&&(!is_string($manual)||trim($manual)===''))return false;
    if(!$form->isValid())return false; // do not mint on invalid POST/CSRF or other form errors
    try{
        ArkInstallationGuard::acquire();$existing=$this->_resolveStoredPubIdNormalized($obj);
        $published=$obj instanceof Issue?$obj->getPublished():(int)$obj->getStatus()===STATUS_PUBLISHED;
        if($published&&$existing!=='')return false;
        $mode=$this->_getArkAssignmentMode($cid);$candidate='';
        if($clear){if($published)throw new Exception(__('plugins.pubIds.simplearkpubid.editor.invalidArk'));}
        elseif($mode==='manual'){$candidate=$this->_normalizeArk((string)$manual);if(!$this->validatePubId($candidate))throw new Exception(__('plugins.pubIds.simplearkpubid.editor.invalidArk'));}
        elseif($assign){$candidate=$mode==='api'?$this->_mintViaApi($cid,$type==='Issue'?'issue':'article',(int)$obj->getId(),$obj,$type==='Issue'?null:$obj):($type==='Issue'?$this->_buildFreshIssueArkCandidate($cid,$obj):$this->_buildFreshPublicationArkCandidate($cid,$obj,$obj));if($candidate==='')throw new Exception(__('plugins.pubIds.simplearkpubid.editor.invalidArk'));}
        else return false;
        $prefix=rtrim(trim((string)$this->getSetting($cid,'arkPrefix')),'/');
        if(!$clear && $prefix!=='' && strpos($candidate,$prefix.'/')!==0)throw new Exception(__('plugins.pubIds.simplearkpubid.editor.missingPrefix',['arkPrefix'=>$prefix]));
        if(!$clear&&!$this->checkBindingDuplicate($candidate,$obj,$cid))throw new Exception($this->getNotUniqueErrorMsg());
        $form->setData('simpleArkCandidate',$candidate);$form->setData('simpleArkApply',true);$form->setData('simpleArkMinted',$assign&&$mode==='mint');
    }catch (\Exception $e){error_log('[Simple ARK] '.$e->getMessage());$form->addError('manualObjectArk',$e->getMessage());$form->addErrorField('manualObjectArk');}
    return false;
}

public function executeLegacyIssueIdentifiersForm($hookName,$args) {
    $form=(isset($args[0]) ? $args[0] : null);if(!$form||!method_exists($form,'getPubObject'))return false;
    $obj=$form->getPubObject();if(!($obj instanceof Submission)&&!($obj instanceof Issue))return false;
    // Prevent PKP helper from generating a second identifier or writing outside our lock.
    $form->setData('assignArk',false);
    if(!$form->getData('simpleArkApply'))return false;
    $ark=(string)$form->getData('simpleArkCandidate');$cid=(int)$form->getContextId();
    ArkInstallationGuard::acquire();
    DB::transaction(function()use($obj,$ark,$cid,$form){$this->setStoredPubId($obj,$ark);if($form->getData('simpleArkMinted'))$this->_advanceSequentialCounterForArk($cid,$ark);});
    return false;
}
public function executeLegacyAssignForm($hookName,$args){
    $form=(isset($args[0]) ? $args[0] : null);if(!$form||!method_exists($form,'getPubObject'))return false;
    $obj=$form->getPubObject();$assign=$this->_isTruthy($form->getData('assignArk'));$form->setData('assignArk',false);
    if(!$assign||(!($obj instanceof Submission)&&!($obj instanceof Issue)))return false;
    $request=Application::getRequest();$cid=(int)$form->getContextId();
    if(!$request->checkCSRF()||strtoupper((string)((isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '')))!=='POST'||(int)$obj->getJournalId()!==$cid||!$this->isObjectTypeEnabled($this->getPubObjectType($obj),$cid))return false;
    if($obj instanceof Submission){$ark=$this->mintArticleBySubmissionId($cid,(int)$obj->getId());$obj->setStoredPubId('ark',$ark);}
    else {ArkInstallationGuard::acquire();DB::transaction(function()use($obj,$cid){if($this->_resolveStoredPubIdNormalized($obj)!=='')return;$mode=$this->_getArkAssignmentMode($cid);if($mode==='manual')return;$ark=$mode==='api'?$this->_mintViaApi($cid,'issue',(int)$obj->getId(),$obj,null):$this->_buildFreshIssueArkCandidate($cid,$obj);if(!$ark)throw new Exception('Unable to mint ARK.');$this->setStoredPubId($obj,$ark);if($mode==='mint')$this->_advanceSequentialCounterForArk($cid,$ark);});}
    return false;
}
	private function _buildFreshPublicationArkCandidate($contextId, $publication, $submission, $forbiddenArks = array()) {
		$prefix = rtrim(trim((string) $this->getSetting($contextId, $this->getPrefixFieldName())), '/');
		if ($prefix === '') {
			return '';
		}
		$currentArk = $this->_resolveStoredPubIdNormalized($publication);
		$shoulder = (string) $this->_getEffectiveShoulder($contextId, $publication, $submission);
		return $this->_buildFreshArkCandidate(
			$contextId,
			$publication,
			$prefix,
			$shoulder,
			$currentArk,
			$forbiddenArks
		);
	}

	/**
	 * Build an unused Issue ARK without changing counters. This also guarantees
	 * that a re-mint does not return the Issue's current identifier.
	 */
	private function _buildFreshIssueArkCandidate($contextId, $issue, $forbiddenArks = array()) {
		$prefix = rtrim(trim((string) $this->getSetting($contextId, $this->getPrefixFieldName())), '/');
		if ($prefix === '') {
			return '';
		}

		$currentArk = $this->_resolveStoredPubIdNormalized($issue);
		$shoulder = (string) $this->_getEffectiveIssueShoulder($contextId, $issue);
		return $this->_buildFreshArkCandidate(
			$contextId,
			$issue,
			$prefix,
			$shoulder,
			$currentArk,
			$forbiddenArks
		);
	}

	/** Build one unique candidate for any supported public-identifier object. */
	private function _buildFreshArkCandidate($contextId, $pubObject, $prefix, $shoulder, $currentArk, $forbiddenArks = array()) {
		$mintStyle = (string) $this->getSetting($contextId, 'arkMintStyle');
		if (!$mintStyle) {
			$mintStyle = 'alphaSeq5cd';
		}

        $random = in_array($mintStyle, ['numRand5cd', 'opaqueRand7cc'], true);
        $attemptLimit = $random ? 100 : ($mintStyle === 'numSeq5cd' ? 100000 : (int)pow(strlen('0123456789abcdefghijkmnpqrstuvwxyz'), 5));
        $occupied = null;
		$start = ($mintStyle === 'numSeq5cd')
			? (int) $this->getSetting($contextId, 'arkNumCounter')
			: (int) $this->getSetting($contextId, 'arkAlphaCounter');

        $deadline=microtime(true)+3;
        for ($offset = 0; $offset < $attemptLimit; $offset++) {
            if(microtime(true)>$deadline)throw new \RuntimeException('ARK candidate search time budget exhausted.',503);
            if (!$random && $offset === 16) $occupied = $this->_occupiedKeysForPrefix($prefix);
			if ($mintStyle === 'opaqueRand7cc') {
				$body = $this->_randomOpaqueBody(7);
			} elseif ($mintStyle === 'numRand5cd') {
				$body = str_pad((string) ArkPhp56::random_int(0, 99999), 5, '0', STR_PAD_LEFT);
			} elseif ($mintStyle === 'numSeq5cd') {
				$n = $start + $offset;
				if ($n < 0) continue;
                if ($n > 99999) break;
				$body = str_pad((string) $n, 5, '0', STR_PAD_LEFT);
			} else {
				$n = max(0, $start) + $offset;
				$body = $this->_alphaEncode($n);
				if ($body === null) break;
			}

			$suffix = $this->_buildMintedSuffix($shoulder, $body, $mintStyle);
			$candidate = $prefix . '/' . $suffix;
			if (ArkArticleVersions::key($candidate) === ArkArticleVersions::key($currentArk) || isset($forbiddenArks[ArkArticleVersions::key($candidate)]) || ($occupied !== null && isset($occupied[ArkArticleVersions::key($candidate)]))) {
				continue;
			}
			if ($this->_isArkCandidateUnique($candidate, $pubObject, $contextId)) {
				return $candidate;
			}
		}

		return '';
	}

    private function _occupiedKeysForPrefix( $prefix) {
        $key = ArkArticleVersions::key($prefix);
        $forms = [$key . '/%', 'ark:/' . substr($key, 4) . '/%'];
        $result = [];
        foreach (['submission_settings', 'issue_settings'] as $table) {
            $query = DB::table($table)->where('setting_name','pub-id::ark')
                ->whereRaw("(REPLACE(LOWER(TRIM(setting_value)), '-', '') LIKE ? OR REPLACE(LOWER(TRIM(setting_value)), '-', '') LIKE ?)", $forms);
            foreach (ArkInstallationGuard::fresh($query)->pluck('setting_value') as $ark) {
                $result[ArkArticleVersions::key((string)$ark)] = true;
            }
        }
        return $result;
    }

    /** OJS's native duplicate check excludes the whole submission and scopes
     * to a journal. New assignments must exclude only the exact target version. */

public function checkDuplicate($pubId,$pubObject,$contextId) { return $this->checkBindingDuplicate($pubId,$pubObject,$contextId); }

    private function checkBindingDuplicate($pubId, $pubObject, $contextId) {
        $ark = $this->_normalizeArk($pubId);
        if ($ark === '') return true;
        return !$this->_bindingConflicts($ark, $pubObject, false);
    }

private function _bindingConflicts( $ark,$obj, $allowLegacyVersions) {
    $key=ArkArticleVersions::key($ark);$forms=[$key,'ark:/'.substr($key,4)];
    $a=DB::table('submission_settings')->where('setting_name','pub-id::ark')->whereRaw("REPLACE(LOWER(TRIM(setting_value)), '-', '') IN (?, ?)",$forms);
    $i=DB::table('issue_settings')->where('setting_name','pub-id::ark')->whereRaw("REPLACE(LOWER(TRIM(setting_value)), '-', '') IN (?, ?)",$forms);
    if($obj instanceof Submission)$a->where('submission_id','<>',(int)$obj->getId());if($obj instanceof Issue)$i->where('issue_id','<>',(int)$obj->getId());
    return ArkInstallationGuard::fresh($a)->first(['submission_id'])!==null||ArkInstallationGuard::fresh($i)->first(['issue_id'])!==null;
}

    private function _isExistingBindingUnambiguous( $ark, $pubObject) {
        return !$this->_bindingConflicts($ark, $pubObject, true);
    }

    private function _readBinding($pubObject) {
        $table = $pubObject instanceof Issue ? 'issue_settings' : 'submission_settings';
        $id = $pubObject instanceof Issue ? 'issue_id' : 'submission_id';
        return (string)ArkInstallationGuard::fresh(DB::table($table)
            ->where($id, (int)$pubObject->getId())->where('setting_name','pub-id::ark')
            ->where('locale',''))->value('setting_value');
    }

    private function _assertBindingAvailable( $ark, $pubObject) {
        ArkInstallationGuard::acquire();
        if ($ark === '' || ArkArticleVersions::key($ark) === ArkArticleVersions::key($this->_normalizeArk($this->_readBinding($pubObject)))) return;
        if (!$this->validatePubId($ark) || !$this->checkBindingDuplicate($ark, $pubObject, 0)) {
            throw new Exception($this->getNotUniqueErrorMsg(), 409);
        }
    }

    private function _lockForValidation( &$errors) {
        try { ArkInstallationGuard::acquire(); return true; }
        catch (\Exception $e) {
            error_log('[Simple ARK (PubID)] ' . $e->getMessage());
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.uniquenessBusy')];
            return false;
        }
    }

    /** Last pre-write check; carry actual API/minted result across PKP's copy of props. */

public function getContextArkConflicts( $contextId) {
    // Older Illuminate lacks fromSub. SQL is bounded by actual assigned ARKs,
    // grouped in the DB, with a separate count and sample (no full table in PHP).
    $key="REPLACE(CASE WHEN LOWER(TRIM(a.setting_value)) LIKE 'ark:/%' THEN CONCAT('ark:', SUBSTRING(LOWER(TRIM(a.setting_value)), 6)) ELSE LOWER(TRIM(a.setting_value)) END, '-', '')";
    $base="SELECT ark_key FROM (SELECT $key AS ark_key, CONCAT('a:',s.submission_id) AS owner_key,s.context_id AS cid FROM submission_settings a JOIN submissions s ON s.submission_id=a.submission_id WHERE a.setting_name='pub-id::ark' AND a.setting_value<>'' UNION ALL SELECT $key AS ark_key,CONCAT('i:',i.issue_id),i.journal_id FROM issue_settings a JOIN issues i ON i.issue_id=a.issue_id WHERE a.setting_name='pub-id::ark' AND a.setting_value<>'') b GROUP BY ark_key HAVING COUNT(DISTINCT owner_key)>1 AND SUM(CASE WHEN cid=? THEN 1 ELSE 0 END)>0";
    $count=(int)(ArkPhp56::rowCount(DB::select("SELECT COUNT(*) AS n FROM ($base) c",[$contextId])));
    $examples=$count?array_map(function($r){return $r->ark_key;},DB::select($base.' ORDER BY ark_key LIMIT 20',[$contextId])):[];
    return ['count'=>$count,'examples'=>$examples];
}


    private function _isArkCandidateUnique($candidate, $pubObject, $contextId) {
        return $this->checkBindingDuplicate($candidate, $pubObject, $contextId);
    }

	/** Advance the configured sequential counter after an ARK is minted. */
	private function _advanceSequentialCounterForArk($contextId, $ark) {
		$mintStyle = (string) $this->getSetting($contextId, 'arkMintStyle');
		if (!$mintStyle) {
			$mintStyle = 'alphaSeq5cd';
		}
		$parsed = $this->_parseArkSuffix($ark, $mintStyle);
		if (!$parsed) {
			return;
		}
		if ($mintStyle === 'numSeq5cd' && preg_match('/^[0-9]{5}$/', $parsed['body5'])) {
			$next = (int) $parsed['body5'] + 1;
			if ($next > (int) $this->getSetting($contextId, 'arkNumCounter')) {
				$this->updateSetting($contextId, 'arkNumCounter', $next, 'int');
			}
		} elseif ($mintStyle === 'alphaSeq5cd') {
			$decoded = $this->_alphaDecode($parsed['body5']);
			if ($decoded !== null) {
				$next = (int) $decoded + 1;
				if ($next > (int) $this->getSetting($contextId, 'arkAlphaCounter')) {
					$this->updateSetting($contextId, 'arkAlphaCounter', $next, 'int');
				}
			}
		}
	}

	/**
	 * Persist or clear the ARK for an Issue directly in issue_settings.
	 */
	private function _saveIssueArkById($issueId, $ark) {
		$issueId = (int) $issueId;
		$ark = $this->_normalizeArk((string) $ark);
		if (!$issueId) {
			return false;
		}

        ArkInstallationGuard::acquire();
        $issue = DAORegistry::getDAO('IssueDAO')->getById($issueId,null,false);
        if (!$issue) throw new Exception('Invalid issue target.');
        $this->_assertBindingAvailable($ark, $issue);
        $key = ['issue_id'=>$issueId,'locale'=>'','setting_name'=>'pub-id::ark'];
        if ($ark === '') DB::table('issue_settings')->where($key)->delete();
        else DB::table('issue_settings')->updateOrInsert($key,['setting_value'=>$ark,'setting_type'=>'string']);
        DB::flushCaches();
		return true;
	}

	/**
	 * Persist Issue ARK changes coming from the legacy identifiers form.
	 */


    public function setStoredPubId(&$pubObject, $pubId)
    {
        $ark = $this->_normalizeArk((string)$pubId);
        if ($pubObject instanceof Submission) {
            $this->_savePublicationArkById((int)$pubObject->getId(), $ark);
        } elseif ($pubObject instanceof Issue) {
            $this->_saveIssueArkById((int)$pubObject->getId(), $ark);
        } else {
            throw new Exception('Unsupported ARK assignment target.');
        }
        $pubObject->setData('pub-id::ark', $ark === '' ? null : $ark);
    }

	/** @copydoc PKPPubIdPlugin::getPubIdType() */
	public function getPubIdType() {
		return 'ark';
	}

	/** @copydoc PKPPubIdPlugin::getPubIdDisplayType() */
	public function getPubIdDisplayType() {
		return 'ARK';
	}

	/** @copydoc PKPPubIdPlugin::getPubIdFullName() */
	public function getPubIdFullName() {
		return 'Archival Resource Key';
	}

	/** @copydoc PKPPubIdPlugin::getResolvingURL() */
	public function getResolvingURL($contextId, $pubId) {
		$pubId = $this->_normalizeArk($pubId);
		return $this->_getArkResolverBaseUrl((int) $contextId) . $pubId;
	}

	/**
	 * @copydoc PKPPubIdPlugin::getPubIdMetadataFile()
	 *
	 * (Kept as minimal stubs to satisfy the PubId interface.)
	 */
	public function getPubIdMetadataFile() {
		return $this->getTemplateResource('arkSuffixEdit.tpl');
	}

	/**
	 * @copydoc PKPPubIdPlugin::getPubIdAssignFile()
	 */
	public function getPubIdAssignFile() {
		return $this->getTemplateResource('arkAssign.tpl');
	}

	/** @copydoc PKPPubIdPlugin::instantiateSettingsForm() */
	public function instantiateSettingsForm($contextId) {
		require_once __DIR__.'/classes/form/SimpleArkPubIdSettingsForm.inc.php';
        return new SimpleArkPubIdSettingsForm($this, $contextId);
	}

	/**
	 * @copydoc PKPPubIdPlugin::getFormFieldNames()
	 */
	public function getFormFieldNames() {
		// No editable suffix field in legacy forms (assignment is checkbox-based).
		return array();
	}

	/**
	 * @copydoc PKPPubIdPlugin::getAssignFormFieldName()
	 */
	public function getAssignFormFieldName() {
		return 'assignArk';
	}

	/** @copydoc PKPPubIdPlugin::getPrefixFieldName() */
	public function getPrefixFieldName() {
		return 'arkPrefix';
	}

	/** @copydoc PKPPubIdPlugin::getSuffixFieldName() */
	public function getSuffixFieldName() {
		return 'arkSuffix';
	}

	/**
	 * @copydoc PKPPubIdPlugin::getSuffixPatternsFieldNames()
	 *
	 * Step-1: no configurable patterns yet.
	 */
	public function getSuffixPatternsFieldNames() {
		return array();
	}

	/** @copydoc PKPPubIdPlugin::getDAOFieldNames() */
	public function getDAOFieldNames() {
		return array('pub-id::ark');
	}

	/** @copydoc PKPPubIdPlugin::getDAOs() */
	public function getDAOs() {
		return [
			DAORegistry::getDAO('IssueDAO'),
			Application::getSubmissionDAO(),
		];
	}

	/** @copydoc PKPPubIdPlugin::isObjectTypeEnabled() */
	public function isObjectTypeEnabled($pubObjectType, $contextId) {
		if (in_array($pubObjectType,['Submission','Publication'],true)) {
			return (bool) $this->getSetting($contextId, 'enablePublicationArk');
		}
		if ($pubObjectType === 'Issue') {
			return (bool) $this->getSetting($contextId, 'enableIssueArk');
		}
		return false;
	}

	/** @copydoc PKPPubIdPlugin::getNotUniqueErrorMsg() */
	public function getNotUniqueErrorMsg() {
		return __('plugins.pubIds.simplearkpubid.editor.arkNotUnique');
	}

	/** @copydoc PKPPubIdPlugin::validatePubId() */
	public function validatePubId($pubId) {
		// Accept both classic and "modern" ARK prefix variants:
		//   - ark:/NAAN/name
		//   - ark:NAAN/name
		return (bool) preg_match('~^ark:/?[A-Za-z0-9]{1,32}/[^\x00-\x20\x7f?#]+$~D', (string) $pubId);
	}

	/**
	 * Get assignment mode (mint/manual) with a safe default.
	 */
	private function _getArkAssignmentMode($contextId) {
		$mode = (string) $this->getSetting((int) $contextId, 'arkAssignmentMode');
		return in_array($mode, array('manual','api'), true) ? $mode : 'mint';
	}

	/**
	 * Normalize whitespace and the ARK label while preserving the selected form.
	 * Both ark:/NAAN/... (classic) and ark:NAAN/... (modern) remain valid.
	 */
	private function _normalizeArk($ark) {
		$ark = trim((string) $ark);
		if ($ark === '') {
			return '';
		}
		// Remove internal whitespace that may be introduced by copy/paste.
		$ark = preg_replace('/\s+/', '', $ark);
		$ark = preg_replace('/^ark\s*:/i', 'ark:', $ark);
		$ark = preg_replace('/^ark:\/+/', 'ark:/', $ark);
		return $ark;
	}


	/**
	 * Link actions (Legacy "Public Identifiers" form).
	 *
	 * We provide a clear action like the DOI plugin does, so Issue identifiers can
	 * be cleared reliably without relying on inline JS in templates.
	 * @copydoc PKPPubIdPlugin::getLinkActions()
	 */

public function getLinkActions($pubObject){return [];}
public function clearIssueObjectsPubIds($issue){
    if(!($issue instanceof Issue))return false;
    $request=Application::getRequest();if(!$request||!$request->checkCSRF()||!$request->getContext()||(int)$request->getContext()->getId()!==(int)$issue->getJournalId())return false;
    ArkInstallationGuard::acquire();return DB::transaction(function()use($issue){foreach(DB::table('published_submissions')->where('issue_id',(int)$issue->getId())->pluck('submission_id') as $id){$a=Application::getSubmissionDAO()->getById((int)$id,(int)$issue->getJournalId(),false);if($a)$this->_savePublicationArkById((int)$id,'');}return true;});
}


	private function _buildSuffixPattern($contextId, $publication, $submission) {
		$mintStyle = (string) $this->getSetting($contextId, 'arkMintStyle');
		if (!$mintStyle) {
			$mintStyle = 'alphaSeq5cd';
		}

		$shoulder = (string) $this->_getEffectiveShoulder($contextId, $publication, $submission);

		$body = null;
		if ($mintStyle === 'opaqueRand7cc') {
			$body = $this->_randomOpaqueBody(7);
		} elseif ($mintStyle === 'numRand5cd') {
			$body = str_pad((string) ArkPhp56::random_int(0, 99999), 5, '0', STR_PAD_LEFT);
		} elseif ($mintStyle === 'numSeq5cd') {
			$n = (int) $this->getSetting($contextId, 'arkNumCounter');
			if ($n < 0 || $n > 99999) {
				$n = 0;
			}
			$body = str_pad((string) $n, 5, '0', STR_PAD_LEFT);
		} else { // alphaSeq5cd
			$n = (int) $this->getSetting($contextId, 'arkAlphaCounter');
			if ($n < 0) {
				$n = 0;
			}
			$body = $this->_alphaEncode($n);
			if ($body === null) {
				$body = '00000';
			}
		}

		return $this->_buildMintedSuffix($shoulder, $body, $mintStyle);
	}

    /** Null denotes a context that has not yet saved its section settings. */
    public function getSectionShoulderMap( $contextId) {
        $raw = $this->getSetting($contextId, 'sectionShoulders');
        if ($raw === null || $raw === '') return null;
        $map = json_decode((string) $raw, true);
        return is_array($map) ? $map : [];
    }

    /** Legacy general shoulder remains a read-only migration fallback. */
    private function _legacyShoulder( $contextId) {
        $base = strtolower(trim((string) $this->getSetting($contextId, 'arkShoulder')));
        return $this->_isValidShoulder($base) ? $base : '';
    }

    /** Sections are keyed by native OJS section ID, not by translated title. */
    public function getSectionShoulderForUi( $contextId, $sectionId) {
        $map = $this->getSectionShoulderMap($contextId);
        if ($map === null) return $this->_legacyShoulder($contextId);
        $value = (isset($map[$sectionId]) ? $map[$sectionId] : '');
        return is_string($value) && $this->_isValidShoulder($value) ? $value : '';
    }

    /** The publication (including a historical version) owns its sectionId. */

private function _getEffectiveShoulder($contextId,$publication,$submission) {
    if(!($submission instanceof Submission)||(int)$submission->getJournalId()!==(int)$contextId)return '';
    return $this->getSectionShoulderForUi((int)$contextId,(int)$submission->getSectionId());
}
public function getEffectiveArticleShoulderForUi($contextId,$article){return $this->_getEffectiveShoulder($contextId,$article,$article);}
    private function _getEffectiveIssueShoulder($contextId, $issue) {
        $contextId = (int) $contextId;
        $value = strtolower(trim((string) $this->getSetting($contextId, 'issueShoulder')));
        if ($this->_isValidShoulder($value)) return $value;
        return $this->getSectionShoulderMap($contextId) === null ? $this->_legacyShoulder($contextId) : '';
    }


	/**
	 * UI helper: return the effective shoulder for an Issue without side effects.
	 *
	 * This is used only to show editors which shoulder will be applied when minting an
	 * ARK for a specific issue.
	 */
	public function getEffectiveIssueShoulderForUi($contextId, $issue) {
		$contextId = (int) $contextId;
		return (string) $this->_getEffectiveIssueShoulder($contextId, $issue);
	}

	/**
	 * Build a suggested suffix for issues.
	 *
	 * Like _buildSuffixPattern(), this is a UI helper and must be fast on large sites.
	 * Uniqueness is enforced on save by validateIssueArk().
	 */
	private function _buildIssueSuffixPattern($contextId, $issue) {
		$mintStyle = (string) $this->getSetting($contextId, 'arkMintStyle');
		if (!$mintStyle) {
			$mintStyle = 'alphaSeq5cd';
		}

		$shoulder = (string) $this->_getEffectiveIssueShoulder($contextId, $issue);

		$body = null;
		if ($mintStyle === 'opaqueRand7cc') {
			$body = $this->_randomOpaqueBody(7);
		} elseif ($mintStyle === 'numRand5cd') {
			$body = str_pad((string) ArkPhp56::random_int(0, 99999), 5, '0', STR_PAD_LEFT);
		} elseif ($mintStyle === 'numSeq5cd') {
			$n = (int) $this->getSetting($contextId, 'arkNumCounter');
			if ($n < 0 || $n > 99999) {
				$n = 0;
			}
			$body = str_pad((string) $n, 5, '0', STR_PAD_LEFT);
		} else { // alphaSeq5cd
			$n = (int) $this->getSetting($contextId, 'arkAlphaCounter');
			if ($n < 0) {
				$n = 0;
			}
			$body = $this->_alphaEncode($n);
			if ($body === null) {
				$body = '00000';
			}
		}

		return $this->_buildMintedSuffix($shoulder, $body, $mintStyle);
	}


	private function _isValidShoulder($shoulder) {
		return (bool) preg_match('/^[a-km-np-z]{1,2}[1-9]$/', (string) $shoulder);
	}

	/** Build the final name from a shoulder, generated body and control value. */
	private function _buildMintedSuffix($shoulder, $body, $mintStyle) {
		$input = (string) $shoulder . (string) $body;
		$control = ($mintStyle === 'opaqueRand7cc')
			? $this->_computeCheckCharacter($input)
			: $this->_computeCheckDigit($input);
		return $input . $control;
	}

	/** Generate an opaque body with the ARK-safe lowercase alphabet (no l/o). */
	private function _randomOpaqueBody($length) {
		$alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
		$length = max(1, (int) $length);
		$last = strlen($alphabet) - 1;
		$out = '';
		for ($i = 0; $i < $length; $i++) {
			$out .= $alphabet[ArkPhp56::random_int(0, $last)];
		}
		return $out;
	}

	/** Compute an alphanumeric control character with the same safe alphabet. */
	private function _computeCheckCharacter($input) {
		$alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
		$base = strlen($alphabet);
		$input = strtolower((string) $input);
		$sum = 0;
		$len = strlen($input);
		for ($i = 0; $i < $len; $i++) {
			$pos = strpos($alphabet, $input[$i]);
			if ($pos === false) {
				return '';
			}
			$sum += ($pos * ($i + 1));
		}
		$index = ($base - ($sum % $base)) % $base;
		return $alphabet[$index];
	}

	/**
	 * Compute numeric check digit (0-9) for the provided input string.
	 * The input must contain only allowed chars (digits and lowercase letters excluding l/o).
	 */
	private function _computeCheckDigit($input) {
		$alphabet = '0123456789abcdefghijkmnpqrstuvwxyz'; // no l, no o
		$input = (string) $input;
		$sum = 0;
		$len = strlen($input);
		for ($i = 0; $i < $len; $i++) {
			$ch = $input[$i];
			$pos = strpos($alphabet, $ch);
			if ($pos === false) {
				// Unknown char: fall back to 0.
				$pos = 0;
			}
			$sum += ($pos * ($i + 1));
		}
		$digit = (10 - ($sum % 10)) % 10;
		return (string) $digit;
	}

	/** Encode an integer into a fixed 5-character string (base-34, lowercase, no l/o). */
	private function _alphaEncode($n) {
		$alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
		$base = strlen($alphabet);
		$max = (int) pow($base, 5) - 1;
		if (!is_int($n)) {
			$n = (int) $n;
		}
		if ($n < 0 || $n > $max) {
			return null;
		}
		$out = '';
		for ($i = 0; $i < 5; $i++) {
			$rem = $n % $base;
			$out = $alphabet[$rem] . $out;
			$n = ArkPhp56::intdiv($n, $base);
		}
		return $out;
	}

	/** Decode a 5-character base-34 string; returns int or null. */
	private function _alphaDecode($s) {
		$alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
		$base = strlen($alphabet);
		$s = (string) $s;
		if (strlen($s) !== 5) {
			return null;
		}
		$n = 0;
		for ($i = 0; $i < 5; $i++) {
			$pos = strpos($alphabet, $s[$i]);
			if ($pos === false) {
				return null;
			}
			$n = ($n * $base) + $pos;
		}
		return $n;
	}

	/**
	 * Parse an ARK string according to the active mint style.
	 * Legacy styles use 5 characters + a numeric check digit. The opaque style
	 * uses 7 random alphanumeric characters + an alphanumeric control character.
	 */
	private function _parseArkSuffix($ark, $mintStyle = 'alphaSeq5cd') {
		$ark = (string) $ark;
		$pos = strrpos($ark, '/');
		if ($pos === false) {
			return null;
		}
		$suffix = substr($ark, $pos + 1);
		$len = strlen($suffix);
		$coreLength = ($mintStyle === 'opaqueRand7cc') ? 8 : 6;
		if ($len < $coreLength) {
			return null;
		}
		$shoulder = '';
		$core = substr($suffix, -$coreLength);
		if ($len > $coreLength) {
			$shoulder = substr($suffix, 0, $len - $coreLength);
			if (!$this->_isValidShoulder($shoulder)) {
				return null;
			}
		}

		if ($mintStyle === 'opaqueRand7cc') {
			$body = substr($core, 0, 7);
			$checkCharacter = substr($core, 7, 1);
			if (!preg_match('/^[0-9a-km-np-z]{7}$/', $body)
					|| !preg_match('/^[0-9a-km-np-z]$/', $checkCharacter)) {
				return null;
			}
			return array(
				'shoulder' => $shoulder,
				'body' => $body,
				'checkCharacter' => $checkCharacter,
				'suffixLen' => $len,
			);
		}

		$body5 = substr($core, 0, 5);
		$checkDigit = substr($core, 5, 1);
		if (!preg_match('/^[0-9]$/', $checkDigit)) {
			return null;
		}
		// body5 may be numeric-only or alphanumeric using our restricted alphabet.
		if (!preg_match('/^[0-9a-z]{5}$/', $body5)) {
			return null;
		}
		if (preg_match('/[lo]/', $body5)) {
			// Disallow l/o anywhere.
			return null;
		}
		return array(
			'shoulder' => $shoulder,
			'body5' => $body5,
			'body' => $body5,
			'checkDigit' => $checkDigit,
			'checkCharacter' => $checkDigit,
			'suffixLen' => $len,
		);
	}


	/** @var bool Prevent repeated stylesheet injection */
	private static $tocCssAdded = false;

	/**
	 * Add minimal CSS for ARK in Issue table of contents.
	 */
	private function addArkStyleSheet() {
		if (self::$tocCssAdded) {
			return;
		}
		// Be defensive: only try when the web app is available.
		$request = Application::getRequest();
		if (!$request) {
			return;
		}
		$templateMgr = TemplateManager::getManager($request);
		if (!$templateMgr) {
			return;
		}
		$url = $request->getBaseUrl() . '/' . $this->getPluginPath() . '/styles/ark.css';
		$templateMgr->addStyleSheet('simpleArkPubIdTocCSS', $url);
		self::$tocCssAdded = true;
	}


	public function addArkToArticleSummary($hookName, $args) {
		$templateMgr =& $args[1];
		$output =& $args[2];

		$request = Application::getRequest();
		$context = $request ? $request->getContext() : null;
		$contextId = $context ? (int) $context->getId() : 0;

		// Allow turning this display on/off (default: enabled).
		$display = $contextId ? $this->getSetting($contextId, 'displayInIssueToc') : null;
		if ($display === false || $display === '0') {
			return false;
		}

		$submission = $templateMgr->get_template_vars('article');
		if (!$submission) {
			return false;
		}

		$publication = $submission;
		if (!$publication) {
			return false;
		}

		// Defensive: avoid inserting the same block twice for the same article
		$marker = "simpleark_toc_article-" . $submission->getId();
		if (strpos((string) $output, $marker) !== false) {
			return false;
		}


		$ark = $publication->getData('pub-id::ark');
		$ark = $this->_normalizeArk($ark);
		if (empty($ark)) {
			return false;
		}

		$arkUrl = $this->getResolvingURL($contextId, $ark);

		$templateMgr->assign('simpleArkTocArk', $ark);
		$templateMgr->assign('simpleArkTocArkUrl', $arkUrl);
		$templateMgr->assign('simpleArkTocLogoModifier', $this->getArkLogoModifierForResolvingUrl($arkUrl));
		$templateMgr->assign('simpleArkTocArticleId', $submission->getId());

		$output = (string) $output . $templateMgr->fetch($this->getTemplateResource('ark_summary.tpl'));

		$this->addArkStyleSheet();
		return false;
	}


}

