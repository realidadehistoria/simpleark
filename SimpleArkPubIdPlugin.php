<?php

/**
 * @file plugins/pubIds/urn/URNPubIdPlugin.php
 *
 * Copyright (c) 2014-2022 Simon Fraser University
 * Copyright (c) 2003-2022 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class SimpleArkPubIdPlugin
 *
 * @brief URN plugin class
 */

namespace APP\plugins\pubIds\simplearkpubid;

use APP\components\forms\publication\PublishForm;
use APP\core\Application;
use APP\publication\Publication;
use Illuminate\Support\Facades\DB;
use APP\plugins\pubIds\simplearkpubid\classes\ArkInstallationGuard;
use APP\plugins\pubIds\simplearkpubid\classes\ArkInstallationBindings;
use PKP\db\DAORegistry;
use APP\plugins\pubIds\simplearkpubid\classes\ArkQualifierResolver;
use APP\plugins\pubIds\simplearkpubid\classes\ArkCitationBridge;
use APP\plugins\pubIds\simplearkpubid\classes\ArkOmpResolver;
use APP\facades\Repo;
use APP\monograph\Chapter;
use APP\plugins\PubIdPlugin;
use APP\plugins\pubIds\simplearkpubid\classes\form\SimpleArkPubIdSettingsForm;
use APP\plugins\pubIds\simplearkpubid\pages\SimpleArkResolverHandler;
use APP\plugins\pubIds\simplearkpubid\pages\SimpleArkApiHandler;
use APP\plugins\pubIds\simplearkpubid\classes\SimpleArkBulkApiTrait;
use APP\publicationFormat\PublicationFormat;
use APP\template\TemplateManager;
use Illuminate\Support\Str;
use PKP\components\forms\FormComponent;
use PKP\components\forms\publication\PKPPublicationIdentifiersForm;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\RemoteActionConfirmationModal;
use PKP\plugins\Hook;
use PKP\submissionFile\SubmissionFile;
use PKP\config\Config;

class SimpleArkPubIdPlugin extends PubIdPlugin
{
    use SimpleArkBulkApiTrait;
    use ArkInstallationBindings;

    /**
     * @copydoc Plugin::register()
     *
     * @param null|mixed $mainContextId
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        if (Application::isUnderMaintenance()) {
            return $success;
        }
        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('Publication::version', [$this,'clearOmpBookVersion']);
            Hook::add('ChapterDAO::_fromRow', [$this,'clearOmpChapterClone']);
            Hook::add('CitationStyleLanguage::citation', [$this,'interceptOmpCitation']);
            Hook::add('Publication::validate', [$this, 'validatePublicationArk']);
            Hook::add('Publication::edit', [$this,'guardOmpPublicationEdit'], Hook::SEQUENCE_LATE);
            Hook::add('Publication::publish::before', [$this,'guardPublicationStatusWrite'], Hook::SEQUENCE_LATE);
            Hook::add('Publication::unpublish::before', [$this,'guardPublicationStatusWrite'], Hook::SEQUENCE_LATE);
            Hook::add('Publication::add', [$this,'guardNewPublicationArk'], Hook::SEQUENCE_NORMAL);
            Hook::add('Form::config::before', [$this, 'addPublicationFormFields']);
            Hook::add('LoadHandler', [$this, 'setLocalResolverHandler']);
            Hook::add('Templates::Common::Sidebar', [new \APP\plugins\pubIds\simplearkpubid\classes\ArkPublicHelp($this), 'display']);
            Hook::add('CatalogBookHandler::book', [$this, 'preparePublicArk']);
            Hook::add('TemplateManager::display', [$this, 'addFrontendArkDisplay']);
        }
        return $success;
    }

    //
    // Implement template methods from Plugin.
    //
    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName()
    {
        return __('plugins.pubIds.simplearkpubid.displayName');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription()
    {
        return __('plugins.pubIds.simplearkpubid.description');
    }


    //
    // Implement template methods from PubIdPlugin.
    //
    /**
     * @copydoc PKPPubIdPlugin::constructPubId()
     */
    public function constructPubId($pubIdPrefix, $pubIdSuffix, int $contextId)
    {
        $pubIdPrefix = rtrim(trim((string) $pubIdPrefix), '/');
        $pubIdSuffix = ltrim(trim((string) $pubIdSuffix), '/');
        if (stripos($pubIdSuffix, 'ark:') === 0) {
            return $this->normalizeArk($pubIdSuffix);
        }
        return ($pubIdPrefix && $pubIdSuffix) ? $pubIdPrefix . '/' . $pubIdSuffix : null;
    }

    /**
     * @copydoc PKPPubIdPlugin::getPubIdType()
     */
    public function getPubIdType()
    {
        return 'ark';
    }

    /**
     * @copydoc PKPPubIdPlugin::getPubIdDisplayType()
     */
    public function getPubIdDisplayType()
    {
        return 'ARK';
    }

    /**
     * @copydoc PKPPubIdPlugin::getPubIdFullName()
     */
    public function getPubIdFullName()
    {
        return 'Archival Resource Key';
    }

    /**
     * @copydoc PKPPubIdPlugin::getResolvingURL()
     */
    public function getResolvingURL(int $contextId, $pubId)
    {
        $resolverURL = trim((string) $this->getSetting($contextId, 'arkResolver'));
        if (!ArkCitationBridge::safeUrl($resolverURL)) $resolverURL='https://n2t.net/';
        return rtrim($resolverURL, '/') . '/' . $this->normalizeArk($pubId);
    }

    /**
     * @copydoc PKPPubIdPlugin::getPubIdMetadataFile()
     */
    public function getPubIdMetadataFile()
    {
        return $this->getTemplateResource('arkSuffixEdit.tpl');
    }

