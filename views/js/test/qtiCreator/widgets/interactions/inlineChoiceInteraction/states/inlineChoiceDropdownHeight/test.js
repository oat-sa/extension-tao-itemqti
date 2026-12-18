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

define([
    'jquery',
    'taoQtiItem/qtiCreator/widgets/interactions/inlineChoiceInteraction/states/inlineChoiceDropdownHeight',
    'taoQtiItem/qtiCreator/widgets/interactions/inlineChoiceInteraction/states/Question',
    'text!taoQtiItem/qtiCreator/tpl/forms/interactions/inlineChoice.tpl'
], function ($, dropdownHeightHelper, QuestionState, inlineChoiceFormTplSource) {
    'use strict';

    const {
        parseDropdownHeight,
        mergeDropdownHeightClass,
        applyDropdownHeightClass
    } = dropdownHeightHelper;

    QUnit.module('inlineChoice dropdown height helper');

    QUnit.test('parseDropdownHeight defaults to small when class is missing or invalid', function (assert) {
        assert.expect(5);

        assert.strictEqual(parseDropdownHeight(), 'small');
        assert.strictEqual(parseDropdownHeight('custom-class'), 'small');
        assert.strictEqual(parseDropdownHeight('qti-dropdown-height-huge'), 'small');
        assert.strictEqual(parseDropdownHeight('custom-qti-dropdown-height-large'), 'small');
        assert.strictEqual(parseDropdownHeight('qti-dropdown-height-large-custom'), 'small');
    });

    QUnit.test('parseDropdownHeight reads supported height classes', function (assert) {
        assert.expect(2);

        assert.strictEqual(parseDropdownHeight('qti-dropdown-height-large custom'), 'large');
        assert.strictEqual(parseDropdownHeight('x qti-dropdown-height-extra-large'), 'extra-large');
    });

    QUnit.test('mergeDropdownHeightClass replaces height tokens and preserves unrelated classes', function (assert) {
        assert.expect(4);

        assert.strictEqual(
            mergeDropdownHeightClass('qti-input-width-4 qti-dropdown-height-large', 'medium'),
            'qti-input-width-4 qti-dropdown-height-medium'
        );
        assert.strictEqual(
            mergeDropdownHeightClass('qti-input-width-4 qti-dropdown-height-large', 'small'),
            'qti-input-width-4'
        );
        assert.strictEqual(mergeDropdownHeightClass('', 'large'), 'qti-dropdown-height-large');
        assert.strictEqual(mergeDropdownHeightClass('custom', 'not-a-height'), 'custom');
    });

    QUnit.test('applyDropdownHeightClass updates the interaction model', function (assert) {
        assert.expect(2);

        const interaction = {
            values: { class: 'qti-input-width-4 qti-dropdown-height-large' },
            attr(name, value) {
                if (typeof value === 'undefined') {
                    return this.values[name];
                }
                this.values[name] = value;
                return this;
            },
            removeAttr(name) {
                delete this.values[name];
                return this;
            }
        };

        applyDropdownHeightClass(interaction, 'small');
        assert.strictEqual(interaction.attr('class'), 'qti-input-width-4');

        applyDropdownHeightClass(interaction, 'extra-large');
        assert.strictEqual(interaction.attr('class'), 'qti-input-width-4 qti-dropdown-height-extra-large');
    });

    QUnit.module('inlineChoice interaction question form');

    function createInteraction(attributes) {
        const attrs = $.extend({}, attributes);

        return {
            attr(name, value) {
                if (arguments.length === 1) {
                    return attrs[name];
                }
                attrs[name] = value;
                return this;
            },
            removeAttr(name) {
                delete attrs[name];
                return this;
            }
        };
    }

    function createWidget(className) {
        const interaction = createInteraction({ class: className });
        const $form = $('<form />');
        const $fixture = $('#qunit-fixture');

        $fixture.append($form);

        return {
            element: interaction,
            $form,
            $container: $('<div />'),
            on() {}
        };
    }

    function initForm(widget) {
        const state = new QuestionState(widget);

        state.initForm();
    }

    QUnit.test('initForm selects parsed height and updates class on change', function (assert) {
        assert.expect(3);

        const widget = createWidget('qti-input-width-4 qti-dropdown-height-large');

        initForm(widget);

        assert.strictEqual(widget.$form.find('select[name="dropdownHeight"]').val(), 'large');

        widget.$form.find('select[name="dropdownHeight"]').val('small').trigger('change');
        assert.strictEqual(widget.element.attr('class'), 'qti-input-width-4');

        widget.$form.find('select[name="dropdownHeight"]').val('extra-large').trigger('change');
        assert.strictEqual(widget.element.attr('class'), 'qti-input-width-4 qti-dropdown-height-extra-large');
    });

    QUnit.test('inline choice height options use translatable labels in the template', function (assert) {
        assert.expect(1);

        assert.ok(
            /\{\{__ label\}\}/.test(inlineChoiceFormTplSource),
            'option label is rendered through the translation helper'
        );
    });
});