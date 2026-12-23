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
 * Copyright (c) 2016-2025 (original work) Open Assessment Technologies SA;
 */

namespace oat\taoQtiItem\model\qti\asset;

use helpers_File;
use oat\tao\model\import\InvalidSourcePathException;
use oat\taoQtiItem\model\qti\asset\handler\AssetHandler;
use oat\taoQtiItem\model\qti\Resource as QtiResource;

class AssetManager
{
    /** Reference attributes whose value can point to the imported file. */
    private const REFERENCE_ATTRIBUTES = 'href|src|data|poster';

    /** Relative prefixes that may precede the file name inside a reference: "./", "../", "../../" and so on. */
    private const REFERENCE_PATH_PREFIX = '(?:\.{1,2}/)*';

    /**
     * @var array of AssetHandler
     */
    protected $assetHandlers;

    /**
     * Content of the item
     * @var array
     */
    protected $itemContent = '';

    /**
     * Location of extracted zip package
     * @var string
     */
    protected $source;

    /**
     * Load an asset handler associated
     *
     * @param $assetHandler
     * @return $this
     * @throws AssetManagerException
     */
    public function loadAssetHandler($assetHandler)
    {
        if (!$assetHandler instanceof AssetHandler) {
            throw new AssetManagerException(
                'Asset handler "' . get_class($assetHandler) . '" is not supported by AssetManager'
            );
        }
        $this->assetHandlers[] = $assetHandler;
        return $this;
    }

    /**
     * Get item content
     *
     * @return string
     */
    public function getItemContent()
    {
        return $this->itemContent;
    }

    /**
     * Set item content
     *
     * @param $itemContent
     * @return $this
     */
    public function setItemContent($itemContent)
    {
        $this->itemContent = $itemContent;
        return $this;
    }

    /**
     * Get source
     *
     * @return mixed
     * @throws AssetManagerException
     */
    public function getSource()
    {
        if (!$this->source) {
            throw new AssetManagerException(
                'No source folder set to assetManager when loading auxiliary files & dependencies.'
            );
        }
        return $this->source;
    }

    /**
     * Set source
     *
     * @param $source
     * @return $this
     */
    public function setSource($source)
    {
        $this->source = $source;
        return $this;
    }

    /**
     * Import auxiliaryFile e.q. css, js...
     *
     * @param QtiResource $qtiItemResource
     * @return $this
     * @throws AssetManagerException
     * @throws InvalidSourcePathException
     */
    public function importAuxiliaryFiles(QtiResource $qtiItemResource)
    {
        $qtiFile = $this->getSource() . helpers_File::urlToPath($qtiItemResource->getFile());
        foreach ($qtiItemResource->getAuxiliaryFiles() as $auxiliaryFile) {
            $absolutePath = $this->getAbsolutePath($auxiliaryFile);
            $relativePath = $this->getRelativePath($qtiFile, $absolutePath);

            if (!helpers_File::isAbsoluteFileInsideDirectory($absolutePath, $this->getSource())) {
                throw new InvalidSourcePathException(dirname($qtiFile), $auxiliaryFile);
            }

            try {
                $this->importAsset($absolutePath, $relativePath);
            } catch (\common_Exception $e) {
                throw new AssetManagerException(
                    'Error occurs during auxiliary assets handling for item: ' . $qtiItemResource->getIdentifier()
                    . ', assetFile: ' . $relativePath,
                    0,
                    $e
                );
            }
        }
        return $this;
    }

    /**
     * Import dependencies files
     *
     * @param QtiResource $qtiItemResource
     * @param $dependencies
     * @return $this
     * @throws AssetManagerException
     */
    public function importDependencyFiles(QtiResource $qtiItemResource, $dependencies)
    {
        $qtiFile = $this->getSource() . helpers_File::urlToPath($qtiItemResource->getFile());
        foreach ($qtiItemResource->getDependencies() as $dependenciesFile) {
            if (!isset($dependencies[$dependenciesFile])) {
                continue;
            }

            $dependencyResource = $dependencies[$dependenciesFile];
            try {
                $this->importFile($qtiFile, $dependencyResource->getFile());
                foreach ($dependencyResource->getAuxiliaryFiles() as $auxiliaryFile) {
                    /*
                     * Load resources to the items folder
                     * it creates duplications to make items independent (for safe deletion and edition)
                     */
                    $this->importFile($qtiFile, $auxiliaryFile);
                }
            } catch (AssetManagerException $e) {
                throw new AssetManagerException(
                    $e->getMessage() . ', item ' . $qtiItemResource->getIdentifier(),
                    $e->getCode(),
                    $e->getPrevious()
                );
            }
        }
        return $this;
    }

    /**
     * @param $qtiFile
     * @param $file
     * @throws AssetManagerException
     */
    private function importFile($qtiFile, $file)
    {
        $absolutePath = $this->getAbsolutePath($file);
        $relativePath = $this->getRelativePath($qtiFile, $absolutePath);
        try {
            $this->importAsset($absolutePath, $relativePath);
        } catch (\common_Exception $e) {
            throw new AssetManagerException(
                'Error occurs during dependency assets handling: assetFile: ' . $relativePath,
                0,
                $e
            );
        }
    }

