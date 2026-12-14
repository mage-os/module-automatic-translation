<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Test\Unit\Service;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\AutomaticTranslation\Api\ProductTranslatorInterface;
use MageOS\AutomaticTranslation\Helper\ModuleConfig;
use MageOS\AutomaticTranslation\Helper\Service;
use MageOS\AutomaticTranslation\Service\TranslateProducts;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TranslateProductsTest extends TestCase
{
    public function testReportsFailureAfterProcessingRemainingProductsAndStores(): void
    {
        $config = $this->createStub(ModuleConfig::class);
        $config->method('getSourceLanguage')->willReturn('en_US');
        $config->method('getDestinationLanguage')->willReturnMap([[1, 'de_DE'], [2, 'fr_FR']]);
        $service = $this->createStub(Service::class);
        $service->method('getStoresToTranslate')->willReturn([1 => 'German', 2 => 'French']);
        $translator = $this->createMock(ProductTranslatorInterface::class);
        $translator->expects($this->exactly(4))->method('translateProduct')
            ->willReturnOnConsecutiveCalls($this->throwException(new RuntimeException('429')), null, null, null);

        $batch = $this->getMockBuilder(TranslateProducts::class)
            ->setConstructorArgs([
                $this->createStub(StoreManagerInterface::class),
                $config,
                $service,
                $this->createStub(SearchCriteriaBuilder::class),
                $this->createStub(ProductRepositoryInterface::class),
                $this->createStub(FilterBuilder::class),
                $translator,
            ])->onlyMethods(['getProductsToTranslate'])->getMock();
        $batch->expects($this->exactly(2))->method('getProductsToTranslate')->willReturn([
            $this->createStub(ProductInterface::class),
            $this->createStub(ProductInterface::class),
        ]);

        $this->expectException(LocalizedException::class);
        $batch->translateProducts();
    }
}
