<?php

namespace APP\plugins\pubIds\simplearkpubid\classes\form;

use APP\core\Application;
use APP\plugins\pubIds\simplearkpubid\SimpleArkPubIdPlugin;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use PKP\facades\Locale;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorCustom;
use PKP\form\validation\FormValidatorPost;

class SimpleArkPubIdSettingsForm extends Form
{
    private int $_contextId;
    private SimpleArkPubIdPlugin $_plugin;
    private ?array $shoulderSections = null;

    public function __construct(SimpleArkPubIdPlugin $plugin, int $contextId)
    {
        $this->_contextId = $contextId;
        $this->_plugin = $plugin;
        parent::__construct($plugin->getTemplateResource('settingsForm.tpl'));

        $form = $this;
        $this->addCheck(new FormValidatorCustom(
            $this,
            'arkPrefix',
            'required',
            'plugins.pubIds.simplearkpubid.manager.settings.arkPrefix.pattern',
            function ($arkPrefix) use ($form) {
                if (!$form->getData('enablePublicationArk')) {
                    return true;
                }
                return (bool) preg_match('/^ark:\/?(?:[0-9]{5}|s[0-9]{7}[0-9xX])$/D', trim((string) $arkPrefix));
            }
        ));

        $this->addCheck(new FormValidatorCustom(
            $this, 'arkResolver', 'optional',
            'plugins.pubIds.simplearkpubid.manager.settings.arkResolver.invalid',
            fn ($url) => $plugin->isSafeResolverUrl(trim((string) $url))
        ));

        // The marker also allows a valid empty map if this server has no sections.
        $this->addCheck(new FormValidatorCustom(
            $this, 'sectionShouldersPresent', 'required',
            'plugins.pubIds.simplearkpubid.manager.settings.sectionShoulders.invalid',
            function ($present) {
                if ((string) $present !== '1') return false;
                $map = $this->getData('sectionShoulders');
                $sections = $this->getShoulderSections();
                if (!is_array($map) || count($map) !== count($sections)) return false;
                foreach ($sections as $id => $title) {
                    if (!array_key_exists($id, $map) || !is_string($map[$id])) return false;
                    if ($map[$id] !== '' && !preg_match('/^[a-km-np-z]{1,2}[1-9]$/D', $map[$id])) return false;
                }
                return true;
            }
        ));

        $this->addCheck(new FormValidatorCustom(
            $this,
            'arkMintStyle',
            'required',
            'plugins.pubIds.simplearkpubid.manager.settings.mintStyle.invalid',
            fn ($style) => in_array((string) $style, ['alphaSeq5cd', 'numSeq5cd', 'numRand5cd', 'opaqueRand7cc'], true)
        ));

        $this->addCheck(new FormValidatorCustom(
            $this,
            'arkAssignmentMode',
            'required',
            'plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.invalid',
            fn ($mode) => in_array((string) $mode, ['mint', 'manual', 'api'], true)
        ));

        $this->addCheck(new FormValidatorCustom(
            $this, 'arkApiUrl', 'optional',
            'plugins.pubIds.simplearkpubid.manager.settings.api.invalidUrl',
            function ($url) {
                if ((string) $this->getData('arkAssignmentMode') !== 'api') return true;
                return (bool) preg_match('~^https://[^/\s?#]+(?:/[^\s?#]*)?/api/index\.php$~D', trim((string) $url));
            }
        ));
        $this->addCheck(new FormValidatorCustom(
            $this, 'arkAssignmentMode', 'required',
            'plugins.pubIds.simplearkpubid.manager.settings.api.connectionRequired',
            fn ($mode) => $mode !== 'api' || ($plugin->hasApiToken((int) $contextId)
                && is_string($this->getData('arkApiUrl'))
                && trim($this->getData('arkApiUrl')) === trim((string) $plugin->getSetting((int) $contextId, 'arkApiUrl')))
        ));

        $this->addCheck(new FormValidatorCustom(
            $this,
            'arkNumCounter',
            'optional',
            'plugins.pubIds.simplearkpubid.manager.settings.numCounter.invalid',
            function ($value) {
                $value = trim((string) $value);
                return $value === '' || (preg_match('/^[0-9]+$/', $value) && (int) $value <= 99999);
            }
        ));

        $this->addCheck(new FormValidatorCustom(
            $this,
            'arkAlphaCounter',
            'optional',
            'plugins.pubIds.simplearkpubid.manager.settings.alphaCounter.invalid',
            function ($value) {
                $value = trim((string) $value);
                return $value === '' || (bool) preg_match('/^[0-9]+$/', $value);
            }
        ));

        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));

        $this->setData('pluginName', $plugin->getName());
        $this->setData('arkMintStyleOptions', [
            'alphaSeq5cd' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.alphaSeq5cd'),
            'numSeq5cd' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.numSeq5cd'),
            'numRand5cd' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.numRand5cd'),
            'opaqueRand7cc' => __('plugins.pubIds.simplearkpubid.manager.settings.mintStyle.opaqueRand7cc'),
        ]);
        $this->setData('arkAssignmentModeOptions', [
            'mint' => __('plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.mint'),
            'manual' => __('plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.manual'),
            'api' => __('plugins.pubIds.simplearkpubid.manager.settings.assignmentMode.api'),
        ]);
    }

    /** OPS sections are owned by server_id, not OJS journal_id. */
    public function getShoulderSections(): array
    {
        if ($this->shoulderSections !== null) return $this->shoulderSections;
        $sections = DB::table('sections')->where('server_id', $this->_contextId)
            ->orderBy('seq')->orderBy('section_id')->pluck('section_id')->all();
        $this->shoulderSections = [];
        if (!$sections) return $this->shoulderSections;
        $titles = [];
        foreach (DB::table('section_settings')->whereIn('section_id', $sections)
            ->where('setting_name', 'title')->orderBy('locale')->get(['section_id', 'locale', 'setting_value']) as $row) {
            if (trim((string) $row->setting_value) !== '') $titles[(int) $row->section_id][$row->locale] = (string) $row->setting_value;
        }
        $context = Application::get()->getRequest()->getContext();
        $locale = Locale::getLocale();
        $primary = $context ? $context->getPrimaryLocale() : $locale;
        foreach ($sections as $id) {
            $available = $titles[(int) $id] ?? [];
            $this->shoulderSections[(int) $id] = $available[$locale] ?? $available[$primary] ?? (reset($available) ?: '#' . $id);
        }
        return $this->shoulderSections;
    }

    private function setShoulderRows(array $map): void
    {
        $rows = [];
        foreach ($this->getShoulderSections() as $id => $title) {
            $rows[] = ['id' => $id, 'title' => $title, 'shoulder' => is_string($map[$id] ?? null) ? $map[$id] : ''];
        }
        $this->setData('shoulderRows', $rows);
    }

    public function initData()
    {
        foreach ($this->getFormFields() as $fieldName => $fieldType) {
            $this->setData($fieldName, $this->_plugin->getSetting($this->_contextId, $fieldName));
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

        $map = [];
        foreach ($this->getShoulderSections() as $id => $title) {
            $map[$id] = $this->_plugin->getSectionShoulderForUi($this->_contextId, $id);
        }
        $this->setData('sectionShoulders', $map);
        $this->setShoulderRows($map);

        if ($this->getData('showResolverCredit') === null) $this->setData('showResolverCredit', false);
        if ($this->getData('citeWithArk') === null) $this->setData('citeWithArk', true);
        if ($this->getData('citeWithArkAndDoi') === null) $this->setData('citeWithArkAndDoi', false);
        if (!$this->getData('arkAssignmentMode')) {
            $this->setData('arkAssignmentMode', 'mint');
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
        if ($this->getData('displayInPreprintLists') === null) {
            $this->setData('displayInPreprintLists', true);
        }

        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        if ($request && $context) {
            $dispatcher = $request->getDispatcher();
            $localResolverUrl = $dispatcher->url(
                $request,
                ROUTE_PAGE,
                $context->getPath(),
                'simpleark',
                'resolve', null, null, null, false, (string) $context->getPrimaryLocale()
            );
            $this->setData('localResolverUrl', rtrim($this->_plugin->ensureCanonicalContextLocaleUrl((string) $localResolverUrl, $context), '/') . '/');
            $this->setData('localResolverStatusUrl', $dispatcher->url(
                $request,
                ROUTE_PAGE,
                $context->getPath(),
                'simpleark',
                'status', null, null, null, false, (string) $context->getPrimaryLocale()
            ));
            $this->setData('localResolverStatusUrl', $this->_plugin->ensureCanonicalContextLocaleUrl(
                (string) $this->getData('localResolverStatusUrl'), $context
            ));
            $this->setData('arkApiHasToken', $this->_plugin->hasApiToken($this->_contextId));
        }
    }

    public function readInputData()
    {
        $this->readUserVars(array_keys($this->getFormFields()));
        $this->setData('showPublicArkHelp', (bool) $this->getData('showPublicArkHelp'));

        $mode = (string) $this->getData('arkAssignmentMode');
        $this->setData('arkAssignmentMode', in_array($mode, ['mint', 'manual', 'api'], true) ? $mode : 'mint');

        $prefix = trim((string) $this->getData('arkPrefix'));
        $prefix = (string) preg_replace('/^ark\s*:/i', 'ark:', $prefix);
        $prefix = (string) preg_replace('/^ark:\/+/', 'ark:/', $prefix);
        $prefix = rtrim($prefix, '/');
        $this->setData('arkPrefix', $prefix);

        $this->readUserVars(['sectionShoulders', 'sectionShouldersPresent']);
        $map = $this->getData('sectionShoulders');
        if ($map === null && !$this->getShoulderSections()) $map = [];
        if (is_array($map)) {
            foreach ($map as $id => $value) {
                if (is_string($value)) $map[$id] = Str::lower(trim($value));
            }
        }
        $this->setData('sectionShoulders', $map);
        $this->setShoulderRows(is_array($map) ? $map : []);
        $this->setData('citeWithArk', (bool) $this->getData('citeWithArk'));
        $this->setData('citeWithArkAndDoi', (bool) $this->getData('citeWithArkAndDoi'));
        $this->setData('enablePublicationArk', (bool) $this->getData('enablePublicationArk'));
        $this->setData('displayInPreprintLists', (bool) $this->getData('displayInPreprintLists'));
        $this->setData('enableVorArkRelation', (bool) $this->getData('enableVorArkRelation'));
    }

    public function execute(...$functionArgs)
    {
        foreach ($this->getFormFields() as $fieldName => $fieldType) {
            // The authenticated connection action stores the endpoint and secret together.
            if ($fieldName === 'arkApiUrl') continue;
            $this->_plugin->updateSetting(
                $this->_contextId,
                $fieldName,
                $this->getData($fieldName),
                $fieldType
            );
        }
        $this->_plugin->updateSetting($this->_contextId, 'sectionShoulders', json_encode((object) $this->getData('sectionShoulders'), JSON_THROW_ON_ERROR), 'string');
        parent::execute(...$functionArgs);
    }

    private function getFormFields(): array
    {
        return [
            'enablePublicationArk' => 'bool',
            'showResolverCredit' => 'bool',
            'citeWithArk' => 'bool',
            'citeWithArkAndDoi' => 'bool',
            'showPublicArkHelp' => 'bool',
            'displayInPreprintLists' => 'bool',
            'enableVorArkRelation' => 'bool',
            'arkAssignmentMode' => 'string',
            'arkPrefix' => 'string',
            'arkResolver' => 'string',
            'arkMintStyle' => 'string',
            'arkApiUrl' => 'string',
            'arkAlphaCounter' => 'int',
            'arkNumCounter' => 'int',
        ];
    }
}
