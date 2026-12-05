<?php

namespace LostSpam\AntiSpam\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class FailureAction implements OptionSourceInterface
{
    public function toOptionArray()
    {
        return [['value' => 'allow', 'label' => __('Continue normal Magento flow')], ['value' => 'error', 'label' => __('Show site service error')]];
    }
}
