<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Test\Unit\Service;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\CatalogUrlRewrite\Model\Products\AppendUrlRewritesToProducts;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\AutomaticTranslation\Api\AttributeProviderInterface;
use MageOS\AutomaticTranslation\Api\TranslatorInterface;
use MageOS\AutomaticTranslation\Helper\ModuleConfig;
use MageOS\AutomaticTranslation\Helper\Service;
use MageOS\AutomaticTranslation\Service\ProductTranslator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class ProductTranslationTest extends TestCase
{
    private Product $product;
    private ProductResource&MockObject $resource;
    private TranslatorInterface&MockObject $provider;
    private ProductTranslator $translator;

    protected function setUp(): void
    {
        $product = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()->onlyMethods(['getSku'])->getMock();
        $product->expects($this->once())->method('getSku')->willReturn('linen-towel');
        $this->product = $product;
        $this->product->setData('name', 'Linen Towel');
        $this->product->setData(AttributeProviderInterface::SKIP_TRANSLATION, 0);
        $this->product->setData(AttributeProviderInterface::LAST_TRANSLATION, '2025-01-02 03:04:05');

        $config = $this->createStub(ModuleConfig::class);
        $config->method('getProductTxtAttributeToTranslate')->willReturn(['name', 'description']);
        $service = $this->createStub(Service::class);
        $service->method('parsePageBuilderHtmlBox')->willReturnArgument(0);
        $this->resource = $this->createMock(ProductResource::class);
        $this->provider = $this->createMock(TranslatorInterface::class);
        $this->translator = new ProductTranslator(
            $config,
            $service,
            $this->provider,
            $this->resource,
            $this->createStub(Gallery::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(AppendUrlRewritesToProducts::class),
            new NullLogger()
        );
    }

    public function testRetryTranslatesAndMarksCompleteOnlyAfterSuccess(): void
    {
        $this->provider->expects($this->exactly(2))->method('translate')
            ->with('Linen Towel', 'de_DE', 'en_US')
            ->willReturnOnConsecutiveCalls($this->throwException(new RuntimeException('429')), 'Leinenhandtuch');
        $saved = [];
        $this->resource->expects($this->exactly(3))->method('saveAttribute')
            ->willReturnCallback(static function (Product $product, string $code) use (&$saved): void {
                $saved[$code] = $product->getData($code);
            });

        $this->assertFailurePreservesProduct('429');
        self::assertSame([], $saved);

        $this->translator->translateProduct($this->product, 'de_DE', 'en_US', 'German', 1);
        self::assertSame('Leinenhandtuch', $saved['name']);
        self::assertTrue($saved[AttributeProviderInterface::SKIP_TRANSLATION]);
        self::assertNotSame('2025-01-02 03:04:05', $saved[AttributeProviderInterface::LAST_TRANSLATION]);
    }

    public function testFailedSecondRequestDoesNotSaveTheFirstTranslation(): void
    {
        $this->product->setData('description', 'Pure linen');
        $this->provider->expects($this->exactly(2))->method('translate')
            ->willReturnOnConsecutiveCalls('Leinenhandtuch', $this->throwException(new RuntimeException('429')));
        $this->resource->expects($this->never())->method('saveAttribute');

        $this->assertFailurePreservesProduct('429');
    }

    public function testEmptyResponseDoesNotClearTheAttribute(): void
    {
        $this->provider->expects($this->once())->method('translate')->willReturn('  ');
        $this->resource->expects($this->never())->method('saveAttribute');

        $this->expectException(LocalizedException::class);
        $this->translator->translateProduct($this->product, 'de_DE', 'en_US', 'German', 1);
    }

    public function testFailedCompletionWriteRollsBackTheProduct(): void
    {
        $this->provider->expects($this->once())->method('translate')->willReturn('Leinenhandtuch');
        $this->resource->expects($this->once())->method('beginTransaction');
        $this->resource->expects($this->never())->method('commit');
        $this->resource->expects($this->once())->method('rollBack');
        $this->resource->method('saveAttribute')->willReturnCallback(static function ($product, $code): void {
            if ($code === AttributeProviderInterface::SKIP_TRANSLATION) {
                throw new RuntimeException('Write failed');
            }
        });

        $this->assertFailurePreservesProduct('Write failed');
    }

    private function assertFailurePreservesProduct(string $message): void
    {
        try {
            $this->translator->translateProduct($this->product, 'de_DE', 'en_US', 'German', 1);
            self::fail('The provider or persistence error should reach the caller.');
        } catch (RuntimeException $error) {
            self::assertSame($message, $error->getMessage());
        }
        self::assertSame('Linen Towel', $this->product->getData('name'));
        self::assertSame(0, $this->product->getData(AttributeProviderInterface::SKIP_TRANSLATION));
        self::assertSame('2025-01-02 03:04:05', $this->product->getData(AttributeProviderInterface::LAST_TRANSLATION));
    }
}
