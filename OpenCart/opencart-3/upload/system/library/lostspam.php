<?php

class LostSpamClient
{
    private const API_BASE = 'https://lostspam.com/api/v1';
    private $registry;

    public function __construct($registry)
    {
        $this->registry = $registry;
    }

    public function activate($key)
    {
        $deviceId = (string)$this->config('module_lostspam_device_id');
        if ($deviceId === '') {
            $deviceId = $this->uuid();
        }
        $data = $this->raw('POST', '/auth/activate', [
            'activation_key' => trim((string)$key),
            'client_type' => 'opencart',
            'client_name' => 'OpenCart ' . VERSION,
            'device_id' => $deviceId,
            'domain' => (string)parse_url(HTTP_SERVER, PHP_URL_HOST),
        ]);
        $this->saveTokens((array)($data['tokens'] ?? []), $deviceId);
        return $data;
    }

    public function license()
    {
        return $this->request('GET', '/license/status');
    }

    public function check($route, array $fields)
    {
        $clean = $this->clean($fields);
        return $this->request('POST', '/form/check', [
            'request_id' => $this->uuid(),
            'domain' => (string)parse_url(HTTP_SERVER, PHP_URL_HOST),
            'form_id' => substr(preg_replace('/[^a-z0-9_.-]/i', '_', (string)$route), 0, 128),
            'fields' => $clean ?: ['submission' => 'empty'],
            'sender_email' => $this->find($clean, '/mail/i'),
            'sender_name' => $this->find($clean, '/name/i'),
            'sender_phone' => $this->find($clean, '/phone|tel/i'),
            'subject' => $this->find($clean, '/subject/i'),
            'message' => $this->find($clean, '/message|comment|review|body|description/i'),
            'source' => 'opencart',
            'ip_address' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            'origin' => (string)($_SERVER['HTTP_ORIGIN'] ?? ''),
            'referer' => (string)($_SERVER['HTTP_REFERER'] ?? ''),
        ]);
    }

    private function request($method, $path, array $body = null)
    {
        $token = (string)$this->config('module_lostspam_access_token');
        try {
            return $this->raw($method, $path, $body, $token);
        } catch (RuntimeException $error) {
            $refresh = (string)$this->config('module_lostspam_refresh_token');
            if ((int)$error->getCode() !== 401 || $refresh === '') {
                throw $error;
            }
            $data = $this->raw('POST', '/auth/refresh', ['refresh_token' => $refresh]);
            $this->saveTokens((array)($data['tokens'] ?? []), (string)$this->config('module_lostspam_device_id'));
            return $this->raw($method, $path, $body, (string)$this->config('module_lostspam_access_token'));
        }
    }

    private function raw($method, $path, array $body = null, $token = '')
    {
        $curl = curl_init(self::API_BASE . $path);
        $headers = ['Accept: application/json'];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $headers]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        $response = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($response === false) {
            throw new RuntimeException($error ?: 'LostSpam connection failed.');
        }
        $data = json_decode((string)$response, true);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException((string)($data['message'] ?? $data['error'] ?? ('HTTP ' . $status)), $status);
        }
        return is_array($data) ? $data : [];
    }

    private function saveTokens(array $tokens, $deviceId)
    {
        $this->registry->get('load')->model('setting/setting');
        $settings = $this->registry->get('model_setting_setting')->getSetting('module_lostspam');
        $settings['module_lostspam_access_token'] = (string)($tokens['accessToken'] ?? '');
        $settings['module_lostspam_refresh_token'] = (string)($tokens['refreshToken'] ?? '');
        $settings['module_lostspam_device_id'] = (string)$deviceId;
        $settings['module_lostspam_connected'] = empty($tokens['accessToken']) ? 0 : 1;
        $settings['module_lostspam_api_key'] = '';
        $this->registry->get('model_setting_setting')->editSetting('module_lostspam', $settings);
        foreach ($settings as $key => $value) {
            $this->registry->get('config')->set($key, $value);
        }
    }

    private function config($key)
    {
        return $this->registry->get('config')->get($key);
    }

    private function clean(array $fields)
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
                $values = [];
                array_walk_recursive($value, function ($item) use (&$values) {
                    if (is_scalar($item) && count($values) < 30) {
                        $values[] = mb_substr(strip_tags((string)$item), 0, 4000);
                    }
                });
                if ($values) {
                    $clean[$name] = $values;
                }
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

    private function uuid()
    {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x', random_int(0, 65535), random_int(0, 65535), random_int(0, 65535), random_int(16384, 20479), random_int(32768, 49151), random_int(0, 65535), random_int(0, 65535), random_int(0, 65535));
    }
}
