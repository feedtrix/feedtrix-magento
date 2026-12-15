<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Observer;

use FeedTrix\Connector\Model\Webhooks;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** catalog_product_save_after, catalog_product_delete_after, cataloginventory_stock_item_save_after. */
class ProductChanged implements ObserverInterface
{
    public function __construct(private readonly Webhooks $webhooks)
    {
    }

    public function execute(Observer $observer): void
    {
        $event = $observer->getEvent();
        switch ($event->getName()) {
            case 'catalog_product_delete_after':
                $this->webhooks->queue((int) $event->getProduct()?->getId(), 'product.deleted');
                break;
            case 'cataloginventory_stock_item_save_after':
                $this->webhooks->queue((int) $event->getItem()?->getProductId(), 'product.updated', 'stock');
                break;
            default:
                $product = $event->getProduct();
                $this->webhooks->queue((int) $product?->getId(), $product?->isObjectNew() ? 'product.created' : 'product.updated', 'price');
        }
    }
}
