<?php
/**
 * Simple ARK for OPS: shared bindings, version-specific minting and bulk operations.
 * ARK identifies a publication VERSION (publication_id), not the submission alone.
 */
namespace APP\plugins\pubIds\simplearkpubid\classes;

use APP\core\Application;
use APP\facades\Repo;
use Illuminate\Support\Facades\DB;
use PKP\config\Config;
use PKP\core\JSONMessage;

trait SimpleArkOpsApiTrait
{
    private array $opsMintRequestIds = [];

    public function hasApiToken(int $contextId): bool
    {
        return (string) $this->getSetting($contextId, 'arkApiSecret') !== '';
    }

    private function opsSecretKey(): string
    {
        $base = trim((string) Config::getVar('files', 'files_dir'));
        if ($base === '' || !is_dir($base)) throw new \RuntimeException('Private files directory unavailable.');
        $path = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . '.simplearkpubid-api-key';
        if (!is_file($path)) {
            $file = @fopen($path, 'x+b');
            if ($file) {
                @chmod($path, 0600);
                fwrite($file, random_bytes(32));
                fflush($file);
                fclose($file);
            }
        }
        $key = @file_get_contents($path);
        if (!is_string($key) || strlen($key) !== 32) throw new \RuntimeException('API credential key unavailable.');
        return $key;
    }

