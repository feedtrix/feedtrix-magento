<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

use Magento\Framework\Locale\ResolverInterface;

/**
 * FeedTrix API client. Store requests are signed:
 *   X-FeedTrix-Shop, X-FeedTrix-Timestamp, X-FeedTrix-Signature: sha256=HMAC_SHA256("<timestamp>.<body>", API key)
 */
class Api
{
    /** FeedTrix API message languages (Accept-Language); English for other locales. */
    private const LANGUAGES = ['pl', 'en', 'de', 'es', 'fr', 'it'];

    public function __construct(private readonly Settings $settings, private readonly ResolverInterface $locale)
    {
    }

    /** @return array{status: int, data: ?array, error: string, body: string} */
    public function signedPost(string $path, array $payload, int $timeout = 10): array
    {
        $body = (string) json_encode($payload);

        return $this->request('POST', $path, $body, $this->signature($body), $timeout);
    }

    private function language(): string
    {
        $language = strtolower(substr((string) $this->locale->getLocale(), 0, 2));

        return \in_array($language, self::LANGUAGES, true) ? $language : 'en';
    }

    /** @return array<string, string> */
    public function signature(string $body, ?string $storeKey = null, ?string $apiKey = null): array
    {
        $timestamp = (string) time();

        return [
            'X-FeedTrix-Shop' => $storeKey ?? $this->settings->storeKey(),
            'X-FeedTrix-Timestamp' => $timestamp,
            'X-FeedTrix-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $apiKey ?? $this->settings->apiKey()),
        ];
    }

    /** Signature of a FeedTrix -> store request (status). */
    public function verifyIncoming(string $storeKey, string $timestamp, string $signature, string $body = ''): bool
    {
        return $this->settings->isConnected() && hash_equals($this->settings->storeKey(), $storeKey)
            && ctype_digit($timestamp) && abs(time() - (int) $timestamp) <= 300
            && hash_equals('sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $this->settings->apiKey()), $signature);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, data: ?array, error: string, body: string}
     */
    public function request(string $method, string $path, string $body = '', array $headers = [], int $timeout = 10): array
    {
        $url = preg_match('#^https?://#', $path) ? $path : $this->settings->endpoint().$path;
        $lines = ['Content-Type: application/json', 'Accept: application/json', 'Accept-Language: '.$this->language(), 'User-Agent: FeedTrix-Magento/'.Settings::VERSION];
        foreach ($headers as $name => $value) {
            $lines[] = $name.': '.$value;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_HTTPHEADER => $lines,
            \CURLOPT_TIMEOUT => $timeout,
            \CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
        ]);
        if ('GET' !== $method) {
            curl_setopt($ch, \CURLOPT_POSTFIELDS, $body);
        }
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, \CURLINFO_HTTP_CODE);
        $error = false === $response ? curl_error($ch) : '';
        curl_close($ch);
        $data = \is_string($response) ? json_decode($response, true) : null;

        return ['status' => $status, 'data' => \is_array($data) ? $data : null, 'error' => $error, 'body' => \is_string($response) ? $response : ''];
    }
}
