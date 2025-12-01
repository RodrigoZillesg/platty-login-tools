<?php
/**
 * Plugin Name: Platty Login Tools
 * Plugin URI: https://mainart.dev/platty-login-tools
 * Description: Advanced tools for customizing and managing the WordPress login page.
 * Version: 1.0.13
 * Author: Mainart Moretto
 * Author URI: https://mainart.dev
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: platty-login-tools
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'PLATTY_LOGIN_TOOLS_VERSION', '1.0.15' );
define( 'PLATTY_LOGIN_TOOLS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'PLATTY_LOGIN_TOOLS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'PLATTY_LOGIN_TOOLS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

class Platty_Login_Tools {

    private static $instance = null;

    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    private function init_hooks() {
        add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
        register_activation_hook( __FILE__, array( $this, 'activate' ) );
        register_deactivation_hook( __FILE__, array( $this, 'deactivate' ) );

        add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
        add_action( 'admin_init', array( $this, 'register_settings' ) );

        // Shortcodes
        add_shortcode( 'platty_password_request', array( $this, 'shortcode_password_request' ) );
        add_shortcode( 'platty_password_reset', array( $this, 'shortcode_password_reset' ) );
        add_shortcode( 'platty_login_error', array( $this, 'shortcode_login_error' ) );

        // AJAX handlers
        add_action( 'wp_ajax_nopriv_platty_request_password', array( $this, 'ajax_request_password' ) );
        add_action( 'wp_ajax_platty_request_password', array( $this, 'ajax_request_password' ) );
        add_action( 'wp_ajax_nopriv_platty_reset_password', array( $this, 'ajax_reset_password' ) );
        add_action( 'wp_ajax_platty_reset_password', array( $this, 'ajax_reset_password' ) );

        // Redirects
        add_action( 'init', array( $this, 'redirect_login_page' ), 1 );
        add_action( 'wp_loaded', array( $this, 'redirect_admin_page' ) );
        
        // Login error redirect
        add_filter( 'wp_login_errors', array( $this, 'redirect_login_errors' ), 10, 2 );
        add_action( 'wp_login_failed', array( $this, 'redirect_login_failed' ) );

        // Frontend assets
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
    }

    public function load_textdomain() {
        load_plugin_textdomain( 'platty-login-tools', false, dirname( PLATTY_LOGIN_TOOLS_PLUGIN_BASENAME ) . '/languages' );
    }

    public function activate() {
        $default_options = array(
            'login_redirect_page'   => '',
            'reset_password_page'   => '',
            'enable_login_redirect' => '1',
        );
        if ( ! get_option( 'platty_login_tools_options' ) ) {
            add_option( 'platty_login_tools_options', $default_options );
        }
        flush_rewrite_rules();
    }

    public function deactivate() {
        flush_rewrite_rules();
    }

    public function add_admin_menu() {
        add_menu_page(
            __( 'Platty Login Tools', 'platty-login-tools' ),
            __( 'Platty Login', 'platty-login-tools' ),
            'manage_options',
            'platty-login-tools',
            array( $this, 'admin_page' ),
            'dashicons-lock',
            80
        );

        add_submenu_page(
            'platty-login-tools',
            __( 'Email Templates', 'platty-login-tools' ),
            __( 'Email Templates', 'platty-login-tools' ),
            'manage_options',
            'platty-login-email-templates',
            array( $this, 'email_templates_page' )
        );
    }

    public function register_settings() {
        register_setting( 'platty_login_tools_settings', 'platty_login_tools_options', array( $this, 'sanitize_options' ) );
        register_setting( 'platty_login_tools_email_settings', 'platty_login_tools_email_templates', array( $this, 'sanitize_email_templates' ) );
    }

    public function sanitize_options( $input ) {
        $sanitized = array();
        $sanitized['login_redirect_page']   = absint( $input['login_redirect_page'] ?? 0 );
        $sanitized['reset_password_page']   = absint( $input['reset_password_page'] ?? 0 );
        $sanitized['enable_login_redirect'] = isset( $input['enable_login_redirect'] ) ? '1' : '0';
        return $sanitized;
    }

    public function sanitize_email_templates( $input ) {
        $sanitized = array();
        $sanitized['reset_subject'] = sanitize_text_field( $input['reset_subject'] ?? '' );
        $sanitized['reset_body']    = wp_kses_post( $input['reset_body'] ?? '' );
        $sanitized['confirmation_subject'] = sanitize_text_field( $input['confirmation_subject'] ?? '' );
        $sanitized['confirmation_body']    = wp_kses_post( $input['confirmation_body'] ?? '' );
        return $sanitized;
    }

    public function get_default_email_templates() {
        return array(
            'reset_subject' => '[{site_name}] Password Reset',
            'reset_body'    => '<p>Hello {user_name},</p>
<p>You requested a password reset for your account.</p>
<p>Click the button below to reset your password:</p>
<p><a href="{reset_link}" style="display:inline-block;padding:12px 24px;background:#000;color:#fff;text-decoration:none;border-radius:8px;">Reset Password</a></p>
<p>Or copy and paste this link in your browser:</p>
<p>{reset_link}</p>
<p>If you did not request this, please ignore this email.</p>
<p>Thanks,<br>{site_name}</p>',
            'confirmation_subject' => '[{site_name}] Password Changed Successfully',
            'confirmation_body'    => '<p>Hello {user_name},</p>
<p>Your password has been changed successfully.</p>
<p>If you did not make this change, please contact us immediately.</p>
<p>Thanks,<br>{site_name}</p>',
        );
    }

    public function email_templates_page() {
        $defaults  = $this->get_default_email_templates();
        $templates = get_option( 'platty_login_tools_email_templates', $defaults );
        $templates = wp_parse_args( $templates, $defaults );
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'Email Templates', 'platty-login-tools' ); ?></h1>
            
            <form method="post" action="options.php">
                <?php settings_fields( 'platty_login_tools_email_settings' ); ?>
                
                <h2><?php esc_html_e( 'Password Reset Email', 'platty-login-tools' ); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="reset_subject"><?php esc_html_e( 'Subject', 'platty-login-tools' ); ?></label></th>
                        <td>
                            <input type="text" id="reset_subject" name="platty_login_tools_email_templates[reset_subject]" value="<?php echo esc_attr( $templates['reset_subject'] ); ?>" class="large-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="reset_body"><?php esc_html_e( 'Body (HTML)', 'platty-login-tools' ); ?></label></th>
                        <td>
                            <?php
                            wp_editor( $templates['reset_body'], 'reset_body', array(
                                'textarea_name' => 'platty_login_tools_email_templates[reset_body]',
                                'textarea_rows' => 15,
                                'media_buttons' => false,
                            ) );
                            ?>
                        </td>
                    </tr>
                </table>

                <hr>

                <h2><?php esc_html_e( 'Password Changed Confirmation Email', 'platty-login-tools' ); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="confirmation_subject"><?php esc_html_e( 'Subject', 'platty-login-tools' ); ?></label></th>
                        <td>
                            <input type="text" id="confirmation_subject" name="platty_login_tools_email_templates[confirmation_subject]" value="<?php echo esc_attr( $templates['confirmation_subject'] ); ?>" class="large-text">
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="confirmation_body"><?php esc_html_e( 'Body (HTML)', 'platty-login-tools' ); ?></label></th>
                        <td>
                            <?php
                            wp_editor( $templates['confirmation_body'], 'confirmation_body', array(
                                'textarea_name' => 'platty_login_tools_email_templates[confirmation_body]',
                                'textarea_rows' => 10,
                                'media_buttons' => false,
                            ) );
                            ?>
                        </td>
                    </tr>
                </table>

                <hr>
                
                <h2><?php esc_html_e( 'Available Shortcodes', 'platty-login-tools' ); ?></h2>
                <table class="widefat fixed" style="max-width:600px;">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Shortcode', 'platty-login-tools' ); ?></th>
                            <th><?php esc_html_e( 'Description', 'platty-login-tools' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><code>{user_name}</code></td>
                            <td><?php esc_html_e( 'User display name', 'platty-login-tools' ); ?></td>
                        </tr>
                        <tr>
                            <td><code>{user_email}</code></td>
                            <td><?php esc_html_e( 'User email address', 'platty-login-tools' ); ?></td>
                        </tr>
                        <tr>
                            <td><code>{user_login}</code></td>
                            <td><?php esc_html_e( 'User login/username', 'platty-login-tools' ); ?></td>
                        </tr>
                        <tr>
                            <td><code>{reset_link}</code></td>
                            <td><?php esc_html_e( 'Password reset link', 'platty-login-tools' ); ?></td>
                        </tr>
                        <tr>
                            <td><code>{site_name}</code></td>
                            <td><?php esc_html_e( 'Website name', 'platty-login-tools' ); ?></td>
                        </tr>
                        <tr>
                            <td><code>{site_url}</code></td>
                            <td><?php esc_html_e( 'Website URL', 'platty-login-tools' ); ?></td>
                        </tr>
                    </tbody>
                </table>
                
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function admin_page() {
        $options = get_option( 'platty_login_tools_options', array() );
        $pages   = get_pages();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
            <form method="post" action="options.php">
                <?php settings_fields( 'platty_login_tools_settings' ); ?>
                <h2><?php esc_html_e( 'Redirect Settings', 'platty-login-tools' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><label for="enable_login_redirect"><?php esc_html_e( 'Enable Redirect', 'platty-login-tools' ); ?></label></th>
                        <td>
                            <label>
                                <input type="checkbox" id="enable_login_redirect" name="platty_login_tools_options[enable_login_redirect]" value="1" <?php checked( $options['enable_login_redirect'] ?? '1', '1' ); ?>>
                                <?php esc_html_e( 'Redirect wp-login.php and wp-admin to custom page', 'platty-login-tools' ); ?>
                            </label>
                            <p class="description"><?php esc_html_e( 'Logged out users will not be able to access the default WordPress login screen.', 'platty-login-tools' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="login_redirect_page"><?php esc_html_e( 'Login/Redirect Page', 'platty-login-tools' ); ?></label></th>
                        <td>
                            <select id="login_redirect_page" name="platty_login_tools_options[login_redirect_page]" class="regular-text">
                                <option value=""><?php esc_html_e( '— Select —', 'platty-login-tools' ); ?></option>
                                <?php foreach ( $pages as $page ) : ?>
                                    <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( $options['login_redirect_page'] ?? '', $page->ID ); ?>><?php echo esc_html( $page->post_title ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e( 'Use [platty_password_request] on this page.', 'platty-login-tools' ); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="reset_password_page"><?php esc_html_e( 'Password Reset Page', 'platty-login-tools' ); ?></label></th>
                        <td>
                            <select id="reset_password_page" name="platty_login_tools_options[reset_password_page]" class="regular-text">
                                <option value=""><?php esc_html_e( '— Select —', 'platty-login-tools' ); ?></option>
                                <?php foreach ( $pages as $page ) : ?>
                                    <option value="<?php echo esc_attr( $page->ID ); ?>" <?php selected( $options['reset_password_page'] ?? '', $page->ID ); ?>><?php echo esc_html( $page->post_title ); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e( 'Use [platty_password_reset] on this page.', 'platty-login-tools' ); ?></p>
                        </td>
                    </tr>
                </table>
                <hr>
                <h2><?php esc_html_e( 'Shortcodes', 'platty-login-tools' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th><?php esc_html_e( 'Request Reset', 'platty-login-tools' ); ?></th>
                        <td><code>[platty_password_request]</code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Reset Password', 'platty-login-tools' ); ?></th>
                        <td><code>[platty_password_reset]</code></td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
        <?php
    }

    public function enqueue_frontend_assets() {
        wp_enqueue_style( 'platty-login-tools-frontend', PLATTY_LOGIN_TOOLS_PLUGIN_URL . 'assets/css/frontend.css', array(), PLATTY_LOGIN_TOOLS_VERSION );
        wp_enqueue_script( 'platty-login-tools-frontend', PLATTY_LOGIN_TOOLS_PLUGIN_URL . 'assets/js/frontend.js', array( 'jquery' ), PLATTY_LOGIN_TOOLS_VERSION, true );
        wp_localize_script( 'platty-login-tools-frontend', 'plattyLoginTools', array(
            'ajaxurl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'platty_login_tools_nonce' ),
            'i18n'    => array(
                'sending'    => __( 'Sending...', 'platty-login-tools' ),
                'processing' => __( 'Processing...', 'platty-login-tools' ),
            ),
        ) );
    }

    public function redirect_login_page() {
        $options = get_option( 'platty_login_tools_options', array() );
        if ( empty( $options['enable_login_redirect'] ) || $options['enable_login_redirect'] !== '1' ) return;
        $redirect_page_id = $options['login_redirect_page'] ?? 0;
        if ( empty( $redirect_page_id ) || is_user_logged_in() ) return;

        $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        if ( strpos( $request_uri, 'wp-login.php' ) !== false ) {
            $action = isset( $_GET['action'] ) ? sanitize_text_field( wp_unslash( $_GET['action'] ) ) : '';
            if ( in_array( $action, array( 'logout', 'postpass', 'confirmaction' ), true ) ) return;
            if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['log'] ) ) return;
            wp_safe_redirect( get_permalink( $redirect_page_id ) );
            exit;
        }
    }

    public function redirect_login_failed( $username ) {
        $options = get_option( 'platty_login_tools_options', array() );
        if ( empty( $options['enable_login_redirect'] ) || $options['enable_login_redirect'] !== '1' ) return;
        $redirect_page_id = $options['login_redirect_page'] ?? 0;
        if ( empty( $redirect_page_id ) ) return;
        
        $redirect_url = add_query_arg( 'login_error', '1', get_permalink( $redirect_page_id ) );
        wp_safe_redirect( $redirect_url );
        exit;
    }

    public function redirect_login_errors( $errors, $redirect_to ) {
        $options = get_option( 'platty_login_tools_options', array() );
        if ( empty( $options['enable_login_redirect'] ) || $options['enable_login_redirect'] !== '1' ) return $errors;
        $redirect_page_id = $options['login_redirect_page'] ?? 0;
        if ( empty( $redirect_page_id ) ) return $errors;
        
        // If there are errors and we're on wp-login.php, redirect
        if ( ! empty( $errors->errors ) && ! is_user_logged_in() ) {
            $redirect_url = add_query_arg( 'login_error', '1', get_permalink( $redirect_page_id ) );
            wp_safe_redirect( $redirect_url );
            exit;
        }
        
        return $errors;
    }

    public function redirect_admin_page() {
        $options = get_option( 'platty_login_tools_options', array() );
        if ( empty( $options['enable_login_redirect'] ) || $options['enable_login_redirect'] !== '1' ) return;
        
        // Permite AJAX
        if ( wp_doing_ajax() ) return;
        
        // Permite administradores
        if ( current_user_can( 'manage_options' ) ) return;
        
        // Bloqueia wp-admin para todos os outros usuários (logados ou não)
        if ( is_admin() ) {
            wp_safe_redirect( home_url() );
            exit;
        }
    }

    public function shortcode_password_request( $atts ) {
        if ( is_user_logged_in() ) {
            return '<p class="platty-message platty-info">' . esc_html__( 'You are already logged in.', 'platty-login-tools' ) . '</p>';
        }
        ob_start();
        ?>
        <div class="platty-password-request-form">
            <form id="platty-request-password-form" method="post">
                <div class="platty-form-group">
                    <label for="platty-email"><?php esc_html_e( 'Your Email', 'platty-login-tools' ); ?></label>
                    <input type="email" id="platty-email" name="email" required placeholder="<?php esc_attr_e( 'Enter your email', 'platty-login-tools' ); ?>">
                </div>
                <div class="platty-form-group">
                    <button type="submit" class="platty-btn platty-btn-primary"><?php esc_html_e( 'Send Reset Link', 'platty-login-tools' ); ?></button>
                </div>
                <div class="platty-message-container"></div>
                <?php wp_nonce_field( 'platty_request_password', 'platty_request_nonce' ); ?>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_login_error( $atts ) {
        $atts = shortcode_atts( array(
            'message' => __( 'Wrong password or username.', 'platty-login-tools' ),
        ), $atts );
        
        if ( isset( $_GET['login_error'] ) && $_GET['login_error'] === '1' ) {
            return '<p class="platty-message platty-error" style="color:#dc3545;background:#fdf2f2;padding:12px;border-radius:8px;margin-bottom:15px;">' . esc_html( $atts['message'] ) . '</p>';
        }
        
        return '';
    }

    public function shortcode_password_reset( $atts ) {
        if ( is_user_logged_in() ) {
            return '<p class="platty-message platty-info">' . esc_html__( 'You are already logged in.', 'platty-login-tools' ) . '</p>';
        }
        $key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
        $login = isset( $_GET['login'] ) ? sanitize_text_field( wp_unslash( $_GET['login'] ) ) : '';
        if ( empty( $key ) || empty( $login ) ) {
            return '<p class="platty-message platty-error">' . esc_html__( 'Invalid or expired link.', 'platty-login-tools' ) . '</p>';
        }
        $user = check_password_reset_key( $key, $login );
        if ( is_wp_error( $user ) ) {
            return '<p class="platty-message platty-error">' . esc_html__( 'Invalid or expired link. Please request a new one.', 'platty-login-tools' ) . '</p>';
        }
        ob_start();
        ?>
        <div class="platty-password-reset-form">
            <form id="platty-reset-password-form" method="post">
                <div class="platty-form-group">
                    <label for="platty-password"><?php esc_html_e( 'New Password', 'platty-login-tools' ); ?></label>
                    <div class="platty-password-wrapper">
                        <input type="password" id="platty-password" name="password" required minlength="8" placeholder="<?php esc_attr_e( 'Enter new password', 'platty-login-tools' ); ?>">
                        <button type="button" class="platty-password-toggle" data-target="platty-password" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'platty-login-tools' ); ?>">
                            <i data-lucide="eye" class="platty-icon-eye"></i>
                            <i data-lucide="eye-off" class="platty-icon-eye-off hidden"></i>
                        </button>
                    </div>
                </div>
                <div class="platty-form-group">
                    <label for="platty-password-confirm"><?php esc_html_e( 'Confirm Password', 'platty-login-tools' ); ?></label>
                    <div class="platty-password-wrapper">
                        <input type="password" id="platty-password-confirm" name="password_confirm" required minlength="8" placeholder="<?php esc_attr_e( 'Confirm new password', 'platty-login-tools' ); ?>">
                        <button type="button" class="platty-password-toggle" data-target="platty-password-confirm" aria-label="<?php esc_attr_e( 'Toggle password visibility', 'platty-login-tools' ); ?>">
                            <i data-lucide="eye" class="platty-icon-eye"></i>
                            <i data-lucide="eye-off" class="platty-icon-eye-off hidden"></i>
                        </button>
                    </div>
                </div>
                <input type="hidden" id="platty-reset-key" name="key" value="<?php echo esc_attr( $key ); ?>">
                <input type="hidden" id="platty-reset-login" name="login" value="<?php echo esc_attr( $login ); ?>">
                <div class="platty-form-group">
                    <button type="submit" class="platty-btn platty-btn-primary"><?php esc_html_e( 'Reset Password', 'platty-login-tools' ); ?></button>
                </div>
                <div class="platty-message-container"></div>
                <?php wp_nonce_field( 'platty_reset_password', 'platty_reset_nonce' ); ?>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    public function ajax_request_password() {
        check_ajax_referer( 'platty_request_password', 'nonce' );
        $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        if ( empty( $email ) || ! is_email( $email ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid email.', 'platty-login-tools' ) ) );
        }
        $user = get_user_by( 'email', $email );
        if ( ! $user ) {
            wp_send_json_success( array( 'message' => __( 'If the email exists, you will receive a link.', 'platty-login-tools' ) ) );
        }
        $key = get_password_reset_key( $user );
        if ( is_wp_error( $key ) ) {
            wp_send_json_error( array( 'message' => __( 'Error generating link.', 'platty-login-tools' ) ) );
        }
        $options = get_option( 'platty_login_tools_options', array() );
        $reset_page_id = $options['reset_password_page'] ?? 0;
        if ( empty( $reset_page_id ) ) {
            wp_send_json_error( array( 'message' => __( 'Reset page not configured.', 'platty-login-tools' ) ) );
        }
        $reset_url = add_query_arg( array( 'key' => $key, 'login' => rawurlencode( $user->user_login ) ), get_permalink( $reset_page_id ) );
        
        // Get email templates
        $defaults  = $this->get_default_email_templates();
        $templates = get_option( 'platty_login_tools_email_templates', $defaults );
        $templates = wp_parse_args( $templates, $defaults );
        
        // Replace shortcodes
        $replacements = array(
            '{user_name}'   => $user->display_name,
            '{user_email}'  => $user->user_email,
            '{user_login}'  => $user->user_login,
            '{reset_link}'  => $reset_url,
            '{site_name}'   => get_bloginfo( 'name' ),
            '{site_url}'    => home_url(),
        );
        
        $subject = str_replace( array_keys( $replacements ), array_values( $replacements ), $templates['reset_subject'] );
        $message = str_replace( array_keys( $replacements ), array_values( $replacements ), $templates['reset_body'] );
        
        // Send HTML email
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        $sent = wp_mail( $email, $subject, $message, $headers );
        
        if ( $sent ) {
            wp_send_json_success( array( 'message' => __( 'Link sent! Check your email.', 'platty-login-tools' ) ) );
        } else {
            wp_send_json_error( array( 'message' => __( 'Error sending email.', 'platty-login-tools' ) ) );
        }
    }

    public function ajax_reset_password() {
        check_ajax_referer( 'platty_reset_password', 'nonce' );
        $password = isset( $_POST['password'] ) ? $_POST['password'] : '';
        $password_confirm = isset( $_POST['password_confirm'] ) ? $_POST['password_confirm'] : '';
        $key   = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
        $login = isset( $_POST['login'] ) ? sanitize_text_field( wp_unslash( $_POST['login'] ) ) : '';
        if ( empty( $password ) || empty( $key ) || empty( $login ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid data.', 'platty-login-tools' ) ) );
        }
        if ( $password !== $password_confirm ) {
            wp_send_json_error( array( 'message' => __( 'Passwords do not match.', 'platty-login-tools' ) ) );
        }
        if ( strlen( $password ) < 8 ) {
            wp_send_json_error( array( 'message' => __( 'Password must be at least 8 characters.', 'platty-login-tools' ) ) );
        }
        $user = check_password_reset_key( $key, $login );
        if ( is_wp_error( $user ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid or expired link.', 'platty-login-tools' ) ) );
        }
        reset_password( $user, $password );
        
        // Send confirmation email
        $this->send_password_changed_email( $user );
        
        wp_set_current_user( $user->ID );
        wp_set_auth_cookie( $user->ID, true );
        wp_send_json_success( array(
            'message'  => __( 'Password changed! Redirecting...', 'platty-login-tools' ),
            'redirect' => home_url(),
        ) );
    }

    public function send_password_changed_email( $user ) {
        $defaults  = $this->get_default_email_templates();
        $templates = get_option( 'platty_login_tools_email_templates', $defaults );
        $templates = wp_parse_args( $templates, $defaults );
        
        $replacements = array(
            '{user_name}'   => $user->display_name,
            '{user_email}'  => $user->user_email,
            '{user_login}'  => $user->user_login,
            '{reset_link}'  => '',
            '{site_name}'   => get_bloginfo( 'name' ),
            '{site_url}'    => home_url(),
        );
        
        $subject = str_replace( array_keys( $replacements ), array_values( $replacements ), $templates['confirmation_subject'] );
        $message = str_replace( array_keys( $replacements ), array_values( $replacements ), $templates['confirmation_body'] );
        
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );
        wp_mail( $user->user_email, $subject, $message, $headers );
    }
}

Platty_Login_Tools::get_instance();