    /**
     * @copydoc PKPPubIdPlugin::addJavaScript()
     */
    public function addJavaScript($request, $templateMgr)
    {
        // No additional JavaScript is required.
    }

    /**
     * @copydoc PKPPubIdPlugin::getPubIdAssignFile()
     */
    public function getPubIdAssignFile()
    {
        return $this->getTemplateResource('arkAssign.tpl');
    }

    /**
     * @copydoc PKPPubIdPlugin::instantiateSettingsForm()
     */
    public function instantiateSettingsForm(int $contextId)
    {
        return new SimpleArkPubIdSettingsForm($this, $contextId);
    }

    /**
     * @copydoc PKPPubIdPlugin::getFormFieldNames()
     */
    public function getFormFieldNames()
    {
        return ['arkSuffix'];
    }

    /**
     * @copydoc PKPPubIdPlugin::getAssignFormFieldName()
     */
    public function getAssignFormFieldName()
    {
        return 'assignArk';
    }

    /**
     * @copydoc PKPPubIdPlugin::getPrefixFieldName()
     */
    public function getPrefixFieldName()
    {
        return 'arkPrefix';
    }

    /**
     * @copydoc PKPPubIdPlugin::getSuffixFieldName()
     */
    public function getSuffixFieldName()
    {
        return 'arkSuffix';
    }

    /**
     * @copydoc PKPPubIdPlugin::getLinkActions()
     */
    public function getLinkActions($pubObject)
    {
        $linkActions = [];
        $request = Application::get()->getRequest();
        $userVars = $request->getUserVars();
        $classNameParts = explode('\\', get_class($this)); // Separate namespace info from class name
        $userVars['pubIdPlugIn'] = end($classNameParts);
        // Clear object pub id
        $linkActions['clearPubIdLinkActionArk'] = new LinkAction(
            'clearPubId',
            new RemoteActionConfirmationModal(
                $request->getSession(),
                __('plugins.pubIds.simplearkpubid.editor.clearObjectsArk.confirm'),
                __('common.delete'),
                $request->url(null, null, 'clearPubId', null, $userVars),
                'negative'
            ),
            __('plugins.pubIds.simplearkpubid.editor.clearArk'),
            'delete',
            __('plugins.pubIds.simplearkpubid.editor.clearArk')
        );
        return $linkActions;
    }

    /**
     * @copydoc PKPPubIdPlugin::getSuffixPatternsFieldNames()
     */
    public function getSuffixPatternsFieldNames()
    {
        return [];
    }

    /**
     * @copydoc PKPPubIdPlugin::getDAOFieldNames()
     */
    public function getDAOFieldNames()
    {
        return ['pub-id::ark'];
    }

    /**
     * @copydoc PKPPubIdPlugin::isObjectTypeEnabled()
     */
    public function isObjectTypeEnabled($pubObjectType, int $contextId)
    {
        return (bool) $this->getSetting($contextId, "enable{$pubObjectType}Ark");
    }

    /**
     * @copydoc PKPPubIdPlugin::isObjectTypeEnabled()
     */
    public function getNotUniqueErrorMsg()
    {
        return __('plugins.pubIds.simplearkpubid.editor.arkNotUnique');
    }

    /**
     * Validate a publication's URN against the plugin's settings
     */
    public function validatePublicationArk(string $hookName, array $args): void
    {
        $errors = &$args[0]; $publication = $args[1] instanceof Publication ? $args[1] : null; $props = $args[2];
        if (!array_key_exists('pub-id::ark',$props)) return;
        $id = $publication ? (int)$publication->getId() : 0;
        unset($this->validatedPublicationArks[$id]);
        if (!$this->installationValidationLock($errors)) return;
        $raw = (string)($props['pub-id::ark'] ?? '');
        $ark = $this->normalizeArk($raw);
        if ($ark === '') return;
        $sid = $publication ? (int)$publication->getData('submissionId') : (int)($props['submissionId'] ?? 0);
        $submission = $sid ? Repo::submission()->get($sid) : null;
        if (!$submission || (!$publication && $raw !== $ark)) { $errors['pub-id::ark']=[__('plugins.pubIds.simplearkpubid.editor.invalidArk')]; return; }
        $contextId = (int)$submission->getData('contextId');
        $stored = $id ? $this->installationStored('publication_settings',$id) : '';
        if ($stored !== '' && $this->installationKey($stored) === $this->installationKey($ark)) return;
        $prefix = trim((string)$this->getSetting($contextId,'arkPrefix'));
        $mode = $this->arkAssignmentMode($contextId);
        if ($mode === 'api') {
            if (!$id) { $errors['pub-id::ark']=[__('plugins.pubIds.simplearkpubid.editor.invalidArk')]; return; }
            try { $ark=$this->arkMintRemote($contextId,'monograph',$sid,0,$id); }
            catch (\Throwable $e) { $errors['pub-id::ark']=[$this->arkApiError($e)]; return; }
        }
        if ($prefix && !str_starts_with($this->installationKey($ark),$this->installationKey(rtrim($prefix,'/')).'/')) {
            $errors['pub-id::ark']=[__('plugins.pubIds.simplearkpubid.editor.missingPrefix',['arkPrefix'=>$prefix])]; return;
        }
        if (!$this->validatePubId($ark)) { $errors['pub-id::ark']=[__('plugins.pubIds.simplearkpubid.editor.invalidArk')]; return; }
        if ($this->installationTaken($ark,'publication_settings',$id)) {
            if ($mode !== 'mint' || !$publication) { $errors['pub-id::ark']=[$this->getNotUniqueErrorMsg()]; return; }
            try { $ark=$this->arkFreshCandidate($contextId,'monograph',$sid,0,[],$id); }
            catch (\Throwable $e) { $errors['pub-id::ark']=[$this->getNotUniqueErrorMsg()]; return; }
        }
        if ($id) $this->validatedPublicationArks[$id]=['raw'=>$this->normalizeArk($raw),'ark'=>$ark];
    }

