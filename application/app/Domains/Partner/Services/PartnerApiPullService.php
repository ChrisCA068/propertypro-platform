<?php

namespace App\Domains\Partner\Services;

use App\Domains\Audit\Models\AuditLog;
use App\Domains\Partner\Enums\ApiPullAuthType;
use App\Domains\Partner\Enums\FeedSourceType;
use App\Domains\Partner\Enums\FeedStatus;
use App\Domains\Partner\Enums\PartnerVerificationStatus;
use App\Domains\Partner\Models\PartnerListingFeed;
use App\Models\User;
use App\Notifications\PlatformAlertNotification;
use App\Support\SafeNotificationDispatcher;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use JsonException;
use Throwable;

/**
 * Sandboxed outbound HTTPS connector for FeedSourceType::API_PULL.
 * Enforces SSRF/DNS-rebinding protection, redirect blocking, timeouts, and size caps.
 */
class PartnerApiPullService
{
    public const MAX_RESPONSE_BYTES = 2097152; // 2 MB
    public const CONNECT_TIMEOUT_SECONDS = 5;
    public const REQUEST_TIMEOUT_SECONDS = 15;

    public function __construct(
        private readonly PartnerListingFeedIngestionService $ingestionService,
    ) {}

    /**
     * Validate HTTPS-only endpoint URL and resolve to a public IP (blocking private/loopback/metadata ranges).
     *
     * @return array{host: string, ip: string}
     */
    public function validateAndResolveUrl(string $url): array
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            throw new InvalidArgumentException('API pull endpoint must use HTTPS.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new InvalidArgumentException('API pull endpoint must not contain embedded URL credentials.');
        }

        $port = $parts['port'] ?? null;
        if ($port !== null && (int) $port !== 443) {
            throw new InvalidArgumentException('API pull endpoint must use standard HTTPS port 443.');
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            throw new InvalidArgumentException('API pull endpoint must use a valid public hostname, not an IP literal.');
        }

