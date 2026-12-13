<?php

namespace APP\plugins\pubIds\simplearkpubid\pages;

/**
 * Copyright (c) 2026 Ismael Cáceres-Correa.
 * Affiliation: Realidad e Historia. AGPL-3.0-only.
 *
 * Server-scoped local ARK resolver for Simple ARK (PubID).
 */

use APP\handler\Handler;
use APP\plugins\pubIds\simplearkpubid\SimpleArkPubIdPlugin;
use APP\template\TemplateManager;
use APP\plugins\pubIds\simplearkpubid\classes\ArkResourceInfo;
use APP\plugins\pubIds\simplearkpubid\classes\ArkQualifierResolver;
use APP\plugins\pubIds\simplearkpubid\classes\ArkInfoExtensions;
use APP\plugins\pubIds\simplearkpubid\classes\ArkNaanPolicy;

class SimpleArkResolverHandler extends Handler {
	protected SimpleArkPubIdPlugin $plugin;

	public function __construct(SimpleArkPubIdPlugin $plugin) {
		parent::__construct();
		$this->plugin = $plugin;
	}

	public function resolve($args, $request) {
		$context = $request ? $request->getContext() : null;
		$plugin = $this->plugin;
		if (!$context || !$plugin || !$plugin->getEnabled((int) $context->getId())) {
			return $this->_notFound($request);
		}

		$operation=ArkQualifierResolver::operation(ArkQualifierResolver::requestQuery());
        if($operation===null && $this->isInfoRequest($request)) $operation='info';
        $infoRequest=in_array($operation,['info','cite','erc','erc-support'],true);
		if ($infoRequest) header('X-Simple-ARK-Info: entered');
		$ark = $this->_extractArk($args, $request);
		if ($ark === '') {
			return $this->_renderPage($request, $plugin, 'information');
		}
		$resource=null;
        $target = $plugin->resolveLocalArk($ark, $request, $resource);
		if (!$target) {
			if ($infoRequest) header('X-Simple-ARK-Info: not-found');
			return $this->_renderPage($request, $plugin, 'notFound', $ark, 404);
		}

        if($resource && !empty($resource['versionFallback'])) return $this->_resolverQuery($request,$resource,$target,'fallback',$ark,$infoRequest?404:200);
        if($operation!==null && !$infoRequest) {
            if(!$resource) return $this->_renderPage($request,$plugin,'notFound',$ark,404);
            return $this->_resolverQuery($request,$resource,$target,$operation,$ark);
        }
        if ($infoRequest) {
            if (!$resource) {
                header('X-Simple-ARK-Info: no-resource');
                return $this->_renderPage($request,$plugin,'notFound',$ark,404);
            }
            $resource['requestedArk']=$ark;
            header('X-Simple-ARK-Info: selected');
            try {
                return $this->_resourceInfo($request,$resource,$target);
            } catch (\Throwable $e) {
                error_log('[Simple ARK OPS info] '.get_class($e).': '.$e->getMessage());
                if (!headers_sent()) {
                    http_response_code(500);
                    header('X-Simple-ARK-Info: service-error');
                    header('Cache-Control: no-store, max-age=0');
                    header('Content-Type: text/plain; charset=UTF-8');
                }
                echo 'Simple ARK: information service unavailable.';
                exit;
            }
        }
        // A singleton can acquire further versions and a missing ordinal can become public.
		header(($resource['dynamic']??false) ? 'Cache-Control: no-store, max-age=0' : 'Cache-Control: public, max-age=300');
		header('X-Content-Type-Options: nosniff');
		$request->redirectUrl($target);
		exit;
	}

    /** Bare ?info and ?info=1 are equivalent. Also inspect the original URI
     * because some PATH_INFO rewrites do not populate QUERY_STRING as expected. */
    protected function isInfoRequest($request): bool {
        if (array_key_exists('info', $_GET) || $request->getUserVar('info') !== null) return true;
        $raw = explode('?', (string)($_SERVER['REQUEST_URI'] ?? ''), 2)[1] ?? '';
        foreach ([(string)($_SERVER['QUERY_STRING'] ?? ''), $raw] as $query) {
            $vars = [];
            parse_str($query, $vars);
            if (array_key_exists('info', $vars)) return true;
        }
        return false;
    }

