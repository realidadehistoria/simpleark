<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;
/** Copyright (c) 2026 Ismael Cáceres-Correa. AGPL-3.0-only. */
use APP\core\Application;
use Illuminate\Support\Facades\DB;
final class ArkOmpResolver {
    public function __construct(private $plugin) {}
    public static function key(string $ark): string { return str_replace('-', '', preg_replace('~^ark:/?~i','ark:',$ark)); }
    /** Preserve the requested version if it exists; otherwise latest eligible member of this family. */
    public static function choose(array $rows,?int $version): ?object {
        if (!$rows) return null;
        usort($rows,fn($a,$b)=>[(int)$b->version,(int)$b->publication_id]<=>[(int)$a->version,(int)$a->publication_id]);
        if ($version!==null) foreach($rows as $r) if((int)$r->version===$version) return $r;
        return $rows[0];
    }
    private function books(int $cid,bool $public=true) {
        return DB::table('publications as p')->join('submissions as s','s.submission_id','=','p.submission_id')
            ->leftJoin('publication_settings as a',function($j){$j->on('a.publication_id','=','p.publication_id')->where('a.setting_name','pub-id::ark')->where('a.locale','');})
            ->where('s.context_id',$cid)->when($public,fn($q)=>$q->where('p.status',3)->where('s.status',3));
    }
    private function chapters(int $cid,bool $public=true) {
        return DB::table('submission_chapters as c')->join('publications as p','p.publication_id','=','c.publication_id')->join('submissions as s','s.submission_id','=','p.submission_id')
            ->leftJoin('dois as cd',function($j){$j->on('cd.doi_id','=','c.doi_id')->on('cd.context_id','=','s.context_id');})
            ->leftJoin('submission_chapter_settings as visible',function($j){$j->on('visible.chapter_id','=','c.chapter_id')->where('visible.setting_name','isPageEnabled');})
            ->leftJoin('submission_chapter_settings as a',function($j){$j->on('a.chapter_id','=','c.chapter_id')->where('a.setting_name','pub-id::ark')->where('a.locale','');})
            ->where('s.context_id',$cid)->when($public,fn($q)=>$q->where('p.status',3)->where('s.status',3)->where(function($v){$v->where('visible.setting_value','1')->orWhere(function($d){$d->whereNotNull('cd.doi')->where('cd.doi','<>','');});}));
    }
    public function resolve($ark,$request,&$resource=null): ?string {
        $resource=null; $ctx=$request?$request->getContext():null; $cid=$ctx?(int)$ctx->getId():0;
        if (!$cid || !$this->plugin->getEnabled($cid)) return null;
        $ark=$this->plugin->normalizeArk(rawurldecode((string)$ark));
        if (strlen($ark)>2048 || !$this->plugin->validatePubId($ark)) return null;
        $prefix=rtrim((string)$this->plugin->getSetting($cid,'arkPrefix'),'/');
        if (in_array(rtrim(self::key($ark),'/'),[self::key($prefix).'/status',self::key($prefix).'/servicestatus'],true)) return $request->getDispatcher()->url($request,ROUTE_PAGE,$ctx->getPath(),'simpleark','status');
        $candidates=ArkQualifierResolver::candidates($ark); if(!$candidates) return null;
        $fields=['p.publication_id','p.version','s.submission_id','s.current_publication_id','s.locale','p.status as publication_status','s.status as submission_status','a.setting_value as ark'];
        $books=$this->books($cid,false)->whereIn(DB::raw("REPLACE(LOWER(TRIM(a.setting_value)), '-', '')"),ArkQualifierResolver::lookupKeys($candidates))->get($fields);
        $chapters=$this->chapters($cid,false)->whereIn(DB::raw("REPLACE(LOWER(TRIM(a.setting_value)), '-', '')"),ArkQualifierResolver::lookupKeys($candidates))->get(array_merge($fields,['c.chapter_id','c.source_chapter_id','visible.setting_value as visible','cd.doi as chapter_doi']));
        $row=null; $type=null; $suffix='';
        foreach($candidates as $key=>$rest) {
            $matches=[];
            foreach([['monograph',$books],['chapter',$chapters]] as [$kind,$rows]) foreach($rows as $r) if(strcasecmp(self::key((string)$r->ark),self::key($key))===0) $matches[]=[$kind,$r];
            if(!$matches) continue;
            $owners=[];
            foreach ($matches as [$kind,$r]) {
                $owner=$kind.':'.(int)$r->submission_id;
                if ($kind==='chapter') $owner.=':'.(int)($r->source_chapter_id?:$r->chapter_id);
                $owners[$owner]=true;
            }
            if(count($owners)>1) return null;
            $matches=array_values(array_filter($matches,fn($m)=>(int)$m[1]->publication_status===3 && (int)$m[1]->submission_status===3 && ($m[0]!=='chapter'||((string)$m[1]->visible==='1'||trim((string)($m[1]->chapter_doi??''))!==''))));
            if(!$matches)return null;
            // Legacy duplicate identifiers prefer current public version; never choose a different object by ordinal.
            usort($matches,fn($a,$b)=>[(int)($b[1]->publication_id==$b[1]->current_publication_id),(int)$b[1]->version,(int)$b[1]->publication_id]<=>[(int)($a[1]->publication_id==$a[1]->current_publication_id),(int)$a[1]->version,(int)$a[1]->publication_id]);
            [$type,$row]=$matches[0]; $suffix=$rest; break;
        }
        if(!$row) return null;
        $parsed=ArkQualifierResolver::parse($suffix); $selected=$row; $source=$type==='chapter'?(int)($row->source_chapter_id?:$row->chapter_id):0;
        $sid=(int)$row->submission_id;
        $operation=ArkQualifierResolver::operation(ArkQualifierResolver::requestQuery()); $family=[];
        if($parsed['version']!==null || in_array($operation,['versions','all'],true)) {
            $query=($type==='chapter'?$this->chapters($cid):$this->books($cid))->where('p.submission_id',$sid);
            $cols=$fields;
            if($type==='chapter') {$query->whereRaw('COALESCE(NULLIF(c.source_chapter_id,0),c.chapter_id) = ?',[$source]); $cols=array_merge($cols,['c.chapter_id','c.source_chapter_id']);}
            $family=[];foreach($query->get($cols) as $r)$family[]=$r;
            if($parsed['version']!==null) $selected=ArkQualifierResolver::chooseVersion($family,$parsed['version'],(int)$row->version,(int)$row->current_publication_id); if(!$selected) return null;
        }
        $pid=(int)$selected->publication_id; $version=(int)$selected->version;
        $canonicalArk=(string)$selected->ark;
        if(!$canonicalArk || ($parsed['version']!==null && self::key($canonicalArk)===self::key((string)$row->ark) && $pid!==(int)$row->publication_id)) $canonicalArk=(string)$row->ark.'.'.$version;
        $primary=(string)$ctx->getPrimaryLocale(); $locales=(array)$ctx->getSupportedLocales();
        $locale=ArkQualifierResolver::uiLocale($parsed['language'],(array_is_list($locales)?$locales:array_keys($locales)),$primary);
        $target=$this->plugin->ompVersionUrl($cid,$type,$sid,$source,$pid,$locale);
        $chapterId=$type==='chapter'?(int)$selected->chapter_id:0;
        $representations=[];
        if($parsed['selectors'] || in_array($operation,['all','formats','languages'],true)) $target=$this->representation($request,$ctx,$selected,$chapterId,$parsed,$locale,$representations)??$target;
        $resource=['page'=>$type,'id'=>$sid,'publicationId'=>$pid,'chapterId'=>$chapterId,'sourceChapterId'=>$source,'ark'=>$canonicalArk,'version'=>$version,'requestedVersion'=>$parsed['version'],'dynamic'=>true,'language'=>$locale];
        $resource['anchorArk']=(string)$row->ark;
        if(in_array($operation,['versions','all'],true)) $resource['versions']=ArkQualifierResolver::versionInventory($family,(string)$row->ark);
        if(is_int($parsed['version']) && $version!==$parsed['version']) $resource['versionFallback']=true;
        $resource['representations']=$representations;
        if($type==='chapter' && in_array($operation,['partof','all'],true)) {
            $parent=$this->books($cid)->where('p.publication_id',$pid)->where('s.submission_id',$sid)->first(['a.setting_value as ark']);
            if($parent) $resource['partof']=['type'=>'monograph','ark'=>$parent->ark?:null,'version'=>$version,'url'=>$this->plugin->ompVersionUrl($cid,'monograph',$sid,0,$pid,$locale)];
        }
        if($type==='monograph' && in_array($operation,['partof','all'],true)) {
            $seriesId=(int)$this->books($cid)->where('p.publication_id',$pid)->where('s.submission_id',$sid)->value('p.series_id');
            if($seriesId && DB::table('series')->where('series_id',$seriesId)->where('press_id',$cid)->exists()) {
                $series=\APP\facades\Repo::section()->get($seriesId,$cid);
                if($series && $series->getPath()) $resource['partof']=['type'=>'series','ark'=>null,'title'=>trim($series->getLocalizedFullTitle()),'url'=>$request->getDispatcher()->url($request,ROUTE_PAGE,$ctx->getPath(),'catalog','series',[$series->getPath()])];
            }
        }
        return $target;
    }
    /** OMP stores a chapter association on the file, not on its publication format. */
    private function representation($request,$ctx,object $row,int $chapterId,array $parsed,?string $locale,array &$inventory): ?string {
        $formats=DB::table('publication_formats')->where('publication_id',(int)$row->publication_id)->where('is_available',1)->where('is_approved',1)->where('physical_format',0)->orderBy('seq')->orderBy('publication_format_id')->get();
        $rows=[]; $targets=[]; $index=0; $primary=(string)$row->locale;
        foreach($formats as $f) {
            $fid=(int)$f->publication_format_id;
            if($f->remote_url) {
                // A remote format belongs to the book; OMP has no chapter-specific remote URL here.
                if($chapterId || !ArkCitationBridge::safeUrl((string)$f->remote_url)) continue;
                $mime=self::remoteMime((string)$f->remote_url,(string)$f->product_form_detail_code,DB::table('publication_format_settings')->where('publication_format_id',$fid)->where('setting_name','name')->pluck('setting_value')->all());
                if(!$mime) continue;
                // No reliable remote content language: do not claim a language-specific file.
                $rows[]=(object)['galley_id'=>++$index,'locale'=>'','mime'=>$mime,'seq'=>$f->seq,'url_path'=>$f->url_path]; $targets[$index]=(string)$f->remote_url;
                continue;
            }
            $files=DB::table('submission_files as sf')->join('files as file','file.file_id','=','sf.file_id')
                ->leftJoin('submission_file_settings as ch',function($j){$j->on('ch.submission_file_id','=','sf.submission_file_id')->where('ch.setting_name','chapterId');})
                ->where('sf.submission_id',(int)$row->submission_id)->where('sf.assoc_type',Application::ASSOC_TYPE_PUBLICATION_FORMAT)->where('sf.assoc_id',$fid)->whereNotNull('sf.direct_sales_price');
            if($chapterId) $files->where('ch.setting_value',(string)$chapterId); else $files->where(function($q){$q->whereNull('ch.setting_value')->orWhere('ch.setting_value','')->orWhere('ch.setting_value','0');});
            foreach($files->orderBy('sf.submission_file_id')->get(['sf.submission_file_id','file.mimetype']) as $file) {
                // File-name translations do not establish document language. Only a single
                // explicit language setting is used; otherwise fall back for explicit language.
                $fileLocale=DB::table('submission_file_settings')->where('submission_file_id',(int)$file->submission_file_id)->where('setting_name','locale')->value('setting_value')?:'';
                $rows[]=(object)['galley_id'=>++$index,'locale'=>$fileLocale,'mime'=>$file->mimetype,'seq'=>$f->seq,'url_path'=>$f->url_path];
                $targets[$index]=$this->plugin->ensureCanonicalContextLocaleUrl((string)$request->getDispatcher()->url($request,ROUTE_PAGE,$ctx->getPath(),'catalog','view',[(int)$row->submission_id,'version',(int)$row->publication_id,$fid,(int)$file->submission_file_id],null,null,false,$locale?:$ctx->getPrimaryLocale()),$ctx);
            }
        }
        $inventory=ArkQualifierResolver::representationInventory($rows);
        $chosen=ArkQualifierResolver::selectGalley($parsed,$rows,$primary);
        return $chosen!==null?($targets[$chosen]??null):null;
    }
    public static function remoteMime(string $url,string $detail,array $labels): ?string {
        $map=['pdf'=>'application/pdf','epub'=>'application/epub+zip','xml'=>'application/xml','html'=>'text/html','htm'=>'text/html'];
        $ext=strtolower(pathinfo((string)parse_url($url,PHP_URL_PATH),PATHINFO_EXTENSION));
        if(isset($map[$ext]))return $map[$ext];
        if(isset(['E101'=>'application/epub+zip','E107'=>'application/pdf'][$detail]))return ['E101'=>'application/epub+zip','E107'=>'application/pdf'][$detail];
        $found=[];foreach($labels as $l){$k=strtolower(trim((string)$l)); if(isset($map[$k]))$found[$map[$k]]=true;}
        return count($found)===1?array_key_first($found):null;
    }
}
