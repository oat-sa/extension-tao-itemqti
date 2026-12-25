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
 * Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.
 *
 * Copyright (c) 2015 (original work) Open Assessment Technologies SA
 *
 */

/**
 * PCI Creator Renderer
 */
define([
    'lodash',
    'taoQtiItem/qtiCommonRenderer/renderers/interactions/PortableCustomInteraction',
    'taoQtiItem/portableElementRegistry/ciRegistry',
    'taoQtiItem/qtiCreator/helper/commonRenderer',
    'taoQtiItem/qtiCreator/widgets/interactions/customInteraction/ReadOnlyWidget'
], function (_, Renderer, ciRegistry, commonRenderer, ReadOnlyWidget) {
    'use strict';

    const creatorRenderer = _.clone(Renderer);
    const portableNamespaces = new Set([
        'http://www.imsglobal.org/xsd/portableCustomInteraction',
        'http://www.imsglobal.org/xsd/portableCustomInteraction_v1'
    ]);

    creatorRenderer.getData = function (interaction, data) {
        const creator = interaction.typeIdentifier && ciRegistry.getCreator(interaction.typeIdentifier)?.module;
        const portable = Boolean(interaction.typeIdentifier) && portableNamespaces.has(interaction.getNamespace().uri);
        interaction.data('readOnlyPci', portable && !creator);
        interaction.data('unsupportedCustomInteraction', !portable && !creator);

        if (!creator) {
            data.markup = '';
            return data;
        }
        return Renderer.getData.call(this, interaction, data);
    };

    creatorRenderer.render = function (interaction, options) {
        if (interaction.data('unsupportedCustomInteraction')) {
            return;
        }
        if (interaction.data('readOnlyPci')) {
            ReadOnlyWidget.build(interaction, Renderer.getContainer(interaction));
            return;
        }

        const creator = ciRegistry.getCreator(interaction.typeIdentifier).module;
        options = options || {};
        options.baseUrl = this.getOption('baseUrl');
        options.mediaManager = this.getOption('mediaManager');
        options.uri = this.getOption('uri');
        options.lang = this.getOption('lang');

        Renderer.render.call(commonRenderer.get(), interaction);
        creator
            .getWidget()
            .build(
                interaction,
                Renderer.getContainer(interaction),
                this.getOption('interactionOptionForm'),
                this.getOption('responseOptionForm'),
                options
            );
    };

    creatorRenderer.destroy = function (interaction) {
        if (!interaction.data('readOnlyPci') && !interaction.data('unsupportedCustomInteraction')) {
            return Renderer.destroy.call(this, interaction);
        }
    };

    return creatorRenderer;
});
