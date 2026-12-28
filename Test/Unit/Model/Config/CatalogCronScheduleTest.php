<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Test\Unit\Model\Config;

use Magento\Config\Model\ResourceModel\Config\Data;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueFactory;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use MageOS\AutomaticTranslation\Model\Config\CatalogCron;
use PHPUnit\Framework\TestCase;

class CatalogCronScheduleTest extends TestCase
{
    private const SCHEDULE_PATH = 'crontab/example/jobs/example/schedule/cron_expr';

    /**
     * Locking a value (config:set --lock-env) and app:config:import call afterSave() without submitted form data.
     */
    public function testKeepsScheduleWithoutSubmittedFormData(): void
    {
        self::assertSame('*/15 * * * *', $this->saveSchedule('*/15 * * * *'));
    }

    public function testEmptyValueClearsSchedule(): void
    {
        self::assertSame('', $this->saveSchedule(''));
    }

    private function saveSchedule(string $value): ?string
    {
        $context = $this->createStub(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createStub(ManagerInterface::class));
        $resource = $this->createMock(Data::class);
        $arguments = [
            'context' => $context,
            'registry' => $this->createStub(Registry::class),
            'config' => $this->createStub(ScopeConfigInterface::class),
            'cacheTypeList' => $this->createStub(TypeListInterface::class),
            'resource' => $resource,
        ];
        $schedule = new Value(...$arguments);
        $schedule->setValue('0 0 * * *');
        $resource->expects($this->once())->method('save')->with($schedule);
        $valueFactory = $this->createStub(ValueFactory::class);
        $valueFactory->method('create')->willReturn($schedule);

        $field = (new ObjectManager($this))->getObject(CatalogCron::class, $arguments + [
            'valueFactory' => $valueFactory,
            'resourceCollection' => null,
            'cronStringPath' => self::SCHEDULE_PATH,
        ]);
        $field->setValue($value);
        $field->afterSave();

        self::assertSame(self::SCHEDULE_PATH, $schedule->getPath());

        return $schedule->getValue();
    }
}
