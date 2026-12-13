<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. SPDX-License-Identifier: GPL-2.0-only */
final class ArkResolverQuery {
    public static function data( $resource, $operation, $requestedArk, $target, $uiLocales) {
        $data=['operation'=>$operation,'requestedArk'=>$requestedArk,'ark'=>$resource['ark'],'type'=>$resource['page'],'target'=>$target];
        if(isset($resource['version'])) $data['version']=$resource['version'];
        if(isset($resource['requestedVersion'])) $data['requestedVersion']=$resource['requestedVersion'];
        if(!empty($resource['versionFallback'])) $data['versionFallback']=true;
        $reps=(isset($resource['representations']) ? $resource['representations'] : []);
        if($operation==='versions') $data['versionsUnavailable']=true;
        if(in_array($operation,['all','formats'],true)) $data['representations']=$reps;
        if(in_array($operation,['all','languages'],true)) {
            $data['languages']=array_values(array_unique(array_filter(array_column($reps,'language'))));sort($data['languages']);
            if(!(array_values($uiLocales) === $uiLocales)) $uiLocales=array_keys($uiLocales);
            $data['uiLanguages']=array_values(array_filter(array_unique(array_map(function($l){return ArkQualifierResolver::language((string)$l);},$uiLocales))));sort($data['uiLanguages']);
        }
        if(in_array($operation,['all','partof'],true)) $data['partof']=(isset($resource['partof']) ? $resource['partof'] : null);
        if($operation==='all') {
            $data['inflexions']=['?','??','info','cite','all','formats','languages'];
            if(isset($resource['version'])) $data['inflexions'][]='versions';
            if(!empty($resource['partof'])) $data['inflexions'][]='partof';
        }
        return $data;
    }
    public static function wantsJson( $query, $accept) {
        if(isset($query['format']) && is_string($query['format'])) return strtolower($query['format'])==='json';
        return ArkResourceInfo::format(null,$accept)==='json';
    }
}
