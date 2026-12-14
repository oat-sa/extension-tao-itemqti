<?php

/**
 * This program is free software; you can redistribute it and/or
 * modify it under the terms of the GNU General Public License
 * as published by the Free Software Foundation; under version 2
 * of the License (non-upgradable).
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 31 Milk St # 960789 Boston, MA 02196 USA.
 *
 * Copyright (c) 2013-2019 (original work) Open Assessment Technologies SA (under the project TAO-PRODUCT);
 *
 *
 */

namespace oat\taoQtiItem\controller;

use common_exception_BadRequest;
use common_exception_Error;
use core_kernel_classes_Class;
use core_kernel_classes_Resource;
use oat\generis\model\data\event\ResourceUpdated;
use oat\generis\model\OntologyAwareTrait;
use oat\oatbox\event\EventManager;
use oat\tao\model\ClientLibConfigRegistry;
use oat\tao\model\featureFlag\WProofreaderClientConfigHandler;
use oat\tao\model\featureFlag\FeatureFlagChecker;
use oat\tao\model\featureFlag\FeatureFlagCheckerInterface;
use oat\tao\model\TaskOrchestrator\TaskOrchestratorEmailService;
use oat\tao\model\featureFlag\FeatureFlagConfigSwitcher;
use oat\tao\model\http\HttpJsonResponseTrait;
use oat\tao\model\IdentifierGenerator\Generator\IdentifierGeneratorInterface;
use oat\tao\model\IdentifierGenerator\Generator\IdentifierGeneratorProxy;
use oat\tao\model\media\MediaBrowser;
use oat\tao\model\media\MediaService;
use oat\tao\model\TaoOntology;
use oat\taoItems\model\event\ItemCreatedEvent;
use oat\taoItems\model\media\ItemMediaResolver;
use oat\taoQtiItem\helpers\Authoring;
use oat\taoQtiItem\model\CreatorConfig;
use oat\taoQtiItem\model\event\ItemCreatorLoad;
use oat\taoQtiItem\model\HookRegistry;
use oat\taoQtiItem\model\ItemModel;
use oat\taoQtiItem\model\qti\event\UpdatedItemEventDispatcher;
use oat\taoQtiItem\model\qti\exception\QtiModelException;
use oat\taoQtiItem\model\qti\exception\StylesheetNotCssException;
use oat\taoQtiItem\model\qti\Item;
use oat\taoQtiItem\model\qti\parser\XmlToItemParser;
use oat\taoQtiItem\model\qti\Service;
use oat\taoQtiItem\model\qti\validator\ItemIdentifierValidator;
use oat\taoQtiItem\model\service\CreatorConfigFactory;
use tao_actions_CommonModule;
use tao_helpers_File;
use tao_helpers_Http;
use tao_helpers_Uri;
use taoItems_models_classes_ItemsService;
use tao_models_classes_LanguageService;

/**
 * QtiCreator Controller provide actions to edit a QTI item
 *
 * @author CRP Henri Tudor - TAO Team - {@link http://www.tao.lu}
 * @package taoQTI
 * @license GPLv2  http://www.opensource.org/licenses/gpl-2.0.php
 */
class QtiCreator extends tao_actions_CommonModule
{
    use OntologyAwareTrait;
    use HttpJsonResponseTrait;

    /** @see \oat\taoMediaManager\model\MediaSource::SCHEME_NAME */
    private const MEDIA_BROWSER_SCHEME = 'taomedia://mediamanager/';

    /** @see \oat\taoMediaManager\model\TaoMediaOntology::CLASS_URI_MEDIA_ROOT */
    private const MEDIA_ROOT_CLASS_URI = 'http://www.tao.lu/Ontologies/TAOMedia.rdf#Media';

    /** Id under which the media library is registered in {@see MediaService} */
    private const MEDIA_BROWSER_SOURCE_ID = 'mediamanager';

    /**
     * @return EventManager
     */
    protected function getEventManager()
    {
        return $this->getServiceLocator()->get(EventManager::SERVICE_ID);
    }

