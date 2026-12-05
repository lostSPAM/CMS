<?php

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Registry\Registry;

class PlgSystemLostspam extends CMSPlugin
{
    private const API_BASE = 'https://lostspam.com/api/v1';
    protected $autoloadLanguage = true;

    public function onAfterRoute()
    {
        $app = Factory::getApplication();
        if (!$app instanceof CMSApplication || $app->isClient('administrator') || strtoupper($app->input->getMethod()) !== 'POST') {
            return;
        }
        $option = $app->input->getCmd('option', 'joomla');
        if ($option === 'com_ajax' || !$this->params->get('access_token')) {
            return;
        }
        $task = $app->input->getCmd('task', $app->input->getCmd('view', 'form'));
        $formId = substr($option . '_' . $task, 0, 128);
        $fields = $this->cleanFields($app->input->post->getArray());
        if (!$fields) {
            return;
        }
        try {
            $decision = $this->request('POST', '/form/check', [
                'request_id' => $this->uuid(),
                'domain' => (string)parse_url(Uri::root(), PHP_URL_HOST),
                'form_id' => $formId,
                'fields' => $fields,
                'sender_email' => $this->find($fields, '/mail/i'),
                'sender_name' => $this->find($fields, '/name/i'),
                'sender_phone' => $this->find($fields, '/phone|tel/i'),
                'subject' => $this->find($fields, '/subject/i'),
                'message' => $this->find($fields, '/message|comment|body|description/i'),
                'source' => substr($option, 0, 64),
                'ip_address' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                'origin' => (string)($_SERVER['HTTP_ORIGIN'] ?? ''),
                'referer' => (string)($_SERVER['HTTP_REFERER'] ?? ''),
            ]);
        } catch (Throwable $error) {
            if ($this->params->get('api_failure', 'allow') === 'error') {
                throw new RuntimeException((string)$this->params->get('site_error_message', 'The form service is temporarily unavailable. Please try again later.'), 503);
            }
            return;
        }
        $status = (string)($decision['status'] ?? 'allow');
        if (!in_array($status, ['review', 'block'], true)) {
            return;
        }
        if ($this->params->get($status . '_action', 'subject') === 'delete') {
            $message = $this->params->get('show_spam_error', 0)
                ? (string)$this->params->get('spam_message', 'Your submission could not be accepted.')
                : 'The form could not be submitted.';
            throw new RuntimeException($message, 403);
        }
        $prefix = trim((string)$this->params->get($status . '_prefix', $status === 'review' ? '[REVIEW]' : '[SPAM]'));
        foreach (['subject', 'email_subject', 'mail_subject', 'jform_subject'] as $name) {
            $value = $app->input->post->getString($name, '');
            if ($value !== '') {
                $app->input->post->set($name, trim($prefix . ' ' . $value));
                $app->input->set($name, trim($prefix . ' ' . $value));
            }
        }
    }

    public function onAjaxLostspam()
    {
        $app = Factory::getApplication();
        $identity = method_exists($app, 'getIdentity') ? $app->getIdentity() : Factory::getUser();
        if (!$identity || !$identity->authorise('core.admin')) {
            throw new RuntimeException('Forbidden.', 403);
        }
        $key = trim((string)$this->params->get('api_key', ''));
        if ($key !== '') {
            $host = (string)parse_url(Uri::root(), PHP_URL_HOST);
            $data = $this->rawRequest('POST', '/auth/activate', [
                'activation_key' => $key,
                'client_type' => 'joomla',
                'client_name' => 'Joomla ' . JVERSION,
                'device_id' => $this->deviceId(),
                'domain' => $host,
            ]);
            $this->storeTokens((array)($data['tokens'] ?? []));
        }
        $status = $this->request('GET', '/license/status');
        return ['success' => true, 'message' => 'Connected. License: ' . (string)($status['subscription']['status'] ?? 'active') . '.'];
    }

    private function request($method, $path, array $body = null)
    {
        try {
            return $this->rawRequest($method, $path, $body, (string)$this->params->get('access_token', ''));
        } catch (RuntimeException $error) {
            if ((int)$error->getCode() !== 401 || !$this->params->get('refresh_token')) {
                throw $error;
            }
            $refresh = $this->rawRequest('POST', '/auth/refresh', ['refresh_token' => (string)$this->params->get('refresh_token')]);
            $this->storeTokens((array)($refresh['tokens'] ?? []));
            return $this->rawRequest($method, $path, $body, (string)$this->params->get('access_token', ''));
        }
    }

    private function rawRequest($method, $path, array $body = null, $token = '')
    {
        $headers = ['Accept' => 'application/json'];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        $http = HttpFactory::getHttp();
        $url = self::API_BASE . $path;
        $response = $method === 'GET'
            ? $http->get($url, $headers, 8)
            : $http->post($url, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $headers, 8);
        $data = json_decode((string)$response->body, true);
        if ((int)$response->code < 200 || (int)$response->code >= 300) {
            throw new RuntimeException((string)($data['message'] ?? $data['error'] ?? ('HTTP ' . $response->code)), (int)$response->code);
        }
        return is_array($data) ? $data : [];
    }

    private function storeTokens(array $tokens)
    {
        $this->params->set('access_token', (string)($tokens['accessToken'] ?? ''));
        $this->params->set('refresh_token', (string)($tokens['refreshToken'] ?? ''));
        $this->params->set('api_key', '');
        $db = Factory::getDbo();
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('params') . ' = ' . $db->quote($this->params->toString('JSON')))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('lostspam'));
        $db->setQuery($query)->execute();
    }

    private function deviceId()
    {
        $id = (string)$this->params->get('device_id', '');
        if ($id === '') {
            $id = $this->uuid();
            $this->params->set('device_id', $id);
        }
        return $id;
    }

    private function uuid()
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0, 65535), random_int(0, 65535), random_int(0, 65535), random_int(16384, 20479), random_int(32768, 49151), random_int(0, 65535), random_int(0, 65535), random_int(0, 65535));
    }

    private function cleanFields(array $fields)
    {
        $clean = [];
        foreach ($fields as $key => $value) {
            $name = preg_replace('/[^a-z0-9_.-]/i', '_', (string)$key);
            if ($name === '' || preg_match('/pass|token|nonce|secret|captcha|csrf|credit|card/i', $name)) {
                continue;
            }
            if (is_scalar($value)) {
                $clean[$name] = mb_substr(strip_tags((string)$value), 0, 10000);
            } elseif (is_array($value)) {
                $clean[$name] = array_slice(array_map('strval', array_filter($value, 'is_scalar')), 0, 30);
            }
        }
        return $clean;
    }

    private function find(array $fields, $pattern)
    {
        foreach ($fields as $key => $value) {
            if (preg_match($pattern, (string)$key) && is_scalar($value)) {
                return (string)$value;
            }
        }
        return '';
    }
}
