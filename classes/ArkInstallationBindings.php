<?php
namespace APP\plugins\pubIds\simplearkpubid\classes;

use APP\publication\Publication;
use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use APP\monograph\Chapter;

/** Copyright (c) 2026 Ismael Cáceres-Correa. Affiliation: Realidad e Historia. AGPL-3.0-only. */
trait ArkInstallationBindings
{
    private array $validatedPublicationArks = [];

    private function installationKey(string $ark): string
    {
        return ArkQualifierResolver::bindingKey($ark);
    }

    private function installationForms(string $ark): array
    {
        $key = $this->installationKey($ark);
        return [$key, 'ark:/' . substr($key, 4)];
    }

    private function installationTables(): array
    {
        return ['publication_settings'=>'publication_id','submission_chapter_settings'=>'chapter_id'];
    }

    /** Ignore only the exact target, never the context or publication status. */
    private function installationTaken(string $ark, string $type = '', int $id = 0): bool
    {
        if ($ark === '') return false;
        foreach ($this->installationTables() as $table => $column) {
            $query = DB::table($table)->where('setting_name','pub-id::ark')
                ->whereRaw("REPLACE(LOWER(TRIM(setting_value)), '-', '') IN (?, ?)", $this->installationForms($ark));
            if ($type === $table && $id > 0) $query->where($column, '<>', $id);
            if (ArkInstallationGuard::fresh($query)->first([$column]) !== null) return true;
        }
        return false;
    }

    private function installationExistingConflict(string $ark,string $table,int $id): bool
    {
        $books = DB::table('publication_settings as ps')->join('publications as p','p.publication_id','=','ps.publication_id')
            ->where('ps.setting_name','pub-id::ark')->whereRaw("REPLACE(LOWER(TRIM(ps.setting_value)), '-', '') IN (?,?)",$this->installationForms($ark));
        $chapters = DB::table('submission_chapter_settings as cs')->join('submission_chapters as c','c.chapter_id','=','cs.chapter_id')
            ->join('publications as p','p.publication_id','=','c.publication_id')
            ->where('cs.setting_name','pub-id::ark')->whereRaw("REPLACE(LOWER(TRIM(cs.setting_value)), '-', '') IN (?,?)",$this->installationForms($ark));
        if ($table === 'publication_settings') {
            $sid = (int)ArkInstallationGuard::fresh(DB::table('publications')->where('publication_id',$id))->value('submission_id');
            if (!$sid) return true;
            $books->where('p.submission_id','<>',$sid);
        } else {
            $row = ArkInstallationGuard::fresh(DB::table('submission_chapters as c')->join('publications as p','p.publication_id','=','c.publication_id')->where('c.chapter_id',$id))->first(['p.submission_id','c.source_chapter_id']);
            if (!$row) return true;
            $chapters->whereRaw('(p.submission_id <> ? OR COALESCE(NULLIF(c.source_chapter_id,0),c.chapter_id) <> ?)',[(int)$row->submission_id,(int)($row->source_chapter_id ?: $id)]);
        }
        return ArkInstallationGuard::fresh($books)->first(['ps.publication_id']) !== null || ArkInstallationGuard::fresh($chapters)->first(['cs.chapter_id']) !== null;
    }

    private function installationOccupied(string $prefix): array
    {
        $forms = array_map(static fn($s) => $s . '/%', $this->installationForms($prefix));
        $used = [];
        foreach ($this->installationTables() as $table => $column) {
            $query = DB::table($table)->where('setting_name','pub-id::ark')
                ->whereRaw("(REPLACE(LOWER(TRIM(setting_value)), '-', '') LIKE ? OR REPLACE(LOWER(TRIM(setting_value)), '-', '') LIKE ?)", $forms);
            foreach (ArkInstallationGuard::fresh($query)->pluck('setting_value') as $value) {
                $used[$this->installationKey((string)$value)] = true;
            }
        }
        return $used;
    }

    private function installationStored(string $table, int $id): string
    {
        $column = $this->installationTables()[$table];
        return $this->normalizeArk(ArkInstallationGuard::fresh(DB::table($table)
            ->where($column,$id)->where('setting_name','pub-id::ark')->where('locale',''))->value('setting_value'));
    }

