define([
    'jquery',
    'taoQtiItem/qtiCreator/widgets/static/object/states/Active'
], function ($, ObjectActive) {
    'use strict';

    QUnit.test('The inline object picker accepts PDF, audio and video', function (assert) {
        const resourceManager = $.fn.resourcemgr;
        const $fixture = $('#qunit-fixture');
        const state = new ObjectActive({
            $form: $('<div>').appendTo($fixture),
            $original: $('<div>').appendTo($fixture),
            options: { mediaManager: {} },
            element: {
                attributes: {},
                attr() { return ''; },
                hasClass() { return false; },
                renderer: { resolveUrl() { return ''; } }
            }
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
