<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;

/**
 * FeedTrix JSON-LD on the product page (same as in the WooCommerce plugin and the PrestaShop module).
 *
 * Content prepared by FeedTrix (description for AI assistants, attributes from the description, questions and answers) goes into the
 * product structured data:
 *  - when the theme (or another module) prints its own Product node, the module extends it,
 *    so the page has one product with the price, availability and reviews from the store,
 *  - when the page has no Product JSON-LD (Luma uses microdata), the module adds its own Product node with the current price and availability,
 *  - questions and answers go into a separate FAQPage node.
 *
 * GET {api}/shops/{store_key}/products/{id}/json-ld, local copy in the Magento cache. FeedTrix removes the copy through
 * /feedtrix/purge when the product content changes (the product page in the full page cache is refreshed too).
 */
class JsonLd
{
    public const TAG = 'FEEDTRIX_JSONLD';
    private const TTL_ERROR = 3600; // API not responding

    /** @var array<int, array<string, mixed>|null> */
    private array $loaded = [];

    public function __construct(
        private readonly Settings $settings,
        private readonly Api $api,
        private readonly CacheInterface $cache,
        private readonly Catalog $catalog,
        private readonly ProductRepositoryInterface $products,
        private readonly EventManager $events,
    ) {
    }

    private function key(int $productId): string
    {
        return 'feedtrix_jsonld_'.$productId;
    }

    /** Removes the local copy and the product page from the full page cache (also Varnish). */
    public function purge(int $productId): void
    {
        $this->cache->remove($this->key($productId));
        unset($this->loaded[$productId]);
        $this->events->dispatch('clean_cache_by_tags', ['object' => new CacheTags(['cat_p_'.$productId])]);
    }

    public function purgeAll(): void
    {
        $this->cache->clean([self::TAG]);
        $this->loaded = [];
        $this->events->dispatch('clean_cache_by_tags', ['object' => new CacheTags(['cat_p'])]);
    }

    /**
     * FeedTrix response for a product: product, faq, ai. Null: unknown product or the API is not responding.
     *
     * @return array<string, mixed>|null
     */
    public function data(int $productId): ?array
    {
        if ($productId <= 0) {
            return null;
        }
        if (\array_key_exists($productId, $this->loaded)) {
            return $this->loaded[$productId];
        }
        $cached = $this->cache->load($this->key($productId));
        if (false !== $cached && '' !== $cached) {
            $cached = json_decode($cached, true);

            return $this->loaded[$productId] = \is_array($cached) && isset($cached['product']) ? $cached : null;
        }

        $response = $this->api->request('GET', '/shops/'.rawurlencode($this->settings->storeKey()).'/products/'.$productId.'/json-ld', '', [], 2);
        $data = 200 === $response['status'] && \is_array($response['data']) && \is_array($response['data']['product'] ?? null) ? $response['data'] : null;

        // Missing data is cached too, so the API is not asked on every page view.
        // A valid response (also "no AI content yet" or 404) lives as long as set in FeedTrix;
        // only an API failure (and HTTP 402: inactive subscription) gets a short lifetime.
        $answered = 200 === $response['status'] || 404 === $response['status'];
        $this->cache->save((string) json_encode($data ?? []), $this->key($productId), [self::TAG], $answered ? $this->settings->productTtl() : self::TTL_ERROR);

        return $this->loaded[$productId] = $data;
    }

