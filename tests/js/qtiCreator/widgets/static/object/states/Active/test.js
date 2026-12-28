define([
    'jquery',
    'taoQtiItem/qtiCreator/model/Object',
    'taoQtiItem/qtiCreator/widgets/static/object/states/Active'
], function ($, QtiObject, ObjectActive) {
    'use strict';

    QUnit.test('The inline object picker accepts PDF, audio and video', function (assert) {
        const resourceManager = $.fn.resourcemgr;
        const $fixture = $('#qunit-fixture');
        const element = new QtiObject('inline_object_picker', {});
        element.renderer = { resolveUrl: value => value };
        const state = new ObjectActive({
            $form: $('<div>').appendTo($fixture),
            $original: $('<div>').appendTo($fixture),
            options: { mediaManager: {} },
            element
        });

        assert.expect(4);
        $.fn.resourcemgr = function (options) {
            const filters = options.params.filters.split(',');
            assert.ok(filters.includes('application/pdf'), 'PDFs can be selected');
            assert.ok(filters.includes('audio/mpeg'), 'Audio can still be selected');
            assert.ok(filters.includes('video/mp4'), 'Video can still be selected');
            assert.notOk(filters.includes('application/msword'), 'Word documents cannot be selected');
            return this;
        };
        try {
            state.initForm();
        } finally {
            $.fn.resourcemgr = resourceManager;
        }
    });
});
