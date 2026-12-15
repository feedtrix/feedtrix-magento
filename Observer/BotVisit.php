<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Observer;

use FeedTrix\Connector\Model\BotTracker;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;

/** controller_action_predispatch (frontend): AI bot visit counter by page type. */
class BotVisit implements ObserverInterface
{
    public function __construct(private readonly BotTracker $tracker)
    {
    }

    public function execute(Observer $observer): void
    {
        $bot = BotTracker::detect((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if (null === $bot) {
            return; // regular traffic: zero cost
        }
        $request = $observer->getEvent()->getRequest();
        if ('feedtrix' === $request->getModuleName()) {
            return; // llms.txt counts itself, the other module URLs are FeedTrix traffic
        }
        match ($request->getFullActionName()) {
            'catalog_product_view' => $this->tracker->record($bot, 'product', (int) $request->getParam('id')),
            'catalog_category_view' => $this->tracker->record($bot, 'category'),
            'cms_index_index' => $this->tracker->record($bot, 'home'),
            default => $this->tracker->record($bot, 'other'),
        };
    }
}
