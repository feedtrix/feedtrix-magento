<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\Products;

use FeedTrix\Connector\Model\Catalog;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;

/**
 * GET /feedtrix/products?page=1&per_page=100 -> {"total","page","pages","per_page","currency","products":[...]}
 * GET /feedtrix/products?id=12               -> {"currency","product":{...}} or 404
 */
class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly JsonFactory $json,
        private readonly RequestInterface $request,
        private readonly Settings $settings,
        private readonly Catalog $catalog,
        private readonly StoreManagerInterface $storeManager,
    ) {
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'no-store')->setHeader('X-Robots-Tag', 'noindex');
        if (!$this->settings->isConnected()) {
            return $result->setHttpResponseCode(403)->setData(['error' => 'FeedTrix is not configured.']);
        }
        $currency = (string) $this->storeManager->getDefaultStoreView()->getBaseCurrencyCode();

        if (($id = (int) $this->request->getParam('id')) > 0) {
            $product = $this->catalog->one($id);

            return null === $product
                ? $result->setHttpResponseCode(404)->setData(['error' => 'not found'])
                : $result->setData(['currency' => $currency, 'product' => $product]);
        }

        $perPage = max(1, min(Catalog::MAX_PER_PAGE, (int) ($this->request->getParam('per_page') ?: Catalog::MAX_PER_PAGE)));
        $page = max(1, (int) ($this->request->getParam('page') ?: 1));
        $total = $this->catalog->count();

        return $result->setData([
            'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $perPage)), 'per_page' => $perPage,
            'currency' => $currency, 'products' => $this->catalog->page($page, $perPage),
        ]);
    }
}
