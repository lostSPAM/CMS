<?php

namespace Drupal\lostspam\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

class LostSpamSettingsForm extends ConfigFormBase
{
    protected function getEditableConfigNames()
    {
        return ['lostspam.settings'];
    }

    public function getFormId()
    {
        return 'lostspam_settings_form';
    }

    public function buildForm(array $form, FormStateInterface $form_state)
    {
        $form = parent::buildForm($form, $form_state);
        $config = $this->config('lostspam.settings');
        $form['api_key'] = ['#type' => 'password', '#title' => $this->t('API / activation key'), '#description' => $config->get('connected') ? $this->t('Connected. Enter a key only to reactivate.') : $this->t('Enter the key, save, then test. The API endpoint is internal.')];
        foreach (['review' => '[REVIEW]', 'block' => '[SPAM]'] as $status => $prefix) {
            $form[$status . '_action'] = ['#type' => 'select', '#title' => $this->t('@status action', ['@status' => strtoupper($status)]), '#options' => ['subject' => $this->t('Add prefix to email subject'), 'delete' => $this->t('Delete / stop submission')], '#default_value' => $config->get($status . '_action') ?: 'subject'];
            $form[$status . '_prefix'] = ['#type' => 'textfield', '#title' => $this->t('@status prefix', ['@status' => strtoupper($status)]), '#default_value' => $config->get($status . '_prefix') ?: $prefix];
        }
        $form['show_spam_error'] = ['#type' => 'checkbox', '#title' => $this->t('Tell the visitor that LostSpam rejected the submission'), '#default_value' => $config->get('show_spam_error'), '#description' => $this->t('Off by default; a generic form error is used instead.')];
        $form['spam_message'] = ['#type' => 'textfield', '#title' => $this->t('Spam error'), '#default_value' => $config->get('spam_message')];
        $form['api_failure'] = ['#type' => 'select', '#title' => $this->t('If API/server is unavailable'), '#options' => ['allow' => $this->t('Continue normal Drupal flow'), 'error' => $this->t('Show site service error')], '#default_value' => $config->get('api_failure') ?: 'allow'];
        $form['site_error_message'] = ['#type' => 'textfield', '#title' => $this->t('Site service error'), '#default_value' => $config->get('site_error_message')];
        $form['help'] = ['#type' => 'details', '#title' => $this->t('Form integration help'), '#open' => true, 'text' => ['#markup' => '<p>' . $this->t('Covers Drupal Form API forms, core contact, registration, comments and Webform. Custom modules are covered when they use Form API. The module checks before submit handlers, prefixes mail through hook_mail_alter, and never exposes keys or tokens to browser code.') . '</p>']];
        $form['actions']['test'] = ['#type' => 'submit', '#value' => $this->t('Save and test API and license'), '#submit' => ['::submitForm', '::testConnection']];
        return $form;
    }

    public function submitForm(array &$form, FormStateInterface $form_state)
    {
        $config = $this->configFactory->getEditable('lostspam.settings');
        foreach (['review_action', 'block_action', 'review_prefix', 'block_prefix', 'show_spam_error', 'spam_message', 'api_failure', 'site_error_message'] as $key) {
            $config->set($key, $form_state->getValue($key));
        }
        if ((string)$form_state->getValue('api_key') !== '') {
            $config->set('api_key', trim((string)$form_state->getValue('api_key')));
        }
        $config->save();
        parent::submitForm($form, $form_state);
    }

    public function testConnection(array &$form, FormStateInterface $form_state)
    {
        try {
            $config = $this->config('lostspam.settings');
            $key = trim((string)$config->get('api_key'));
            if ($key !== '') {
                $deviceId = (string)$config->get('device_id');
                if ($deviceId === '') {
                    $deviceId = \Drupal::service('uuid')->generate();
                    $this->configFactory->getEditable('lostspam.settings')->set('device_id', $deviceId)->save();
                }
                $data = \lostspam_raw_request('POST', '/auth/activate', ['activation_key' => $key, 'client_type' => 'drupal', 'client_name' => 'Drupal ' . \Drupal::VERSION, 'device_id' => $deviceId, 'domain' => \Drupal::request()->getHost()]);
                \lostspam_store_tokens((array)($data['tokens'] ?? []));
            }
            $status = \lostspam_api_request('GET', '/license/status');
            $this->messenger()->addStatus($this->t('LostSpam connected. License: @status.', ['@status' => $status['subscription']['status'] ?? 'active']));
        } catch (\Throwable $error) {
            $this->messenger()->addError($this->t('LostSpam connection failed: @message', ['@message' => $error->getMessage()]));
        }
    }
}
