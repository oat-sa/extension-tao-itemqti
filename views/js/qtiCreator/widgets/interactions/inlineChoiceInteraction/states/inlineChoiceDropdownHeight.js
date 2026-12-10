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
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA (under the project TAO-PRODUCT);
 */

define([], function () {
    'use strict';

    const HEIGHT_CLASS_PREFIX = 'qti-dropdown-height-';
    const DROPDOWN_HEIGHTS = ['small', 'medium', 'large', 'extra-large'];

    /**
     * @param {string} [className]
     * @returns {string[]}
     */
    function splitClassName(className) {
        return (className || '').trim().split(' ').filter(Boolean);
    }

    /**
     * @param {string} height
     * @returns {string}
     */
    function heightClassToken(height) {
        return HEIGHT_CLASS_PREFIX + height;
    }

    /**
     * @param {string} [className]
     * @returns {string}
     */
    function parseDropdownHeight(className) {
        const tokens = splitClassName(className);
        const found = DROPDOWN_HEIGHTS.find(height => tokens.includes(heightClassToken(height)));
        return found || 'small';
    }

    /**
     * @param {string} [className]
     * @param {string} dropdownHeight
     * @returns {string}
     */
    function mergeDropdownHeightClass(className, dropdownHeight) {
        const classes = splitClassName(className).filter(token => !token.startsWith(HEIGHT_CLASS_PREFIX));

        if (dropdownHeight && dropdownHeight !== 'small' && DROPDOWN_HEIGHTS.includes(dropdownHeight)) {
            classes.push(`${HEIGHT_CLASS_PREFIX}${dropdownHeight}`);
        }

        return classes.join(' ');
    }

    /**
     * @param {object} interaction
     * @param {string} dropdownHeight
     */
    function applyDropdownHeightClass(interaction, dropdownHeight) {
        const className = mergeDropdownHeightClass(interaction.attr('class'), dropdownHeight);
        if (className) {
            interaction.attr('class', className);
        } else {
            interaction.removeAttr('class');
        }
    }

    return {
        HEIGHT_CLASS_PREFIX,
        DROPDOWN_HEIGHTS,
        parseDropdownHeight,
        mergeDropdownHeightClass,
        applyDropdownHeightClass
    };
});