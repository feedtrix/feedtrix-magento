<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Psr\Log\LoggerInterface;

/** Product changes -> POST {api}/webhooks/magento, batched after the request ends (does not slow down saving). */
class Webhooks
{
    /** @var array<int, array{type: string, changes: array<string, bool>}> */
    private array $queue = [];
    private bool $registered = false;

    public function __construct(
        private readonly Settings $settings,
        private readonly Api $api,
        private readonly Catalog $catalog,
        private readonly JsonLd $jsonLd,
        private readonly ProductRepositoryInterface $products,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function queue(int $productId, string $type, ?string $change = null): void
    {
        if ($productId <= 0 || !$this->settings->isConnected()) {
            return;
        }
        $current = $this->queue[$productId] ?? ['type' => $type, 'changes' => []];
        if ('product.updated' !== $type) {
            $current['type'] = $type;
        }
        if ($change) {
            $current['changes'][$change] = true;
        }
        $this->queue[$productId] = $current;

        if (!$this->registered) {
            $this->registered = true;
            register_shutdown_function([$this, 'flush']);
        }
    }

    public function flush(): void
    {
        if (!$this->queue) {
            return;
        }
        if (\function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request(); // the customer or employee already got the response
        }
        try {
            $events = [];
            foreach ($this->queue as $productId => $item) {
                $this->jsonLd->purge((int) $productId); // the local JSON-LD copy is stale (also when the feature is off)
                $event = ['type' => $item['type'], 'product_id' => $productId, 'changes' => array_keys($item['changes'])];
                if ('product.deleted' !== $item['type']) {
                    $snapshot = $this->catalog->snapshot($this->products->getById($productId, false, null, true));
                    unset($snapshot['currency']);
                    $event['snapshot'] = $snapshot;
                }
                $events[] = $event;
            }
            $this->queue = [];
            $this->send($events, 5);
        } catch (\Throwable $e) {
            // FeedTrix must not break saving the product; changes arrive with the sync
            $this->logger->warning('FeedTrix webhook: '.$e->getMessage());
        }
    }

    /** @return array{status: int, data: ?array, error: string, body: string} */
    public function send(array $events, int $timeout = 5): array
    {
        return $this->api->signedPost('/webhooks/magento', ['site_url' => $this->settings->shopUrl().'/', 'sent_at' => gmdate('c'), 'events' => $events], $timeout);
    }
}
