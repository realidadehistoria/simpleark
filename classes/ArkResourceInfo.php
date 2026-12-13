<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
use APP\facades\Repo;
use APP\submission\Submission;

final class ArkResourceInfo {
    public const CSL='application/vnd.citationstyles.csl+json';
    public function __construct(private $plugin,private $request,private array $resource,private string $target) {}
    public static function format($explicit,string $accept): ?string {
        $formats=['html'=>'text/html','csl-json'=>self::CSL,'json'=>'application/json','ris'=>'application/x-research-info-systems','bibtex'=>'application/x-bibtex','erc'=>'text/plain','erc-support'=>'text/plain'];
        if ($explicit!==null && $explicit!=='') return is_string($explicit)&&isset($formats[strtolower($explicit)])?strtolower($explicit):null;
        if ($accept==='') return 'html';
        $choices=[];
        foreach(explode(',',$accept) as $item) {
            $pieces=explode(';',$item); $mime=strtolower(trim(array_shift($pieces))); $q=1.0;
            foreach($pieces as $p) if(preg_match('/^\s*q\s*=\s*([0-9.]+)\s*$/i',$p,$m)) $q=(float)$m[1];
            if ($q<=0 || $q>1) continue;
            $match=array_search($mime,$formats,true);
            if ($mime==='application/ris') $match='ris';
            if ($mime==='text/bibliography') $match='bibtex';
            if ($mime==='*/*'||$mime==='text/*') $match='html';
            if ($match!==false) $choices[]=['format'=>$match,'q'=>$q];
        }
        usort($choices,fn($a,$b)=>$b['q']<=>$a['q']); return $choices[0]['format']??null;
    }
    private static function plain($value): string { return is_scalar($value)?trim(html_entity_decode(strip_tags((string)$value),ENT_QUOTES|ENT_HTML5,'UTF-8')):''; }
    public static function normalize(object $data,string $ark,string $url,string $language=''): array {
        $out=['id'=>$ark,'type'=>'article'];
        $allowed=['title','container-title','container-title-short','collection-title','publisher','publisher-place','volume','issue','page','edition','abstract','DOI','ISSN','ISBN','number','genre','language','keyword','version'];
        foreach($allowed as $key) if(isset($data->$key)&&($v=self::plain($data->$key))!=='') $out[$key]=$v;
        if (isset($data->type) && in_array($data->type,['article-journal','article','book','chapter','periodical'],true)) $out['type']=$data->type;
        if ($language!=='') $out['language']=str_replace('_','-',$language);
        foreach(['author','editor','translator','collection-editor'] as $key) if (is_array($data->$key??null)) {
            $names=[]; foreach($data->$key as $name) { $n=[]; foreach(['family','given','literal','suffix','non-dropping-particle','dropping-particle'] as $field) if(($v=self::plain(((array)$name)[$field]??''))!=='') $n[$field]=$v; if($n) $names[]=$n; } if($names) $out[$key]=$names;
        }
        foreach(['issued','accessed','original-date'] as $key) {
            $date=(array)($data->$key??[]); $raw=(string)($date['raw']??'');
            if(preg_match('/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/D',$raw,$m)) { $parts=[(int)$m[1]]; if(!empty($m[2]))$parts[]=(int)$m[2]; if(!empty($m[3]))$parts[]=(int)$m[3]; $out[$key]=['date-parts'=>[$parts]]; }
            elseif(isset($date['date-parts'])&&is_array($date['date-parts'])) $out[$key]=['date-parts'=>$date['date-parts']];
        }
        if(!empty($data->keywords)&&is_array($data->keywords)) $out['keyword']=implode('; ',array_filter(array_map([self::class,'plain'],$data->keywords)));
        $out['URL']=$url;
        return $out;
    }
    public static function erc(array $meta, ?array $policy=null): string {
        return ArkErc::render($meta,$policy);
    }
    public function build(string $format,$style): ?array {
        $ctx=$this->request->getContext(); $cid=(int)$ctx->getId();
        $ark=$this->resource['ark']; $url=$this->plugin->getResolvingURL($cid,$ark);
        if(!ArkCitationBridge::safeUrl($url)) return null;
        $data=new \stdClass(); $citation=''; $styles=[]; $downloads=[]; $selected=''; $csl=null; $submission=null; $pub=null; $issue=null;
        if($this->resource['page']!=='preprint') return null;
        $submission=Repo::submission()->get($this->resource['id'],$cid);
        if(!$submission || (int)$submission->getData('contextId')!==$cid || (int)$submission->getData('status')!==Submission::STATUS_PUBLISHED) return null;
        foreach ($submission->getData('publications')??[] as $candidate) {
            if ((int)$candidate->getId()===(int)$this->resource['publicationId']) { $pub=$candidate; break; }
        }
        if (!$pub) {
            $candidate=Repo::publication()->get((int)$this->resource['publicationId']);
            if ($candidate && (int)$candidate->getData('submissionId')===(int)$submission->getId()) $pub=$candidate;
        }
        if (!$pub || (int)$pub->getData('status')!==Submission::STATUS_PUBLISHED) return null;
            try {
                $csl=ArkCitationBridge::csl($cid);
                if($csl) {
                    $styles=array_values(array_filter($csl->getEnabledCitationStyles($cid),fn($s)=>$s['id']!=='simpleark-inline-output'));
                    $downloads=array_values($csl->getEnabledCitationDownloads($cid));
                    $ids=array_column($styles,'id'); $primary=$csl->getPrimaryStyleName($cid);
                    if(!in_array($primary,$ids,true) && $primary!=='simpleark-inline-output') { $config=$csl->getCitationStyleConfig($primary); if($config) {$styles[]=$config;$ids[]=$primary;} }
                    $selected=is_string($style)&&in_array($style,$ids,true)?$style:(in_array($primary,$ids,true)?$primary:($ids[0]??'apa'));
                    $bridge=$this->plugin->citationBridge();
                    try { $citation=$bridge->render($csl,$this->request,$submission,$pub,$selected,$ark); }
                    finally { $data=$bridge->take()??$data; }
                }
            } catch(\Throwable $e) { error_log('[Simple ARK info] '.get_class($e).': '.$e->getMessage()); $citation=''; }
        // Native publication metadata is sufficient even with CSL disabled.
        $data->type='article'; $data->title??=$pub->getLocalizedFullTitle(); $data->{'container-title'}??=$ctx->getLocalizedName();
        $data->abstract??=$pub->getLocalizedData('abstract');
        $data->version=(string)$this->resource['version'];
        if(!isset($data->issued) && ($d=$pub->getData('datePublished'))) $data->issued=(object)['raw'=>$d];
        if (!isset($data->DOI) && method_exists($pub,'getDoi')) $data->DOI=$pub->getDoi();
        if(!isset($data->author)) { $data->author=[]; foreach($pub->getData('authors')??[] as $a) $data->author[]=(object)['family'=>$a->getLocalizedFamilyName(),'given'=>$a->getLocalizedGivenName()]; }
        $language=(string)$submission->getData('locale');
        if (in_array($format,['erc','erc-support'],true)) {
            // Select an actual compatible localized title, not merely the UI language.
            $wanted=ArkQualifierResolver::parse((string)($this->resource['suffix']??''))['language'];
            if ($pub && $wanted!==null) {
                $titles=$pub->getData('title'); $best=null; $rank=null;
                if(is_array($titles)) foreach($titles as $loc=>$title) {
                    if(!is_string($loc)||!is_string($title)||trim($title)==='')continue;
                    $r=ArkQualifierResolver::languageRank($wanted,$loc);
                    if($r!==null&&($rank===null||$r<$rank)){$best=$loc;$rank=$r;}
                }
                if($best!==null){$data->title=$pub->getLocalizedFullTitle($best);$language=$best;}
            }
            $issued=(array)($data->issued??[]);
            if (isset($issued['raw']) && is_string($issued['raw']) && preg_match('/^(\d{4}-\d{2}-\d{2})[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?$/D',$issued['raw'],$m)) $data->issued=(object)['raw'=>$m[1]];
        }
        $meta=self::normalize($data,$ark,$url,$language);
        if(isset($meta['DOI'])) { $doiUrl=ArkCitationBridge::doiUrl($meta['DOI']); if($doiUrl!=='') $meta['DOI']=substr($doiUrl,16); else unset($meta['DOI']); }
        $download=null;
        if(in_array($format,['ris','bibtex'],true) && $csl && $submission && in_array($format,array_column($downloads,'id'),true)) {
            try { $bridge=$this->plugin->citationBridge(); try { $download=$bridge->render($csl,$this->request,$submission,$pub,$format,$ark); } finally { $bridge->take(); } $download=trim(\PKP\core\PKPString::html2text($download)); $download=str_replace('\\n',"\n",$download); }
            catch(\Throwable $e){ $download=null; }
        }
        if (!$csl || !$submission) $downloads=[];
        $policy=in_array($format,['html','json','erc-support'],true)?ArkNaanPolicy::lookup($ark):[];
        return ['meta'=>$meta,'citation'=>$citation,'styles'=>$styles,'downloads'=>$downloads,'selected'=>$selected,'policy'=>$policy,'download'=>$download,'target'=>$this->target,'requestedArk'=>$this->resource['requestedArk']??$ark];
    }
}
