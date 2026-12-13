<?php

namespace APP\plugins\pubIds\simplearkpubid\classes;

use APP\core\Application;
use APP\facades\Repo;
use Exception;
use Illuminate\Support\Facades\DB;
use PKP\config\Config;
use PKP\core\JSONMessage;
use PKP\db\DAORegistry;

/**
 * OMP-specific bulk actions and API services. Retains the publication/chapter
 * data model and deliberately does not rely on OJS issue/article DAOs.
 */
trait SimpleArkBulkApiTrait
{
    private array $apiMintRequestIds = [];

    public function hasApiToken($contextId): bool
    {
        return trim((string) $this->getSetting((int) $contextId, 'arkApiSecret')) !== '';
    }

    public function hasJatsToken($contextId): bool
    {
        return trim((string) $this->getSetting((int) $contextId, 'jatsTokenHash')) !== '';
    }

    private function arkSecretKey(): string
    {
        $root = trim((string) Config::getVar('files', 'files_dir'));
        if ($root === '' || !is_dir($root)) {
            throw new Exception('Private files directory unavailable.');
        }
        $path = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . '.simplearkpubid-api-key';
        if (!is_file($path)) {
            $handle = @fopen($path, 'x+b');
            if ($handle) {
                @chmod($path, 0600);
                fwrite($handle, random_bytes(32));
                fflush($handle);
                fclose($handle);
            }
        }
        $key = @file_get_contents($path);
        if (!is_string($key) || strlen($key) !== 32) {
            throw new Exception('API credential key unavailable.');
        }
        return $key;
    }

    private function arkEncryptToken(string $token): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $encrypted = openssl_encrypt($token, 'aes-256-gcm', $this->arkSecretKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($encrypted === false) {
            throw new Exception('Unable to encrypt API credential.');
        }
        return base64_encode($iv . $tag . $encrypted);
    }

