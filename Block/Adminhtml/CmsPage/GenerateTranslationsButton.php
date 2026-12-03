<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Block\Adminhtml\CmsPage;

use Magento\Backend\Block\Widget\Context;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Block\Adminhtml\Page\Edit\GenericButton;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderInterface;
use MageOS\AutomaticTranslation\Helper\ModuleConfig;
use MageOS\AutomaticTranslation\Helper\Service;

class GenerateTranslationsButton extends GenericButton implements ButtonProviderInterface
{
    /**
     * @param Context $context
     * @param PageRepositoryInterface $pageRepository
     * @param ModuleConfig $moduleConfig
     * @param Service $service
     */
    public function __construct(
        Context $context,
        PageRepositoryInterface $pageRepository,
        protected ModuleConfig $moduleConfig,
        protected Service $service
    ) {
        parent::__construct($context, $pageRepository);
    }

    /**
     * @return array
     */
    public function getButtonData(): array
    {
        if (!$this->moduleConfig->isEnable()) {
            return [];
        }

        if (empty($this->service->getStoresLanguages())) {
            return [];
        }

        return [
            'label' => __('Generate translations'),
            'class' => 'action-secondary',
            'on_click' => 'window.mageosTranslationPopup()',
            'sort_order' => 10
        ];
    }
}
