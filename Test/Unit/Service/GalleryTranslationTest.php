<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Test\Unit\Service;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\CatalogUrlRewrite\Model\Products\AppendUrlRewritesToProducts;
use Magento\Framework\DataObject;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\AutomaticTranslation\Api\TranslatorInterface;
use MageOS\AutomaticTranslation\Helper\ModuleConfig;
use MageOS\AutomaticTranslation\Helper\Service;
use MageOS\AutomaticTranslation\Service\ProductTranslator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

class GalleryTranslationTest extends TestCase
{
    private Gallery&MockObject $gallery;
    private AdapterInterface&MockObject $connection;
    private TranslatorInterface&MockObject $provider;

    protected function setUp(): void
    {
        $this->gallery = $this->createMock(Gallery::class);
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->provider = $this->createMock(TranslatorInterface::class);
        $this->gallery->method('getConnection')->willReturn($this->connection);
        $this->gallery->method('getTable')->willReturn('gallery_values');
        $this->gallery->expects($this->never())->method('deleteGalleryValueInStore');
    }

    public function testProviderFailureLeavesOverrideUntouched(): void
    {
        $this->expectNoWrites();
        $this->provider->expects($this->once())->method('translate')->willThrowException(new RuntimeException('429'));

        $this->expectException(RuntimeException::class);
        $this->translate('Old caption');
    }

    public function testSkipsBlankLabelWithoutRemovingOverride(): void
    {
        $this->expectNoWrites();
        $this->provider->expects($this->never())->method('translate');

        $this->translate('');
    }

    public function testRejectsBlankTranslationWithoutRemovingOverride(): void
    {
        $this->expectNoWrites();
        $this->provider->expects($this->once())->method('translate')->willReturn('  ');

        $this->expectException(LocalizedException::class);
        $this->translate('Old caption');
    }

    public function testChangesOnlyTheLabelForThisProductAndStore(): void
    {
        $this->gallery->expects($this->never())->method('insertGalleryValueInStore');
        $this->provider->expects($this->once())->method('translate')
            ->with('Old caption', 'de_DE', 'en_US')->willReturn('Neuer Titel');
        $this->connection->expects($this->once())->method('update')
            ->with('gallery_values', ['label' => 'Neuer Titel'], ['record_id = ?' => 42]);

        $this->translate('Old caption');
    }

    public function testNewStoreLabelKeepsPositionAndVisibilityInherited(): void
    {
        $this->connection->expects($this->never())->method('update');
        $this->provider->expects($this->once())->method('translate')->willReturn('Neuer Titel');
        $this->gallery->expects($this->once())->method('insertGalleryValueInStore')->with([
            'value_id' => 5, 'store_id' => 2, 'entity_id' => 8, 'label' => 'Neuer Titel',
            'position' => null, 'disabled' => null,
        ]);

        $this->translate('Default caption', false);
    }

    private function expectNoWrites(): void
    {
        $this->connection->expects($this->never())->method('update');
        $this->gallery->expects($this->never())->method('insertGalleryValueInStore');
    }

    private function translate(string $label, bool $hasOverride = true): void
    {
        $config = $this->createStub(ModuleConfig::class);
        $config->method('getProductTxtAttributeToTranslate')->willReturn(['gallery_alt']);
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnMap([['entity_id', null, 8]]);
        $resource = $this->createStub(ProductResource::class);
        $resource->method('getLinkField')->willReturn('entity_id');
        $resource->method('getAttribute')->willReturn(new DataObject(['attribute_id' => 90]));
        $this->gallery->method('loadProductGalleryByAttributeId')->willReturn([['value_id' => 5, 'label' => $label]]);
        $rows = [
            [
                'record_id' => '41', 'store_id' => '2', 'entity_id' => '9', 'value_id' => '5',
                'label' => 'Other', 'position' => 3, 'disabled' => 0,
            ],
        ];
        if ($hasOverride) {
            $rows[] = [
                'record_id' => '42', 'store_id' => '2', 'entity_id' => '8', 'value_id' => '5',
                'label' => $label, 'position' => 7, 'disabled' => 1,
            ];
        }
        $this->gallery->method('loadDataFromTableByValueId')
            ->with(Gallery::GALLERY_VALUE_TABLE, [5], 2)->willReturn($rows);

        $service = new ProductTranslator(
            $config,
            $this->createStub(Service::class),
            $this->provider,
            $resource,
            $this->gallery,
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(AppendUrlRewritesToProducts::class),
            new NullLogger()
        );
        $service->translateProduct($product, 'de_DE', 'en_US', 'German', 2);
    }
}
