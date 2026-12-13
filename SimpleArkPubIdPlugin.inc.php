<?php

/**
 * Copyright (c) 2026 Ismael Cáceres-Correa.
 * Affiliation: Realidad e Historia. AGPL-3.0-only.
 *
 * @file plugins/pubIds/simplearkpubid/SimpleArkPubIdPlugin.inc.php
 *
 *
 */

use ArkOjs32Database as DB;
use Illuminate\Support\Str;
import('lib.pkp.classes.plugins.LazyLoadPlugin');
import('classes.plugins.PubIdPlugin');
import('classes.publication.Publication');
import('classes.submission.Submission');
import('classes.issue.Issue');
import('lib.pkp.classes.linkAction.LinkAction');
import('lib.pkp.classes.linkAction.request.RemoteActionConfirmationModal');
import('lib.pkp.classes.core.JSONMessage');
require_once __DIR__.'/classes/ArkPhp74.php';
require_once __DIR__.'/classes/ArkOjs32Database.php';
require_once __DIR__.'/classes/ArkLegacyRoute.php';
foreach (['ArkQualifierResolver','ArkArticleVersions','ArkInstallationGuard','ArkCitationBridge','ArkErc','ArkInfoExtensions','ArkJatsIngressGuard','ArkNaanPolicy','ArkPublicApiTransport','ArkPublicHelp','ArkResolverQuery','ArkResourceInfo'] as $arkClass) {
    require_once __DIR__.'/classes/'.$arkClass.'.php';
}
class SimpleArkPubIdPlugin extends PubIdPlugin {

	private ?ArkCitationBridge $citationBridge = null;
    // Validation props are passed by value by PKP; carry the actual candidate
    // into the subsequent repository edit in this same request.
    private array $validatedPublicationArks = [];
    private array $validatedIssueArks = [];
	public function citationBridge(): ArkCitationBridge { return $this->citationBridge ??= new ArkCitationBridge($this); }

	private const DEFAULT_ARK_RESOLVER = 'https://n2t.net/';
	private const CAICYT_ARK_RESOLVER_HOST = 'id.caicyt.gov.ar';

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		$success = parent::register($category, $path, $mainContextId);
		if (!Config::getVar('general', 'installed') || defined('RUNNING_UPGRADE')) {
			return $success;
		}

		if ($success && $this->getEnabled($mainContextId)) {
            $this->addLocaleData();
            HookRegistry::register('Publication::getProperties', [$this, 'modifyObjectPropertyValues']);
            HookRegistry::register('Issue::getProperties::summaryProperties', [$this, 'modifyObjectProperties']);
            HookRegistry::register('Issue::getProperties::fullProperties', [$this, 'modifyObjectProperties']);
            HookRegistry::register('Issue::getProperties::values', [$this, 'modifyObjectPropertyValues']);
			HookRegistry::register('Publication::validate', [$this, 'validatePublicationArk']);
            HookRegistry::register('Publication::edit', [$this, 'guardPublicationEdit'], HOOK_SEQUENCE_LATE);
            HookRegistry::register('Publication::publish::before', [$this, 'guardPublicationStatusWrite'], HOOK_SEQUENCE_LATE);
            HookRegistry::register('Publication::unpublish::before', [$this, 'guardPublicationStatusWrite'], HOOK_SEQUENCE_LATE);
            HookRegistry::register('Publication::add', [$this, 'guardNewPublicationArk'], HOOK_SEQUENCE_NORMAL);
            HookRegistry::register('Publication::version', [$this, 'clearArkOnNewVersion']);
			HookRegistry::register('issuedao::_deletepubid', [$this, 'guardNativeIssueClear']);
            HookRegistry::register('publicidentifiersform::validate', [$this, 'validateLegacyIssueIdentifiersForm']);
			HookRegistry::register('publicidentifiersform::execute', [$this, 'executeLegacyIssueIdentifiersForm']);
			HookRegistry::register('Form::config::before', [$this, 'addPublicationFormFields']);
			HookRegistry::register('Templates::Article::Details', [$this, 'addHistoricalArticleArk']);
            HookRegistry::register('Templates::Issue::Issue::Article', [$this, 'addArkToArticleSummary']);
			HookRegistry::register('TemplateManager::display', [$this, 'addStylesAndIconVars']);
			HookRegistry::register('LoadHandler', [$this, 'setLocalResolverHandler']);
			HookRegistry::register('Templates::Common::Sidebar', [new \ArkPublicHelp($this), 'display']);
			HookRegistry::register('CitationStyleLanguage::citation', [$this->citationBridge(), 'citation'], HOOK_SEQUENCE_LATE);
		}

