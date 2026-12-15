<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Observer;

use FeedTrix\Connector\Model\Attribution;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;

/** checkout_submit_all_after (storefront and its REST checkout, not admin orders): the AI visit source goes with the order. */
class OrderPlaced implements ObserverInterface
{
    public function __construct(private readonly Attribution $attribution, private readonly State $state)
    {
    }

    public function execute(Observer $observer): void
    {
        try {
            if (Area::AREA_ADMINHTML === $this->state->getAreaCode()) {
                return; // the cookie in the admin is the merchant's, not the customer's
            }
        } catch (\Throwable) {
            return; // no area: CLI or cron
        }
        $event = $observer->getEvent();
        $orders = $event->getOrders() ?: [$event->getOrder()]; // multishipping: several orders
        foreach ($orders as $order) {
            if ($order instanceof Order) {
                $this->attribution->capture($order);
            }
        }
    }
}
