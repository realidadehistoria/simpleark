<?php

namespace APP\plugins\pubIds\simplearkpubid\classes\form;

/**
 * @file plugins/pubIds/simplearkpubid/classes/form/SimpleArkPubIdSettingsForm.php
 *
 * Settings form for the Simple ARK PubId plugin.
 */

use APP\core\Application;
use APP\plugins\pubIds\simplearkpubid\SimpleArkPubIdPlugin;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use PKP\facades\Locale;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorCustom;
use PKP\form\validation\FormValidatorPost;

class SimpleArkPubIdSettingsForm extends Form {

	/** @var int */
	public $_contextId;

	/** @var SimpleArkPubIdPlugin */
	public $_plugin;

	function __construct($plugin, $contextId) {
		$this->_contextId = (int) $contextId;
		$this->_plugin = $plugin;

		parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

		$form = $this;

		// If ARKs are enabled for publications, require a valid prefix.
		$this->addCheck(new FormValidatorCustom(
			$this,
			'arkPrefix',
			'required',
			'plugins.pubIds.simplearkpubid.manager.settings.arkPrefix.pattern',
			function($arkPrefix) use ($form, $plugin) {
				if (!$form->getData('enablePublicationArk') && !$form->getData('enableChapterArk')) {
					return true;
				}
				$arkPrefix = trim((string) $arkPrefix);
                return (bool) preg_match('/^ark:\/?[A-Za-z0-9]{1,32}$/D', $arkPrefix);
			}
		));

        $this->addCheck(new FormValidatorCustom($this,'collectionShouldersPresent','required','plugins.pubIds.simplearkpubid.manager.settings.collectionShoulders.invalid',function($present) {
            $map=$this->getData('collectionShoulders'); $ids=array_keys($this->collections());
            if ((string)$present!=='1'||!is_array($map)||count($map)!==count($ids)) return false;
            foreach($map as $id=>$entry) {
                if(!in_array((int)$id,$ids,true)||!is_array($entry)||count($entry)!==2)return false;
                foreach(['book','chapter'] as $key) if(!is_string($entry[$key]??null)||!preg_match('/^(?:[a-km-np-z]{1,2}[1-9])?$/D',$entry[$key]))return false;
            }
            return true;
        }));
		// Mint style must be one of the supported values.
		$this->addCheck(new FormValidatorCustom(
			$this,
			'arkMintStyle',
			'required',
			'plugins.pubIds.simplearkpubid.manager.settings.mintStyle.invalid',
			function($style) {
				$style = (string) $style;
				return in_array($style, array('alphaSeq5cd', 'numSeq5cd', 'numRand5cd', 'opaqueRand7cc'));
			}
		));

		// Assignment mode must be one of the supported values.
		$this->addCheck(new FormValidatorCustom(
			$this,
			'arkAssignmentMode',
			'required',
			'plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.invalid',
			function($mode) {
				$mode = (string) $mode;
				return in_array($mode, array('mint', 'manual', 'api'));
			}
		));
        $this->addCheck(new FormValidatorCustom($this, 'arkApiUrl', 'optional',
            'plugins.pubIds.simplearkpubid.manager.settings.api.invalidUrl',
            function($url) use ($form) {
                if ((string) $form->getData('arkAssignmentMode') !== 'api') return true;
                return (bool) preg_match('~^https://[^/\s?#]+(?:/[^\s?#]*)?/api/index\.php$~D', trim((string) $url));
            }
        ));
        $this->addCheck(new FormValidatorCustom($this, 'arkAssignmentMode', 'required',
            'plugins.pubIds.simplearkpubid.manager.settings.api.connectionRequired',
            function($mode) use ($plugin, $contextId) {
                return $mode !== 'api' || ($plugin->hasApiToken((int) $contextId)
                    && is_string($this->getData('arkApiUrl'))
                    && trim($this->getData('arkApiUrl')) === trim((string) $plugin->getSetting((int) $contextId, 'arkApiUrl')));
            }
        ));

		// Numeric counter must be an integer within 0..99999.
		$this->addCheck(new FormValidatorCustom(
			$this,
			'arkNumCounter',
			'optional',
			'plugins.pubIds.simplearkpubid.manager.settings.numCounter.invalid',
			function($val) {
				$val = trim((string) $val);
				if ($val === '') {
					return true;
				}
				if (!preg_match('/^[0-9]+$/', $val)) {
					return false;
				}
				$n = (int) $val;
				return $n >= 0 && $n <= 99999;
			}
		));

		// Alphanumeric counter must be a non-negative integer.
		$this->addCheck(new FormValidatorCustom(
			$this,
			'arkAlphaCounter',
			'optional',
			'plugins.pubIds.simplearkpubid.manager.settings.alphaCounter.invalid',
			function($val) {
				$val = trim((string) $val);
				if ($val === '') {
					return true;
				}
				return (bool) preg_match('/^[0-9]+$/', $val);
			}
		));


		$this->addCheck(new FormValidatorPost($this));
		$this->addCheck(new FormValidatorCSRF($this));

		$this->setData('pluginName', $plugin->getName());

		// Options for select widgets.
		$this->setData('arkMintStyleOptions', array(
			'alphaSeq5cd' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.alphaSeq5cd'),
			'numSeq5cd' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.numSeq5cd'),
			'numRand5cd' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.numRand5cd'),
            'opaqueRand7cc' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.opaqueRand7cc'),
		));

		$this->setData('arkAssignmentModeOptions', array(
			'mint' => __('plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.mint'),
			'manual' => __('plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.manual'),
            'api' => __('plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.api'),
		));
	}

