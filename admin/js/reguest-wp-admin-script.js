(function ($) {
    'use strict';

    $(document).ready(function () {
        $('.prototype-button').on('click', function (e) {
            e.preventDefault();

            var wrapper = $('#reguest_wp_form_mapping');
            var name    = $('#reguest_wp_prototypes').val();
            if (!name) {
                return;
            }

            if ($(this).data('func') === 'add') {
                var exists = wrapper.find('input').filter(function () {
                    return $(this).data('key') === name;
                }).length > 0;

                if (!exists) {
                    var id      = 'reguest_wp_options_form_mapping_' + name;
                    var $row    = $('<div class="mapping-row"></div>');
                    var $label  = $('<label></label>').attr('for', id).text(name);
                    var $input  = $('<input />', {
                                    type:        'text',
                                    id:          id,
                                    name:        'reguest_wp_options[form_mapping][' + name + ']',
                                    value:       '',
                                    placeholder: 'Form field name',
                                    'data-key':  name,
                                    'class':     'regular-text'
                                });
                    var $button = $('<button />', {
                                    type:    'button',
                                    'class': 'button button-secondary remove-mapping-row',
                                    text:    'Entfernen'
                                });
                    wrapper.append($row.append($label, $input, $button));
                }
            }
        });

        $('#reguest_wp_form_mapping').on('click', '.remove-mapping-row', function (e) {
            e.preventDefault();
            $(this).closest('.mapping-row').remove();
        });

        // Webhook token: loaded on demand so it is not part of the page source.
        var $token = $('#reguest-wp-webhook-token');
        var config = window.reguestWp || {};

        function loadToken() {
            if ($token.data('loaded')) {
                return $.Deferred().resolve().promise();
            }
            return $.post(config.ajaxUrl, {
                action:      'reguest_wp_reveal_token',
                _ajax_nonce: config.revealNonce
            }).then(function (response) {
                if (!response || !response.success) {
                    return $.Deferred().reject().promise();
                }
                $token.val(response.data.token).data('loaded', true);
            });
        }

        $('#reguest-wp-reveal-token').on('click', function (e) {
            e.preventDefault();
            var $button = $(this);
            if ($token.attr('type') === 'text') {
                $token.attr('type', 'password');
                $button.text('Anzeigen');
                return;
            }
            loadToken().then(function () {
                $token.attr('type', 'text');
                $button.text('Verbergen');
            }, function () {
                window.alert('Token konnte nicht geladen werden.');
            });
        });

        $('#reguest-wp-copy-token').on('click', function (e) {
            e.preventDefault();
            var $button = $(this);
            loadToken().then(function () {
                return navigator.clipboard.writeText($token.val());
            }).then(function () {
                $button.text('Kopiert');
                window.setTimeout(function () {
                    $button.text('Kopieren');
                }, 2000);
            }, function () {
                window.alert('Token konnte nicht kopiert werden.');
            });
        });
    });

})(jQuery);
