# Automatic Translation
## [2.4.4] - 15/12/2026
### Fixed
- Fixed DeepL translating every store view into the language of the first store processed by the product cron: the target language is now resolved per store view, the supported languages are fetched once, and a deprecated regional code is retried once with its base code (#85)
- Fixed image label translation overwriting the store-level position and visibility of gallery images: only the label is updated on existing store rows, new store labels inherit position and visibility from the default row, blank source labels are skipped, blank translations are rejected and nothing is written if any label fails (#86)
- Fixed failed product translations being marked as completed and never retried: text attributes, last translation date and skip flag are now saved in a single transaction and rolled back on failure, other products and stores are still processed, and the CLI or cron reports the partial failure (#87)
- Fixed Page Builder content translation rewriting links, attributes, scripts and styles: only the text nodes of text, heading and HTML Code blocks are translated, while Magento link directives, widget parameters and encoded HTML Code fragments are kept intact (#88)

## [2.4.3] - 03/12/2026
### Fixed
- Fixed products not being processed in batches of 100 when periodic retranslation is enabled, which loaded every matching product of the store at once
- Fixed the "AI Integration" configuration section being accessible only to full-access administrators: the `Magento_Backend::ai_integration` ACL resource is now declared and can be assigned to user roles
- Fixed the module ACL resource being titled "Product" in the role resources tree: it is now "Automatic Translation"
- Fixed the configuration path shown in the "no store-views" message of the product and category translation modal and in the README
### Removed
- Removed the URL to non-existent controllers from the CMS page and CMS block "Generate translations" buttons, along with the constants, constructor dependencies and `getCmsBlockId()` method used only to build it

## [2.4.2] - 01/12/2026
### Changed
- Replaced the abandoned `deeplcom/deepl-php` Composer package with `deepl/deepl-php`

## [2.4.1] - 09/11/2026
### Fixed
- Fixed the DeepL, OpenAI and Gemini API keys staying readable in plain text in `core_config_data` after the config path migration: the new `DeleteLegacyConfigPaths` data patch deletes the legacy `automatic_translation/...` rows, first copying any store-specific value to the new `ai_integration/automatic_translation/...` path when none is stored there

## [2.4.0] - 16/10/2026
### Changed
- Renamed console commands to match what they do: `mage-os:procedure:test` is now `mage-os:translate:products` and `mage-os:select-attribute:test` is now `mage-os:translate:product-select-attribute-options`
### Fixed
- Fixed the OpenAI project ID being sent encrypted to OpenAI, which made every request fail with "Invalid project ID" and left the GPT model dropdown empty

## [2.3.2] - 16/10/2026
### Fixed
- Fixed a "null as an array offset" error that broke the new category form under PHP 8.5

## [2.3.1] - 08/09/2026
### Fixed
- Fixed OpenAI translations returning random text instead of the translated content: the translator now uses the Chat Completions endpoint, replacing the legacy completions one
- Fixed OpenAI errors being silently swallowed and retried instead of reported

## [2.3.0] - 26/08/2026
### Added
- Support for non-Latin target languages (e.g. Greek, Cyrillic): product and category URL keys are now transliterated with Magento's URL translit filter, the same one core uses to generate URL keys
### Fixed
- Translating a product or category into a store view with a non-Latin alphabet no longer fails on save with an invalid URL key error caused by every non-Latin character being stripped down to a single dash
## [2.2.1] - 13/07/2026
### Fixed
- Fixed a null argument error when creating a product under PHP 8.5

## [2.2.0] - 23/06/2026
### Fixed
- Fix cron expression
### Changed
- Paginate per 100 to prevent failure on large catalogs
- Use v2/languages endpoint for Deepl target language normalization

## [2.1.2] - 21/04/2026
### Fixed
- PHP 8.4 and 8.5 compatibility
- Hardened `preg_replace` return value handling in admin before-save plugins (`strtolower(null)` becomes a TypeError in PHP 8.5)
- Cast `DOMDocument::saveHTML()` results to string before passing to `html_entity_decode()` (PHP 8.5 stricter scalar type enforcement)
- Cast retranslation period to int before building `DateTime::modify()` string to avoid `DateMalformedStringException` in PHP 8.5 when the config value is empty
- Cast legacy scope value to string before re-encryption in `MigrateConfigPaths` data patch
- Cast nullable values to string/int before using as array index (PHP 8.5 null array key deprecation)
### Changed
- Allowed PHP range widened to `>=8.2 <8.6` in composer.json

## [2.1.1] - 15/04/2026
### Fixed
- Fixed type errors when saving products and categories from the admin panel and in the CMS block "Generate translations" button, by casting the store and block IDs to int

## [2.1.0] - 20/03/2026
### Changed
- Minimum PHP version lowered from 8.3 to 8.2
- Removed typed constants (PHP 8.3 feature) for 8.2 compatibility

## [2.0.2] - 20/03/2026
### Fixed
- Fixed CMS page plain text fields (title, heading, meta title, meta keywords, meta description) not being translated
- Added URL key (identifier) to CMS page translatable fields
- Fixed URL key slug sanitization using correct field name (identifier instead of url_key)
- Fixed TranslateParsedContent for string input: translates text before handling widget directives

## [2.0.1] - 20/03/2026
### Fixed
- Fixed product translate button passing null instead of 0 to isEnable() for default store

## [2.0.0] - 12/03/2026
### Changed
- **BREAKING**: Minimum PHP version raised to 8.3
- Constructor promotion across all classes
- Typed constants (const string, const array, const int) across all classes
- Modern PHP 8.0+ functions: str_contains, str_starts_with, str_ends_with replacing legacy equivalents
- Non-capturing catch blocks where exception variable is unused
- Explicit return types on all methods
- Union types and mixed type hints where appropriate
- First-class callable syntax replacing array-style callables
- Replaced empty() checks on typed nullable properties with explicit null comparisons
- Changed private methods/properties to protected for Magento interceptor compatibility
- Replaced inline FQCNs with use imports for exceptions
- General code cleanup and refactoring

## [1.11.2] - 12/03/2026
### Fixed
- Fixed widget content_settings translation using JSON decode/encode instead of unreliable regex on raw encoded string
- Added translation of repeatable items (title, content, button, image_alt) inside content_settings
- Added translation of widget preview HTML inside content_settings for Page Builder editor consistency

## [1.11.1] - 12/03/2026
### Fixed
- Fixed encodePageBuilderHtmlBox corrupting text/heading content types (double HTML-encoding, style block encoding, spurious newlines)
- Expanded parsePageBuilderHtmlBox XPath to extract text from text and heading content types, not just html
- Fixed is_string branch sending entire structural HTML to translator — now only translates widget parameters
- Fixed log message not showing exception details (sprintf instead of __())

## [1.11.0] - 11/03/2026
### Fixed
- Fixed chunking fallback for segments without block-level HTML tags (hard split on sentence/word boundaries)

### Added
- Widget directives are now excluded from translation payload and their translatable parameters are translated individually

## [1.10.1] - 10/03/2026
### Fixed
- Fixed translation failing on long texts by adding chunking plugin for translation API limits
- Fixed double-encoding of HTML entities in PageBuilder HTML Code blocks
- Fixed greedy string replacement corrupting content when identical text appeared multiple times
- Fixed DOMDocument corrupting Widget content_settings JSON attributes during translation

## [1.10.0] - 05/03/2026
### Changed
- Retry DeepL translation with 2-char target language only on deprecated target language error
- Updated popup behaviour
- Extracted parsed content translation to service, reducing code duplication
- Removed unnecessary dependency on PageBuilder module
- Loosened dependency constraints in composer.json

## [1.9.1] - 14/10/2025
### Fixed
- Fixed product and category translation buttons appearing when translation is disabled

## [1.9.0] - 10/10/2025
### Fixed
- Fixed php 8.4 compatibility by @dadolun95 in #34
- Fixed code standards issues by @rhoerr in #38 and @SamueleMartini in #30 and #35
- Changed date formatting by @SamueleMartini in #32
- Feature/config modifications by @SamueleMartini in #33
- Code refactoring by @dadolun95 in #36
- Improved README.md by @SamueleMartini in #37

## [1.8.1] - 19/02/2025
### Fixed
- Changed product and category buttons to 'secondary' actions and fixed button visualization on category adminhtml form page

## [1.8.0] - 19/02/2025
### Fixed
- Fixed configurable products translation made from adminhtml

## [1.7.1] - 11/02/2025
### Fixed
- Fixed url rewrite generation after url key translation in translation via cron job

## [1.7.0] - 10/02/2025
### Added
- Updated minimum version of the OpenAI SDK to accommodate the new format of the APIs response
- Translated product attributes only if they are not empty, to save calls and avoid incorrect engine responses
- Improved prompt for translation with OpenAI 
- Skipped translation of empty attributes when translating from admin panel

## [1.6.0] - 16/12/2024
### Fixed
- Added url rewrite generation after url translation in automatic procedure

## [1.5.1] - 16/12/2024
### Fixed
- Restored translate button for store as primary
- Fix Google Gemini prompt

## [1.5.0] - 14/12/2024
### Added
- Product gallery images alt text translation

## [1.4.0] - 13/12/2024
### Added
- Translate button as secondary type in product and category edit form
- Uncheck instructions as an attribute note instead of in the label

## [1.3.0] - 30/11/2024
### Added
- CHANGELOG file
- Better filtering of attributes to translate

### Removed
- Mandatory of 'Product select/multiselect attributes to translate' in the system.xml
- Some variables and constants not used

## [1.2.1] - 25/11/2024
### Fixed
- Fixed product saving from admin panel, which did not remove “use default” checkmark automatically

## [1.2.0] - 22/11/2024
### Changed
- Updated readme with Google Gemini

## [1.1.3] - 19/11/2024
### Changed
- Adjusted composer.json

## [1.1.2] - 15/11/2024
### Changed
- Update to 1.1.2 version

## [1.1.1] - 15/11/2024
### Fixed
- Fix some instructions

## [1.1.0] - 15/11/2024
### Added
- Implemented use of project id in OpenAI integration

## [1.0.1] - 15/11/2024
### Fixed
- Fixed parsing of OpenAI response for model list

## [1.0.0] - 15/10/2024
### Added
- First module version
