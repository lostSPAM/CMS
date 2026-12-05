<?php

class ControllerExtensionModuleLostspam extends Controller
{
    public function index()
    {
        $this->load->language('extension/module/lostspam');
        $this->document->setTitle('LostSpam');
        $this->load->model('setting/setting');
        $data['success'] = '';
        $data['error_warning'] = '';
        if ($this->request->server['REQUEST_METHOD'] === 'POST' && $this->validate()) {
            $values = $this->request->post;
            $existing = $this->model_setting_setting->getSetting('module_lostspam');
            foreach (['access_token', 'refresh_token', 'device_id', 'connected'] as $key) {
                $values['module_lostspam_' . $key] = $existing['module_lostspam_' . $key] ?? '';
            }
            $this->model_setting_setting->editSetting('module_lostspam', $values);
            foreach ($values as $key => $value) {
                $this->config->set($key, $value);
            }
            if (!empty($this->request->post['test_api'])) {
                try {
                    require_once DIR_SYSTEM . 'library/lostspam.php';
                    $client = new LostSpamClient($this->registry);
                    if (!empty($this->request->post['module_lostspam_api_key'])) {
                        $client->activate($this->request->post['module_lostspam_api_key']);
                    }
                    $license = $client->license();
                    $data['success'] = 'Connected. License: ' . ($license['subscription']['status'] ?? 'active') . '.';
                } catch (Throwable $error) {
                    $data['error_warning'] = $error->getMessage();
                }
            } else {
                $data['success'] = 'Settings saved.';
            }
        }
        $settings = $this->model_setting_setting->getSetting('module_lostspam');
        $defaults = [
            'module_lostspam_status' => 1, 'module_lostspam_api_key' => '', 'module_lostspam_connected' => 0,
            'module_lostspam_review_action' => 'subject', 'module_lostspam_block_action' => 'subject',
            'module_lostspam_review_prefix' => '[REVIEW]', 'module_lostspam_block_prefix' => '[SPAM]',
            'module_lostspam_show_spam_error' => 0, 'module_lostspam_api_failure' => 'allow',
            'module_lostspam_spam_message' => 'Your submission could not be accepted.',
            'module_lostspam_site_error_message' => 'The form service is temporarily unavailable. Please try again later.',
        ];
        foreach ($defaults as $key => $value) {
            $data[$key] = $this->request->post[$key] ?? $settings[$key] ?? $value;
        }
        $data['action'] = $this->url->link('extension/module/lostspam', 'user_token=' . $this->session->data['user_token'], true);
        $data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
        $data['header'] = $this->load->controller('common/header');
        $data['column_left'] = $this->load->controller('common/column_left');
        $data['footer'] = $this->load->controller('common/footer');
        $this->response->setOutput($this->load->view('extension/module/lostspam', $data));
    }

    public function install()
    {
        $this->load->model('setting/event');
        $this->model_setting_event->addEvent('lostspam_before_controller', 'catalog/controller/*/before', 'extension/module/lostspam/beforeController');
    }

    public function uninstall()
    {
        $this->load->model('setting/event');
        $this->model_setting_event->deleteEventByCode('lostspam_before_controller');
    }

    private function validate()
    {
        return $this->user->hasPermission('modify', 'extension/module/lostspam');
    }
}
