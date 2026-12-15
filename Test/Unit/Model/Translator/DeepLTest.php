<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Test\Unit\Model\Translator;

use DeepL\DeepLException;
use DeepL\Language;
use DeepL\TextResult;
use DeepL\Translator;
use DeepL\TranslatorFactory;
use MageOS\AutomaticTranslation\Helper\ModuleConfig;
use MageOS\AutomaticTranslation\Model\Translator\DeepL;
use PHPUnit\Framework\TestCase;

class DeepLTest extends TestCase
{
    public function testResolvesEachStoreLocaleOnTheSameClient(): void
    {
        $client = $this->createMock(Translator::class);
        $client->expects($this->once())->method('getTargetLanguages')->willReturn([
            new Language('German', 'DE', true),
            new Language('French', 'FR', true),
            new Language('British English', 'EN-GB', false),
        ]);
        $client->method('translateText')->willReturnCallback(
            static fn(string $text, string $source, string $target) => new TextResult($target, $source, null)
        );
        $adapter = $this->createAdapter($client);

        self::assertSame('de', $adapter->translate('Mug', 'de_DE', 'en_US'));
        self::assertSame('fr', $adapter->translate('Mug', 'fr_FR', 'en_US'));
        self::assertSame('de', $adapter->translate('Mug', 'de_DE', 'en_US'));
        self::assertSame('en-GB', $adapter->translate('Tasse', 'en_GB', 'de_DE'));
        self::assertSame('it', $adapter->translate('Mug', 'it', 'en_US'));
    }

    public function testDeprecatedRegionRetriesOnceWithTheBaseLanguage(): void
    {
        $client = $this->createMock(Translator::class);
        $client->method('getTargetLanguages')->willReturn([new Language('British English', 'EN-GB', false)]);
        $targets = [];
        $client->expects($this->exactly(2))->method('translateText')->willReturnCallback(
            static function (string $text, string $source, string $target, array $options) use (&$targets): TextResult {
                $targets[] = $target;
                self::assertSame('de', $source);
                self::assertSame(['tag_handling' => 'html'], $options);
                if (count($targets) === 1) {
                    throw new DeepLException('Target language is deprecated');
                }
                return new TextResult('<p>Mug</p>', $source, null);
            }
        );

        $result = $this->createAdapter($client)->translate('<p>Tasse</p>', 'en_GB', 'de_DE');

        self::assertSame('<p>Mug</p>', $result);
        self::assertSame(['en-GB', 'en'], $targets);
    }

    public function testDoesNotRetryUnrelatedErrors(): void
    {
        $client = $this->createMock(Translator::class);
        $client->expects($this->once())->method('translateText')->willThrowException(new DeepLException('Unavailable'));

        $this->expectException(DeepLException::class);
        $this->expectExceptionMessage('Unavailable');
        $this->createAdapter($client)->translate('Tasse', 'en-GB');
    }

    private function createAdapter(Translator $client): DeepL
    {
        $factory = $this->createStub(TranslatorFactory::class);
        $factory->method('create')->willReturn($client);
        return new DeepL($factory, $this->createStub(ModuleConfig::class));
    }
}
