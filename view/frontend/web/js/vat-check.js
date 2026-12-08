/**
 * Adds a "Check" button under every VAT number field of the storefront: checkout
 * addresses, registration, account and address book. The checkout builds its forms
 * after page load, so fields are picked up as they appear.
 *
 * A valid answer fills the company name, and the address fields the customer left empty.
 */
define([
    'jquery',
    'mage/translate',
    'mage/cookies',
    'Magento_Ui/js/lib/view/utils/async'
], function ($, $t) {
    'use strict';

    var FIELDS = 'input[name="vat_id"], input[name="taxvat"]';

    /**
     * Sets a field and tells Knockout about it (checkout fields are bound with "value").
     */
    function fill($field, value, onlyIfEmpty) {
        if (!$field.length || value === null || value === undefined || value === '') {
            return;
        }
        if (onlyIfEmpty && $.trim($field.val()) !== '') {
            return;
        }
        $field.val(value).trigger('change');
    }

    function streetField($form, index) {
        var $named = $form.find('input[name="street[' + index + ']"]');

        return $named.length ? $named : $form.find('input[name="street[]"]').eq(index);
    }

    function autofill($form, company) {
        var $country;

        fill($form.find('input[name="company"]'), company.name, false);

        // Only an empty address is filled: the customer may ship somewhere else. The country
        // goes first, as changing it resets the region field.
        if ($.trim(streetField($form, 0).val() || '') !== '') {
            return;
        }
        $country = $form.find('select[name="country_id"]');
        // Only a country the select offers: another value would empty it.
        if (company.country_id && $country.find('option[value="' + company.country_id + '"]').length) {
            fill($country, company.country_id, false);
        }
        $.each(company.street || [], function (index, line) {
            fill(streetField($form, index), line, true);
        });
        fill($form.find('input[name="postcode"]'), company.postcode, true);
        fill($form.find('input[name="city"]'), company.city, true);
    }

    function render($result, answer) {
        $result
            .attr('class', 'vatlas-vat-check-result vatlas-vat-check-' + answer.status)
            .text(answer.message);

        if (answer.company && answer.company.name) {
            $('<span class="vatlas-vat-check-company"></span>').text(answer.company.name).appendTo($result);
        }
    }

    function attach(input, url) {
        var $input = $(input),
            $form = $input.closest('form').length ? $input.closest('form') : $input.closest('fieldset'),
            $box,
            $button,
            $result;

        if ($input.data('vatlasCheck')) {
            return;
        }
        $input.data('vatlasCheck', true);

        $button = $('<button type="button" class="action secondary vatlas-vat-check-button"></button>')
            .append($('<span></span>').text($t('Check VAT number')));
        $result = $('<span class="vatlas-vat-check-result" role="status" aria-live="polite"></span>');
        $box = $('<div class="vatlas-vat-check"></div>').append($button, $result);
        ($input.parent('.control').length ? $input.parent('.control') : $input).after($box);

        $button.on('click', function () {
            $button.prop('disabled', true);
            $result.attr('class', 'vatlas-vat-check-result').text($t('Checking...'));

            $.ajax({
                url: url,
                type: 'POST',
                dataType: 'json',
                data: {
                    form_key: $.mage.cookies.get('form_key'),
                    vat_number: $input.val(),
                    country_id: $form.find('select[name="country_id"]').val() || ''
                }
            }).done(function (answer) {
                render($result, answer);
                if (answer.company && (answer.status === 'valid' || answer.status === 'unknown')) {
                    autofill($form, answer.company);
                }
            }).fail(function () {
                render($result, {
                    status: 'error',
                    message: $t('The VAT number cannot be checked right now. You can still continue.')
                });
            }).always(function () {
                $button.prop('disabled', false);
            });
        });
    }

    return function (config) {
        $(FIELDS).each(function () {
            attach(this, config.url);
        });
        $.async(FIELDS, function (input) {
            attach(input, config.url);
        });
    };
});