    /** Recover only known scalar info options if a rewrite did not populate GET. */
    protected function infoOption($request, string $name) {
        $value = $request->getUserVar($name);
        if ($value !== null) return $value;
        $raw = explode('?', (string)($_SERVER['REQUEST_URI'] ?? ''), 2)[1] ?? '';
        foreach ([(string)($_SERVER['QUERY_STRING'] ?? ''), $raw] as $query) {
            $vars = [];
            parse_str($query, $vars);
            if (isset($vars[$name]) && is_string($vars[$name])) return $vars[$name];
        }
        return null;
    }

    /** Read-only discovery/relationship responses, using the same checked resource as ordinary resolution. */
    protected function _resolverQuery($request,array $resource,string $target,string $operation,string $ark,int $status=200) {
        $ctx=$request->getContext();
        $data=\APP\plugins\pubIds\simplearkpubid\classes\ArkResolverQuery::data($resource,$operation,$ark,$target,(array)$ctx->getSupportedLocales());
        $query=ArkQualifierResolver::requestQuery();
        $json=\APP\plugins\pubIds\simplearkpubid\classes\ArkResolverQuery::wantsJson($query,(string)($_SERVER['HTTP_ACCEPT']??''));
        header('Cache-Control: no-store, max-age=0'); header('Vary: Accept'); header('X-Content-Type-Options: nosniff');
        if($json) {
            http_response_code($status); header('Content-Type: application/json; charset=UTF-8');
            echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE); exit;
        }
        $tm=TemplateManager::getManager($request);
        // Use the native resolver endpoint instead of creating alternative identifier bindings.
        foreach($data['versions']??[] as $k=>$v) {
            $data['versions'][$k]['url']=$request->getDispatcher()->url($request,ROUTE_PAGE,$ctx->getPath(),'simpleark','resolve',null,['ark'=>$v['selector']]);
        }
        if(!empty($data['partof']['ark'])) {
            $data['partof']['url']=$request->getDispatcher()->url($request,ROUTE_PAGE,$ctx->getPath(),'simpleark','resolve',null,['ark'=>$data['partof']['ark']]);
        }
        $tm->assign('simpleArkQueryData',$data);
        $tm->assign('simpleArkQueryTemplate',$this->plugin->getTemplateResource('resolverQuery.tpl'));
        return $this->_renderPage($request,$this->plugin,'query',$ark,$status,$target);
    }

    /** Public information service. All input identifiers have already passed the resolver's context and publication checks. */
    protected function _resourceInfo($request, array $resource, string $target) {
        header('Vary: Accept');
        header('Cache-Control: no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        $classic=ArkQualifierResolver::operation(ArkQualifierResolver::requestQuery());
        $format = in_array($classic,['erc','erc-support'],true) ? $classic : ArkResourceInfo::format($this->infoOption($request,'format'), (string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (!$format) { http_response_code(406); header('Content-Type: text/plain; charset=UTF-8'); echo 'Not Acceptable'; exit; }
        $service = new ArkResourceInfo($this->plugin, $request, $resource, $target);
        $info = $service->build($format, $this->infoOption($request,'style'));
        if (!$info) { header('X-Simple-ARK-Info: metadata-not-found'); return $this->_renderPage($request, $this->plugin, 'notFound', $resource['requestedArk'], 404); }
        header('X-Simple-ARK-Info: ok');
        $meta=$info['meta'];
        $extensions = in_array($format,['html','json'],true)
            ? ArkInfoExtensions::collect('ops', (int)$request->getContext()->getId(), (string)\PKP\facades\Locale::getLocale(), $format, $resource, $info)
            : ['data'=>[], 'sections'=>[]];
        if ($format !== 'html') {
            if ($format==='csl-json' || $format==='json') {
                header('Content-Type: '.($format==='csl-json'?ArkResourceInfo::CSL:'application/json').'; charset=UTF-8');
                $body=$format==='csl-json'?$meta:['ark'=>$meta['id'],'requestedArk'=>$info['requestedArk'],'target'=>$target,'metadata'=>$meta,'policy'=>$info['policy'],'version'=>$resource['version'],'requestedVersion'=>is_int($resource['requestedVersion']??null)?$resource['requestedVersion']:null,'requestedVersionSelector'=>is_string($resource['requestedVersion']??null)?$resource['requestedVersion']:null];
                if ($format==='json' && $extensions['data']) $body['extensions']=$extensions['data'];
                if ($this->infoOption($request,'download')==='1') {
                    header('Content-Disposition: attachment; filename="simpleark.json"');
                    if ($format==='csl-json') $body=[$meta];
                }
                echo json_encode($body,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE); exit;
            }
            if (in_array($format,['erc','erc-support'],true)) { header('Content-Type: text/plain; charset=UTF-8'); echo ArkResourceInfo::erc($meta,$format==='erc-support'?$info['policy']:null); exit; }
            if ($info['download']===null || $info['download']==='') { http_response_code(406); header('Content-Type: text/plain; charset=UTF-8'); echo 'Citation format unavailable'; exit; }
            header('Content-Type: '.($format==='ris'?'application/x-research-info-systems':'application/x-bibtex').'; charset=UTF-8');
            header('Content-Disposition: attachment; filename="simpleark.'.($format==='ris'?'ris':'bib').'"');
            echo $info['download']; exit;
        }
        $ctx=$request->getContext();
        $link=function($params) use ($request,$ctx,$info) { return $request->getDispatcher()->url($request,ROUTE_PAGE,$ctx->getPath(),'simpleark','resolve',null,array_merge(['ark'=>$info['requestedArk'],'info'=>'1'],$params)); };
        foreach($info['styles'] as &$s) $s['url']=$link(['format'=>'html','style'=>$s['id']]); unset($s);
        $downloads=[];
        foreach($info['downloads'] as $d) if(in_array($d['id'],['ris','bibtex'],true)) $downloads[]=['title'=>$d['title'],'url'=>$link(['format'=>$d['id'],'download'=>'1'])];
        $downloads[]=['title'=>'CSL-JSON','url'=>$link(['format'=>'csl-json','download'=>'1'])];
        $downloads[]=['title'=>'ERC','url'=>$link(['format'=>'erc'])];
        $classicErcUrl=$request->getDispatcher()->url($request,ROUTE_PAGE,$ctx->getPath(),'simpleark','resolve',null,['ark'=>$info['requestedArk'],'erc'=>'1']);
        $downloads[]=['title'=>'JSON','url'=>$link(['format'=>'json'])];
        $templateMgr=TemplateManager::getManager($request);
        $templateMgr->assign([
            'simpleArkInfo'=>$info,
            'simpleArkInfoMeta'=>$meta,
            'simpleArkInfoPolicy'=>ArkNaanPolicy::display($info['policy']['policy']??[]),
            'simpleArkInfoSections'=>$extensions['sections'], 'simpleArkInfoDownloads'=>$downloads, 'simpleArkClassicErcUrl'=>$classicErcUrl,
        ]);
        return $this->_renderPage($request,$this->plugin,'resourceInfo',$resource['ark'],200,$target);
    }

	/** Display the public service-status page for the active press. */
	public function status($args, $request) {
		$context = $request ? $request->getContext() : null;
		$plugin = $this->plugin;
		if (!$context || !$plugin || !$plugin->getEnabled((int) $context->getId())) {
			return $this->_notFound($request);
		}
		return $this->_renderPage($request, $plugin, 'status');
	}

	protected function _extractArk($args, $request) {
		$queryArkValue = $request->getUserVar('ark');
		if ($queryArkValue !== null && !is_scalar($queryArkValue)) return 'ark:';
		$queryArk = trim((string) $queryArkValue);
		if ($queryArk !== '') {
			return $queryArk;
		}

		$router = $request->getRouter();
		$page = $router ? (string) $router->getRequestedPage($request) : '';
		$requestedArgs = $router ? (array) $router->getRequestedArgs($request) : array();
		if (isset($requestedArgs[0]) && (strcasecmp((string)$requestedArgs[0], 'pubIdResolver')===0 || stripos((string)$requestedArgs[0], 'pubIdResolverark:')===0)) {
			$firstArg = (string) array_shift($requestedArgs);
			if (strcasecmp($firstArg, 'pubIdResolver') === 0) {
				return implode('/', $requestedArgs);
			}
			if (stripos($firstArg, 'pubIdResolverark:') === 0) {
				$firstArg = substr($firstArg, strlen('pubIdResolver'));
				array_unshift($requestedArgs, $firstArg);
				return implode('/', $requestedArgs);
			}
		}

		return implode('/', (array) $args);
	}

	protected function _notFound($request) {
		http_response_code(404);
		header('Cache-Control: no-store, max-age=0');
		header('X-Content-Type-Options: nosniff');
		$templateMgr = TemplateManager::getManager($request);
		$templateMgr->assign('pageTitle', 'plugins.pubIds.simplearkpubid.resolver.notFound');
		$templateMgr->assign('message', __('plugins.pubIds.simplearkpubid.resolver.notFound'));
		$this->_displayErrorPage($templateMgr, 'frontend/pages/message.tpl', 404);
		exit;
	}

	/** Render the public resolver pages inside the active OPS server theme. */
	protected function _renderPage($request, $plugin, $pageType, $ark = '', $statusCode = 200, $resourceUrl = '') {
		$context = $request->getContext();
		$dispatcher = $request->getDispatcher();
		$resolverUrl = rtrim($dispatcher->url($request, ROUTE_PAGE, $context->getPath(), 'simpleark', 'resolve'), '/') . '/';
		$statusUrl = $dispatcher->url($request, ROUTE_PAGE, $context->getPath(), 'simpleark', 'status');
		$resolverUrl = rtrim($plugin->ensureCanonicalContextLocaleUrl($resolverUrl, $context), '/') . '/';
		$statusUrl = $plugin->ensureCanonicalContextLocaleUrl($statusUrl, $context);
		$assetBase = rtrim($request->getBaseUrl(), '/') . '/' . $plugin->getPluginPath() . '/assets';
		$serverName = $context->getLocalizedName();
		$titleKey = 'plugins.pubIds.simplearkpubid.resolver.' . $pageType . '.title';
		$showCredit = in_array($plugin->getSetting((int) $context->getId(), 'showResolverCredit'), [true, '1', 1], true);

		http_response_code((int) $statusCode);
		header('Content-Type: text/html; charset=utf-8');
		header('X-Content-Type-Options: nosniff');
		if ($statusCode >= 400 || in_array($pageType,['resourceInfo','query'],true)) {
			header('Cache-Control: no-store, max-age=0');
		} else {
			header('Cache-Control: public, max-age=300');
		}

		$templateMgr = TemplateManager::getManager($request);
		$templateMgr->addStyleSheet('simplearkpubid-resolver', $assetBase . '/resolver.css?v=2.0.0.0', ['contexts' => ['frontend']]);
		$templateMgr->assign([
			'simpleArkPageTitle' => __('plugins.pubIds.simplearkpubid.resolver.brand') . ' · ' . __($titleKey),
			'simpleArkPageType' => $pageType,
			'simpleArkShowCredit' => $showCredit,
			'simpleArkCreditLine1' => __('plugins.pubIds.simplearkpubid.resolver.credit.line1'),
			'simpleArkCreditLine2' => __('plugins.pubIds.simplearkpubid.resolver.credit.line2'),
			'simpleArkLogoUrl' => $assetBase . '/logo.svg',
			'simpleArkArk' => (string) $ark,
			'simpleArkResourceUrl' => (string) $resourceUrl,
			'simpleArkResourceInfoTemplate' => $plugin->getTemplateResource('resourceInfo.tpl'),
			'simpleArkResolverUrl' => $resolverUrl,
			'simpleArkStatusUrl' => $statusUrl,
			'simpleArkStatusMessage' => __('plugins.pubIds.simplearkpubid.resolver.status.message', ['serverName' => $serverName]),
			'simpleArkInformationMessage' => __('plugins.pubIds.simplearkpubid.resolver.information.message', ['serverName' => $serverName]),
		]);
		if ($statusCode >= 400) {
			$this->_displayErrorPage($templateMgr, $plugin->getTemplateResource('resolverPage.tpl'), (int) $statusCode);
		}
		$templateMgr->display($plugin->getTemplateResource('resolverPage.tpl'));
		exit;
	}

	/** Keep PKP's full themed error page, but finalize HTTP status after rendering. */
	protected function _displayErrorPage($templateMgr, $template, int $statusCode): void {
		$templateMgr->setCacheability('no-store');
		ob_start();
		try {
			$templateMgr->display($template);
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		http_response_code($statusCode);
		header('Content-Type: text/html; charset=utf-8', true, $statusCode);
		header('Cache-Control: no-store, max-age=0');
		header('X-Content-Type-Options: nosniff');
		echo $html;
		exit;
	}
}
