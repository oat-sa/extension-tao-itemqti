define([
    'taoQtiItem/portableElementRegistry/ciRegistry',
    'taoQtiItem/qtiCreator/renderers/interactions/PortableCustomInteraction',
    'taoQtiItem/qtiCommonRenderer/renderers/interactions/PortableCustomInteraction',
    'taoQtiItem/qtiCreator/widgets/interactions/customInteraction/ReadOnlyWidget',
    'taoQtiItem/qtiXmlRenderer/renderers/interactions/PortableCustomInteraction'
], function (registry, creatorRenderer, runtimeRenderer, readOnlyWidget, xmlRenderer) {
    'use strict';

    const qti = 'http://www.imsglobal.org/xsd/imsqti_v2p2';
    const pci = 'http://www.imsglobal.org/xsd/portableCustomInteraction_v1';

    const legacy = 'http://www.imsglobal.org/xsd/portableCustomInteraction';

    function fixture(namespace = pci) {
        const interactionData = new Map();
        return {
            typeIdentifier: 'runtimeOnly',
            markup: '<p data-compare="x > y &amp; z"><svg xmlns="http://www.w3.org/2000/svg"><title>Graph</title></svg></p>',
            getNamespace: () => ({ uri: namespace }),
            data(key, value) {
                if (arguments.length === 2) {
                    interactionData.set(key, value);
                }
                return interactionData.get(key);
            }
        };
    }

    QUnit.test('a missing creator and a runtime-only entry use a blank, delete-only renderer', assert => {
        const originalGet = registry.getCreator;
        const originalCommonRender = runtimeRenderer.render;
        const originalGetContainer = runtimeRenderer.getContainer;
        const originalBuild = readOnlyWidget.build;
        let fallbackCount = 0;
        try {
            runtimeRenderer.render = () => assert.ok(false, 'Runtime must not be mounted in the editor');
            runtimeRenderer.getContainer = () => 'container';
            readOnlyWidget.build = (interaction, container) => {
                assert.equal(container, 'container');
                assert.ok(interaction.data('readOnlyPci'));
                fallbackCount++;
            };

            for (const registered of [undefined, {}]) {
                registry.getCreator = () => registered;
                const interaction = fixture();
                const data = creatorRenderer.getData(interaction, {
                    markup: '<p>Imported</p>'
                });
                assert.equal(data.markup, '');
                creatorRenderer.render(interaction);
            }
            const interaction = fixture();
            interaction.getNamespace = () => ({ uri: qti });
            creatorRenderer.getData(interaction, { markup: '<p>Not portable</p>' });
            creatorRenderer.render(interaction);
            assert.ok(interaction.data('unsupportedCustomInteraction'));
            assert.notOk(interaction.data('readOnlyPci'));
            assert.equal(fallbackCount, 2);
        } finally {
            registry.getCreator = originalGet;
            runtimeRenderer.render = originalCommonRender;
            runtimeRenderer.getContainer = originalGetContainer;
            readOnlyWidget.build = originalBuild;
        }
    });

    QUnit.test('the read-only display retains the original model for the standard PCI XML renderer', assert => {
        const originalGet = registry.getCreator;
        try {
            for (const namespace of [pci, legacy]) {
                const interaction = fixture(namespace);
                const properties = { label: 'x > y "quoted" & z\n{literal}' };
                const serialize = () =>
                    xmlRenderer.getData(interaction, {
                        typeIdentifier: interaction.typeIdentifier,
                        entryPoint: 'runtime/graph',
                        properties
                    }).portableCustomInteraction;

                const savedWithCreator = serialize();
                registry.getCreator = () => undefined;
                const displayed = creatorRenderer.getData(interaction, { markup: interaction.markup });
                const savedReadOnly = serialize();
                const document = new DOMParser().parseFromString(savedReadOnly, 'application/xml');

                assert.equal(displayed.markup, '', 'only the canvas markup is cleared');
                assert.equal(savedReadOnly, savedWithCreator, 'the standard XML representation is unchanged');
                assert.equal(document.documentElement.namespaceURI, namespace);
                assert.equal(document.querySelector('entry').textContent, properties.label);
                assert.equal(document.querySelector('p').getAttribute('data-compare'), 'x > y & z');
                assert.equal(document.querySelector('svg').namespaceURI, 'http://www.w3.org/2000/svg');
            }
        } finally {
            registry.getCreator = originalGet;
        }
    });
});
