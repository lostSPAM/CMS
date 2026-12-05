<?php
/**
 * Plugin Name: LostSpam
 * Description: Server-side LostSpam checks for WordPress, WooCommerce and popular form plugins.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * Author: LostSpam
 * Text Domain: lostspam
 */

if (!defined('ABSPATH')) {
    exit;
}

define('LOSTSPAM_VERSION', '1.0.0');
define('LOSTSPAM_API_BASE', 'https://lostspam.com/api/v1');

function lostspam_defaults()
{
    return [
        'api_key' => '',
        'access_token' => '',
        'refresh_token' => '',
        'connected' => 0,
        'review_action' => 'subject',
        'block_action' => 'subject',
        'review_prefix' => '[REVIEW]',
        'block_prefix' => '[SPAM]',
        'show_spam_error' => 0,
        'api_failure' => 'allow',
        'spam_message' => 'Your submission could not be accepted.',
        'site_error_message' => 'The form service is temporarily unavailable. Please try again later.',
    ];
}

function lostspam_settings()
{
    return array_merge(lostspam_defaults(), (array)get_option('lostspam_settings', []));
}

function lostspam_device_id()
{
    $id = (string)get_option('lostspam_device_id', '');
    if ($id === '') {
        $id = wp_generate_uuid4();
        update_option('lostspam_device_id', $id, false);
    }
    return $id;
}

function lostspam_http($method, $path, $body = null, $token = '')
{
    $headers = ['Accept' => 'application/json'];
    if ($body !== null) {
        $headers['Content-Type'] = 'application/json';
    }
    if ($token !== '') {
        $headers['Authorization'] = 'Bearer ' . $token;
    }
    $args = [
        'method' => $method,
        'timeout' => 8,
        'redirection' => 0,
        'headers' => $headers,
        'body' => $body === null ? null : wp_json_encode($body),
        'data_format' => 'body',
    ];
    $response = wp_remote_request(LOSTSPAM_API_BASE . $path, $args);
    if (is_wp_error($response)) {
        throw new RuntimeException($response->get_error_message());
    }
    $status = (int)wp_remote_retrieve_response_code($response);
    $data = json_decode((string)wp_remote_retrieve_body($response), true);
    if (!is_array($data)) {
        $data = [];
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException((string)($data['message'] ?? $data['error'] ?? ('HTTP ' . $status)), $status);
    }
    return $data;
}

function lostspam_save_tokens(array $data)
{
    $settings = lostspam_settings();
    $tokens = isset($data['tokens']) && is_array($data['tokens']) ? $data['tokens'] : [];
    $settings['access_token'] = sanitize_text_field((string)($tokens['accessToken'] ?? ''));
    $settings['refresh_token'] = sanitize_text_field((string)($tokens['refreshToken'] ?? ''));
    $settings['connected'] = $settings['access_token'] !== '' ? 1 : 0;
    if ($settings['connected']) {
        $settings['api_key'] = '';
    }
    $settings['_lostspam_internal'] = 1;
    update_option('lostspam_settings', $settings, false);
}

function lostspam_activate($apiKey)
{
    $host = wp_parse_url(home_url('/'), PHP_URL_HOST);
    $data = lostspam_http('POST', '/auth/activate', [
        'activation_key' => trim((string)$apiKey),
        'client_type' => 'wordpress',
        'client_name' => 'WordPress ' . get_bloginfo('version'),
        'device_id' => lostspam_device_id(),
        'domain' => (string)$host,
    ]);
    lostspam_save_tokens($data);
    return $data;
}

function lostspam_refresh()
{
    $settings = lostspam_settings();
    if ($settings['refresh_token'] === '') {
        throw new RuntimeException('LostSpam is not activated.');
    }
    $data = lostspam_http('POST', '/auth/refresh', ['refresh_token' => $settings['refresh_token']]);
    lostspam_save_tokens($data);
    return lostspam_settings()['access_token'];
}

