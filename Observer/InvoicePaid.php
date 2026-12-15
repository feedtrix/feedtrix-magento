<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Observer;

use FeedTrix\Connector\Model\Attribution;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** sales_order_invoice_pay: a paid order with an AI visit source -> order.created. */
class InvoicePaid implements ObserverInterface
{
    public function __construct(private readonly Attribution $attribution)
    {
    }

    public function execute(Observer $observer): void
    {
        $this->attribution->paid((int) $observer->getEvent()->getInvoice()?->getOrderId());
    }
}