    /**
     * create a new QTI item
     *
     * @throws common_exception_BadRequest
     * @throws common_exception_Error
     *
     * @requiresRight id WRITE
     * @requiresRight classUri WRITE
     */
    public function createItem()
    {
        if (!\tao_helpers_Request::isAjax()) {
            throw new common_exception_BadRequest('wrong request mode');
        }
        try {
            $this->validateCsrf();
        } catch (\common_exception_Unauthorized $e) {
            $this->response = $this->getPsrResponse()->withStatus(403, __('Unable to process your request'));
            return;
        }

        $clazz = new \core_kernel_classes_Resource($this->getRequestParameter('id'));
        if ($clazz->isClass()) {
            $clazz = new \core_kernel_classes_Class($clazz);
        } else {
            foreach ($clazz->getTypes() as $type) {
                // determine class from selected instance
                $clazz = $type;
                break;
            }
        }
        $service = \taoItems_models_classes_ItemsService::singleton();

        $label = $service->createUniqueLabel($clazz);
        $item = $service->createInstance($clazz, $label);

        if ($item !== null) {
            $service->setItemModel($item, new \core_kernel_classes_Resource(ItemModel::MODEL_URI));
            $this->getEventManager()->trigger(new ItemCreatedEvent($item->getUri()));
            $response = [
                'success' => true,
                'message' => __('Successfully created item "%s"', $item->getLabel()),
                'label'   => $item->getLabel(),
                'uri'     => $item->getUri()
            ];
        } else {
            $response = false;
        }
        $this->returnJson($response);
    }

    public function index()
    {

        if (!$this->hasRequestParameter('instance')) {
            throw new common_exception_Error('The item creator needs to be opened with an item');
        }
        $item = new core_kernel_classes_Resource(tao_helpers_Uri::decode($this->getRequestParameter('instance')));

        $config = $this->getCreatorConfig($item);

        $clientConfigs = ($this->getPsrContainer()->get(WProofreaderClientConfigHandler::class))(
            $this->getPsrContainer()->get(ClientLibConfigRegistry::class)->getMap()
        );
        if (isset($clientConfigs['tao/ckeditor/wproofreaderBootstrap']['spellCheckConfig'])) {
            $config->setProperty(
                'spellCheckConfig',
                $clientConfigs['tao/ckeditor/wproofreaderBootstrap']['spellCheckConfig']
            );
        }

        $this->setData('config', $config->toArray());
        $this->setView('QtiCreator/index.tpl');

        $this->getEventManager()->trigger(new ItemCreatorLoad());
    }

    public function getMediaSources()
    {
        $exclude = '';
        if ($this->hasRequestParameter('exclude')) {
            $exclude = $this->getRequestParameter('exclude');
        }
        // get the config media Sources
        $sources = array_keys(MediaService::singleton()->getBrowsableSources());
        $mediaSources = [];
        if ($exclude !== 'local') {
            $mediaSources[] = ['root' => 'local', 'path' => '/'];
        }
        foreach ($sources as $source) {
            if ($source !== $exclude) {
                $mediaSources[] = ['root' => $source, 'path' => 'taomedia://' . $source . '/'];
            }
        }

        $this->returnJson($mediaSources);
    }

    public function getAssetDisplayNames(): void
    {
        $displayNames = [];

        $mediaBrowser = $this->getMediaBrowser();

        if ($mediaBrowser === null) {
            $this->returnJson($displayNames);
            return;
        }

        $uris = $this->getRequestParameter('uris');
        if (is_string($uris)) {
            $uris = [$uris];
        }
        if (!is_array($uris)) {
            $uris = [];
        }

        try {
            foreach ($uris as $uri) {
                if (!is_string($uri) || $uri === '') {
                    continue;
                }

                try {
                    $fileInfo = $mediaBrowser->getFileInfo($uri);

                    if (!isset($fileInfo['name']) || $fileInfo['name'] === '') {
                        continue;
                    }

                    $identifier = strpos($uri, self::MEDIA_BROWSER_SCHEME) === 0
                        ? substr($uri, strlen(self::MEDIA_BROWSER_SCHEME))
                        : $uri;

                    $displayNames[$uri] = $this->getStylesheetDisplayName(
                        new core_kernel_classes_Resource(tao_helpers_Uri::decode($identifier))
                    );
                } catch (\Throwable $e) {
                    continue;
                }
            }
        } catch (\Throwable $e) {
            $displayNames = [];
        }

        $this->returnJson($displayNames);
    }

