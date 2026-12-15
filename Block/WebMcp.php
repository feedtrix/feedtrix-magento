<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Block;

use FeedTrix\Connector\Model\Attribution;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Element\Template\Context;

/** WebMCP: store tools for AI agents in the browser (config + script). */
class WebMcp extends Template
{
    public function __construct(Context $context, private readonly Settings $settings, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function enabled(): bool
    {
        return $this->settings->webMcpEnabled();
    }

    /** @return array<string, mixed> */
    public function config(): array
    {
        $store = $this->_storeManager->getStore();

        return [
            'store' => (string) $store->getFrontendName(),
            'graphql' => rtrim((string) $store->getBaseUrl(), '/').'/graphql',
            'add' => $this->getUrl('checkout/cart/add'),
            'section' => $this->getUrl('customer/section/load'),
            'update' => $this->getUrl('checkout/sidebar/updateItemQty'),
            'remove' => $this->getUrl('checkout/sidebar/removeItem'),
            'coupon' => $this->getUrl('checkout/cart/couponPost'),
            'cart' => $this->getUrl('checkout/cart'),
            'checkout' => $this->getUrl('checkout'),
            'currency' => (string) $store->getCurrentCurrencyCode(),
            'cookie' => Attribution::COOKIE,
            'track' => $this->settings->attributionEnabled(),
            'pages' => array_filter([
                'privacy' => $this->getUrl('privacy-policy-cookie-restriction-mode'),
                'contact' => $this->getUrl('contact'),
            ]),
        ];
    }
}