    private function opsEncryptToken(string $token): string
    {
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($token, 'aes-256-gcm', $this->opsSecretKey(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($ciphertext === false) throw new \RuntimeException('Unable to encrypt API credential.');
        return base64_encode($iv . $tag . $ciphertext);
    }

    private function opsDecryptToken(int $contextId): string
    {
        $raw = base64_decode((string) $this->getSetting($contextId, 'arkApiSecret'), true);
        if (!is_string($raw) || strlen($raw) < 29) throw new \RuntimeException('API connection is not configured.');
        $token = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $this->opsSecretKey(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if (!is_string($token) || $token === '') throw new \RuntimeException('Invalid API credential.');
        return $token;
    }

    private function opsApiNaan(int $contextId): string
    {
        if (!preg_match('~^ark:/?([0-9]{5}|s[0-9]{7}[0-9xX])$~D', trim((string) $this->getSetting($contextId, 'arkPrefix')), $m)) {
            throw new \InvalidArgumentException('Valid NAAN required for Simple ARK API.');
        }
        return $m[1];
    }

    private function opsSafeApiUrl(string $url): string
    {
        $url = trim($url);
        if (strlen($url) > 512 || !filter_var($url, FILTER_VALIDATE_URL)
            || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https'
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null
            || parse_url($url, PHP_URL_FRAGMENT) !== null || parse_url($url, PHP_URL_QUERY) !== null
            || !preg_match('~/api/index\.php$~D', (string) parse_url($url, PHP_URL_PATH))) {
            throw new \InvalidArgumentException('HTTPS API URL must end with /api/index.php.', 422);
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            throw new \InvalidArgumentException('A publicly reachable HTTPS API host is required.', 422);
        }
        if (filter_var($host, FILTER_VALIDATE_IP)
            && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \InvalidArgumentException('Private or reserved API address not permitted.', 422);
        }
        return $url;
    }

    private function opsApiRequest(string $url, string $token, array $body): array
    {
        require_once __DIR__ . '/ArkPublicApiTransport.php';
        [$raw,$http,$type] = \APP\plugins\pubIds\simplearkpubid\classes\ArkPublicApiTransport::post($this->opsSafeApiUrl($url),$token,$body);
        $result = json_decode((string) $raw, true);
        if (!is_array($result)) throw new \RuntimeException('API returned non-JSON response (HTTP ' . $http . ').', 502);
        if ($http === 401 && ($result['code'] ?? '') === 'invalid_token') throw new \RuntimeException('Expired API credential.', 401);
        if ($http === 403 && ($result['code'] ?? '') === 'naan_mismatch') throw new \RuntimeException('NAAN mismatch.', 403);
        if ($http < 200 || $http >= 300 || empty($result['ok'])) {
            $code = preg_replace('/[^a-z0-9_]/', '', substr((string) ($result['code'] ?? 'request_failed'), 0, 64));
            throw new \RuntimeException('Simple ARK API HTTP ' . $http . ': ' . $code, $http >= 400 && $http < 600 ? $http : 0);
        }
        return $result;
    }

    /** Keep native monolingual URLs; recover primary locale where the route requires it. */
    public function ensureCanonicalContextLocaleUrl(string $url, $context): string
    {
        if (!$context) return $url;
        $locale = trim((string) $context->getPrimaryLocale());
        $supported = $context->getSupportedLocales();
        if ($locale === '' || !is_array($supported) || count($supported) <= 1) return $url;
        $path = parse_url($url, PHP_URL_PATH);
        $contextPath = trim((string) $context->getPath(), '/');
        if (!$contextPath || !is_string($path)) return $url;
        $marker = '/' . rawurlencode($contextPath) . '/';
        $pos = strrpos($path, $marker);
        if ($pos === false) return $url;
        $at = $pos + strlen($marker);
        $next = explode('/', substr($path, $at), 2)[0];
        $known = array_values($supported);
        if (array_keys($supported) !== range(0, count($supported) - 1)) $known = array_merge($known, array_keys($supported));
        if ($next === $locale || in_array($next, $known, true)) return $url;
        $newPath = substr($path, 0, $at) . rawurlencode($locale) . '/' . substr($path, $at);
        $pathPos = strpos($url, $path);
        if ($pathPos === false) return $url;
        return substr($url, 0, $pathPos) . $newPath . substr($url, $pathPos + strlen($path));
    }

    /** Always address the exact publication version, even if it is the newest. */
    public function opsCanonicalVersionUrl(int $contextId, int $submissionId, int $publicationId): string
    {
        $request = Application::get()->getRequest();
        $context = $request ? $request->getContext() : null;
        if (!$request || !$context || (int) $context->getId() !== $contextId || !$submissionId || !$publicationId) {
            throw new \RuntimeException('OPS context or publication unavailable.');
        }
        $submission = Repo::submission()->get($submissionId, $contextId);
        if (!$submission) throw new \RuntimeException('Preprint not found in this server.');
        // Bind the persistent identifier to the numeric submission ID, never to a mutable urlPath.
        $locale = trim((string) $context->getPrimaryLocale());
        $url = (string) $request->getDispatcher()->url(
            $request, Application::ROUTE_PAGE, $context->getPath(), 'preprint', 'view',
            [$submissionId, 'version', $publicationId], null, null, false, $locale !== '' ? $locale : null
        );
        return $this->ensureCanonicalContextLocaleUrl($url, $context);
    }

    private function opsMintRequestId(array $body, int $contextId, int $submissionId, int $publicationId): string
    {
        // Private versions can share all transmitted parameters. Distinguish them locally.
        $key = hash('sha256', json_encode([$contextId,$submissionId,$publicationId,$body], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        if (!isset($this->opsMintRequestIds[$key])) $this->opsMintRequestIds[$key] = bin2hex(random_bytes(32));
        return $this->opsMintRequestIds[$key];
    }

    private function opsMintRemote(int $contextId, int $submissionId, int $publicationId, int $sectionId): string
    {
        ArkInstallationGuard::acquire();
        $body = [
            'action' => 'mint_v2', 'naan' => $this->opsApiNaan($contextId),
            'style' => (string) ($this->getSetting($contextId, 'arkMintStyle') ?: 'alphaSeq5cd'),
            'shoulder' => $this->getSectionShoulderForUi($contextId, $sectionId),
            'object_type' => 'preprint',
            'url' => DB::table('publications as p')->join('submissions as s','s.submission_id','=','p.submission_id')->where('s.context_id',$contextId)->where('s.submission_id',$submissionId)->where('p.publication_id',$publicationId)->where('s.status',3)->where('p.status',3)->exists()?$this->opsCanonicalVersionUrl($contextId,$submissionId,$publicationId):'',
        ];
        $body['request_id'] = $this->opsMintRequestId($body,$contextId,$submissionId,$publicationId);
        $result = $this->opsApiRequest(
            (string) $this->getSetting($contextId, 'arkApiUrl'),
            $this->opsDecryptToken($contextId), $body
        );
        $ark = $this->normalizeArk((string) ($result['ark'] ?? ''));
        if (!$this->validatePubId($ark) || !preg_match('~^ark:/?([0-9]{5}|s[0-9]{7}[0-9xX])/[^\s]+$~D', $ark, $m) || $m[1] !== $this->opsApiNaan($contextId)) {
            throw new \RuntimeException('Remote API returned an ARK from a different NAAN.');
        }
        $ark = rtrim(trim((string) $this->getSetting($contextId, 'arkPrefix')), '/') . '/' . preg_replace('~^ark:/?(?:[0-9]{5}|s[0-9]{7}[0-9xX])/~', '', $ark);
        if ($this->installationTaken($ark)) throw new \RuntimeException('Remote ARK is already assigned.',409);
        return $ark;
    }

    /** Existing IDs are read directly from publication_settings, regardless of version state. */
    private function opsCollectApiSyncRows($request): array {
        $cid=(int)$request->getContext()->getId();$naan=$this->opsApiNaan($cid);
        $ids=DB::table('publication_settings as a')->join('publications as p','p.publication_id','=','a.publication_id')->join('submissions as s','s.submission_id','=','p.submission_id')->where('s.context_id',$cid)->where('a.setting_name','pub-id::ark')->pluck('a.setting_value')->all();
        $rows=[];foreach($ids as $id){$id=$this->normalizeArk((string)$id);if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[preg_replace('~^ark:/?~','ark:',$id)]=$id."\tz OPS\t\n";}
        foreach($this->opsCollectBindings($request,true) as $line){$id=explode("\t",$line,2)[0];if(preg_match('~^ark:/?'.preg_quote($naan,'~').'/[^\s?#]+$~D',$id))$rows[preg_replace('~^ark:/?~','ark:',$id)]=$line;}
        return array_values($rows);
    }
    private function opsCollectBindings($request, bool $publicOnly=false): array
    {
        $context = $request ? $request->getContext() : null;
        if (!$context) throw new \RuntimeException('OPS context missing.');
        $contextId = (int) $context->getId();
        $rows = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)->when($publicOnly,fn($q)=>$q->where('p.status',3)->where('s.status',3))
            ->where('ps.setting_name', 'pub-id::ark')
            ->whereNotNull('ps.setting_value')->where('ps.setting_value', '<>', '')
            ->orderBy('s.submission_id')->orderBy('ps.publication_id')
            ->get(['ps.setting_value as ark', 'ps.publication_id', 's.submission_id']);
        $bindings = [];
        foreach ($rows as $row) {
            $ark = $this->normalizeArk($row->ark);
            if ($ark === '') continue;
            if (preg_match('/[\x00-\x1f\x7f]/', $ark)) throw new \RuntimeException('Invalid control character in stored ARK.');
            $url = $this->opsCanonicalVersionUrl($contextId, (int) $row->submission_id, (int) $row->publication_id);
            if (preg_match('/[\r\n\t]/', $url)) throw new \RuntimeException('Invalid control character in canonical URL.');
            $line = $ark . "\tz OPS\t" . $url . "\n";
            if (isset($bindings[$ark]) && $bindings[$ark] !== $line) throw new \RuntimeException('Duplicate ARK bound to different versions.');
            $bindings[$ark] = $line;
        }
        return array_values($bindings);
    }

    protected function opsDownloadBindings($request): void
    {
        $context = $request ? $request->getContext() : null;
        if (!$context || !$this->getEnabled((int) $context->getId())) return;
        try {
            $lines = $this->opsCollectBindings($request);
        } catch (\Throwable $e) {
            error_log('[Simple ARK OPS] Export failed: ' . $e->getMessage());
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo __('plugins.pubIds.simplearkpubid.manager.settings.bulk.failed');
            return;
        }
        while (ob_get_level()) @ob_end_clean();
        header('Content-Type: text/tab-separated-values; charset=utf-8');
        header('Content-Disposition: attachment; filename="simpleark_bindings_'
            . preg_replace('/[^A-Za-z0-9_-]+/', '-', $context->getPath()) . '_' . date('Ymd') . '.tsv"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        echo implode('', $lines);
        exit;
    }

    protected function opsHandleApiConnect($request)
    {
        if (!$request || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST'
            || !method_exists($request, 'checkCSRF') || !$request->checkCSRF()) {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.csrfFailed'));
        }
        $context = $request->getContext();
        $contextId = $context ? (int) $context->getId() : 0;
        if (!$contextId || !$this->getEnabled($contextId)) return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.contextError'));
        try {
            $url = $this->opsSafeApiUrl((string) $request->getUserVar('arkApiUrl'));
            $token = trim((string) $request->getUserVar('arkApiToken'));
            if (!preg_match('/^[a-fA-F0-9]{64}$/D', $token)) throw new \RuntimeException('Invalid API token.');
            $naan = $this->opsApiNaan($contextId);
            $check=$this->opsApiRequest($url,$token,['action'=>'check','naan'=>$naan]);
            if((int)($check['protocol']??0)!==2)throw new \RuntimeException('Simple ARK API protocol 2 required.',502);
            $bindings=$this->opsCollectApiSyncRows($request);
            $batch = [];
            foreach ($bindings as $line) {
                $cells = explode("\t", rtrim($line, "\r\n"));
                if (count($cells) !== 3) throw new \RuntimeException('Invalid TSV row.');
                $batch[] = $cells;
                if (count($batch) >= 400) {
                    $this->opsApiRequest($url, $token, ['action' => 'sync', 'naan' => $naan, 'bindings' => $batch]);
                    $batch = [];
                }
            }
            if ($batch) $this->opsApiRequest($url, $token, ['action' => 'sync', 'naan' => $naan, 'bindings' => $batch]);
            $this->updateSetting($contextId, 'arkApiSecret', $this->opsEncryptToken($token), 'string');
            $this->updateSetting($contextId, 'arkApiUrl', $url, 'string');
            return new JSONMessage(true, ['message' => __('plugins.pubIds.simplearkpubid.manager.settings.api.connected'), 'imported' => count($bindings)]);
        } catch (\Throwable $e) {
            error_log('[Simple ARK OPS] API connection failed: ' . $e->getMessage());
            $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.connectionFailed';
            if ((int) $e->getCode() === 401) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.expired';
            elseif ((int) $e->getCode() === 403) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.naanMismatch';
            elseif ((int) $e->getCode() === 422) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.invalidUrl';
            elseif ((int) $e->getCode() === 502) $key = 'plugins.pubIds.simplearkpubid.manager.settings.api.invalidResponse';
            return new JSONMessage(false, __($key));
        }
    }

    protected function opsHandleBulk(string $verb, $request)
    {
        if (!$request || strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST'
            || !method_exists($request, 'checkCSRF') || !$request->checkCSRF()) {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.csrfFailed'));
        }
        $context = $request->getContext();
        $contextId = $context ? (int) $context->getId() : 0;
        if (!$contextId || !$this->getEnabled($contextId)) return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.contextError'));
        if ($verb !== 'bulkDelete' && ($this->getAssignmentMode($contextId) === 'manual'
            || !$this->isObjectTypeEnabled('Publication', $contextId))) {
            return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.manager.settings.bulk.mintModeRequired'));
        }
        if (function_exists('set_time_limit') && ((int)ini_get('max_execution_time')===0 || (int)ini_get('max_execution_time')>120)) @set_time_limit(120);
        try {
            ArkInstallationGuard::acquire();
            $stats = DB::transaction(function() use ($contextId, $verb) {
                // Serialize counter changes for one OPS server.
                $server = DB::table('servers')->where('server_id', $contextId)->lockForUpdate()->first();
                if (!$server) throw new \RuntimeException('Server not found.');
                return $this->opsBulkApply($contextId, $verb);
            }, 3);
            $suffix = $verb === 'bulkReassign' ? 'reassign' : ($verb === 'bulkDelete' ? 'delete' : 'assign');
            return new JSONMessage(true, [
                'message' => __('plugins.pubIds.simplearkpubid.manager.settings.bulk.completed.' . $suffix,
                    ['versions' => $stats['versions'], 'skipped' => $stats['skipped']]),
                'arkAlphaCounter' => (int) $this->getSetting($contextId, 'arkAlphaCounter'),
                'arkNumCounter' => (int) $this->getSetting($contextId, 'arkNumCounter'),
            ]);
        } catch (\Throwable $e) {
            error_log('[Simple ARK OPS] Bulk ' . $verb . ': ' . $e->getMessage());
            if ((int)$e->getCode() === 503) return new JSONMessage(false, __('plugins.pubIds.simplearkpubid.editor.uniquenessBusy'));
            return new JSONMessage(false, (int) $e->getCode() === 401
                ? __('plugins.pubIds.simplearkpubid.manager.settings.api.expired')
                : __('plugins.pubIds.simplearkpubid.manager.settings.bulk.failed'));
        }
    }

    private function opsBulkApply(int $contextId, string $verb): array
    {
        $stats = ['versions' => 0, 'skipped' => 0];
        if ($verb === 'bulkDelete') {
            $ids = DB::table('publications as p')
                ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
                ->where('s.context_id', $contextId)->pluck('p.publication_id')->all();
            if ($ids) {
                $stats['versions'] = DB::table('publication_settings')->whereIn('publication_id', $ids)
                    ->where('setting_name', 'pub-id::ark')->delete();
            }
            return $stats;
        }
        $rows = DB::table('publications as p')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)
            // ARKs can be reserved before public release; preserve the version association.
            ->orderBy('s.submission_id')->orderBy('p.version')->orderBy('p.publication_id')
            ->get(['p.publication_id', 's.submission_id', 'p.section_id']);
        $existing = DB::table('publication_settings as ps')
            ->join('publications as p', 'p.publication_id', '=', 'ps.publication_id')
            ->join('submissions as s', 's.submission_id', '=', 'p.submission_id')
            ->where('s.context_id', $contextId)->where('ps.setting_name', 'pub-id::ark')
            ->whereNotNull('ps.setting_value')->where('ps.setting_value', '<>', '')
            ->get(['ps.publication_id', 'ps.setting_value']);
        $used = [];
        $byPublication = [];
        foreach ($existing as $item) {
            $value = $this->normalizeArk($item->setting_value);
            $used[$this->installationKey($value)] = true;
            $byPublication[(int) $item->publication_id] = $value;
        }
        foreach ($rows as $row) {
            $publicationId = (int) $row->publication_id;
            $sectionId = (int) $row->section_id;
            if ($verb === 'bulkAssign' && !empty($byPublication[$publicationId])) {
                ++$stats['skipped'];
                continue;
            }
            if ($this->getAssignmentMode($contextId) === 'api') {
                $ark = $this->opsMintRemote($contextId, (int) $row->submission_id, $publicationId, $sectionId);
            } else {
                $ark = $this->opsFreshCandidate($contextId,$sectionId,$used);
            }
            if (isset($used[$this->installationKey($ark)])) throw new \RuntimeException('Generated ARK already exists.',409);
            $this->installationAssert($ark,'publication_settings',$publicationId);
            DB::table('publication_settings')->updateOrInsert(
                ['publication_id' => $publicationId, 'locale' => '', 'setting_name' => 'pub-id::ark'],
                ['setting_value' => $ark]
            );
            $used[$this->installationKey($ark)] = true;
            $byPublication[$publicationId] = $ark;
            if ($this->getAssignmentMode($contextId) !== 'api') $this->advanceCounterForArk($contextId, $ark, $sectionId);
            ++$stats['versions'];
        }
        return $stats;
    }
}