function lostspam_authorized_request($method, $path, $body = null)
{
    $settings = lostspam_settings();
    if ($settings['access_token'] === '') {
        throw new RuntimeException('LostSpam is not activated.');
    }
    try {
        return lostspam_http($method, $path, $body, $settings['access_token']);
    } catch (RuntimeException $error) {
        if ((int)$error->getCode() !== 401) {
            throw $error;
        }
        return lostspam_http($method, $path, $body, lostspam_refresh());
    }
}

function lostspam_clean_fields(array $fields)
{
    $clean = [];
    foreach ($fields as $key => $value) {
        $name = sanitize_key((string)$key);
        if ($name === '' || preg_match('/pass|password|token|nonce|secret|captcha|csrf|credit|card/i', $name)) {
            continue;
        }
        if (is_array($value)) {
            $values = [];
            array_walk_recursive($value, function ($item) use (&$values) {
                if (is_scalar($item) && count($values) < 30) {
                    $values[] = mb_substr(wp_strip_all_tags((string)$item), 0, 4000);
                }
            });
            if ($values) {
                $clean[$name] = $values;
            }
        } elseif (is_scalar($value)) {
            $clean[$name] = mb_substr(wp_strip_all_tags((string)$value), 0, 10000);
        }
    }
    return $clean ?: ['submission' => 'empty'];
}

function lostspam_request_id()
{
    return wp_generate_uuid4();
}

function lostspam_check_form($formId, array $fields, $subject = '', $source = 'wordpress')
{
    $settings = lostspam_settings();
    if (!$settings['connected']) {
        return ['status' => 'allow', 'reason' => 'plugin_not_connected'];
    }
    $fields = lostspam_clean_fields($fields);
    $email = '';
    $name = '';
    $phone = '';
    $message = '';
    foreach ($fields as $key => $value) {
        $flat = is_array($value) ? implode(' ', $value) : (string)$value;
        if ($email === '' && stripos($key, 'mail') !== false && is_email($flat)) {
            $email = $flat;
        }
        if ($name === '' && stripos($key, 'name') !== false) {
            $name = $flat;
        }
        if ($phone === '' && preg_match('/phone|tel/i', $key)) {
            $phone = $flat;
        }
        if ($message === '' && preg_match('/message|comment|description|body/i', $key)) {
            $message = $flat;
        }
    }
    try {
        return lostspam_authorized_request('POST', '/form/check', [
            'request_id' => lostspam_request_id(),
            'domain' => (string)wp_parse_url(home_url('/'), PHP_URL_HOST),
            'form_id' => substr(sanitize_key((string)$formId), 0, 128),
            'fields' => $fields,
            'sender_email' => $email,
            'sender_name' => $name,
            'sender_phone' => $phone,
            'subject' => (string)$subject,
            'message' => $message,
            'source' => substr(sanitize_key((string)$source), 0, 64),
            'page_url' => esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'] ?? '')),
            'ip_address' => sanitize_text_field((string)($_SERVER['REMOTE_ADDR'] ?? '')),
            'user_agent' => sanitize_text_field((string)($_SERVER['HTTP_USER_AGENT'] ?? '')),
            'origin' => sanitize_text_field((string)($_SERVER['HTTP_ORIGIN'] ?? '')),
            'referer' => sanitize_text_field((string)($_SERVER['HTTP_REFERER'] ?? '')),
        ]);
    } catch (Throwable $error) {
        return ['status' => $settings['api_failure'] === 'error' ? 'api_error' : 'allow', 'reason' => 'api_unavailable'];
    }
}

function lostspam_store_decision(array $decision)
{
    $GLOBALS['lostspam_request_decision'] = $decision;
}

function lostspam_decision_effect(array $decision, $subject = '')
{
    $settings = lostspam_settings();
    $status = (string)($decision['status'] ?? 'allow');
    if ($status === 'api_error') {
        return ['delete' => true, 'message' => $settings['site_error_message'], 'subject' => $subject];
    }
    if (!in_array($status, ['review', 'block'], true)) {
        return ['delete' => false, 'message' => '', 'subject' => $subject];
    }
    $action = (string)$settings[$status . '_action'];
    if ($action === 'delete') {
        $message = $settings['show_spam_error'] ? $settings['spam_message'] : __('The form could not be submitted.', 'lostspam');
        return ['delete' => true, 'message' => $message, 'subject' => $subject];
    }
    $prefix = trim((string)$settings[$status . '_prefix']);
    return ['delete' => false, 'message' => '', 'subject' => trim($prefix . ' ' . $subject)];
}