    public function getItemData()
    {
        $returnValue = [
            'itemData' => null,
            'stylesheetLabels' => []
        ];

        if ($this->hasRequestParameter('uri')) {
            $lang = taoItems_models_classes_ItemsService::singleton()->getSessionLg();
            $itemUri = tao_helpers_Uri::decode($this->getRequestParameter('uri'));
            $itemResource = new core_kernel_classes_Resource($itemUri);
            $language = $itemResource->getOnePropertyValue($this->getProperty(TaoOntology::PROPERTY_LANGUAGE));

            // do not resolve xinclude here, leave it to the client side
            $item = Service::singleton()->getDataItemByRdfItem($itemResource, $lang, false);

            $returnValue['itemData'] = $item
                ? $item->toArray()
                : ['identifier' => $this->getItemIdentifier($itemResource)];
            $returnValue['language'] = $language instanceof core_kernel_classes_Resource
                ? tao_models_classes_LanguageService::singleton()->getCode($language)
                : null;

            $availableLangs = \tao_helpers_I18n::getAvailableLangsByUsage(
                new core_kernel_classes_Resource(TaoOntology::PROPERTY_STANCE_LANGUAGE_USAGE_DATA)
            );
            $returnValue['languagesList'] = $availableLangs;

            $mediaBrowser = $this->getMediaBrowser();

            if ($item && $mediaBrowser !== null) {
                try {
                    foreach ($item->getStylesheets() as $stylesheet) {
                        $href = (string) $stylesheet->getAttributeValue('href');

                        if (strpos($href, self::MEDIA_BROWSER_SCHEME) !== 0) {
                            continue;
                        }

                        try {
                            $uri = tao_helpers_Uri::decode(
                                substr($href, strlen(self::MEDIA_BROWSER_SCHEME))
                            );
                            $fileInfo = $mediaBrowser->getFileInfo($uri);

                            if (isset($fileInfo['name']) && $fileInfo['name'] !== '') {
                                $returnValue['stylesheetLabels'][$href] = $this->getStylesheetDisplayName(
                                    new core_kernel_classes_Resource($uri)
                                );
                            }
                        } catch (\Throwable $e) {
                            continue;
                        }
                    }
                } catch (\Throwable $e) {
                    $returnValue['stylesheetLabels'] = [];
                }
            }
        }

        $this->returnJson($returnValue);
    }

    public function saveItem()
    {
        $returnValue = ['success' => false];
        $request = $this->getPsrRequest();
        $queryParams = $request->getQueryParams();
        if (isset($queryParams['uri'])) {
            $xml = $request->getBody()->getContents();
            $rdfItem = $this->getResource(urldecode($queryParams['uri']));
            /** @var Service $itemService */
            $itemService = $this->getServiceLocator()->get(Service::class);

            if ($itemService->hasItemModel($rdfItem, [ItemModel::MODEL_URI])) {
                try {
                    $this->validateXmlInput($xml);
                    Authoring::checkEmptyMedia($xml);

                    $item = $this->getXmlToItemParser()->parseAndSanitize($xml);
                    $this->getItemIdentifierValidator()->validate($item);
                    $this->assertStyleSheetsAreCss($item, $rdfItem);

                    $returnValue['success'] = $itemService->saveDataItemToRdfItem($item, $rdfItem);

                    if ($returnValue['success']) {
                        $language = tao_models_classes_LanguageService::singleton()->getLanguageByCode(
                            $item->getAttributeValue('xml:lang')
                        );

                        if ($language instanceof core_kernel_classes_Resource) {
                            $rdfItem->setPropertyValue($this->getProperty(TaoOntology::PROPERTY_LANGUAGE), $language);
                        }
                    }

                    $this->getEventManager()->trigger(new ResourceUpdated($rdfItem));
                    $this->getUpdatedItemEventDispatcher()->dispatch($item, $rdfItem, $returnValue['success'] === true);
                } catch (QtiModelException $e) {
                    $this->logError($e->getMessage());
                    $returnValue = [
                        'success' => false,
                        'type' => 'Error',
                        'message' => $e->getUserMessage()
                    ];
                } catch (StylesheetNotCssException $e) {
                    $this->logError($e->getMessage());
                    $returnValue = [
                        'success' => false,
                        'type' => 'Error',
                        'message' => $e->getUserMessage()
                    ];
                } catch (common_exception_Error $e) {
                    $this->logError(sprintf('Item XML is not valid: %s', $e->getMessage()));
                    $returnValue = [
                        'success' => false,
                        'type' => 'Error',
                        'message' => 'Item XML is not valid'
                    ];
                }
            }
        }

        $this->returnJson($returnValue);
    }

