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
 * Copyright (c) 2016 (original work) Open Assessment Technologies SA (under the project TAO-PRODUCT);
 *
 */

namespace oat\taoQtiItem\test\unit\model\qti\asset;

use oat\taoQtiItem\model\qti\asset\AssetManager;
use oat\taoQtiItem\model\qti\asset\handler\AssetHandler;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class AssetManagerReferenceTest extends TestCase
{
    private const RELATIVE_PATH = 'css/theme.css';
    private const MEDIA_URI = 'taomedia://mediamanager/https_2_example_0_org_1_theme_0_css';

    public function testRewritesOnlyRealReferences(): void
    {
        $content = <<<'XML'
<assessmentItem>
  <p>Please open the file "css/theme.css" and edit css/theme.css before saving.</p>
  <p>Foreign asset: https://cdn.example.org/css/theme.css</p>
  <p>Backup: css/theme.css.bak</p>
  <stylesheet href="css/theme.css" type="text/css"/>
  <img src='./css/theme.css'/>
  <object data="css/theme.css"></object>
  <div style="background: url(css/theme.css)"></div>
  <img src="images/other.png"/>
</assessmentItem>
XML;

        $expected = <<<'XML'
<assessmentItem>
  <p>Please open the file "css/theme.css" and edit css/theme.css before saving.</p>
  <p>Foreign asset: https://cdn.example.org/css/theme.css</p>
  <p>Backup: css/theme.css.bak</p>
  <stylesheet href="taomedia://mediamanager/https_2_example_0_org_1_theme_0_css" type="text/css"/>
  <img src='taomedia://mediamanager/https_2_example_0_org_1_theme_0_css'/>
  <object data="taomedia://mediamanager/https_2_example_0_org_1_theme_0_css"></object>
  <div style="background: url(taomedia://mediamanager/https_2_example_0_org_1_theme_0_css)"></div>
  <img src="images/other.png"/>
</assessmentItem>
XML;

        $this->assertSame($expected, $this->importAssets($content));
    }

    public function testKeepsContentWhenHandlerReturnsTheSameUri(): void
    {
        $content = '<img src="css/theme.css"/>';

        $this->assertSame($content, $this->importAssets($content, self::RELATIVE_PATH));
    }

    public function testOverlappingStyleSheetNamesAreRewrittenIndependently(): void
    {
        $content = '<link href="style.css"/><link href="custom-style.css"/>';

        $this->assertSame(
            '<link href="' . self::MEDIA_URI . '"/><link href="custom-style.css"/>',
            $this->importAssets($content, self::MEDIA_URI, 'style.css')
        );

        $this->assertSame(
            '<link href="style.css"/><link href="' . self::MEDIA_URI . '"/>',
            $this->importAssets($content, self::MEDIA_URI, 'custom-style.css')
        );
    }

    public function testRewritesUrlReferencesWhateverTheQuoting(): void
    {
        $references = [
            'url("css/theme.css")' => 'url("' . self::MEDIA_URI . '")',
            "url('css/theme.css')" => "url('" . self::MEDIA_URI . "')",
            'url(css/theme.css)' => 'url(' . self::MEDIA_URI . ')',
            'url(&quot;css/theme.css&quot;)' => 'url(&quot;' . self::MEDIA_URI . '&quot;)',
            'url(&#39;css/theme.css&#39;)' => 'url(&#39;' . self::MEDIA_URI . '&#39;)',
        ];

        foreach ($references as $content => $expected) {
            $this->assertSame($expected, $this->importAssets($content));
        }
    }

    private function importAssets(
        string $content,
        string $uri = self::MEDIA_URI,
        string $relativePath = self::RELATIVE_PATH
    ): string {
        $handler = $this->createMock(AssetHandler::class);
        $handler->method('isApplicable')->willReturnCallback(
            static function ($path) use ($relativePath): bool {
                return $path === $relativePath;
            }
        );
        $handler->method('handle')->willReturn(['uri' => $uri]);

        $manager = new AssetManager();
        $manager->loadAssetHandler($handler);
        $manager->setItemContent($content);

        $importAsset = new ReflectionMethod(AssetManager::class, 'importAsset');
        $importAsset->setAccessible(true);
        $importAsset->invoke($manager, '/tmp/theme.css', $relativePath);

        return $manager->getItemContent();
    }
}
