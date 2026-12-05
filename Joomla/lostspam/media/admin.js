(function ($) {
    'use strict';
    $(function () {
        $('#lostspam-test-api').on('click', function () {
            var $button = $(this);
            var $result = $('#lostspam-test-result');
            $button.prop('disabled', true);
            $result.text('Testing...');
            $.ajax({
                url: 'index.php?option=com_ajax&plugin=lostspam&group=system&format=json',
                method: 'POST',
                dataType: 'json'
            }).done(function (response) {
                var data = response && response.data ? response.data : [];
                var item = data[0] || {};
                if (!response || response.success !== true || item.success !== true) {
                    $result.text(item.message || item.error || response.message || 'Connection failed. Save the API key first.');
                    return;
                }
                $result.text(item.message || 'Connected.');
            }).fail(function (xhr) {
                $result.text((xhr.responseJSON && xhr.responseJSON.message) || 'Connection failed. Save the API key first.');
            }).always(function () {
                $button.prop('disabled', false);
            });
        });
    });
}(window.jQuery));
