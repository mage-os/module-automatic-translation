<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Test\Unit\Model\Config;

use Magento\Config\Model\ResourceModel\Config\Data;
use Magento\Cron\Model\DeadlockRetrierInterface;
use Magento\Cron\Model\Schedule;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueFactory;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Intl\DateTimeFactory;
use Magento\Framework\Model\AbstractModel;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use MageOS\AutomaticTranslation\Model\Config\CatalogCron;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Throwable;

class CatalogCronTest extends TestCase
{
    #[DataProvider('expressionProvider')]
    public function testSaveAgreesWithCoreMatcher(
        ?string $expression,
        bool $attributeCron,
        ?string $sourceValue = null
    ): void {
        $di = simplexml_load_file(dirname(__DIR__, 4) . '/etc/di.xml');
        $arguments = $di->xpath('//virtualType[@name="MageOS\AutomaticTranslation\Model\Config\SelectAttributeCron"]'
            . '/arguments/argument');
        $attribute = [];
        foreach ($arguments as $argument) {
            $attribute[(string)$argument['name']] = (string)$argument;
        }
        $paths = [
            [
                'groups/automatic_translation/groups/catalog/fields/product_translation_cron/value',
                'crontab/translate_products/jobs/mageos_translate_products/schedule/cron_expr',
            ],
            [$attribute['expression'], $attribute['cronStringPath']],
        ];
        [$expressionPath, $cronPath] = $paths[$attributeCron ? 1 : 0];
        $fieldId = explode('/', $expressionPath)[5];
        $system = simplexml_load_file(dirname(__DIR__, 4) . '/etc/adminhtml/system.xml');
        $label = (string)$system->xpath('//field[@id="' . $fieldId . '"]/label')[0];
        $writes = [];
        $resource = $this->createStub(Data::class);
        $resource->method('getIdFieldName')->willReturn('config_id');
        $resource->method('load')->willReturnSelf();
        $resource->method('save')->willReturnCallback(
            static function (AbstractModel $model) use (&$writes, $resource) {
                $model->beforeSave();
                $writes[$model->getPath()] = $model->getValue();
                $model->afterSave();
                return $resource;
            }
        );
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(ManagerInterface::class));
        $registry = $this->createStub(Registry::class);
        $config = $this->createStub(ScopeConfigInterface::class);
        $cache = $this->createStub(TypeListInterface::class);
        $schedule = new Schedule(
            $context,
            $registry,
            $resource,
            timezoneConverter: $this->createStub(TimezoneInterface::class),
            dateTimeFactory: $this->createStub(DateTimeFactory::class),
            retrier: $this->createStub(DeadlockRetrierInterface::class)
        );
        $derived = new Value($context, $registry, $config, $cache, $resource);
        $factory = $this->createStub(ValueFactory::class);
        $factory->method('create')->willReturn($derived);
        $backend = (new ObjectManager($this))->getObject(CatalogCron::class, [
            'context' => $context,
            'registry' => $registry,
            'config' => $config,
            'cacheTypeList' => $cache,
            'valueFactory' => $factory,
            'resource' => $resource,
            'resourceCollection' => null,
            'modelPath' => '',
            'expression' => $expressionPath,
            'cronStringPath' => $cronPath,
            'data' => [],
            'schedule' => $schedule,
        ]);
        $sourcePath = 'ai_integration/automatic_translation/catalog/' . $fieldId;
        $sourceValue = $sourceValue ?? $expression;
        $submitted = $expression;
        foreach (array_reverse(explode('/', $expressionPath)) as $key) {
            $submitted = [$key => $submitted];
        }
        $backend->addData($submitted)->setPath($sourcePath)->setValue($sourceValue);
        $backend->setData('field_config', ['label' => $label]);
        $valid = $this->coreAcceptsExpression($schedule, $expression)
            && $this->coreAcceptsExpression($schedule, $sourceValue);
        $exception = null;
        try {
            $backend->save();
        } catch (LocalizedException $exception) {
            self::assertStringContainsString($label, $exception->getMessage());
        }
        if ($valid) {
            self::assertNull($exception, 'Every expression core can run must remain accepted.');
            self::assertSame([$sourcePath => $sourceValue, $cronPath => $expression], $writes);
        } else {
            self::assertSame([], $writes, 'Invalid input must not reach either configuration write.');
            self::assertInstanceOf(LocalizedException::class, $exception);
        }
    }

    private function coreAcceptsExpression(Schedule $schedule, ?string $expression): bool
    {
        if ($expression === null || $expression === '') {
            return true;
        }
        try {
            $schedule->setCronExpr($expression);
            $fields = $schedule->getCronExprArr();
            $matches = [];
            foreach ([[0, 59], [0, 23], [1, 31], [1, 12], [0, 6]] as $index => [$minimum, $maximum]) {
                $matches[] = array_filter(
                    range($minimum, $maximum),
                    static fn (int $value): bool => $schedule->matchCronExpression($fields[$index], $value)
                );
            }
            return count(array_filter($matches)) === 5;
        } catch (Throwable) {
            return false;
        }
    }

    public static function expressionProvider(): array
    {
        $expressions = [
            'every hour', '61 * * * *', '*/0 * * * *', '* 24 * * *', '* * 0 * *',
            '* * * 13 *', '* * * * 7', '0,61 * * * *', '*,61 * * * *', '59-61 * * * *',
            '10-5 * * * *', '*/-2 * * * *', '*/1.5 * * * *', '0,,1 * * * *',
            '* * * *', '* * * * * * *', '* * * invalid *', '*-0 * * * *',
            '0 * * * */00', '0 * * * mon-fri/0', '0 * * * mon,7', '0 * * 0-12 *',
            '0 * * * 6-0', '0.5 * * * *', '0 * * * *junk', '   ',
            '*/' . PHP_INT_MAX . '0 * * * *', '*/' . str_repeat('9', 310) . ' * * * *',
            '*/15 * * * *', '0 * * * *', '', '* * * * *', '0,30 8-17/2 1-31 1-12 0-6',
            '0 0 * january-june/2 mon-fri', '0 0 * JAN MON', '5/15 * * * *',
            '  0  * * * *  ', '0 0 1 1 * 2027', null,
            '*/' . PHP_INT_MAX . ' * * * *', '*/015 * * * *',
            '0 0 31 2 *', "\0*/15 * * * *", "*/15 * * * *\0",
        ];
        foreach (['0-7', '1-7', '5-7', '1,7', '0-60', '0-24', '0-31', '*,broken', '0,broken'] as $field) {
            for ($index = 0; $index < 5; $index++) {
                $fields = ['*', '*', '*', '*', '*'];
                $fields[$index] = $field;
                $expressions[] = implode(' ', $fields);
            }
        }
        $backends = [];
        foreach ($expressions as $index => $expression) {
            $backends['products: ' . $index] = [$expression, false];
            $backends['attributes: ' . $index] = [$expression, true];
        }
        foreach (['every hour', '61 * * * *', '*/0 * * * *'] as $expression) {
            $backends['products: derived ' . $expression] = [$expression, false, '*/15 * * * *'];
            $backends['attributes: derived ' . $expression] = [$expression, true, '*/15 * * * *'];
        }
        return $backends;
    }
}
