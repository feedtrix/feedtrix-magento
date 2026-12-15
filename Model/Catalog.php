<?php

declare(strict_types=1);

namespace FeedTrix\Connector\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\CatalogInventory\Api\StockRegistryInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Public product data (enabled and visible in the catalog), common FeedTrix format (as PrestaShop and Shopware):
 * {"id", "name", "url", "reference", "ean13", "upc", "isbn", "mpn", "manufacturer", "description", "description_short", "price", "regular_price", "in_stock",
 *  "categories", "images", "features"}.
 */
class Catalog
{
    public const MAX_PER_PAGE = 100;

    public function __construct(
        private readonly CollectionFactory $collections,
        private readonly Visibility $visibility,
        private readonly StockRegistryInterface $stock,
        private readonly StoreManagerInterface $storeManager,
    ) {
    }

    private function collection(): Collection
    {
        $store = $this->storeManager->getDefaultStoreView();
        $collection = $this->collections->create()
            ->setStoreId((int) $store->getId())
            ->addStoreFilter($store)
            ->addAttributeToSelect(['name', 'sku', 'description', 'short_description', 'price', 'special_price', 'url_key', 'image', 'ean', 'gtin', 'upc', 'isbn', 'mpn', 'manufacturer', 'brand'])
            ->addAttributeToFilter('status', Status::STATUS_ENABLED)
            ->setVisibility($this->visibility->getVisibleInCatalogIds())
            ->addUrlRewrite()
            ->addFinalPrice();
        $collection->setOrder('updated_at', 'DESC');

        return $collection;
    }

    public function count(): int
    {
        return $this->collection()->getSize();
    }

    /** @return list<array<string, mixed>> */
    public function page(int $page, int $perPage): array
    {
        $collection = $this->collection()->setPageSize($perPage)->setCurPage($page)->addMediaGalleryData();
        if ($page > $collection->getLastPageNumber()) {
            return [];
        }

        return array_values(array_map(fn (Product $p) => $this->export($p), $collection->getItems()));
    }

    /** @return array<string, mixed>|null */
    public function one(int $productId): ?array
    {
        $product = $this->collection()->addIdFilter($productId)->addMediaGalleryData()->getFirstItem();

        return $product->getId() ? $this->export($product) : null;
    }

    /** @return array<string, mixed> */
    public function export(Product $product): array
    {
        $images = [];
        $gallery = $product->getMediaGalleryImages(); // Magento\Framework\Data\Collection
        foreach ($gallery instanceof \Traversable ? $gallery : [] as $image) {
            if ($image->getUrl()) {
                $images[] = (string) $image->getUrl();
            }
        }

        $features = [];
        foreach ($product->getAttributes() as $attribute) {
            if ($attribute->getIsVisibleOnFront() && null !== ($value = $attribute->getFrontend()->getValue($product)) && '' !== (string) $value && !\is_array($value)) {
                $features[(string) $attribute->getStoreLabel()] = [(string) $value];
            }
        }

        $categories = [];
        foreach ($product->getCategoryCollection()->addAttributeToSelect('name') as $category) {
            $categories[] = (string) $category->getName();
        }

        return [
            'id' => (string) $product->getId(),
            'name' => (string) $product->getName(),
            'url' => (string) $product->getProductUrl(),
            'reference' => (string) $product->getSku(),
            'ean13' => $this->text($product, 'ean') ?: $this->text($product, 'gtin'),
            'upc' => $this->text($product, 'upc'),
            'isbn' => $this->text($product, 'isbn'),
            'mpn' => $this->text($product, 'mpn'),
            'manufacturer' => $this->text($product, 'brand') ?: $this->text($product, 'manufacturer'),
            'description' => (string) $product->getData('description'),
            'description_short' => (string) $product->getData('short_description'),
            'categories' => $categories,
            'images' => $images,
            'features' => $features,
        ] + $this->snapshot($product);
    }

    /** Attribute value as text (option label for select attributes such as manufacturer); '' when the attribute is missing. */
    private function text(Product $product, string $code): string
    {
        $value = $product->getData($code);
        if (null === $value || '' === $value || \is_array($value)) {
            return '';
        }
        $label = $product->getResource()->getAttribute($code)?->usesSource() ? $product->getAttributeText($code) : $value;

        return \is_string($label) || is_numeric($label) ? trim((string) $label) : '';
    }

    /** @return array{price: ?string, regular_price: ?string, in_stock: bool, currency: string} */
    public function snapshot(Product $product): array
    {
        $info = $product->getPriceInfo();
        $price = (float) $info->getPrice('final_price')->getAmount()->getValue();
        $regular = (float) $info->getPrice('regular_price')->getAmount()->getValue();
        try {
            $inStock = (bool) $this->stock->getStockItem((int) $product->getId())->getIsInStock();
        } catch (\Throwable) {
            $inStock = (bool) $product->isSalable();
        }

        return [
            'price' => $price > 0 ? number_format($price, 2, '.', '') : null,
            'regular_price' => $regular > 0 ? number_format($regular, 2, '.', '') : null,
            'in_stock' => $inStock,
            'currency' => (string) $this->storeManager->getDefaultStoreView()->getBaseCurrencyCode(),
        ];
    }
}
