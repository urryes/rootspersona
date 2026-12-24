(function (wp) {
    'use strict';
    wp.apiFetch.use(function (options, next) {
        return next(options).then(function (response) {
            if (response && typeof response.rootspersona_address_notice === 'string') {
                var message = response.rootspersona_address_notice;
                delete response.rootspersona_address_notice;
                wp.data.dispatch('core/notices').createWarningNotice(message, {
                    id: 'rootspersona-address-' + response.id,
                    isDismissible: true
                });
            }
            return response;
        });
    });
}(window.wp));
