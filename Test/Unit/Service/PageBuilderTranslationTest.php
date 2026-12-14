<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Test\Unit\Service;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product as ProductResource;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\CatalogUrlRewrite\Model\Products\AppendUrlRewritesToProducts;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\AutomaticTranslation\Helper\ModuleConfig;
use MageOS\AutomaticTranslation\Helper\Service;
use MageOS\AutomaticTranslation\Model\Translator;
use MageOS\AutomaticTranslation\Service\ProductTranslator;
use MageOS\AutomaticTranslation\Service\TranslateParsedContent;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class PageBuilderTranslationTest extends TestCase
{
    private Service $helper;
    private Translator $provider;
    private TranslateParsedContent $admin;

    protected function setUp(): void
    {
        $this->helper = new Service(
            $this->createStub(Context::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(ModuleConfig::class)
        );
        $this->provider = $this->createStub(Translator::class);
        $this->provider->method('translate')->willReturnCallback(static fn(string $text) => match ($text) {
            'Sale' => 'Angebot',
            'Angebot' => 'Aktion',
            'text' => 'Textinhalt',
            'Tea & coffee' => 'Tee & Kaffee <frisch>',
            default => throw new \UnexpectedValueException('Unexpected provider input: ' . $text),
        });
        $this->admin = new TranslateParsedContent($this->helper, $this->provider, new Json());
    }

    public function testAdminTranslatesOnlyOriginalTextNodes(): void
    {
        [$source, $expected] = $this->pageBuilderFixture();
        self::assertSame($expected, $this->translateInAdmin($source));
    }

    public function testBatchTranslatesOnlyOriginalTextNodes(): void
    {
        [$source, $expected] = $this->pageBuilderFixture();
        self::assertSame($expected, $this->translateInBatch($source));
    }

    public function testPreservesEncodingAndEscapesTranslatedText(): void
    {
        $source = '<div data-content-type="html">&lt;a href="/Sale"&gt;Sale&lt;/a&gt;</div>'
            . '<div data-content-type="text">Tea &amp; coffee</div>';
        $expected = '<div data-content-type="html">&lt;a href="/Sale"&gt;Angebot&lt;/a&gt;</div>'
            . '<div data-content-type="text">Tee &amp; Kaffee &lt;frisch&gt;</div>';
        self::assertSame($expected, $this->translateInAdmin($source));
        self::assertSame($expected, $this->translateInBatch($source));
    }

    public function testAdminTranslatesWidgetParametersWithoutChangingTheDirective(): void
    {
        $source = '<div data-content-type="text">{{widget type="Sale" title="Sale"}}</div>';
        $expected = '<div data-content-type="text">{{widget type="Sale" title="Angebot"}}</div>';
        self::assertSame($expected, $this->translateInAdmin($source));
    }

    public function testEncodedWidgetParametersInHtmlCodeRemainEncoded(): void
    {
        $prefix = '<div data-content-type="html">{{widget type=&quot;Sale&quot; title=&quot;';
        $suffix = '&quot;}}</div>';
        self::assertSame($prefix . 'Angebot' . $suffix, $this->translateInAdmin($prefix . 'Sale' . $suffix));
    }

    public function testPlainTextStillUsesTheProvider(): void
    {
        self::assertSame('Angebot', $this->translateInAdmin('Sale'));
        self::assertSame('Angebot', $this->translateInBatch('Sale'));
    }

    public function testPreservesMagentoUrlsAndHeadingMarkup(): void
    {
        $prefix = '<h2 data-content-type="heading"><a href="{{store url=\'Sale\'}}">';
        $suffix = '</a><img src="{{media url=Sale}}"></h2>';
        $expected = $prefix . 'Angebot' . $suffix;

        self::assertSame($expected, $this->translateInAdmin($prefix . 'Sale' . $suffix));
        self::assertSame($expected, $this->translateInBatch($prefix . 'Sale' . $suffix));
    }

    public function testContentSettingsPreviewTranslatesLabelsWithoutChangingLinks(): void
    {
        $settings = static function (string $label): string {
            $values = ['banner_title' => $label, 'banner_link' => '/Sale'];
            $data = json_encode(['values' => $values], JSON_UNESCAPED_SLASHES);
            $preview = '<a href="/Sale">' . $label . '</a>';
            $json = json_encode(['data' => $data, 'preview' => $preview], JSON_UNESCAPED_SLASHES);
            return htmlspecialchars($json, ENT_COMPAT, 'UTF-8');
        };
        $prefix = '<div data-content-type="text" content_settings="';
        self::assertSame(
            $prefix . $settings('Angebot') . '"></div>',
            $this->translateInAdmin($prefix . $settings('Sale') . '"></div>')
        );
    }

    public function testEncodingAnHtmlBlockKeepsAllSiblingStylesAndScriptsInPlace(): void
    {
        $before = '<style>.a{color:red}</style><script>a()</script><div data-content-type="html">';
        $after = '</div><style>.b{color:blue}</style><script>b()</script>';
        self::assertSame(
            $before . '&lt;p&gt;Sale&lt;/p&gt;' . $after,
            $this->helper->encodePageBuilderHtmlBox($before . '<p>Sale</p>' . $after)
        );
    }

    private function pageBuilderFixture(): array
    {
        $before = '<style>.Sale{color:red}</style><div data-content-type="text" title="Sale">'
            . '<!--Sale--><script>let label = "Sale";</script><a href="/Sale">';
        $after = '</div><style>.text{color:blue}</style><script>label = "text";</script>'
            . '<div data-content-type="image">Sale</div>';
        return [
            $before . ' Sale </a><p>text</p><p>Sale</p><strong>Angebot</strong>' . $after,
            $before . ' Angebot </a><p>Textinhalt</p><p>Angebot</p><strong>Aktion</strong>' . $after,
        ];
    }

    private function translateInAdmin(string $source): string
    {
        return $this->admin->execute($this->helper->parsePageBuilderHtmlBox($source), $source, 'de_DE');
    }

    private function translateInBatch(string $source): string
    {
        $config = $this->createStub(ModuleConfig::class);
        $config->method('getProductTxtAttributeToTranslate')->willReturn(['description']);
        $service = new ProductTranslator(
            $config,
            $this->helper,
            $this->provider,
            $this->createStub(ProductResource::class),
            $this->createStub(Gallery::class),
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(AppendUrlRewritesToProducts::class),
            new NullLogger()
        );
        $product = $this->getMockBuilder(Product::class)
            ->disableOriginalConstructor()->onlyMethods(['getSku'])->getMock();
        $product->expects($this->never())->method('getSku');
        $product->setData('description', $source);
        $service->translateProduct($product, 'de_DE', 'en_US', 'German', 1);
        return $product->getData('description');
    }
}
