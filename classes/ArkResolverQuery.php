<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;
/** Copyright (c) 2026 Ismael Cáceres-Correa. SPDX-License-Identifier: AGPL-3.0-only */
final class ArkResolverQuery {
    public static function data(array $resource,string $operation,string $requestedArk,string $target,array $uiLocales): array {
        $data=['operation'=>$operation,'requestedArk'=>$requestedArk,'ark'=>$resource['ark'],'type'=>$resource['page'],'target'=>$target];
        if(isset($resource['version'])) $data['version']=$resource['version'];
        if(isset($resource['requestedVersion'])) $data['requestedVersion']=$resource['requestedVersion'];
        if(!empty($resource['versionFallback'])) $data['versionFallback']=true;
        $reps=$resource['representations']??[];
        if($operation==='versions' || ($operation==='all' && isset($resource['version']))) $data['versions']=$resource['versions']??[];
        if(in_array($operation,['all','formats'],true)) $data['representations']=$reps;
        if(in_array($operation,['all','languages'],true)) {
            $data['languages']=array_values(array_unique(array_filter(array_column($reps,'language'))));sort($data['languages']);
            if(!(array_values($uiLocales) === $uiLocales)) $uiLocales=array_keys($uiLocales);
            $data['uiLanguages']=array_values(array_filter(array_unique(array_map(fn($l)=>ArkQualifierResolver::language((string)$l),$uiLocales))));sort($data['uiLanguages']);
        }
        if(in_array($operation,['all','partof'],true)) $data['partof']=$resource['partof']??null;
        if($operation==='all') {
            $data['inflexions']=['?','??','info','cite','all','formats','languages'];
            if(isset($resource['version'])) $data['inflexions'][]='versions';
            if(!empty($resource['partof'])) $data['inflexions'][]='partof';
        }
        return $data;
    }
    public static function wantsJson(array $query,string $accept): bool {
        if(isset($query['format']) && is_string($query['format'])) return strtolower($query['format'])==='json';
        return ArkResourceInfo::format(null,$accept)==='json';
    }
}
