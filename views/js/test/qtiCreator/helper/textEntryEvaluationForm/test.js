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
 * Copyright (c) 2026 (original work) Open Assessment Technologies SA ;
 */
define([
    'jquery',
    'taoQtiItem/qtiCreator/helper/textEntryEvaluationForm',
    'taoQtiItem/qtiCreator/helper/textEntryEvaluationHelper',
    'taoQtiItem/qtiCreator/widgets/interactions/helpers/answerState'
], function ($, textEntryEvaluationForm, evaluationHelper, answerStateHelper) {
    'use strict';

    QUnit.module('textEntryEvaluationForm');

    /**
     * @param {Object} [options]
     * @param {string} [options.identifier]
     * @param {string} [options.canonical]
     * @param {string[]} [options.additionalVariants] Chips only (canonical is not rendered in the list)
     * @param {string} [options.draftValue]
     * @returns {jQuery}
     */
    const buildGroupDom = function buildGroupDom(options) {
        const additionalVariants = (options && options.additionalVariants) || [];
        const draftValue = options && options.draftValue;
        const canonical = (options && options.canonical) || '';
        const identifier = (options && options.identifier) || 'GROUP_1';
        const chips = additionalVariants
            .map(
                (value, index) =>
                    `<span class="lexical-field-variant-chip has-remove" data-variant-index="${index}">
                        <span class="variant-text">${value}</span>
                    </span>`
            )
            .join('');
        const draftInput =
            typeof draftValue !== 'undefined'
                ? `<input type="text" class="lexical-field-variant-input" value="${draftValue}" />`
                : '';

        return $(
            `<div class="lexical-field-group" data-group-index="0" data-group-identifier="${identifier}">
                <input type="text" class="lexical-field-canonical" value="${canonical}" />
                <div class="lexical-field-variant-chips">${chips}${draftInput}</div>
            </div>`
        );
    };

    QUnit.test('readVariantsFromGroup collects chips and draft input', assert => {
        const $group = buildGroupDom({
            additionalVariants: ['apple', 'apples'],
            draftValue: 'apfel'
        });

        assert.deepEqual(textEntryEvaluationForm.readVariantsFromGroup($group), ['apple', 'apples', 'apfel']);
    });

    QUnit.test('readVariantsFromGroup skips draft that duplicates an existing chip', assert => {
        const $group = buildGroupDom({
            additionalVariants: ['Apple', 'apples'],
            draftValue: 'apple'
        });

        assert.deepEqual(
            textEntryEvaluationForm.readVariantsFromGroup($group, { caseSensitive: false }),
            ['Apple', 'apples']
        );
        assert.deepEqual(
            textEntryEvaluationForm.readVariantsFromGroup($group, { caseSensitive: true }),
            ['Apple', 'apples', 'apple']
        );
    });

    QUnit.test('readChipVariantsFromGroup ignores draft input', assert => {
        const $group = buildGroupDom({
            additionalVariants: ['apple'],
            draftValue: 'apples'
        });

        assert.deepEqual(textEntryEvaluationForm.readChipVariantsFromGroup($group), ['apple']);
    });

    QUnit.test('getAdditionalVariants hides canonical from the visible variants list', assert => {
        assert.deepEqual(
            textEntryEvaluationForm.getAdditionalVariants('Apple', ['Apple', 'apples', 'apfel'], false),
            ['apples', 'apfel']
        );
        assert.deepEqual(
            textEntryEvaluationForm.getAdditionalVariants('Apple', ['Apple', 'apple', 'apples'], true),
            ['apple', 'apples']
        );
        assert.deepEqual(textEntryEvaluationForm.getAdditionalVariants('', ['a', 'b'], false), ['a', 'b']);
    });

    QUnit.test('mergeCanonicalIntoSynonyms puts canonical first and keeps additional chips', assert => {
        assert.deepEqual(
            textEntryEvaluationForm.mergeCanonicalIntoSynonyms('Apple', ['apples', 'Apple'], {
                caseSensitive: false
            }),
            ['Apple', 'apples']
        );
        assert.deepEqual(
            textEntryEvaluationForm.mergeCanonicalIntoSynonyms('Apple', ['apples', 'apple'], {
                caseSensitive: true
            }),
            ['Apple', 'apples', 'apple']
        );
        assert.deepEqual(textEntryEvaluationForm.mergeCanonicalIntoSynonyms('', ['a', 'b']), ['a', 'b']);
    });

    QUnit.test('readLexicalGroupsFromForm merges canonical into synonyms without showing it as a chip', assert => {
        const $form = $('<div class="text-entry-evaluation-panel"></div>');
        const $groupWithDraft = buildGroupDom({
            identifier: 'GROUP_1',
            canonical: 'Apple',
            additionalVariants: ['apples'],
            draftValue: 'apfel'
        });

        $form.append($groupWithDraft);
        $form.append(
            buildGroupDom({
                identifier: 'LEGACY_CUSTOM',
                canonical: 'Banana',
                additionalVariants: []
            })
        );

        const groups = textEntryEvaluationForm.readLexicalGroupsFromForm($form);

        assert.strictEqual(groups.length, 2);
        assert.strictEqual(groups[0].identifier, 'GROUP_1');
        assert.strictEqual(groups[0].canonical, 'Apple');
        assert.strictEqual(groups[0].draftVariant, true);
        assert.deepEqual(groups[0].synonyms, ['Apple', 'apples', 'apfel']);
        assert.strictEqual(groups[1].identifier, 'LEGACY_CUSTOM');
        assert.strictEqual(groups[1].canonical, 'Banana');
        assert.strictEqual(groups[1].draftVariant, false);
        assert.deepEqual(groups[1].synonyms, ['Banana']);
    });

    QUnit.test('readLexicalGroupsFromForm keeps additional chips when canonical field changes', assert => {
        const $form = $('<div class="text-entry-evaluation-panel"></div>');

        $form.append(
            buildGroupDom({
                identifier: 'GROUP_1',
                canonical: 'Pear',
                additionalVariants: ['apples']
            })
        );

        const groups = textEntryEvaluationForm.readLexicalGroupsFromForm($form);

        assert.strictEqual(groups[0].canonical, 'Pear');
        assert.deepEqual(groups[0].synonyms, ['Pear', 'apples']);
    });

    QUnit.module('textEntryEvaluationForm.setConfig syncOpenTextEntryWidgetStates', {
        afterEach: function () {
            if (this.restoreGetItemTextEntries) {
                evaluationHelper.getItemTextEntries = this.restoreGetItemTextEntries;
            }

            if (this.restorePersistEvaluationConfig) {
                evaluationHelper.persistEvaluationConfig = this.restorePersistEvaluationConfig;
            }

            if (this.restoreInitResponseForm) {
                answerStateHelper.initResponseForm = this.restoreInitResponseForm;
            }

            if (this.restoreForward) {
                answerStateHelper.forward = this.restoreForward;
            }

            if (this.restoreGetEvaluationConfig) {
                evaluationHelper.getEvaluationConfig = this.restoreGetEvaluationConfig;
            }
        }
    });

    /**
     * @param {Object|null} widget
     * @returns {Object}
     */
    const textEntryWithWidget = function textEntryWithWidget(widget) {
        return {
            data: function data(key) {
                if (key === 'widget') {
                    return widget;
                }

                return undefined;
            }
        };
    };

    QUnit.test('setConfig skips widget sync when evaluateAsUmfi is unchanged', function (assert) {
        const answerWidget = {
            getCurrentState: function getCurrentState() {
                return { name: 'answer' };
            }
        };
        const item = {};
        const interaction = {
            getRootElement: function getRootElement() {
                return item;
            }
        };
        const initCalls = [];
        const forwardCalls = [];

        this.restoreGetItemTextEntries = evaluationHelper.getItemTextEntries;
        this.restorePersistEvaluationConfig = evaluationHelper.persistEvaluationConfig;
        this.restoreInitResponseForm = answerStateHelper.initResponseForm;
        this.restoreForward = answerStateHelper.forward;

        evaluationHelper.getItemTextEntries = function getItemTextEntries() {
            return [textEntryWithWidget(answerWidget)];
        };
        evaluationHelper.persistEvaluationConfig = function persistEvaluationConfig() {};

        answerStateHelper.initResponseForm = function initResponseForm(widget) {
            initCalls.push(widget);
        };
        answerStateHelper.forward = function forward(widget) {
            forwardCalls.push(widget);
        };

        textEntryEvaluationForm.setConfig(
            {
                element: interaction,
                _textEntryEvaluationConfig: { evaluateAsUmfi: true }
            },
            {
                evaluateAsUmfi: true,
                lexicalGroups: [{ identifier: 'GROUP_1', canonical: 'a', synonyms: ['a'] }]
            }
        );

        assert.deepEqual(initCalls, [], 'lexical edits do not rebuild open response forms');
        assert.deepEqual(forwardCalls, [], 'lexical edits do not re-run answer forward');
    });

    QUnit.test('setConfig syncs other answer-state widgets when evaluateAsUmfi changes', function (assert) {
        const item = {};
        const interaction = {
            getRootElement: function getRootElement() {
                return item;
            }
        };
        const sourceWidget = {
            element: interaction,
            getCurrentState: function getCurrentState() {
                return { name: 'answer' };
            }
        };
        const otherAnswerWidget = {
            getCurrentState: function getCurrentState() {
                return { name: 'answer' };
            }
        };
        otherAnswerWidget._textEntryEvaluationConfig = { evaluateAsUmfi: false };
        const correctWidget = {
            getCurrentState: function getCurrentState() {
                return { name: 'correct' };
            }
        };
        const noStateWidget = {};
        const initCalls = [];
        const configsAtInit = [];
        const forwardCalls = [];

        this.restoreGetItemTextEntries = evaluationHelper.getItemTextEntries;
        this.restorePersistEvaluationConfig = evaluationHelper.persistEvaluationConfig;
        this.restoreInitResponseForm = answerStateHelper.initResponseForm;
        this.restoreForward = answerStateHelper.forward;

        evaluationHelper.getItemTextEntries = function getItemTextEntries() {
            return [
                textEntryWithWidget(noStateWidget),
                textEntryWithWidget(null),
                textEntryWithWidget(correctWidget),
                textEntryWithWidget(otherAnswerWidget),
                textEntryWithWidget(sourceWidget)
            ];
        };
        evaluationHelper.persistEvaluationConfig = function persistEvaluationConfig() {};

        answerStateHelper.initResponseForm = function initResponseForm(widget) {
            initCalls.push(widget);
            configsAtInit.push(widget._textEntryEvaluationConfig);
        };
        answerStateHelper.forward = function forward(widget) {
            forwardCalls.push(widget);
        };

        sourceWidget._textEntryEvaluationConfig = { evaluateAsUmfi: false };

        textEntryEvaluationForm.setConfig(sourceWidget, {
            evaluateAsUmfi: true,
            lexicalGroups: []
        });

        assert.deepEqual(
            initCalls,
            [otherAnswerWidget],
            'initResponseForm runs for other answer-state widgets only'
        );
        assert.deepEqual(configsAtInit, [undefined], 'clean sibling caches are reloaded from shared item config');
        assert.deepEqual(
            forwardCalls,
            [otherAnswerWidget, sourceWidget],
            'forward runs for synced widgets and the originating answer-state widget'
        );
    });

    QUnit.test('evaluateAsUmfi checkbox change syncs other answer-state widgets', function (assert) {
        const item = {};
        const interaction = {
            getRootElement: function getRootElement() {
                return item;
            }
        };
        const sourceWidget = {
            element: interaction,
            getCurrentState: function getCurrentState() {
                return { name: 'answer' };
            },
            _textEntryEvaluationConfig: {
                evaluateAsUmfi: false,
                allowLexicalFieldsOnScoring: false,
                caseSensitive: false,
                lexicalGroups: []
            }
        };
        const otherAnswerWidget = {
            getCurrentState: function getCurrentState() {
                return { name: 'answer' };
            }
        };
        const initCalls = [];
        const forwardCalls = [];
        const $responseForm = $(
            '<div class="response-form">' +
                '<input type="checkbox" name="evaluateAsUmfi" />' +
                '<input type="checkbox" name="allowLexicalFieldsOnScoring" />' +
                '<div class="text-entry-evaluation-expanded hidden"></div>' +
                '<div class="lexical-field-groups"></div>' +
                '</div>'
        );

        this.restoreGetItemTextEntries = evaluationHelper.getItemTextEntries;
        this.restorePersistEvaluationConfig = evaluationHelper.persistEvaluationConfig;
        this.restoreInitResponseForm = answerStateHelper.initResponseForm;
        this.restoreForward = answerStateHelper.forward;

        evaluationHelper.getItemTextEntries = function getItemTextEntries() {
            return [textEntryWithWidget(otherAnswerWidget), textEntryWithWidget(sourceWidget)];
        };
        evaluationHelper.persistEvaluationConfig = function persistEvaluationConfig() {};

        answerStateHelper.initResponseForm = function initResponseForm(widget) {
            initCalls.push(widget);
        };
        answerStateHelper.forward = function forward(widget) {
            forwardCalls.push(widget);
        };

        textEntryEvaluationForm.bindEvents($responseForm, sourceWidget, { skipInitialRender: true });
        $responseForm.find('input[name="evaluateAsUmfi"]').prop('checked', true).trigger('change');

        assert.deepEqual(initCalls, [otherAnswerWidget]);
        assert.deepEqual(forwardCalls, [otherAnswerWidget, sourceWidget]);
        textEntryEvaluationForm.unbindEvents($responseForm, sourceWidget);
    });

    QUnit.test('syncConfigFromForm ignores stale evaluateAsUmfi checkbox in DOM', function (assert) {
        const item = {};
        const interaction = {
            getRootElement: function getRootElement() {
                return item;
            }
        };
        const sourceWidget = {
            element: interaction,
            getCurrentState: function getCurrentState() {
                return { name: 'answer' };
            },
            _textEntryEvaluationConfig: {
                evaluateAsUmfi: true,
                allowLexicalFieldsOnScoring: false,
                caseSensitive: true,
                lexicalGroups: []
            }
        };
        const otherAnswerWidget = {
            getCurrentState: function getCurrentState() {
                return { name: 'answer' };
            }
        };
        const initCalls = [];
        const forwardCalls = [];
        const persistCalls = [];
        const $responseForm = $(
            '<div class="response-form">' +
                '<div class="text-entry-evaluation-panel">' +
                '<input type="checkbox" name="evaluateAsUmfi" />' +
                '<input type="checkbox" name="allowLexicalFieldsOnScoring" />' +
                '<div class="lexical-field-groups"></div>' +
                '</div>' +
                '</div>'
        );

        this.restoreGetItemTextEntries = evaluationHelper.getItemTextEntries;
        this.restorePersistEvaluationConfig = evaluationHelper.persistEvaluationConfig;
        this.restoreGetEvaluationConfig = evaluationHelper.getEvaluationConfig;
        this.restoreInitResponseForm = answerStateHelper.initResponseForm;
        this.restoreForward = answerStateHelper.forward;

        evaluationHelper.getItemTextEntries = function getItemTextEntries() {
            return [textEntryWithWidget(otherAnswerWidget), textEntryWithWidget(sourceWidget)];
        };
        evaluationHelper.getEvaluationConfig = function getEvaluationConfig() {
            return {
                evaluateAsUmfi: true,
                allowLexicalFieldsOnScoring: false,
                caseSensitive: true,
                lexicalGroups: []
            };
        };
        evaluationHelper.persistEvaluationConfig = function persistEvaluationConfig(element, config) {
            persistCalls.push(config.evaluateAsUmfi);
        };

        answerStateHelper.initResponseForm = function initResponseForm(widget) {
            initCalls.push(widget);
        };
        answerStateHelper.forward = function forward(widget) {
            forwardCalls.push(widget);
        };

        textEntryEvaluationForm.syncConfigFromForm($responseForm, sourceWidget);

        assert.deepEqual(initCalls, [], 'stale unchecked checkbox must not trigger UMFI propagation');
        assert.deepEqual(forwardCalls, []);
        assert.ok(
            persistCalls.length > 0 && persistCalls.every(enabled => enabled === true),
            'persist keeps item-level UMFI from model'
        );
    });

    QUnit.test('flushOpenForms does not let a clean stale form overwrite pending edits', function (assert) {
        const item = {};
        let currentConfig = {
            evaluateAsUmfi: true,
            allowLexicalFieldsOnScoring: false,
            caseSensitive: true,
            lexicalGroups: [{ identifier: 'GROUP_1', canonical: 'old', synonyms: ['old'] }]
        };
        const $changedForm = $('<div class="response-form"><div class="text-entry-evaluation-panel"></div></div>');
        const $staleForm = $('<div class="response-form"><div class="text-entry-evaluation-panel"></div></div>');

        $changedForm.find('.text-entry-evaluation-panel').append(buildGroupDom({ canonical: 'new' }));
        $staleForm.find('.text-entry-evaluation-panel').append(buildGroupDom({ canonical: 'old' }));

        const changedWidget = {
            element: {},
            _textEntryEvaluationFormDirty: true,
            $responseForm: $changedForm
        };
        const staleWidget = {
            element: {},
            _textEntryEvaluationFormDirty: false,
            $responseForm: $staleForm
        };

        this.restoreGetItemTextEntries = evaluationHelper.getItemTextEntries;
        this.restorePersistEvaluationConfig = evaluationHelper.persistEvaluationConfig;
        this.restoreGetEvaluationConfig = evaluationHelper.getEvaluationConfig;

        evaluationHelper.getItemTextEntries = function getItemTextEntries() {
            return [textEntryWithWidget(changedWidget), textEntryWithWidget(staleWidget)];
        };
        evaluationHelper.getEvaluationConfig = function getEvaluationConfig() {
            return Object.assign({}, currentConfig);
        };
        evaluationHelper.persistEvaluationConfig = function persistEvaluationConfig(element, config) {
            currentConfig = Object.assign({}, config);
        };

        textEntryEvaluationForm.flushOpenForms(item);

        assert.strictEqual(currentConfig.lexicalGroups[0].canonical, 'new');
        assert.strictEqual(changedWidget._textEntryEvaluationFormDirty, false);
        assert.strictEqual(staleWidget._textEntryEvaluationFormDirty, false);
    });
});
