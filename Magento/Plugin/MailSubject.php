<?php

namespace LostSpam\AntiSpam\Plugin;

use Magento\Framework\Registry;

class MailSubject
{
    private $registry;
    public function __construct(Registry $registry) { $this->registry = $registry; }
    public function beforeSetSubject($message, $subject)
    {
        $prefix = trim((string)$this->registry->registry('lostspam_subject_prefix'));
        return [$prefix === '' ? $subject : trim($prefix . ' ' . (string)$subject)];
    }
}
