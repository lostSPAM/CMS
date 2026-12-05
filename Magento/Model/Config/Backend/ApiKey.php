<?php

namespace LostSpam\AntiSpam\Model\Config\Backend;

use LostSpam\AntiSpam\Model\Client;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class ApiKey extends Value
{
    private $client;

    public function __construct(\Magento\Framework\Model\Context $context, \Magento\Framework\Registry $registry, \Magento\Framework\App\Config\ScopeConfigInterface $config, \Magento\Framework\App\Cache\TypeListInterface $cacheTypeList, Client $client, \Magento\Framework\Model\ResourceModel\AbstractResource $resource = null, \Magento\Framework\Data\Collection\AbstractDb $resourceCollection = null, array $data = [])
    {
        parent::__construct($context, $registry, $config, $cacheTypeList, $resource, $resourceCollection, $data);
        $this->client = $client;
    }

    public function beforeSave()
    {
        $key = trim((string)$this->getValue());
        if ($key !== '' && $key !== '******') {
            try { $this->client->activate($key); }
            catch (\Throwable $error) { throw new LocalizedException(__('LostSpam API/license test failed: %1', $error->getMessage())); }
        }
        $this->setValue('');
        return parent::beforeSave();
    }
}