    /**
     * Extends an existing Product node with FeedTrix content. Price, availability and reviews stay from the store.
     *
     * @param array<string, mixed> $markup
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function merge(array $markup, array $data): array
    {
        $ours = $data['product'];
        if (!empty($data['ai']) && !empty($ours['description'])) {
            $markup['description'] = $ours['description'];
        }

        $properties = [];
        foreach (array_merge((array) ($markup['additionalProperty'] ?? []), (array) ($ours['additionalProperty'] ?? [])) as $property) {
            $key = \is_array($property) && isset($property['name']) ? strtolower((string) $property['name']) : '';
            if ('' !== $key && !isset($properties[$key])) {
                $properties[$key] = $property; // store attributes take precedence
            }
        }
        if ($properties) {
            $markup['additionalProperty'] = array_values($properties);
        }

        // offer link with the FeedTrix tag (AI sales attribution)
        if (isset($markup['offers']) && \is_array($markup['offers'])) {
            $single = isset($markup['offers']['@type']);
            $offers = $single ? [$markup['offers']] : $markup['offers'];
            foreach ($offers as $i => $offer) {
                if (\is_array($offer) && !empty($offer['url']) && !str_contains((string) $offer['url'], 'utm_source=')) {
                    $offers[$i]['url'] = self::tagged((string) $offer['url']);
                }
            }
            $markup['offers'] = $single ? $offers[0] : $offers;
        }

        return $markup;
    }

    public static function tagged(string $url): string
    {
        $hash = strpos($url, '#');
        $fragment = false === $hash ? '' : substr($url, $hash);
        $url = false === $hash ? $url : substr($url, 0, $hash);

        return $url.(str_contains($url, '?') ? '&' : '?').'utm_source=feedtrix&utm_medium=json_ld'.$fragment;
    }

    private static function encode(array $node): string
    {
        // JSON_HEX_TAG: the content must not close the <script> tag
        return (string) json_encode($node, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG);
    }

    /**
     * Product page HTML: extends Product nodes in existing JSON-LD scripts,
     * and before </body> adds FAQPage and, when nothing else printed a Product node, also Product.
     */
    public function filterHtml(string $html, int $productId): string
    {
        $data = $this->data($productId);
        if (null === $data || false === stripos($html, '</body>')) {
            return $html;
        }

        $merged = false;
        $html = (string) preg_replace_callback(
            '#(<script[^>]+type=["\']application/ld\+json["\'][^>]*>)(.*?)(</script>)#is',
            function (array $m) use ($data, &$merged): string {
                if (str_contains($m[1], 'feedtrix-json-ld')) {
                    return $m[0];
                }
                $node = json_decode(trim($m[2]), true);
                if (!\is_array($node)) {
                    return $m[0];
                }
                $changed = false;
                $node = self::mergeProducts($node, $data, $changed);
                if (!$changed) {
                    return $m[0];
                }
                $merged = true;

                return $m[1].self::encode($node).$m[3];
            },
            $html
        );

        $nodes = [];
        if (!$merged) {
            $nodes[] = $this->withLiveOffer($data['product'], $productId);
        }
        if (\is_array($data['faq'] ?? null) && !empty($data['faq']['mainEntity'])) {
            $nodes[] = ['@context' => 'https://schema.org'] + $data['faq'];
        }
        $scripts = '';
        foreach ($nodes as $node) {
            $scripts .= '<script type="application/ld+json" class="feedtrix-json-ld">'.self::encode($node)."</script>\n";
        }
        if ('' === $scripts) {
            return $html;
        }
        $at = (int) strripos($html, '</body>');

        return substr($html, 0, $at).$scripts.substr($html, $at);
    }

    /** Product node in a script: a single object, a list of nodes or @graph. */
    private static function mergeProducts(array $node, array $data, bool &$changed): array
    {
        if (self::isProduct($node)) {
            $changed = true;

            return self::merge($node, $data);
        }
        if (\is_array($node['@graph'] ?? null)) {
            $node['@graph'] = self::mergeProducts($node['@graph'], $data, $changed);

            return $node;
        }
        if (array_is_list($node)) {
            foreach ($node as $i => $item) {
                if (\is_array($item) && !$changed && self::isProduct($item)) {
                    $node[$i] = self::merge($item, $data);
                    $changed = true;
                }
            }
        }

        return $node;
    }

    private static function isProduct(array $node): bool
    {
        $type = $node['@type'] ?? null;

        return 'Product' === $type || (\is_array($type) && \in_array('Product', $type, true));
    }

    /** Price and availability always from the store (FeedTrix data can be a few minutes old). */
    private function withLiveOffer(array $node, int $productId): array
    {
        $node = ['@context' => 'https://schema.org'] + $node;
        try {
            $product = $this->products->getById($productId);
            $snapshot = $this->catalog->snapshot($product);
        } catch (\Throwable) {
            unset($node['offers']);

            return $node;
        }
        if (null === $snapshot['price']) {
            unset($node['offers']);

            return $node;
        }
        $node['offers'] = [
            '@type' => 'Offer',
            'url' => self::tagged((string) $product->getProductUrl()),
            'price' => $snapshot['price'],
            'priceCurrency' => $snapshot['currency'],
            'availability' => 'https://schema.org/'.($snapshot['in_stock'] ? 'InStock' : 'OutOfStock'),
            'itemCondition' => 'https://schema.org/NewCondition',
        ];

        return $node;
    }

    /** @return list<array{q: string, a: string}> questions and answers for the product tab */
    public function faq(int $productId): array
    {
        $faq = [];
        foreach ((array) ($this->data($productId)['faq']['mainEntity'] ?? []) as $item) {
            $question = (string) ($item['name'] ?? '');
            $answer = (string) ($item['acceptedAnswer']['text'] ?? '');
            if ('' !== $question && '' !== $answer) {
                $faq[] = ['q' => $question, 'a' => $answer];
            }
        }

        return $faq;
    }
}
