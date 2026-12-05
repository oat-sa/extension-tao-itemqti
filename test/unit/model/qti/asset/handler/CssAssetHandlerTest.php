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

declare(strict_types=1);

namespace oat\taoQtiItem\test\unit\model\qti\asset\handler;

use oat\oatbox\service\ServiceManager;
use oat\tao\model\media\MediaManagement;
use oat\taoItems\model\media\MediaLibraryInterface;
use oat\taoQtiItem\model\qti\asset\handler\CssAssetHandler;
use oat\taoQtiItem\model\qti\Item;
use oat\taoQtiItem\model\qti\Stylesheet;
use oat\taoQtiItem\model\qti\XInclude;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionProperty;

class CssAssetHandlerTest extends TestCase
{
    /** @var CssAssetHandler */
    private $handler;

    /** @var MediaManagement|MockObject */
    private $mediaSource;

    /** @var string[] */
    private $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->mediaSource = $this->createMock(MediaManagement::class);

        $this->handler = (new ReflectionClass(CssAssetHandler::class))->newInstanceWithoutConstructor();

        $mediaSourceProperty = new ReflectionProperty(CssAssetHandler::class, 'mediaSource');
        $mediaSourceProperty->setAccessible(true);
        $mediaSourceProperty->setValue($this->handler, $this->mediaSource);
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $temporaryFile) {
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }

        parent::tearDown();
    }

    public function testHandleReusesAssetReturnedByMediaLibrary(): void
    {
        $content = '.item { color: red; }';
        $absolutePath = $this->createCssFile($content);
        $assetUri = 'http://example.test/tao.rdf#asset-1';

        $mediaLibrary = $this->createMock(MediaLibraryInterface::class);
        $mediaLibrary
            ->expects($this->once())
            ->method('findAssetUriByContent')
            ->with('theme.css', 'text/css', $content)
            ->willReturn($assetUri);
        $mediaLibrary
            ->expects($this->never())
            ->method('ensureMimeType');

        $this->handler->setServiceLocator($this->createServiceLocator($mediaLibrary));

        $this->mediaSource
            ->expects($this->never())
            ->method('add');

        $result = $this->handler->handle($absolutePath, 'styles/theme.css');

        $this->assertSame(['uri' => $assetUri], $result);
    }

    public function testHandleAddsNewAssetWhenMediaLibraryHasNoMatch(): void
    {
        $content = '.item { color: blue; }';
        $absolutePath = $this->createCssFile($content);
        $targetClassPath = ['class' => 'http://example.test/tao.rdf#class'];
        $newAssetUri = 'http://example.test/tao.rdf#new-asset';

        $this->handler->setTargetClassPath($targetClassPath);

        $mediaLibrary = $this->createMock(MediaLibraryInterface::class);
        $mediaLibrary
            ->expects($this->once())
            ->method('findAssetUriByContent')
            ->with('theme.css', 'text/css', $content)
            ->willReturn(null);
        $mediaLibrary
            ->expects($this->once())
            ->method('ensureMimeType')
            ->with($newAssetUri, 'text/css');

        $this->handler->setServiceLocator($this->createServiceLocator($mediaLibrary));

        $this->mediaSource
            ->expects($this->once())
            ->method('add')
            ->with($absolutePath, 'theme.css', json_encode($targetClassPath))
            ->willReturn(['uri' => $newAssetUri]);

        $result = $this->handler->handle($absolutePath, 'styles/theme.css');

        $this->assertSame(['uri' => $newAssetUri], $result);
    }

    public function testHandleAddsNewAssetWhenMediaLibraryIsNotRegistered(): void
    {
        $content = '.item { color: blue; }';
        $absolutePath = $this->createCssFile($content);
        $targetClassPath = ['class' => 'http://example.test/tao.rdf#class'];
        $newAssetUri = 'http://example.test/tao.rdf#new-asset';

        $this->handler->setTargetClassPath($targetClassPath);

        $this->handler->setServiceLocator($this->createServiceLocator(null));

        $this->mediaSource
            ->expects($this->once())
            ->method('add')
            ->with($absolutePath, 'theme.css', json_encode($targetClassPath))
            ->willReturn(['uri' => $newAssetUri]);

        $result = $this->handler->handle($absolutePath, 'styles/theme.css');

        $this->assertSame(['uri' => $newAssetUri], $result);
    }

    public function testIsApplicableReturnsFalseForNonCssRelativePath(): void
    {
        $this->handler->setQtiModel($this->createQtiModel([], 'styles/theme.png'));

        $this->assertFalse($this->handler->isApplicable('styles/theme.png'));
    }

    public function testItemStyleSheetIsApplicable(): void
    {
        $this->handler->setQtiModel($this->createQtiModel([], 'styles/theme.css'));

        $this->assertTrue($this->handler->isApplicable('styles/theme.css'));
    }

    public function testItemCustomStyleSheetIsNotApplicable(): void
    {
        $this->handler->setQtiModel($this->createQtiModel([], 'style/custom/tao-user-styles.css'));

        $this->assertFalse($this->handler->isApplicable('style/custom/tao-user-styles.css'));
    }

    public function testIsApplicableReturnsFalseForPassageStylesheet(): void
    {
        $relativePath = 'passages/css/theme.css';

        $this->handler->setQtiModel(
            $this->createQtiModel(
                [$this->createXInclude('passages/passage.xml')],
                $relativePath
            )
        );

        $this->assertFalse($this->handler->isApplicable($relativePath));
    }

    private function createServiceLocator(?MediaLibraryInterface $mediaLibrary): ServiceManager
    {
        $container = $this->createMock(ContainerInterface::class);
        $container
            ->method('has')
            ->with(MediaLibraryInterface::SERVICE_ID)
            ->willReturn($mediaLibrary !== null);

        if ($mediaLibrary !== null) {
            $container
                ->method('get')
                ->with(MediaLibraryInterface::SERVICE_ID)
                ->willReturn($mediaLibrary);
        } else {
            $container
                ->expects($this->never())
                ->method('get');
        }

        $serviceManager = $this->createMock(ServiceManager::class);
        $serviceManager
            ->method('getContainer')
            ->willReturn($container);
        $serviceManager
            ->method('has')
            ->willReturn(false);

        return $serviceManager;
    }

    private function createQtiModel(array $xIncludes, string $stylesheetHref): Item
    {
        $stylesheet = $this->createMock(Stylesheet::class);
        $stylesheet
            ->method('attr')
            ->with('href')
            ->willReturn($stylesheetHref);

        $qtiModel = $this->createMock(Item::class);
        $qtiModel->method('getStylesheets')->willReturn([$stylesheet]);
        $qtiModel
            ->method('getComposingElements')
            ->with(XInclude::class)
            ->willReturn($xIncludes);

        return $qtiModel;
    }

    private function createXInclude(string $href): XInclude
    {
        $xInclude = $this->createMock(XInclude::class);
        $xInclude
            ->method('attr')
            ->with('href')
            ->willReturn($href);

        return $xInclude;
    }

    private function createCssFile(string $content): string
    {
        $absolutePath = tempnam(sys_get_temp_dir(), 'tao-css-');

        if ($absolutePath === false) {
            $this->fail('Unable to create a temporary CSS file.');
        }

        file_put_contents($absolutePath, $content);
        $this->temporaryFiles[] = $absolutePath;

        return $absolutePath;
    }
}
