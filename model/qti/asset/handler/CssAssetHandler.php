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
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA;
 */

namespace oat\taoQtiItem\model\qti\asset\handler;

use Laminas\ServiceManager\ServiceLocatorAwareTrait;
use oat\tao\helpers\FileUploadException;
use oat\tao\model\media\MediaManagement;
use oat\tao\model\media\MediaService;
use oat\taoItems\model\media\MediaLibraryInterface;
use oat\taoQtiItem\model\qti\Item;
use oat\taoQtiItem\model\qti\XInclude;

class CssAssetHandler implements AssetHandler
{
    use ServiceLocatorAwareTrait;

    private const MIME_TYPE = 'text/css';

    /** @see \oat\taoQtiItem\model\Export\AbstractQTIItemExporter::CSS_FILE_NAME */
    private const CUSTOM_STYLESHEET_FILE_NAME = 'tao-user-styles.css';

    /** @var MediaManagement */
    private $mediaSource;

    /** @var Item */
    private $qtiModel;

    private array $targetClassPath;

    public function __construct()
    {
        $sources = MediaService::singleton()->getWritableSources();
        $this->mediaSource = array_shift($sources);
    }

    public function isApplicable($relativePath)
    {
        if (
            !$this->mediaSource
            || !$this->isItemStylesheet($relativePath)
            || !$this->isCss($relativePath)
            || $this->isItemCustomStylesheet($relativePath)
        ) {
            return false;
        }

        return !$this->isPassageStylesheet($relativePath);
    }

    public function handle($absolutePath, $relativePath)
    {
        $fileName = basename($relativePath);
        $content = file_get_contents($absolutePath);

        if ($content === false) {
            throw new FileUploadException('Unable to read CSS asset "' . $absolutePath . '".');
        }

        $mediaLibrary = $this->getMediaLibrary();

        if ($mediaLibrary !== null) {
            $assetUri = $mediaLibrary->findAssetUriByContent($fileName, self::MIME_TYPE, $content);

            if ($assetUri !== null) {
                return ['uri' => $assetUri];
            }
        }

        $fileInfo = $this->mediaSource->add(
            $absolutePath,
            $fileName,
            json_encode($this->getTargetClassPath())
        );

        if ($mediaLibrary !== null) {
            $mediaLibrary->ensureMimeType((string) $fileInfo['uri'], self::MIME_TYPE);
        }

        return ['uri' => $fileInfo['uri']];
    }

    private function getMediaLibrary(): ?MediaLibraryInterface
    {
        $locator = $this->getServiceLocator();

        if ($locator === null) {
            return null;
        }

        $container = method_exists($locator, 'getContainer') ? $locator->getContainer() : $locator;

        if (!$container->has(MediaLibraryInterface::SERVICE_ID)) {
            return null;
        }

        $mediaLibrary = $container->get(MediaLibraryInterface::SERVICE_ID);

        return $mediaLibrary instanceof MediaLibraryInterface ? $mediaLibrary : null;
    }

    public function finalize()
    {
    }

    public function setQtiModel(Item $qtiModel): self
    {
        $this->qtiModel = $qtiModel;

        return $this;
    }

    public function setTargetClassPath(array $targetClassPath): self
    {
        $this->targetClassPath = $targetClassPath;

        return $this;
    }

    public function getTargetClassPath(): array
    {
        return $this->targetClassPath;
    }

    private function getQtiModel(): Item
    {
        if ($this->qtiModel === null) {
            throw new FileUploadException('Unable to found a valid Qti File.');
        }

        return $this->qtiModel;
    }

    private function isItemStylesheet(string $relativePath): bool
    {
        foreach ($this->getQtiModel()->getStylesheets() as $stylesheet) {
            if ((string) $stylesheet->attr('href') === $relativePath) {
                return true;
            }
        }

        return false;
    }

    private function isCss(string $relativePath): bool
    {
        return strtolower(pathinfo($relativePath, PATHINFO_EXTENSION)) === 'css';
    }

    /**
     * The item's own custom CSS is edited in place by the style editor and stays in the item directory.
     */
    private function isItemCustomStylesheet(string $relativePath): bool
    {
        return basename(str_replace('\\', '/', $relativePath)) === self::CUSTOM_STYLESHEET_FILE_NAME;
    }

    private function isPassageStylesheet(string $relativePath): bool
    {
        $relativePath = str_replace('\\', '/', $relativePath);

        foreach ($this->getQtiModel()->getComposingElements(XInclude::class) as $xincludeElement) {
            $href = str_replace('\\', '/', (string) $xincludeElement->attr('href'));

            if ($href === '') {
                continue;
            }

            $directory = dirname($href);
            $prefix = ($directory === '.' || $directory === '')
                ? 'css/'
                : $directory . '/css/';

            if (strpos($relativePath, $prefix) === 0) {
                return true;
            }
        }

        return false;
    }
}
