<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Service;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\CatalogUrlRewrite\Model\Products\AppendUrlRewritesToProducts;
use Magento\Framework\DataObject;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\AutomaticTranslation\Api\AttributeProviderInterface;
use MageOS\AutomaticTranslation\Api\ProductTranslatorInterface;
use MageOS\AutomaticTranslation\Api\TranslatorInterface;
use MageOS\AutomaticTranslation\Helper\ModuleConfig;
use MageOS\AutomaticTranslation\Helper\Service as ServiceHelper;
use MageOS\AutomaticTranslation\Model\Config\Source\TextAttributes;
use Psr\Log\LoggerInterface as Logger;
use Magento\Framework\Exception\LocalizedException;
use Exception;

class ProductTranslator implements ProductTranslatorInterface
{
    /**
     * @param ModuleConfig $moduleConfig
     * @param ServiceHelper $serviceHelper
     * @param TranslatorInterface $translator
     * @param ProductResource $productResource
     * @param Gallery $gallery
     * @param StoreManagerInterface $storeManager
     * @param AppendUrlRewritesToProducts $appendRewrites
     * @param Logger $logger
     */
    public function __construct(
        protected ModuleConfig $moduleConfig,
        protected ServiceHelper $serviceHelper,
        protected TranslatorInterface $translator,
        protected ProductResource $productResource,
        protected Gallery $gallery,
        protected StoreManagerInterface $storeManager,
        protected AppendUrlRewritesToProducts $appendRewrites,
        protected Logger $logger
    ) {
    }

    /**
     * @param ProductInterface $product
     * @param string $targetLanguage
     * @param string $sourceLanguage
     * @param string $storeName
     * @param int $storeId
     * @throws Exception
     */
    public function translateProduct(
        ProductInterface $product,
        string $targetLanguage,
        string $sourceLanguage,
        string $storeName = 'Default Store View',
        int $storeId = 0
    ): void {
        /** @var $product DataObject|ProductInterface */
        $attributes = $this->moduleConfig->getProductTxtAttributeToTranslate($storeId);
        $product->setStoreId($storeId);
        $translations = [];
        $originalValues = [];
        $transactionStarted = false;
        $attributeCode = null;
        // EAV retains buffered writes after a failed insert. Isolate them per product.
        $resource = clone $this->productResource;

        try {
            // Complete provider calls before opening the transaction or writing any text attributes.
            foreach ($attributes as $attributeCode) {
                if ($attributeCode === TextAttributes::GALLERY_ALT_ATTRIBUTE_CODE) {
                    continue;
                }

                $text = $product->getData($attributeCode);
                if (!is_string($text) || trim($text) === '') {
                    continue;
                }
                $translated = $this->translateParsedContent(
                    $this->serviceHelper->parsePageBuilderHtmlBox($text),
                    $text,
                    $targetLanguage,
                    $sourceLanguage
                );
                if (trim($translated) === '') {
                    throw new LocalizedException(__('The product attribute translation was empty.'));
                }
                if ($text !== $translated) {
                    $translations[$attributeCode] = $translated;
                }
            }

            if (in_array(TextAttributes::GALLERY_ALT_ATTRIBUTE_CODE, $attributes, true)) {
                $attributeCode = TextAttributes::GALLERY_ALT_ATTRIBUTE_CODE;
                $this->translateGalleryAlternativeTexts($product, $storeId, $targetLanguage, $sourceLanguage);
            }

            $translations[AttributeProviderInterface::LAST_TRANSLATION] = date('Y-m-d H:i:s');
            $translations[AttributeProviderInterface::SKIP_TRANSLATION] = true;
            $resource->beginTransaction();
            $transactionStarted = true;
            foreach ($translations as $attributeCode => $value) {
                $originalValues[$attributeCode] = $product->getData($attributeCode);
                $product->setData($attributeCode, $value);
                $resource->saveAttribute($product, $attributeCode);
                if ($attributeCode === 'url_key' && $this->moduleConfig->enableUrlRewrite($storeId)) {
                    $this->appendRewrites->execute([$product], [$storeId]);
                }
            }
            $resource->commit();
        } catch (Exception $e) {
            if ($transactionStarted) {
                $resource->rollBack();
                $product->addData($originalValues);
            }
            $this->logger->error('Product translation failed', [
                'sku' => $product->getSku(),
                'store' => $storeName,
                'store_id' => $storeId,
                'attribute' => $attributeCode,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * @param ProductInterface $product
     * @param int $storeId
     * @param string $targetLanguage
     * @param string $sourceLanguage
     * @throws LocalizedException
     * @throws Exception
     */
    protected function translateGalleryAlternativeTexts(
        ProductInterface $product,
        int $storeId,
        string $targetLanguage,
        string $sourceLanguage
    ): void {
        $gallery = $this->gallery->loadProductGalleryByAttributeId(
            $product,
            (int)$this->productResource
                ->getAttribute(ProductInterface::MEDIA_GALLERY)->getAttributeId()
        );

        $translations = [];
        foreach ($gallery as $mediaImage) {
            // Magento resolves the store label with a fallback to the default label.
            $label = $mediaImage['label'];
            if (!is_string($label) || trim($label) === '') {
                continue;
            }

            $translated = $this->translator->translate($label, $targetLanguage, $sourceLanguage);
            if (trim($translated) === '') {
                throw new LocalizedException(__('The gallery label translation was empty.'));
            }
            $translations[(int)$mediaImage['value_id']] = $translated;
        }

        if (!$translations) {
            return;
        }

        $linkField = $this->productResource->getLinkField();
        $productId = (int)$product->getData($linkField);
        $rows = $this->gallery->loadDataFromTableByValueId(
            Gallery::GALLERY_VALUE_TABLE,
            array_keys($translations),
            $storeId,
            ['record_id', 'value_id', $linkField]
        );
        foreach ($rows as $row) {
            // A gallery value can be shared by multiple products.
            $valueId = (int)$row['value_id'];
            if ((int)$row[$linkField] !== $productId || !isset($translations[$valueId])) {
                continue;
            }
            $this->gallery->getConnection()->update(
                $this->gallery->getTable(Gallery::GALLERY_VALUE_TABLE),
                ['label' => $translations[$valueId]],
                ['record_id = ?' => (int)$row['record_id']]
            );
            unset($translations[$valueId]);
        }

        foreach ($translations as $valueId => $label) {
            $this->gallery->insertGalleryValueInStore([
                'value_id' => $valueId,
                'store_id' => $storeId,
                $linkField => $productId,
                'label' => $label,
                'position' => null,
                'disabled' => null,
            ]);
        }
    }

    /**
     * @param array|string $parsedContent
     * @param string $textToTranslate
     * @param string $targetLanguage
     * @param string $sourceLanguage
     * @return string
     * @throws Exception
     */
    protected function translateParsedContent(
        array|string $parsedContent,
        string $textToTranslate,
        string $targetLanguage,
        string $sourceLanguage
    ): string {
        if (is_string($parsedContent)) {
            return $this->translator->translate(
                $textToTranslate,
                $targetLanguage,
                $sourceLanguage
            );
        }

        return $this->serviceHelper->translatePageBuilderText(
            $textToTranslate,
            $parsedContent,
            fn(string $text): string => $this->translator->translate($text, $targetLanguage, $sourceLanguage)
        );
    }
}
