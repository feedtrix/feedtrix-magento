<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Plugin;

use FeedTrix\Connector\Model\JsonLd;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\Page;
use Psr\Log\LoggerInterface;

/**
 * Product page: FeedTrix JSON-LD in the rendered HTML. Runs before the full page cache saves the page
 * (sortOrder below the PageCache plugins), so cached pages and Varnish get it too.
 */
class ProductPageJsonLd
{
    public function __construct(
        private readonly HttpRequest $request,
        private readonly Settings $settings,
        private readonly JsonLd $jsonLd,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function afterRenderResult(ResultInterface $subject, ResultInterface $result, ResponseInterface $response): ResultInterface
    {
        if (!$subject instanceof Page || !$response instanceof HttpResponse || 'catalog_product_view' !== $this->request->getFullActionName()
            || !$this->settings->isConnected() || !$this->settings->jsonLdEnabled()) {
            return $result;
        }
        try {
            $response->setBody($this->jsonLd->filterHtml((string) $response->getBody(), (int) $this->request->getParam('id')));
        } catch (\Throwable $e) {
            $this->logger->warning('FeedTrix JSON-LD: '.$e->getMessage()); // the product page must work without FeedTrix
        }

        return $result;
    }
}
