/**
 * Platty Login Tools - Frontend JavaScript
 */

(function($) {
    'use strict';

    console.log('Platty Login Tools JS loaded');
    console.log('jQuery version:', $.fn.jquery);
    console.log('plattyLoginTools:', typeof plattyLoginTools !== 'undefined' ? plattyLoginTools : 'NOT DEFINED');

    /**
     * Password Toggle Functionality
     */
    function initPasswordToggles() {
        // Add toggle to Elementor password fields
        addElementorPasswordToggles();

        // Bind click events for all password toggles
        $(document).on('click', '.platty-password-toggle, .platty-password-toggle-elementor', function(e) {
            e.preventDefault();
            togglePasswordVisibility($(this));
        });
    }

    /**
     * Add password toggle buttons to Elementor form password fields
     */
    function addElementorPasswordToggles() {
        // Find all password fields in Elementor forms (both .elementor-field-type-password and input[type="password"])
        // Some Elementor forms use .elementor-field-type-text for password fields
        $('input[type="password"]').each(function() {
            var $input = $(this);

            // Skip if it's a Platty shortcode field (has wrapper with .platty-password-wrapper)
            if ($input.closest('.platty-password-wrapper').length > 0) {
                return;
            }

            // Skip if toggle already exists (check for sibling or parent containing toggle)
            if ($input.siblings('.platty-password-toggle-elementor').length > 0 ||
                $input.parent('.platty-input-wrapper').length > 0) {
                return;
            }

            // Wrap the input in a container for proper positioning
            $input.wrap('<div class="platty-input-wrapper"></div>');
            var $inputWrapper = $input.parent('.platty-input-wrapper');

            // Create toggle button using Lucide icons (same pattern as eau-system)
            var $toggleBtn = $('<button type="button" class="platty-password-toggle-elementor" aria-label="Toggle password visibility">' +
                '<i data-lucide="eye" class="platty-icon-eye"></i>' +
                '<i data-lucide="eye-off" class="platty-icon-eye-off hidden"></i>' +
                '</button>');

            // Store reference to the input
            $toggleBtn.data('target-input', $input);

            // Add padding to input for toggle button space
            $input.css('padding-right', '45px');

            // Add toggle inside the wrapper, after the input
            $inputWrapper.append($toggleBtn);
        });

        // Initialize Lucide icons if available
        if (typeof lucide !== 'undefined' && typeof lucide.createIcons === 'function') {
            lucide.createIcons();
        }
    }

    /**
     * Toggle password visibility
     */
    function togglePasswordVisibility($btn) {
        var $input;

        // Check if it's a Platty shortcode toggle (has data-target attribute)
        if ($btn.data('target')) {
            $input = $('#' + $btn.data('target'));
        } else {
            // It's an Elementor toggle (has data stored)
            $input = $btn.data('target-input');
        }

        if (!$input || $input.length === 0) {
            return;
        }

        var $eyeIcon = $btn.find('.platty-icon-eye');
        var $eyeOffIcon = $btn.find('.platty-icon-eye-off');

        if ($input.attr('type') === 'password') {
            $input.attr('type', 'text');
            $eyeIcon.addClass('hidden');
            $eyeOffIcon.removeClass('hidden');
        } else {
            $input.attr('type', 'password');
            $eyeIcon.removeClass('hidden');
            $eyeOffIcon.addClass('hidden');
        }

        // Re-initialize Lucide icons after toggle
        if (typeof lucide !== 'undefined' && typeof lucide.createIcons === 'function') {
            lucide.createIcons();
        }
    }

    // Initialize on document ready
    $(document).ready(function() {
        initPasswordToggles();
    });

    // Re-initialize after Elementor frontend is loaded (for dynamic content)
    $(window).on('elementor/frontend/init', function() {
        setTimeout(function() {
            addElementorPasswordToggles();
        }, 500);
    });

    // Formulário de solicitação de redefinição de senha
    $(document).on('submit', '#platty-request-password-form', function(e) {
        console.log('Form submit triggered');
        e.preventDefault();

        var $form = $(this);
        var $btn = $form.find('button[type="submit"]');
        var $messageContainer = $form.find('.platty-message-container');
        var originalText = $btn.text();

        // Limpa mensagens anteriores
        $messageContainer.html('');

        // Desabilita o botão
        $btn.prop('disabled', true).html('<span class="platty-spinner"></span>' + plattyLoginTools.i18n.sending);

        $.ajax({
            url: plattyLoginTools.ajaxurl,
            type: 'POST',
            data: {
                action: 'platty_request_password',
                email: $form.find('#platty-email').val(),
                nonce: $form.find('#platty_request_nonce').val()
            },
            success: function(response) {
                if (response.success) {
                    $messageContainer.html('<div class="platty-message platty-success">' + response.data.message + '</div>');
                    $form.find('#platty-email').val('');
                } else {
                    $messageContainer.html('<div class="platty-message platty-error">' + response.data.message + '</div>');
                }
            },
            error: function() {
                $messageContainer.html('<div class="platty-message platty-error">Error processing request. Please try again.</div>');
            },
            complete: function() {
                $btn.prop('disabled', false).text(originalText);
            }
        });
    });

    // Formulário de redefinição de senha
    $(document).on('submit', '#platty-reset-password-form', function(e) {
        e.preventDefault();

        var $form = $(this);
        var $btn = $form.find('button[type="submit"]');
        var $messageContainer = $form.find('.platty-message-container');
        var originalText = $btn.text();

        var password = $form.find('#platty-password').val();
        var passwordConfirm = $form.find('#platty-password-confirm').val();

        // Limpa mensagens anteriores
        $messageContainer.html('');

        // Validação de senhas
        if (password !== passwordConfirm) {
            $messageContainer.html('<div class="platty-message platty-error">Passwords do not match.</div>');
            return;
        }

        if (password.length < 8) {
            $messageContainer.html('<div class="platty-message platty-error">Password must be at least 8 characters.</div>');
            return;
        }

        // Desabilita o botão
        $btn.prop('disabled', true).html('<span class="platty-spinner"></span>' + plattyLoginTools.i18n.processing);

        $.ajax({
            url: plattyLoginTools.ajaxurl,
            type: 'POST',
            data: {
                action: 'platty_reset_password',
                password: password,
                password_confirm: passwordConfirm,
                key: $form.find('#platty-reset-key').val(),
                login: $form.find('#platty-reset-login').val(),
                nonce: $form.find('#platty_reset_nonce').val()
            },
            success: function(response) {
                if (response.success) {
                    $messageContainer.html('<div class="platty-message platty-success">' + response.data.message + '</div>');
                    
                    // Redireciona após sucesso
                    if (response.data.redirect) {
                        setTimeout(function() {
                            window.location.href = response.data.redirect;
                        }, 1500);
                    }
                } else {
                    $messageContainer.html('<div class="platty-message platty-error">' + response.data.message + '</div>');
                    $btn.prop('disabled', false).text(originalText);
                }
            },
            error: function() {
                $messageContainer.html('<div class="platty-message platty-error">Error processing request. Please try again.</div>');
                $btn.prop('disabled', false).text(originalText);
            }
        });
    });

    // Indicador de força da senha
    $(document).on('keyup', '#platty-password', function() {
        var password = $(this).val();
        var $strength = $(this).siblings('.platty-password-strength');

        if ($strength.length === 0) {
            $(this).after('<div class="platty-password-strength"></div>');
            $strength = $(this).siblings('.platty-password-strength');
        }

        if (password.length === 0) {
            $strength.html('').removeClass('weak medium strong');
            return;
        }

        var strength = 0;

        // Comprimento
        if (password.length >= 8) strength++;
        if (password.length >= 12) strength++;

        // Caracteres especiais
        if (/[!@#$%^&*(),.?":{}|<>]/.test(password)) strength++;

        // Números
        if (/\d/.test(password)) strength++;

        // Maiúsculas e minúsculas
        if (/[a-z]/.test(password) && /[A-Z]/.test(password)) strength++;

        $strength.removeClass('weak medium strong');

        if (strength <= 2) {
            $strength.addClass('weak').text('Weak password');
        } else if (strength <= 4) {
            $strength.addClass('medium').text('Medium password');
        } else {
            $strength.addClass('strong').text('Strong password');
        }
    });

})(jQuery);
