<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Block\Adminhtml;

use FeedTrix\Connector\Model\Api;
use FeedTrix\Connector\Model\Settings;
use Magento\Backend\Block\Template;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Session;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Locale\ResolverInterface;

/** Stores -> FeedTrix: the same view as the FeedTrix app in Shoper (Overview / Settings tabs). */
class Connect extends Template
{
    /** switch => [label, description]; the same order and texts as in WooCommerce and PrestaShop */
    public const TOGGLES = [
        'llms_txt' => ['Serve /llms.txt', 'A file for AI bots with your catalog, served from your domain.'],
        'bot_tracking' => ['AI bot statistics', 'Counts visits of AI bots (no personal data) and sends them to FeedTrix every hour.'],
        'attribution' => ['Sales from AI (order attribution)', 'Marks paid orders from customers who came from AI assistants in the last 30 days.'],
        'json_ld' => ['FeedTrix structured data (JSON-LD) on product pages', 'Adds AI descriptions, attributes and FAQ to the product data read by AI and search engines.'],
        'faq_tab' => ['Show the questions and answers tab on product pages', 'A visible tab with questions and answers prepared by FeedTrix.'],
        'webmcp' => ['Tools for AI agents in the browser (WebMCP)', 'AI agents in the browser can search products and add them to the cart through store tools instead of clicking. The customer always confirms payment.'],
        'ai_badge' => ['Show the "AI-ready store" badge in the footer', 'A small badge at the bottom of the store with a link to your public AI readiness report on FeedTrix. Customers see that the store is prepared for ChatGPT and Gemini.'],
    ];
    /** feed switches: stored in FeedTrix (it serves the feeds), read from the summary, saved with POST /plugin/feeds */
    public const FEED_TOGGLES = [
        'feed_google' => ['Google Merchant Center feed (checkout through UCP)', 'Product feed for Google Merchant Center with the native_commerce attribute, and the store UCP profile.'],
        'feed_acp' => ['ChatGPT feed (ACP)', 'Product feed for ChatGPT Business Hub. Shopping in ChatGPT is available only in the US for now.'],
        'feed_meta' => ['Meta feed (Facebook, Instagram, Meta AI)', 'Product catalog feed for Meta Commerce Manager.'],
    ];
    public const SUMMARY_TAG = 'FEEDTRIX_SUMMARY';
    private const SUMMARY_TTL = 120;

    protected $_template = 'FeedTrix_Connector::connect.phtml';

    /** @var array<string, string>|null */
    private ?array $form = null;
    private ?array $summary = null;
    private bool $summaryLoaded = false;

    public function __construct(
        Context $context,
        private readonly Settings $settings,
        private readonly Session $session,
        private readonly Api $api,
        private readonly CacheInterface $cache,
        private readonly ResolverInterface $locale,
        array $data = [],
    ) {
        parent::__construct($context, $data);
    }

    public function settings(): Settings
    {
        return $this->settings;
    }

    public function postUrl(): string
    {
        return $this->getUrl('feedtrix/connect/post');
    }

    public function tabUrl(string $tab): string
    {
        return $this->getUrl('feedtrix/connect/index', 'settings' === $tab ? ['tab' => 'settings'] : []);
    }

    /** @return array<string, bool> state of the feed switches (on until FeedTrix says otherwise) */
    public function feedSwitches(): array
    {
        $saved = (array) ($this->summary()['feed_switches'] ?? []);
        $out = [];
        foreach (array_keys(self::FEED_TOGGLES) as $key) {
            $out[$key] = (bool) ($saved[$key] ?? true);
        }

        return $out;
    }

    public function tab(): string
    {
        return 'settings' === $this->getRequest()->getParam('tab') ? 'settings' : 'overview';
    }

    public function old(string $key): string
    {
        $this->form ??= (array) ($this->session->getData('feedtrix_form', true) ?: []);

        return (string) ($this->form[$key] ?? '');
    }

    /** Store summary from FeedTrix (plan, catalog, AI bots, AI shopping readiness); null when FeedTrix does not respond. */
    public function summary(): ?array
    {
        if ($this->summaryLoaded || !$this->settings->isConnected()) {
            return $this->summary;
        }
        $this->summaryLoaded = true;
        $locale = $this->locale->getLocale();
        $key = 'feedtrix_summary_'.$this->settings->storeKey().'_'.$locale;
        $cached = $this->cache->load($key);
        if (\is_string($cached) && \is_array($data = json_decode($cached, true))) {
            return $this->summary = $data;
        }
        $response = $this->api->signedPost('/plugin/summary', ['locale' => $locale], 5);
        if (200 === $response['status'] && \is_array($response['data'])) {
            $this->summary = $response['data'];
            $this->cache->save((string) json_encode($this->summary), $key, [self::SUMMARY_TAG], self::SUMMARY_TTL);
        }

        return $this->summary;
    }

    /** Free AI audit of the store on feedtrix.com. */
    public function auditUrl(): string
    {
        $host = (string) parse_url($this->settings->shopUrl(), \PHP_URL_HOST);
        $site = preg_replace('#//api\.#', '//', $this->settings->endpoint());

        return $site.'/'.($this->isPolish() ? 'pl' : 'en').'/audit/'.$host;
    }

    public function isPolish(): bool
    {
        return str_starts_with((string) $this->locale->getLocale(), 'pl');
    }

    /** Translated, HTML-escaped text for the template. */
    public function textHtml(string $text, mixed ...$args): string
    {
        return $this->_escaper->escapeHtml((string) __($text, ...$args));
    }

    public function number(int|float $value): string
    {
        return number_format((float) $value, 0, ',', ' ');
    }
}
