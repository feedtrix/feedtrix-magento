<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * AI sales attribution (same as in the WooCommerce plugin and the PrestaShop module).
 *
 * 1. A script in the store footer detects a visit from an AI assistant (referrer chatgpt.com, perplexity.ai… or
 *    utm_source=feedtrix from links in /llms.txt and JSON-LD) and stores it in the ft_ai_source cookie for 30 days.
 * 2. When an order is placed (checkout_submit_all_after), the cookie content goes to the feedtrix_order table.
 * 3. When the order is paid (sales_order_invoice_pay), the module sends an order.created event to FeedTrix:
 *    order number, amounts, currency and visit source. No buyer data.
 *    Orders without an AI visit are not sent.
 */
class Attribution
{
    public const COOKIE = 'ft_ai_source';
    public const WINDOW = 2592000; // 30 days
    public const TABLE = 'feedtrix_order';
    public const DOMAINS = ['chatgpt.com', 'openai.com', 'perplexity.ai', 'claude.ai', 'gemini.google.com', 'copilot.microsoft.com', 'meta.ai'];
    private const MEDIA = ['llms_txt', 'llms_full', 'json_ld', 'mcp', 'webmcp', 'organic_ai_referral'];

    /** @var array<int, int> orders to report after the response is sent */
    private array $queue = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Webhooks $webhooks,
        private readonly ResourceConnection $resource,
        private readonly CookieManagerInterface $cookies,
        private readonly OrderRepositoryInterface $orders,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function active(): bool
    {
        return $this->settings->isConnected() && $this->settings->attributionEnabled();
    }

    /** Script before </body> (block in the default layout; the same for every visitor, so the page cache keeps it). */
    public function script(): string
    {
        if (!$this->active()) {
            return '';
        }
        $domains = json_encode(self::DOMAINS);

        return "<script id=\"feedtrix-ai-source\">(function(){try{var d={$domains},q=new URLSearchParams(location.search),"
            ."us=(q.get('utm_source')||'').toLowerCase(),um=(q.get('utm_medium')||'').toLowerCase(),rh='';"
            ."try{rh=document.referrer?new URL(document.referrer).hostname.toLowerCase().replace(/^www\\./,''):''}catch(e){}"
            ."function m(h){for(var i=0;i<d.length;i++){if(h===d[i]||h.slice(-d[i].length-1)==='.'+d[i])return d[i]}return ''}"
            ."var s=m(rh)||m(us),md='organic_ai_referral';"
            ."if(us==='feedtrix'){if(!s)s='feedtrix';if(um==='llms_txt'||um==='llms_full'||um==='json_ld')md=um}"
            .'if(!s)return;'
            .'var v=JSON.stringify({source:s,medium:md,landing_page:location.pathname.slice(0,200),timestamp:Math.floor(Date.now()/1000)});'
            ."document.cookie='".self::COOKIE."='+encodeURIComponent(v)+';path=/;max-age=".self::WINDOW.";SameSite=Lax'+(location.protocol==='https:'?';Secure':'');"
            ."try{localStorage.setItem('".self::COOKIE."',v)}catch(e){}"
            ."}catch(e){}})();</script>\n";
    }

    /**
     * Validated cookie content or null (missing, bad format, visit older than 30 days).
     *
     * @return array{source: string, medium: string, landing_page: string, timestamp: int}|null
     */
    public function fromCookie(): ?array
    {
        $raw = (string) $this->cookies->getCookie(self::COOKIE, '');
        $data = '' !== $raw ? json_decode(rawurldecode($raw), true) : null;
        if (!\is_array($data)) {
            return null;
        }
        $source = strtolower((string) ($data['source'] ?? ''));
        $timestamp = (int) ($data['timestamp'] ?? 0);
        if (!\in_array($source, [...self::DOMAINS, 'feedtrix'], true) || $timestamp > time() + 3600 || $timestamp < time() - self::WINDOW) {
            return null;
        }
        $medium = (string) ($data['medium'] ?? '');

        return [
            'source' => $source,
            'medium' => \in_array($medium, self::MEDIA, true) ? $medium : 'organic_ai_referral',
            'landing_page' => substr(strip_tags((string) preg_replace('/[\x00-\x1F\x7F]/', '', (string) ($data['landing_page'] ?? ''))), 0, 200),
            'timestamp' => $timestamp,
        ];
    }

    /** Order placed: stores the visit source; an order paid right away (online capture) is reported in the same request. */
    public function capture(Order $order): void
    {
        $attribution = $this->active() ? $this->fromCookie() : null;
        if (null === $attribution || !$order->getId()) {
            return;
        }
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            ['order_id' => (int) $order->getId(), 'attribution' => (string) json_encode($attribution)],
            []
        );
        if ($order->hasInvoices() && $order->getBaseTotalDue() <= 0.0001) {
            $this->enqueue((int) $order->getId());
        }
    }

    /** Invoice paid (sales_order_invoice_pay): online capture, or an invoice created in the admin. */
    public function paid(int $orderId): void
    {
        if ($this->active() && $orderId > 0) {
            $this->enqueue($orderId);
        }
    }

    private function enqueue(int $orderId): void
    {
        if (!$this->queue) {
            register_shutdown_function([$this, 'flush']);
        }
        $this->queue[$orderId] = $orderId;
    }

    /** Sent after the response to the customer; a reported order gets a date, a failed one is retried on the next invoice. */
    public function flush(): void
    {
        if (!$this->queue) {
            return;
        }
        try {
            $this->send();
        } catch (\Throwable $e) {
            // a FeedTrix error must not break the store order
            $this->logger->warning('FeedTrix attribution: '.$e->getMessage());
        }
    }

    private function send(): void
    {
        $ids = array_values($this->queue);
        $this->queue = [];
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $rows = $db->fetchPairs($db->select()->from($table, ['order_id', 'attribution'])->where('reported_at IS NULL')->where('order_id IN (?)', $ids));
        $events = [];
        $reported = [];
        foreach ($rows as $orderId => $json) {
            $attribution = json_decode((string) $json, true);
            try {
                $order = $this->orders->get((int) $orderId);
            } catch (\Throwable) {
                continue;
            }
            if (!\is_array($attribution)) {
                continue;
            }
            $gross = (float) $order->getGrandTotal();
            $created = date_create((string) $order->getCreatedAt(), new \DateTimeZone('UTC'));
            $events[] = [
                'type' => 'order.created',
                'order_id' => (string) $order->getIncrementId(),
                'total_net' => number_format($gross - (float) $order->getTaxAmount(), 2, '.', ''),
                'total_gross' => number_format($gross, 2, '.', ''),
                'currency' => (string) $order->getOrderCurrencyCode(),
                'created_at' => $created ? $created->format('c') : gmdate('c'),
                'attribution' => $attribution,
            ];
            $reported[] = (int) $orderId;
        }
        if (!$events) {
            return;
        }
        if (\function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $response = $this->webhooks->send($events, 10);
        if (202 === $response['status']) {
            $db->update($table, ['reported_at' => gmdate('Y-m-d H:i:s')], ['order_id IN (?)' => $reported]);
        }
    }
}
