<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Controller\Purge;

use FeedTrix\Connector\Controller\SignedAction;
use FeedTrix\Connector\Model\Api;
use FeedTrix\Connector\Model\JsonLd;
use FeedTrix\Connector\Model\Llms;
use FeedTrix\Connector\Model\Settings;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

/**
 * POST /feedtrix/purge: FeedTrix tells the store that content changed, so local copies are removed
 * and the next request fetches fresh ones. Signed with the store API key (same headers as status).
 * Body: {"llms": true, "products": ["123", "456"]} or {"llms": true, "all_products": true}
 */
class Index extends SignedAction implements HttpPostActionInterface
{
    public function __construct(JsonFactory $json, HttpRequest $request, Settings $settings, Api $api, private readonly Llms $llms, private readonly JsonLd $jsonLd)
    {
        parent::__construct($json, $request, $settings, $api);
    }

    public function execute(): Json
    {
        $body = $this->verified();
        if ($body instanceof Json) {
            return $body;
        }
        $products = 0;
        if (!empty($body['llms'])) {
            $this->llms->purgeLocal();
        }
        if (!empty($body['all_products'])) {
            $this->jsonLd->purgeAll();
            $products = -1;
        } elseif (\is_array($body['products'] ?? null)) {
            foreach (\array_slice($body['products'], 0, 500) as $id) {
                if (\is_scalar($id) && ctype_digit((string) $id)) {
                    $this->jsonLd->purge((int) $id);
                    ++$products;
                }
            }
        }

        return $this->respond(200, ['llms' => !empty($body['llms']), 'products' => $products]);
    }
}
