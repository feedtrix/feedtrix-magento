<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\Status;

use FeedTrix\Connector\Model\Api;
use FeedTrix\Connector\Model\Settings;
use FeedTrix\Connector\Model\Webhooks;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/** Status for the connection test in the FeedTrix panel (HMAC signature); sends a test.ping webhook. */
class Index implements HttpGetActionInterface
{
    public function __construct(
        private readonly JsonFactory $json,
        private readonly RequestInterface $request,
        private readonly Settings $settings,
        private readonly Api $api,
        private readonly Webhooks $webhooks,
        private readonly ProductMetadataInterface $metadata,
    ) {
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'no-store');
        if (!$this->settings->isConnected()) {
            return $result->setHttpResponseCode(403)->setData(['code' => 'feedtrix_not_configured']);
        }
        $header = fn (string $name) => (string) $this->request->getHeader($name);
        if (!$this->api->verifyIncoming($header('X-FeedTrix-Shop'), $header('X-FeedTrix-Timestamp'), $header('X-FeedTrix-Signature'))) {
            return $result->setHttpResponseCode(401)->setData(['code' => 'feedtrix_forbidden', 'message' => 'Invalid signature.']);
        }
        $ping = $this->webhooks->send([['type' => 'test.ping']], 10);

        return $result->setData([
            'version' => Settings::VERSION, 'magento' => true, 'magento_version' => $this->metadata->getVersion(), 'php_version' => \PHP_VERSION,
            'llms_txt' => $this->settings->llmsEnabled(), 'bot_tracking' => $this->settings->botsEnabled(), 'hooks' => 5,
            'json_ld' => $this->settings->jsonLdEnabled(), 'attribution' => $this->settings->attributionEnabled(), 'llms_full' => true, 'purge' => true,
            'webhook_test' => '' !== $ping['error'] ? $ping['error'] : $ping['status'], 'indexnow' => '' !== $this->settings->indexNowKey(),
        ]);
    }
}
