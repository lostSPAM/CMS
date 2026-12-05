<?php

class ControllerExtensionModuleLostspam extends Controller
{
    public function beforeController(&$route, &$args)
    {
        if (!$this->config->get('module_lostspam_status') || !$this->config->get('module_lostspam_connected') || strtoupper($this->request->server['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }
        if (strpos((string)$route, 'extension/module/lostspam') !== false || empty($this->request->post)) {
            return;
        }
        try {
            require_once DIR_SYSTEM . 'library/lostspam.php';
            $decision = (new LostSpamClient($this->registry))->check((string)$route, (array)$this->request->post);
        } catch (Throwable $error) {
            if ($this->config->get('module_lostspam_api_failure') === 'error') {
                $this->response->addHeader('HTTP/1.1 503 Service Unavailable');
                $this->response->setOutput((string)$this->config->get('module_lostspam_site_error_message'));
                return true;
            }
            return;
        }
        $status = (string)($decision['status'] ?? 'allow');
        if (!in_array($status, ['review', 'block'], true)) {
            return;
        }
        if ($this->config->get('module_lostspam_' . $status . '_action') === 'delete') {
            $message = $this->config->get('module_lostspam_show_spam_error') ? $this->config->get('module_lostspam_spam_message') : 'The form could not be submitted.';
            $this->response->addHeader('HTTP/1.1 403 Forbidden');
            $this->response->setOutput((string)$message);
            return true;
        }
        $prefix = trim((string)$this->config->get('module_lostspam_' . $status . '_prefix'));
        $GLOBALS['lostspam_subject_prefix'] = $prefix;
        foreach (['subject', 'email_subject', 'mail_subject'] as $name) {
            if (!empty($this->request->post[$name])) {
                $this->request->post[$name] = trim($prefix . ' ' . $this->request->post[$name]);
            }
        }
    }
}
