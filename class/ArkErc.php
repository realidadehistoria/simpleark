<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. SPDX-License-Identifier: AGPL-3.0-only */
/** On-demand ANVL/Dublin Kernel serialization. No per-resource files. */
final class ArkErc {
    private const MISSING = '(:unav)';
    private static function literal($value): string {
        if (!is_scalar($value)) return self::MISSING;
        $value=trim(preg_replace('/[\x00-\x20\x7f]+/', ' ', (string)$value) ?? '');
        if ($value==='') return self::MISSING;
        // Kernel structural characters, not URL percent-encoding. Protect existing percent sequences first.
        $value=strtr($value,['%'=>'%pe',';'=>'%sc','|'=>'%vb','(='=>'%op=','(:'=>'%op:']);
        if ($value[0]===',') $value='%co'.substr($value,1);
        // A final comma is an inversion marker. Do not turn literal punctuation into a sort instruction.
        if (substr($value,-1)===',') $value=substr($value,0,-1).'%co';
        return $value;
    }
    public static function date(array $parts): string {
        if (!$parts || !is_scalar($parts[0]??null) || !preg_match('/^[0-9]{1,4}$/D',(string)$parts[0])) return self::MISSING;
        $y=(int)$parts[0]; if($y<1) return self::MISSING;
        $year=sprintf('%04d',$y);
        if(!isset($parts[1])) return $year;
        if(!is_scalar($parts[1])||!preg_match('/^[0-9]{1,2}$/D',(string)$parts[1])) return $year;
        $m=(int)$parts[1]; if($m<1||$m>12) return $year;
        $d=$parts[2]??0;
        if(!is_scalar($d)||!preg_match('/^[0-9]{1,2}$/D',(string)$d)||!checkdate($m,(int)$d,$y)) $d=0;
        return sprintf('%04d%02d%02d',$y,$m,(int)$d);
    }
    public static function describe(array $meta): string {
        $names=[];
        foreach (['author','editor'] as $role) {
            foreach($meta[$role]??[] as $a) {
                if(!is_array($a))continue;
                $literal=trim((string)($a['literal']??''));
                if($literal!=='') {$names[]=self::literal($literal);continue;}
                $family=trim(implode(' ',array_filter([$a['non-dropping-particle']??'', $a['family']??'', $a['suffix']??''])));
                $given=trim(implode(' ',array_filter([$a['given']??'', $a['dropping-particle']??''])));
                $name=trim(implode(', ',array_filter([$family,$given])));
                if($name!=='') $names[]=self::literal($name);
            }
            if($names)break;
        }
        $who=$names?implode('; ',$names):self::literal($meta['publisher']??null);
        return "erc:\nwho: ".$who."\nwhat: ".self::literal($meta['title']??null)."\nwhen: ".self::date($meta['issued']['date-parts'][0]??[])."\nwhere: ".self::literal($meta['URL']??$meta['id']??null)."\n";
    }
    /** Manual ERC fields are literal; the identifier is always generated from the registered ARK. */
    public static function describeManual(array $fields, string $ark): string {
        return "erc:\nwho: ".self::literal($fields['who']??null)."\nwhat: ".self::literal($fields['what']??null)."\nwhen: ".self::literal($fields['when']??null)."\nwhere: ".self::literal($ark)."\n";
    }
    /** Registry policy values can start with Dublin Kernel controlled-value codes.
     * Only this field interprets such codes; bibliographic text remains literal. */
    private static function policyValue(string $value): string {
        $value=trim(preg_replace('/[\x00-\x20\x7f]+/', ' ', $value) ?? '');
        // The legacy registry spelling is an explicit unknown, not a commitment.
        if ($value==='(:unkn) unknown') return '(:unkn)';
        $codes=[];
        while (preg_match('/^\(:(unac|unal|unap|unas|unav|unkn|none|null|tba|etal|at)\)(?: |$)/D', $value, $m)) {
            $codes[]='(:'.$m[1].')';
            $value=ltrim(substr($value,strlen($m[0])));
        }
        if (!$codes) return self::literal($value);
        return implode(' ', $codes).($value===''?'':' '.self::literal($value));
    }
    /** The registry supplies NAAN assignment policy, not a separately verified preservation promise. */
    public static function support(array $policy): string {
        $values=[];
        foreach($policy['policy']??[] as $value) if(is_string($value)&&trim($value)!=='') $values[]=self::policyValue($value);
        $status=$policy['status']??'unavailable';
        $what=$values?implode('; ',$values):($status==='notReported'?'(:unav) No assignment policy reported by the registry':'(:unac) Registry policy unavailable');
        // A retrieval timestamp is not the modification date of the commitment.
        $note='NAAN assignment policy from the ARK Alliance registry; no additional maintenance commitment is inferred.';
        if($status==='stale')$note.=' Last retrieved policy; refresh unavailable.';
        return "erc-support:\nwho: ".self::literal($policy['authority']??null)."\nwhat: ".$what."\nwhen: ".self::MISSING."\nwhere: ".self::literal($policy['source']??null)."\nnote: ".self::literal($note)."\n";
    }
    public static function render(array $meta, ?array $policy=null): string {
        return self::describe($meta).($policy===null?'':self::support($policy))."\n";
    }
}
