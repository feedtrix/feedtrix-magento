<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller;

use FeedTrix\Connector\Model\Api;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/** FeedTrix -> store request signed with the store API key (instead of the Magento form key). */
abstract class SignedAction implements CsrfAwareActionInterface
{
    public function __construct(
        protected readonly JsonFactory $json,
        protected readonly HttpRequest $request,
        protected readonly Settings $settings,
        protected readonly Api $api,
    ) {
    }

    /** @return array<string, mixed>|Json decoded body or the error response */
    protected function verified(): array|Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'no-store')->setHeader('X-Robots-Tag', 'noindex');
        if (!$this->settings->isConnected()) {
            return $result->setHttpResponseCode(403)->setData(['code' => 'feedtrix_not_configured', 'message' => 'FeedTrix is not configured.']);
        }
        $raw = (string) $this->request->getContent();
        $header = fn (string $name): string => (string) $this->request->getHeader($name);
        if (!$this->api->verifyIncoming($header('X-FeedTrix-Shop'), $header('X-FeedTrix-Timestamp'), $header('X-FeedTrix-Signature'), $raw)) {
            return $result->setHttpResponseCode(401)->setData(['code' => 'feedtrix_forbidden', 'message' => 'Invalid signature.']);
        }
        $body = json_decode($raw, true);

        return \is_array($body) ? $body : [];
    }

    protected function respond(int $status, array $data): Json
    {
        return $this->json->create()->setHeader('Cache-Control', 'no-store')->setHeader('X-Robots-Tag', 'noindex')->setHttpResponseCode($status)->setData($data);
    }

    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true; // HMAC signature checked in the action
    }
}