    private function assertStyleSheetsAreCss(Item $item, core_kernel_classes_Resource $rdfItem): void
    {
        $lang = $item->getAttributeValue('xml:lang');

        foreach ($item->getStylesheets() as $stylesheet) {
            $href = (string) $stylesheet->getAttributeValue('href');

            if ($this->isExternalStyleSheetReference($href)) {
                continue;
            }

            try {
                $resolver = new ItemMediaResolver($rdfItem, $lang);
                $asset = $resolver->resolve($href);
                $source = $asset->getMediaSource();
                $info = $source->getFileInfo($asset->getMediaIdentifier());
            } catch (\Throwable $e) {
                $this->logWarning(
                    sprintf('Unable to resolve stylesheet "%s" while saving item: %s', $href, $e->getMessage())
                );
                continue;
            }

            $mime = isset($info['mime']) ? explode(';', (string) $info['mime'])[0] : '';
            $mime = strtolower(trim($mime));

            if ($mime === 'text/css') {
                continue;
            }

            if ($mime === '' && $this->isCssAssetLink($info, $href)) {
                continue;
            }

            $displayName = basename((string) parse_url($href, PHP_URL_PATH));

            if (!empty($info['name'])) {
                $displayName = $info['name'];
            }

            throw new StylesheetNotCssException($displayName);
        }
    }

    /**
     * Assets stored by older imports may carry no MIME type; the extension is then the only hint.
     */
    private function isCssAssetLink(array $info, string $href): bool
    {
        $link = (string) ($info['link'] ?? $info['filePath'] ?? $href);

        return strtolower(substr($link, -4)) === '.css';
    }

    /**
     * Stylesheets pointing outside the item directory and the media library (https:, data:, //host) cannot be
     * validated locally, they are kept as they are.
     */
    private function isExternalStyleSheetReference(string $href): bool
    {
        if (strpos($href, self::MEDIA_BROWSER_SCHEME) === 0) {
            return false;
        }

        if (strpos($href, '//') === 0) {
            return true;
        }

        return parse_url($href, PHP_URL_SCHEME) !== null;
    }

    public function getFile()
    {

        if (
            $this->hasRequestParameter('uri')
            && $this->hasRequestParameter('lang')
            && $this->hasRequestParameter('relPath')
        ) {
            $uri = urldecode($this->getRequestParameter('uri'));
            $rdfItem = new core_kernel_classes_Resource($uri);

            $lang = urldecode($this->getRequestParameter('lang'));

            $rawParams = $this->getRequest()->getRawParameters();
            $relPath   = ltrim(rawurldecode($rawParams['relPath']), '/');

            $this->renderFile($rdfItem, $relPath, $lang);
        }
    }

    private function renderFile($item, $path, $lang)
    {
        if (tao_helpers_File::securityCheck($path, true)) {
            $resolver = new ItemMediaResolver($item, $lang);
            $asset = $resolver->resolve($path);
            $mediaSource = $asset->getMediaSource();
            $stream = $mediaSource->getFileStream($asset->getMediaIdentifier());
            $info = $mediaSource->getFileInfo($asset->getMediaIdentifier());
            tao_helpers_Http::returnStream($stream, $info['mime']);
        } else {
            throw new common_exception_Error('invalid item preview file path');
        }
    }

    /**
     * Get the configuration of the Item Creator
     * @param core_kernel_classes_Resource $item the selected item
     * @return CreatorConfig the configration
     */
    protected function getCreatorConfig(core_kernel_classes_Resource $item)
    {
        $config = $this->getCreatorConfigFactory()->getCreatorConfig();

        $creatorConfig = $this->getFeatureFlagConfigSwitcher()->getSwitchedExtensionConfig('taoQtiItem', 'qtiCreator');

        if (is_array($creatorConfig)) {
            foreach ($creatorConfig as $prop => $value) {
                $config->setProperty($prop, $value);
            }
        }

        $config->setProperty('uri', $item->getUri());
        $config->setProperty('label', $item->getLabel());

        //set the current data lang in the item content to keep the integrity
        //@todo : allow preview in a language other than the one in the session
        $lang = \common_session_SessionManager::getSession()->getDataLanguage();
        $config->setProperty('lang', $lang);

        // Add support for translation and side-by-side view
        $config->setProperty('translation', $this->getRequestParameter('translation'));
        $config->setProperty('originResourceUri', $this->getRequestParameter('originResourceUri'));

        //base url:
        $url = tao_helpers_Uri::url('getFile', 'QtiCreator', 'taoQtiItem', [
            'uri' => $item->getUri(),
            'lang' => $lang,
            'relPath' => ''
        ]);
        $config->setProperty('baseUrl', $url);

        //map the multi column config to the plugin
        //TODO migrate the config
        if ($config->getProperty('multi-column') == true) {
            $config->addPlugin('blockAdder', 'taoQtiItem/qtiCreator/plugins/content/blockAdder', 'content');
        }

        if (
            $config->getProperty('scrollable-multi-column') === true ||
            $config->getProperty('separator-between-columns') === true
        ) {
            $config->addPlugin('layoutEditor', 'taoQtiItem/qtiCreator/plugins/panel/layoutEditor', 'panel');
        }

        $mediaSourcesUrl = tao_helpers_Uri::url(
            'getMediaSources',
            'QtiCreator',
            'taoQtiItem'
        );

        $config->setProperty('mediaSourcesUrl', $mediaSourcesUrl);
        $config->setProperty('itemCommentsEnabled', $this->hasAccess('taoItems_actions_RestResourceComments', 'index'));
        $config->setProperty(
            'itemCommentsMentionsEnabled',
            $this->getPsrContainer()->get(TaskOrchestratorEmailService::class)->isConfigured()
        );

        //initialize all registered hooks:
        $hookClasses = HookRegistry::getRegistry()->getMap();
        foreach ($hookClasses as $hookClass) {
            $hook = new $hookClass();
            $hook->init($config);
        }

        $config->init();

        return $config;
    }