function lostspam_check_and_store($formId, array $fields, $subject = '', $source = 'wordpress')
{
    $decision = lostspam_check_form($formId, $fields, $subject, $source);
    lostspam_store_decision($decision);
    return lostspam_decision_effect($decision, $subject);
}

function lostspam_wp_comment(array $comment)
{
    $effect = lostspam_check_and_store('wordpress_comment', $comment, '', 'wordpress');
    if ($effect['delete']) {
        wp_die(esc_html($effect['message']), '', ['response' => 403]);
    }
    return $comment;
}
add_filter('preprocess_comment', 'lostspam_wp_comment', 1);

function lostspam_wp_registration($errors, $sanitizedUserLogin, $userEmail)
{
    $effect = lostspam_check_and_store('wordpress_registration', ['username' => $sanitizedUserLogin, 'email' => $userEmail] + $_POST, '', 'wordpress');
    if ($effect['delete']) {
        $errors->add('lostspam_rejected', esc_html($effect['message']));
    }
    return $errors;
}
add_filter('registration_errors', 'lostspam_wp_registration', 10, 3);

function lostspam_cf7_validate($result)
{
    $form = class_exists('WPCF7_ContactForm') ? WPCF7_ContactForm::get_current() : null;
    $id = $form ? $form->id() : 'unknown';
    $effect = lostspam_check_and_store('contact_form_7_' . $id, wp_unslash($_POST), '', 'contact-form-7');
    if ($effect['delete']) {
        $result->invalidate(null, $effect['message']);
    }
    return $result;
}
add_filter('wpcf7_validate', 'lostspam_cf7_validate', 5);

function lostspam_cf7_mail(array $components)
{
    $decision = (array)($GLOBALS['lostspam_request_decision'] ?? []);
    $components['subject'] = lostspam_decision_effect($decision, (string)($components['subject'] ?? ''))['subject'];
    return $components;
}
add_filter('wpcf7_mail_components', 'lostspam_cf7_mail', 10);

function lostspam_wpforms_process($fields, $entry, $formData)
{
    $effect = lostspam_check_and_store('wpforms_' . ($formData['id'] ?? 'unknown'), (array)$entry, '', 'wpforms');
    if ($effect['delete'] && function_exists('wpforms')) {
        wpforms()->process->errors[(int)($formData['id'] ?? 0)]['header'] = $effect['message'];
    }
}
add_action('wpforms_process', 'lostspam_wpforms_process', 5, 3);

function lostspam_elementor_validation($record, $ajaxHandler)
{
    $raw = [];
    foreach ((array)$record->get('fields') as $id => $field) {
        $raw[$id] = $field['value'] ?? '';
    }
    $effect = lostspam_check_and_store('elementor_' . sanitize_key((string)$record->get_form_settings('form_name')), $raw, '', 'elementor');
    if ($effect['delete']) {
        $ajaxHandler->add_error_message($effect['message']);
    }
}
add_action('elementor_pro/forms/validation', 'lostspam_elementor_validation', 5, 2);

function lostspam_gravity_validation(array $result)
{
    $form = $result['form'];
    $effect = lostspam_check_and_store('gravity_forms_' . ($form['id'] ?? 'unknown'), wp_unslash($_POST), '', 'gravity-forms');
    if ($effect['delete']) {
        $result['is_valid'] = false;
        foreach ($form['fields'] as &$field) {
            if (!empty($field->isRequired)) {
                $field->failed_validation = true;
                $field->validation_message = $effect['message'];
                break;
            }
        }
        $result['form'] = $form;
    }
    return $result;
}
add_filter('gform_validation', 'lostspam_gravity_validation', 5);

function lostspam_ninja_forms(array $formData)
{
    $effect = lostspam_check_and_store('ninja_forms_' . ($formData['form_id'] ?? 'unknown'), $formData, '', 'ninja-forms');
    if ($effect['delete']) {
        $formData['errors']['form']['lostspam'] = $effect['message'];
    }
    return $formData;
}
add_filter('ninja_forms_submit_data', 'lostspam_ninja_forms', 5);

