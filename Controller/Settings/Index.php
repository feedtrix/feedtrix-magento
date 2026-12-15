<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\Settings;

use FeedTrix\Connector\Controller\SignedAction;
use FeedTrix\Connector\Model\Api;
use FeedTrix\Connector\Model\JsonLd;
use FeedTrix\Connector\Model\Llms;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * GET|POST /feedtrix/settings: switches and copy lifetimes controlled from FeedTrix (signed like status).
 * POST: {"settings": {"json_ld": true, …}, "cache": {"product_ttl": 86400, "llms_ttl": 86400}} changes only the given values.
 * Response: {"settings": {…}, "cache": {…}} (state after saving).
 */
class Index extends SignedAction implements HttpGetActionInterface, HttpPostActionInterface
{
    public function __construct(
        JsonFactory $json,
        HttpRequest $request,
        Settings $settings,
        Api $api,
        private readonly Llms $llms,
        private readonly JsonLd $jsonLd,
        private readonly TypeListInterface $cacheTypes,
    ) {
        parent::__construct($json, $request, $settings, $api);
    }

    public function execute(): Json
    {
        $body = $this->verified();
        if ($body instanceof Json) {
            return $body;
        }
        if ($this->request->isPost()) {
            $before = $this->settings->remoteState();
            $this->settings->setToggles(\is_array($body['settings'] ?? null) ? $body['settings'] : []);
            $cache = \is_array($body['cache'] ?? null) ? $body['cache'] : [];
            foreach (['product_ttl', 'llms_ttl'] as $key) {
                if (isset($cache[$key]) && is_numeric($cache[$key])) {
                    $this->settings->set([$key => $this->settings->clampTtl($cache[$key])]);
                }
            }
            $after = $this->settings->remoteState();
            $this->llms->purgeLocal();
            if ($before['cache']['product_ttl'] !== $after['cache']['product_ttl']) {
                $this->jsonLd->purgeAll(); // copies saved with the old lifetime
            }
            if ($before['settings'] !== $after['settings']) {
                $this->cacheTypes->cleanType('full_page'); // the footer script, badge and JSON-LD are in cached pages
            }
        }

        return $this->respond(200, $this->settings->remoteState());
    }
}
