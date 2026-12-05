<?php

defined('_JEXEC') or die;

use Joomla\CMS\Form\FormField;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

class JFormFieldTestapi extends FormField
{
    protected $type = 'Testapi';

    protected function getInput()
    {
        $document = Factory::getDocument();
        $document->getWebAssetManager()->useScript('jquery');
        $document->addScript(
            Uri::root(true) . '/plugins/system/lostspam/media/admin.js?v=1.0.0',
            [],
            ['defer' => true]
        );
        return '<button type="button" class="btn btn-secondary" id="lostspam-test-api">Test API and license</button>'
            . '<span id="lostspam-test-result" class="ms-2"></span>';
    }
}
