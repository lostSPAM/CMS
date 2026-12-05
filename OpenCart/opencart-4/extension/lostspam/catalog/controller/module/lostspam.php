<?php

namespace Opencart\Catalog\Controller\Extension\Lostspam\Module;

class Lostspam extends \Opencart\System\Engine\Controller
{
    public function beforeController(&$route, &$args)
    {
        if (!$this->config->get('module_lostspam_status') || !$this->config->get('module_lostspam_connected') || strtoupper($this->request->server['REQUEST_METHOD'] ?? 'GET') !== 'POST' || empty($this->request->post)) { return; }
        if (strpos((string)$route, 'extension/lostspam') !== false) { return; }
        try {
            require_once DIR_EXTENSION . 'lostspam/system/library/client.php';
            $decision = (new \LostSpam\OpenCart4\Client($this->registry))->check((string)$route, (array)$this->request->post);
        } catch (\Throwable $error) {
            if ($this->config->get('module_lostspam_api_failure') === 'error') {
                $this->session->data['lostspam_block_status'] = 503;
                $this->session->data['lostspam_block_message'] = (string)$this->config->get('module_lostspam_site_error_message');
                $route = 'extension/lostspam/module/lostspam.block';
            }
            return;
        }
        $status = (string)($decision['status'] ?? 'allow');
        if (!in_array($status, ['review', 'block'], true)) { return; }
        if ($this->config->get('module_lostspam_' . $status . '_action') === 'delete') {
            $message = $this->config->get('module_lostspam_show_spam_error') ? $this->config->get('module_lostspam_spam_message') : 'The form could not be submitted.';
            $this->session->data['lostspam_block_status'] = 403;
            $this->session->data['lostspam_block_message'] = (string)$message;
            $route = 'extension/lostspam/module/lostspam.block';
            return;
        }
        $prefix = trim((string)$this->config->get('module_lostspam_' . $status . '_prefix'));
        $GLOBALS['lostspam_subject_prefix'] = $prefix;
        foreach (['subject', 'email_subject', 'mail_subject'] as $name) { if (!empty($this->request->post[$name])) { $this->request->post[$name] = trim($prefix . ' ' . $this->request->post[$name]); } }
    }

    public function block(): string
    {
        $status = (int)($this->session->data['lostspam_block_status'] ?? 403);
        $message = (string)($this->session->data['lostspam_block_message'] ?? 'The form could not be submitted.');
        unset($this->session->data['lostspam_block_status'], $this->session->data['lostspam_block_message']);
        if ($status === 503) {
            $this->response->addHeader('HTTP/1.1 503 Service Unavailable');
        } else {
            $this->response->addHeader('HTTP/1.1 403 Forbidden');
        }
        $this->response->setOutput($message);
        return $message;
    }
}