    /** Preserve existing legacy bindings; do not create a new duplicate. */
    private function installationAssert(string $ark, string $table, int $id): void
    {
        ArkInstallationGuard::acquire();
        if ($ark === '' || $this->installationKey($ark) === $this->installationKey($this->installationStored($table,$id))) return;
        if (!$this->validatePubId($ark) || $this->installationTaken($ark,$table,$id)) {
            throw new \RuntimeException($this->getNotUniqueErrorMsg(),409);
        }
    }

    public function checkDuplicate($pubId, $pubObject, int $contextId): bool
    {
        $ark = $this->normalizeArk($pubId);
        $table = $pubObject instanceof Publication ? 'publication_settings' : '';
        if ($pubObject instanceof Chapter) $table = 'submission_chapter_settings';
        return !$this->installationTaken($ark,$table,$table ? (int)$pubObject->getId() : 0);
    }

    private function installationValidationLock(array &$errors): bool
    {
        try { ArkInstallationGuard::acquire(); return true; }
        catch (\Throwable $e) {
            error_log('[Simple ARK (PubID)] ' . $e->getMessage());
            $errors['pub-id::ark'] = [__('plugins.pubIds.simplearkpubid.editor.uniquenessBusy')];
            return false;
        }
    }

    public function guardPublicationStatusWrite($hook,$args): bool
    {
        $new = $args[0] ?? null;
        if (!$new instanceof Publication) return false;
        ArkInstallationGuard::acquire();
        $ark = $this->installationStored('publication_settings',(int)$new->getId());
        $new->setData('pub-id::ark',$ark === '' ? null : $ark);
        return false;
    }

    /** Native versioning inserts before Publication::version; remove only the copied value. */
    public function guardNewPublicationArk($hook,$args): bool
    {
        $new = $args[0] ?? null;
        if (!$new instanceof Publication || (int)$new->getData('version') < 2) return false;
        ArkInstallationGuard::acquire();
        $ark = $this->installationStored('publication_settings',(int)$new->getId());
        if ($ark !== '' && $this->installationTaken($ark,'publication_settings',(int)$new->getId())) {
            Repo::publication()->dao->deletePubId((int)$new->getId(),'ark');
            $new->setData('pub-id::ark',null);
        }
        return false;
    }

    /** Historical versions of one object are grouped for diagnostic purposes only. */
    public function getContextArkConflicts(int $contextId): array
    {
        $key = static fn($column) => "REPLACE(CASE WHEN LOWER(TRIM($column)) LIKE 'ark:/%' THEN CONCAT('ark:', SUBSTRING(LOWER(TRIM($column)), 6)) ELSE LOWER(TRIM($column)) END, '-', '')";
        $p = DB::table('publication_settings as ps')
            ->join('publications as p','p.publication_id','=','ps.publication_id')
            ->join('submissions as s','s.submission_id','=','p.submission_id')
            ->where('ps.setting_name','pub-id::ark')->whereNotNull('ps.setting_value')->where('ps.setting_value','<>','')
            ->selectRaw($key('ps.setting_value') . " AS ark_key, CONCAT('p:',p.submission_id) AS owner_key, s.context_id AS context_id");
        $c = DB::table('submission_chapter_settings as cs')
            ->join('submission_chapters as c','c.chapter_id','=','cs.chapter_id')
            ->join('publications as p','p.publication_id','=','c.publication_id')
            ->join('submissions as s','s.submission_id','=','p.submission_id')
            ->where('cs.setting_name','pub-id::ark')->whereNotNull('cs.setting_value')->where('cs.setting_value','<>','')
            ->selectRaw($key('cs.setting_value') . " AS ark_key, CONCAT('c:',p.submission_id,':',COALESCE(NULLIF(c.source_chapter_id,0),c.chapter_id)) AS owner_key, s.context_id AS context_id");
        $p->unionAll($c);
        $conflicts = DB::query()->fromSub($p,'ark_bindings')->select('ark_key')->groupBy('ark_key')
            ->havingRaw('COUNT(DISTINCT owner_key) > 1')
            ->havingRaw('SUM(CASE WHEN context_id = ? THEN 1 ELSE 0 END) > 0',[$contextId]);
        $count = (int)DB::query()->fromSub(clone $conflicts,'ark_conflicts')->useWritePdo()->count();
        $examples = $count ? DB::query()->fromSub($conflicts,'ark_conflicts')->useWritePdo()->orderBy('ark_key')->limit(20)->pluck('ark_key')->all() : [];
        return ['count'=>$count,'examples'=>$examples];
    }
}
