<?php

/*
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
 * Copyright (c) 2020 (original work) Open Assessment Technologies SA (under the project TAO-PRODUCT);
 */

declare(strict_types=1);

namespace oat\taoQtiItem\model\qti\event;

use core_kernel_classes_Resource;
use oat\oatbox\event\EventManager;
use oat\oatbox\service\ConfigurableService;
use oat\taoItems\model\event\ItemUpdatedEvent;
use oat\taoQtiItem\model\qti\Img;
use oat\taoQtiItem\model\qti\Item;
use oat\taoQtiItem\model\qti\parser\ElementReferencesExtractor;
use oat\taoQtiItem\model\qti\QtiObject;
use oat\taoQtiItem\model\qti\Stylesheet;
use oat\taoQtiItem\model\qti\XInclude;

class UpdatedItemEventDispatcher extends ConfigurableService
{
    private const INCLUDE_ELEMENT_REFERENCES_KEY = 'includeElementReferences';
    private const OBJECT_ELEMENT_REFERENCES_KEY = 'objectElementReferences';
    private const IMG_ELEMENT_REFERENCES_KEY = 'imgElementReferences';
    private const TEXT_READER_ELEMENT_REFERENCES_KEY = 'textReaderElementReferences';
    private const STYLESHEET_ELEMENT_REFERENCES_KEY = 'stylesheetElementReferences';

    public function dispatch(Item $qtiItem, core_kernel_classes_Resource $rdfItem, bool $persistedEdit = false): void
    {
        $extractor = $this->getElementReferencesExtractor();

        $data = [
            self::INCLUDE_ELEMENT_REFERENCES_KEY => $extractor->extract($qtiItem, XInclude::class, 'href'),
            self::OBJECT_ELEMENT_REFERENCES_KEY => $extractor->extract($qtiItem, QtiObject::class, 'data'),
            self::IMG_ELEMENT_REFERENCES_KEY => $extractor->extract($qtiItem, Img::class, 'src'),
            self::TEXT_READER_ELEMENT_REFERENCES_KEY => $extractor->extractTextReaderReferences($qtiItem),
            self::STYLESHEET_ELEMENT_REFERENCES_KEY => $extractor->extract($qtiItem, Stylesheet::class, 'href'),
        ];

        $this->getEventManager()
            ->trigger(new ItemUpdatedEvent($rdfItem->getUri(), $data, $persistedEdit));
    }

    private function getEventManager(): EventManager
    {
        return $this->getServiceLocator()->get(EventManager::SERVICE_ID);
    }

    private function getElementReferencesExtractor(): ElementReferencesExtractor
    {
        return $this->getServiceLocator()->get(ElementReferencesExtractor::class);
    }
}
