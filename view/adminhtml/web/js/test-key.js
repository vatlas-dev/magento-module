define(['jquery', 'mage/translate'], function ($, $t) {
    'use strict';

    return function (config, button) {
        var $result = $(config.result);

        function show(state, message) {
            $result
                .attr('class', 'vatlas-test-key-result' + (state ? ' vatlas-test-key-' + state : ''))
                .text(message);
        }

        $(button).on('click', function () {
            show('', $t('Checking...'));

            $.ajax({
                url: config.url,
                type: 'POST',
                dataType: 'json',
                data: {
                    form_key: window.FORM_KEY,
                    api_key: $(config.keyField).val(),
                    api_url: $(config.urlField).val()
                }
            }).done(function (response) {
                show(response.success ? 'success' : 'error', response.message);
            }).fail(function () {
                show('error', $t('The test request failed.'));
            });
        });
    };
});
