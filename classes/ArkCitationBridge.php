<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;

/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
use APP\core\Application;
use APP\template\TemplateManager;
use PKP\plugins\PluginRegistry;

/** Interoperate with the installed CSL plugin; do not vendor or modify it. */
class ArkCitationBridge {
    private bool $nested = false;
    private ?int $captureId = null;
    private ?\stdClass $captured = null;
    private ?string $captureArk = null;
    private bool $rendering = false;
    private bool $captureFallbackRegistered = false;
    private const WRAPPER = 'simpleark-inline-output';
    public function __construct(private $plugin) {}

    /** Request-local diagnostic, no identifiers, metadata or credentials in the header. */
    public static function diagnostic(string $state): void {
        if (($_GET['simplearkdiag'] ?? null) === '1' && !headers_sent()) {
            header('X-Simple-ARK-CSL: '.$state, false);
        }
    }

    public static function csl($contextId) {
        $csl = PluginRegistry::getPlugin('generic', 'citationstylelanguageplugin');
        if (!$csl) {
            PluginRegistry::loadCategory('generic', true, (int)$contextId);
            $csl = PluginRegistry::getPlugin('generic', 'citationstylelanguageplugin');
        }
        return $csl && $csl->getEnabled($contextId) && method_exists($csl, 'getCitation') ? $csl : null;
    }
    public function capture(int $id, ?string $ark=null): void { $this->captureId = $id; $this->captured = null; $this->captureArk=$ark; }
    public function take(): ?\stdClass { $data=$this->captured; $this->captureId=null; $this->captured=null; $this->captureArk=null; return $data; }
    public static function enabled($setting, bool $default=false): bool {
        return $setting===null ? $default : in_array($setting, [true,1,'1','true','on'], true);
    }
    public function citation($hook, $args): bool {
        if (count($args) < 6) { self::diagnostic('unexpected-hook-arguments'); return false; }
        // Explicit references to the native hook's mutable arguments.
        $data =& $args[0]; $style =& $args[1];
        [, , $submission, $issue, $context, $publication] = $args;
        if (!$data instanceof \stdClass || !$submission) { self::diagnostic('invalid-citation-data'); return false; }
        if (!$publication || !$context || (int)$submission->getData('contextId') !== (int)$context->getId()) { self::diagnostic('missing-publication-or-context'); return false; }
        if ($this->captureId === (int)$publication->getId() && !$this->nested) {
            $this->captured = clone $data;
        }
        $contextId = (int)$context->getId();
        if (!$this->plugin->getEnabled($contextId) || !self::enabled($this->plugin->getSetting($contextId,'citeWithArk'),true)) { self::diagnostic('preference-disabled'); return false; }
        $ark = $this->captureId===(int)$publication->getId() && $this->captureArk ? $this->captureArk : $this->plugin->getStoredPubIdNormalized($publication);
        if (!$ark) { self::diagnostic('no-ark-on-publication'); return false; }
        $url = $this->plugin->getResolvingURL($contextId,$ark);
        if (!self::safeUrl($url)) { self::diagnostic('invalid-resolver-url'); return false; }
        $doi = (string)($data->DOI ?? '');
        $both = self::enabled($this->plugin->getSetting($contextId,'citeWithArkAndDoi'));
        $data->URL = $url;
        self::diagnostic('ark-applied');
        if (!$both || ($safeDoi = self::doiUrl($doi)) === '') unset($data->DOI);
        else $data->DOI = substr($safeDoi, strlen('https://doi.org/'));
        if ($this->nested || $this->rendering || $style===self::WRAPPER) return false;
        // BibTeX natively supports both fields. Other download formats are left
        // to their own implementation; RIS and HTML need an explicit extension.
        if ($style==='bibtex') return false;
        try {
            $csl = self::csl($contextId);
            if (!$csl) return false;
            $styles = array_column($csl->getCitationStyles(), 'id');
            if ($style!=='ris' && !in_array($style,$styles,true)) return false;
            // The supplied CSL version exposes its per-request style registry. Add the
            // private output adapter only at render time, not in its settings modal.
            if (!in_array(self::WRAPPER,$styles,true)) {
                if (!property_exists($csl,'_citationStyles')) return false;
                $csl->_citationStyles[]=['id'=>self::WRAPPER,'title'=>'Simple ARK (internal)','isEnabled'=>false,'useTemplate'=>$this->plugin->getTemplateResource('citationOutput.tpl')];
            }
            $request = Application::get()->getRequest();
            $this->nested = true;
            try { $rendered = $csl->getCitation($request,$submission,$style,$issue,$publication); }
            finally { $this->nested = false; }
            if ($rendered==='') return false;
            $completed = $style==='ris' ? self::completeRis($rendered,$url,$both?$doi:'') : self::completeHtml($rendered,$url,$both?$doi:'');
            // If CSL already emitted the requested identifiers, let the native
            // renderer complete its original call. No custom template is needed.
            if ($completed === $rendered) return false;
            TemplateManager::getManager($request)->assign('simpleArkCitationOutput',$completed);
            $style = self::WRAPPER;
        } catch (\Throwable $e) {
            // Native rendering remains available if an integration is unavailable.
            error_log('[Simple ARK citation] '.get_class($e).': '.$e->getMessage());
        }
        return false;
    }
    /** Render through the installed OPS CSL with the exact publication, without nested template substitution. */
    public function render($csl, $request, $submission, $publication, string $style, string $ark): string {
        $cid = (int)$request->getContext()->getId();
        $this->capture((int)$publication->getId(), $ark);
        $this->rendering = true;
        if (!$this->captureFallbackRegistered) {
            \PKP\plugins\Hook::add('CitationStyleLanguage::citation', function ($hook, $args) {
                if ($this->rendering && $this->captured === null && isset($args[5])
                    && (int)$args[5]->getId() === $this->captureId) {
                    return $this->citation($hook, $args);
                }
                return false;
            }, \PKP\plugins\Hook::SEQUENCE_LAST);
            $this->captureFallbackRegistered = true;
        }
        try {
            $result = $csl->getCitation($request, $submission, $style, null, $publication);
            $data = $this->captured;
            if ($data && self::enabled($this->plugin->getSetting($cid,'citeWithArk'),true)) {
                $url = $this->plugin->getResolvingURL($cid,$ark);
                $doi = self::enabled($this->plugin->getSetting($cid,'citeWithArkAndDoi')) ? (string)($data->DOI??'') : '';
                if ($result!=='' && self::safeUrl($url)) {
                    if ($style==='ris') $result=self::completeRis($result,$url,$doi);
                    elseif ($style!=='bibtex') $result=self::completeHtml($result,$url,$doi);
                }
            }
            return $result;
        } finally { $this->rendering=false; }
    }
    public static function safeUrl(string $url): bool {
        return (bool)filter_var($url,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)
            && !preg_match('/[\x00-\x20<>"\']/', $url);
    }
    public static function e(string $value): string { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    public static function doiUrl(string $doi): string {
        $doi = preg_replace('~^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)~i','',trim($doi));
        return preg_match('~^10\.\d{4,}/\S+$~',$doi) && self::safeUrl('https://doi.org/'.$doi) ? 'https://doi.org/'.$doi : '';
    }
    public static function completeHtml(string $html,string $arkUrl,string $doi): string {
        $plain = html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $links=[];
        foreach ([self::doiUrl($doi),$arkUrl] as $url) {
            if (!self::safeUrl($url)) continue;
            if (str_contains($plain,$url) || ($url!==$arkUrl && str_contains($plain,substr($url,16)))) continue;
            // DOI or ARK is appended inline inside the original entry, never a new paragraph.
            $links[]='<a href="'.self::e($url).'">'.self::e($url).'</a>';
        }
        if (!$links) return $html;
        $extra=' '.implode(' ',$links);
        // Standard citeproc output: one entry within a bibliography body. Insert
        // before the innermost trailing closing div, including right-inline layouts.
        if (preg_match('~(?:</div>\s*){2,}$~i',$html,$m,PREG_OFFSET_CAPTURE)) {
            return substr_replace($html,$extra,$m[0][1],0);
        }
        if (preg_match('~</(?:p|div)>\s*$~i',$html,$m,PREG_OFFSET_CAPTURE)) return substr_replace($html,$extra,$m[0][1],0);
        return rtrim($html).$extra;
    }
    public static function completeRis(string $ris,string $arkUrl,string $doi): string {
        $lines=[];
        if (self::doiUrl($doi)!=='' && !preg_match('/^DO  - /m',$ris)) $lines[]='DO  - '.substr(self::doiUrl($doi),16);
        if (!str_contains($ris,$arkUrl)) $lines[]='UR  - '.$arkUrl;
        if (!$lines) return $ris;
        return preg_replace('/^ER  -[^\r\n]*/m',implode("\n",$lines)."\n$0",$ris,1) ?? $ris;
    }
}
