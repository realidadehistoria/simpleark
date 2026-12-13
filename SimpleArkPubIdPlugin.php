<?php

/**
 * @file plugins/pubIds/simplearkpubid/SimpleArkPubIdPlugin.php
 *
 * @brief ARK public identifier plugin for Open Preprint Systems 3.5.
 */

namespace APP\plugins\pubIds\simplearkpubid;

use APP\core\Application;
use APP\facades\Repo;
use APP\plugins\PubIdPlugin;
use APP\plugins\pubIds\simplearkpubid\classes\ArkQualifierResolver;
use APP\plugins\pubIds\simplearkpubid\classes\ArkPreprintVersions;
use APP\plugins\pubIds\simplearkpubid\classes\ArkCitationBridge;
use APP\plugins\pubIds\simplearkpubid\classes\form\SimpleArkPubIdSettingsForm;
use APP\plugins\pubIds\simplearkpubid\pages\SimpleArkResolverHandler;
use APP\plugins\pubIds\simplearkpubid\classes\SimpleArkOpsApiTrait;
use APP\publication\Publication;
use APP\components\forms\publication\RelationForm;
use PKP\publication\maps\Schema as PublicationSchemaMap;
use APP\submission\Submission;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use APP\plugins\pubIds\simplearkpubid\classes\ArkInstallationGuard;
use APP\plugins\pubIds\simplearkpubid\classes\ArkInstallationBindings;
use PKP\components\forms\FieldPubId;
use PKP\components\forms\FieldText;
use PKP\components\forms\FormComponent;
use PKP\components\forms\publication\PKPPublicationIdentifiersForm;
use PKP\plugins\Hook;

class SimpleArkPubIdPlugin extends PubIdPlugin
{
    use SimpleArkOpsApiTrait;
    use ArkInstallationBindings;
    /** Prevent a repeated validation pass from advancing a counter twice. */
    private array $advancedArks = [];
    private ?ArkCitationBridge $citationBridge = null;
    public function citationBridge(): ArkCitationBridge { return $this->citationBridge ??= new ArkCitationBridge($this); }
    public function getStoredPubIdNormalized(Publication $publication): string { return $this->readStoredArk($publication); }