function lostspam_woocommerce_registration($username, $email, $errors)
{
    $effect = lostspam_check_and_store('woocommerce_registration', ['username' => $username, 'email' => $email] + wp_unslash($_POST), '', 'woocommerce');
    if ($effect['delete']) {
        $errors->add('lostspam_rejected', $effect['message']);
    }
}
add_action('woocommerce_register_post', 'lostspam_woocommerce_registration', 5, 3);

function lostspam_woocommerce_checkout($data, $errors)
{
    $effect = lostspam_check_and_store('woocommerce_checkout', (array)$data, '', 'woocommerce');
    if ($effect['delete']) {
        $errors->add('lostspam_rejected', $effect['message']);
    }
}
add_action('woocommerce_after_checkout_validation', 'lostspam_woocommerce_checkout', 5, 2);

function lostspam_mail_subject(array $args)
{
    $decision = (array)($GLOBALS['lostspam_request_decision'] ?? []);
    if ($decision) {
        $args['subject'] = lostspam_decision_effect($decision, (string)($args['subject'] ?? ''))['subject'];
    }
    return $args;
}
add_filter('wp_mail', 'lostspam_mail_subject', 5);

function lostspam_sanitize_settings($input)
{
    $old = lostspam_settings();
    $out = $old;

    if (!empty($input['_lostspam_internal'])) {
        $out['api_key'] = sanitize_text_field((string)($input['api_key'] ?? ''));
        $out['access_token'] = sanitize_text_field((string)($input['access_token'] ?? ''));
        $out['refresh_token'] = sanitize_text_field((string)($input['refresh_token'] ?? ''));
        $out['connected'] = empty($input['connected']) ? 0 : 1;
    }

    $out['review_action'] = in_array($input['review_action'] ?? '', ['subject', 'delete'], true) ? $input['review_action'] : 'subject';
    $out['block_action'] = in_array($input['block_action'] ?? '', ['subject', 'delete'], true) ? $input['block_action'] : 'subject';
    $out['review_prefix'] = sanitize_text_field($input['review_prefix'] ?? '[REVIEW]');
    $out['block_prefix'] = sanitize_text_field($input['block_prefix'] ?? '[SPAM]');
    $out['show_spam_error'] = empty($input['show_spam_error']) ? 0 : 1;
    $out['api_failure'] = ($input['api_failure'] ?? 'allow') === 'error' ? 'error' : 'allow';
    $out['spam_message'] = sanitize_text_field($input['spam_message'] ?? lostspam_defaults()['spam_message']);
    $out['site_error_message'] = sanitize_text_field($input['site_error_message'] ?? lostspam_defaults()['site_error_message']);
    $apiKey = trim((string)($input['api_key'] ?? ''));
    if ($apiKey !== '') {
        $out['api_key'] = sanitize_text_field($apiKey);
    }
    return $out;
}

function lostspam_admin_init()
{
    register_setting('lostspam', 'lostspam_settings', ['sanitize_callback' => 'lostspam_sanitize_settings']);
}
add_action('admin_init', 'lostspam_admin_init');

function lostspam_admin_menu()
{
    add_options_page('LostSpam', 'LostSpam', 'manage_options', 'lostspam', 'lostspam_settings_page');
}
add_action('admin_menu', 'lostspam_admin_menu');

function lostspam_test_api()
{
    if (!current_user_can('manage_options')) {
        wp_die('Forbidden', 403);
    }
    check_admin_referer('lostspam_test_api');
    $settings = lostspam_settings();
    try {
        if ($settings['api_key'] !== '') {
            lostspam_activate($settings['api_key']);
        }
        lostspam_authorized_request('GET', '/license/status');
        $status = 'connected';
    } catch (Throwable $error) {
        $status = 'failed';
        set_transient('lostspam_admin_error', sanitize_text_field($error->getMessage()), 60);
    }
    wp_safe_redirect(add_query_arg(['page' => 'lostspam', 'lostspam_test' => $status], admin_url('options-general.php')));
    exit;
}
add_action('admin_post_lostspam_test_api', 'lostspam_test_api');