    private function getStylesheetDisplayName(core_kernel_classes_Resource $resource): string
    {
        $label = (string) $resource->getLabel();
        $rootUri = self::MEDIA_ROOT_CLASS_URI;

        $buildChain = function (core_kernel_classes_Class $class, array $visited) use (&$buildChain, $rootUri) {
            $classUri = $class->getUri();

            if (isset($visited[$classUri])) {
                return null;
            }
            $visited[$classUri] = true;

            if ($classUri === $rootUri) {
                return [(string) $class->getLabel()];
            }

            foreach ($class->getParentClasses(false) as $parent) {
                if (!$parent instanceof core_kernel_classes_Class) {
                    continue;
                }

                $chain = $buildChain($parent, $visited);

                if ($chain !== null) {
                    $chain[] = (string) $class->getLabel();
                    return $chain;
                }
            }

            return null;
        };

        try {
            foreach ($resource->getTypes() as $type) {
                if (!$type instanceof core_kernel_classes_Class) {
                    continue;
                }

                $chain = $buildChain($type, []);

                if ($chain !== null) {
                    $chain[] = $label;
                    return implode('/', $chain);
                }
            }
        } catch (\Throwable $e) {
            // A broken class hierarchy must never prevent the caller from getting a name.
        }

        return $label;
    }

    private function getMediaBrowser(): ?MediaBrowser
    {
        try {
            return MediaService::singleton()->getMediaSource(self::MEDIA_BROWSER_SOURCE_ID);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function getUpdatedItemEventDispatcher(): UpdatedItemEventDispatcher
    {
        return $this->getServiceLocator()->get(UpdatedItemEventDispatcher::class);
    }

    private function getXmlToItemParser(): XmlToItemParser
    {
        return $this->getServiceLocator()->get(XmlToItemParser::class);
    }

    private function getItemIdentifierValidator(): ItemIdentifierValidator
    {
        return $this->getServiceLocator()->getContainer()->get(ItemIdentifierValidator::class);
    }

    private function getFeatureFlagConfigSwitcher(): FeatureFlagConfigSwitcher
    {
        return $this->getServiceLocator()->getContainer()->get(FeatureFlagConfigSwitcher::class);
    }

    /**
     * Check if given string is a valid xml. Throw common_exception_Error if not.
     *
     * @param string $xml
     * @throws common_exception_Error
     */
    private function validateXmlInput(string $xml)
    {
        if (trim($xml) === '') {
            throw new common_exception_Error('Empty string given');
        }
        \tao_helpers_Xml::getSimpleXml($xml);
    }

    private function getItemIdentifier(core_kernel_classes_Resource $item): ?string
    {
        if ($this->getFeatureFlagChecker()->isEnabled('FEATURE_FLAG_UNIQUE_NUMERIC_QTI_IDENTIFIER')) {
            $uniqueId = $item->getOnePropertyValue($this->getProperty(TaoOntology::PROPERTY_UNIQUE_IDENTIFIER));

            if (!empty($uniqueId)) {
                return $uniqueId;
            }
        }

        return $this->getIdentifierGenerator()->generate([IdentifierGeneratorInterface::OPTION_RESOURCE => $item]);
    }

    private function getIdentifierGenerator(): IdentifierGeneratorInterface
    {
        return $this->getServiceLocator()->getContainer()->get(IdentifierGeneratorProxy::class);
    }

    private function getFeatureFlagChecker(): FeatureFlagCheckerInterface
    {
        return $this->getServiceLocator()->getContainer()->get(FeatureFlagChecker::class);
    }

    private function getCreatorConfigFactory(): CreatorConfigFactory
    {
        return $this->getPsrContainer()->get(CreatorConfigFactory::class);
    }
}