	function _getContextId() {
		return $this->_contextId;
	}

	function _getPlugin() {
		return $this->_plugin;
	}

    private function collections(): array {
        $rows=[0=>__('plugins.pubIds.simplearkpubid.manager.settings.noCollection')];
        $ids=DB::table('series')->where('press_id',$this->_contextId)->orderBy('seq')->orderBy('series_id')->pluck('series_id');
        $titles=[]; foreach(DB::table('series_settings')->whereIn('series_id',$ids)->where('setting_name','title')->get(['series_id','locale','setting_value']) as $r) if(trim((string)$r->setting_value)!=='')$titles[(int)$r->series_id][$r->locale]=$r->setting_value;
        $locale=Locale::getLocale();$primary=Application::get()->getRequest()->getContext()->getPrimaryLocale();
        foreach($ids as $id){$t=$titles[(int)$id]??[];$rows[(int)$id]=$t[$locale]??$t[$primary]??(reset($t)?:'#'.$id);}
        return $rows;
    }
    private function shoulderRows(array $map): void {
        $rows=[]; foreach($this->collections() as $id=>$title)$rows[]=['id'=>$id,'title'=>$title,'book'=>$map[$id]['book']??'','chapter'=>$map[$id]['chapter']??''];
        $this->setData('collectionRows',$rows);
    }
	function initData() {
		$contextId = $this->_getContextId();
		$plugin = $this->_getPlugin();
		foreach ($this->_getFormFields() as $fieldName => $fieldType) {
			$this->setData($fieldName, $plugin->getSetting($contextId, $fieldName));
		}

        try {
            $report = $this->_plugin->getContextArkConflicts((int)$this->_contextId);
            $this->setData('arkUniquenessConflictCount',$report['count']);
            $this->setData('arkUniquenessConflictExamples',$report['examples']);
        } catch (\Throwable $e) {
            error_log('[Simple ARK (PubID)] Conflict diagnostic failed: '.$e->getMessage());
            $this->setData('arkUniquenessConflictCount',-1);
            $this->setData('arkUniquenessConflictExamples',[]);
        }

        $map=[]; foreach($this->collections() as $id=>$title) $map[$id]=['book'=>$plugin->ompShoulderForUi($contextId,$id),'chapter'=>$plugin->ompShoulderForUi($contextId,$id,true)];
        $this->setData('collectionShoulders',$map); $this->shoulderRows($map);
        if ($this->getData('showResolverCredit') === null) $this->setData('showResolverCredit', false);
        if($this->getData('citeWithArk')===null)$this->setData('citeWithArk',true);
        if($this->getData('citeWithArkAndDoi')===null)$this->setData('citeWithArkAndDoi',false);
        // Defaults
		if (!$this->getData('arkMintStyle')) {
			$this->setData('arkMintStyle', 'alphaSeq5cd');
		}
		if ($this->getData('arkAlphaCounter') === null || $this->getData('arkAlphaCounter') === '') {
			$this->setData('arkAlphaCounter', 0);
		}
		if ($this->getData('arkNumCounter') === null || $this->getData('arkNumCounter') === '') {
			$this->setData('arkNumCounter', 0);
		}
		if ($this->getData('chapterShoulder') === null) {
			$this->setData('chapterShoulder', '');
		}
		if ($this->getData('enableChapterArk') === null) {
			$this->setData('enableChapterArk', false);
		}
		if (!$this->getData('arkAssignmentMode')) {
			$this->setData('arkAssignmentMode', 'mint');
		}

		$request = Application::get()->getRequest();
		$context = $request ? $request->getContext() : null;
		if ($request && $context) {
			// The settings modal uses the component router. Select the page router
			// explicitly when generating the public resolver addresses.
			$dispatcher = $request->getDispatcher();
			$locale = trim((string) $context->getPrimaryLocale());
			$urlLocale = $locale !== '' ? $locale : null;
			$localResolverUrl = $dispatcher->url(
				$request,
				ROUTE_PAGE,
				$context->getPath(),
				'simpleark',
				'resolve',
				null, null, null, false, $urlLocale
			);
			$localResolverUrl = $plugin->ensureCanonicalContextLocaleUrl((string) $localResolverUrl, $context);
			$this->setData('localResolverUrl', rtrim($localResolverUrl, '/') . '/');
			$this->setData('localResolverStatusUrl', $plugin->ensureCanonicalContextLocaleUrl(
				(string) $dispatcher->url(
					$request, ROUTE_PAGE, $context->getPath(), 'simpleark', 'status',
					null, null, null, false, $urlLocale
				), $context
			));
            $this->setData('jatsApiUrl', $plugin->ensureCanonicalContextLocaleUrl(
                (string) $dispatcher->url(
                    $request, ROUTE_PAGE, $context->getPath(), 'simpleark', 'api',
                    null, null, null, false, $urlLocale
                ), $context
            ));
            $this->setData('arkApiHasToken', $plugin->hasApiToken($contextId));
            $this->setData('jatsHasToken', $plugin->hasJatsToken($contextId));
		}
	}

