<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\FlagManager;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Module settings (Magento flag table: no config cache, reads are always current).
 * Order: defaults < feedtrix-config.json (package from the FeedTrix panel) < values saved in Magento.
 */
class Settings
{
    public const VERSION = '1.1.0';
    /** switches controlled from the FeedTrix panel (same names in all plugins) => default */
    public const TOGGLES = ['llms_txt' => true, 'bot_tracking' => true, 'attribution' => true, 'json_ld' => true, 'faq_tab' => false, 'webmcp' => true, 'ai_badge' => false];
    public const DEFAULT_TTL = 86400;
    private const TTL_MIN = 60;
    private const TTL_MAX = 30 * 86400;
    private const FLAG = 'feedtrix_settings';
    private const DEFAULT_ENDPOINT = 'https://api.feedtrix.com';

    private ?array $data = null;

    public function __construct(
        private readonly FlagManager $flags,
        private readonly EncryptorInterface $encryptor,
        private readonly StoreManagerInterface $storeManager,
    ) {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->data ??= (array) ($this->flags->getFlagData(self::FLAG) ?: []);

        return $this->data[$key] ?? $default;
    }

    /** @param array<string, mixed> $values */
    public function set(array $values): void
    {
        $this->data = array_merge((array) ($this->flags->getFlagData(self::FLAG) ?: []), $values);
        $this->flags->saveFlag(self::FLAG, $this->data);
    }

    /** @return array<string, string> */
    public function bundled(): array
    {
        $file = \dirname(__DIR__).'/feedtrix-config.json';
        $config = is_readable($file) ? json_decode((string) file_get_contents($file), true) : [];

        return \is_array($config) ? array_map('strval', $config) : [];
    }

    public function endpoint(): string
    {
        $env = getenv('FEEDTRIX_ENDPOINT');
        $value = $env ?: ($this->bundled()['endpoint'] ?? self::DEFAULT_ENDPOINT); // not editable in the admin (as in WooCommerce and PrestaShop); local tests set FEEDTRIX_ENDPOINT

        return rtrim((string) $value, '/');
    }

    public function storeKey(): string
    {
        return (string) ($this->get('store_key') ?: ($this->bundled()['shop_id'] ?? ''));
    }

    public function apiKey(): string
    {
        $saved = (string) $this->get('api_key_enc', '');

        return '' !== $saved ? $this->encryptor->decrypt($saved) : ($this->bundled()['api_key'] ?? '');
    }

    public function indexNowKey(): string
    {
        $key = strtolower((string) ($this->get('indexnow_key') ?: ($this->bundled()['indexnow_key'] ?? '')));

        return preg_match('/^[a-f0-9]{32}$/', $key) ? $key : '';
    }

    public function isConnected(): bool
    {
        return '' !== $this->storeKey() && '' !== $this->apiKey();
    }

    public function enabled(string $toggle): bool
    {
        $legacy = ['llms_txt' => 'llms', 'bot_tracking' => 'bots'][$toggle] ?? null; // 0.1.x keys
        $toggles = (array) $this->get('toggles', []);

        return (bool) ($toggles[$toggle] ?? (null !== $legacy ? $this->get($legacy, self::TOGGLES[$toggle]) : (self::TOGGLES[$toggle] ?? false)));
    }

    /** @param array<string, mixed> $values toggle => bool, unknown names are ignored */
    public function setToggles(array $values): void
    {
        $toggles = (array) $this->get('toggles', []);
        foreach (array_keys(self::TOGGLES) as $toggle) {
            if (\array_key_exists($toggle, $values)) {
                $toggles[$toggle] = (bool) $values[$toggle];
            }
        }
        $this->set(['toggles' => $toggles]);
    }

    public function llmsEnabled(): bool
    {
        return $this->enabled('llms_txt');
    }

    public function botsEnabled(): bool
    {
        return $this->enabled('bot_tracking');
    }

    public function attributionEnabled(): bool
    {
        return $this->enabled('attribution');
    }

    public function jsonLdEnabled(): bool
    {
        return $this->enabled('json_ld');
    }

    public function webMcpEnabled(): bool
    {
        return $this->enabled('webmcp');
    }

    public function faqTabEnabled(): bool
    {
        return $this->enabled('faq_tab');
    }

    /** Lifetime of the local product JSON-LD copy (set from FeedTrix, 1 day by default). */
    public function productTtl(): int
    {
        return $this->clampTtl($this->get('product_ttl', self::DEFAULT_TTL));
    }

    /** Lifetime of the local /llms.txt and /llms-full.txt copy. */
    public function llmsTtl(): int
    {
        return $this->clampTtl($this->get('llms_ttl', self::DEFAULT_TTL));
    }

    public function clampTtl(mixed $seconds): int
    {
        return max(self::TTL_MIN, min(self::TTL_MAX, (int) $seconds));
    }

    /** @return array{settings: array<string, bool>, cache: array{product_ttl: int, llms_ttl: int}} */
    public function remoteState(): array
    {
        $settings = [];
        foreach (array_keys(self::TOGGLES) as $toggle) {
            $settings[$toggle] = $this->enabled($toggle);
        }

        return ['settings' => $settings, 'cache' => ['product_ttl' => $this->productTtl(), 'llms_ttl' => $this->llmsTtl()]];
    }

    /**
     * FeedTrix panel home page. Older API versions returned the store page URL (/shops/{id}),
     * which gives 404 when another account is logged in the browser, so only the panel URL is kept.
     */
    public function panelUrl(): string
    {
        $parts = parse_url((string) (((array) $this->get('account', []))['panel_url'] ?? ''));
        if (empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').'/';
    }

    /**
     * @param array<string, string> $connection store_key, api_key, indexnow_key
     * @param array<string, mixed>  $account
     */
    public function saveConnection(array $connection, array $account): void
    {
        $this->set([
            'store_key' => $connection['store_key'] ?? '',
            'api_key_enc' => !empty($connection['api_key']) ? $this->encryptor->encrypt($connection['api_key']) : '',
            'indexnow_key' => $connection['indexnow_key'] ?? '',
            'account' => $account,
            'nonce' => null,
            'remote_config' => null,
        ]);
    }

    /** Store URL that FeedTrix queries (default store view; FEEDTRIX_SHOP_URL in tests). */
    public function shopUrl(): string
    {
        $env = getenv('FEEDTRIX_SHOP_URL');
        if ($env) {
            return rtrim($env, '/');
        }

        return rtrim((string) $this->storeManager->getDefaultStoreView()?->getBaseUrl(), '/');
    }
}