    /** @copydoc \PKP\plugins\Plugin::register() */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if (Application::isUnderMaintenance()) {
            return $success;
        }

        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('Publication::validate', [$this, 'validatePublicationArk']);
            Hook::add('Publication::publish::before', [$this,'guardPublicationStatusWrite'], Hook::SEQUENCE_LATE);
            Hook::add('Publication::unpublish::before', [$this,'guardPublicationStatusWrite'], Hook::SEQUENCE_LATE);
            Hook::add('Publication::add', [$this,'guardNewPublicationArk'], Hook::SEQUENCE_NORMAL);
            Hook::add('Publication::edit', [$this, 'beforePublicationEdit'], Hook::SEQUENCE_LATE);
            Hook::add('Publication::version', [$this, 'clearArkOnNewVersion']);
            Hook::add('Form::config::before', [$this, 'addPublicationFormFields']);
            Hook::add('Form::config::before', [$this, 'addVersionOfRecordArkField']);
            // OPS 3.5 new dashboard uses a virtual action ('emit') for this form.
            // Supply the persisted value through the authorized native publication API.
            app('maps')->extend(PublicationSchemaMap::class, function ($output, Publication $item, PublicationSchemaMap $map) {
                return $this->extendVorArkPublicationMap($output, $item);
            });
            Hook::add('Publication::validate', [$this, 'validateVersionOfRecordArk']);
            Hook::add('CitationStyleLanguage::citation', [$this, 'interceptCitation'], Hook::SEQUENCE_LATE);
            Hook::add('PreprintHandler::view', [$this, 'ensurePreprintCitation'], Hook::SEQUENCE_LAST);
            Hook::add('LoadHandler', [$this, 'setLocalResolverHandler']);
            Hook::add('Templates::Common::Sidebar', [new \APP\plugins\pubIds\simplearkpubid\classes\ArkPublicHelp($this), 'display']);
            Hook::add('PreprintHandler::view', [$this, 'preparePreprintView']);
            Hook::add('Templates::Preprint::Main', [$this, 'displayPreprintArk']);
            Hook::add('Templates::Archive::Preprint', [$this, 'displayPreprintSummaryArk']);
            Hook::add('TemplateManager::display', [$this, 'addAssets']);
        }

        return $success;
    }

    public function getDisplayName()
    {
        return __('plugins.pubIds.simplearkpubid.displayName');
    }

    public function getDescription()
    {
        return __('plugins.pubIds.simplearkpubid.description');
    }

    public function constructPubId($pubIdPrefix, $pubIdSuffix, int $contextId)
    {
        $pubIdPrefix = rtrim(trim((string) $pubIdPrefix), '/');
        $pubIdSuffix = ltrim(trim((string) $pubIdSuffix), '/');
        if (stripos($pubIdSuffix, 'ark:') === 0) {
            return $this->normalizeArk($pubIdSuffix);
        }
        return ($pubIdPrefix !== '' && $pubIdSuffix !== '')
            ? $pubIdPrefix . '/' . $pubIdSuffix
            : null;
    }

    public function getPubIdType()
    {
        return 'ark';
    }

    public function getPubIdDisplayType()
    {
        return 'ARK';
    }

    public function getPubIdFullName()
    {
        return 'Archival Resource Key';
    }

    public function getResolvingURL(int $contextId, $pubId)
    {
        $resolverUrl = trim((string) $this->getSetting($contextId, 'arkResolver'));
        // An empty optional setting is valid in the form, but is not a URL.
        if ($resolverUrl === '' || !$this->isSafeResolverUrl($resolverUrl)) {
            $resolverUrl = 'https://n2t.net/';
        }
        return rtrim($resolverUrl, '/') . '/' . $this->normalizeArk($pubId);
    }

    /** Never put a user-supplied script/data URI into a public ARK link. */
    public function isSafeResolverUrl(string $url): bool
    {
        if ($url === '') return true;
        if (strlen($url) > 512 || !filter_var($url, FILTER_VALIDATE_URL)) return false;
        return strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https'
            && parse_url($url, PHP_URL_USER) === null
            && parse_url($url, PHP_URL_PASS) === null
            && parse_url($url, PHP_URL_QUERY) === null
            && parse_url($url, PHP_URL_FRAGMENT) === null;
    }

    public function getPubIdMetadataFile()
    {
        return $this->getTemplateResource('arkSuffixEdit.tpl');
    }

    public function addJavaScript($request, $templateMgr)
    {
        // The OPS 3.5 publication identifiers form is extended through Form::config::before.
    }

    public function getPubIdAssignFile()
    {
        return $this->getTemplateResource('arkAssign.tpl');
    }

    public function instantiateSettingsForm(int $contextId)
    {
        return new SimpleArkPubIdSettingsForm($this, $contextId);
    }

    public function getFormFieldNames()
    {
        return ['arkSuffix'];
    }

    public function getAssignFormFieldName()
    {
        return 'assignArk';
    }

    public function getPrefixFieldName()
    {
        return 'arkPrefix';
    }

    public function getSuffixFieldName()
    {
        return 'arkSuffix';
    }

    public function getLinkActions($pubObject)
    {
        return [];
    }

    public function getSuffixPatternsFieldNames()
    {
        return [];
    }

    public function getDAOFieldNames()
    {
        return ['pub-id::ark'];
    }

    public function getDAOs()
    {
        return [Repo::publication()->dao];
    }

    public function isObjectTypeEnabled($pubObjectType, int $contextId)
    {
        return $pubObjectType === 'Publication'
            && (bool) $this->getSetting($contextId, 'enablePublicationArk');
    }

    public function getNotUniqueErrorMsg()
    {
        return __('plugins.pubIds.simplearkpubid.editor.arkNotUnique');
    }

    /**
     * Validate and normalize the ARK before the publication repository persists it.
     * The dynamic publication property is stored by OPS as publication_settings:
     * setting_name=pub-id::ark, setting_value=<ARK>.
     */
    public function validatePublicationArk(string $hookName, array $args): void
    {
        $errors = &$args[0];
        $publication = $args[1] instanceof Publication ? $args[1] : null;
        $props = $args[2];
        if (!array_key_exists('pub-id::ark',$props)) return;
        $id = $publication ? (int)$publication->getId() : 0;
        unset($this->validatedPublicationArks[$id]);
        if (!$this->installationValidationLock($errors)) return;
        $raw = (string)($props['pub-id::ark'] ?? '');
        $ark = $this->normalizeArk($raw);
        if ($ark === '') return;
        $sid = $publication ? (int)$publication->getData('submissionId') : (int)($props['submissionId'] ?? 0);
        $submission = $sid ? Repo::submission()->get($sid) : null;
        if (!$submission || (!$publication && $raw !== $ark)) {
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.invalidArk')]; return;
        }
        $contextId = (int)$submission->getData('contextId');
        $stored = $id ? $this->installationStored('publication_settings',$id) : '';
        if ($stored !== '' && $this->installationKey($stored) === $this->installationKey($ark)) return;
        $prefix = (string)$this->getSetting($contextId,'arkPrefix');
        if (!$this->validatePubId($ark)) {
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.invalidArk')]; return;
        }
        if ($this->extractNaan($prefix) !== '' && $this->extractNaan($prefix) !== $this->extractNaan($ark)) {
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.missingPrefix',['arkPrefix'=>$prefix])]; return;
        }
        $mode = $this->getAssignmentMode($contextId);
        if ($mode === 'api' && $stored === '') {
            if (!$id) $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.invalidArk')];
            return; // Native edit will replace the provisional value under the same lock.
        }
        if ($this->installationTaken($ark,'publication_settings',$id)) {
            if ($mode !== 'mint' || !$publication) {
                $errors['pub-id::ark'] = [$this->getNotUniqueErrorMsg()]; return;
            }
            try { $ark = $this->opsFreshCandidate($contextId,(int)$publication->getData('sectionId')); }
            catch (\Throwable $e) { $errors['pub-id::ark'] = [$this->getNotUniqueErrorMsg()]; return; }
        }
        if ($id) $this->validatedPublicationArks[$id] = ['raw'=>$this->normalizeArk($raw),'ark'=>$ark];
    }

    /**
     * Normalize the value that will actually be persisted and advance the mint
     * counter only after repository validation has succeeded.
     */
    public function beforePublicationEdit(string $hookName, array $args): bool
    {
        $new = $args[0] ?? null; $old = $args[1] ?? null; $params = $args[2] ?? [];
        if (!$new instanceof Publication) return false;
        ArkInstallationGuard::acquire();
        $id = (int)$new->getId();
        $stored = $this->installationStored('publication_settings',$id);
        $ark = $stored;
        if (array_key_exists('pub-id::ark',$params)) {
            $raw = $this->normalizeArk($params['pub-id::ark']);
            $pending = $this->validatedPublicationArks[$id] ?? null;
            unset($this->validatedPublicationArks[$id]);
            $ark = $pending && $pending['raw'] === $raw ? $pending['ark'] : $raw;
            if (!$pending && $old instanceof Publication && $raw === $this->normalizeArk($old->getData('pub-id::ark')) && $raw !== '') $ark = $stored;
            $submission = Repo::submission()->get((int)$new->getData('submissionId'));
            if (!$submission) throw new \RuntimeException('Unknown publication target.');
            $contextId = (int)$submission->getData('contextId');
            $section = (int)$new->getData('sectionId');
            if ($ark !== '' && $stored === '' && $this->getAssignmentMode($contextId) === 'api') {
                $ark = $this->opsMintRemote($contextId,(int)$submission->getId(),$id,$section);
            }
            $this->installationAssert($ark,'publication_settings',$id);
            if ($ark !== '' && $this->installationKey($ark) !== $this->installationKey($stored)) $this->advanceCounterForArk($contextId,$ark,$section);
        }
        $new->setData('pub-id::ark',$ark === '' ? null : $ark);
        // Preserve the native OPS relation flow; relation targets do not reserve a name.
        $this->saveVersionOfRecordArkRelation($new,$params);
        return false;
    }

    /**
     * OPS clones publication settings when a new preprint version is created.
     * Keep the original version's ARK and leave the new version ready for a new
     * identifier instead of copying the same ARK to both versions.
     */
    public function clearArkOnNewVersion(string $hookName, array $args): bool
    {
        $newPublication = &$args[0];
        if (!$newPublication instanceof Publication) {
            return false;
        }

        $ark = $this->normalizeArk($newPublication->getData('pub-id::ark'));
        if ($ark !== '') {
            ArkInstallationGuard::acquire();
            Repo::publication()->dao->deletePubId((int) $newPublication->getId(), 'ark');
            $newPublication->setData('pub-id::ark', null);
        }
        return false;
    }

    /** Add ARK to Publication > Identifiers. */
    public function addPublicationFormFields(string $hookName, FormComponent $form): void
    {
        if ($form->id !== PKPPublicationIdentifiersForm::FORM_PUBLICATION_IDENTIFIERS) {
            return;
        }

        /** @var PKPPublicationIdentifiersForm $form */
        $contextId = (int) $form->submissionContext->getId();
        if (!$this->isObjectTypeEnabled('Publication', $contextId)) {
            return;
        }

        $prefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
        if ($prefix === '') {
            return;
        }

        $storedArk = $this->normalizeArk($form->publication->getData('pub-id::ark'));
        if ($this->getAssignmentMode($contextId) === 'manual') {
            $form->addField(new FieldText('pub-id::ark', [
                'label' => __('plugins.pubIds.simplearkpubid.editor.ark'),
                'description' => __('plugins.pubIds.simplearkpubid.editor.manualArkHint'),
                'value' => $storedArk,
            ]));
            return;
        }

        $form->addField(new FieldPubId('pub-id::ark', [
            'label' => __('plugins.pubIds.simplearkpubid.editor.ark'),
            'value' => $storedArk,
            'prefix' => $prefix,
            'pattern' => $storedArk === '' ? $this->opsPreviewSuffix($contextId, (int)$form->publication->getData('sectionId')) : $this->buildSuffix($contextId, (int)$form->publication->getData('sectionId')),
            'contextInitials' => '',
            'isPForPress' => false,
            'submissionId' => $form->publication->getData('submissionId'),
            'publicationId' => $form->publication->getId(),
            'separator' => '/',
            'assignIdLabel' => __('plugins.pubIds.simplearkpubid.editor.assignArk'),
            'clearIdLabel' => __('plugins.pubIds.simplearkpubid.editor.clearArk'),
            'missingPartsLabel' => __('plugins.pubIds.simplearkpubid.editor.missingParts'),
        ]));
    }

    private function opsPreviewSuffix(int $contextId,int $sectionId): string
    {
        try { $ark = $this->opsFreshCandidate($contextId,$sectionId); return substr($ark,strrpos($ark,'/')+1); }
        catch (\Throwable $e) { return ''; }
    }

    /** Return a stored ARK, or an automatically generated candidate. */
    public function getPubId($pubObject)
    {
        if (!$pubObject instanceof Publication) {
            return null;
        }

        $stored = $this->normalizeArk($pubObject->getData('pub-id::ark'));
        if ($stored !== '') {
            return $stored;
        }

        $submission = Repo::submission()->get((int) $pubObject->getData('submissionId'));
        if (!$submission) {
            return null;
        }

        $contextId = (int) $submission->getData('contextId');
        if (!$this->isObjectTypeEnabled('Publication', $contextId)
            || $this->getAssignmentMode($contextId) === 'manual') {
            return null;
        }

        try { return $this->opsFreshCandidate($contextId,(int)$pubObject->getData('sectionId')); }
        catch (\Throwable $e) { return null; }
    }

    public function validatePubId($pubId)
    {
        return (bool) preg_match(
            '~^ark:/?(?:[0-9]{5}|s[0-9]{7}[0-9xX])/[^\s\x00-\x1F\x7F?#]+$~',
            $this->normalizeArk($pubId)
        );
    }

    public function verifyData($fieldName, $fieldValue, $pubObject, int $contextId, &$errorMsg)
    {
        if ($fieldName === $this->getSuffixFieldName() && trim((string) $fieldValue) !== '') {
            $ark = $this->constructPubId(
                $this->getSetting($contextId, 'arkPrefix'),
                $fieldValue,
                $contextId
            );
            if (!$this->validatePubId($ark)) {
                $errorMsg = __('plugins.pubIds.simplearkpubid.editor.invalidArk');
                return false;
            }
            try { ArkInstallationGuard::acquire(); }
            catch (\Throwable $e) { $errorMsg = __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy'); return false; }
            if (!$this->checkDuplicate($ark,$pubObject,$contextId)) { $errorMsg = $this->getNotUniqueErrorMsg(); return false; }
        }
        return true;
    }

    public function normalizeArk($ark): string
    {
        $ark = trim((string) $ark);
        $ark = (string) preg_replace('/^ark\s*:/i', 'ark:', $ark);
        return (string) preg_replace('/^ark:\/+/', 'ark:/', $ark);
    }

    /** Return both equivalent spelling forms for database lookups. */
    public function equivalentArkForms(string $ark): array
    {
        $ark = $this->normalizeArk($ark);
        if (preg_match('#^ark:/((?:[0-9]{5}|s[0-9]{7}[0-9xX])/.+)$#', $ark, $matches)) {
            return array_values(array_unique([$ark, 'ark:' . $matches[1]]));
        }
        if (preg_match('#^ark:((?:[0-9]{5}|s[0-9]{7}[0-9xX])/.+)$#', $ark, $matches)) {
            return array_values(array_unique([$ark, 'ark:/' . $matches[1]]));
        }
        return [$ark];
    }

    private function extractNaan(string $arkOrPrefix): string
    {
        $arkOrPrefix = $this->normalizeArk($arkOrPrefix);
        return preg_match('#^ark:/?([0-9]{5}|s[0-9]{7}[0-9xX])(?:/|$)#', $arkOrPrefix, $matches)
            ? $matches[1]
            : '';
    }

    private function arkExists(string $ark, int $contextId, int $exceptPublicationId = 0): bool
    {
        return $this->installationTaken($ark,'publication_settings',$exceptPublicationId);
    }

    private function getAssignmentMode(int $contextId): string
    {
        $mode = (string) $this->getSetting($contextId, 'arkAssignmentMode');
        return in_array($mode, ['manual', 'mint', 'api'], true) ? $mode : 'mint';
    }

    /** Null means the server has not yet saved its section configuration. */
    public function getSectionShoulderMap(int $contextId): ?array
    {
        $raw = $this->getSetting($contextId, 'sectionShoulders');
        if ($raw === null || $raw === '') return null;
        $map = json_decode((string) $raw, true);
        return is_array($map) ? $map : [];
    }

    private function validShoulder(string $value): bool
    {
        return $value === '' || (bool) preg_match('/^[a-km-np-z]{1,2}[1-9]$/D', $value);
    }

    /** The map is contextual, saved with native section IDs (including inactive sections). */
    public function getSectionShoulderForUi(int $contextId, int $sectionId): string
    {
        $map = $this->getSectionShoulderMap($contextId);
        $value = $map === null
            ? strtolower(trim((string) $this->getSetting($contextId, 'arkShoulder')))
            : ($map[$sectionId] ?? '');
        return is_string($value) && $this->validShoulder($value) ? $value : '';
    }

    private function opsFreshCandidate(int $contextId,int $sectionId,array $forbidden=[]): string
    {
        $prefix = rtrim(trim((string)$this->getSetting($contextId,'arkPrefix')),'/');
        if ($prefix === '') throw new \RuntimeException('No ARK prefix configured.');
        $shoulder = $this->getSectionShoulderForUi($contextId,$sectionId);
        $style = (string)$this->getSetting($contextId,'arkMintStyle') ?: 'alphaSeq5cd';
        $random = in_array($style,['numRand5cd','opaqueRand7cc'],true);
        $limit = $style === 'numSeq5cd' ? 100000 : strlen('0123456789abcdefghijkmnpqrstuvwxyz') ** 5;
        $start = max(0,(int)$this->getSetting($contextId,$style === 'numSeq5cd' ? 'arkNumCounter' : 'arkAlphaCounter'));
        $occupied = null;
        $deadline=microtime(true)+3;
        for ($offset=0; $offset<($random ? 100 : $limit); ++$offset) {
            if(microtime(true)>$deadline)throw new \RuntimeException('ARK candidate search time budget exhausted.',503);
            if (!$random && $offset === 16) $occupied = $this->installationOccupied($prefix);
            $n = $random ? random_int(0,99999) : $start+$offset;
            if (!$random && $n >= $limit) break;
            $body = $style === 'opaqueRand7cc' ? $this->opaqueBody() : ($random || $style === 'numSeq5cd' ? str_pad((string)$n,5,'0',STR_PAD_LEFT) : $this->alphaEncode($n));
            $candidate = $prefix.'/'.$shoulder.$body.($style==='opaqueRand7cc'?$this->opaqueCheck($shoulder.$body):$this->computeCheckDigit($shoulder.$body));
            $key = $this->installationKey($candidate);
            if (isset($forbidden[$key]) || ($occupied !== null && isset($occupied[$key]))) continue;
            if (!$this->installationTaken($candidate)) return $candidate;
        }
        throw new \RuntimeException('Could not generate a unique ARK.');
    }

    private function buildSuffix(int $contextId, int $sectionId): string
    {
        $shoulder = $this->getSectionShoulderForUi($contextId, $sectionId);
        $style = (string) $this->getSetting($contextId, 'arkMintStyle') ?: 'alphaSeq5cd';

        if ($style === 'opaqueRand7cc') {
            $body=$this->opaqueBody();
            return $shoulder.$body.$this->opaqueCheck($shoulder.$body);
        }
        if ($style === 'numRand5cd') {
            $body = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
        } elseif ($style === 'numSeq5cd') {
            $counter = max(0, min(99999, (int) $this->getSetting($contextId, 'arkNumCounter')));
            $body = str_pad((string) $counter, 5, '0', STR_PAD_LEFT);
        } else {
            $body = $this->alphaEncode(max(0, (int) $this->getSetting($contextId, 'arkAlphaCounter')));
        }

        return $shoulder . $body . $this->computeCheckDigit($shoulder . $body);
    }

    /**
     * ARK-style check character used by the SimpleARK implementations for OJS/OMP.
     * Characters are valued by their position in the no-vowel/no-l/no-o alphabet.
     */
    private function opaqueBody(): string
    {
        $alphabet='0123456789abcdefghijkmnpqrstuvwxyz'; $body='';
        for($i=0;$i<7;$i++) $body.=$alphabet[random_int(0,strlen($alphabet)-1)];
        return $body;
    }
    private function opaqueCheck(string $value): string
    {
        $alphabet='0123456789abcdefghijkmnpqrstuvwxyz'; $sum=0; $base=strlen($alphabet);
        for($i=0;$i<strlen($value);$i++) { $pos=strpos($alphabet,$value[$i]); if($pos===false) throw new \InvalidArgumentException('Invalid ARK character.'); $sum+=$pos*($i+1); }
        return $alphabet[($base-$sum%$base)%$base];
    }
    private function computeCheckDigit(string $value): int
    {
        $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
        $sum = 0;
        $value = strtolower($value);
        for ($i = 0, $length = strlen($value); $i < $length; $i++) {
            $position = strpos($alphabet, $value[$i]);
            if ($position === false) {
                $position = ord($value[$i]);
            }
            $sum += $position * ($i + 1);
        }
        return (10 - ($sum % 10)) % 10;
    }

    private function alphaEncode(int $number): string
    {
        $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
        $base = strlen($alphabet);
        $encoded = '';
        do {
            $encoded = $alphabet[$number % $base] . $encoded;
            $number = intdiv($number, $base);
        } while ($number > 0);
        return str_pad(substr($encoded, -5), 5, '0', STR_PAD_LEFT);
    }

    private function alphaDecode(string $value): ?int
    {
        $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
        $base = strlen($alphabet);
        $number = 0;
        foreach (str_split(strtolower($value)) as $character) {
            $position = strpos($alphabet, $character);
            if ($position === false) {
                return null;
            }
            $number = ($number * $base) + $position;
        }
        return $number;
    }

    private function advanceCounterForArk(int $contextId, string $ark, int $sectionId): void
    {
        if ($this->getAssignmentMode($contextId) !== 'mint') {
            return;
        }

        $guardKey = $contextId . ':' . $ark;
        if (isset($this->advancedArks[$guardKey])) {
            return;
        }
        $this->advancedArks[$guardKey] = true;

        $prefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
        $shoulder = $this->getSectionShoulderForUi($contextId, $sectionId);
        $forms = $this->equivalentArkForms($ark);
        $suffix = '';
        foreach ($forms as $form) {
            $normalizedPrefix = rtrim($prefix, '/') . '/';
            if (str_starts_with($form, $normalizedPrefix)) {
                $suffix = substr($form, strlen($normalizedPrefix));
                break;
            }
            $naan = $this->extractNaan($prefix);
            if ($naan && preg_match('#^ark:/?' . preg_quote($naan, '#') . '/(.+)$#', $form, $matches)) {
                $suffix = $matches[1];
                break;
            }
        }
        if ($suffix === '' || ($shoulder !== '' && !str_starts_with($suffix, $shoulder))) {
            return;
        }

        $generatedPart = $shoulder === '' ? $suffix : substr($suffix, strlen($shoulder));
        if (strlen($generatedPart) !== 6) {
            return;
        }
        $body = substr($generatedPart, 0, 5);
        $checkDigit = substr($generatedPart, 5, 1);
        if (!ctype_digit($checkDigit) || (int) $checkDigit !== $this->computeCheckDigit($shoulder . $body)) {
            return;
        }

        $style = (string) $this->getSetting($contextId, 'arkMintStyle') ?: 'alphaSeq5cd';
        if ($style === 'numSeq5cd' && ctype_digit($body)) {
            $next = (int) $body + 1;
            $current = (int) $this->getSetting($contextId, 'arkNumCounter');
            if ($next <= 99999 && $next > $current) {
                $this->updateSetting($contextId, 'arkNumCounter', $next, 'int');
            }
        } elseif ($style === 'alphaSeq5cd') {
            $decoded = $this->alphaDecode($body);
            if ($decoded !== null) {
                $next = $decoded + 1;
                $current = (int) $this->getSetting($contextId, 'arkAlphaCounter');
                if ($next > $current) {
                    $this->updateSetting($contextId, 'arkAlphaCounter', $next, 'int');
                }
            }
        }
    }

    public function setLocalResolverHandler($hookName, $args)
    {
        $page = &$args[0];
        $op = &$args[1];
        $handler = &$args[3];
        $local = $page === 'simpleark' && in_array($op, ['resolve', 'status'], true);
        $legacy = false;
        if ($page === 'gateway' && $op === 'plugin') {
            $request = Application::get()->getRequest();
            $router = $request ? $request->getRouter() : null;
            $parts = $router ? (array)$router->getRequestedArgs($request) : [];
            $first = (string)($parts[0] ?? '');
            $legacy = stripos($first, 'pubIdResolverark:') === 0 ||
                (strcasecmp($first, 'pubIdResolver') === 0 && stripos((string)($parts[1] ?? ''), 'ark:') === 0);
        }
        if (!$local && !$legacy) return false;
        if ($legacy) { $page = 'simpleark'; $op = 'resolve'; }
        $handler = new SimpleArkResolverHandler($this);
        return true;
    }

    /** Resolve exact version ARKs and implicit qualifiers inside the active server. */
    public function resolveLocalArk($ark, $request, ?array &$resource = null): ?string
    {
        $resource = null;
        $context = $request ? $request->getContext() : null;
        $contextId = $context ? (int)$context->getId() : 0;
        if (!$contextId || !$this->getEnabled($contextId)) return null;
        $ark = $this->normalizeArk(rawurldecode((string)$ark));
        if (strlen($ark)>2048 || !$this->validatePubId($ark)) return null;
        $naan=$this->extractNaan((string)$this->getSetting($contextId,'arkPrefix'));
        if ($naan && preg_match('#^ark:/?'.preg_quote($naan,'#').'/(?:status|servicestatus)/?$#i',$ark)) {
            return $request->getDispatcher()->url($request, ROUTE_PAGE, $context->getPath(), 'simpleark', 'status');
        }
        $candidates=ArkQualifierResolver::candidates($ark);
        if (!$candidates) return null;
        $rows=DB::table('publication_settings as ps')
            ->join('publications as p','p.publication_id','=','ps.publication_id')
            ->join('submissions as s','s.submission_id','=','p.submission_id')
            ->where('s.context_id',$contextId)->where('ps.setting_name','pub-id::ark')
            ->whereIn(DB::raw("REPLACE(LOWER(TRIM(ps.setting_value)), '-', '')"),ArkQualifierResolver::lookupKeys($candidates))
            ->select('ps.setting_value as ark','p.publication_id','p.version','p.status as publication_status','s.submission_id','s.status as submission_status','s.current_publication_id')->get();
        $exact=[]; $folded=[]; $owners=[];
        foreach ($rows as $r) {
            $key=ArkQualifierResolver::bindingKey((string)$r->ark);
            $exact[(string)$r->ark]??=$r; $folded[$key]??=$r;
            $owners[$key][(int)$r->submission_id]=true;
        }
        foreach ($candidates as $candidate=>$suffix) {
            $key=ArkQualifierResolver::bindingKey($candidate);
            if(count($owners[$key]??[])>1) return null;
            $bound=$exact[$candidate]??$folded[$key]??null;
            if (!$bound) continue;
            if ((int)$bound->publication_status!==Submission::STATUS_PUBLISHED || (int)$bound->submission_status!==Submission::STATUS_PUBLISHED) return null;
            $parsed=ArkQualifierResolver::parse($suffix);
            $sid=(int)$bound->submission_id;
            $versions=DB::table('publications as p')->leftJoin('publication_settings as ps',function($join){
                $join->on('ps.publication_id','=','p.publication_id')->where('ps.setting_name','=','pub-id::ark')->where('ps.locale','=','');
            })->where('p.submission_id',$sid)->where('p.status',Submission::STATUS_PUBLISHED)
              ->select('p.publication_id','p.version','ps.setting_value as ark')->get()->all();
            $selected=$parsed['version']===null?ArkPreprintVersions::select($versions,(int)$bound->publication_id,null):ArkQualifierResolver::chooseVersion($versions,$parsed['version'],(int)$bound->version,(int)$bound->current_publication_id);
            if (!$selected) return null;
            $pid=(int)$selected->publication_id;
            $resolvedArk=$this->normalizeArk($selected->ark??'');
            if ($pid===(int)$bound->publication_id) $resolvedArk=(string)$bound->ark;
            elseif (!$this->validatePubId($resolvedArk)) $resolvedArk=(string)$bound->ark.'.'.(int)$selected->version;
            $resource=['page'=>'preprint','id'=>$sid,'publicationId'=>$pid,'ark'=>$resolvedArk,'suffix'=>$suffix,'version'=>(int)$selected->version,'requestedVersion'=>$parsed['version'],'dynamic'=>count($versions)===1 || $parsed['version']!==null];
            $operation=ArkQualifierResolver::operation(ArkQualifierResolver::requestQuery());
            $resource['anchorArk']=(string)$bound->ark;
            if(in_array($operation,['versions','all'],true)) $resource['versions']=ArkQualifierResolver::versionInventory($versions,(string)$bound->ark);
            if(is_int($parsed['version']) && (int)$selected->version!==$parsed['version']) $resource['versionFallback']=true;
            $primary=(string)$context->getPrimaryLocale();
            $supported=(array)$context->getSupportedLocales();
            if (!array_is_list($supported)) $supported=array_keys($supported);
            $locale=ArkQualifierResolver::uiLocale($parsed['language'],$supported,$primary)??$primary;
            $galley=null;
            if ($parsed['selectors'] || in_array($operation,['all','formats','languages'],true)) {
                $galleys=DB::table('publication_galleys as g')
                    ->leftJoin('submission_files as sf',function($join) use($sid){$join->on('sf.submission_file_id','=','g.submission_file_id')->where('sf.submission_id','=',$sid);})
                    ->leftJoin('files as f','f.file_id','=','sf.file_id')
                    ->where('g.publication_id',$pid)
                    ->where(function($q){$q->whereNotNull('f.file_id')->orWhere(function($r){$r->whereNotNull('g.remote_url')->where('g.remote_url','<>','');});})
                    ->select('g.galley_id','g.locale','g.url_path','g.seq','g.remote_url','g.label','f.mimetype as mime')->get();
                $resource['representations']=ArkQualifierResolver::representationInventory($galleys);
                $gid=ArkQualifierResolver::selectGalley($parsed,$galleys,$primary);
                if ($gid!==null) foreach ($galleys as $g) if ((int)$g->galley_id===$gid) {
                    // OPS's native handler compares getBestGalleyId(), not the raw ID if a custom path exists.
                    $galley=(string)($g->url_path?:$gid); break;
                }
            }
            $submission=Repo::submission()->get($sid,$contextId);
            if (!$submission || (int)$submission->getData('status')!==Submission::STATUS_PUBLISHED) return null;
            $path=ArkPreprintVersions::path($submission->getBestId()?:$sid,$pid,(int)$bound->current_publication_id,count($versions),$galley);
            $target=$request->getDispatcher()->url($request,ROUTE_PAGE,$context->getPath(),'preprint','view',$path,null,null,false,$locale?:null);
            return $this->ensureCanonicalContextLocaleUrl($target,$context);
        }
        return null;
    }

    /** Native CSL integration for the selected publication, not its current version by default. */
    public function interceptCitation(string $hookName, array $args): bool
    {
        try {
            return $this->citationBridge()->citation($hookName, $args);
        } catch (\Throwable $e) {
            ArkCitationBridge::diagnostic('hook-error');
            error_log('[Simple ARK OPS citation hook] ' . get_class($e) . ': ' . $e->getMessage());
            return false;
        }
    }

    /** OPS passes request, submission and exact publication to this frontend hook.
     * Reuse the native CSL renderer if its initial citation ran before our bridge.
     */
    public function ensurePreprintCitation(string $hookName, array $args): bool
    {
        [$request, $submission, $publication] = array_pad($args, 3, null);
        if (!$request || !$submission || !$publication instanceof Publication) return false;
        try {
            $context = $request->getContext();
            $cid = $context ? (int)$context->getId() : 0;
            if (!$cid || (int)$submission->getData('contextId') !== $cid || !$this->getEnabled($cid)
                || !ArkCitationBridge::enabled($this->getSetting($cid, 'citeWithArk'), true)) return false;
            $ark = $this->getStoredPubIdNormalized($publication);
            if (!$ark) return false;
            $url = $this->getResolvingURL($cid, $ark);
            if (!ArkCitationBridge::safeUrl($url)) return false;
            $csl = ArkCitationBridge::csl($cid);
            if (!$csl) { ArkCitationBridge::diagnostic('csl-inactive'); return false; }
            $tm = TemplateManager::getManager($request);
            $existing = $tm->getTemplateVars('citation');
            if (is_string($existing) && str_contains(html_entity_decode(strip_tags($existing), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $url)) { ArkCitationBridge::diagnostic('citation-has-ark'); return false; }
            $bridge = $this->citationBridge();
            try { $citation = $bridge->render($csl, $request, $submission, $publication, $csl->getPrimaryStyleName($cid), $ark); }
            finally { $bridge->take(); }
            if ($citation !== '') {
                $tm->assign('citation', $citation);
                ArkCitationBridge::diagnostic(str_contains(html_entity_decode(strip_tags($citation), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $url) ? 'citation-has-ark' : 'citation-missing-ark');
            }
        } catch (\Throwable $e) {
            ArkCitationBridge::diagnostic('render-error');
            error_log('[Simple ARK OPS citation] ' . get_class($e) . ': ' . $e->getMessage());
        }
        return false;
    }

    /** Assign the version-specific ARK and metadata to a public preprint request. */
    public function preparePreprintView(string $hookName, array $args): bool
    {
        $request = $args[0] ?? null;
        $preprint = $args[1] ?? null;
        $publication = $args[2] ?? null;
        if (!$request || !$preprint || !$publication instanceof Publication) {
            return false;
        }

        $context = $request->getContext();
        $contextId = $context ? (int) $context->getId() : 0;
        if (!$contextId || (!$this->isObjectTypeEnabled('Publication', $contextId)
            && !$this->vorArkEnabled($contextId))) {
            return false;
        }

        $ark = $this->isObjectTypeEnabled('Publication', $contextId)
            ? $this->readStoredArk($publication) : '';
        // Read the version-of-record relation independently of the preprint ARK.
        // OPS does not expose vorArk in the publication's native schema map.
        $vorArk = '';
        if ($this->vorArkEnabled($contextId)
            && (int) $publication->getData('relationStatus') === Publication::PUBLICATION_RELATION_PUBLISHED) {
            $storedRelation = DB::table('publication_settings')
                ->where('publication_id', (int) $publication->getId())
                ->where('locale', '')
                ->where('setting_name', 'vorArk')
                ->value('setting_value');
            $safeRelation = $this->normalizeVorArk($storedRelation);
            $vorArk = is_string($safeRelation) ? $safeRelation : '';
        }
        if ($ark === '' && $vorArk === '') {
            return false;
        }

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'simpleArkPublicId' => $ark,
            'simpleArkPublicUrl' => $ark !== '' ? $this->getResolvingURL($contextId, $ark) : '',
            'simpleArkPublicationId' => (int) $publication->getId(),
            'simpleArkVorArkId' => $vorArk,
            // A linked published work may be managed by a different authority/NAAN.
            // Never reuse this preprint server's custom resolver for the external ARK.
            'simpleArkVorArkUrl' => $vorArk !== '' ? 'https://n2t.net/' . $vorArk : '',
        ]);

        if ($ark !== '' && method_exists($templateMgr, 'addHeader')) {
            $escapedArk = htmlspecialchars($ark, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $templateMgr->addHeader(
                'simplearkpubid-meta',
                '<meta name="DC.Identifier.ARK" content="' . $escapedArk . '">' .
                '<meta name="citation_ark" content="' . $escapedArk . '">'
            );
        }
        return false;
    }

    public function displayPreprintArk(string $hookName, array $args): bool
    {
        $templateMgr = $args[1] ?? null;
        $output = &$args[2];
        if (!$templateMgr || (!$templateMgr->getTemplateVars('simpleArkPublicId')
            && !$templateMgr->getTemplateVars('simpleArkVorArkId'))) {
            return false;
        }
        $output .= $templateMgr->fetch($this->getTemplateResource('publicArk.tpl'));
        return false;
    }

    public function displayPreprintSummaryArk(string $hookName, array $args): bool
    {
        $templateMgr = $args[1] ?? null;
        $output = &$args[2];
        if (!$templateMgr) {
            return false;
        }

        $preprint = $templateMgr->getTemplateVars('preprint');
        $publication = $templateMgr->getTemplateVars('publication');
        if (!$publication && $preprint && method_exists($preprint, 'getCurrentPublication')) {
            $publication = $preprint->getCurrentPublication();
        }
        if (!$publication instanceof Publication) {
            return false;
        }

        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        $contextId = $context ? (int) $context->getId() : 0;
        if (!$contextId || !(bool) $this->getSetting($contextId, 'displayInPreprintLists')) {
            return false;
        }

        $ark = $this->readStoredArk($publication);
        if ($ark === '') {
            return false;
        }
        $templateMgr->assign([
            'simpleArkSummaryId' => $ark,
            'simpleArkSummaryUrl' => $this->getResolvingURL($contextId, $ark),
        ]);
        $output .= $templateMgr->fetch($this->getTemplateResource('arkSummary.tpl'));
        return false;
    }

    /** Load icon styling and a tiny frontend deduplication helper. */
    public function addAssets(string $hookName, array $args): bool
    {
        $templateMgr = $args[0] ?? null;
        $template = (string) ($args[1] ?? '');
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        if (!$templateMgr || !$request || !$context) {
            return false;
        }

        $contextId = (int) $context->getId();
        if (!$this->getEnabled($contextId)) {
            return false;
        }

        $pluginUrl = rtrim($request->getBaseUrl(), '/') . '/' . trim($this->getPluginPath(), '/');
        $templateMgr->addStyleSheet(
            'simplearkpubid-ops-v1001',
            $pluginUrl . '/styles/ark.css?v=2.0.0.0'
        );

        $isCaicyt = $this->isCaicytResolver($contextId);
        if (method_exists($templateMgr, 'addHeader')) {
            $arkIcon = $pluginUrl . '/styles/img/' . ($isCaicyt ? 'arkcaicyt.png' : 'ark.png');
            $doiIcon = $pluginUrl . '/styles/img/doi.png';
            $width = $isCaicyt ? '64px' : '16px';
            $templateMgr->addHeader(
                'simplearkpubid-icon-vars',
                '<style>:root{' .
                '--simplearkpubid-ark-icon:url("' . htmlspecialchars($arkIcon, ENT_QUOTES) . '");' .
                '--simplearkpubid-ark-icon-w:' . $width . ';' .
                '--simplearkpubid-doi-icon:url("' . htmlspecialchars($doiIcon, ENT_QUOTES) . '");' .
                '}</style>'
            );
        }

        if ($template === 'frontend/pages/preprint.tpl' && $templateMgr->getTemplateVars('citation')) {
            $submission = $templateMgr->getTemplateVars('preprint');
            $publication = $templateMgr->getTemplateVars('publication');
            $this->ensurePreprintCitation('TemplateManager::display', [$request, $submission, $publication]);
        }
        if (str_contains($template, 'frontend/')) {
            $templateMgr->addJavaScript(
                'simplearkpubid-ops-public-v1001',
                $pluginUrl . '/js/opsPublicIdentifiers.js?v=2.0.0.0'
            );
        }
        if ($this->vorArkEnabled($contextId) && $template === 'dashboard/editors.tpl') {
            $templateMgr->addJavaScript(
                'simplearkpubid-ops-vorark-v1001',
                $pluginUrl . '/js/opsVorArkRelations.js?v=2.0.0.0'
            );
        }
        return false;
    }

    private function isCaicytResolver(int $contextId): bool
    {
        $resolver = strtolower(trim((string) $this->getSetting($contextId, 'arkResolver')));
        return str_contains($resolver, 'id.caicyt.gov.ar') || str_contains($resolver, 'caicyt');
    }

    private function readStoredArk(Publication $publication): string
    {
        $ark = $this->normalizeArk($publication->getData('pub-id::ark'));
        if ($ark !== '') {
            return $ark;
        }

        $value = DB::table('publication_settings')
            ->where('publication_id', (int) $publication->getId())
            ->where('setting_name', 'pub-id::ark')
            ->value('setting_value');
        return $this->normalizeArk($value);
    }

    public function setStoredPubId(&$pubObject,$pubId)
    {
        if (!$pubObject instanceof Publication || (int)$pubObject->getId() <= 0) throw new \RuntimeException('Unsupported ARK assignment target.');
        $ark = $this->normalizeArk($pubId);
        $this->installationAssert($ark,'publication_settings',(int)$pubObject->getId());
        if ($ark === '') Repo::publication()->dao->deletePubId((int)$pubObject->getId(),'ark');
        else Repo::publication()->dao->changePubId((int)$pubObject->getId(),'ark',$ark);
        $pubObject->setStoredPubId('ark',$ark === '' ? null : $ark);
    }

    public function manage($args, $request)
    {
        $verb = $args[0] ?? ($request ? $request->getUserVar('verb') : null);
        if ($verb === 'exportBindings') {
            $this->opsDownloadBindings($request);
            return true;
        }
        if ($verb === 'connectApi') return $this->opsHandleApiConnect($request);
        // The parent PKP handler also reads the request verb. Do not let an
        // inherited clear/assign action bypass the POST/CSRF bulk guard.
        $requestVerb = $request ? $request->getUserVar('verb') : null;
        if ($requestVerb === 'clearPubIds' || $requestVerb === 'assignPubIds') $verb = $requestVerb;
        if ($verb === 'assignPubIds') $verb = 'bulkAssign';
        if ($verb === 'clearPubIds') $verb = 'bulkDelete';
        if (in_array($verb, ['bulkAssign', 'bulkReassign', 'bulkDelete'], true)) {
            return $this->opsHandleBulk($verb, $request);
        }
        return parent::manage($args, $request);
    }

    /** Only an enabled context may edit or publicly display vorArk relations. */
    private function vorArkEnabled(int $contextId): bool
    {
        return $contextId > 0
            && $this->getEnabled($contextId)
            && (bool) $this->getSetting($contextId, 'enableVorArkRelation');
    }

    /**
     * OPS constructs its native RelationForm in three places. In the 3.5 SPA
     * dashboard, its action is literally 'emit' until the selected publication
     * is mounted. Never depend on extracting a publication id from that action
     * to decide whether to add the field.
     */
    public function addVersionOfRecordArkField(string $hookName, FormComponent $form): void
    {
        if (!$form instanceof RelationForm || $form->getField('vorArk')) return;
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        if (!$context || !$this->vorArkEnabled((int) $context->getId())) return;

        // Legacy wizard/workflow paths contain the publication id; the new
        // dashboard does not, so its value is populated by an authorized read.
        $stored = '';
        if (preg_match('~/publications/([0-9]+)(?:[/?#]|$)~', (string) $form->action, $match)) {
            $publicationId = (int) $match[1];
            $publication = Repo::publication()->get($publicationId);
            if ($publication && $this->belongsToContext($publication, (int) $context->getId())) {
                $stored = $this->storedVorArk($publicationId);
            }
        }

        $form->addField(new FieldText('vorArk', [
            'label' => __('plugins.pubIds.simplearkpubid.relation.vorArk'),
            'description' => __('plugins.pubIds.simplearkpubid.relation.vorArk.description'),
            'value' => $stored,
            'size' => 'large',
            'showWhen' => ['relationStatus', Publication::PUBLICATION_RELATION_PUBLISHED],
        ]));
    }

    private function belongsToContext(Publication $publication, int $contextId): bool
    {
        $submission = Repo::submission()->get((int) $publication->getData('submissionId'));
        return $submission && (int) $submission->getData('contextId') === $contextId;
    }

    private function storedVorArk(int $publicationId): string
    {
        $stored = DB::table('publication_settings')
            ->where('publication_id', $publicationId)
            ->where('locale', '')
            ->where('setting_name', 'vorArk')
            ->value('setting_value');
        $ark = $this->normalizeVorArk($stored);
        return is_string($ark) ? $ark : '';
    }

    /**
     * Extend only the serialized publication output, not the writable schema.
     * OPS's own API authorizes reads; the dashboard helper fetches this value
     * through that existing endpoint, without adding an unauthenticated route.
     */
    private function extendVorArkPublicationMap(array $output, Publication $publication): array
    {
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        if ($context && $this->vorArkEnabled((int) $context->getId())
            && $this->belongsToContext($publication, (int) $context->getId())) {
            $output['vorArk'] = $this->storedVorArk((int) $publication->getId());
        }
        return $output;
    }

    /** Normalize and validate a bare ARK or a secure resolver link. */
    private function normalizeVorArk($value): ?string
    {
        if (!is_string($value) || strlen($value) > 512) return null;
        $value = trim($value);
        if ($value === '') return '';
        if (str_starts_with(strtolower($value), 'https://')) {
            if (!filter_var($value, FILTER_VALIDATE_URL)
                || parse_url($value, PHP_URL_USER) !== null
                || parse_url($value, PHP_URL_PASS) !== null
                || parse_url($value, PHP_URL_QUERY) !== null
                || parse_url($value, PHP_URL_FRAGMENT) !== null) return null;
            // Retain only the ARK identifier, not a remote page or markup.
            if (!preg_match('#/(ark:/?[A-Za-z0-9]{5,32}/[A-Za-z0-9._~:/%+\-]+)$#D', $value, $m)) return null;
            $value = $m[1];
        }
        $value = $this->normalizeArk($value);
        if (!preg_match('#^ark:/?[A-Za-z0-9]{5,32}/[A-Za-z0-9._~:/%+\-]+$#D', $value)) return null;
        return $value;
    }

    /**
     * Both workflows PUT /submissions/{id}/publications/{id}; OPS's special
     * /relate endpoint may also be used by older pages. Its controller strips
     * vorArk before calling the publication repository, so inspect the raw
     * request only after the native repository has validated the other fields.
     */
    private function isVorArkRelationEdit(Publication $publication, array $params): bool
    {
        if (!array_key_exists('relationStatus', $params)) return false;
        $submission = Repo::submission()->get((int) $publication->getData('submissionId'));
        $request = app('request');
        if (!$submission || !$request || !$request->isMethod('PUT')) return false;
        if (!$this->vorArkEnabled((int) $submission->getData('contextId'))) return false;
        return (int) $request->route('submissionId') === (int) $submission->getId()
            && (int) $request->route('publicationId') === (int) $publication->getId();
    }

    /** Validate the optional raw field before OPS saves other publication data. */
    public function validateVersionOfRecordArk(string $hookName, array $args): void
    {
        $publication = $args[1] ?? null;
        $params = $args[2] ?? [];
        if (!$publication instanceof Publication
            || !$this->isVorArkRelationEdit($publication, $params)) return;
        $request = app('request');
        if (!$request->exists('vorArk')) return;
        if ($this->normalizeVorArk($request->input('vorArk')) === null) {
            $errors = &$args[0];
            $errors['vorArk'] = [__('plugins.pubIds.simplearkpubid.relation.vorArk.invalid')];
        }
    }

    private function saveVersionOfRecordArkRelation(Publication $publication, array $params): void
    {
        if (!$this->isVorArkRelationEdit($publication, $params)) return;
        $request = app('request');
        $publicationId = (int) $publication->getId();
        if ((int) $params['relationStatus'] !== Publication::PUBLICATION_RELATION_PUBLISHED) {
            DB::table('publication_settings')->where('publication_id', $publicationId)
                ->where('locale', '')->where('setting_name', 'vorArk')->delete();
            return;
        }
        if (!$request->exists('vorArk')) return;
        $ark = $this->normalizeVorArk($request->input('vorArk'));
        if ($ark === null) throw new \InvalidArgumentException('Invalid ARK relation.');
        if ($ark === '') {
            DB::table('publication_settings')->where('publication_id', $publicationId)
                ->where('locale', '')->where('setting_name', 'vorArk')->delete();
            return;
        }
        DB::table('publication_settings')->updateOrInsert(
            ['publication_id' => $publicationId, 'locale' => '', 'setting_name' => 'vorArk'],
            ['setting_value' => $ark]
        );
    }

}
