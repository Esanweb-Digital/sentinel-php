<?php

declare(strict_types=1);

namespace Esanweb\Sentinel;

use Closure;
use RuntimeException;
use Throwable;

final class Client
{
    public const VERSION = '1.1.0';

    private ?int $lastStatus = null;

    private ?string $receipt = null;

    /** Send through the normal ingestion path. A new fingerprint exercises first-event alerts. */
    public function sendTestAlert(): string
    {
        if (! trim($this->endpoint) || ! trim($this->apiKey)) {
            throw new RuntimeException('Set SENTINEL_URL and SENTINEL_API_KEY before running the test.');
        }
        if (str_starts_with($this->apiKey, 'snt_web_')) {
            throw new RuntimeException('Use a server API key, not a browser key.');
        }
        $reference = 'Sentinel test '.bin2hex(random_bytes(6));
        $this->lastStatus = null;
        $this->receipt = null;
        $sent = $this->captureException(new RuntimeException($reference), [
            'fingerprint' => $reference,
            'tags' => ['sentinel_test' => 'true'],
        ]);
        if (! $sent || (! $this->transport && ! $this->receipt)) {
            $reason = match ($this->lastStatus) {
                401 => 'HTTP 401. Check the key, revocation status and tenant access.',
                403 => 'HTTP 403. Check the key type and Origin header.',
                422 => 'HTTP 422. Check the environment and release values.',
                null, 0 => 'Check SENTINEL_URL, network connectivity and TLS.',
                default => 'HTTP '.$this->lastStatus.'. Check that SENTINEL_URL points to the Sentinel base URL.',
            };
            throw new RuntimeException('Sentinel did not confirm the event. '.$reason);
        }

        return 'Sentinel accepted the event. Search for "'.$reference.'".'
            .($this->receipt ? ' Event ID '.$this->receipt.'.' : '')
            .' Check matching email or Slack channels separately for delivery.';
    }

    private bool $sending = false;

    private array $breadcrumbs = [];

    private int $remaining = 0;

    public function __construct(
        private readonly string $endpoint,
        #[\SensitiveParameter] private readonly string $apiKey,
        private readonly string $environment = 'production',
        private readonly ?string $release = null,
        private readonly ?Closure $transport = null,
    ) {}

    public function breadcrumb(string $message, string $category = 'app'): void
    {
        $this->breadcrumbs[] = ['timestamp' => gmdate('c'), 'category' => mb_substr($category, 0, 60), 'message' => mb_substr($message, 0, 500)];
        $this->breadcrumbs = array_slice($this->breadcrumbs, -30);
    }

    public function clearBreadcrumbs(): void
    {
        $this->breadcrumbs = [];
    }

    public function captureException(Throwable $error, array $metadata = []): bool
    {
        if ($this->sending || ! $this->apiKey || ! $this->endpoint) {
            return false;
        }
        $this->sending = true;
        try {
            $frames = [['file' => mb_substr($error->getFile(), 0, 2048), 'line' => $error->getLine(), 'function' => 'throw']];
            foreach (array_slice($error->getTrace(), 0, 49) as $frame) {
                $frames[] = [
                    'file' => isset($frame['file']) ? mb_substr($frame['file'], 0, 2048) : null,
                    'line' => $frame['line'] ?? null,
                    'function' => mb_substr(($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? ''), 0, 512),
                ];
            }
            $causes = [];
            for ($cause = $error->getPrevious(); $cause && count($causes) < 8; $cause = $cause->getPrevious()) {
                $causes[] = ['type' => $cause::class, 'message' => mb_substr($cause->getMessage(), 0, 2048), 'file' => $cause->getFile(), 'line' => $cause->getLine()];
            }
            $event = [
                'type' => mb_substr($error::class, 0, 200),
                'message' => mb_substr(trim($error->getMessage()) ?: $error::class, 0, 12000),
                'frames' => $frames, 'exceptions' => $causes, 'sdk' => 'sentinel-php/'.self::VERSION,
                'timestamp' => gmdate('c'), 'environment' => $this->environment, 'release' => $this->release,
                'breadcrumbs' => $this->breadcrumbs,
                'context' => ['php' => PHP_VERSION, 'sapi' => PHP_SAPI, 'os' => PHP_OS_FAMILY] + ($metadata['context'] ?? []),
            ] + array_intersect_key($metadata, array_flip(['level', 'user_id', 'tags', 'fingerprint', 'method', 'url']));
            if (isset($event['url'])) {
                $event['url'] = mb_substr(preg_split('/[?#]/', $event['url'])[0], 0, 2048);
            }
            $this->remaining = 2500;
            $event = $this->sanitize($event);
            $json = json_encode($event, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (strlen($json) > 250000) {
                unset($event['context'],$event['tags'],$event['breadcrumbs'],$event['exceptions']);
                $event['frames'] = array_slice($frames, 0, 12);
                $this->remaining = 2500;
                $json = json_encode($this->sanitize($event), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
            }

            return $this->transport ? (bool) ($this->transport)($json) : $this->post($json);
        } catch (Throwable) {
            return false;
        } finally {
            $this->sending = false;
        }
    }

    private function sanitize(mixed $value, int $depth = 0): mixed
    {
        if (is_array($value)) {
            if ($depth >= 7) {
                return '[truncated]';
            }
            $out = [];
            foreach (array_slice($value, 0, 100, true) as $key => $item) {
                if ($depth > 0 && --$this->remaining < 0) {
                    break;
                }
                $out[$key] = preg_match('/password|passwd|secret|authorization|cookie|token|api[_-]?key|credential|session|webhook|email|^ip$|^body$|^headers$/i', (string) $key)
                    ? '[filtered]' : $this->sanitize($item, $depth + 1);
            }

            return $out;
        }
        if (is_string($value)) {
            return preg_replace(['~(https?://)[^/\s]+@~i', '~(https?://[^\s?#]+)[?#][^\s]*~i', '~\bBearer\s+\S+|snt_(live|web)_\w+|(?:password|token|secret|api[_-]?key)[=:]\S+|[\w.+-]+@[\w.-]+\.[a-z]{2,}~i'], ['$1', '$1', '[filtered]'], str_replace($this->apiKey, '[filtered]', $value));
        }

        return is_scalar($value) || $value === null ? $value : '[omitted]';
    }

    private function post(string $json): bool
    {
        $curl = curl_init(rtrim($this->endpoint, '/').'/api/v1/events');
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => 500, CURLOPT_TIMEOUT_MS => 1500,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Authorization: Bearer '.$this->apiKey],
        ]);
        $response = curl_exec($curl);
        $this->lastStatus = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if (! is_string($response)) {
            return false;
        }

        $id = json_decode($response, true)['event_id'] ?? null;
        $this->receipt = is_string($id) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $id) ? $id : null;

        return in_array($this->lastStatus, [200, 201], true);
    }
}