		return $success;
	}

    public function guardNativeIssueClear($hookName, $args) {
        $params = $args[1] ?? [];
        if (is_array($params) && ($params[0] ?? '') === 'pub-id::ark') ArkInstallationGuard::acquire();
        return false;
    }

    /** The 3.2 IssueDAO reads all settings, but rewrites all registered fields
     * on every metadata edit. ARK is managed solely by explicit plugin writes
     * and the native clear action, so do not register it for generic rewrites. */
    public function getAdditionalFieldNames($hookName, $params) {
        if (isset($params[0]) && $params[0] instanceof IssueDAO) return false;
        return parent::getAdditionalFieldNames($hookName, $params);
    }

    /** ADOdb plugin settings cache is not transaction-aware. The sequential
     * counters must be read/written on the same PDO as the binding. */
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
		$request = Application::get()->getRequest();
		$router = $request ? $request->getRouter() : null;
		$requestedArgs = $router ? (array) $router->getRequestedArgs($request) : array();


		$isLocalResolver = ($page === 'simpleark' && in_array($op, array('resolve', 'status', 'api'), true));
        $isLegacyResolver = $page === 'gateway' && $op === 'plugin'
            && ArkLegacyRoute::extract($requestedArgs, (string)($_SERVER['REQUEST_URI'] ?? ''), $request->getUserVar('ark')) !== null;
		if (!$isLocalResolver && !$isLegacyResolver) {
			return false;
		}

		$page = 'simpleark';
		$op = $isLegacyResolver ? 'resolve' : $op;
		require_once __DIR__.'/pages/SimpleArkResolverHandler.inc.php';
        require_once __DIR__.'/pages/SimpleArkApiHandler.inc.php';
        if (!defined('SIMPLEARKPUBID_PLUGIN_NAME')) define('SIMPLEARKPUBID_PLUGIN_NAME', $this->getName());
        define('HANDLER_CLASS', $op === 'api' ? 'SimpleArkApiHandler' : 'SimpleArkResolverHandler');
		return true;
	}

	/**
	 * Resolve an ARK only inside the active journal and only to published content.
	 * Returns an OJS-generated canonical URL, never a stored external URL.
	 */
	public function resolveLocalArk($ark, $request, ?array &$resource = null) {
        $resource = null;
		$context = $request ? $request->getContext() : null;
		$contextId = $context ? (int) $context->getId() : 0;
		if (!$contextId || !$this->getEnabled($contextId)) {
			return null;
		}

		$ark = trim(rawurldecode((string) $ark));
		$ark = preg_replace('/[?#].*$/', '', $ark);
		$ark = preg_replace('/^ark:/i', 'ark:', $ark);
		if ($ark === '' || strlen($ark) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $ark)) {
			return null;
		}
		if (!preg_match('#^ark:/?[A-Za-z0-9]{1,32}/.+$#', $ark)) {
			return null;
		}

		// Virtual service bindings for external verification. They are resolved
		// dynamically per journal and are intentionally absent from TSV exports.
		$arkPrefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
		if (preg_match('#^ark:/?([A-Za-z0-9]{1,32})$#i', $arkPrefix, $prefixMatch)
				&& preg_match('#^ark:/?([A-Za-z0-9]{1,32})/(status|servicestatus)/?$#i', $ark, $serviceMatch)
				&& $prefixMatch[1] === $serviceMatch[1]) {
			return $request->getDispatcher()->url(
				$request,
				ROUTE_PAGE,
				$context->getPath(),
				'simpleark',
				'status'
			);
		}

        // Query all possible registered ancestors together, never one SQL query per qualifier.
        // Include all publication versions, not just the current one.
        // OJS 3.2 stores issueId as non-localized publication metadata (see native OAIDAO).
        // A left join preserves known private/unbound ARKs so they cannot fall through to an ancestor.
        $candidates = ArkQualifierResolver::candidates($ark);
        if (!$candidates) return null;
        $keys = ArkQualifierResolver::lookupKeys($candidates);
        $articles = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 'p.submission_id', '=', 's.submission_id')
            ->leftJoin('publication_settings as pi', function ($join) {
                $join->on('pi.publication_id', '=', 'p.publication_id')
                    ->where('pi.setting_name', '=', 'issueId')->where('pi.locale', '=', '');
            })
            ->leftJoin('issues as ai', DB::raw('CAST(ai.issue_id AS CHAR(20))'), '=', 'pi.setting_value')
            ->where('s.context_id', $contextId)
            ->where('ps.setting_name', 'pub-id::' . $this->getPubIdType())
            ->whereIn(DB::raw("REPLACE(LOWER(TRIM(ps.setting_value)), '-', '')"), $keys)
            ->select('ps.setting_value as ark', 's.submission_id as object_id', 'p.publication_id', 'p.version', 's.current_publication_id', 's.status as object_status', 'p.status as publication_status', 'ai.published as issue_published', 'ai.journal_id as issue_context_id');
        $issues = DB::table('issue_settings as iss')
            ->join('issues as i', 'i.issue_id', '=', 'iss.issue_id')
            ->where('i.journal_id', $contextId)
            ->where('iss.setting_name', 'pub-id::' . $this->getPubIdType())
            ->whereIn(DB::raw("REPLACE(LOWER(TRIM(iss.setting_value)), '-', '')"), $keys)
            ->select('iss.setting_value as ark', 'i.issue_id as object_id', 'i.published as object_status');
        // Preserve the database's comparison semantics (including legacy case-insensitive
        // collations), while always prioritizing literal matches and longer ancestors.
        $matches = []; $owners = [];
        $articleRows = $articles->get()->all();
        usort($articleRows, [ArkArticleVersions::class, 'compareBindings']);
        foreach (['article' => $articleRows, 'issue' => $issues->get()] as $page => $rows) {
            foreach ($rows as $row) {
                $entry = [$page, $row];
                $key = ArkArticleVersions::key((string)$row->ark);
                $owners[$key][$page . ':' . (int)$row->object_id] = true;
                $matches[$key] ??= $entry;
            }
        }
        foreach ($candidates as $candidate => $suffix) {
            $key = ArkArticleVersions::key($candidate);
            $entry = $matches[$key] ?? null;
            if (count($owners[$key] ?? []) > 1) return null;
            if (!$entry) continue;
            [$page, $row] = $entry;
            // A known but unpublished object must not disclose its contents or fall
            // through to a different, less-specific registered resource.
            if ($page === 'article') {
                if ((int)$row->object_status !== STATUS_PUBLISHED || (int)$row->publication_status !== STATUS_PUBLISHED
                    || !(int)$row->issue_published || (int)$row->issue_context_id !== $contextId) return null;
            } elseif (!(int)$row->object_status) return null;

            $parsed = ArkQualifierResolver::parse($suffix);
            $anchorArk=(string)$row->ark;
            // Retain pre-existing numeric custom paths on issues.
            if($page==='issue' && is_int($parsed['version'])) $parsed=ArkQualifierResolver::parse($suffix,false);
            $operation = ArkQualifierResolver::operation(ArkQualifierResolver::requestQuery());
            // Numbers are siblings, not versions. Follow the explicit editorial current pointer.
            if ($page === 'issue' && $parsed['version'] !== null) {
                $wanted=$parsed['version'];
                if (!is_string($wanted)) return null;
                $issueRows=DB::table('issues as i')->leftJoin('issue_settings as a',function($j){$j->on('a.issue_id','=','i.issue_id')->where('a.setting_name','pub-id::ark')->where('a.locale','');})
                    ->where('i.journal_id',$contextId)->where('i.published',1)->orderBy('i.date_published')->orderBy('i.issue_id')->get(['i.issue_id as object_id','i.date_published','a.setting_value as ark']);
                $family=[];$boundIndex=null;
                foreach($issueRows as $i) { if(isset($family[(int)$i->object_id]))continue; $family[(int)$i->object_id]=$i; }
                $ordered=array_values($family);
                foreach($ordered as $k=>$i) if((int)$i->object_id===(int)$row->object_id) $boundIndex=$k;
                if ($boundIndex===null) return null;
                $current=(int)DB::table('issues')->where('journal_id',$contextId)->where('published',1)->where('current',1)->value('issue_id');
                switch ($wanted) { case 'current': $chosen=$family[$current]??null; break; case 'latest': $chosen=end($ordered); break; case 'first': $chosen=reset($ordered); break; case 'previous': $chosen=$ordered[$boundIndex-1]??null; break; case 'next': $chosen=$ordered[$boundIndex+1]??null; break; default: $chosen=null; }
                if(!$chosen) return null;
                // A sibling without ARK can be resolved natively, but cannot be cited using the anchor's ARK.
                if(trim((string)$chosen->ark)==='') {
                    if($operation!==null || $parsed['selectors']) return null;
                    return $request->url($context->getPath(),'issue','view',[(int)$chosen->object_id]);
                }
                $row=$chosen;
            }
            $resource = ['page'=>$page, 'id'=>(int)$row->object_id, 'publicationId'=>(int)($row->publication_id ?? 0), 'ark'=>(string)$row->ark, 'suffix'=>$suffix];
            $path = [(int)$row->object_id];
            $resource['anchorArk']=$anchorArk;
            $resource['dynamic']=$suffix!=='';
            $versionedPath = false;
            if ($page === 'article') {
                $pid = (int)$row->publication_id;
                $resource['version'] = (int)$row->version;
                if ($parsed['version'] !== null || in_array($operation,['versions','all'],true)) {
                    $versions = DB::table('publications as p')
                        ->join('publication_settings as pi', function ($join) {
                            $join->on('pi.publication_id', '=', 'p.publication_id')
                                ->where('pi.setting_name', '=', 'issueId')->where('pi.locale', '=', '');
                        })
                        ->join('issues as i', DB::raw('CAST(i.issue_id AS CHAR(20))'), '=', 'pi.setting_value')
                        ->leftJoin('publication_settings as ps', function ($join) {
                            $join->on('ps.publication_id', '=', 'p.publication_id')
                                ->where('ps.setting_name', '=', 'pub-id::ark')->where('ps.locale', '=', '');
                        })
                        ->where('p.submission_id', (int)$row->object_id)
                        ->where('p.status', STATUS_PUBLISHED)
                        ->where('i.journal_id', $contextId)->where('i.published', 1)
                        ->select('p.publication_id', 'p.version', 'ps.setting_value as ark')->get();
                    $resource['versions']=ArkQualifierResolver::versionInventory($versions,(string)$row->ark);
                    $selected = $parsed['version']===null ? (object)['publication_id'=>$row->publication_id,'version'=>$row->version,'ark'=>$row->ark] : ArkQualifierResolver::chooseVersion($versions,$parsed['version'],(int)$row->version,(int)$row->current_publication_id);
                    if (!$selected) return null;
                    $pid = (int)$selected->publication_id;
                    $resource['publicationId'] = $pid;
                    $resource['version'] = (int)$selected->version;
                    $resource['requestedVersion'] = $parsed['version'];
                    if(is_int($parsed['version']) && (int)$selected->version!==$parsed['version']) $resource['versionFallback']=true;
                    $selectedArk = $this->_normalizeArk($selected->ark ?? '');
                    // A copied legacy ARK is not an independent version identifier.
                    // If the selected version shares it, retain an unambiguous qualifier.
                    $shared = false;
                    if ($selectedArk !== '') {
                        foreach ($versions as $v) {
                            if ((int)$v->publication_id !== $pid && ArkArticleVersions::key((string)($v->ark ?? '')) === ArkArticleVersions::key($selectedArk)) {
                                $shared = true; break;
                            }
                        }
                    }
                    if($parsed['version']!==null) $resource['ark'] = !$shared && $this->validatePubId($selectedArk)
                        ? $selectedArk : (string)$row->ark . '.' . (int)$selected->version;
                }
                $versionedPath = $pid !== (int)$row->current_publication_id;
                if ($versionedPath) { $path[] = 'version'; $path[] = $pid; }
            }
            if ($suffix === '' && !in_array($operation,['all','formats','languages','partof'],true)) {
                return $request->url($context->getPath(), $page, 'view', $path);
            }
            $primary = (string)$context->getPrimaryLocale();
            $locale = ArkQualifierResolver::uiLocale($parsed['language'], (array)$context->getSupportedLocales(), $primary);
            if ($parsed['selectors'] || in_array($operation,['all','formats','languages'],true)) {
                // One query for all representations: local file MIME plus remote
                // URL/label for offline format inference when no MIME exists.
                if ($page === 'article') {
                    $galleys = DB::table('publication_galleys as g')
                        ->leftJoin('submission_files as sf', function ($join) use ($row) {
                            $join->on('sf.file_id', '=', 'g.file_id')->where('sf.submission_id', '=', (int) $row->object_id);
                        })
                        ->leftJoin('submission_files as newer', function ($join) {
                            $join->on('newer.file_id', '=', 'sf.file_id')->on('newer.revision', '>', 'sf.revision');
                        })
                        ->whereNull('newer.file_id')
                        ->where('g.publication_id', (int)$resource['publicationId'])
                        ->where(function ($q) {
                            $q->whereNotNull('sf.file_id')->orWhere(function ($remote) {
                                $remote->whereNotNull('g.remote_url')->where('g.remote_url', '<>', '');
                            });
                        })
                        ->select('g.galley_id', 'g.locale', 'g.url_path', 'g.seq', 'g.remote_url', 'g.label', 'sf.file_type as mime')->get();
                } else {
                    $galleys = DB::table('issue_galleys as g')
                        ->join('issue_files as f', 'f.file_id', '=', 'g.file_id')
                        ->where('g.issue_id', (int)$row->object_id)
                        ->where('f.issue_id', (int)$row->object_id)
                        ->select('g.galley_id', 'g.locale', 'g.url_path', 'g.seq', 'f.file_type as mime')->get();
                }
                $resource['representations']=ArkQualifierResolver::representationInventory($galleys);
                $galleyId = ArkQualifierResolver::selectGalley($parsed, $galleys, $primary);
                if ($galleyId !== null) {
                    $galleyPath = $galleyId;
                    if ($page === 'article') {
                        // OJS ArticleHandler redirects a numeric galley ID with a
                        // custom urlPath to an unversioned URL. Preserve the selected
                        // version by using the native best galley ID in this case.
                        foreach ($galleys as $galley) {
                            if ((int)$galley->galley_id === $galleyId) {
                                $galleyPath = $galley->url_path ?: $galleyId;
                                break;
                            }
                        }
                    }
                    $path[] = $galleyPath;
                }
            }
            if ($page==='article' && in_array($operation,['partof','all'],true)) {
                $parent=DB::table('publications as p')->join('publication_settings as pi', function ($join) {
                        $join->on('pi.publication_id', '=', 'p.publication_id')
                            ->where('pi.setting_name', '=', 'issueId')->where('pi.locale', '=', '');
                    })
                    ->join('issues as i', DB::raw('CAST(i.issue_id AS CHAR(20))'), '=', 'pi.setting_value')
                    ->leftJoin('issue_settings as a',function($j){$j->on('a.issue_id','=','i.issue_id')->where('a.setting_name','pub-id::ark')->where('a.locale','');})
                    ->where('p.publication_id',(int)$resource['publicationId'])->where('p.submission_id',(int)$resource['id'])->where('p.status',3)->where('i.journal_id',$contextId)->where('i.published',1)->first(['i.issue_id','i.volume','i.number','i.year','a.setting_value as ark']);
                if($parent) $resource['partof']=['type'=>'issue','ark'=>$parent->ark?:null,'volume'=>$parent->volume,'number'=>$parent->number,'year'=>$parent->year,'url'=>$request->url($context->getPath(),'issue','view',[(int)$parent->issue_id])];
            }
            // OJS 3.2 selects the interface locale through setLocale.
            // All destinations stay inside native OJS routes.
            return $request->getDispatcher()->url($request, ROUTE_PAGE, $context->getPath(), $page, 'view', $path, $locale !== null ? ['setLocale' => $locale] : null);
        }
        return null;
    }

	/** @copydoc Plugin::getDisplayName() */
	public function getDisplayName() {
		return __('plugins.pubIds.simplearkpubid.displayName');
	}

	/** @copydoc Plugin::getDescription() */
	public function getDescription() {
		return __('plugins.pubIds.simplearkpubid.description');
	}


    /** Context-specific connection state. Credentials are never sent to the settings form. */
    public function hasApiToken($contextId): bool {
        return trim((string)$this->getSetting((int)$contextId,'arkApiSecret')) !== '';
    }
    public function hasJatsToken($contextId): bool {
        return trim((string)$this->getSetting((int)$contextId,'jatsTokenHash')) !== '';
    }
    private function _secretKey(): string {
        $root = trim((string) Config::getVar('files','files_dir'));
        if ($root === '' || !is_dir($root)) throw new Exception('Protected files directory unavailable.');
        $path = rtrim($root,'/\\') . DIRECTORY_SEPARATOR . '.simplearkpubid-api-key';
        if (!is_file($path)) {
            $fh = @fopen($path,'x+b');
            if ($fh) {
                @chmod($path,0600);
                fwrite($fh,random_bytes(32)); fflush($fh); fclose($fh);
            }
        }
        $key = @file_get_contents($path);
        if (!is_string($key) || strlen($key)!==32) throw new Exception('API credential key unavailable.');
        return $key;
    }
    private function _encryptApiToken(string $token): string {
        $iv=random_bytes(12);$tag='';
        $data=openssl_encrypt($token,'aes-256-gcm',$this->_secretKey(),OPENSSL_RAW_DATA,$iv,$tag);
        if ($data===false) throw new Exception('Unable to protect API credential.');
        return base64_encode($iv.$tag.$data);
    }
    private function _decryptApiToken(int $contextId): string {
        $stored=(string)$this->getSetting($contextId,'arkApiSecret');
        $bytes=base64_decode($stored,true);
        if (!is_string($bytes)||strlen($bytes)<29) throw new Exception('API connection not configured.');
        $result=openssl_decrypt(substr($bytes,28),'aes-256-gcm',$this->_secretKey(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16));
        if(!is_string($result)||$result==='') throw new Exception('Invalid API credential.');
        return $result;
    }
    private function _apiNaanForContext(int $contextId): string {
        $prefix=trim((string)$this->getSetting($contextId,'arkPrefix'));
        if (!preg_match('~^ark:/?([0-9]{5}|s[0-9]{7}[0-9xX])$~D',$prefix,$m)) throw new Exception('A valid NAAN is required.');
        return $m[1];
    }
    private function _safeApiUrl(string $url): string {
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
    private function _remoteApiRequest(string $endpoint,string $token,array $body): array {
        require_once __DIR__ . '/classes/ArkPublicApiTransport.php';
        [$response,$http,$contentType] = \ArkPublicApiTransport::post($this->_safeApiUrl($endpoint),$token,$body);
        $decoded=json_decode((string)$response,true);
        if(!is_array($decoded)) {
            // Record only the HTTP status and content type, never the response body or token.
            $safeType=substr(preg_replace('/[^a-zA-Z0-9+\/;=._ -]/','',$contentType),0,100);
            throw new Exception('Simple ARK API returned non-JSON data (HTTP '.$http.', Content-Type: '.$safeType.').',502);
        }
        if($http===401 && ($decoded['code']??'')==='invalid_token') throw new Exception('API token is no longer valid.',401);
        if($http===403 && ($decoded['code']??'')==='naan_mismatch') throw new Exception('NAAN mismatch.',403);
        if($http<200||$http>=300||empty($decoded['ok'])) {
            $apiCode=preg_replace('/[^a-z0-9_]/','',substr((string)($decoded['code']??'request_failed'),0,64));
            throw new Exception('Simple ARK API HTTP '.$http.': '.$apiCode,($http>=400&&$http<600)?$http:0);
        }
        return $decoded;
    }
    /** Format is a presentation choice; the ARK name is invariant. */
    private function _formatRemoteArk(int $contextId,string $ark): string {
        $naan=$this->_apiNaanForContext($contextId);
        if(!preg_match('~^ark:/?([0-9]{5}|s[0-9]{7}[0-9xX])/([^\\s]+)$~D',$ark,$m)||$m[1]!==$naan) throw new Exception('API returned an ARK for a different NAAN.');
        $prefix=rtrim((string)$this->getSetting($contextId,'arkPrefix'),'/');
        return $prefix.'/'.$m[2];
    }
    private function _apiBindingUrl(int $contextId,string $objectType,int $objectId,int $publicationId=0): string {
        $request=Application::get()->getRequest();
        $context=$request ? $request->getContext() : null;
        if(!$request||!$context||(int)$context->getId()!==$contextId)
            throw new Exception('Unable to determine the journal context for the canonical URL.');
        $page = $objectType === 'issue' ? 'issue' : 'article';
        if ($page === 'article' && !$publicationId) throw new Exception('Publication ID is required for a version binding.');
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
    private array $apiMintRequestIds = [];
    private function _apiMintRequestId(array $operation, int $contextId, string $objectType, int $objectId, int $publicationId): string {
        // Unpublished objects may have identical payloads (no public URL).
        // Keep the resource identity local; only the random request ID is sent.
        $key=hash('sha256',json_encode([$contextId,$objectType,$objectId,$publicationId,$operation],JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if(!isset($this->apiMintRequestIds[$key])) {
            $this->apiMintRequestIds[$key]=bin2hex(random_bytes(32));
        }
        return $this->apiMintRequestIds[$key];
    }
    private function _mintViaApi(int $contextId,string $objectType,int $objectId,$obj,$submission): string {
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
                : DB::table('publications as p')->join('submissions as s','s.submission_id','=','p.submission_id')->join('publication_settings as pi', function ($join) {
                        $join->on('pi.publication_id', '=', 'p.publication_id')
                            ->where('pi.setting_name', '=', 'issueId')->where('pi.locale', '=', '');
                    })
                    ->join('issues as i', DB::raw('CAST(i.issue_id AS CHAR(20))'), '=', 'pi.setting_value')
                    ->where('p.publication_id',(int)$obj->getId())->where('s.submission_id',$objectId)->where('s.context_id',$contextId)->where('i.journal_id',$contextId)->where('i.published',1)->where('p.status',3)->where('s.status',3)->exists();
            $canonicalUrl=$isPublic?$this->_apiBindingUrl($contextId,$objectType,$objectId,$objectType==='issue'?0:(int)$obj->getId()):'';
            $operation=[
                'action'=>'mint_v2','naan'=>$naan,'style'=>$style,'shoulder'=>(string)$shoulder,
                'object_type'=>$objectType,'url'=>$canonicalUrl
            ];
            $operation['request_id']=$this->_apiMintRequestId($operation,$contextId,$objectType,$objectId,$objectType==='issue'?0:(int)$obj->getId());
            $response=$this->_remoteApiRequest($url,$token,$operation);
            $ark = $this->_formatRemoteArk($contextId,(string)($response['ark']??''));
            if (!$this->_isArkCandidateUnique($ark, $obj, $contextId)) throw new Exception('Remote ARK is already assigned to another object.');
            return $ark;
        } catch (\Throwable $e) {
            // Identifiers and error codes are safe to log; authorization secrets are not.
            error_log('[Simple ARK (PubID)] API mint context='.$contextId
                .' object='.$objectType.' id='.$objectId.' error='.$e->getMessage());
            throw $e;
        }
    }
    /** A mint failure is not necessarily a connection failure. */
    private function _apiMintErrorLabel(\Throwable $e): string {
        if ((int)$e->getCode()===503) return __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy');
        if ((int)$e->getCode()===401) return __('plugins.pubIds.simplearkpubid.manager.settings.api.expired');
        if ((int)$e->getCode()===403) return __('plugins.pubIds.simplearkpubid.manager.settings.api.naanMismatch');
        return __('plugins.pubIds.simplearkpubid.manager.settings.api.mintFailed');
    }
    /** Authenticate and import the same canonical links offered by TSV export. */
    private function _handleApiSettings(string $verb,$request) {
        if(!$request || strtoupper((string)($_SERVER['REQUEST_METHOD']??''))!=='POST'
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
                    $new=bin2hex(random_bytes(32));
                    $this->updateSetting($contextId,'jatsTokenHash',hash('sha256',$new),'string');
                    return new JSONMessage(true,['message'=>__('plugins.pubIds.simplearkpubid.manager.settings.jats.created'),'token'=>$new]);
                } finally {\ArkJatsIngressGuard::release($gate);}
            }
            $url=$this->_safeApiUrl((string)$request->getUserVar('arkApiUrl'));
            $token=trim((string)$request->getUserVar('arkApiToken'));
            if(!preg_match('/^[a-fA-F0-9]{64}$/D',$token)) throw new Exception('Invalid API token.');
            $naan=$this->_apiNaanForContext($contextId);
            $check=$this->_remoteApiRequest($url,$token,['action'=>'check','naan'=>$naan]);
            if ((int)($check['protocol']??0)!==2) throw new Exception('Simple ARK API protocol 2 required.',502);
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
            $this->updateSetting($contextId,'arkApiSecret',$this->_encryptApiToken($token),'string');
            $this->updateSetting($contextId,'arkApiUrl',$url,'string');
            return new JSONMessage(true,['message'=>__('plugins.pubIds.simplearkpubid.manager.settings.api.connected'),'imported'=>$count]);
        } catch(\Throwable $e){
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
    public function getArkResolverBaseUrlForApi(int $contextId): string {
        return $this->_getArkResolverBaseUrl($contextId);
    }
    /** Inbound token grants access only within its own journal. */
    public function verifyJatsToken(int $contextId,string $token): bool {
        if(strlen($token)!==64 || !ctype_xdigit($token)) return false;
        $stored=(string)$this->getSetting($contextId,'jatsTokenHash');
        return strlen($stored)===64 && hash_equals($stored,hash('sha256',$token));
    }
    /** A JATS Studio request performs the same persisted assignment as OJS. */
    public function mintArticleBySubmissionId(int $contextId,int $submissionId,?int $targetPublicationId=null): string {
        if(!$this->getEnabled($contextId)||!$this->isObjectTypeEnabled('Publication',$contextId)) throw new Exception('ARK publication identifiers are disabled.');
        ArkInstallationGuard::acquire();
        return DB::transaction(function()use($contextId,$submissionId,$targetPublicationId){
            DB::table('submissions')->where('submission_id',$submissionId)->where('context_id',$contextId)->lockForUpdate()->first();
            $submission=Services::get('submission')->get($submissionId);
            if(!$submission || (int)$submission->getData('contextId')!==$contextId) throw new Exception('Unknown submission.');
            $publicationId=$targetPublicationId ?? (int)DB::table('submissions')->where('submission_id',$submissionId)->value('current_publication_id');
            $publication=$publicationId?Services::get('publication')->get($publicationId):null;
            if(!$publication || (int)$publication->getData('submissionId')!==$submissionId) throw new Exception('Requested publication does not belong to this submission.');
            $existing=$this->_resolveStoredPubIdNormalized($publication);
            if($existing!=='') {
                if (!$this->_isExistingBindingUnambiguous($existing, $publication)) throw new Exception('Existing ARK conflicts with another object.', 409);
                // A stored identifier is authoritative, including historical NAANs.
                // The outbound Simple ARK API NAAN check must not be applied here.
                return $existing;
            }
            $mode=$this->_getArkAssignmentMode($contextId);
            if($mode==='manual') throw new Exception('Automatic assignment is disabled in manual mode.');
            $ark=$mode==='api'?$this->_mintViaApi($contextId,'article',$submissionId,$publication,$submission):$this->_buildFreshPublicationArkCandidate($contextId,$publication,$submission);
            if($ark==='') throw new Exception('Unable to mint ARK.');
            $this->_savePublicationArkById($publicationId,$ark);
            if($mode==='mint') $this->_advanceSequentialCounterForArk($contextId,$ark);
            // _mintViaApi already checks the remote NAAN. Locally minted ARKs
            // must retain their configured form without a second remote-only check.
            return $ark;
        },3);
    }

	/**
	 * Add an on-demand export (TSV) for Simple ARK bindings.
	 *
	 * The export is generated from the database on each request (no files_dir writes).
	 * Format: ARK<TAB>z OJS<TAB>canonical OJS URL (numeric)
	 */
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
    protected function assignPubIds($request, $context): JSONMessage
    {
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
    public function ensureCanonicalContextLocaleUrl(string $url, $context): string {
        // OJS 3.2 uses setLocale, not a language segment in the route.
        return $url;
    }

    /** Build a public URL for the downloaded TSV using the journal's primary locale. */
    private function _tsvCanonicalUrl($request, string $contextPath, string $page, int $id, ?string $locale, int $publicationId=0): string {
        $url = (string) $request->getDispatcher()->url(
            $request,
            ROUTE_PAGE,
            $contextPath,
            $page,
            'view',
            $publicationId ? array($id, 'version', $publicationId) : array($id),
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
    private function _collectApiSyncRows($request): array {
        $cid=(int)$request->getContext()->getId();$naan=$this->_apiNaanForContext($cid);
        $ids=DB::table('publication_settings as ps')->join('publications as p','p.publication_id','=','ps.publication_id')->join('submissions as s','s.submission_id','=','p.submission_id')->where('s.context_id',$cid)->where('ps.setting_name','pub-id::ark')->pluck('ps.setting_value')->all();
        $issues=DB::table('issue_settings as a')->join('issues as i','i.issue_id','=','a.issue_id')->where('i.journal_id',$cid)->where('a.setting_name','pub-id::ark')->pluck('a.setting_value')->all();
        $rows=[];
        foreach(array_merge($ids,$issues) as $id){$id=$this->_normalizeArk((string)$id);if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[ArkArticleVersions::key($id)]=$id."\tz OJS\t\n";}
        foreach($this->_collectBindings($request,true) as $line){$id=explode("\t",$line,2)[0];if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[ArkArticleVersions::key($id)]=$line;}
        return array_values($rows);
    }
    private function _collectBindings($request,bool $strict=false) {
        $context = $request->getContext();
        $contextId = (int)$context->getId();
        $contextPath = (string)$context->getPath();
        // TSV URLs are public links, independent of the administrator's UI locale.
        $primaryLocale = (string) $context->getPrimaryLocale();
        $tsvLocale = $primaryLocale !== '' ? $primaryLocale : null;
        $lines = array();
		// Export ARK bindings (TSV) for this journal context.
		// Source of truth: publication_settings (setting_name = 'pub-id::ark').
        // Export distinct public version bindings. Historical duplicate ARKs are
        // emitted once, using the same preference as the local resolver.
        $tablePrefix = (string) Config::getVar('database', 'table_prefix');
        $issuesTable = $tablePrefix . 'issues';
        $issueSettingsTable = $tablePrefix . 'issue_settings';
        $elem = 'z OJS';
        $base = rtrim((string) $request->getBaseUrl(), '/');
        $baseIndex = preg_match('#/index\\.php$#', $base) ? $base : $base . '/index.php';
        $rows = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->join('publication_settings as pi', function ($join) {
                $join->on('pi.publication_id', '=', 'p.publication_id')
                    ->where('pi.setting_name', '=', 'issueId')->where('pi.locale', '=', '');
            })
            ->join('issues as ai', DB::raw('CAST(ai.issue_id AS CHAR(20))'), '=', 'pi.setting_value')
            ->where('s.context_id', $contextId)
            ->where('ai.journal_id', $contextId)->where('ai.published', 1)
            ->where('s.status', STATUS_PUBLISHED)
            ->where('p.status', STATUS_PUBLISHED)
            ->where('ps.setting_name', 'pub-id::ark')
            ->whereNotNull('ps.setting_value')->where('ps.setting_value', '<>', '')
            ->select('ps.setting_value as ark', 's.submission_id as object_id', 'p.publication_id',
                'p.version', 's.current_publication_id', 's.status as object_status', 'p.status as publication_status')
            ->get()->all();
        usort($rows, [ArkArticleVersions::class, 'compareBindings']);
        $unique = [];
        foreach ($rows as $row) {
            $ark = $this->_normalizeArk($row->ark);
            $key = ArkArticleVersions::key($ark);
            if ($ark === '' || isset($unique[$key])) continue;
            $unique[$key] = $row;
        }
        uasort($unique, static fn($a, $b) => [(int)$a->object_id, (int)$a->version, (int)$a->publication_id] <=> [(int)$b->object_id, (int)$b->version, (int)$b->publication_id]);
        foreach ($unique as $row) {
            $ark = $this->_normalizeArk($row->ark);
            $sid = (int)$row->object_id;
            $pid = (int)$row->publication_id;
            $url = $strict ? $this->_apiBindingUrl($contextId, 'article', $sid, $pid)
                : $this->_tsvCanonicalUrl($request, $contextPath, 'article', $sid, $tsvLocale, $pid);
            $lines[] = $ark . "\t" . $elem . "\t" . $url . "\n";
        }

		// --- Issues (published numbers) ---
		$sqlIssues = 'SELECT iset.setting_value AS ark, i.issue_id AS issue_id '
			. 'FROM ' . $issueSettingsTable . ' iset '
			. 'JOIN ' . $issuesTable . ' i ON i.issue_id = iset.issue_id '
			. 'WHERE i.journal_id = ? '
			. 'AND i.published = 1 '
			. "AND iset.setting_name = 'pub-id::ark' "
			. "AND COALESCE(iset.setting_value, '') <> '' "
			. 'ORDER BY i.issue_id ASC';

		$issueLines = array();
		try {
			$rsIssues = DB::select($sqlIssues, array($contextId));
			if (is_array($rsIssues)) {
				foreach ($rsIssues as $row) {
					$issueArk = '';
					$issueId = 0;
					if (is_object($row)) {
						$issueArk = isset($row->ark) ? trim((string) $row->ark) : '';
						$issueId = isset($row->issue_id) ? (int) $row->issue_id : 0;
					} elseif (is_array($row)) {
						$issueArk = isset($row['ark']) ? trim((string) $row['ark']) : '';
						$issueId = isset($row['issue_id']) ? (int) $row['issue_id'] : 0;
					}
					if ($issueArk !== '' && $issueId) {
						$url = $strict
                            ? $this->_apiBindingUrl($contextId, 'issue', $issueId)
                            : $this->_tsvCanonicalUrl($request, $contextPath, 'issue', $issueId, $tsvLocale);
						$issueArk = $this->_normalizeArk($issueArk);
						$issueLines[] = $issueArk . "\t" . $elem . "\t" . $url . "\n";
					}
				}
			}
		} catch (\Throwable $e) {
            if ($strict) throw $e;
			$rsIssues = array();
		}

		foreach ($issueLines as $line) {
			$lines[] = $line;
		}

        return $lines;
    }

	/**
	 * Run a journal-scoped bulk ARK operation from the plugin settings modal.
	 *
	 * The component route that calls manage() is restricted by OJS to journal
	 * managers. A POST request and a valid CSRF token are additionally required
	 * here because two of these operations are intentionally destructive.
	 */
	protected function _handleBulkArkAction($verb, $request) {
		if (!$request || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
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
			if (!$this->isObjectTypeEnabled('Publication', $contextId) && !$this->isObjectTypeEnabled('Issue', $contextId)) {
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
		} catch (\Throwable $e) {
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
        if ($this->isObjectTypeEnabled('Publication', $contextId)) {
            $rows = DB::table('publications as p')
                ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
                ->where('s.context_id', $contextId)
                ->orderBy('p.submission_id')->orderBy('p.version')->orderBy('p.publication_id')
                ->get(['p.submission_id', 'p.publication_id']);
            foreach ($rows as $row) {
                $submissionId = (int)$row->submission_id;
                $publicationId = (int)$row->publication_id;
                $publication = Services::get('publication')->get($publicationId);
                $submission = Services::get('submission')->get($submissionId);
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
				$issue = Services::get('issue')->get($issueId);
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

	/** Remove every publication-version and issue ARK in this journal. */
	private function _deleteAllContextArks($contextId) {
		$result = array('articles' => 0, 'issues' => 0, 'skipped' => 0);
		$publicationRows = DB::table('publication_settings as ps')
			->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
			->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
			->where('s.context_id', $contextId)
			->where('ps.setting_name', 'pub-id::ark')
			->whereNotNull('ps.setting_value')
			->where('ps.setting_value', '<>', '')
			->get(array('p.publication_id', 'p.submission_id'));
		$articleIds = array();
		foreach ($publicationRows as $row) {
			$this->_savePublicationArkById((int) $row->publication_id, '');
			$articleIds[(int) $row->publication_id] = true;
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
		$publicationArks = DB::table('publication_settings as ps')
			->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
			->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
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

    /** Scoped persistence for OJS 3.2: never use the unscoped publication DAO changePubId. */
    private function _savePublicationArkById($publicationId, $ark) {
        $publicationId = (int)$publicationId;
        $ark = $this->_normalizeArk((string)$ark);
        $publication = $publicationId ? Services::get('publication')->get($publicationId) : null;
        if (!$publication) throw new Exception('Invalid publication target ' . $publicationId . '.');
        ArkInstallationGuard::acquire();
        $this->_assertBindingAvailable($ark, $publication);
        $key = ['publication_id' => $publicationId, 'locale' => '', 'setting_name' => 'pub-id::ark'];
        if ($ark === '') {
            DB::table('publication_settings')->where($key)->delete();
        } else {
            DB::table('publication_settings')->updateOrInsert($key, ['setting_value' => $ark]);
        }
        return true;
    }


	/**
	 * Return the configured global resolver as a normalized base URL.
	 *
	 * Changing the resolver never changes the identifier type: the stored value
	 * remains an ARK and is appended unchanged after normalization.
	 */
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
	$request = Application::get()->getRequest();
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
	$request = Application::get()->getRequest();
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

    // OJS 3.2's article_details.tpl reads the current submission's pubId,
    // even when an older publication was selected. Do not display that ARK
    // for another version. The native detail hook renders the selected ARK.
    if ($isFrontendTemplate && strpos($template,'frontend/pages/article') !== false) {
        $article = $templateMgr->getTemplateVars('article');
        $publication = $templateMgr->getTemplateVars('publication');
        if ($article && $publication && $article->getCurrentPublication()
            && (int)$publication->getId() !== (int)$article->getCurrentPublication()->getId()) {
            $plugins = $templateMgr->getTemplateVars('pubIdPlugins');
            if (is_array($plugins)) {
                $templateMgr->assign('pubIdPlugins',array_filter($plugins, function($p) {
                    return $p->getPubIdType() !== 'ark';
                }));
                $templateMgr->assign('simpleArkHistoricalVersion',true);
            }
        }
    }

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
		if (!$pubObject) {
			return null;
		}

		// If already stored, usually return it.
		// Exception: for Issues in the legacy "Public Identifiers" form, we allow a
		// controlled re-mint when the assign checkbox is explicitly checked.
		if (method_exists($pubObject, 'getStoredPubId')) {
			$stored = (string) $pubObject->getStoredPubId($this->getPubIdType());
			$stored = $this->_normalizeArk($stored);
			if ($stored !== '') {
				$isIssue = $pubObject instanceof Issue;
				if ($isIssue) {
					$request = Application::get()->getRequest();
					$assignVar = $request ? $request->getUserVar($this->getAssignFormFieldName()) : null;
					$assignRequested = ($assignVar === '1' || $assignVar === 1 || $assignVar === true || $assignVar === 'true' || $assignVar === 'on');
					if (!$assignRequested) {
						return $stored;
					}
				} else {
					return $stored;
				}
			}
		}

		// Detect object type (Publication / Issue)
		$objectType = null;
		if (method_exists($this, 'getPubObjectType')) {
			$objectType = $this->getPubObjectType($pubObject);
		}
		if (!$objectType) {
			if ($pubObject instanceof Issue) {
				$objectType = 'Issue';
			} elseif (method_exists($pubObject, 'getData') && $pubObject->getData('submissionId')) {
				$objectType = 'Publication';
			}
		}

		$contextId = 0;
		$prefix = null;
		$suffix = null;

		if ($objectType === 'Issue') {
			// Determine Issue contextId defensively.
			if (method_exists($pubObject, 'getData')) {
				$contextId = (int) ($pubObject->getData('contextId') ?: $pubObject->getData('journalId'));
			}
			if (!$contextId && method_exists($pubObject, 'getJournalId')) {
				$contextId = (int) $pubObject->getJournalId();
			}
			if (!$contextId && method_exists($pubObject, 'getContextId')) {
				$contextId = (int) $pubObject->getContextId();
			}
			if (!$contextId || !$this->isObjectTypeEnabled('Issue', $contextId)) {
				return null;
			}

			$prefix = rtrim(trim((string) $this->getSetting($contextId, $this->getPrefixFieldName())), '/');
			if ($prefix === '') {
				return null;
			}

			// In manual mode we never suggest/mint a new ARK.
			if ($this->_getArkAssignmentMode($contextId) === 'manual') {
				return null;
			}

			// Suggest a suffix without side effects (counters are advanced on save).
			return $this->_buildFreshIssueArkCandidate($contextId, $pubObject) ?: null;

		} elseif ($objectType === 'Publication') {

			$submissionId = method_exists($pubObject, 'getData') ? (int) $pubObject->getData('submissionId') : 0;
			if (!$submissionId) {
				return null;
			}

			$submission = Services::get('submission')->get($submissionId);
			if (!$submission) {
				return null;
			}
			$contextId = (int) $submission->getData('contextId');
			if (!$contextId || !$this->isObjectTypeEnabled('Publication', $contextId)) {
				return null;
			}

			$prefix = rtrim(trim((string) $this->getSetting($contextId, $this->getPrefixFieldName())), '/');
			if ($prefix === '') {
				return null;
			}

			// In manual mode we never suggest/mint a new ARK.
			if ($this->_getArkAssignmentMode($contextId) === 'manual') {
				return null;
			}

			// Suggest a suffix without side effects (counters are advanced on save).
			return $this->_buildFreshPublicationArkCandidate($contextId, $pubObject, $submission) ?: null;

		} else {
			return null;
		}

	}



	/**
	 * Return the stored ARK normalized for UI/output (no minting, no side effects).
	 * Useful for legacy templates that must not call getPubId() when no ARK exists.
	 */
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
	private function _resolveStoredPubIdNormalized($pubObject) {
		if (!$pubObject || !is_object($pubObject)) {
			return '';
		}
        if (ArkInstallationGuard::held() && ($pubObject instanceof Publication || $pubObject instanceof Issue) && $pubObject->getId()) {
            return $this->_normalizeArk($this->_readBinding($pubObject));
        }

		if (method_exists($pubObject, 'getStoredPubId')) {
			$stored = $this->_normalizeArk((string) $pubObject->getStoredPubId($this->getPubIdType()));
			if ($stored !== '') {
				return $stored;
			}
		}

		if (method_exists($pubObject, 'getData')) {
			$stored = $this->_normalizeArk((string) $pubObject->getData('pub-id::ark'));
			if ($stored !== '') {
				return $stored;
			}
		}

		if ($this->_isIssueObject($pubObject)) {
			$issueId = 0;
			if (method_exists($pubObject, 'getId')) {
				$issueId = (int) $pubObject->getId();
			} elseif (method_exists($pubObject, 'getData')) {
				$issueId = (int) $pubObject->getData('id');
			}
			if ($issueId) {
				return $this->_getStoredIssueArkById($issueId);
			}
		}

		return '';
	}

	/**
	 * Read the stored ARK for an Issue directly from issue_settings.
	 */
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
	private function _isIssueObject($pubObject) {
		if (!$pubObject || !is_object($pubObject)) {
			return false;
		}

		if (method_exists($this, 'getPubObjectType')) {
			$type = $this->getPubObjectType($pubObject);
			if ($type === 'Issue') {
				return true;
			}
			if ($type === 'Publication') {
				return false;
			}
		}

		$class = ltrim((string) get_class($pubObject), '\\');
		if (preg_match('/(^|\\\\)Issue$/', $class)) {
			return true;
		}

		if (method_exists($pubObject, 'getJournalId') || method_exists($pubObject, 'getContextId') || method_exists($pubObject, 'getVolume') || method_exists($pubObject, 'getNumber')) {
			return true;
		}

		return false;
	}

	/**
	 * Detect whether the current request includes a specific user var.
	 */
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
		$request = Application::get()->getRequest();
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
	public function validateLegacyIssueIdentifiersForm($hookName, $args) {
		$form = isset($args[0]) ? $args[0] : null;
		if (!$form || !method_exists($form, 'getPubObject')) {
			return false;
		}

		$issue = $form->getPubObject();
		if (!$this->_isIssueObject($issue)) {
			return false;
		}
		$currentArk = $this->_resolveStoredPubIdNormalized($issue);
		if (method_exists($issue, 'getPublished') && $issue->getPublished() && $currentArk !== '') {
			return false;
		}

		$contextId = method_exists($form, 'getContextId') ? (int) $form->getContextId() : 0;
		if (!$contextId || !$this->isObjectTypeEnabled('Issue', $contextId)) {
			return false;
		}

		$request = Application::get()->getRequest();
		$manualFieldPresent = $this->_requestHasUserVar($request, 'manualIssueArk');
		$manualArk = $manualFieldPresent ? $this->_normalizeArk((string) $request->getUserVar('manualIssueArk')) : '';
		$assignRequested = $this->_isTruthy($form->getData($this->getAssignFormFieldName()));

		// A blank manual field means "no manual change". Clear remains the existing
		// OJS link action, so an accidental blank save can never erase an ARK.
		if ($manualArk === '' && !$assignRequested) {
			return false;
		}

        try { ArkInstallationGuard::acquire(); }
        catch (\Throwable $e) {
            $form->addError('manualIssueArk', __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy'));
            return false;
        }
		$candidate = $manualArk;
        if ($candidate === '' && $assignRequested) {
            if ($this->_getArkAssignmentMode($contextId) === 'api') {
                try {
                    $issueId=(int)$issue->getId();
                    if(!$issueId) throw new Exception('Issue ID is required.');
                    $candidate=$this->_mintViaApi($contextId,'issue',$issueId,$issue,null);
                } catch (\Throwable $e) {
                    error_log('[Simple ARK (PubID)] Issue API mint failed: '.$e->getMessage());
                    $form->addError('manualIssueArk',$this->_apiMintErrorLabel($e));
                    return false;
                }
            } else {
                $candidate=$this->_buildFreshIssueArkCandidate($contextId,$issue);
            }
        }
		$form->setData('simpleArkIssueCandidate', $candidate);

		$errors = array();
		$arkPrefix = rtrim(trim((string) $this->getSetting($contextId, $this->getPrefixFieldName())), '/');
		if ($candidate === '') {
			$errors[] = __('plugins.pubIds.simplearkpubid.editor.invalidArk');
		} else {
			if ($arkPrefix !== '' && strpos($candidate, $arkPrefix . '/') !== 0) {
				$errors[] = __('plugins.pubIds.simplearkpubid.editor.missingPrefix', array('arkPrefix' => $arkPrefix));
			}
			if (!$this->validatePubId($candidate)) {
				$errors[] = __('plugins.pubIds.simplearkpubid.editor.invalidArk');
			}
			$issueId = method_exists($issue, 'getId') ? (int) $issue->getId() : 0;
			if ($issueId && ArkArticleVersions::key($candidate) !== ArkArticleVersions::key($currentArk) && !$this->checkBindingDuplicate($candidate, $issue, $contextId)) {
				$errors[] = $this->getNotUniqueErrorMsg();
			}
		}

		if (!empty($errors)) {
			$form->addError('manualIssueArk', implode(' ', $errors));
			if (method_exists($form, 'addErrorField')) {
				$form->addErrorField('manualIssueArk');
			}
		}

		return false;
	}

	/**
	 * Apply manual assignment or automatic (re-)minting before OJS's helper
	 * enforces its write-once rule. The IssueDAO update that follows persists it.
	 */
	public function executeLegacyIssueIdentifiersForm($hookName, $args) {
		$form = isset($args[0]) ? $args[0] : null;
		if (!$form || !method_exists($form, 'getPubObject')) {
			return false;
		}

		$issue = $form->getPubObject();
		if (!$this->_isIssueObject($issue)) {
			return false;
		}
		$currentArk = $this->_resolveStoredPubIdNormalized($issue);
		if (method_exists($issue, 'getPublished') && $issue->getPublished() && $currentArk !== '') {
			return false;
		}

		$contextId = method_exists($form, 'getContextId') ? (int) $form->getContextId() : 0;
		if (!$contextId || !$this->isObjectTypeEnabled('Issue', $contextId)) {
			return false;
		}

		$request = Application::get()->getRequest();
		$manualArk = $this->_requestHasUserVar($request, 'manualIssueArk')
			? $this->_normalizeArk((string) $request->getUserVar('manualIssueArk'))
			: '';
		$assignRequested = $this->_isTruthy($form->getData($this->getAssignFormFieldName()));
		if ($manualArk === '' && !$assignRequested) {
			return false;
		}

		$ark = $this->_normalizeArk((string) $form->getData('simpleArkIssueCandidate'));
		if ($ark === '') {
			$ark = $manualArk;
		}
        // API issuance was validated before this write; do not make another request.
		$wasMinted = false;
		if ($ark === '' && $assignRequested) {
			$ark = $this->_buildFreshIssueArkCandidate($contextId, $issue);
			$wasMinted = ($ark !== '');
		} elseif ($assignRequested && $manualArk === '') {
			$wasMinted = ($ark !== '');
		}

		if ($ark !== '' && method_exists($issue, 'setStoredPubId')) {
			$this->_saveIssueArkById((int)$issue->getId(), $ark);
            $issue->setStoredPubId($this->getPubIdType(), $ark);
			if ($wasMinted && $this->_getArkAssignmentMode($contextId) !== 'api') {
				$this->_advanceSequentialCounterForArk($contextId, $ark);
			}
		}

		return false;
	}

	/** Build an unused publication ARK without changing counters. */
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
				$body = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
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

    private function _occupiedKeysForPrefix(string $prefix): array
    {
        $key = ArkArticleVersions::key($prefix);
        $forms = [$key . '/%', 'ark:/' . substr($key, 4) . '/%'];
        $result = [];
        foreach (['publication_settings', 'issue_settings'] as $table) {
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
    public function checkDuplicate($pubId, $pubObjectType, $excludeId, $contextId) {
        // OJS 3.2 native PubIdPlugin uses the four-argument contract.
        $type = is_string($pubObjectType) ? substr(strrchr('\\' . $pubObjectType, '\\'), 1) : '';
        $object = null;
        if ((int)$excludeId > 0) {
            if ($type === 'Publication') {
                $candidate = Services::get('publication')->get((int)$excludeId);
                $submission = $candidate ? Services::get('submission')->get((int)$candidate->getData('submissionId')) : null;
                if ($submission && (int)$submission->getData('contextId') === (int)$contextId) $object = $candidate;
            } elseif ($type === 'Issue') {
                $candidate = Services::get('issue')->get((int)$excludeId);
                if ($candidate && (int)$candidate->getJournalId() === (int)$contextId) $object = $candidate;
            }
        }
        return $this->checkBindingDuplicate($pubId, $object, $contextId);
    }

    private function checkBindingDuplicate($pubId, $pubObject, $contextId) {
        $ark = $this->_normalizeArk($pubId);
        if ($ark === '') return true;
        return !$this->_bindingConflicts($ark, $pubObject, false);
    }

    private function _bindingConflicts(string $ark, $pubObject, bool $allowLegacyVersions): bool
    {
        $key = ArkArticleVersions::key($ark);
        $forms = [$key, 'ark:/' . substr($key, 4)];
        $publication = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->where('ps.setting_name', 'pub-id::ark')
            ->whereRaw("REPLACE(LOWER(TRIM(ps.setting_value)), '-', '') IN (?, ?)", $forms);
        $issue = DB::table('issue_settings as iss')
            ->where('iss.setting_name', 'pub-id::ark')
            ->whereRaw("REPLACE(LOWER(TRIM(iss.setting_value)), '-', '') IN (?, ?)", $forms);
        if ($pubObject instanceof Publication) {
            if ($allowLegacyVersions) $publication->where('p.submission_id', '<>', (int)$pubObject->getData('submissionId'));
            else $publication->where('p.publication_id', '<>', (int)$pubObject->getId());
        }
        if ($pubObject instanceof Issue) $issue->where('iss.issue_id', '<>', (int)$pubObject->getId());
        // Do not filter by context, current publication, published status, plugin
        // enablement, configured NAAN or selected type. Existing names are occupied.
        return ArkInstallationGuard::fresh($publication)->first(['ps.publication_id']) !== null
            || ArkInstallationGuard::fresh($issue)->first(['iss.issue_id']) !== null;
    }

    private function _isExistingBindingUnambiguous(string $ark, $pubObject): bool
    {
        return !$this->_bindingConflicts($ark, $pubObject, true);
    }

    private function _readBinding($pubObject): string
    {
        $table = $pubObject instanceof Issue ? 'issue_settings' : 'publication_settings';
        $id = $pubObject instanceof Issue ? 'issue_id' : 'publication_id';
        return (string)ArkInstallationGuard::fresh(DB::table($table)
            ->where($id, (int)$pubObject->getId())->where('setting_name','pub-id::ark')
            ->where('locale',''))->value('setting_value');
    }

    private function _assertBindingAvailable(string $ark, $pubObject): void
    {
        ArkInstallationGuard::acquire();
        if ($ark === '' || ArkArticleVersions::key($ark) === ArkArticleVersions::key($this->_normalizeArk($this->_readBinding($pubObject)))) return;
        if (!$this->validatePubId($ark) || !$this->checkBindingDuplicate($ark, $pubObject, 0)) {
            throw new Exception($this->getNotUniqueErrorMsg(), 409);
        }
    }

    private function _lockForValidation(array &$errors): bool
    {
        try { ArkInstallationGuard::acquire(); return true; }
        catch (\Throwable $e) {
            error_log('[Simple ARK (PubID)] ' . $e->getMessage());
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.uniquenessBusy')];
            return false;
        }
    }

    /** Last pre-write check; carry actual API/minted result across PKP's copy of props. */
    public function guardPublicationEdit($hookName, $args): bool
    {
        $new = $args[0] ?? null; $old = $args[1] ?? null; $params = $args[2] ?? [];
        if (!$new instanceof Publication || !$old instanceof Publication) return false;
        $id = (int)$new->getId();
        ArkInstallationGuard::acquire();
        $stored = $this->_readBinding($new);
        if (array_key_exists('pub-id::ark', $params)) {
            $raw = $this->_normalizeArk((string)$params['pub-id::ark']);
            $pending = $this->validatedPublicationArks[$id] ?? null;
            $ark = $pending !== null && $pending['raw'] === $raw ? $pending['ark'] : $raw;
            unset($this->validatedPublicationArks[$id]);
            if ($pending === null && $raw === $this->_resolveStoredPubIdNormalized($old)) $ark = $stored;
            $this->_assertBindingAvailable($ark, $new);
        } else {
            // An unrelated metadata edit must not restore a stale pre-reassignment ARK.
            $ark = $stored;
        }
        $new->setData('pub-id::ark', $ark === '' ? null : $ark);
        return false;
    }

    public function guardPublicationStatusWrite($hookName, $args): bool
    {
        $new = $args[0] ?? null;
        if (!$new instanceof Publication) return false;
        ArkInstallationGuard::acquire();
        $ark = $this->_readBinding($new);
        $new->setData('pub-id::ark', $ark === '' ? null : $ark);
        return false;
    }

    public function guardIssueEdit($hookName, $args): bool
    {
        $new = $args[0] ?? null; $old = $args[1] ?? null; $params = $args[2] ?? [];
        if (!$new instanceof Issue) return false;
        ArkInstallationGuard::acquire();
        $ark = $this->_readBinding($new);
        if (array_key_exists('pub-id::ark', $params) || isset($this->validatedIssueArks[(int)$new->getId()])) {
            $candidate = $this->_normalizeArk((string)($params['pub-id::ark'] ?? ''));
            $pending = $this->validatedIssueArks[(int)$new->getId()] ?? null;
            if ($pending !== null) $candidate = $pending;
            if ($pending !== null || !$old || $candidate !== $this->_resolveStoredPubIdNormalized($old)) $ark = $candidate;
            $this->_assertBindingAvailable($ark, $new);
        }
        unset($this->validatedIssueArks[(int)$new->getId()]);
        $new->setData('pub-id::ark', $ark === '' ? null : $ark);
        return false;
    }

    /** Read-only report for the current journal. Same-submission legacy copies
     * are intentionally grouped; versions are still distinct for new writes. */
    public function getContextArkConflicts(int $contextId): array
    {
        $key = static fn($column) => "REPLACE(CASE WHEN LOWER(TRIM($column)) LIKE 'ark:/%' THEN CONCAT('ark:', SUBSTRING(LOWER(TRIM($column)), 6)) ELSE LOWER(TRIM($column)) END, '-', '')";
        $p = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('ps.setting_name', 'pub-id::ark')->whereNotNull('ps.setting_value')->where('ps.setting_value','<>','')
            ->selectRaw($key('ps.setting_value') . " AS ark_key, CONCAT('p:', p.submission_id) AS owner_key, s.context_id AS context_id");
        $i = DB::table('issue_settings as iss')->join('issues as i','i.issue_id','=','iss.issue_id')
            ->where('iss.setting_name','pub-id::ark')->whereNotNull('iss.setting_value')->where('iss.setting_value','<>','')
            ->selectRaw($key('iss.setting_value') . " AS ark_key, CONCAT('i:', i.issue_id) AS owner_key, i.journal_id AS context_id");
        $conflicts = DB::query()->fromSub($p->unionAll($i), 'ark_bindings')->select('ark_key')
            ->groupBy('ark_key')->havingRaw('COUNT(DISTINCT owner_key) > 1')
            ->havingRaw('SUM(CASE WHEN context_id = ? THEN 1 ELSE 0 END) > 0', [$contextId]);
        $count = (int)DB::query()->fromSub(clone $conflicts, 'ark_conflicts')->useWritePdo()->count();
        $examples = $count ? DB::query()->fromSub($conflicts, 'ark_conflicts')->useWritePdo()
            ->orderBy('ark_key')->limit(20)->pluck('ark_key')->all() : [];
        return ['count' => $count, 'examples' => $examples];
    }

    /** PKP inserts a cloned publication before emitting Publication::version.
     * Remove inherited duplicates from the newly inserted object as early as
     * the repository allows; never touch the source or any older publication. */
    public function guardNewPublicationArk($hookName, $args): bool
    {
        $publication = $args[0] ?? null;
        if (!$publication instanceof Publication || (int)$publication->getData('version') < 2) return false;
        $ark = $this->_resolveStoredPubIdNormalized($publication);
        if ($ark === '') return false;
        ArkInstallationGuard::acquire();
        $stored = $this->_readBinding($publication);
        if ($stored !== '' && !$this->checkBindingDuplicate($stored, $publication, 0)) {
            $this->_savePublicationArkById((int)$publication->getId(), '');
            $publication->setData('pub-id::ark', null);
        }
        return false;
    }

    /** PKP calls this after cloning and persisting the new version. Never clear the source. */
    public function clearArkOnNewVersion($hookName, $args): bool {
        $newPublication = $args[0] ?? null;
        $oldPublication = $args[1] ?? null;
        if (!$newPublication instanceof Publication || !$oldPublication instanceof Publication
            || (int)$newPublication->getId() === (int)$oldPublication->getId()) return false;
        $submission = Services::get('submission')->get((int)$newPublication->getData('submissionId'));
        if (!$submission || !$this->getEnabled((int)$submission->getData('contextId'))) return false;
        ArkInstallationGuard::acquire();
        if ($this->_resolveStoredPubIdNormalized($newPublication) !== ''
            && ArkArticleVersions::key($this->_resolveStoredPubIdNormalized($newPublication)) === ArkArticleVersions::key($this->_resolveStoredPubIdNormalized($oldPublication))) {
            $this->_savePublicationArkById((int)$newPublication->getId(), '');
            $newPublication->setData('pub-id::ark', null);
        }
        return false;
    }

    /** Both classic/modern forms are covered by the installation-wide lookup. */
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
        $issue = Services::get('issue')->get($issueId);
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
	public function handleIssueEditArk($hookName, $args) {
		if (!$this->_isIssueIdentifiersRequest()) {
			return false;
		}

		$newIssue = isset($args[0]) ? $args[0] : null;
		$oldIssue = isset($args[1]) ? $args[1] : null;
		if (!$newIssue || !$this->_isIssueObject($newIssue)) {
			return false;
		}

		$contextId = 0;
		if (method_exists($newIssue, 'getData')) {
			$contextId = (int) ($newIssue->getData('contextId') ?: $newIssue->getData('journalId'));
		}
		if (!$contextId && $oldIssue && method_exists($oldIssue, 'getData')) {
			$contextId = (int) ($oldIssue->getData('contextId') ?: $oldIssue->getData('journalId'));
		}
		if (!$contextId && method_exists($newIssue, 'getContextId')) {
			$contextId = (int) $newIssue->getContextId();
		}
		if (!$contextId && method_exists($newIssue, 'getJournalId')) {
			$contextId = (int) $newIssue->getJournalId();
		}
		if (!$contextId || !$this->isObjectTypeEnabled('Issue', $contextId)) {
			return false;
		}

		$issueId = method_exists($newIssue, 'getId') ? (int) $newIssue->getId() : 0;
		if (!$issueId && method_exists($newIssue, 'getData')) {
			$issueId = (int) $newIssue->getData('id');
		}
		if (!$issueId) {
			$request = Application::get()->getRequest();
			$issueId = $request ? (int) $request->getUserVar('issueId') : 0;
		}
		if (!$issueId) {
			return false;
		}

		$request = Application::get()->getRequest();
		$storedArk = $oldIssue ? $this->_resolveStoredPubIdNormalized($oldIssue) : $this->_resolveStoredPubIdNormalized($newIssue);
		$clearRequested = $this->_isTruthy($request ? $request->getUserVar('clearArk') : null);
		$assignmentMode = $this->_getArkAssignmentMode($contextId);

		if ($clearRequested) {
			$this->_saveIssueArkById($issueId, '');
			if (method_exists($newIssue, 'setData')) {
				$newIssue->setData('pub-id::ark', null);
			}
			return false;
		}

		if ($assignmentMode === 'manual') {
			$manualFieldPresent = $this->_requestHasUserVar($request, 'pub-id::ark');
			$manualArkRaw = $manualFieldPresent && $request ? $request->getUserVar('pub-id::ark') : null;
			if (($manualArkRaw === null || $manualArkRaw === '') && method_exists($newIssue, 'getData')) {
				$tmpManualArk = $newIssue->getData('pub-id::ark');
				if ($tmpManualArk !== null && $tmpManualArk !== '') {
					$manualArkRaw = $tmpManualArk;
				}
			}
			$manualArk = $this->_normalizeArk((string) $manualArkRaw);
			if ($clearRequested || ($manualFieldPresent && $manualArk === '')) {
				$this->_saveIssueArkById($issueId, '');
				if (method_exists($newIssue, 'setData')) {
					$newIssue->setData('pub-id::ark', null);
				}
				return false;
			}
			if (!$manualFieldPresent && $manualArk === '') {
				return false;
			}
			if ($manualArk !== '' && $manualArk !== $storedArk) {
				$this->_saveIssueArkById($issueId, $manualArk);
				if (method_exists($newIssue, 'setData')) {
					$newIssue->setData('pub-id::ark', $manualArk);
				}
			}
			return false;
		}

		$mintedArk = $this->validatedIssueArks[$issueId] ?? $this->_normalizeArk((string)$newIssue->getData('pub-id::ark'));
		if ($mintedArk !== '' && $mintedArk !== $storedArk) {
			$this->_saveIssueArkById($issueId, $mintedArk);
		}

		return false;
	}

    /** PKP's native assign helper may write through this inherited entry point. */
    public function setStoredPubId(&$pubObject, $pubId)
    {
        $ark = $this->_normalizeArk((string)$pubId);
        if ($pubObject instanceof Publication) {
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
			DAORegistry::getDAO('PublicationDAO'),
		];
	}

	/** @copydoc PKPPubIdPlugin::isObjectTypeEnabled() */
	public function isObjectTypeEnabled($pubObjectType, $contextId) {
		if ($pubObjectType === 'Publication') {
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
		return (bool) preg_match('/^ark:\/?[A-Za-z0-9]{1,32}\/.+$/', (string) $pubId);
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
	public function getLinkActions($pubObject) {
		$linkActions = array();
		$request = Application::get()->getRequest();
		if (!$request) {
			return $linkActions;
		}
		$userVars = $request ? $request->getUserVars() : array();
		$classNameParts = explode('\\', get_class($this));
		$userVars['pubIdPlugIn'] = end($classNameParts);

		// Clear object pub id (Issue or Publication).
		$linkActions['clearPubIdLinkActionArk'] = new LinkAction(
			'clearPubId',
			new RemoteActionConfirmationModal(
				$request->getSession(),
				__('plugins.pubIds.simplearkpubid.editor.clearObjectsArk.confirm'),
				__('common.delete'),
				$request->url(null, null, 'clearPubId', null, $userVars),
				'negative'
			),
			__('plugins.pubIds.simplearkpubid.editor.clearObjectsArk'),
			'delete',
			__('plugins.pubIds.simplearkpubid.editor.clearObjectsArk')
		);

		return $linkActions;
	}

	/**
	 * Hook: add ARK to publication properties.
	 */
	public function modifyObjectProperties($hookName, $args) {
		$props =& $args[0];
		$props[] = 'pub-id::ark';
	}

	/**
	 * Hook: add ARK values when requested.
	 */
	public function modifyObjectPropertyValues($hookName, $args) {
		$values =& $args[0];
		$object = $args[1];
		$props = $args[2];

		// Publications already include stored pub ids, same as DOI plugin.
		if ($object instanceof Publication) {
            if (in_array('pub-id::ark', $props, true)) $values['pub-id::ark'] = $object->getData('pub-id::ark');
            return;
        }

	
		if (in_array('pub-id::ark', $props)) {
			$stored = null;
			if (is_object($object) && method_exists($object, 'getStoredPubId')) {
				$tmp = (string) $object->getStoredPubId($this->getPubIdType());
				$stored = $tmp !== '' ? $tmp : null;
			} elseif (is_object($object) && method_exists($object, 'getData')) {
				$tmp = (string) $object->getData('pub-id::ark');
				$stored = $tmp !== '' ? $tmp : null;
			}
			$values['pub-id::ark'] = $stored;
		}
	}

	/**
	 * Hook: add ARK field to publication identifiers form.
	 */
	public function addPublicationFormFields($hookName, $form) {

		// Robustly detect the form id across minor OJS/PKP variations.
		$formId = null;
		if (is_object($form)) {
			if (property_exists($form, 'id')) {
				$formId = $form->id;
			} elseif (method_exists($form, 'getId')) {
				$formId = $form->getId();
			}
		}

		// Detect current context
		$context = null;
		if (isset($form->submissionContext) && $form->submissionContext) {
			$context = $form->submissionContext;
		} elseif (isset($form->context) && $form->context) {
			$context = $form->context;
		} else {
			$request = Application::get()->getRequest();
			$context = $request ? $request->getContext() : null;
		}
		$contextId = $context ? (int) $context->getId() : 0;
		if (!$contextId) {
			return;
		}

		$prefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
		if ($prefix === '') {
			// If not configured, do nothing (avoid breaking the UI).
			return;
		}

		// Only add fields to the Publication identifiers Vue form.
		// IMPORTANT: Issue identifiers are handled by the legacy "Public Identifiers"
		// form (Smarty templates), like the DOI plugin does. Trying to inject fields
		// into Issue-related Vue forms can prevent the Identifiers modal from opening.
		if ($formId !== 'publicationIdentifiers') {
			return;
		}

		// 1) Publication identifiers
		if ($formId === 'publicationIdentifiers') {
			if (!$this->getSetting($contextId, 'enablePublicationArk')) {
				return;
			}

			$assignmentMode = $this->_getArkAssignmentMode($contextId);
			if ($assignmentMode === 'manual') {
				$fieldData = [
					'label' => __('plugins.pubIds.simplearkpubid.editor.ark'),
					'value' => $form->publication->getData('pub-id::ark'),
					'isMultilingual' => false,
					'description' => __('plugins.pubIds.simplearkpubid.editor.manualArkHint'),
				];
				$form->addField(new \PKP\components\forms\FieldText('pub-id::ark', $fieldData));
				return;
			}

			// Determine effective shoulder (base / section / issue) and build a 6-character minted body.
			$submissionId = (int) $form->publication->getData('submissionId');
			$submission = $submissionId ? Services::get('submission')->get($submissionId) : null;
			$suffixPattern = $this->_buildSuffixPattern($contextId, $form->publication, $submission);
            if ($assignmentMode === 'mint' && !$this->_resolveStoredPubIdNormalized($form->publication)
                && !$this->checkBindingDuplicate($this->constructPubId($prefix,$suffixPattern,$contextId), $form->publication, $contextId)) {
                $fresh = $this->_buildFreshPublicationArkCandidate($contextId, $form->publication, $submission);
                if ($fresh !== '') $suffixPattern = substr($fresh, strlen(rtrim($prefix, '/')) + 1);
            }

			$fieldData = [
				'label' => __('plugins.pubIds.simplearkpubid.editor.ark'),
				'value' => $form->publication->getData('pub-id::ark'),
				'prefix' => $prefix,
				'pattern' => $suffixPattern,
				'contextInitials' => preg_replace(
					'/[^-._;()\/A-Za-z0-9]/',
					'',
					Str::lower(
						$context->getData('acronym', $context->getData('primaryLocale')) ?? ''
					)
				) ?? '',
				'separator' => '/',
				'submissionId' => $form->publication->getData('submissionId'),
				'i18n' => [
                    'assignId' => __('plugins.pubIds.simplearkpubid.editor.assignArk'),
                    'clearId' => __('plugins.pubIds.simplearkpubid.editor.clearArk'),
                    'missingParts' => __('plugins.pubIds.simplearkpubid.editor.missingParts'),
                ],
			];

			if ($form->publication->getData('pages')) {
				$fieldData['pages'] = $form->publication->getData('pages');
			}

			if ($form->publication->getData('issueId')) {
				$issue = Services::get('issue')->get((int) $form->publication->getData('issueId'));
				if ($issue) {
					$fieldData['issueNumber'] = $issue->getNumber() ?? '';
					$fieldData['issueVolume'] = $issue->getVolume() ?? '';
					$fieldData['year'] = $issue->getYear() ?? '';
				}
			}

			$form->addField(new \PKP\components\forms\FieldPubId('pub-id::ark', $fieldData));
			return;
		}
	}

	/**
	 * Validate ARK on issue save (and advance sequential counters when appropriate).
	 * Hook: Issue::validate
	 */
	public function validateIssueArk($hookName, $args) {
		$errors =& $args[0];
		$action = $args[1];
        $props =& $args[2];
        $issue = $action === VALIDATE_ACTION_ADD ? null : Services::get('issue')->get((int)($props['id'] ?? 0));
        if ($action !== VALIDATE_ACTION_ADD && !$issue) return;
        if ($issue instanceof Issue) unset($this->validatedIssueArks[(int)$issue->getId()]);

		if (is_null($issue)) {
			// On add, we may not have an ID yet.
			$contextId = (int)($props['journalId'] ?? $props['contextId'] ?? 0);
		} else {
			$contextId = (int) $issue->getJournalId();
		}

		if (!$contextId || !$this->getSetting($contextId, 'enableIssueArk')) {
			return;
		}

		$arkPrefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
		$assignmentMode = $this->_getArkAssignmentMode($contextId);

		$request = Application::get()->getRequest();
		$assignRequested = false;
		$reassignRequested = false;
		$clearRequested = false;

		if ($request) {
			$assignVar = $request->getUserVar($this->getAssignFormFieldName());
			$reassignVar = $request->getUserVar('reassignArk');
			$clearVar = $request->getUserVar('clearArk');

			$assignRequested = ($assignVar === '1' || $assignVar === 1 || $assignVar === true || $assignVar === 'true' || $assignVar === 'on');
			$reassignRequested = ($reassignVar === '1' || $reassignVar === 1 || $reassignVar === true || $reassignVar === 'true' || $reassignVar === 'on');
			$clearRequested = ($clearVar === '1' || $clearVar === 1 || $clearVar === true || $clearVar === 'true' || $clearVar === 'on');
		}

        if (($assignRequested || $reassignRequested || $clearRequested || array_key_exists('pub-id::ark', $props)
            || $this->_requestHasUserVar($request, 'pub-id::ark')) && !$this->_lockForValidation($errors)) return;
		$storedArk = '';
		if ($issue && method_exists($issue, 'getStoredPubId')) {
			$storedArk = $this->_normalizeArk($issue->getStoredPubId($this->getPubIdType()));
		}

		// In the legacy Issue UI we reuse assignArk for "reassign" when an ARK already exists.
		if ($storedArk !== '' && $assignRequested) {
			$reassignRequested = true;
		}

		// Manual mode: accept hand-entered ARK (no strict suffix rules, no counters).
		if ($assignmentMode === 'manual') {
			$incoming = null;
			$manualFieldPresent = $this->_requestHasUserVar($request, 'pub-id::ark');
			if ($manualFieldPresent && $request) {
				$incoming = $request->getUserVar('pub-id::ark');
			}
			if (($incoming === null || $incoming === '') && isset($props['pub-id::ark']) && $props['pub-id::ark'] !== '') {
				$incoming = $props['pub-id::ark'];
			}
			$incomingArk = $this->_normalizeArk($incoming);
			$props['pub-id::ark'] = $incomingArk;

			if (!$manualFieldPresent && $incomingArk === '' && !$clearRequested) {
				return;
			}

			// Allow clearing by leaving the field empty.
			if ($clearRequested || ($manualFieldPresent && $incomingArk === '')) {
				$props['pub-id::ark'] = '';
				return;
			}

			// Do not re-validate an unchanged ARK (important when switching modes).
			if ($storedArk !== '' && $storedArk === $incomingArk) {
				return;
			}

			$arkErrors = [];

			if ($arkPrefix && strpos($incomingArk, rtrim($arkPrefix, '/') . '/') !== 0) {
				$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.missingPrefix', ['arkPrefix' => $arkPrefix]);
			}
			if (!$this->validatePubId($incomingArk)) {
				$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.invalidArk');
			}

			$issueId = isset($props['id']) ? (int) $props['id'] : 0;
			if (!$this->checkBindingDuplicate($incomingArk, $issue, $contextId)) {
				$arkErrors[] = $this->getNotUniqueErrorMsg();
			}

			if (!empty($arkErrors)) {
				$errors['pub-id::ark'] = $arkErrors;
				return;
			}

			return;
		}

		// Mint mode (automatic):
		//  - Clear wins.
		if ($clearRequested) {
			$props['pub-id::ark'] = '';
			return;
		}

		// Reassign replaces even if already stored; assign mints only if none exists.
		if ($reassignRequested || ($assignRequested && $storedArk === '')) {
			if ($assignmentMode === 'api') {
                $issueId = $issue ? (int)$issue->getId() : (int)($props['id'] ?? 0);
                if (!$issueId) {
                    $errors['pub-id::ark'] = array(__('plugins.pubIds.simplearkpubid.manager.settings.api.noIssueId'));
                    return;
                }
                try { $props['pub-id::ark'] = $this->_mintViaApi($contextId,'issue',$issueId,$issue,null); }
                catch (\Throwable $e) { $errors['pub-id::ark'] = array($this->_apiMintErrorLabel($e)); return; }
            } else {
				$props['pub-id::ark'] = $this->_buildFreshIssueArkCandidate($contextId, $issue);
                if ($props['pub-id::ark'] === '') { $errors['pub-id::ark'] = [$this->getNotUniqueErrorMsg()]; return; }
            }
		}

		// Normalize incoming ARK for mint mode too (supports ark:NAAN/...).
		$ark = isset($props['pub-id::ark']) ? $this->_normalizeArk($props['pub-id::ark']) : '';
		$props['pub-id::ark'] = $ark;

		// Nothing to validate/mint.
		if ($ark === '') {
			return;
		}

		// Do not re-validate an unchanged ARK when the user did not request a reassign.
		if (!$reassignRequested && $storedArk !== '' && $storedArk === $ark) {
			return;
		}

		$arkErrors = [];

		// Prefix must match the configured journal prefix.
		if ($arkPrefix && strpos($ark, rtrim($arkPrefix, '/') . '/') !== 0) {
			$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.missingPrefix', ['arkPrefix' => $arkPrefix]);
		}

		// Basic format.
		if (!$this->validatePubId($ark)) {
			$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.invalidArk');
		}

		$mintStyle = (string) $this->getSetting($contextId, 'arkMintStyle');
		if (!$mintStyle) {
			$mintStyle = 'alphaSeq5cd';
		}

		// Validate locally generated names only; API names are validated by Simple ARK.
		$parsed = $assignmentMode === 'api' ? null : $this->_parseArkSuffix($ark, $mintStyle);
		if ($assignmentMode === 'mint' && !$parsed) {
			$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.invalidSuffix');
		} elseif ($assignmentMode === 'mint') {
			$expected = ($mintStyle === 'opaqueRand7cc')
				? $this->_computeCheckCharacter($parsed['shoulder'] . $parsed['body'])
				: $this->_computeCheckDigit($parsed['shoulder'] . $parsed['body5']);
			if ((string) $expected !== (string) $parsed['checkCharacter']) {
				$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.invalidCheckDigit');
			}
		}

		// Duplicate check (when we have an issue id).
		$issueId = isset($props['id']) ? (int) $props['id'] : 0;
		if (!$this->checkBindingDuplicate($ark, $issue, $contextId)) {
			$arkErrors[] = $this->getNotUniqueErrorMsg();
		}

		if (!empty($arkErrors)) {
			$errors['pub-id::ark'] = $arkErrors;
			return;
		}

        if ($issue) $this->validatedIssueArks[(int)$issue->getId()] = $ark;
		// Advance counters for sequential styles (only when the saved ARK is valid).
		if ($assignmentMode === 'mint' && $parsed) {
			if ($mintStyle === 'numSeq5cd' && preg_match('/^[0-9]{5}$/', $parsed['body5'])) {
				$next = (int) $parsed['body5'] + 1;
				$current = (int) $this->getSetting($contextId, 'arkNumCounter');
				if ($next > $current) {
					$this->updateSetting($contextId, 'arkNumCounter', $next, 'int');
				}
			} elseif ($mintStyle === 'alphaSeq5cd') {
				$decoded = $this->_alphaDecode($parsed['body5']);
				if ($decoded !== null) {
					$next = (int) $decoded + 1;
					$current = (int) $this->getSetting($contextId, 'arkAlphaCounter');
					if ($next > $current) {
						$this->updateSetting($contextId, 'arkAlphaCounter', $next, 'int');
					}
				}
			}
		}
	}

	/**
	 * Validate ARK on publication save (and advance sequential counters when appropriate).
	 * Hook: Publication::validate
	 */
	public function validatePublicationArk($hookName, $args) {
		$errors =& $args[0];
		$action = $args[1];
        $props =& $args[2];
        $object = $action === VALIDATE_ACTION_ADD ? null : Services::get('publication')->get((int)($props['id'] ?? 0));
        if ($action !== VALIDATE_ACTION_ADD && !$object) return;
        if (!array_key_exists('pub-id::ark', $props)) return;
        if ($object instanceof Publication) unset($this->validatedPublicationArks[(int)$object->getId()]);
		// Normalize incoming ARK without changing its classic or modern form.
		$incomingRaw = (string)($props['pub-id::ark'] ?? '');
        $ark = $this->_normalizeArk($incomingRaw);
		$props['pub-id::ark'] = $ark;
        $rawArk = $ark;
        if ($object === null && $incomingRaw !== $ark) {
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.invalidArk')]; return;
        }
        if (!$this->_lockForValidation($errors)) return;

        // Clear is not an assignment; the edit hook still holds the mutex.
        if ($ark === '') return;

		$publication = null;
		$previousArk = '';

		if (is_null($object)) {
			$submission = Services::get('submission')->get((int) $props['submissionId']);
		} else {
			$publicationId = (int)$object->getId();
			$publication = $publicationId ? Services::get('publication')->get($publicationId) : null;
			$submission = $publication ? Services::get('submission')->get((int) $publication->getData('submissionId')) : null;

			if ($publication && method_exists($publication, 'getData')) {
				$previousArk = $this->_readBinding($publication);
			}
		}

		if (!$submission || ($object !== null && !$publication)) {
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.invalidArk')];
			return;
		}

		// Do not re-validate (or block) an already-assigned ARK when it was not changed.
		// This is critical when switching between mint/manual modes.
		if (!is_null($object)) {
			$prevNorm = $this->_normalizeArk($previousArk);
			if ($prevNorm !== '' && $prevNorm === $ark) {
				return;
			}
		}

		$contextId = (int) $submission->getData('contextId');
		$arkPrefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
		$assignmentMode = $this->_getArkAssignmentMode($contextId);
        if ($assignmentMode === 'api' && $ark !== '') {
            try {
                $pid = $publication ? (int)$publication->getId() : (int)($props['id'] ?? 0);
                if (!$pid) throw new Exception('Publication ID is required for API minting.');
                $ark = $this->_mintViaApi($contextId,'article',(int)$submission->getId(),$publication,$submission);
                $props['pub-id::ark'] = $ark;
            } catch (\Throwable $e) {
                error_log('[Simple ARK (PubID)] API mint failed: '.$e->getMessage());
                $errors['pub-id::ark'] = array($this->_apiMintErrorLabel($e));
                return;
            }
        }

		$arkErrors = [];

		// Prefix must match the configured journal prefix.
		if ($arkPrefix && strpos($ark, rtrim($arkPrefix, '/') . '/') !== 0) {
			$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.missingPrefix', ['arkPrefix' => $arkPrefix]);
		}

		// Basic format.
		if (!$this->validatePubId($ark)) {
			$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.invalidArk');
		}

		$parsed = null;
		$mintStyle = (string) $this->getSetting($contextId, 'arkMintStyle');
		if (!$mintStyle) {
			$mintStyle = 'alphaSeq5cd';
		}

		// Strict suffix rules are applied ONLY in mint mode.
		if ($assignmentMode === 'mint') {
			$parsed = $this->_parseArkSuffix($ark, $mintStyle);
			if (!$parsed) {
				$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.invalidSuffix');
			} else {
				$expected = ($mintStyle === 'opaqueRand7cc')
					? $this->_computeCheckCharacter($parsed['shoulder'] . $parsed['body'])
					: $this->_computeCheckDigit($parsed['shoulder'] . $parsed['body5']);
				if ((string) $expected !== (string) $parsed['checkCharacter']) {
					$arkErrors[] = __('plugins.pubIds.simplearkpubid.editor.invalidCheckDigit');
				}
			}
		}

		if (!empty($arkErrors)) {
			$errors['pub-id::ark'] = $arkErrors;
			return;
		}

        if (!$this->checkBindingDuplicate($ark, $publication, $contextId)) {
            if ($assignmentMode !== 'mint' || !$publication) {
                $errors['pub-id::ark'] = [$this->getNotUniqueErrorMsg()]; return;
            }
            $ark = $this->_buildFreshPublicationArkCandidate($contextId, $publication, $submission);
            if ($ark === '') { $errors['pub-id::ark'] = [$this->getNotUniqueErrorMsg()]; return; }
            $props['pub-id::ark'] = $ark;
            $parsed = $this->_parseArkSuffix($ark, $mintStyle);
        }
        if ($publication) {
            $this->validatedPublicationArks[(int)$publication->getId()] = ['raw' => $rawArk, 'ark' => $ark];
        } elseif ($ark !== $rawArk) {
            // There is no target ID/edit hook on insert; never accept a candidate
            // that cannot be carried through to the actual native write.
            $errors['pub-id::ark'] = [$this->getNotUniqueErrorMsg()]; return;
        }

		// Manual mode: nothing else to do (no URL path copy, no counters).
		if ($assignmentMode !== 'mint') {
			return;
		}

		// Advance counters for sequential styles (only when the saved ARK is valid).
		if ($parsed) {
			if ($mintStyle === 'numSeq5cd' && preg_match('/^[0-9]{5}$/', $parsed['body5'])) {
				$next = (int) $parsed['body5'] + 1;
				$current = (int) $this->getSetting($contextId, 'arkNumCounter');
				if ($next > $current) {
					$this->updateSetting($contextId, 'arkNumCounter', $next, 'int');
				}
			} elseif ($mintStyle === 'alphaSeq5cd') {
				$decoded = $this->_alphaDecode($parsed['body5']);
				if ($decoded !== null) {
					$next = (int) $decoded + 1;
					$current = (int) $this->getSetting($contextId, 'arkAlphaCounter');
					if ($next > $current) {
						$this->updateSetting($contextId, 'arkAlphaCounter', $next, 'int');
					}
				}
			}
		}
	}

	/**
	 * Build a suggested suffix to be used by the UI "Assign" button.
	 *
	 * IMPORTANT (performance): This is called when the Publication Identifiers form is built.
	 * On large installations, repeatedly calling checkDuplicate() in a loop can noticeably slow
	 * editorial actions (including publication confirmation). Generate a single
	 * initial suggestion here; the form may check it, and validation and the final
	 * guarded write enforce installation-wide uniqueness.
	 */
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
			$body = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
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
    public function getSectionShoulderMap(int $contextId): ?array {
        $raw = $this->getSetting($contextId, 'sectionShoulders');
        if ($raw === null || $raw === '') return null;
        $map = json_decode((string) $raw, true);
        return is_array($map) ? $map : [];
    }

    /** Legacy general shoulder remains a read-only migration fallback. */
    private function _legacyShoulder(int $contextId): string {
        $base = Str::lower(trim((string) $this->getSetting($contextId, 'arkShoulder')));
        return $this->_isValidShoulder($base) ? $base : '';
    }

    /** Sections are keyed by native OJS section ID, not by translated title. */
    public function getSectionShoulderForUi(int $contextId, int $sectionId): string {
        $map = $this->getSectionShoulderMap($contextId);
        if ($map === null) return $this->_legacyShoulder($contextId);
        $value = $map[$sectionId] ?? '';
        return is_string($value) && $this->_isValidShoulder($value) ? $value : '';
    }

    /** The publication (including a historical version) owns its sectionId. */
    private function _getEffectiveShoulder($contextId, $publication, $submission) {
        $contextId = (int) $contextId;
        if (!$publication || !$submission || (int) $submission->getData('contextId') !== $contextId
            || (int) $publication->getData('submissionId') !== (int) $submission->getId()) return '';
        return $this->getSectionShoulderForUi($contextId, (int) $publication->getData('sectionId'));
    }

    /** Numbers retain their own shoulder; preserve the legacy fallback until saved. */
    private function _getEffectiveIssueShoulder($contextId, $issue) {
        $contextId = (int) $contextId;
        $value = Str::lower(trim((string) $this->getSetting($contextId, 'issueShoulder')));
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
			$body = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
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
			$out .= $alphabet[random_int(0, $last)];
		}
		return $out;
	}

	/** Compute an alphanumeric control character with the same safe alphabet. */
	private function _computeCheckCharacter($input) {
		$alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
		$base = strlen($alphabet);
		$input = Str::lower((string) $input);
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
			$n = intdiv($n, $base);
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
		$request = Application::get()->getRequest();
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

    public function addHistoricalArticleArk($hookName,$args) {
        $tm=$args[1];
        if (!$tm->getTemplateVars('simpleArkHistoricalVersion')) return false;
        $pub=$tm->getTemplateVars('publication');
        $article=$tm->getTemplateVars('article');
        $ctx=Application::get()->getRequest()->getContext();
        if (!$ctx || !$pub || !$article || (int)$article->getData('contextId')!==(int)$ctx->getId()
            || (int)$article->getData('status')!==STATUS_PUBLISHED || (int)$pub->getData('status')!==STATUS_PUBLISHED) return false;
        $issue=Services::get('issue')->get((int)$pub->getData('issueId'));
        if (!$issue || !$issue->getPublished() || (int)$issue->getJournalId()!==(int)$ctx->getId()) return false;
        $ark=$this->getStoredPubIdNormalized($pub);
        if ($ark==='') return false;
        $url=$this->getResolvingURL((int)$ctx->getId(),$ark);
        if (!ArkCitationBridge::safeUrl($url)) return false;
        $escaped=ArkCitationBridge::e($url);
        $args[2].='<section class="item pubid"><h2 class="label">ARK</h2><div class="value"><a id="pub-id::ark" href="'.$escaped.'">'.$escaped.'</a></div></section>';
        return false;
    }

	/**
	 * Hook: insert ARK in the Issue table of contents (per-article summary block).
	 * Hook name: Templates::Issue::Issue::Article
	 */
	public function addArkToArticleSummary($hookName, $args) {
		$templateMgr =& $args[1];
		$output =& $args[2];

		$request = Application::get()->getRequest();
		$context = $request ? $request->getContext() : null;
		$contextId = $context ? (int) $context->getId() : 0;

		// Allow turning this display on/off (default: enabled).
		$display = $contextId ? $this->getSetting($contextId, 'displayInIssueToc') : null;
		if ($display === false || $display === '0') {
			return false;
		}

		$submission = $templateMgr->getTemplateVars('article');
		if (!$submission) {
			return false;
		}

		$publication = $submission->getCurrentPublication();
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

