<?php
/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. GPL-2.0-only. */
use ArkOjs30Database as DB;
final class ArkOjs2Admin {
    private static function e($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
    private static function t($v){return __('plugins.pubIds.simplearkpubid.'.$v);}
    private static function fields(){return array('enablePublicationArk','enableIssueArk','displayInIssueToc','showResolverCredit','showPublicArkHelp');}
    private static function sections($cid){return DB::table('sections')->where('journal_id',$cid)->orderBy('seq')->pluck('section_id');}
    public static function save($plugin,$request,$cid){
        if(!$plugin->checkAdminPost($request))throw new Exception('Unauthorized.');
        $values=array(); foreach(self::fields() as $k)$values[$k]=$request->getUserVar($k)==='1';
        foreach(array('arkPrefix','arkResolver','arkAssignmentMode','arkMintStyle','issueShoulder','arkAlphaCounter','arkNumCounter') as $k){$v=$request->getUserVar($k);if(!is_string($v))throw new Exception('Invalid setting: '.$k);$values[$k]=trim($v);}
        $values['arkPrefix']=preg_replace('/^ark:/i','ark:',rtrim($values['arkPrefix'],'/'));
        if(!preg_match('~^ark:/?[A-Za-z0-9]{1,32}$~D',$values['arkPrefix']))throw new Exception(self::t('manager.settings.arkPrefix.pattern'));
        if(!ArkCitationBridge::safeUrl($values['arkResolver'])||parse_url($values['arkResolver'],PHP_URL_QUERY)!==null||parse_url($values['arkResolver'],PHP_URL_FRAGMENT)!==null)throw new Exception('Invalid NMA URL.');
        if($plugin->isCaicytResolvingUrl($values['arkResolver'])&&!preg_match('/^ark:\/s[0-9]{7}[0-9xX]$/D',$values['arkPrefix']))throw new Exception(self::t('manager.settings.arkPrefix.pattern'));
        if(!in_array($values['arkAssignmentMode'],array('mint','manual','api'),true)||!in_array($values['arkMintStyle'],array('alphaSeq5cd','numSeq5cd','numRand5cd','opaqueRand7cc'),true))throw new Exception('Invalid assignment mode or mint style.');
        if($values['arkAssignmentMode']==='api'&&(!$plugin->hasApiToken($cid)||$values['arkPrefix']!==$plugin->getSetting($cid,'arkPrefix')))throw new Exception(self::t('manager.settings.api.connectionRequired'));
        foreach(array('arkAlphaCounter'=>2147483647,'arkNumCounter'=>99999) as $k=>$max){if(!ctype_digit($values[$k])||strlen($values[$k])>10||(float)$values[$k]>$max)throw new Exception('Invalid counter.');$values[$k]=(int)$values[$k];}
        $validShoulder=function($v){return is_string($v)&&($v===''||preg_match('/^[a-km-np-z]{1,2}[1-9]$/D',$v));};
        if(!$validShoulder($values['issueShoulder']))throw new Exception(self::t('manager.settings.shoulder.pattern'));
        $map=$request->getUserVar('sectionShoulders');$ids=self::sections($cid);if(!$ids&&$map===null)$map=array();
        if(!is_array($map)||count($map)!==count($ids))throw new Exception('Invalid section map.');
        foreach($ids as $id){if(!isset($map[$id])||!$validShoulder($map[$id]))throw new Exception(self::t('manager.settings.sectionShoulders.invalid'));}
        ArkInstallationGuard::acquire();
        // Do not keep an active remote mint configuration after changing its NAAN.
        if($plugin->hasApiToken($cid)&&$values['arkPrefix']!==$plugin->getSetting($cid,'arkPrefix')){$plugin->updateSetting($cid,'arkApiSecret','','string');}
        foreach($values as $k=>$v)$plugin->updateSetting($cid,$k,$v,is_bool($v)?'bool':(is_int($v)?'int':'string'));
        $plugin->updateSetting($cid,'sectionShoulders',ArkPhp56::encode((object)$map),'string');
    }
    private static function url($request,$plugin,$verb){return $request->url(null,'manager','plugin',array('pubIds',$plugin->getName(),$verb));}
    private static function form($r,$p,$verb,$token){return '<form method="post" action="'.self::e(self::url($r,$p,$verb)).'"><input type="hidden" name="arkCsrf" value="'.self::e($token).'" />';}
    private static function button($s){return '<p><button type="submit" class="button">'.self::e($s).'</button></p></form>';}
    private static function field($name,$label,$value,$type='text'){return '<p><label>'.self::e($label).' <input class="textField" type="'.self::e($type).'" name="'.self::e($name).'" value="'.self::e($value).'" /></label></p>';}
    private static function check($name,$label,$value){return '<p><label><input type="checkbox" name="'.self::e($name).'" value="1"'.($value?' checked="checked"':'').' /> '.self::e($label).'</label></p>';}
    private static function select($name,$label,$options,$current){$h='<p><label>'.self::e($label).' <select name="'.self::e($name).'">';foreach($options as $k=>$v)$h.='<option value="'.self::e($k).'"'.($k===$current?' selected="selected"':'').'>'.self::e($v).'</option>';return $h.'</select></label></p>';}
    public static function display($plugin,$request,$verb,$notice,$newToken){
        $j=$request->getContext();$cid=(int)$j->getId();$csrf=$plugin->adminToken($request);$enabled=$plugin->getEnabled($cid);
        $get=function($key,$default='')use($plugin,$cid){$v=$plugin->getSetting($cid,$key);return $v===null?$default:$v;};
        $es=substr(AppLocale::getLocale(),0,2)==='es';
        $label=function($spanish,$english)use($es){return $es?$spanish:$english;};
        $html='<p><a href="'.self::e($request->url(null,'manager','plugins',array('pubIds'))).'">'.self::e(__('manager.plugins')).'</a></p>';
        if($notice!=='')$html.='<p role="status"><strong>'.self::e($notice).'</strong></p>';
        $missing=array();
        try {
            $dao=DAORegistry::getDAO('VersionDAO');
            foreach(array('plugins.generic'=>'simplearkroutebridge','plugins.pubIds'=>'simplearkpubid') as $category=>$product){
                if(!$dao->getCurrentVersion($category,$product,true)) $missing[]=$product;
            }
            if($missing) $html.='<p role="alert"><strong>'.self::e($label('Registro de instalación incompleto. Instale los módulos mediante la interfaz de OJS o registre los paquetes ya copiados mediante el procedimiento de recuperación documentado. Las rutas públicas no funcionarán mientras falte ese registro.','Incomplete installation registry. Install the modules through OJS or register the copied packages using the documented recovery procedure. Public routes will not work until registered.')).'</strong> '.self::e(implode(', ',$missing)).'</p>';
        } catch(Exception $e){error_log('[Simple ARK OJS 2] Version registry: '.$e->getMessage());}

        if($newToken!=='')$html.='<p>'.self::e($label('Copia el token ahora; no se mostrará nuevamente.','Copy the token now; it will not be shown again.')).'</p><p><code>'.self::e($newToken).'</code></p>';
        if($verb==='enable'||$verb==='disable'||!$enabled){$action=$enabled?'disable':'enable';$html.=self::form($request,$plugin,$action,$csrf).self::button(__($enabled?'manager.plugins.disable':'manager.plugins.enable'));}
        else {
            $html.='<p class="simpleark2-navigation"><a href="#ark-basic">'.self::e(self::t('manager.settings.tabs.basic')).'</a> | <a href="#ark-shoulders">'.self::e(self::t('manager.settings.tabs.shoulders')).'</a> | <a href="#ark-assign">'.self::e($label('Asignación individual','Individual assignment')).'</a> | <a href="#ark-bulk">'.self::e(self::t('manager.settings.bulk.title')).'</a> | <a href="#ark-tsv">TSV</a> | <a href="#ark-api">API</a> | <a href="#ark-resolver">'.self::e($label('Resolvedor','Resolver')).'</a></p>';
            $html.='<h3 id="ark-basic">'.self::e(self::t('manager.settings.tabs.basic')).'</h3>'.self::form($request,$plugin,'settings',$csrf);
            $html.=self::field('arkPrefix',self::t('manager.settings.arkPrefix'),$get('arkPrefix')).self::field('arkResolver',$label('NMA / URL del resolvedor','NMA / resolver URL'),$get('arkResolver','https://n2t.net/'));
            $html.=self::check('enablePublicationArk',$label('Asignar ARK a artículos','Assign ARKs to articles'),$get('enablePublicationArk',true)).self::check('enableIssueArk',$label('Asignar ARK a números','Assign ARKs to issues'),$get('enableIssueArk',true));
            $html.=self::select('arkAssignmentMode',self::t('manager.settings.assignmentMode'),array('mint'=>$label('Acuñación local','Local minting'),'manual'=>$label('Asignación manual','Manual assignment'),'api'=>'API Simple ARK'),$get('arkAssignmentMode','mint'));
            $html.=self::select('arkMintStyle',self::t('manager.settings.mintStyle'),array('alphaSeq5cd'=>self::t('manager.settings.mintStyle.alphaSeq5cd'),'numSeq5cd'=>self::t('manager.settings.mintStyle.numSeq5cd'),'numRand5cd'=>self::t('manager.settings.mintStyle.numRand5cd'),'opaqueRand7cc'=>self::t('manager.settings.mintStyle.opaqueRand7cc')),$get('arkMintStyle','alphaSeq5cd'));
            $html.=self::field('arkAlphaCounter',$label('Contador alfanumérico','Alphanumeric counter'),$get('arkAlphaCounter',0)).self::field('arkNumCounter',$label('Contador numérico','Numeric counter'),$get('arkNumCounter',0));
            $html.='<h3 id="ark-shoulders">'.self::e(self::t('manager.settings.tabs.shoulders')).'</h3>';
            foreach(self::sections($cid) as $id){$sec=DAORegistry::getDAO('SectionDAO')->getSection((int)$id,$cid);if($sec)$html.=self::field('sectionShoulders['.$id.']',$sec->getLocalizedTitle(),$plugin->getSectionShoulderForUi($cid,$id));}
            $html.=self::field('issueShoulder',$label('Hombro de números','Issue shoulder'),$plugin->getEffectiveIssueShoulderForUi($cid,null));
            $html.=self::check('displayInIssueToc',$label('Mostrar ARK en tabla de contenidos','Show ARK in table of contents'),$get('displayInIssueToc',true));
            $html.=self::check('showResolverCredit',self::t('manager.settings.resolverCredit.title'),$get('showResolverCredit',false));
            $html.=self::check('showPublicArkHelp',self::t('publicHelp.settingDescription'),$get('showPublicArkHelp',false));
            // Native citation integration deferred.
            $html.=self::button(__('common.save'));
            $html.='<h3 id="ark-assign">'.self::e($label('Asignación individual','Individual assignment')).'</h3>'.self::form($request,$plugin,'assignOne',$csrf).self::select('arkObjectType',$label('Tipo de objeto','Object type'),array('article'=>$label('Artículo','Article'),'issue'=>$label('Número','Issue')),'article').self::field('arkObjectId',$label('ID interno','Internal ID'),'').self::field('arkManual',$label('ARK (solo modalidad manual)','ARK (manual mode only)'),'').self::button($label('Asignar ARK','Assign ARK'));
            $html.='<h3 id="ark-bulk">'.self::e(self::t('manager.settings.bulk.title')).'</h3><p>'.self::e(self::t('manager.settings.bulk.description')).'</p>';
            foreach(array('bulkAssign'=>'assign','bulkReassign'=>'reassign','bulkDelete'=>'delete') as $op=>$key){$html.=self::form($request,$plugin,$op,$csrf);if($key!=='assign')$html.=self::check('arkConfirm',$label('Confirmo esta operación destructiva','Confirm this destructive operation'),false);$html.=self::button(self::t('manager.settings.bulk.'.$key));}
            $html.='<h3 id="ark-tsv">TSV</h3><p>'.self::e(self::t('manager.settings.export.description')).'</p><p><a href="'.self::e(self::url($request,$plugin,'exportBindings')).'">'.self::e(self::t('manager.settings.downloadBindingsSimpleArk')).'</a></p>';
            try{$report=$plugin->getContextArkConflicts($cid);$html.='<p>'.self::e($label('Conflictos de identificadores','Identifier conflicts')).': '.(int)$report['count'].'</p>';}catch(Exception $e){$html.='<p>'.self::e(self::t('manager.settings.uniqueness.unavailable')).'</p>';}
            $html.='<h3 id="ark-api">Simple ARK API</h3><p>'.self::e($plugin->hasApiToken($cid)?self::t('manager.settings.api.connected'):self::t('manager.settings.api.inactive')).'</p>'.self::form($request,$plugin,'connectApi',$csrf).self::field('arkApiUrl','API URL',$get('arkApiUrl')).self::field('arkApiToken','Token','','password').self::button(self::t('manager.settings.api.connect'));
            $html.='<h3>JATS Studio API</h3><p><code>'.self::e($request->url($j->getPath(),'simpleark','api')).'</code></p><p>'.self::e($plugin->hasJatsToken($cid)?self::t('manager.settings.jats.active'):self::t('manager.settings.jats.inactive')).'</p>'.self::form($request,$plugin,'rotateJatsToken',$csrf).self::button(self::t('manager.settings.jats.create')).self::form($request,$plugin,'revokeJatsToken',$csrf).self::button(self::t('manager.settings.jats.revoke'));
            $html.='<h3 id="ark-resolver">'.self::e($label('Resolvedor y estado del servicio','Resolver and service status')).'</h3>';
            foreach(array('resolve'=>$label('Resolvedor','Resolver'),'status'=>$label('Estado del servicio','Service status')) as $op=>$text){$url=$request->url($j->getPath(),'simpleark',$op);$html.='<p><a href="'.self::e($url).'">'.self::e($text).'</a><br/><code>'.self::e($url).'</code></p>';}
        }
        $tm=TemplateManager::getManager($request);$tm->assign('pageTitle','plugins.pubIds.simplearkpubid.displayName');$tm->assign('simpleArkAdminHtml',$html);$tm->setCacheability('no-store');$tm->display($plugin->getTemplateResource('legacyAdmin.tpl'));
    }
}
