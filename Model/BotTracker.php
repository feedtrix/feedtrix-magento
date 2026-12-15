<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

/** AI bot visits: hourly counters, sent every hour with POST {api}/bot-hits (after the response to the bot). */
class BotTracker
{
    private const PATTERNS = [
        'GPTBot' => 'GPTBot', 'OAI-SearchBot' => 'OAI-SearchBot', 'ChatGPT-User' => 'ChatGPT-User',
        'PerplexityBot' => 'PerplexityBot', 'Perplexity-User' => 'Perplexity-User', 'ClaudeBot' => 'ClaudeBot',
        'Claude-User' => 'Claude-User', 'Claude-SearchBot' => 'Claude-SearchBot', 'Google-Extended' => 'Google-Extended',
        'Applebot-Extended' => 'Applebot-Extended', 'CCBot' => 'CCBot', 'Bytespider' => 'Bytespider', 'meta-externalagent' => 'Meta-ExternalAgent',
        'meta-externalfetcher' => 'Meta-ExternalFetcher', 'meta-webindexer' => 'meta-webindexer',
    ];
    private const MAX_KEYS = 2000;

    public function __construct(private readonly Settings $settings, private readonly Api $api)
    {
    }

    public static function detect(string $userAgent): ?string
    {
        foreach (self::PATTERNS as $needle => $name) {
            if ('' !== $userAgent && false !== stripos($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }

    public function record(string $bot, string $target, int $productId = 0): void
    {
        if (!$this->settings->isConnected() || !$this->settings->botsEnabled()) {
            return;
        }
        $hits = (array) $this->settings->get('bot_hits', []);
        $key = implode('|', [gmdate('Y-m-d\TH:00:00\Z'), $bot, $target, $productId]);
        if (!isset($hits[$key]) && \count($hits) >= self::MAX_KEYS) {
            return;
        }
        $hits[$key] = ['c' => (int) ($hits[$key]['c'] ?? 0) + 1, 't' => time()];
        $this->settings->set(['bot_hits' => $hits]);

        if (time() - (int) $this->settings->get('bot_sent_at', 0) >= 3600) {
            register_shutdown_function([$this, 'send']);
        }
    }

    public function send(): void
    {
        if (\function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $hits = (array) $this->settings->get('bot_hits', []);
        if (!$hits) {
            return;
        }
        $this->settings->set(['bot_sent_at' => time()]);
        $rows = [];
        foreach ($hits as $key => $value) {
            [$hour, $bot, $target, $productId] = array_pad(explode('|', (string) $key), 4, '0');
            $rows[] = ['hour' => $hour, 'bot' => $bot, 'target' => $target, 'product_id' => (int) $productId, 'count' => (int) $value['c'], 'last_at' => gmdate('Y-m-d\TH:i:s\Z', (int) $value['t'])];
        }
        $response = $this->api->signedPost('/bot-hits', ['site_url' => $this->settings->shopUrl().'/', 'hits' => $rows], 10);
        if ($response['status'] >= 200 && $response['status'] < 300) {
            $current = (array) $this->settings->get('bot_hits', []);
            foreach ($hits as $key => $value) {
                if (isset($current[$key]) && ($current[$key]['c'] -= (int) $value['c']) <= 0) {
                    unset($current[$key]);
                }
            }
            $this->settings->set(['bot_hits' => $current]);
        }
    }
}
