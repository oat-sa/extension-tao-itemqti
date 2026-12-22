define([
    'jquery',
    'i18n',
    'taoQtiItem/qtiCreator/widgets/interactions/Widget',
    'taoQtiItem/qtiCreator/widgets/states/Deleting',
    'taoQtiItem/qtiCreator/widgets/states/Sleep',
    'css!taoQtiItemCss/read-only-pci.css'
], function ($, __, Widget, Deleting, Sleep) {
    'use strict';

    const ReadOnlyWidget = Widget.clone();

    ReadOnlyWidget.initCreator = function () {
        // The standard undo flow resumes the active state. This widget has a single display state.
        this.registerStates({ sleep: Sleep, active: Sleep, deleting: Deleting });

        this.$container.addClass('widget-read-only-pci');
        this.createToolbar({ title: this.element.typeIdentifier || __('Custom interaction') });
        const $toolbar = this.$container.children('.tlb-wrapper');
        $toolbar.removeAttr('data-edit').prependTo(this.$container).show();
        $toolbar
            .find('[data-role="delete"]')
            .attr({ role: 'button', tabindex: 0, 'aria-label': __('Delete') })
            .on('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    event.stopPropagation();
                    $(event.currentTarget).trigger('click');
                }
            });

        $('<p>', { class: 'read-only-pci-message' })
            .text(__('This custom interaction cannot be edited'))
            .appendTo(this.$original);
    };

    return ReadOnlyWidget;
});