    /**
     * We have to copy all the files used by item that stored not in the item folder
     * and used by direct links in the item
     *
     * @param QtiResource $qtiItemResource
     * @param $dependencies
     * @throws AssetManagerException
     * @example see QtiPackageExportTest::testExportQtiPackageWithDependencies
     */
    public function copyDependencyFiles(QtiResource $qtiItemResource, $dependencies)
    {
        $qtiFile = $this->getSource() . helpers_File::urlToPath($qtiItemResource->getFile());
        foreach ($qtiItemResource->getDependencies() as $dependenciesFile) {
            if (!isset($dependencies[$dependenciesFile])) {
                continue;
            }
            /** @var QtiResource $dependencyResource */
            $dependencyResource = $dependencies[$dependenciesFile];

            $this->copyFilesToItemDir(dirname($qtiFile), $dependencyResource);
            /** @var array $dependencies recursive dependencies */
            $secondLevelDependencies = $dependencyResource->getDependencies();
            if ($secondLevelDependencies && count($secondLevelDependencies)) {
                $this->copyDependencyFiles($qtiItemResource, $secondLevelDependencies);
            }
        }
    }

    /**
     * @param string $itemDir
     * @param QtiResource $dependencyResource
     * @throws AssetManagerException
     */
    protected function copyFilesToItemDir($itemDir, QtiResource $dependencyResource)
    {
        // copy auxiliary files to the items folder
        foreach ($dependencyResource->getAuxiliaryFiles() as $auxiliaryFile) {
            $auxiliaryPath = $this->getAbsolutePath($auxiliaryFile);
            $dest = $itemDir . '/' . $auxiliaryFile;

            if (!helpers_File::isPathInsideDirectory($auxiliaryFile, $itemDir)) {
                continue;
            }

            if (!helpers_File::copySafe($auxiliaryPath, $dest)) {
                throw new AssetManagerException('File ' . $auxiliaryPath . ' was not copied to the ' . $itemDir);
            }
        }
    }

    /**
     * Finalize asset handling
     */
    public function finalize()
    {
        foreach ($this->assetHandlers as $handler) {
            $handler->finalize();
        }
    }

    /**
     * Return the location of file as absolute path
     *
     * @param $file
     * @return string
     * @throws AssetManagerException
     */
    protected function getAbsolutePath($file)
    {
        return $this->getSource() . str_replace('/', DIRECTORY_SEPARATOR, $file);
    }

    /**
     * Return the location of file as relative path in package
     *
     * @param $qtiFile
     * @param $absolutePath
     * @return mixed
     */
    protected function getRelativePath($qtiFile, $absolutePath)
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', helpers_File::getRelPath($qtiFile, $absolutePath));
    }

    /**
     * Loop each assetHandlers populated by loadAssetHandler()
     * The first applicable return info about file handling processing
     * and break chain.
     *
     * @param $absolutePath
     * @param $relativePath
     * @throws AssetManagerException
     */
    protected function importAsset($absolutePath, $relativePath)
    {
        /** @var AssetHandler $assetHandler */
        foreach ($this->assetHandlers as $assetHandler) {
            if ($assetHandler->isApplicable($relativePath)) {
                $info = $assetHandler->handle($absolutePath, $relativePath);

                if ($relativePath != ltrim($info['uri'], '/')) {
                    $this->setItemContent(
                        $this->replaceAssetReference($this->getItemContent(), $relativePath, $info['uri'])
                    );
                }

                //Break chain of asset handler, first applicable is taken
                return;
            }
        }
        throw new AssetManagerException(
            'Unable to import auxiliary & dependency files. No asset handler applicable to file : ' . $relativePath
        );
    }

    /**
     * Rewrites the references to one imported file inside the item XML.
     *
     * Only whole references are replaced: the value of a reference attribute (href, src, data, poster) and a CSS
     * url() entry. Text mentioning the file name, an absolute URL pointing elsewhere and other files whose name
     * merely ends with the same string (theme.css.bak, custom-theme.css) are left untouched.
     */
    private function replaceAssetReference(string $itemContent, string $relativePath, string $uri): string
    {
        $target = $this->buildReferenceTargetPattern($relativePath);

        $replaced = preg_replace_callback(
            '~(?<![\w-])(?P<prefix>(?i:' . self::REFERENCE_ATTRIBUTES . ')\s*=\s*)(?P<quote>[\"\'])'
            . self::REFERENCE_PATH_PREFIX . $target . '\k<quote>~',
            static function (array $match) use ($uri): string {
                return $match['prefix'] . $match['quote'] . $uri . $match['quote'];
            },
            $itemContent
        );

        if ($replaced === null) {
            return $itemContent;
        }

        $replaced = preg_replace_callback(
            '~(?P<prefix>(?i:url)\(\s*)'
            . '(?P<quote>&quot;|&#0*34;|&#x0*22;|&#0*39;|&#x0*27;|&apos;|[\\"\']?)'
            . self::REFERENCE_PATH_PREFIX . $target . '\k<quote>(?P<suffix>\s*\))~',
            static function (array $match) use ($uri): string {
                return $match['prefix'] . $match['quote'] . $uri . $match['quote'] . $match['suffix'];
            },
            $replaced
        );

        return $replaced ?? $itemContent;
    }

    /**
     * A path can be written with a literal space or percent-encoded, both spellings have to match.
     */
    private function buildReferenceTargetPattern(string $relativePath): string
    {
        $variants = array_unique([$relativePath, str_replace(' ', '%20', $relativePath)]);

        $quoted = array_map(
            static function (string $path): string {
                return preg_quote($path, '~');
            },
            $variants
        );

        return '(?:' . implode('|', $quoted) . ')';
    }
}