    public function guardOmpPublicationEdit($hook,$args): bool
    {
        $new=$args[0]??null; $old=$args[1]??null; $params=$args[2]??[];
        if (!$new instanceof Publication) return false;
        ArkInstallationGuard::acquire();
        $id=(int)$new->getId();
        $stored=$this->installationStored('publication_settings',$id);
        $ark=$stored;
        if (array_key_exists('pub-id::ark',$params)) {
            $raw=$this->normalizeArk($params['pub-id::ark']);
            $pending=$this->validatedPublicationArks[$id]??null;
            unset($this->validatedPublicationArks[$id]);
            $ark=$pending && $pending['raw']===$raw ? $pending['ark'] : $raw;
            if (!$pending && $old instanceof Publication && $raw===$this->normalizeArk($old->getData('pub-id::ark')) && $raw!=='') $ark=$stored;
            $submission=Repo::submission()->get((int)$new->getData('submissionId'));
            if (!$submission) throw new \RuntimeException('Unknown publication target.');
            $contextId=(int)$submission->getData('contextId');
            if (!$pending && $ark!=='' && $ark!==$stored && $this->arkAssignmentMode($contextId)==='api') {
                // No validated remote response: do not persist a provisional candidate.
                throw new \RuntimeException('Remote ARK assignment requires validation.',409);
            }
            $this->installationAssert($ark,'publication_settings',$id);
            if ($ark!=='' && $this->installationKey($ark)!==$this->installationKey($stored) && $this->arkAssignmentMode($contextId)==='mint') $this->arkAdvanceCounter($contextId,$ark);
        }
        $new->setData('pub-id::ark',$ark==='' ? null : $ark);
        return false;
    }

    /**
     * Add URN fields to the publication identifiers form
     */
    public function addPublicationFormFields(string $hookName, FormComponent $form): void
    {
        if ($form->id !== 'publicationIdentifiers') {
            return;
        }
        /** @var PKPPublicationIdentifiersForm $form */
        if (!$this->getSetting($form->submissionContext->getId(), 'enablePublicationArk')) {
            return;
        }

        $contextId = (int) $form->submissionContext->getId();
        $prefix = trim((string) $this->getSetting($contextId, 'arkPrefix'));
        if (!$prefix) {
            return;
        }
        $mode = $this->getAssignmentMode($contextId);
        if ($mode !== 'manual') {
            // Both local generation and API minting use the native assign/clear control.
            $pattern = $this->buildSuffix($contextId, $form->publication, 'Publication');
            $fieldData = [
                'label' => __('plugins.pubIds.simplearkpubid.editor.ark'),
                'value' => $form->publication->getData('pub-id::ark'),
                'prefix' => $prefix,
                'pattern' => $pattern,
                'contextInitials' => preg_replace('/[^-._;()\/A-Za-z0-9]/', '', Str::lower($form->submissionContext->getData('acronym', $form->submissionContext->getData('primaryLocale')) ?? '')),
                'isPForPress' => true,
                'submissionId' => $form->publication->getData('submissionId'),
                'separator' => '/',
                'assignIdLabel' => __('plugins.pubIds.simplearkpubid.editor.assignArk'),
                'clearIdLabel' => __('plugins.pubIds.simplearkpubid.editor.clearArk'),
                'missingPartsLabel' => __('plugins.pubIds.simplearkpubid.editor.missingParts'),
            ];
            $form->addField(new \PKP\components\forms\FieldPubId('pub-id::ark', $fieldData));
        } else {
            $form->addField(new \PKP\components\forms\FieldText('pub-id::ark', [
                'label' => __('plugins.pubIds.simplearkpubid.editor.ark'),
                'description' => __('plugins.pubIds.simplearkpubid.editor.manualArkHint'),
                'value' => $form->publication->getData('pub-id::ark'),
            ]));
        }
    }

