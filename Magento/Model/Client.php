<?php

namespace LostSpam\AntiSpam\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\HTTP\Client\Curl;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class Client
{
    private const API_BASE = 'https://lostspam.com/api/v1';
    private $curl;
    private $scopeConfig;
    private $writer;
    private $storeManager;
    private $runtime = [];

    public function __construct(Curl $curl, ScopeConfigInterface $scopeConfig, WriterInterface $writer, StoreManagerInterface $storeManager)
    {
        $this->curl = $curl;
        $this->scopeConfig = $scopeConfig;
        $this->writer = $writer;
        $this->storeManager = $storeManager;
    }

    public function activate($key)
    {
        $device = (string)$this->value('device_id');
        if ($device === '') { $device = $this->uuid(); }
        $baseUrl = $this->storeManager->getStore()->getBaseUrl();
        $data = $this->raw('POST', '/auth/activate', ['activation_key' => trim((string)$key), 'client_type' => 'magento', 'client_name' => 'Magento 2', 'device_id' => $device, 'domain' => (string)parse_url($baseUrl, PHP_URL_HOST)]);
        $this->saveTokens((array)($data['tokens'] ?? []), $device);
        return $this->license();
    }

    public function license()
    {
        return $this->request('GET', '/license/status');
    }

    public function check($formId, array $fields, $domain)
    {
        $clean = $this->clean($fields);
        return $this->request('POST', '/form/check', [
            'request_id' => $this->uuid(), 'domain' => $domain,
            'form_id' => substr(preg_replace('/[^a-z0-9_.-]/i', '_', (string)$formId), 0, 128),
            'fields' => $clean ?: ['submission' => 'empty'], 'sender_email' => $this->find($clean, '/mail/i'),
            'sender_name' => $this->find($clean, '/name/i'), 'sender_phone' => $this->find($clean, '/phone|tel/i'),
            'subject' => $this->find($clean, '/subject/i'), 'message' => $this->find($clean, '/message|comment|review|body|description/i'),
            'source' => 'magento', 'ip_address' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'origin' => (string)($_SERVER['HTTP_ORIGIN'] ?? ''), 'referer' => (string)($_SERVER['HTTP_REFERER'] ?? ''),
        ]);
    }

    private function request($method, $path, ?array $body = null)
    {
        try { return $this->raw($method, $path, $body, (string)$this->value('access_token')); }
        catch (\RuntimeException $error) {
            $refresh = (string)$this->value('refresh_token');
            if ((int)$error->getCode() !== 401 || $refresh === '') { throw $error; }
            $data = $this->raw('POST', '/auth/refresh', ['refresh_token' => $refresh]);
            $this->saveTokens((array)($data['tokens'] ?? []), (string)$this->value('device_id'));
            return $this->raw($method, $path, $body, (string)$this->value('access_token'));
        }
    }

    private function raw($method, $path, ?array $body = null, $token = '')
    {
        $this->curl->setTimeout(8);
        $headers = ['Accept' => 'application/json'];
        if ($body !== null) { $headers['Content-Type'] = 'application/json'; }
        if ($token !== '') { $headers['Authorization'] = 'Bearer ' . $token; }
        $this->curl->setHeaders($headers);
        if ($method === 'GET') { $this->curl->get(self::API_BASE . $path); }
        else { $this->curl->post(self::API_BASE . $path, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
        $status = (int)$this->curl->getStatus();
        $data = json_decode((string)$this->curl->getBody(), true);
        if ($status < 200 || $status >= 300) { throw new \RuntimeException((string)($data['message'] ?? $data['error'] ?? ('HTTP ' . $status)), $status); }
        return is_array($data) ? $data : [];
    }

    private function saveTokens(array $tokens, $device)
    {
        $this->runtime['access_token'] = (string)($tokens['accessToken'] ?? '');
        $this->runtime['refresh_token'] = (string)($tokens['refreshToken'] ?? '');
        $this->runtime['device_id'] = (string)$device;
        $this->runtime['connected'] = empty($tokens['accessToken']) ? 0 : 1;
        $this->writer->save('lostspam/general/access_token', $this->runtime['access_token']);
        $this->writer->save('lostspam/general/refresh_token', $this->runtime['refresh_token']);
        $this->writer->save('lostspam/general/device_id', (string)$device);
        $this->writer->save('lostspam/general/connected', $this->runtime['connected']);
    }

    private function value($key)
    {
        if (array_key_exists($key, $this->runtime)) {
            return $this->runtime[$key];
        }
        return $this->scopeConfig->getValue('lostspam/general/' . $key, ScopeInterface::SCOPE_STORE);
    }

    private function clean(array $fields)
    {
        $clean = [];
        foreach ($fields as $key => $value) {
            $name = preg_replace('/[^a-z0-9_.-]/i', '_', (string)$key);
            if ($name === '' || preg_match('/pass|token|nonce|secret|captcha|csrf|credit|card|payment|form_key/i', $name)) { continue; }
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
