(function ($) {
    'use strict';
    var panel = $('#rp-unicode-update');
    var button = panel.find('button');
    var status = panel.find('[role="status"]');

    function pause(message) {
        status.text(message || status.data('failure'));
        button.prop('disabled', false);
    }

    function step() {
        $.post(window.ajaxurl, {
            action: 'rootspersona_unicode_step',
            _ajax_nonce: panel.data('nonce')
        }, function (response) {
            if (!response || !response.success) {
                pause(response && response.data);
                return;
            }
            status.text(response.data.message);
            if (response.data.done) {
                button.hide();
            } else {
                window.setTimeout(step, 500);
            }
        }, 'json').fail(function () { pause(); });
    }

    button.on('click', function () {
        button.prop('disabled', true);
        step();
    });
}(jQuery));