    public function getPubId($pubObject)
    {
        if (!$pubObject || (!$pubObject instanceof Publication && !$pubObject instanceof Chapter)) {
            return null;
        }
        $stored = method_exists($pubObject, 'getStoredPubId')
            ? $this->normalizeArk($pubObject->getStoredPubId($this->getPubIdType()))
            : '';
        if ($stored) {
            return $stored;
        }

        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        $contextId = $context ? (int) $context->getId() : 0;
        $objectType = $pubObject instanceof Chapter ? 'Chapter' : 'Publication';
        if (!$contextId || !$this->isObjectTypeEnabled($objectType, $contextId)) {
            return null;
        }
        if ($pubObject instanceof Chapter && $this->getAssignmentMode($contextId) !== 'manual' && $request) {
            $assign = $request->getUserVar($this->getAssignFormFieldName());
            $confirmed = in_array($assign, ['1', 1, true, 'on', 'true'], true);
            if ($confirmed && $request->getUser() && strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'POST'
                && method_exists($request, 'checkCSRF') && $request->checkCSRF()) {
                $publication = Repo::publication()->get((int) $pubObject->getData('publicationId'));
                $submissionId = $publication ? (int) $publication->getData('submissionId') : 0;
                if ($submissionId && (int) $pubObject->getId()) {
                    $result = $this->mintChapterById($contextId, $submissionId,
                        (int) ($pubObject->getSourceChapterId() ?: $pubObject->getId()), (int)$pubObject->getData('publicationId'));
                    return $result['ark'];
                }
            }
        }
        if ($this->getAssignmentMode($contextId) === 'api') {
            // A preview must never mint an ARK. Only the explicit assignment
            // submitted through the native identifiers form can contact the API.
            $assign = $request ? $request->getUserVar($this->getAssignFormFieldName()) : null;
            $confirmed = in_array($assign, ['1', 1, true, 'on', 'true'], true);
            if (!$confirmed || !$request->getUser() || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST'
                || !method_exists($request, 'checkCSRF') || !$request->checkCSRF()) return null;
            if ($pubObject instanceof Chapter) {
                $publicationId = (int) $pubObject->getData('publicationId');
                $publication = Repo::publication()->get($publicationId);
                $submissionId = $publication ? (int) $publication->getData('submissionId') : 0;
                if (!$submissionId) return null;
                $result = $this->mintChapterById($contextId, $submissionId,
                    (int) ($pubObject->getSourceChapterId() ?: $pubObject->getId()), (int)$pubObject->getData('publicationId'));
                return $result['ark'];
            }
            $submissionId = (int) $pubObject->getData('submissionId');
            return $submissionId ? $this->mintBookBySubmissionId($contextId, $submissionId, (int)$pubObject->getId()) : null;
        }
        if ($this->getAssignmentMode($contextId) === 'manual') {
            return $pubObject instanceof Chapter
                ? $this->normalizeArk($pubObject->getData($this->getSuffixFieldName()))
                : null;
        }

        $ark = $this->constructPubId(
            $this->getSetting($contextId, 'arkPrefix'),
            $this->buildSuffix($contextId, $pubObject, $objectType),
            $contextId
        );
        // Candidate previews are read-only; the guarded mint transaction advances counters.
        return $ark;
    }

    public function getStoredPubIdNormalized($pubObject): string
    {
        return $pubObject ? $this->readStoredArk($pubObject) : '';
    }

    public function validatePubId($pubId)
    {
        return (bool) preg_match('~^ark:/?[A-Za-z0-9]{1,32}/[^\s<>"\x00-\x1f?#]+$~D', $this->normalizeArk($pubId));
    }

