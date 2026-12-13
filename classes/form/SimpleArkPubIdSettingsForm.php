<?php

namespace APP\plugins\pubIds\simplearkpubid\classes\form;

/**
 * Copyright (c) 2026 Ismael Cáceres-Correa.
 * Affiliation: Realidad e Historia. AGPL-3.0-only.
 *
 * @file plugins/pubIds/simplearkpubid/classes/form/SimpleArkPubIdSettingsForm.php
 *
 * Settings form for the Simple ARK PubId plugin.
 */

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\pubIds\simplearkpubid\SimpleArkPubIdPlugin;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorCustom;
use PKP\form\validation\FormValidatorPost;

class SimpleArkPubIdSettingsForm extends Form {

	/** @var int */
	public $_contextId;

    private ?array $shoulderSections = null;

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
				if (!$form->getData('enablePublicationArk') && !$form->getData('enableIssueArk')) {
					return true;
				}
				$arkPrefix = trim((string) $arkPrefix);
				if ($plugin->isCaicytResolvingUrl((string) $form->getData('arkResolver'))) {
					return (bool) preg_match('/^ark:\/s[0-9]{7}[0-9xX]$/D', $arkPrefix);
				}
				return (bool) preg_match('/^ark:\/?[A-Za-z0-9]{1,32}$/D', $arkPrefix);
			}
		));

        // Validate the entire contextual map, including empty (no shoulder) values.
        $this->addCheck(new FormValidatorCustom(
            $this, 'sectionShoulders', 'required',
            'plugins.pubIds.simplearkpubid.manager.settings.sectionShoulders.invalid',
            function($map) use ($form) {
                if (!is_array($map)) return false;
                $sections = $form->getShoulderSections();
                if (count($map) !== count($sections)) return false;
                foreach ($sections as $id => $title) {
                    if (!array_key_exists($id, $map) || !is_string($map[$id])) return false;
                    if ($map[$id] !== '' && !preg_match('/^[a-km-np-z]{1,2}[1-9]$/D', $map[$id])) return false;
                }
                return true;
            }
        ));

		// Issue shoulder (optional) must follow strict rules when provided.
		$this->addCheck(new FormValidatorCustom(
			$this,
			'issueShoulder',
			'optional',
			'plugins.pubIds.simplearkpubid.manager.settings.shoulder.pattern',
			function($shoulder) {
				$shoulder = trim((string) $shoulder);
				if ($shoulder === '') {
					return true;
				}
				return (bool) preg_match('/^[a-km-np-z]{1,2}[1-9]$/', $shoulder);
			}
		));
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

        $this->addCheck(new FormValidatorCustom($this,'arkApiUrl','optional',
            'plugins.pubIds.simplearkpubid.manager.settings.api.invalidUrl',
            function($value) use($form){
                if((string)$form->getData('arkAssignmentMode')!=='api') return true;
                return (bool)preg_match('~^https://[^/\s?#]+(?:/[^\s?#]*)?/api/index\.php$~D',trim((string)$value));
            }
        ));

        $this->addCheck(new FormValidatorCustom($this,'arkAssignmentMode','required',
            'plugins.pubIds.simplearkpubid.manager.settings.api.connectionRequired',
            function($mode) use($plugin,$contextId) {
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

    /** Include inactive sections: historical versions may still belong to them. */
    public function getShoulderSections(): array {
        if ($this->shoulderSections === null) {
            $this->shoulderSections = [];
            foreach (DB::table('sections')->where('journal_id', $this->_contextId)->orderBy('seq')->orderBy('section_id')->pluck('section_id') as $sectionId) {
                $section = Repo::section()->get((int)$sectionId);
                if ($section) $this->shoulderSections[(int)$sectionId] = $section->getLocalizedTitle();
            }
        }
        return $this->shoulderSections;
    }

    private function setShoulderRows(array $values): void {
        $rows = [];
        foreach ($this->getShoulderSections() as $id => $title) {
            $rows[] = ['id' => $id, 'title' => $title,
                'shoulder' => is_string($values[$id] ?? null) ? $values[$id] : ''];
        }
        $this->setData('shoulderRows', $rows);
    }

	function initData() {
		$contextId = $this->_getContextId();
		$plugin = $this->_getPlugin();
		foreach ($this->_getFormFields() as $fieldName => $fieldType) {
			$this->setData($fieldName, $plugin->getSetting($contextId, $fieldName));
		}

        // Read-only institutional collision report, limited to names present in this journal.
        // A diagnostic failure must not break the settings modal or modify existing records.
        try {
            $report = $plugin->getContextArkConflicts($contextId);
            $this->setData('arkUniquenessConflictCount', $report['count']);
            $this->setData('arkUniquenessConflictExamples', $report['examples']);
        } catch (\Throwable $e) {
            error_log('[Simple ARK (PubID)] Conflict diagnostic failed: ' . $e->getMessage());
            $this->setData('arkUniquenessConflictCount', -1);
            $this->setData('arkUniquenessConflictExamples', []);
        }

		// Defaults
		if ($this->getData('citeWithArk') === null) $this->setData('citeWithArk', true);
		if ($this->getData('citeWithArkAndDoi') === null) $this->setData('citeWithArkAndDoi', false);
		if ($this->getData('displayInIssueToc') === null) {
			$this->setData('displayInIssueToc', true);
		}
				if ($this->getData('preferArkInIssueToc') === null) {
			$this->setData('preferArkInIssueToc', false);
		}
		if ($this->getData('preferArkInArticlePage') === null) {
			$this->setData('preferArkInArticlePage', false);
		}
		if ($this->getData('showResolverCredit') === null) {
			$this->setData('showResolverCredit', false);
		}
		if (!$this->getData('arkMintStyle')) {
			$this->setData('arkMintStyle', 'alphaSeq5cd');
		}
		if ($this->getData('arkAlphaCounter') === null || $this->getData('arkAlphaCounter') === '') {
			$this->setData('arkAlphaCounter', 0);
		}
		if ($this->getData('arkNumCounter') === null || $this->getData('arkNumCounter') === '') {
			$this->setData('arkNumCounter', 0);
		}
        $this->setData('issueShoulder', $plugin->getEffectiveIssueShoulderForUi($contextId, null));
        $map = [];
        foreach ($this->getShoulderSections() as $id => $title) {
            $map[$id] = $plugin->getSectionShoulderForUi($contextId, $id);
        }
        $this->setData('sectionShoulders', $map);
        $this->setShoulderRows($map);
		if ($this->getData('enableIssueArk') === null) {
			$this->setData('enableIssueArk', false);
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
			$localResolverUrl = $dispatcher->url(
				$request,
				ROUTE_PAGE,
				$context->getPath(),
				'simpleark',
				'resolve',
				null, null, null, false
			);
			$localResolverUrl = $plugin->ensureCanonicalContextLocaleUrl((string) $localResolverUrl, $context);
			$this->setData('localResolverUrl', rtrim($localResolverUrl, '/') . '/');
			$this->setData('localResolverStatusUrl', $plugin->ensureCanonicalContextLocaleUrl(
                (string) $dispatcher->url(
                    $request, ROUTE_PAGE, $context->getPath(), 'simpleark', 'status',
                    null, null, null, false
                ), $context
            ));
            $this->setData('jatsApiUrl', $plugin->ensureCanonicalContextLocaleUrl(
                (string) $dispatcher->url(
                    $request, ROUTE_PAGE, $context->getPath(), 'simpleark', 'api',
                    null, null, null, false
                ), $context
            ));
            $this->setData('arkApiHasToken',$plugin->hasApiToken($contextId));
            $this->setData('jatsHasToken',$plugin->hasJatsToken($contextId));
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
		// "ark:/12345" form selected by the journal.
		$arkPrefix = (string) $this->getData('arkPrefix');
		$arkPrefix = trim($arkPrefix);
		$arkPrefix = preg_replace('/^ark\s*:/i', 'ark:', $arkPrefix);
		$arkPrefix = preg_replace('/^ark:\/+/', 'ark:/', $arkPrefix);
		$arkPrefix = preg_replace('/\/$/', '', $arkPrefix);
		$this->setData('arkPrefix', $arkPrefix);

        // Submitted sections must match the current context; reject foreign/missing IDs.
        $this->readUserVars(['sectionShoulders', 'sectionShouldersPresent']);
        $map = $this->getData('sectionShoulders');
        if ($this->getData('sectionShouldersPresent') !== '1' && $this->getData('sectionShouldersPresent') !== 1) {
            $map = null;
        } elseif ($map === null && !$this->getShoulderSections()) {
            $map = [];
        }
        if (is_array($map)) {
            foreach ($map as $id => $value) {
                if (is_string($value)) $map[$id] = Str::lower(trim($value));
            }
        }
        $this->setData('sectionShoulders', $map);
        $this->setShoulderRows(is_array($map) ? $map : []);

		$issueShoulder = trim((string) $this->getData('issueShoulder'));
		$this->setData('issueShoulder', Str::lower($issueShoulder));

	}

	function execute(...$functionArgs) {
		$plugin = $this->_getPlugin();
		$contextId = $this->_getContextId();
		foreach ($this->_getFormFields() as $fieldName => $fieldType) {
            // The authenticated connection action stores the endpoint and secret together.
            if ($fieldName === 'arkApiUrl') continue;
			$plugin->updateSetting($contextId, $fieldName, $this->getData($fieldName), $fieldType);
		}
        $plugin->updateSetting($contextId, 'sectionShoulders', json_encode((object) $this->getData('sectionShoulders'), JSON_THROW_ON_ERROR), 'string');
		parent::execute(...$functionArgs);
	}

	function _getFormFields() {
		return array(
			'enablePublicationArk' => 'bool',
			'enableIssueArk' => 'bool',
			'arkAssignmentMode' => 'string',
            'arkApiUrl' => 'string',
			'arkPrefix' => 'string',
			'arkResolver' => 'string',
			'displayInIssueToc' => 'bool',
			'preferArkInIssueToc' => 'bool',
			'preferArkInArticlePage' => 'bool',
			'showResolverCredit' => 'bool',
            'citeWithArk' => 'bool',
            'citeWithArkAndDoi' => 'bool',
            'showPublicArkHelp' => 'bool',

			'arkMintStyle' => 'string',
			'arkAlphaCounter' => 'int',
			'arkNumCounter' => 'int',

			'issueShoulder' => 'string',
		);
	}
}
