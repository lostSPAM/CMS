<?php

namespace LostSpam\AntiSpam\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class DecisionAction implements OptionSourceInterface
{
    public function toOptionArray()
    {
        return [['value' => 'subject', 'label' => __('Add prefix to email subject')], ['value' => 'delete', 'label' => __('Delete / stop submission')]];
    }
}