    private function arkDecryptToken(int $contextId): string
    {
        $bytes = base64_decode((string) $this->getSetting($contextId, 'arkApiSecret'), true);
        if (!is_string($bytes) || strlen($bytes) < 29) {
            throw new Exception('API connection is not configured.');
        }
        $decrypted = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $this->arkSecretKey(), OPENSSL_RAW_DATA, substr($bytes, 0, 12), substr($bytes, 12, 16));
        if (!is_string($decrypted) || $decrypted === '') {
            throw new Exception('Invalid API credential.');
        }
        return $decrypted;
    }

    private function arkApiNaan(int $contextId): string
    {
        if (!preg_match('~^ark:/?([A-Za-z0-9]{1,32})$~D', trim((string) $this->getSetting($contextId, 'arkPrefix')), $matches)) {
            throw new Exception('An ARK namespace is required for the remote API.');
        }
        return $matches[1];
    }

    private function arkSafeApiUrl(string $url): string
    {
        $url = trim($url);
        if (strlen($url) > 512 || !filter_var($url, FILTER_VALIDATE_URL)
            || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null
            || parse_url($url, PHP_URL_FRAGMENT) !== null || parse_url($url, PHP_URL_QUERY) !== null
            || !preg_match('~/api/index\.php$~D', (string) parse_url($url, PHP_URL_PATH))) {
            throw new Exception('A full HTTPS API URL ending in /api/index.php is required.', 422);
        }
        return $url;
    }

    private function arkRemoteApiRequest(string $endpoint, string $token, array $body): array
    {
        require_once __DIR__ . '/ArkPublicApiTransport.php';
        [$raw,$http,$type] = \APP\plugins\pubIds\simplearkpubid\classes\ArkPublicApiTransport::post($this->arkSafeApiUrl($endpoint),$token,$body);
        $response = json_decode((string) $raw, true);
        if (!is_array($response)) {
            throw new Exception('Simple ARK API returned non-JSON data, HTTP ' . $http . ', content type ' . substr(preg_replace('/[^a-zA-Z0-9+\/;=._ -]/', '', $type), 0, 100), 502);
        }
        if ($http === 401 && ($response['code'] ?? '') === 'invalid_token') {
            throw new Exception('API token expired.', 401);
        }
        if ($http === 403 && ($response['code'] ?? '') === 'naan_mismatch') {
            throw new Exception('NAAN mismatch.', 403);
        }
        if ($http < 200 || $http >= 300 || empty($response['ok'])) {
            $code = preg_replace('/[^a-z0-9_]/', '', substr((string) ($response['code'] ?? 'request_failed'), 0, 64));
            throw new Exception('Simple ARK API HTTP ' . $http . ': ' . $code, $http >= 400 && $http < 600 ? $http : 0);
        }
        return $response;
    }

    private function arkFormatRemote(int $contextId, string $ark): string
    {
        $naan = $this->arkApiNaan($contextId);
        if (!preg_match('~^ark:/?([A-Za-z0-9]{1,32})/([^\s]+)$~D', $ark, $matches) || $matches[1] !== $naan) {
            throw new Exception('The remote API returned an ARK for another NAAN.');
        }
        return rtrim(trim((string) $this->getSetting($contextId, 'arkPrefix')), '/') . '/' . $matches[2];
    }

    /**
     * Ensure the press's primary language appears in public URLs whenever
     * that press uses language segments. Some OMP administrative requests
     * produce a URL without the segment even when a locale was requested.
     * Keep monolingual URLs and already-localized URLs untouched.
     */
    public function ensureCanonicalContextLocaleUrl(string $url, $context): string
    {
        if (!$context) return $url;
        $locale = trim((string) $context->getPrimaryLocale());
        $supported = $context->getSupportedLocales();
        if ($locale === '' || !is_array($supported) || count($supported) <= 1) return $url;

        $contextPath = trim((string) $context->getPath(), '/');
        $urlPath = parse_url($url, PHP_URL_PATH);
        if ($contextPath === '' || !is_string($urlPath)) return $url;
        $marker = '/' . rawurlencode($contextPath) . '/';
        $markerAt = strrpos($urlPath, $marker);
        if ($markerAt === false) return $url;

        $insertAt = $markerAt + strlen($marker);
        $nextSegment = explode('/', substr($urlPath, $insertAt), 2)[0];
        if ($nextSegment === $locale) return $url;
        $knownLocales = array_values($supported);
        if (array_keys($supported) !== range(0, count($supported) - 1)) {
            $knownLocales = array_merge($knownLocales, array_keys($supported));
        }
        if (in_array($nextSegment, $knownLocales, true)) return $url;

        $newPath = substr($urlPath, 0, $insertAt)
            . rawurlencode($locale) . '/' . substr($urlPath, $insertAt);
        $pathAt = strpos($url, $urlPath);
        if ($pathAt === false) return $url;
        return substr($url, 0, $pathAt) . $newPath . substr($url, $pathAt + strlen($urlPath));
    }

    private function arkCanonicalUrl(int $contextId, string $type, int $submissionId, int $chapterId = 0, int $publicationId = 0, ?string $language = null): string
    {
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        if (!$request || !$context || (int) $context->getId() !== $contextId) {
            throw new Exception('Unable to determine the press context for this canonical URL.');
        }
        $args = [$submissionId];
        if ($publicationId) { $args[] = "version"; $args[] = $publicationId; }
        if ($type === 'chapter') {
            if ($chapterId < 1) {
                throw new Exception('Chapter source ID required.');
            }
            $args[] = 'chapter';
            $args[] = $chapterId;
        }
        // Always select OMP's page router explicitly. Bulk actions and API
        // connection settings run under the component router, where
        // Request::url() would reject a book/chapter path.
        // Use the page route, even when invoked from the administration
        // component router. The press primary locale makes the generated
        // binding deterministic and directly usable by a remote resolver.
        $locale = $language ?: (string) $context->getPrimaryLocale();
        $url = (string) $request->getDispatcher()->url(
            $request,
            Application::ROUTE_PAGE,
            $context->getPath(),
            'catalog',
            'book',
            $args,
            null,
            null,
            false,
            $locale !== '' ? $locale : null
        );
        return $this->ensureCanonicalContextLocaleUrl($url, $context);
    }

    private function arkMintRequestId(array $operation, int $contextId, string $type, int $submissionId, int $publicationId, int $chapterId): string
    {
        // Distinguish private books, versions and chapter rows without sending their IDs.
        $key = hash('sha256', json_encode([$contextId,$type,$submissionId,$publicationId,$chapterId,$operation], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if (!isset($this->apiMintRequestIds[$key])) {
            $this->apiMintRequestIds[$key] = bin2hex(random_bytes(32));
        }
        return $this->apiMintRequestIds[$key];
    }

    private function arkMintRemote(int $contextId, string $type, int $submissionId, int $sourceChapterId = 0, int $publicationId = 0, int $chapterId = 0): string
    {
        ArkInstallationGuard::acquire();
        try {
            if ($type === 'chapter' && $chapterId <= 0) throw new Exception('A chapter row identifier is required.');
            $style = (string) $this->getSetting($contextId, 'arkMintStyle') ?: 'alphaSeq5cd';
            $shoulder = $this->ompShoulder($contextId, $publicationId, $type === 'chapter');
            $operation = [
                'action' => 'mint_v2', 'naan' => $this->arkApiNaan($contextId),
                'style' => $style, 'shoulder' => $shoulder,
                'object_type' => $type === 'chapter' ? 'chapter' : 'monograph',
                'url' => $this->arkPublicMintUrl($contextId,$type,$submissionId,$sourceChapterId,$publicationId),
            ];
            $operation['request_id'] = $this->arkMintRequestId($operation,$contextId,$type,$submissionId,$publicationId,$chapterId);
            $response = $this->arkRemoteApiRequest(
                (string) $this->getSetting($contextId, 'arkApiUrl'),
                $this->arkDecryptToken($contextId), $operation
            );
            $ark=$this->arkFormatRemote($contextId, (string) ($response['ark'] ?? ''));
            if (!$this->validatePubId($ark)) throw new Exception('Remote ARK is invalid.');
            if ($this->arkTaken($contextId,$ark)) throw new Exception('Remote ARK is already assigned.',409);
            return $ark;
        } catch (\Throwable $e) {
            error_log('[Simple ARK OMP] API mint failed context=' . $contextId . ' object=' . $type . ' submission=' . $submissionId . ': ' . $e->getMessage());
            throw $e;
        }
    }

    private function arkApiError(\Throwable $e): string
    {
        if ((int)$e->getCode() === 503) return __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy');
        if ((int)$e->getCode() === 409) return $this->getNotUniqueErrorMsg();
        if ((int) $e->getCode() === 401) return __('plugins.pubIds.simplearkpubid.manager.settings.api.expired');
        if ((int) $e->getCode() === 403) return __('plugins.pubIds.simplearkpubid.manager.settings.api.naanMismatch');
        return __('plugins.pubIds.simplearkpubid.manager.settings.api.mintFailed');
    }

    public function getArkResolverBaseUrlForApi(int $contextId): string
    {
        $base = trim((string) $this->getSetting($contextId, 'arkResolver'));
        return rtrim($base !== '' ? $base : 'https://n2t.net/', '/') . '/';
    }

    public function verifyJatsToken(int $contextId, string $token): bool
    {
        if (strlen($token) !== 64 || !ctype_xdigit($token)) return false;
        $hash = (string) $this->getSetting($contextId, 'jatsTokenHash');
        return strlen($hash) === 64 && hash_equals($hash, hash('sha256', $token));
    }

    /** The explicit API action returns an existing value without replacing it. */
    public function mintBookBySubmissionId(int $contextId, int $submissionId, int $publicationId = 0): string
    {
        if (!$this->getEnabled($contextId) || !$this->isObjectTypeEnabled('Publication', $contextId)) {
            throw new Exception('Monograph ARK identifiers are disabled.');
        }
        ArkInstallationGuard::acquire();
        return DB::transaction(function () use ($contextId, $submissionId, $publicationId) {
            $locked = DB::table('submissions')->where('submission_id', $submissionId)
                ->where('context_id', $contextId)->lockForUpdate()->first();
            if (!$locked || !$locked->current_publication_id) throw new Exception('Unknown submission.');
            $publicationId = $publicationId ?: (int) $locked->current_publication_id;
            $publication = Repo::publication()->get($publicationId);
            if (!$publication || (int) $publication->getData('submissionId') !== $submissionId) {
                throw new Exception('No current book publication.');
            }
            $existing = $this->installationStored('publication_settings',$publicationId);
            if ($existing !== '') {
                if ($this->installationExistingConflict($existing,'publication_settings',$publicationId)) throw new Exception('Existing ARK conflicts with another object.',409);
                return $existing;
            }
            $mode = $this->arkAssignmentMode($contextId);
            if ($mode === 'manual') throw new Exception('Automatic ARK assignment is disabled.');
            $ark = $mode === 'api'
                ? $this->arkMintRemote($contextId, 'monograph', $submissionId, 0, $publicationId)
                : $this->arkFreshCandidate($contextId, 'monograph', $submissionId, 0, [], $publicationId);
            $this->arkSavePublication($publicationId, $ark);
            if ($mode === 'mint') $this->arkAdvanceCounter($contextId, $ark);
            return $ark;
        }, 3);
    }

    /** The chapter ID may be its current chapter_id or stable source_chapter_id. */
    public function mintChapterById(int $contextId, int $submissionId, int $chapterId, int $publicationId = 0): array
    {
        if (!$this->getEnabled($contextId) || !$this->isObjectTypeEnabled('Chapter', $contextId)) {
            throw new Exception('Chapter ARK identifiers are disabled.');
        }
        ArkInstallationGuard::acquire();
        return DB::transaction(function () use ($contextId, $submissionId, $chapterId, $publicationId) {
            $locked = DB::table('submissions')->where('submission_id', $submissionId)
                ->where('context_id', $contextId)->lockForUpdate()->first();
            if (!$locked || !$locked->current_publication_id) throw new Exception('Unknown submission.');
            $currentPublicationId = $publicationId ?: (int) $locked->current_publication_id;
            if (!DB::table('publications')->where('publication_id',$currentPublicationId)->where('submission_id',$submissionId)->exists()) throw new Exception('Unknown publication.');
            $chapter = DB::table('submission_chapters')
                ->where('publication_id', $currentPublicationId)
                ->where(function ($query) use ($chapterId) {
                    $query->where('chapter_id', $chapterId)->orWhere('source_chapter_id', $chapterId);
                })->first(['chapter_id', 'source_chapter_id']);
            if (!$chapter) throw new Exception('Chapter is not part of the current publication.');
            $source = (int) ($chapter->source_chapter_id ?: $chapter->chapter_id);
            $existing = $this->installationStored('submission_chapter_settings',(int)$chapter->chapter_id);
            if ($existing !== '') {
                if ($this->installationExistingConflict($existing,'submission_chapter_settings',(int)$chapter->chapter_id)) throw new Exception('Existing ARK conflicts with another object.',409);
                return ['ark' => $existing, 'chapter_id' => (int)$chapter->chapter_id, 'source_chapter_id' => $source];
            }
            $mode = $this->arkAssignmentMode($contextId);
            if ($mode === 'manual') throw new Exception('Automatic ARK assignment is disabled.');
            $ark = $mode === 'api'
                ? $this->arkMintRemote($contextId, 'chapter', $submissionId, $source, $currentPublicationId, (int)$chapter->chapter_id)
                : $this->arkFreshCandidate($contextId, 'chapter', $submissionId, $source, [], $currentPublicationId);
            $this->arkSaveChapter((int) $chapter->chapter_id, $ark);
            if ($mode === 'mint') $this->arkAdvanceCounter($contextId, $ark);
            return ['ark' => $ark, 'chapter_id' => (int) $chapter->chapter_id, 'source_chapter_id' => $source];
        }, 3);
    }

    private function arkSavePublication(int $publicationId, string $ark): void
    {
        $dao = Repo::publication()->dao;
        if (!$publicationId || !Repo::publication()->get($publicationId)) throw new Exception('Unknown publication.');
        $this->installationAssert($ark,'publication_settings',$publicationId);
        if ($ark === '') $dao->deletePubId($publicationId, 'ark');
        else $dao->changePubId($publicationId, 'ark', $ark);
    }

    private function arkSaveChapter(int $chapterId, string $ark): void
    {
        $dao = DAORegistry::getDAO('ChapterDAO');
        if (!$dao || !$dao->getChapter($chapterId)) throw new Exception('Unknown chapter.');
        $this->installationAssert($ark,'submission_chapter_settings',$chapterId);
        if ($ark === '') $dao->deletePubId($chapterId, 'ark');
        else $dao->changePubId($chapterId, 'ark', $ark);
    }

    private function arkAssignmentMode(int $contextId): string
    {
        $mode = (string) $this->getSetting($contextId, 'arkAssignmentMode');
        return in_array($mode, ['manual', 'api'], true) ? $mode : 'mint';
    }

    /** Check all contexts and both object families, including unpublished versions. */
    private function arkTaken(int $contextId, string $ark, array $forbidden = []): bool
    {
        return isset($forbidden[$this->installationKey($ark)]) || $this->installationTaken($ark);
    }

    /** Uses the validated OJS generator for fresh identifiers, without changing existing values. */
    private function arkFreshCandidate(int $contextId, string $type, int $submissionId, int $sourceChapterId, array $forbidden = [], int $publicationId = 0): string
    {
        $prefix = rtrim(trim((string) $this->getSetting($contextId, 'arkPrefix')), '/');
        if ($prefix === '') throw new Exception('No ARK prefix configured.');
        $shoulder = $this->ompShoulder($contextId, $publicationId, $type === 'chapter');
        $style = (string) $this->getSetting($contextId, 'arkMintStyle') ?: 'alphaSeq5cd';
        $start = (int) $this->getSetting($contextId, $style === 'numSeq5cd' ? 'arkNumCounter' : 'arkAlphaCounter');
        $random = in_array($style,['numRand5cd','opaqueRand7cc'],true);
        $attempts = $random ? 100 : ($style === 'numSeq5cd' ? 100000 : strlen('0123456789abcdefghijkmnpqrstuvwxyz') ** 5);
        $occupied = null;
        $deadline=microtime(true)+3;
        for ($offset = 0; $offset < $attempts; $offset++) {
            if(microtime(true)>$deadline)throw new \RuntimeException('ARK candidate search time budget exhausted.',503);
            if (!$random && $offset === 16) $occupied = $this->installationOccupied($prefix);
            if ($style === 'numRand5cd') {
                $body = str_pad((string) random_int(0, 99999), 5, '0', STR_PAD_LEFT);
            } elseif ($style === 'numSeq5cd') {
                if ($start + $offset < 0) continue;
                if ($start + $offset > 99999) break;
                $body = str_pad((string) ($start + $offset), 5, '0', STR_PAD_LEFT);
            } elseif ($style === 'opaqueRand7cc') {
                $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
                $body = '';
                for ($i = 0; $i < 7; $i++) $body .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            } else {
                $body = $this->arkAlphaEncode(max(0, $start) + $offset);
                if ($body === null) break;
            }
            $candidate = $prefix . '/' . $shoulder . $body
                . ($style === 'opaqueRand7cc' ? $this->arkCheckCharacter($shoulder . $body) : $this->arkCheckDigit($shoulder . $body));
            if ($occupied !== null && isset($occupied[$this->installationKey($candidate)])) continue;
            if (!$this->arkTaken($contextId, $candidate, $forbidden)) return $candidate;
        }
        throw new Exception('Could not generate a unique ARK.');
    }

    private function arkCheckDigit(string $name): string
    {
        $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
        $sum = 0;
        for ($i = 0; $i < strlen($name); $i++) {
            $position = strpos($alphabet, strtolower($name[$i]));
            $sum += ($position === false ? 0 : $position) * ($i + 1);
        }
        return (string) ((10 - $sum % 10) % 10);
    }

    private function arkCheckCharacter(string $name): string
    {
        $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
        $sum = 0;
        for ($i = 0; $i < strlen($name); $i++) {
            $position = strpos($alphabet, strtolower($name[$i]));
            if ($position === false) throw new Exception('Invalid ARK character.');
            $sum += $position * ($i + 1);
        }
        return $alphabet[(strlen($alphabet) - ($sum % strlen($alphabet))) % strlen($alphabet)];
    }

    private function arkAlphaEncode(int $value): ?string
    {
        $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
        $base = strlen($alphabet);
        if ($value < 0 || $value >= $base ** 5) return null;
        $out = '';
        for ($i = 0; $i < 5; $i++) {
            $out = $alphabet[$value % $base] . $out;
            $value = intdiv($value, $base);
        }
        return $out;
    }

    private function arkAlphaDecode(string $value): ?int
    {
        $alphabet = '0123456789abcdefghijkmnpqrstuvwxyz';
        if (strlen($value) !== 5) return null;
        $number = 0;
        for ($i = 0; $i < 5; $i++) {
            $position = strpos($alphabet, $value[$i]);
            if ($position === false) return null;
            $number = $number * strlen($alphabet) + $position;
        }
        return $number;
    }

    private function arkAdvanceCounter(int $contextId, string $ark): void
    {
        $style = (string) $this->getSetting($contextId, 'arkMintStyle') ?: 'alphaSeq5cd';
        $suffix = substr($ark, strrpos($ark, '/') + 1);
        if (strlen($suffix) < 6) return;
        $body = substr($suffix, -6, 5);
        if ($style === 'numSeq5cd' && ctype_digit($body)) {
            $next = (int) $body + 1;
            if ($next > (int) $this->getSetting($contextId, 'arkNumCounter')) $this->updateSetting($contextId, 'arkNumCounter', $next, 'int');
        } elseif ($style === 'alphaSeq5cd') {
            $number = $this->arkAlphaDecode($body);
            if ($number !== null && $number + 1 > (int) $this->getSetting($contextId, 'arkAlphaCounter')) {
                $this->updateSetting($contextId, 'arkAlphaCounter', $number + 1, 'int');
            }
        }
    }

    private function arkCurrentTargets(int $contextId): array
    {
        $rows = DB::table('publications as p')->join('submissions as s','s.submission_id','=','p.submission_id')
            ->where('s.context_id',$contextId)->orderBy('s.submission_id')->orderBy('p.version')->orderBy('p.publication_id')
            ->get(['s.submission_id','p.publication_id']);
        $books=[]; $chapters=[];
        foreach ($rows as $row) {
            $pid=(int)$row->publication_id; $sid=(int)$row->submission_id;
            $books[$pid]=$sid;
            foreach(DB::table('submission_chapters')->where('publication_id',$pid)->orderBy('seq')->orderBy('chapter_id')->get(['chapter_id','source_chapter_id']) as $c) {
                $chapters[]=['submission_id'=>$sid,'publication_id'=>$pid,'chapter_id'=>(int)$c->chapter_id,'source_chapter_id'=>(int)($c->source_chapter_id?:$c->chapter_id)];
            }
        }
        return [$books,$chapters];
    }

    private function arkContextArkSet(int $contextId): array
    {
        $bookArks = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)->where('ps.setting_name', 'pub-id::ark')
            ->whereNotNull('ps.setting_value')->where('ps.setting_value', '<>', '')->pluck('ps.setting_value');
        $chapterArks = DB::table('submission_chapter_settings as cs')
            ->join('submission_chapters as c', 'c.chapter_id', '=', 'cs.chapter_id')
            ->join('publications as p', 'p.publication_id', '=', 'c.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)->where('cs.setting_name', 'pub-id::ark')
            ->whereNotNull('cs.setting_value')->where('cs.setting_value', '<>', '')->pluck('cs.setting_value');
        $set = [];
        foreach ([$bookArks, $chapterArks] as $values) {
            foreach ($values as $value) {
                $ark = $this->normalizeArk($value);
                if ($ark === '') continue;
                $set[$this->installationKey($ark)] = true;
            }
        }
        return $set;
    }

    private function arkBulkExecute(int $contextId, string $verb): array
    {
        $stats = ['books' => 0, 'chapters' => 0, 'skipped' => 0];
        if ($verb === 'bulkDelete') {
            $bookIds = DB::table('publication_settings as ps')
                ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
                ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
                ->where('s.context_id', $contextId)->where('ps.setting_name', 'pub-id::ark')
                ->whereNotNull('ps.setting_value')->where('ps.setting_value', '<>', '')
                ->pluck('p.publication_id');
            $chapterIds = DB::table('submission_chapter_settings as cs')
                ->join('submission_chapters as c', 'c.chapter_id', '=', 'cs.chapter_id')
                ->join('publications as p', 'p.publication_id', '=', 'c.publication_id')
                ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
                ->where('s.context_id', $contextId)->where('cs.setting_name', 'pub-id::ark')
                ->whereNotNull('cs.setting_value')->where('cs.setting_value', '<>', '')
                ->pluck('c.chapter_id');
            foreach ($bookIds as $pid) $this->arkSavePublication((int) $pid, '');
            foreach ($chapterIds as $cid) $this->arkSaveChapter((int) $cid, '');
            $stats['books'] = count($bookIds);
            $stats['chapters'] = count($chapterIds);
            return $stats;
        }

        $reassign = $verb === 'bulkReassign';
        $forbidden = $this->arkContextArkSet($contextId);
        [$books, $chapters] = $this->arkCurrentTargets($contextId);
        $mode = $this->arkAssignmentMode($contextId);
        if ($this->isObjectTypeEnabled('Publication', $contextId)) {
            foreach ($books as $pid => $sid) {
                if (!$reassign && $this->installationStored('publication_settings',$pid) !== '') {
                    $stats['skipped']++;
                    continue;
                }
                $ark = $mode === 'api' ? $this->arkMintRemote($contextId, 'monograph', (int) $sid, 0, $pid)
                    : $this->arkFreshCandidate($contextId, 'monograph', (int) $sid, 0, $forbidden, $pid);
                if (isset($forbidden[$this->installationKey($ark)])) throw new Exception('Generated ARK already exists.',409);
                $this->arkSavePublication($pid, $ark);
                if ($mode !== 'api') $this->arkAdvanceCounter($contextId, $ark);
                $forbidden[$this->installationKey($ark)] = true;
                $stats['books']++;
            }
        }
        if ($this->isObjectTypeEnabled('Chapter', $contextId)) {
            foreach ($chapters as $chapter) {
                $sid = $chapter['submission_id'];
                $source = $chapter['source_chapter_id'];
                if (!$reassign && $this->installationStored('submission_chapter_settings',$chapter['chapter_id']) !== '') {
                    $stats['skipped']++;
                    continue;
                }
                $ark = $mode === 'api' ? $this->arkMintRemote($contextId, 'chapter', $sid, $source, $chapter['publication_id'], $chapter['chapter_id'])
                    : $this->arkFreshCandidate($contextId, 'chapter', $sid, $source, $forbidden, $chapter['publication_id']);
                if (isset($forbidden[$this->installationKey($ark)])) throw new Exception('Generated ARK already exists.',409);
                $this->arkSaveChapter($chapter['chapter_id'], $ark);
                if ($mode !== 'api') $this->arkAdvanceCounter($contextId, $ark);
                $forbidden[$this->installationKey($ark)] = true;
                $stats['chapters']++;
            }
        }

        return $stats;
    }

    protected function arkHandleBulk(string $verb, $request)
    {
        if (!$request || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.postRequired'));
        }
        if (!method_exists($request, 'checkCSRF') || !$request->checkCSRF()) {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.csrfFailed'));
        }
        $context = $request->getContext();
        $contextId = $context ? (int) $context->getId() : 0;
        if (!$contextId || !$this->getEnabled($contextId)) {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.contextError'));
        }
        if ($verb !== 'bulkDelete') {
            if (!in_array($this->arkAssignmentMode($contextId), ['mint', 'api'], true)) {
                return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.mintModeRequired'));
            }
            if (!preg_match('/^ark:\/?[A-Za-z0-9]{1,32}$/', (string) $this->getSetting($contextId, 'arkPrefix'))) {
                return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.prefixRequired'));
            }
            if (!$this->isObjectTypeEnabled('Publication', $contextId) && !$this->isObjectTypeEnabled('Chapter', $contextId)) {
                return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.noObjectTypes'));
            }
        }
        if (function_exists('set_time_limit') && ((int)ini_get('max_execution_time')===0 || (int)ini_get('max_execution_time')>120)) @set_time_limit(120);
        try {
            ArkInstallationGuard::acquire();
            $stats = DB::transaction(function () use ($contextId, $verb) {
                // Lock the actual OMP press, not OJS journals or issues.
                $locked = DB::table('presses')->where('press_id', $contextId)->lockForUpdate()->first();
                if (!$locked) throw new Exception('Press not found.');
                return $this->arkBulkExecute($contextId, $verb);
            }, 3);
        } catch (\Throwable $e) {
            error_log('[Simple ARK OMP] Bulk action failed context=' . $contextId . ' action=' . $verb . ': ' . $e->getMessage());
            if ((int)$e->getCode() === 503) return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy'));
            return new JSONMessage(false, (int) $e->getCode() === 401
                ? __('plugins.pubIds.simplearkpubid.manager.settings.api.expired')
                : __('plugins.pubIds.simplearkpubid.manager.settings.bulk.failed'));
        }
        $suffix = $verb === 'bulkReassign' ? 'reassign' : ($verb === 'bulkDelete' ? 'delete' : 'assign');
        return new JSONMessage(true, [
            'message' => __('plugins.pubIds.simplearkpubid.manager.settings.bulk.completed.' . $suffix,
                ['books' => (int) $stats['books'], 'chapters' => (int) $stats['chapters'], 'skipped' => (int) $stats['skipped']]),
            'arkAlphaCounter' => (int) $this->getSetting($contextId, 'arkAlphaCounter'),
            'arkNumCounter' => (int) $this->getSetting($contextId, 'arkNumCounter'),
        ]);
    }

    /** The export and external initial import share exactly the same bindings. */
    private function arkPublicMintUrl(int $cid,string $type,int $sid,int $source,int $pid): string {
        $q=DB::table('publications as p')->join('submissions as s','s.submission_id','=','p.submission_id')->where('s.context_id',$cid)->where('s.submission_id',$sid)->where('p.publication_id',$pid)->where('p.status',3)->where('s.status',3);
        if($type==='chapter')$q->join('submission_chapters as c','c.publication_id','=','p.publication_id')->leftJoin('dois as cd',function($j){$j->on('cd.doi_id','=','c.doi_id')->on('cd.context_id','=','s.context_id');})->leftJoin('submission_chapter_settings as visible',function($j){$j->on('visible.chapter_id','=','c.chapter_id')->where('visible.setting_name','isPageEnabled');})->whereRaw('COALESCE(NULLIF(c.source_chapter_id,0),c.chapter_id) = ?',[$source])->where(function($v){$v->where('visible.setting_value','1')->orWhere(function($d){$d->whereNotNull('cd.doi')->where('cd.doi','<>','');});});
        return $q->exists()?$this->arkCanonicalUrl($cid,$type,$sid,$source,$pid):'';
    }
    private function arkCollectApiSyncRows($request): array {
        $cid=(int)$request->getContext()->getId();$naan=$this->arkApiNaan($cid);
        $ids=DB::table('publication_settings as a')->join('publications as p','p.publication_id','=','a.publication_id')->join('submissions as s','s.submission_id','=','p.submission_id')->where('s.context_id',$cid)->where('a.setting_name','pub-id::ark')->pluck('a.setting_value')->all();
        $chapters=DB::table('submission_chapter_settings as a')->join('submission_chapters as c','c.chapter_id','=','a.chapter_id')->join('publications as p','p.publication_id','=','c.publication_id')->join('submissions as s','s.submission_id','=','p.submission_id')->where('s.context_id',$cid)->where('a.setting_name','pub-id::ark')->pluck('a.setting_value')->all();
        $rows=[];foreach(array_merge($ids,$chapters) as $id){$id=$this->normalizeArk((string)$id);if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[ArkOmpResolver::key($id)]=$id."\tz OMP\t\n";}
        foreach($this->arkCollectBindings($request,true,true) as $line){$id=explode("\t",$line,2)[0];if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[ArkOmpResolver::key($id)]=$line;}
        return array_values($rows);
    }
    private function arkCollectBindings($request, bool $strict = false, bool $publicOnly = false): array
    {
        $context = $request ? $request->getContext() : null;
        if (!$context) return [];
        $contextId = (int) $context->getId();
        $bindings = [];
        try {
            // Include all assigned ARKs, including identifiers on previous
            // versions and resources whose publication is still being prepared.
            $books = DB::table('publication_settings as ps')
                ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
                ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
                ->where('s.context_id', $contextId)->when($publicOnly,fn($q)=>$q->where('p.status',3)->where('s.status',3))
                ->where('ps.setting_name', 'pub-id::ark')->whereNotNull('ps.setting_value')
                ->where('ps.setting_value', '<>', '')
                ->orderByRaw('CASE WHEN p.status = 3 AND s.status = 3 THEN 0 ELSE 1 END')->orderByRaw('CASE WHEN p.publication_id = s.current_publication_id THEN 0 ELSE 1 END')->orderByDesc('p.version')->get(['s.submission_id','p.publication_id', 'ps.setting_value as ark']);
            foreach ($books as $row) {
                $ark = $this->normalizeArk($row->ark);
                if ($ark !== '') {
                    $url = $this->arkCanonicalUrl($contextId, 'monograph', (int) $row->submission_id, 0, (int)$row->publication_id);
                    $this->arkAddBinding($bindings, $ark, $url);
                }
            }
            $chapters = DB::table('submission_chapter_settings as cs')
                ->join('submission_chapters as c', 'c.chapter_id', '=', 'cs.chapter_id')
                ->join('publications as p', 'p.publication_id', '=', 'c.publication_id')
                ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
                ->where('s.context_id', $contextId)->when($publicOnly,function($q){$q->where('p.status',3)->where('s.status',3)->leftJoin('dois as cd',function($j){$j->on('cd.doi_id','=','c.doi_id')->on('cd.context_id','=','s.context_id');})->leftJoin('submission_chapter_settings as visible',function($j){$j->on('visible.chapter_id','=','c.chapter_id')->where('visible.setting_name','isPageEnabled');})->where(function($v){$v->where('visible.setting_value','1')->orWhere(function($d){$d->whereNotNull('cd.doi')->where('cd.doi','<>','');});});})
                ->where('cs.setting_name', 'pub-id::ark')->whereNotNull('cs.setting_value')
                ->where('cs.setting_value', '<>', '')
                ->orderByRaw('CASE WHEN p.status = 3 AND s.status = 3 THEN 0 ELSE 1 END')->orderByRaw('CASE WHEN p.publication_id = s.current_publication_id THEN 0 ELSE 1 END')->orderByDesc('p.version')->orderBy('c.seq')
                ->get(['s.submission_id', 'p.publication_id','c.chapter_id', 'c.source_chapter_id', 'cs.setting_value as ark']);
            foreach ($chapters as $row) {
                $ark = $this->normalizeArk($row->ark);
                $source = (int) ($row->source_chapter_id ?: $row->chapter_id);
                if ($ark !== '') {
                    $url = $this->arkCanonicalUrl($contextId, 'chapter', (int) $row->submission_id, $source, (int)$row->publication_id);
                    $this->arkAddBinding($bindings, $ark, $url);
                }
            }
        } catch (\Throwable $e) {
            if ($strict) throw $e;
            error_log('[Simple ARK OMP] Export bindings: ' . $e->getMessage());
        }
        return array_values($bindings);
    }

    /** Repeated versions of the same ARK share one canonical binding. */
    private function arkAddBinding(array &$bindings, string $ark, string $url): void
    {
        $ark = $this->normalizeArk($ark);
        $key=ArkOmpResolver::key($ark);
        if (isset($bindings[$key])) {
            $old=explode("\t",trim($bindings[$key]),3)[2]??'';
            $family=static fn($u)=>preg_replace('~/version/[0-9]+(?=/|$)~','',$u);
            if ($family($old) !== $family($url)) {
                throw new Exception('The same ARK is assigned to different canonical resources.');
            }
            return;
        }
        $bindings[$key] = $ark . "\tz OMP\t" . $url . "\n";
    }

    protected function arkDownloadBindings($request): void
    {
        $context = $request ? $request->getContext() : null;
        if (!$context || !$this->getEnabled((int) $context->getId())) return;
        try {
            // A failed database lookup or URL conversion must not silently
            // produce an empty TSV that looks like a successful export.
            $lines = $this->arkCollectBindings($request, true);
        } catch (\Throwable $e) {
            error_log('[Simple ARK OMP] Export bindings failed: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo __('plugins.pubIds.simplearkpubid.manager.settings.bulk.failed');
            return;
        }
        while (ob_get_level()) @ob_end_clean();
        header('Content-Type: text/tab-separated-values; charset=utf-8');
        header('Content-Disposition: attachment; filename="simpleark_bindings_' . preg_replace('/[^A-Za-z0-9_-]+/', '-', $context->getPath()) . '_' . date('Ymd') . '.tsv"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo implode('', $lines);
        exit;
    }

    protected function arkHandleApiSettings(string $verb, $request)
    {
        if (!$request || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST'
            || !method_exists($request, 'checkCSRF') || !$request->checkCSRF()) {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.csrfFailed'));
        }
        $context = $request->getContext();
        $contextId = $context ? (int) $context->getId() : 0;
        if (!$contextId || !$this->getEnabled($contextId)) {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.contextError'));
        }
        try {
            if(in_array($verb,['rotateJatsToken','revokeJatsToken'],true)){
                require_once __DIR__.'/ArkJatsIngressGuard.php';
                $gate=ArkJatsIngressGuard::acquire($contextId);
                try {
                    if($verb==='revokeJatsToken'){
                        $this->updateSetting($contextId,'jatsTokenHash','','string');
                        return new JSONMessage(true,['message'=>__('plugins.pubIds.simplearkpubid.manager.settings.jats.revoked')]);
                    }
                    $token=bin2hex(random_bytes(32));
                    $this->updateSetting($contextId,'jatsTokenHash',hash('sha256',$token),'string');
                    return new JSONMessage(true,['message'=>__('plugins.pubIds.simplearkpubid.manager.settings.jats.created'),'token'=>$token]);
                } finally {ArkJatsIngressGuard::release($gate);}
            }
            $url = $this->arkSafeApiUrl((string) $request->getUserVar('arkApiUrl'));
            $token = trim((string) $request->getUserVar('arkApiToken'));
            if (!preg_match('/^[a-fA-F0-9]{64}$/D', $token)) throw new Exception('Invalid API token.');
            $naan = $this->arkApiNaan($contextId);
            $check=$this->arkRemoteApiRequest($url,$token,['action'=>'check','naan'=>$naan]);
            if((int)($check['protocol']??0)!==2)throw new Exception('Simple ARK API protocol 2 required.',502);
            $lines=$this->arkCollectApiSyncRows($request);
            $count = 0;
            $batch = [];
            foreach ($lines as $line) {
                $cells = explode("\t", rtrim($line, "\r\n"));
                if (count($cells) !== 3) throw new Exception('Invalid binding export row.');
                $batch[] = $cells;
                if (count($batch) === 400) {
                    $this->arkRemoteApiRequest($url, $token, ['action' => 'sync', 'naan' => $naan, 'bindings' => $batch]);
                    $count += count($batch);
                    $batch = [];
                }
            }
            if ($batch) {
                $this->arkRemoteApiRequest($url, $token, ['action' => 'sync', 'naan' => $naan, 'bindings' => $batch]);
                $count += count($batch);
            }
            $this->updateSetting($contextId, 'arkApiSecret', $this->arkEncryptToken($token), 'string');
            $this->updateSetting($contextId, 'arkApiUrl', $url, 'string');
            return new JSONMessage(true, ['message' => __('plugins.pubIds.simplearkpubid.manager.settings.api.connected'), 'imported' => $count]);
        } catch (\Throwable $e) {
            error_log('[Simple ARK OMP] API connection: ' . $e->getMessage());
            $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.connectionFailed';
            if ((int) $e->getCode() === 401) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.expired';
            elseif ((int) $e->getCode() === 403) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.naanMismatch';
            elseif ((int) $e->getCode() === 422) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.invalidUrl';
            elseif ((int) $e->getCode() === 502) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.invalidResponse';
            return new JSONMessage(false, __($key));
        }
    }
}