    public function verifyData($fieldName, $fieldValue, $pubObject, int $contextId, &$errorMsg)
    {
        if ($fieldName === $this->getSuffixFieldName() && trim((string) $fieldValue) !== '') {
            $ark = $this->constructPubId($this->getSetting($contextId, 'arkPrefix'), $fieldValue, $contextId);
            if (!$this->validatePubId($ark)) {
                $errorMsg = __('plugins.pubIds.simplearkpubid.editor.invalidArk');
                return false;
            }
            try { ArkInstallationGuard::acquire(); }
            catch (\Throwable $e) { $errorMsg = __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy'); return false; }
        }
        return parent::verifyData($fieldName, $fieldValue, $pubObject, $contextId, $errorMsg);
    }

    private function getAssignmentMode(int $contextId): string
    {
        return $this->arkAssignmentMode($contextId);
    }

    public function normalizeArk($ark): string
    {
        $ark = preg_replace('/\s+/', '', trim((string) $ark));
        $ark = preg_replace('/^ark\s*:/i', 'ark:', $ark);
        return (string) preg_replace('/^ark:\/+/', 'ark:/', $ark);
    }

    private function buildSuffix(int $contextId, $pubObject, string $objectType): string
    {
        $pid=(int)($objectType==='Chapter'?$pubObject->getData('publicationId'):$pubObject->getId());
        $pub=$objectType==='Chapter'?Repo::publication()->get($pid):$pubObject;
        if(!$pub || !$pid)return '';
        // Use the same generator as bulk/API assignment; an administrative preview does not advance counters.
        try {
            $ark=$this->arkFreshCandidate($contextId,$objectType==='Chapter'?'chapter':'monograph',(int)$pub->getData('submissionId'),0,[],$pid);
            return substr($ark,strrpos($ark,'/')+1);
        } catch (\Throwable $e) { error_log('[Simple ARK OMP preview] '.$e->getMessage()); return ''; }
    }

    private function advanceCounterForArk(int $contextId, string $ark): void
    {
        if ($this->arkAssignmentMode($contextId) === 'mint') $this->arkAdvanceCounter($contextId, $ark);
    }

    public function setLocalResolverHandler($hookName, $args)
    {
        $page =& $args[0];
        $op =& $args[1];
        $handler =& $args[3];
        if ($page === 'gateway' && strcasecmp((string)$op,'pubIdResolver')===0) { $op='resolve'; $handler=new SimpleArkResolverHandler($this); return true; }
        if ($page !== 'simpleark' || !in_array($op, ['resolve', 'status', 'api'], true)) {
            return false;
        }
        $handler = $op === 'api' ? new SimpleArkApiHandler($this) : new SimpleArkResolverHandler($this);
        return true;
    }

    public function resolveLocalArk($ark, $request, &$resource=null) {
        return (new ArkOmpResolver($this))->resolve($ark,$request,$resource);
    }
    public function ompVersionUrl(int $contextId,string $type,int $sid,int $source,int $pid,?string $locale=null): string {
        return $this->arkCanonicalUrl($contextId,$type,$sid,$source,$pid,$locale);
    }
    public function ompShoulderForUi(int $contextId,int $seriesId,bool $chapter=false): string {
        $raw=$this->getSetting($contextId,'collectionShoulders');
        $map=is_string($raw)?json_decode($raw,true):null;
        if (is_array($map)) return (string)($map[$seriesId][$chapter?'chapter':'book']??'');
        $book=trim((string)$this->getSetting($contextId,'arkShoulder'));
        return $chapter?(trim((string)$this->getSetting($contextId,'chapterShoulder'))?:$book):$book;
    }
    private function ompShoulder(int $contextId,int $pid,bool $chapter): string {
        $series=$pid?(int)DB::table('publications as p')->join('submissions as s','s.submission_id','=','p.submission_id')->where('s.context_id',$contextId)->where('p.publication_id',$pid)->value('p.series_id'):0;
        if ($series && !DB::table('series')->where('press_id',$contextId)->where('series_id',$series)->exists()) $series=0;
        return $this->ompShoulderForUi($contextId,$series,$chapter);
    }
    private array $ompClones=[];
    public function clearOmpBookVersion($hook,$args): bool {
        [$new,$old]=$args;
        if (!$new instanceof Publication || !$old instanceof Publication || $new->getId()===$old->getId()) return false;
        $submission=Repo::submission()->get((int)$new->getData('submissionId'));
        if (!$submission || !$this->getEnabled((int)$submission->getData('contextId'))) return false;
        ArkInstallationGuard::acquire();
        $this->ompClones[(int)$new->getId()]=(int)$old->getId();
        $ark=$this->readStoredArk($new);
        if ($ark!=='' && $ark===$this->readStoredArk($old)) { $this->arkSavePublication((int)$new->getId(),''); $new->setData('pub-id::ark',null); }
        return false;
    }
    public function clearOmpChapterClone($hook,$args): bool {
        $chapter=$args[0]??null;
        if (!$chapter instanceof Chapter) return false;
        $pid=(int)$chapter->getData('publicationId'); $old=$this->ompClones[$pid]??0;
        if (!$old) return false;
        // Only the OMP version() cloning operation may remove a copied identifier.
        $cloning=false;
        foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,24) as $frame) if (($frame['class']??'')==='APP\\publication\\Repository' && ($frame['function']??'')==='version') { $cloning=true; break; }
        if (!$cloning) return false;
        ArkInstallationGuard::acquire();
        $ark=$this->normalizeArk($chapter->getData('pub-id::ark'));
        if (!$ark) return false;
        $source=(int)($chapter->getSourceChapterId()?:$chapter->getId());
        $oldArk=DB::table('submission_chapters as c')->join('submission_chapter_settings as cs','cs.chapter_id','=','c.chapter_id')->where('c.publication_id',$old)->whereRaw('COALESCE(NULLIF(c.source_chapter_id,0),c.chapter_id) = ?',[$source])->where('cs.setting_name','pub-id::ark')->value('cs.setting_value');
        if (ArkOmpResolver::key($ark)===ArkOmpResolver::key($this->normalizeArk($oldArk))) {
            DB::table('submission_chapter_settings')->where('chapter_id',(int)$chapter->getId())->where('setting_name','pub-id::ark')->delete();
            $chapter->setData('pub-id::ark',null);
        }
        return false;
    }
    private ?ArkCitationBridge $ompCitationBridge=null;
    public function citationBridge(): ArkCitationBridge { return $this->ompCitationBridge??=new ArkCitationBridge($this); }
    public function interceptOmpCitation($hook,$args): bool { try { return $this->citationBridge()->citation($hook,$args); } catch (\Throwable $e) { error_log('[Simple ARK OMP CSL] '.$e->getMessage()); return false; } }
    public function preparePublicArk($hookName, $args)
    {
        $request = $args[0] ?? null;
        $publication = $args[2] ?? null;
        $chapter = $args[3] ?? null;
        $pubObject = $chapter ?: $publication;
        if (!$request || !$pubObject) {
            return false;
        }
        $ark = $this->readStoredArk($pubObject);
        TemplateManager::getManager($request)->assign('simpleArkViewedPublicationId',(int)$publication->getId());
        if (!$ark) {
            return false;
        }
        $context = $request->getContext();
        $contextId = $context ? (int) $context->getId() : 0;
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'simpleArkPublicId' => $ark,
            'simpleArkPublicUrl' => $this->getResolvingURL($contextId, $ark),
        ]);
        if (method_exists($pubObject, 'setData')) {
            $pubObject->setData('pub-id::ark', $ark);
        }
        if (method_exists($templateMgr, 'addHeader')) {
            $templateMgr->addHeader('simplearkpubid-dc', '<meta name="DC.Identifier.ARK" content="' . htmlspecialchars($ark, ENT_QUOTES, 'UTF-8') . '">');
            $templateMgr->addHeader('simplearkpubid-citation', '<meta name="citation_ark" content="' . htmlspecialchars($ark, ENT_QUOTES, 'UTF-8') . '">');
        }
        // Load the renderer here as well as through TemplateManager::display.
        // CatalogBookHandler::book is the authoritative point at which OMP has
        // already resolved the requested publication/chapter.
        $this->addFrontendArkDisplay('', [$templateMgr, 'frontend/pages/book.tpl']);
        return false;
    }

    /**
     * Load the public identifier renderer and expose the ARK bindings required
     * by OMP's book, chapter and catalogue templates. This avoids changes to
     * core/theme templates and therefore works with every theme that preserves
     * OMP's standard object classes.
     */
    public function addFrontendArkDisplay($hookName, $args)
    {
        $templateMgr = $args[0] ?? null;
        $template = (string) ($args[1] ?? '');
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        if (!$templateMgr || !$request || !$context || strpos($template, 'frontend/') === false) {
            return false;
        }

        $contextId = (int) $context->getId();
        $pluginUrl = rtrim($request->getBaseUrl(), '/') . '/' . trim($this->getPluginPath(), '/');
        $templateMgr->addStyleSheet(
            'simplearkpubid-public-v1008',
            $pluginUrl . '/styles/ark.css?v=2.0.0.0',
            ['contexts' => 'frontend', 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );
        $templateMgr->addJavaScript(
            'simplearkpubid-omp-public-v5',
            $pluginUrl . '/js/ompPublicIdentifiersV5.js?v=2.0.0.0',
            ['contexts' => 'frontend', 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );

        if (!method_exists($templateMgr, 'addHeader')) {
            return false;
        }

        $resolver = strtolower(trim((string) $this->getSetting($contextId, 'arkResolver')));
        $payload = [
            'version' => '2.0.0.0',
            'externalOption' => __('plugins.pubIds.simplearkpubid.externalOption'),
            'arkLogoClass' => 'simplearkpubid_idlogo--ark',
            'exactPage' => (bool)$templateMgr->getTemplateVars('simpleArkViewedPublicationId'),
            'current' => $templateMgr->getTemplateVars('simpleArkPublicId') ? [
                'ark' => (string) $templateMgr->getTemplateVars('simpleArkPublicId'),
                'url' => (string) $templateMgr->getTemplateVars('simpleArkPublicUrl'),
            ] : null,
            'books' => $this->getPublicBookArkBindings($contextId, $request, $context),
            'chapters' => $this->getPublicChapterArkBindings($contextId,(int)$templateMgr->getTemplateVars('simpleArkViewedPublicationId')),
        ];
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($json !== false) {
            $templateMgr->addHeader(
                'simplearkpubid-omp-config',
                '<script>window.simpleArkOmp=' . str_replace('</', '<\/', $json) . ';</script>'
            );
        }
        return false;
    }

    private function readStoredArk($pubObject): string
    {
        $ark = '';
        if (!$pubObject) return '';
        if (method_exists($pubObject, 'getStoredPubId')) {
            $ark = $this->normalizeArk($pubObject->getStoredPubId('ark'));
        }
        if (!$ark && method_exists($pubObject, 'getData')) {
            $ark = $this->normalizeArk($pubObject->getData('pub-id::ark'));
        }
        if ($ark) {
            return $ark;
        }

        if ($pubObject instanceof Chapter) {
            $id = (int) $pubObject->getId();
            $value = \Illuminate\Support\Facades\DB::table('submission_chapter_settings')
                ->where('chapter_id', $id)
                ->where('setting_name', 'pub-id::ark')
                ->value('setting_value');
        } else {
            $id = (int) $pubObject->getId();
            $value = \Illuminate\Support\Facades\DB::table('publication_settings')
                ->where('publication_id', $id)
                ->where('setting_name', 'pub-id::ark')
                ->value('setting_value');
        }
        return $this->normalizeArk($value);
    }

    private function getPublicBookArkBindings(int $contextId, $request, $context): array
    {
        $rows = \Illuminate\Support\Facades\DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)
            ->whereColumn('p.publication_id', 's.current_publication_id')->where('p.status',3)->where('s.status',3)
            ->where('ps.setting_name', 'pub-id::ark')
            ->whereNotNull('ps.setting_value')
            ->select(['s.submission_id', 'ps.setting_value as ark'])
            ->get();
        $bindings = [];
        foreach ($rows as $row) {
            $ark = $this->normalizeArk($row->ark);
            if (!$ark) {
                continue;
            }
            $submissionId = (int) $row->submission_id;
            $keys = [(string) $submissionId];
            try {
                $submission = Repo::submission()->get($submissionId);
                if ($submission && method_exists($submission, 'getBestId')) {
                    $keys[] = (string) $submission->getBestId();
                }
            } catch (\Throwable $e) {
                // The numeric submission id remains a valid catalogue key.
            }
            foreach (array_unique($keys) as $key) {
                $bindings[$key] = [
                    'ark' => $ark,
                    'url' => $this->getResolvingURL($contextId, $ark),
                ];
            }
        }
        return $bindings;
    }

    private function getPublicChapterArkBindings(int $contextId,int $publicationId=0): array
    {
        $rows = \Illuminate\Support\Facades\DB::table('submission_chapter_settings as scs')
            ->join('submission_chapters as sc', 'sc.chapter_id', '=', 'scs.chapter_id')
            ->join('publications as p', 'p.publication_id', '=', 'sc.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->leftJoin('dois as d', 'd.doi_id', '=', 'sc.doi_id')
            ->where('s.context_id', $contextId)
            ->when($publicationId,fn($q)=>$q->where('p.publication_id',$publicationId),fn($q)=>$q->whereColumn('p.publication_id','s.current_publication_id'))
            ->where('p.status',3)->where('s.status',3)
            ->where('scs.setting_name', 'pub-id::ark')
            ->whereNotNull('scs.setting_value')
            ->select(['sc.chapter_id', 'sc.source_chapter_id', 'scs.setting_value as ark', 'd.doi'])
            ->get();
        $bindings = [];
        foreach ($rows as $row) {
            $ark = $this->normalizeArk($row->ark);
            if ($ark) {
                $binding = [
                    'ark' => $ark,
                    'url' => $this->getResolvingURL($contextId, $ark),
                    'doi' => trim((string) $row->doi),
                    'titles' => \Illuminate\Support\Facades\DB::table('submission_chapter_settings')
                        ->where('chapter_id', (int) $row->chapter_id)
                        ->whereIn('setting_name', ['title', 'subtitle'])
                        ->pluck('setting_value')
                        ->filter()
                        ->values()
                        ->all(),
                ];
                $bindings[(string) ((int) $row->chapter_id)] = $binding;
                if ((int) $row->source_chapter_id) {
                    $bindings[(string) ((int) $row->source_chapter_id)] = $binding;
                }
            }
        }
        return $bindings;
    }

    public function displayPublicArk($hookName, $args)
    {
        // Smarty's {call_hook} passes [parameters, template, &output], not
        // [template manager]. Use OMP's active manager and the output slot.
        $request = Application::get()->getRequest();
        if (!$request) {
            return false;
        }
        $templateMgr = TemplateManager::getManager($request);
        if (!$templateMgr || !$templateMgr->getTemplateVars('simpleArkPublicId')) {
            return false;
        }
        $fragment = $templateMgr->fetch($this->getTemplateResource('publicArk.tpl'));
        $args[2] = (string) ($args[2] ?? '') . $fragment;
        return false;
    }

    public function setStoredPubId(&$pubObject,$pubId)
    {
        $ark = $this->normalizeArk($pubId);
        if ($pubObject instanceof Chapter) $this->arkSaveChapter((int)$pubObject->getId(),$ark);
        elseif ($pubObject instanceof Publication) $this->arkSavePublication((int)$pubObject->getId(),$ark);
        else throw new \RuntimeException('Unsupported ARK assignment target.');
        $pubObject->setStoredPubId('ark',$ark === '' ? null : $ark);
    }

    public function manage($args, $request)
    {
        $verb = $args[0] ?? ($request ? $request->getUserVar('verb') : null);
        if ($verb === 'exportBindings') {
            $this->arkDownloadBindings($request);
            return true;
        }
        if ($verb === 'connectApi' || $verb === 'rotateJatsToken' || $verb === 'revokeJatsToken') {
            return $this->arkHandleApiSettings($verb, $request);
        }
        // The parent PKP handler also reads the request verb. Do not let an
        // inherited clear/assign action bypass the POST/CSRF bulk guard.
        $requestVerb = $request ? $request->getUserVar('verb') : null;
        if ($requestVerb === 'clearPubIds' || $requestVerb === 'assignPubIds') $verb = $requestVerb;
        if ($verb === 'assignPubIds') $verb = 'bulkAssign';
        if ($verb === 'clearPubIds') $verb = 'bulkDelete';
        if (in_array($verb, ['bulkAssign', 'bulkReassign', 'bulkDelete'], true)) {
            return $this->arkHandleBulk($verb, $request);
        }
        return parent::manage($args, $request);
    }

    /**
     * Show URN during final publish step
     */
    public function addPublishFormNotice(string $hookName, FormComponent $form): void
    {
        if ($form->id !== 'publish' || !empty($form->errors)) {
            return;
        }
        /** @var PublishForm $form */
        $submission = Repo::submission()->get($form->publication->getData('submissionId'));
        $publicationUrnEnabled = $this->getSetting($submission->getData('contextId'), 'enablePublicationURN');
        $chapterUrnEnabled = $this->getSetting($submission->getData('contextId'), 'enableChapterURN');
        $publicationFormatUrnEnabled = $this->getSetting($submission->getData('contextId'), 'enableRepresentationURN');
        $submissionFileUrnEnabled = $this->getSetting($submission->getData('contextId'), 'enableSubmissionFileURN');
        $warningIconHtml = '<span class="fa fa-exclamation-triangle pkpIcon--inline"></span>';

        if (!$publicationUrnEnabled && !$chapterUrnEnabled && !$publicationFormatUrnEnabled && !$submissionFileUrnEnabled) {
            return;

            // Use a simplified view when only assigning to the publication
        } elseif ($publicationFormatUrnEnabled && !$chapterUrnEnabled && !$publicationFormatUrnEnabled && !$submissionFileUrnEnabled) {
            if ($form->publication->getData('pub-id::other::urn')) {
                $msg = __('plugins.pubIds.urn.editor.preview.publication', ['urn' => $form->publication->getData('pub-id::other::urn')]);
            } else {
                $msg = '<div class="pkpNotification pkpNotification--warning">' . $warningIconHtml . __('plugins.pubIds.urn.editor.preview.publication.none') . '</div>';
            }
            $form->addField(new \PKP\components\forms\FieldHTML('urn', [
                'description' => $msg,
                'groupId' => 'default',
            ]));
            return;

            // Show a table if probably more than one URN is going to be created
        } else {
            $urnTableRows = [];
            if ($publicationUrnEnabled) {
                if ($form->publication->getData('pub-id::other::urn')) {
                    $urnTableRows[] = [$form->publication->getData('pub-id::other::urn'), 'Publication'];
                } else {
                    $urnTableRows[] = [$warningIconHtml . __('submission.status.unassigned'), 'Publication'];
                }
            }
            if ($chapterUrnEnabled) {
                /** @var Chapter $chapter */
                foreach ((array) $form->publication->getData('chapters') as $chapter) {
                    if ($chapter->getStoredPubId('other::urn')) {
                        $urnTableRows[] = [$chapter->getStoredPubId('other::urn'), __('plugins.pubIds.urn.editor.preview.chapters', ['chapterLabel' => $chapter->getLocalizedTitle()])];
                    } else {
                        $urnTableRows[] = [$warningIconHtml . __('submission.status.unassigned'),__('plugins.pubIds.urn.editor.preview.chapters', ['chapterLabel' => $chapter->getLocalizedTitle()])];
                    }
                }
            }
            if ($publicationFormatUrnEnabled) {
                /** @var PublicationFormat $publicationFormat */
                foreach ((array) $form->publication->getData('publicationFormats') as $publicationFormat) {
                    if ($publicationFormat->getStoredPubId('other::urn')) {
                        $urnTableRows[] = [$publicationFormat->getStoredPubId('other::urn'), __('plugins.pubIds.urn.editor.preview.publicationFormats', ['publicationFormatLabel' => $publicationFormat->getLocalizedName()])];
                    } else {
                        $urnTableRows[] = [$warningIconHtml . __('submission.status.unassigned'),__('plugins.pubIds.urn.editor.preview.publicationFormats', ['publicationFormatLabel' => $publicationFormat->getLocalizedName()])];
                    }
                }
            }
            if ($submissionFileUrnEnabled) {
                $submissionFiles = Repo::submissionFile()
                    ->getCollector()
                    ->filterBySubmissionIds([$form->publication->getData('submissionId')])
                    ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_PROOF])
                    ->getMany();

                /** @var SubmissionFile $submissionFile */
                foreach ($submissionFiles as $submissionFile) {
                    if ($submissionFile->getStoredPubId('other::urn')) {
                        $urnTableRows[] = [$submissionFile->getStoredPubId('other::urn'), __('plugins.pubIds.urn.editor.preview.submissionFiles', ['submissionFileLabel' => $submissionFile->getLocalizedData('name')])];
                    } else {
                        $urnTableRows[] = [$warningIconHtml . __('submission.status.unassigned'),__('plugins.pubIds.urn.editor.preview.submissionFiles', ['submissionFileLabel' => $submissionFile->getLocalizedData('name')])];
                    }
                }
            }
            if (!empty($urnTableRows)) {
                $table = '<table class="pkpTable"><thead><tr>' .
                    '<th>' . __('plugins.pubIds.urn.displayName') . '</th>' .
                    '<th>' . __('plugins.pubIds.urn.editor.preview.objects') . '</th>' .
                    '</tr></thead><tbody>';
                foreach ($urnTableRows as $urnTableRow) {
                    $table .= '<tr><td>' . $urnTableRow[0] . '</td><td>' . $urnTableRow[1] . '</td></tr>';
                }
                $table .= '</tbody></table>';
            }
            $form->addField(new \PKP\components\forms\FieldHTML('urn', [
                'description' => $table,
                'groupId' => 'default',
            ]));
        }
    }

    /**
     * Load the FieldUrn Vue.js component into Vue.js
     */
    public function loadUrnFieldComponent(string $hookName, array $args): void
    {
        $templateMgr = $args[0];
        $template = $args[1];

        if ($template !== 'dashboard/editors.tpl') {
            return;
        }

        $context = Application::get()->getRequest()->getContext();
        $suffixType = $this->getSetting($context->getId(), 'urnSuffix');

        $appyCheckNumber = $this->getSetting($context->getId(), 'urnCheckNo');

        if ($appyCheckNumber) {
            // Load the checkNumber.js file that is required for URN fields
            $this->addJavaScript(Application::get()->getRequest(), TemplateManager::getManager(Application::get()->getRequest()));
        }

        if ($suffixType === 'default' || $suffixType === 'pattern') {
            $templateMgr->addJavaScript(
                'field-pub-id-urn-component',
                Application::get()->getRequest()->getBaseUrl() . '/' . $this->getPluginPath() . '/js/FieldPubIdUrn.js',
                [
                    'contexts' => 'backend',
                    'priority' => TemplateManager::STYLE_SEQUENCE_LAST,
                ]
            );
        } else {
            $templateMgr->addJavaScript(
                'field-text-urn-component   ',
                Application::get()->getRequest()->getBaseUrl() . '/' . $this->getPluginPath() . '/js/FieldTextUrn.js',
                [
                    'contexts' => 'backend',
                    'priority' => TemplateManager::STYLE_SEQUENCE_LAST,
                ]
            );

            $templateMgr->addStyleSheet(
                'field-text-urn-component   ',
                '
                    .pkpFormField--urn__input {
                        display: inline-block;
                    }
                ',
                [
                    'contexts' => 'backend',
                    'inline' => true,
                    'priority' => TemplateManager::STYLE_SEQUENCE_LAST,
                ]
            );
        }
    }


    //
    // Private helper methods
    //
    /**
     * Get the last, check number.
     * Algorithm (s. http://www.persistent-identifier.de/?link=316):
     *  every URN character is replaced with a number according to the conversion table,
     *  every number is multiplied by it's position/index (beginning with 1),
     *  the numbers' sum is calculated,
     *  the sum is divided by the last number,
     *  the last number of the quotient before the decimal point is the check number.
     */
    public function _calculateCheckNo($urn)
    {
        $urnLower = strtolower($urn);
        $conversionTable = ['9' => '41', '8' => '9', '7' => '8', '6' => '7', '5' => '6', '4' => '5', '3' => '4', '2' => '3', '1' => '2', '0' => '1', 'a' => '18', 'b' => '14', 'c' => '19', 'd' => '15', 'e' => '16', 'f' => '21', 'g' => '22', 'h' => '23', 'i' => '24', 'j' => '25', 'k' => '42', 'l' => '26', 'm' => '27', 'n' => '13', 'o' => '28', 'p' => '29', 'q' => '31', 'r' => '12', 's' => '32', 't' => '33', 'u' => '11', 'v' => '34', 'w' => '35', 'x' => '36', 'y' => '37', 'z' => '38', '-' => '39', ':' => '17', '_' => '43', '/' => '45', '.' => '47', '+' => '49'];
        $newURN = '';
        for ($i = 0; $i < strlen($urnLower); $i++) {
            $char = $urnLower[$i];
            $newURN .= $conversionTable[$char];
        }
        $sum = 0;
        for ($j = 1; $j <= strlen($newURN); $j++) {
            $sum = $sum + ($newURN[$j - 1] * $j);
        }
        $lastNumber = $newURN[strlen($newURN) - 1];
        $quot = $sum / $lastNumber;
        $quotRound = floor($quot);
        $quotString = (string)$quotRound;
        return $quotString[strlen($quotString) - 1];
    }
}
