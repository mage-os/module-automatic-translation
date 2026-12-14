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

        foreach ($gallery as $mediaImage) {
            $altTextRows = $this->gallery->loadDataFromTableByValueId(
                $this->gallery::GALLERY_VALUE_TABLE,
                [$mediaImage["value_id"]]
            );
            $textToTranslate = null;
            $translationPosition = 0;
            $translationDisabled = 0;

            foreach ($altTextRows as $altTextRow) {
                if ($altTextRow["store_id"] === "0") {
                    $textToTranslate = $altTextRow["label"];
                }
                if ($altTextRow["store_id"] === (string)$storeId) {
                    $translationPosition = $altTextRow["position"];
                    $textToTranslate = $altTextRow["label"];
                    $translationDisabled = $altTextRow["disabled"];
                    $this->gallery->deleteGalleryValueInStore(
                        $mediaImage["value_id"],
                        $product->getId(),
                        $storeId
                    );
                    break;
                }
            }

            if (is_string($textToTranslate) && !empty($textToTranslate)) {
                $translatedText = $this->translator->translate(
                    $textToTranslate,
                    $targetLanguage,
                    $sourceLanguage
                );
                $this->gallery->insertGalleryValueInStore([
                    "value_id" => $mediaImage["value_id"],
                    "store_id" => $storeId,
                    "entity_id" => $product->getId(),
                    "label" => $translatedText,
                    "position" => $translationPosition,
                    "disabled" => $translationDisabled
                ]);
            }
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

        $textTranslated = html_entity_decode(htmlspecialchars_decode($textToTranslate));

        foreach ($parsedContent as $parsedString) {
            $textTranslated = str_replace(
                $parsedString["source"],
                $this->translator->translate($parsedString["source"], $targetLanguage),
                $textTranslated
            );
        }

        return $this->serviceHelper->encodePageBuilderHtmlBox($textTranslated);
    }
}
