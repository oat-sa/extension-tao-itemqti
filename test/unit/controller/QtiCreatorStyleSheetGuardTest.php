<?php

declare(strict_types=1);

namespace oat\taoQtiItem\test\unit\controller;

use core_kernel_classes_Resource;
use oat\generis\test\ServiceManagerMockTrait;
use oat\oatbox\service\ServiceManager;
use oat\tao\model\media\MediaBrowser;
use oat\tao\model\media\MediaService;
use oat\taoQtiItem\controller\QtiCreator;
use oat\taoQtiItem\model\qti\Item;
use oat\taoQtiItem\model\qti\Stylesheet;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

class QtiCreatorStyleSheetGuardTest extends TestCase
{
    use ServiceManagerMockTrait;

    /** @var ServiceManager */
    private $originalServiceManager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalServiceManager = ServiceManager::getServiceManager();
    }

    protected function tearDown(): void
    {
        ServiceManager::setServiceManager($this->originalServiceManager);

        parent::tearDown();
    }

    /**
     * @dataProvider nonLibraryStylesheetProvider
     */
    public function testExternalStyleSheetsAreNotChecked(string $href): void
    {
        $this->invokeGuard($this->createController(), $href);

        $this->addToAssertionCount(1);
    }

    public function nonLibraryStylesheetProvider(): array
    {
        return [
            'http url' => ['http://example.test/styles/item.css'],
            'https url' => ['https://example.test/styles/item.css'],
            'protocol relative' => ['//cdn.example.test/item.css'],
            'other scheme' => ['data:text/css;base64,Ym9keXt9'],
        ];
    }

    /**
     * @dataProvider styleSheetReferenceProvider
     */
    public function testStyleSheetReferenceClassification(string $href, bool $expectedExternal): void
    {
        $controller = $this->createController();
        $method = new ReflectionMethod(QtiCreator::class, 'isExternalStyleSheetReference');
        $method->setAccessible(true);

        $this->assertSame($expectedExternal, $method->invoke($controller, $href));
    }

    public function styleSheetReferenceProvider(): array
    {
        return [
            'local file' => ['styles/item.css', false],
            'local file with dot prefix' => ['./styles/item.css', false],
            'local absolute path' => ['/styles/item.css', false],
            'media library asset' => ['taomedia://mediamanager/https_2_example_0_org_1_item_0_css', false],
            'http url' => ['http://example.test/styles/item.css', true],
            'https url' => ['https://example.test/styles/item.css', true],
            'protocol relative url' => ['//cdn.example.test/styles/item.css', true],
            'data uri' => ['data:text/css;base64,Ym9keXt9', true],
        ];
    }

    public function testNonCssMediaAssetIsRejected(): void
    {
        $this->registerMediaSource('image/png', 'photo.png');

        $this->expectExceptionMessage('photo.png');

        $this->invokeGuard($this->createController(), 'taomedia://mediamanager/photo.png');
    }

    public function testCssMediaAssetIsAccepted(): void
    {
        $this->registerMediaSource('text/css; charset=UTF-8', 'theme.css');

        $this->invokeGuard($this->createController(), 'taomedia://mediamanager/theme.css');

        $this->addToAssertionCount(1);
    }

    public function testUnresolvableMediaAssetIsIgnored(): void
    {
        $mediaService = $this->createMock(MediaService::class);
        $mediaService->method('getMediaSource')->willThrowException(new RuntimeException('unavailable'));
        ServiceManager::setServiceManager(
            $this->getServiceManagerMock([MediaService::SERVICE_ID => $mediaService])
        );

        $this->invokeGuard($this->createController(), 'taomedia://mediamanager/missing.css');

        $this->addToAssertionCount(1);
    }

    private function createController(): QtiCreator
    {
        $controller = (new ReflectionClass(QtiCreator::class))->newInstanceWithoutConstructor();
        $controller->setLogger(new NullLogger());

        return $controller;
    }

    private function invokeGuard(QtiCreator $controller, string $href): void
    {
        $stylesheet = $this->createMock(Stylesheet::class);
        $stylesheet->method('getAttributeValue')->with('href')->willReturn($href);

        $item = $this->createMock(Item::class);
        $item->method('getAttributeValue')->with('xml:lang')->willReturn('en-US');
        $item->method('getStylesheets')->willReturn([$stylesheet]);

        $method = new ReflectionMethod(QtiCreator::class, 'assertStyleSheetsAreCss');
        $method->setAccessible(true);

        $method->invoke(
            $controller,
            $item,
            $this->createMock(core_kernel_classes_Resource::class)
        );
    }

    private function registerMediaSource(string $mime, string $name): void
    {
        $mediaSource = $this->createMock(MediaBrowser::class);
        $mediaSource->method('getFileInfo')->willReturn(['mime' => $mime, 'name' => $name]);

        $mediaService = $this->createMock(MediaService::class);
        $mediaService->method('getMediaSource')->with('mediamanager')->willReturn($mediaSource);

        ServiceManager::setServiceManager(
            $this->getServiceManagerMock([MediaService::SERVICE_ID => $mediaService])
        );
    }
}
