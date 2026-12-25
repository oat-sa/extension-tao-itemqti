define(['lodash'], function(_){
    'use strict';

    return {
        qtiClass : 'img',
        template : function(data) {
            const image = document.implementation.createDocument(null, 'img', null).documentElement;
            _.forEach(data.attributes, function (value, name) {
                image.setAttribute(name, value);
            });
            return new XMLSerializer().serializeToString(image);
        }
    };
});