	function readInputData() {
		$this->readUserVars(array_keys($this->_getFormFields()));
        $this->setData('showPublicArkHelp', (bool) $this->getData('showPublicArkHelp'));

		// Normalize assignment mode.
		$mode = (string) $this->getData('arkAssignmentMode');
		$mode = in_array($mode, array('mint', 'manual', 'api')) ? $mode : 'mint';
		$this->setData('arkAssignmentMode', $mode);


		// Preserve either the modern "ark:12345" form or the classic
		// "ark:/12345" form selected by the press.
		$arkPrefix = (string) $this->getData('arkPrefix');
		$arkPrefix = trim($arkPrefix);
		$arkPrefix = preg_replace('/^ark\s*:/i', 'ark:', $arkPrefix);
		$arkPrefix = preg_replace('/^ark:\/+/', 'ark:/', $arkPrefix);
		$arkPrefix = preg_replace('/\/$/', '', $arkPrefix);
		$this->setData('arkPrefix', $arkPrefix);

        $this->readUserVars(['collectionShoulders','collectionShouldersPresent']);
        $map=$this->getData('collectionShoulders');
        if(is_array($map)) foreach($map as $id=>$entry) if(is_array($entry))foreach($entry as $key=>$v)if(is_string($v))$map[$id][$key]=Str::lower(trim($v));
        $this->setData('collectionShoulders',$map);$this->shoulderRows(is_array($map)?$map:[]);

	}

	function execute(...$functionArgs) {
		$plugin = $this->_getPlugin();
		$contextId = $this->_getContextId();
		foreach ($this->_getFormFields() as $fieldName => $fieldType) {
            // The authenticated connection action stores the endpoint and secret together.
            if ($fieldName === 'arkApiUrl') continue;
			$plugin->updateSetting($contextId, $fieldName, $this->getData($fieldName), $fieldType);
		}
        $plugin->updateSetting($contextId,'collectionShoulders',json_encode((object)$this->getData('collectionShoulders'),JSON_THROW_ON_ERROR),'string');
		parent::execute(...$functionArgs);
	}

	function _getFormFields() {
		return array(
			'enablePublicationArk' => 'bool',
            'showResolverCredit' => 'bool',
			'enableChapterArk' => 'bool',
			'arkAssignmentMode' => 'string',
            'arkApiUrl' => 'string',
			'arkPrefix' => 'string',
            'citeWithArk'=>'bool',
            'citeWithArkAndDoi'=>'bool',
            'showPublicArkHelp' => 'bool',
			'arkResolver' => 'string',
			'arkMintStyle' => 'string',
			'arkAlphaCounter' => 'int',
			'arkNumCounter' => 'int',


		);
	}
}
