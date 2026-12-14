<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Api;

/**
 * Interface TranslateProductsInterface
 */
interface TranslateProductsInterface
{
    /**
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException If any product failed during the batch.
     */
    public function translateProducts(): void;
}
