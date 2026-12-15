<?php

declare(strict_types=1);

namespace MageOS\AutomaticTranslation\Helper;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Store\Model\StoreManagerInterface;

class Service extends AbstractHelper
{
    /**
     * @param Context $context
     * @param StoreManagerInterface $storeManager
     * @param ModuleConfig $moduleConfig
     */
    public function __construct(
        Context $context,
        protected StoreManagerInterface $storeManager,
        protected ModuleConfig $moduleConfig
    ) {
        parent::__construct($context);
    }

    /**
     * @return array
     */
    public function getStoresToTranslate(): array
    {
        return $this->getEnabledStores(fn($store) => $store->getName());
    }

    /**
     * @return array
     */
    public function getStoresLanguages(): array
    {
        return array_unique(
            $this->getEnabledStores(fn($store) => $this->moduleConfig->getDestinationLanguage((int)$store->getId()))
        );
    }

    /**
     * @param callable $valueExtractor
     * @return array
     */
    protected function getEnabledStores(callable $valueExtractor): array
    {
        $result = [];
        foreach ($this->storeManager->getStores() as $store) {
            if ($this->moduleConfig->isEnable((int)$store->getId())) {
                $result[(int)$store->getId()] = $valueExtractor($store);
            }
        }
        return $result;
    }

    /**
     * @param string $html
     * @return string
     */
    protected function stripContentSettings(string $html): string
    {
        return preg_replace('/\s*content_settings="[^"]*"/', '', $html) ?? $html;
    }

    /**
     * @param string $string
     * @return string
     */
    public function encodePageBuilderHtmlBox(string $string): string
    {
        $root = $this->loadFragment($string);
        if (!$root) {
            return $string;
        }

        $xpath = new DOMXPath($root->ownerDocument);
        $blocks = $xpath->query('//*[@data-content-type="html" and *]');
        if (!$blocks->length) {
            return $string;
        }
        foreach ($blocks as $block) {
            $block->textContent = $this->innerHtml($block);
        }
        return $this->innerHtml($root);
    }

    /**
     * @param string $string
     * @return array|string
     */
    public function parsePageBuilderHtmlBox(string $string): array|string
    {
        if (stripos($string, 'data-content-type') === false) {
            return $string;
        }

        $contents = [];
        $result = $this->mapHtmlText(
            $this->stripContentSettings($string),
            static function (string $text) use (&$contents): string {
                if (strlen($text) > 2) {
                    $contents[] = ['source' => $text];
                }
                return $text;
            }
        );
        return $result === null ? $string : $contents;
    }

    /**
     * Translate each original text node at most once, even when labels repeat or translations overlap.
     *
     * @param string $html
     * @param array $parsedContent
     * @param callable $translate
     * @return string
     */
    public function translatePageBuilderText(string $html, array $parsedContent, callable $translate): string
    {
        $sources = array_fill_keys(array_column($parsedContent, 'source'), true);
        $translated = [];
        return $this->mapHtmlText(
            $html,
            static function (string $text) use ($sources, $translate, &$translated): string {
                if (!isset($sources[$text]) || str_contains($text, '{{')) {
                    return $text;
                }
                return $translated[$text] ??= $translate($text);
            }
        ) ?? $html;
    }

    /**
     * Reuse translated widget parameters in the preview without rewriting its attributes.
     */
    public function translateWidgetPreview(string $html, array $translations): string
    {
        return $this->mapHtmlText(
            $html,
            static fn(string $text): string => strtr($text, $translations),
            false
        ) ?? $html;
    }

    /**
     * Return null for ordinary content so callers keep their plain text translation path.
     */
    private function mapHtmlText(string $html, callable $map, bool $pageBuilder = true): ?string
    {
        $root = $this->loadFragment($html);
        if (!$root) {
            return null;
        }

        $xpath = new DOMXPath($root->ownerDocument);
        $scope = $pageBuilder
            ? '//*[@data-content-type="html" or @data-content-type="text" or @data-content-type="heading"]'
            : '/html/body/div';
        if (!$xpath->query($scope)->length) {
            return null;
        }

        $changed = false;
        $nodes = $xpath->query($scope . '//text()[not(ancestor::script or ancestor::style)]');
        foreach ($nodes as $node) {
            $value = $node->nodeValue;
            $text = trim($value);
            if ($text === '') {
                continue;
            }

            // HTML Code blocks store their inner markup as escaped text.
            if ($pageBuilder && $node->parentNode->getAttribute('data-content-type') === 'html'
                && $text !== strip_tags($text)
            ) {
                $replacement = $this->mapHtmlText($text, $map, false) ?? $text;
            } else {
                $replacement = $map($text);
            }

            if ($text !== $replacement) {
                $offset = strlen($value) - strlen(ltrim($value));
                $node->nodeValue = substr_replace($value, $replacement, $offset, strlen($text));
                $changed = true;
            }
        }

        return $changed ? $this->innerHtml($root) : $html;
    }

    /**
     * Keep all top-level siblings, including styles and scripts, inside one UTF-8 fragment.
     */
    private function loadFragment(string $html): ?DOMElement
    {
        $dom = new DOMDocument();
        $dom->loadHTML(
            '<?xml encoding="utf-8" ?><div>' . $html . '</div>',
            LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        return $dom->getElementsByTagName('div')->item(0);
    }

    /**
     * Keep libxml from URL-encoding Magento's {{store}} and {{media}} directives.
     */
    private function innerHtml(DOMElement $root): string
    {
        $dom = $root->ownerDocument;
        $xpath = new DOMXPath($dom);
        $urls = [];
        foreach ($xpath->query('.//@href | .//@src', $root) as $attribute) {
            $key = 'MAGEOS_URL_' . count($urls) . '_';
            $prefix = ' ' . $attribute->name . '="';
            $urls[$prefix . $key . '"'] = $prefix . htmlspecialchars($attribute->value, ENT_COMPAT, 'UTF-8') . '"';
            $attribute->value = $key;
        }

        $result = '';
        foreach ($root->childNodes as $child) {
            $result .= $dom->saveHTML($child);
        }
        return strtr($result, $urls);
    }

    /**
     * @param DOMNode $node
     * @param array $htmlContents
     */
    protected function getChildNodesContent(DOMNode $node, array &$htmlContents): void
    {
        if (in_array($node->nodeName, ['img', '#comment'], true)) {
            return;
        }

        if ($node->hasChildNodes()) {
            foreach ($node->childNodes as $childNode) {
                $this->getChildNodesContent($childNode, $htmlContents);
            }
            return;
        }

        $textContent = trim(
            $node->nodeName === '#text' ? ($node->nodeValue ?? '') : ($node->textContent ?? '')
        );

        if ($textContent !== '' && strlen($textContent) > 2) {
            $htmlContents[] = $textContent;
        }
    }
}
