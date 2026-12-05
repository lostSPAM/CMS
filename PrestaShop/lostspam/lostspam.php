<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class LostSpam extends Module
{
    private const API_BASE = 'https://lostspam.com/api/v1';

    public function __construct()
    {
        $this->name = 'lostspam';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'LostSpam';
        $this->need_instance = 0;
        $this->bootstrap = true;
        parent::__construct();
        $this->displayName = $this->l('LostSpam');
        $this->description = $this->l('Server-side spam decisions for PrestaShop forms and form modules.');
        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('actionFrontControllerInitBefore')
            && $this->registerHook('actionEmailSendBefore')
            && $this->installDefaults();
    }

    public function uninstall()
    {
        foreach (array_keys($this->defaults()) as $key) {
            Configuration::deleteByName($key);
        }
        foreach (['LOSTSPAM_ACCESS_TOKEN', 'LOSTSPAM_REFRESH_TOKEN', 'LOSTSPAM_DEVICE_ID', 'LOSTSPAM_CONNECTED'] as $key) {
            Configuration::deleteByName($key);
        }
        return parent::uninstall();
    }

    private function defaults()
    {
        return [
            'LOSTSPAM_ENABLED' => 1,
            'LOSTSPAM_REVIEW_ACTION' => 'subject',
            'LOSTSPAM_BLOCK_ACTION' => 'subject',
            'LOSTSPAM_REVIEW_PREFIX' => '[REVIEW]',
            'LOSTSPAM_BLOCK_PREFIX' => '[SPAM]',
            'LOSTSPAM_SHOW_SPAM_ERROR' => 0,
            'LOSTSPAM_API_FAILURE' => 'allow',
            'LOSTSPAM_SPAM_MESSAGE' => 'Your submission could not be accepted.',
            'LOSTSPAM_SITE_ERROR_MESSAGE' => 'The form service is temporarily unavailable. Please try again later.',
        ];
    }

    private function installDefaults()
    {
        foreach ($this->defaults() as $key => $value) {
            Configuration::updateValue($key, $value);
        }
        return true;
    }

    public function getContent()
    {
        $output = '';
        if (Tools::isSubmit('submitLostSpam')) {
            foreach ($this->defaults() as $key => $default) {
                $value = Tools::getValue($key, $default);
                if (in_array($key, ['LOSTSPAM_ENABLED', 'LOSTSPAM_SHOW_SPAM_ERROR'], true)) {
                    $value = (int)(bool)$value;
                }
                Configuration::updateValue($key, is_string($value) ? trim($value) : $value);
            }
            $output .= $this->displayConfirmation($this->l('Settings saved.'));
        }
        if (Tools::isSubmit('testLostSpam')) {
            try {
                $key = trim((string)Tools::getValue('LOSTSPAM_API_KEY', ''));
                if ($key !== '') {
                    $this->activate($key);
                }
                $license = $this->request('GET', '/license/status');
                $output .= $this->displayConfirmation($this->l('LostSpam connected. License: ') . ($license['subscription']['status'] ?? 'active'));
            } catch (Throwable $error) {
                $output .= $this->displayError($error->getMessage());
            }
        }
        return $output . $this->renderForm() . $this->renderHelp();
    }

    private function renderForm()
    {
        $fields = [
            ['type' => 'switch', 'label' => $this->l('Enabled'), 'name' => 'LOSTSPAM_ENABLED', 'is_bool' => true, 'values' => [['id' => 'enabled_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'enabled_off', 'value' => 0, 'label' => $this->l('No')]]],
            ['type' => 'password', 'label' => $this->l('API / activation key'), 'name' => 'LOSTSPAM_API_KEY', 'desc' => Configuration::get('LOSTSPAM_CONNECTED') ? $this->l('Connected. Enter a key only to reactivate. The endpoint is internal.') : $this->l('Enter a key and click Save and test API and license.')],
            ['type' => 'select', 'label' => $this->l('REVIEW action'), 'name' => 'LOSTSPAM_REVIEW_ACTION', 'options' => ['query' => [['id' => 'subject', 'name' => $this->l('Add prefix to email subject')], ['id' => 'delete', 'name' => $this->l('Delete / stop submission')]], 'id' => 'id', 'name' => 'name']],
            ['type' => 'text', 'label' => $this->l('REVIEW prefix'), 'name' => 'LOSTSPAM_REVIEW_PREFIX'],
            ['type' => 'select', 'label' => $this->l('BLOCK action'), 'name' => 'LOSTSPAM_BLOCK_ACTION', 'options' => ['query' => [['id' => 'subject', 'name' => $this->l('Add prefix to email subject')], ['id' => 'delete', 'name' => $this->l('Delete / stop submission')]], 'id' => 'id', 'name' => 'name']],
            ['type' => 'text', 'label' => $this->l('BLOCK prefix'), 'name' => 'LOSTSPAM_BLOCK_PREFIX'],
            ['type' => 'switch', 'label' => $this->l('Tell visitor it was spam'), 'name' => 'LOSTSPAM_SHOW_SPAM_ERROR', 'is_bool' => true, 'desc' => $this->l('Disabled by default; a generic response is used.'), 'values' => [['id' => 'spam_on', 'value' => 1, 'label' => $this->l('Yes')], ['id' => 'spam_off', 'value' => 0, 'label' => $this->l('No')]]],
            ['type' => 'text', 'label' => $this->l('Spam message'), 'name' => 'LOSTSPAM_SPAM_MESSAGE'],
            ['type' => 'select', 'label' => $this->l('If API/server is unavailable'), 'name' => 'LOSTSPAM_API_FAILURE', 'options' => ['query' => [['id' => 'allow', 'name' => $this->l('Continue normal PrestaShop flow')], ['id' => 'error', 'name' => $this->l('Show site service error')]], 'id' => 'id', 'name' => 'name']],
            ['type' => 'text', 'label' => $this->l('Site service error'), 'name' => 'LOSTSPAM_SITE_ERROR_MESSAGE'],
        ];
        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitLostSpam';
        $helper->fields_value = [];
        foreach ($this->defaults() as $key => $default) {
            $stored = Configuration::get($key);
            $helper->fields_value[$key] = Tools::getValue($key, $stored === false ? $default : $stored);
        }
        $helper->fields_value['LOSTSPAM_API_KEY'] = '';
        $form = [[
            'form' => [
                'legend' => ['title' => $this->l('LostSpam settings'), 'icon' => 'icon-shield'],
                'input' => $fields,
                'buttons' => [['title' => $this->l('Save and test API and license'), 'name' => 'testLostSpam', 'type' => 'submit', 'class' => 'btn btn-default pull-right', 'icon' => 'process-icon-refresh']],
                'submit' => ['title' => $this->l('Save')],
            ],
        ]];
        return $helper->generateForm($form);
    }

    private function renderHelp()
    {
        return '<div class="panel"><h3>' . $this->l('Form integration help') . '</h3><p>'
            . $this->l('Checks every front-office POST before controller processing: core Contact, customer registration, checkout, product comments/reviews, returns and popular form modules such as Contact Form 7, Creative Elements and custom modules. Common subject fields are prefixed before mail. Delete mode stops the request before normal storage or mail. Keys and tokens never enter browser code.')
            . '</p></div>';
    }

    public function hookActionFrontControllerInitBefore($params)
    {
        if (!Configuration::get('LOSTSPAM_ENABLED') || !Configuration::get('LOSTSPAM_CONNECTED') || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        $fields = Tools::getAllValues();
        if (!$fields || isset($fields['testLostSpam']) || isset($fields['submitLostSpam'])) {
            return;
        }
        $controller = isset($this->context->controller) ? get_class($this->context->controller) : 'front';
        try {
            $decision = $this->check($controller, $fields);
        } catch (Throwable $error) {
            if (Configuration::get('LOSTSPAM_API_FAILURE') === 'error') {
                $this->stopRequest(503, (string)Configuration::get('LOSTSPAM_SITE_ERROR_MESSAGE'));
            }
            return;
        }
        $status = (string)($decision['status'] ?? 'allow');
        if (!in_array($status, ['review', 'block'], true)) {
            return;
        }
        $this->context->cookie->lostspam_status = $status;
        if (Configuration::get('LOSTSPAM_' . strtoupper($status) . '_ACTION') === 'delete') {
            $message = Configuration::get('LOSTSPAM_SHOW_SPAM_ERROR') ? Configuration::get('LOSTSPAM_SPAM_MESSAGE') : $this->l('The form could not be submitted.');
            $this->stopRequest(403, (string)$message);
        }
        $prefix = trim((string)Configuration::get('LOSTSPAM_' . strtoupper($status) . '_PREFIX'));
        foreach (['subject', 'email_subject', 'mail_subject'] as $name) {
            if (isset($_POST[$name]) && is_scalar($_POST[$name])) {
                $_POST[$name] = trim($prefix . ' ' . (string)$_POST[$name]);
            }
        }
    }

    private function stopRequest($status, $message)
    {
        http_response_code((int)$status);
        header('Content-Type: text/plain; charset=utf-8');
        exit((string)$message);
    }

    public function hookActionEmailSendBefore(&$params)
    {
        $status = (string)($this->context->cookie->lostspam_status ?? '');
        if (!in_array($status, ['review', 'block'], true) || Configuration::get('LOSTSPAM_' . strtoupper($status) . '_ACTION') !== 'subject') {
            return;
        }
        $prefix = trim((string)Configuration::get('LOSTSPAM_' . strtoupper($status) . '_PREFIX'));
        if (isset($params['subject'])) {
            $params['subject'] = trim($prefix . ' ' . (string)$params['subject']);
        }
        unset($this->context->cookie->lostspam_status);
    }

    private function activate($key)
    {
        $deviceId = (string)Configuration::get('LOSTSPAM_DEVICE_ID');
        if ($deviceId === '') {
            $deviceId = $this->uuid();
        }
        $data = $this->raw('POST', '/auth/activate', ['activation_key' => $key, 'client_type' => 'prestashop', 'client_name' => 'PrestaShop ' . _PS_VERSION_, 'device_id' => $deviceId, 'domain' => (string)parse_url($this->context->shop->getBaseURL(true), PHP_URL_HOST)]);
        $this->saveTokens((array)($data['tokens'] ?? []), $deviceId);
        return $data;
    }

    private function check($formId, array $fields)
    {
        $clean = $this->clean($fields);
        return $this->request('POST', '/form/check', [
            'request_id' => $this->uuid(), 'domain' => (string)parse_url($this->context->shop->getBaseURL(true), PHP_URL_HOST),
            'form_id' => substr(preg_replace('/[^a-z0-9_.-]/i', '_', $formId), 0, 128), 'fields' => $clean ?: ['submission' => 'empty'],
            'sender_email' => $this->find($clean, '/mail/i'), 'sender_name' => $this->find($clean, '/name/i'), 'sender_phone' => $this->find($clean, '/phone|tel/i'),
            'subject' => $this->find($clean, '/subject/i'), 'message' => $this->find($clean, '/message|comment|review|body|description/i'), 'source' => 'prestashop',
            'ip_address' => (string)($_SERVER['REMOTE_ADDR'] ?? ''), 'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'origin' => (string)($_SERVER['HTTP_ORIGIN'] ?? ''), 'referer' => (string)($_SERVER['HTTP_REFERER'] ?? ''),
        ]);
    }

    private function request($method, $path, ?array $body = null)
    {
        try {
            return $this->raw($method, $path, $body, (string)Configuration::get('LOSTSPAM_ACCESS_TOKEN'));
        } catch (RuntimeException $error) {
            $refresh = (string)Configuration::get('LOSTSPAM_REFRESH_TOKEN');
            if ((int)$error->getCode() !== 401 || $refresh === '') {
                throw $error;
            }
            $data = $this->raw('POST', '/auth/refresh', ['refresh_token' => $refresh]);
            $this->saveTokens((array)($data['tokens'] ?? []), (string)Configuration::get('LOSTSPAM_DEVICE_ID'));
            return $this->raw($method, $path, $body, (string)Configuration::get('LOSTSPAM_ACCESS_TOKEN'));
        }
    }

    private function raw($method, $path, ?array $body = null, $token = '')
    {
        $curl = curl_init(self::API_BASE . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) { $headers[] = 'Content-Type: application/json'; }
        if ($token !== '') { $headers[] = 'Authorization: Bearer ' . $token; }
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers]);
        if ($body !== null) { curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
        $response = curl_exec($curl); $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE); $error = curl_error($curl);
        if ($response === false) { throw new RuntimeException($error ?: 'LostSpam connection failed.'); }
        $data = json_decode((string)$response, true);
        if ($status < 200 || $status >= 300) { throw new RuntimeException((string)($data['message'] ?? $data['error'] ?? ('HTTP ' . $status)), $status); }
        return is_array($data) ? $data : [];
    }

    private function saveTokens(array $tokens, $deviceId)
    {
        Configuration::updateValue('LOSTSPAM_ACCESS_TOKEN', (string)($tokens['accessToken'] ?? ''));
        Configuration::updateValue('LOSTSPAM_REFRESH_TOKEN', (string)($tokens['refreshToken'] ?? ''));
        Configuration::updateValue('LOSTSPAM_DEVICE_ID', (string)$deviceId);
        Configuration::updateValue('LOSTSPAM_CONNECTED', empty($tokens['accessToken']) ? 0 : 1);
    }

    private function clean(array $fields)
    {
        $clean = [];
        foreach ($fields as $key => $value) {
            $name = preg_replace('/[^a-z0-9_.-]/i', '_', (string)$key);
            if ($name === '' || preg_match('/pass|token|nonce|secret|captcha|csrf|credit|card/i', $name)) { continue; }
            if (is_scalar($value)) { $clean[$name] = mb_substr(strip_tags((string)$value), 0, 10000); }
            elseif (is_array($value)) { $values = []; array_walk_recursive($value, function ($item) use (&$values) { if (is_scalar($item) && count($values) < 30) { $values[] = mb_substr(strip_tags((string)$item), 0, 4000); } }); if ($values) { $clean[$name] = $values; } }
        }
        return $clean;
    }

    private function find(array $fields, $pattern)
    {
        foreach ($fields as $key => $value) { if (preg_match($pattern, (string)$key) && is_scalar($value)) { return (string)$value; } }
        return '';
    }

    private function uuid()
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0, 65535), random_int(0, 65535), random_int(0, 65535), random_int(16384, 20479), random_int(32768, 49151), random_int(0, 65535), random_int(0, 65535), random_int(0, 65535));
    }
}