        $ips = $this->resolveHostIps($host);
        if ($ips === []) {
            throw new InvalidArgumentException('API pull hostname could not be resolved.');
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new InvalidArgumentException('API pull endpoint resolved to a blocked private, loopback, or metadata IP address.');
            }
        }

        return [
            'host' => $host,
            'ip'   => $ips[0],
        ];
    }

    /**
     * @return array<string, int>
     */
    public function pull(PartnerListingFeed $feed, User $actor): array
    {
        $partner = $feed->partner()->firstOrFail();

        if ($partner->verification_status !== PartnerVerificationStatus::VERIFIED) {
            throw new InvalidArgumentException('Only verified partners may sync API pull feeds.');
        }

        if ($feed->source_type !== FeedSourceType::API_PULL) {
            throw new InvalidArgumentException('Feed source type must be api_pull.');
        }

        if ($feed->status !== FeedStatus::ACTIVE) {
            throw new InvalidArgumentException('Only active feeds may be synchronized.');
        }

        if (empty($feed->endpoint_url)) {
            throw new InvalidArgumentException('API pull endpoint URL is not configured.');
        }

        try {
            $resolved = $this->validateAndResolveUrl($feed->endpoint_url);

            $curlOptions = [];
            if (defined('CURLOPT_RESOLVE')) {
                $curlOptions[CURLOPT_RESOLVE] = ["{$resolved['host']}:443:{$resolved['ip']}"];
            }
            if (defined('CURLOPT_PROTOCOLS')) {
                $curlOptions[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
            }
            if (defined('CURLOPT_REDIR_PROTOCOLS')) {
                $curlOptions[CURLOPT_REDIR_PROTOCOLS] = CURLPROTO_HTTPS;
            }

            $request = Http::acceptJson()
                ->connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->withoutRedirecting()
                ->withOptions($curlOptions !== [] ? ['curl' => $curlOptions] : []);

            $creds = $feed->encrypted_credentials ?? [];
            if ($feed->auth_type === ApiPullAuthType::BEARER_TOKEN && ! empty($creds['secret'])) {
                $request = $request->withToken((string) $creds['secret']);
            } elseif (
                $feed->auth_type === ApiPullAuthType::API_KEY_HEADER
                && ! empty($feed->auth_header_name)
                && ! empty($creds['secret'])
            ) {
                $request = $request->withHeaders([$feed->auth_header_name => (string) $creds['secret']]);
            }

            $response = $request->get($feed->endpoint_url);

            if ($response->redirect()) {
                throw new InvalidArgumentException('API pull endpoint returned an unsupported HTTP redirect.');
            }

            if (! $response->successful()) {
                throw new InvalidArgumentException('API pull endpoint returned HTTP status ' . $response->status() . '.');
            }

            $contentLength = $response->header('Content-Length');
            if ($contentLength !== null && is_numeric($contentLength) && (int) $contentLength > self::MAX_RESPONSE_BYTES) {
                throw new InvalidArgumentException('API pull response exceeds maximum allowed size of 2 MB.');
            }

            $body = $response->body();
            if (strlen($body) > self::MAX_RESPONSE_BYTES) {
                throw new InvalidArgumentException('API pull response exceeds maximum allowed size of 2 MB.');
            }

            try {
                $decoded = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new InvalidArgumentException('API pull response is not valid JSON.');
            }

            $items = (is_array($decoded) && array_is_list($decoded))
                ? $decoded
                : ($decoded['items'] ?? null);

            if (! is_array($items)) {
                throw new InvalidArgumentException('API pull JSON must be a list or contain an items array.');
            }

            if (count($items) > PartnerListingFeedIngestionService::MAX_BATCH_SIZE) {
                throw new InvalidArgumentException(
                    'API pull batch exceeds maximum allowed size of ' . PartnerListingFeedIngestionService::MAX_BATCH_SIZE . ' items.'
                );
            }

            $summary = $this->ingestionService->ingest($feed, $items, $actor);

            $feed->update([
                'last_synced_at'   => now(),
                'last_sync_status' => 'success',
                'last_sync_error'  => null,
            ]);

            AuditLog::create([
                'actor_id'    => $actor->id,
                'action'      => 'partner.feed.api_synced',
                'entity_type' => PartnerListingFeed::class,
                'entity_id'   => $feed->id,
                'old_values'  => null,
                'new_values'  => [
                    'partner_id' => $partner->id,
                    'summary'    => $summary,
                ],
                'ip_address'  => request()?->ip(),
                'user_agent'  => request()?->userAgent(),
                'created_at'  => now(),
            ]);

            return $summary;
        } catch (InvalidArgumentException $e) {
            $this->recordSyncFailure($feed, $partner->id, $actor->id, $e->getMessage());
            throw $e;
        } catch (Throwable) {
            $safeMessage = 'API pull synchronization failed due to an outbound network or endpoint error.';
            $this->recordSyncFailure($feed, $partner->id, $actor->id, $safeMessage);
            throw new InvalidArgumentException($safeMessage);
        }
    }

    /**
     * @return array<int, string>
     */
    protected function resolveHostIps(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (! is_array($records)) {
            return [];
        }

        $ips = [];
        foreach ($records as $record) {
            if (! empty($record['ip'])) {
                $ips[] = (string) $record['ip'];
            } elseif (! empty($record['ipv6'])) {
                $ips[] = (string) $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    public function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Handle IPv4-mapped IPv6 (e.g. ::ffff:127.0.0.1)
        if (str_contains($ip, ':')) {
            $packed = @inet_pton($ip);
            if ($packed === false) {
                return false;
            }
            if (strlen($packed) === 16 && substr($packed, 0, 12) === str_repeat("\x00", 10) . "\xff\xff") {
                $ipv4 = @inet_ntop(substr($packed, 12, 4));
                return $ipv4 !== false && $this->isPublicIp($ipv4);
            }

            $blockedV6 = ['::1/128', '::/128', 'fe80::/10', 'fc00::/7', 'ff00::/8'];
            foreach ($blockedV6 as $cidr) {
                if ($this->ipInCidr($ip, $cidr)) {
                    return false;
                }
            }

            return true;
        }

        $blockedV4 = [
            '0.0.0.0/8',
            '10.0.0.0/8',
            '100.64.0.0/10',
            '127.0.0.0/8',
            '169.254.0.0/16',
            '172.16.0.0/12',
            '192.168.0.0/16',
            '224.0.0.0/4',
            '240.0.0.0/4',
        ];

        foreach ($blockedV4 as $cidr) {
            if ($this->ipInCidr($ip, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private function ipInCidr(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $subBin = @inet_pton($subnet);

        if ($ipBin === false || $subBin === false || strlen($ipBin) !== strlen($subBin)) {
            return false;
        }

        $bits = (int) $bits;
        $fullBytes = intdiv($bits, 8);
        $remainder = $bits % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subBin, 0, $fullBytes)) {
            return false;
        }

        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($ipBin[$fullBytes]) & $mask) === (ord($subBin[$fullBytes]) & $mask);
    }

    private function recordSyncFailure(PartnerListingFeed $feed, int $partnerId, int $actorId, string $safeMessage): void
    {
        $truncated = mb_substr($safeMessage, 0, 500);

        $feed->update([
            'last_synced_at'   => now(),
            'last_sync_status' => 'failed',
            'last_sync_error'  => $truncated,
        ]);

        AuditLog::create([
            'actor_id'    => $actorId,
            'action'      => 'partner.feed.api_sync_failed',
            'entity_type' => PartnerListingFeed::class,
            'entity_id'   => $feed->id,
            'old_values'  => null,
            'new_values'  => [
                'partner_id' => $partnerId,
                'error'      => $truncated,
            ],
            'ip_address'  => request()?->ip(),
            'user_agent'  => request()?->userAgent(),
            'created_at'  => now(),
        ]);

        app(SafeNotificationDispatcher::class)->sendToPermissionAdmins(
            'manage_partners',
            new PlatformAlertNotification(
                title: 'API Pull Synchronization Failed',
                message: "API pull sync failed for feed [{$feed->name}]: {$truncated}",
                category: 'api_pull',
                actionUrl: route('admin.partners.index'),
                dedupKey: "feed:{$feed->id}:api_fail:" . hash('sha256', $truncated) . ':' . date('Y-m-d-H'),
                entityType: PartnerListingFeed::class,
                entityId: $feed->id,
            )
        );
    }
}
