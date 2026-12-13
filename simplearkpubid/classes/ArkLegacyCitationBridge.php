<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
/** OJS 3.0 native citationFormats integration through TemplateManager::fetch.
 * Render the original template and preserve all native formatting and downloads.
 * Nothing is persisted and no native template or plugin is changed.
 */
class ArkLegacyCitationBridge {
    private $plugin;
    private $rendering = false;
    private $url = '';
    private $articleId = '';
    private $nativeUrl = null;
    private $raw = false;

    public function __construct($plugin) { $this->plugin = $plugin; }

    public function fetch($hook, $args) {
        if ($this->rendering || count($args) < 5) return false;
        $mgr = $args[0];
        $resource = str_replace('\\', '/', (string)$args[1]);
        // CitationPlugin::fetchCitation passes an absolute file: path.
        if (!preg_match('~(?:^|/)plugins/citationFormats/(abnt|apa|bibtex|cbe|endNote|mla|proCite|refMan|refWorks|turabian)/+citation\.tpl$~D', $resource, $m)) return false;
        $format = $m[1];
        $article = $mgr->get_template_vars('article');
        $issue = $mgr->get_template_vars('issue');
        $journal = $mgr->get_template_vars('journal');
        $citation = $mgr->get_template_vars('citationPlugin');
        // Native format only; do not intercept unrelated templates or unpublished items.
        if (!($citation instanceof CitationPlugin) || $citation->getPluginPath() !== 'plugins/citationFormats/'.$format ||
            !($article instanceof PublishedArticle) || !($issue instanceof Issue) || !($journal instanceof Journal)) return false;
        $cid = (int)$journal->getId();
        $request = Application::getRequest();
        $context = $request ? $request->getContext() : null;
        if (!$context || (int)$context->getId() !== $cid || !$cid || !$journal->getEnabled() ||
            (int)$article->getContextId() !== $cid || (int)$issue->getJournalId() !== $cid ||
            (int)$article->getIssueId() !== (int)$issue->getId() || !$issue->getPublished() ||
            (int)$article->getStatus() !== STATUS_PUBLISHED || !$this->plugin->getEnabled($cid)) return false;
        if (!ArkCitationBridge::enabled($this->plugin->getSetting($cid, 'citeWithArk'), true)) return false;
        try {
            $ark = $this->plugin->getStoredPubIdNormalized($article);
            if (!$ark) return false;
            $url = $this->plugin->getResolvingURL($cid, $ark);
            if (!ArkCitationBridge::safeUrl($url) || strpbrk($url, "{}\\") !== false) return false;
        } catch (Exception $e) {
            error_log('[Simple ARK native citation] Unable to obtain ARK URL.');
            return false;
        }
        // Keep the native Smarty callback name: compiled Smarty 2 templates call
        // ->smartyUrl on the registered callback object, including cached compilations.
        if (!isset($mgr->_plugins['function']['url'][0]) || !is_array($mgr->_plugins['function']['url'][0]) ||
            $mgr->_plugins['function']['url'][0][1] !== 'smartyUrl' || !is_callable($mgr->_plugins['function']['url'][0])) return false;
        $originalUrl = $mgr->_plugins['function']['url'];
        $oldArticleUrl = $mgr->get_template_vars('articleUrl');
        $hadArticleUrl = array_key_exists('articleUrl', $mgr->get_template_vars());
        $oldCaching = $mgr->caching;
        $doi = (string)$article->getStoredPubId('doi');
        $doiUrl = ArkCitationBridge::doiUrl($doi);
        $both = ArkCitationBridge::enabled($this->plugin->getSetting($cid, 'citeWithArkAndDoi')) && $doiUrl !== '';
        // Only a temporary copy is changed; native DOI metadata is untouched.
        $copy = clone $article;
        // Unset before assigning to detach any reference held by the original.
        $copy->setStoredPubId('doi', null);
        if ($both) $copy->setStoredPubId('doi', substr($doiUrl, strlen('https://doi.org/')));
        $this->rendering = true;
        $this->nativeUrl = $originalUrl[0];
        $this->url = $url;
        $this->articleId = (string)$article->getBestArticleId();
        $this->raw = in_array($format, array('endNote','proCite','refMan'), true);
        try {
            $mgr->assign('article', $copy);
            $mgr->_plugins['function']['url'][0] = array($this, 'smartyUrl');
            $mgr->caching = 0;
            $output = $mgr->fetch($args[1], null, $args[3]);
        } finally {
            $mgr->assign('article', $article);
            if ($hadArticleUrl) $mgr->assign('articleUrl', $oldArticleUrl);
            else $mgr->clear_assign('articleUrl');
            $mgr->_plugins['function']['url'] = $originalUrl;
            $mgr->caching = $oldCaching;
            $this->rendering = false;
            $this->nativeUrl = null;
            $this->url = '';
            $this->articleId = '';
            $this->raw = false;
        }
        // The three older human-readable formats never emit a URL or DOI.
        // APA emits either DOI OR URL, so append the ARK when both are selected.
        if (in_array($format, array('cbe','mla','turabian'), true)) {
            $output = rtrim($output).($both ? ' '.self::link($doiUrl) : '').' '.self::link($url);
        } elseif ($format === 'apa' && $both) {
            $output = rtrim($output).' '.self::link($url);
        }
        // Smarty 2 consumes the newline immediately following {/if} in the
        // stock Reference Manager template. Separate its DOI tag from JF when
        // the retained DOI would otherwise be appended to the journal line.
        if ($format === 'refMan' && $both) {
            $suffix = 'DO  - '.ArkCitationBridge::e(substr($doiUrl, strlen('https://doi.org/')));
            $pattern = '~^(JF  - [^\r\n]*?)('.preg_quote($suffix, '~').')(?=\r?$)~m';
            $fixed = preg_replace($pattern, '$1'."\n".'$2', $output, 1);
            if ($fixed !== null) $output = $fixed;
        }
        $args[4] = $output;
        return true;
    }

    /** Replace only the URL of the article currently being cited, while the
     * native citation template renders. All other URL requests are delegated. */
    public function smartyUrl($params, $smarty) {
        if ($this->rendering && isset($params['page'], $params['op'], $params['path']) &&
            $params['page'] === 'article' && $params['op'] === 'view' &&
            !isset($params['context']) && !isset($params['journal'])) {
            $path = (array)$params['path'];
            if (isset($path[0]) && (string)$path[0] === $this->articleId) {
                // Download formats are plain text; HTML/textarea formats escape.
                return ($this->raw || (isset($params['escape']) && !$params['escape'])) ? $this->url : ArkCitationBridge::e($this->url);
            }
        }
        return call_user_func($this->nativeUrl, $params, $smarty);
    }

    private static function link($url) {
        $e = ArkCitationBridge::e($url);
        return '<a href="'.$e.'">'.$e.'</a>';
    }
}