function lostspam_settings_page()
{
    if (!current_user_can('manage_options')) {
        return;
    }
    $s = lostspam_settings();
    $test = sanitize_key($_GET['lostspam_test'] ?? '');
    ?>
    <div class="wrap">
        <h1>LostSpam</h1>
        <?php if ($test === 'connected'): ?><div class="notice notice-success"><p>LostSpam API connection and license are valid.</p></div><?php endif; ?>
        <?php if ($test === 'failed'): ?><div class="notice notice-error"><p><?= esc_html((string)get_transient('lostspam_admin_error')) ?></p></div><?php endif; ?>
        <form method="post" action="options.php">
            <?php settings_fields('lostspam'); ?>
            <table class="form-table" role="presentation">
                <tr><th><label for="lostspam_api_key">API / activation key</label></th><td><input id="lostspam_api_key" class="regular-text" type="password" autocomplete="new-password" name="lostspam_settings[api_key]" value=""><p class="description"><?= $s['connected'] ? 'Connected. Enter a key only to reactivate.' : 'Enter the key from your LostSpam account, save, then test.' ?></p></td></tr>
                <tr><th>REVIEW action</th><td><select name="lostspam_settings[review_action]"><option value="subject" <?= selected($s['review_action'], 'subject', false) ?>>Add to email subject</option><option value="delete" <?= selected($s['review_action'], 'delete', false) ?>>Delete / stop submission</option></select> <input type="text" name="lostspam_settings[review_prefix]" value="<?= esc_attr($s['review_prefix']) ?>"></td></tr>
                <tr><th>BLOCK action</th><td><select name="lostspam_settings[block_action]"><option value="subject" <?= selected($s['block_action'], 'subject', false) ?>>Add to email subject</option><option value="delete" <?= selected($s['block_action'], 'delete', false) ?>>Delete / stop submission</option></select> <input type="text" name="lostspam_settings[block_prefix]" value="<?= esc_attr($s['block_prefix']) ?>"></td></tr>
                <tr><th>Visitor message</th><td><label><input type="checkbox" name="lostspam_settings[show_spam_error]" value="1" <?= checked($s['show_spam_error'], 1, false) ?>> Tell the visitor that LostSpam rejected the submission</label><p class="description">Off by default. When off, adapters use a generic form response.</p></td></tr>
                <tr><th><label for="lostspam_spam_message">Spam message</label></th><td><input id="lostspam_spam_message" class="regular-text" type="text" name="lostspam_settings[spam_message]" value="<?= esc_attr($s['spam_message']) ?>"></td></tr>
                <tr><th>API/server unavailable</th><td><select name="lostspam_settings[api_failure]"><option value="allow" <?= selected($s['api_failure'], 'allow', false) ?>>Continue normal CMS flow</option><option value="error" <?= selected($s['api_failure'], 'error', false) ?>>Show site service error</option></select></td></tr>
                <tr><th><label for="lostspam_site_error">Site error</label></th><td><input id="lostspam_site_error" class="regular-text" type="text" name="lostspam_settings[site_error_message]" value="<?= esc_attr($s['site_error_message']) ?>"></td></tr>
            </table>
            <?php submit_button(); ?>
        </form>
        <form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>">
            <input type="hidden" name="action" value="lostspam_test_api"><?php wp_nonce_field('lostspam_test_api'); ?>
            <?php submit_button('Test API and license', 'secondary', 'submit', false); ?>
        </form>
        <hr>
        <h2>Form integration help</h2>
        <p>Built in: comments and user registration. Supported plugins: Contact Form 7, WPForms, Elementor Pro Forms, Gravity Forms, Ninja Forms and WooCommerce registration/checkout.</p>
        <p>For a custom server-side handler call <code>lostspam_check_form('my_form', $_POST, $subject, 'custom')</code> before saving or sending. Then pass the result to <code>lostspam_decision_effect()</code>. Never expose the API key or tokens in HTML or JavaScript.</p>
        <p>Email subject prefixes are applied through <code>wp_mail</code> during the same request. A Delete action stops the supported form before its normal email/database operation.</p>
    </div>
    <?php
}
