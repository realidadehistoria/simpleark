<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
/** Interoperate with the installed CSL plugin; do not vendor or modify it. */
class ArkCitationBridge {
    private $nested = false;
    private $captureId = null;
    private $captured = null;
    private $captureArk = null;
    const WRAPPER = 'simpleark-inline-output';
    private $plugin;
    public function __construct($plugin) { $this->plugin = $plugin; }

    public static function csl($contextId) {
        $csl = PluginRegistry::getPlugin('generic', 'citationstylelanguageplugin');
        if (!$csl) {
            PluginRegistry::loadCategory('generic', true);
            $csl = PluginRegistry::getPlugin('generic', 'citationstylelanguageplugin');
        }
        return $csl && $csl->getEnabled($contextId) && method_exists($csl, 'getCitation') ? $csl : null;
    }
    public function capture( $id, $ark = null) { $this->captureId = $id; $this->captured = null; $this->captureArk = $ark; }
    public function take() { $data=$this->captured; $this->captureId=null; $this->captured=null; $this->captureArk=null; return $data; }
    public static function enabled($setting, $default=false) {
        return $setting===null ? $default : in_array($setting, [true,1,'1','true','on'], true);
    }
    public function citation($hook, $args) {
        list($data, $style, $submission, $issue, $context)= $args;
        $publication = $submission;
        // The native 3.1 CSL hook has five arguments and may omit DOI.
        if ($publication && !isset($data->DOI)) { $doi=$publication->getStoredPubId('doi'); if($doi) $data->DOI=$doi; }
        if (!$publication || !$context || (int)$submission->getContextId() !== (int)$context->getId()) return false;
        if ($this->captureId === (int)$publication->getId() && !$this->nested) {
            $this->captured = clone $data;
        }
        $contextId = (int)$context->getId();
        if (!$this->plugin->getEnabled($contextId) || !self::enabled($this->plugin->getSetting($contextId,'citeWithArk'),true)) return false;
        $ark = $this->captureId === (int)$publication->getId() && $this->captureArk !== null
            ? $this->captureArk : $this->plugin->getStoredPubIdNormalized($publication);
        if (!$ark) return false;
        $url = $this->plugin->getResolvingURL($contextId,$ark);
        if (!self::safeUrl($url)) return false;
        $doi = (string)((isset($data->DOI) ? $data->DOI : ''));
        $both = self::enabled($this->plugin->getSetting($contextId,'citeWithArkAndDoi'));
        $data->URL = $url;
        if (!$both || ($safeDoi = self::doiUrl($doi)) === '') unset($data->DOI);
        else $data->DOI = substr($safeDoi, strlen('https://doi.org/'));
        if ($this->nested || $style===self::WRAPPER) return false;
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
            $request = Application::getRequest();
            $this->nested = true;
            try { $rendered = $csl->getCitation($request,$submission,$style,$issue); }
            finally { $this->nested = false; }
            if ($rendered==='') return false;
            $rendered = $style==='ris' ? self::completeRis($rendered,$url,$both?$doi:'') : self::completeHtml($rendered,$url,$both?$doi:'');
            TemplateManager::getManager($request)->assign('simpleArkCitationOutput',$rendered);
            $args[1] = self::WRAPPER;
        } catch (\Exception $e) {
            // Native rendering remains available if an integration is unavailable.
            error_log('[Simple ARK citation] '.get_class($e).': '.$e->getMessage());
        }
        return false;
    }
    public static function safeUrl( $url) {
        return (bool)filter_var($url,FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)
            && !preg_match('/[\x00-\x20<>"\']/', $url);
    }
    public static function e( $value) { return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    public static function doiUrl( $doi) {
        $doi = preg_replace('~^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)~i','',trim($doi));
        return preg_match('~^10\.\d{4,}/\S+$~',$doi) && self::safeUrl('https://doi.org/'.$doi) ? 'https://doi.org/'.$doi : '';
    }
    public static function completeHtml( $html, $arkUrl, $doi) {
        $plain = html_entity_decode(strip_tags($html),ENT_QUOTES|ENT_HTML5,'UTF-8');
        $links=[];
        foreach ([self::doiUrl($doi),$arkUrl] as $url) {
            if (!self::safeUrl($url)) continue;
            if (ArkPhp56::contains($plain,$url) || ($url!==$arkUrl && ArkPhp56::contains($plain,substr($url,16)))) continue;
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
    public static function completeRis( $ris, $arkUrl, $doi) {
        $lines=[];
        if ($doi!=='' && !preg_match('/^DO  - /m',$ris)) $lines[]='DO  - '.preg_replace('/[\r\n]/','',$doi);
        if (!ArkPhp56::contains($ris,$arkUrl)) $lines[]='UR  - '.$arkUrl;
        if (!$lines) return $ris;
        return ArkPhp56::valueOr(preg_replace('/^ER  -[^\r\n]*/m',implode("\n",$lines)."\n$0",$ris,1), $ris);
    }
}
