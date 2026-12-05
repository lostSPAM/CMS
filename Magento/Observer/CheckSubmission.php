<?php

namespace LostSpam\AntiSpam\Observer;

use LostSpam\AntiSpam\Model\Client;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Registry;
use Magento\Store\Model\ScopeInterface;

class CheckSubmission implements ObserverInterface
{
    private $client; private $config; private $registry; private $actionFlag;
    public function __construct(Client $client, ScopeConfigInterface $config, Registry $registry, ActionFlag $actionFlag) { $this->client = $client; $this->config = $config; $this->registry = $registry; $this->actionFlag = $actionFlag; }

    public function execute(Observer $observer)
    {
        $controller = $observer->getEvent()->getControllerAction();
        $request = $controller->getRequest();
        if (!$request->isPost() || !$this->value('enabled') || !$this->value('connected')) { return; }
        $fields = (array)$request->getPostValue();
        if (!$fields) { return; }
        $route = $request->getFullActionName();
        try { $decision = $this->client->check($route, $fields, (string)$request->getHttpHost()); }
        catch (\Throwable $error) {
            if ($this->value('api_failure') === 'error') { $this->stop($controller, 503, (string)$this->value('site_error_message')); }
            return;
        }
        $status = (string)($decision['status'] ?? 'allow');
        if (!in_array($status, ['review', 'block'], true)) { return; }
        if ($this->value($status . '_action') === 'delete') {
            $message = $this->value('show_spam_error') ? $this->value('spam_message') : __('The form could not be submitted.');
            $this->stop($controller, 403, (string)$message);
            return;
        }
        $prefix = trim((string)$this->value($status . '_prefix'));
        $this->registry->unregister('lostspam_subject_prefix');
        $this->registry->register('lostspam_subject_prefix', $prefix);
        foreach (['subject', 'email_subject', 'mail_subject'] as $name) {
            $value = $request->getParam($name);
            if (is_string($value) && $value !== '') { $request->setParam($name, trim($prefix . ' ' . $value)); }
        }
    }

    private function stop($controller, $status, $message)
    {
        $this->actionFlag->set('', Action::FLAG_NO_DISPATCH, true);
        $controller->getResponse()
            ->setHttpResponseCode((int)$status)
            ->setHeader('Content-Type', 'text/plain; charset=utf-8', true)
            ->setBody((string)$message);
    }

    private function value($key) { return $this->config->getValue('lostspam/general/' . $key, ScopeInterface::SCOPE_STORE); }
}
