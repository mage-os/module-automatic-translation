<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Model\Config;

use Magento\Cron\Model\Schedule;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueFactory;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Throwable;

class CatalogCron extends Value
{
    /**
     * @param Context $context
     * @param Registry $registry
     * @param ScopeConfigInterface $config
     * @param TypeListInterface $cacheTypeList
     * @param ValueFactory $valueFactory
     * @param Schedule $schedule
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param string $modelPath
     * @param string $expression
     * @param string $cronStringPath
     * @param array $data
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ScopeConfigInterface $config,
        TypeListInterface $cacheTypeList,
        protected ValueFactory $valueFactory,
        protected Schedule $schedule,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        string $modelPath = '',
        protected string $expression = 'groups/automatic_translation/groups/catalog/fields/product_translation_cron/value',
        protected string $cronStringPath = 'crontab/translate_products/jobs/mageos_translate_products/schedule/cron_expr',
        array $data = []
    ) {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
    }

    /**
     * Validate both configuration values before persistence.
     *
     * @return CatalogCron
     * @throws InputException
     */
    public function beforeSave(): static
    {
        foreach ([$this->getValue(), $this->getData($this->expression)] as $expression) {
            if ($expression !== null && $expression !== '' && !$this->isValidExpression((string)$expression)) {
                throw InputException::invalidFieldValue(
                    $this->getData('field_config/label') ?: 'cron expression',
                    $expression
                );
            }
        }

        return parent::beforeSave();
    }

    /**
     * Check the fields used by Magento cron scheduling.
     *
     * @param string $expression
     * @return bool
     */
    private function isValidExpression(string $expression): bool
    {
        try {
            $fields = $this->schedule->setCronExpr($expression)->getCronExprArr();
            foreach ([[0, 59], [0, 23], [1, 31], [1, 12], [0, 6]] as $index => [$minimum, $maximum]) {
                $matches = false;
                for ($value = $minimum; $value <= $maximum; $value++) {
                    $matches = $this->schedule->matchCronExpression($fields[$index], $value) || $matches;
                }
                if (!$matches) {
                    return false;
                }
            }
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    /**
     * @return CatalogCron
     * @throws LocalizedException
     */
    public function afterSave(): static
    {
        $expression = $this->getData($this->expression);

        try {
            $this->valueFactory->create()->load(
                $this->cronStringPath,
                'path'
            )->setValue(
                $expression
            )->setPath(
                $this->cronStringPath
            )->save();
        } catch (Exception $e) {
            throw new LocalizedException(__('Unable to save the cron expression.'), $e);
        }

        return parent::afterSave();
    }
}
