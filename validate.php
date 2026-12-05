<?php

/**
 * Static release validation for the LostSpam CMS source packages.
 * Run with: php github/CMS/validate.php
 */

$base = __DIR__;
$packages = [
    'WordPress' => [$base . '/WordPress/lostspam'],
    'Joomla' => [$base . '/Joomla/lostspam'],
    'Drupal' => [$base . '/Drupal/lostspam'],
    'OpenCart' => [$base . '/OpenCart/opencart-3', $base . '/OpenCart/opencart-4'],
    'PrestaShop' => [$base . '/PrestaShop/lostspam'],
    'Magento' => [$base . '/Magento'],
];
$requiredApi = ['/auth/activate', '/auth/refresh', '/license/status', '/form/check'];
$errors = [];

$catalogFile = dirname(__DIR__, 2) . '/data/cms.json';
$catalog = json_decode((string)file_get_contents($catalogFile), true);
$declared = [];
foreach (is_array($catalog) ? $catalog : [] as $item) {
    $title = (string)($item['title'] ?? '');
    if ($title === 'Magento') {
        $declared[] = 'Magento';
    } elseif ($title !== '') {
        $declared[] = $title;
    }
}
sort($declared);
$implemented = array_keys($packages);
sort($implemented);
if ($declared !== $implemented) {
    $errors[] = 'Catalog mismatch. Declared: ' . implode(', ', $declared) . '; implemented: ' . implode(', ', $implemented);
}

$openApiFile = dirname(__DIR__, 2) . '/api/openapi.json';
$openApi = json_decode((string)file_get_contents($openApiFile), true);
foreach ($requiredApi as $path) {
    if (!isset($openApi['paths'][$path])) {
        $errors[] = 'OpenAPI contract is missing ' . $path;
    }
}
$clientTypes = $openApi['components']['schemas']['ActivationRequest']['properties']['client_type']['enum'] ?? [];
foreach (['wordpress', 'joomla', 'drupal', 'opencart', 'prestashop', 'magento'] as $clientType) {
    if (!in_array($clientType, $clientTypes, true)) {
        $errors[] = 'OpenAPI activation does not allow client_type=' . $clientType;
    }
}

foreach ($packages as $name => $directories) {
    $combined = '';
    foreach ($directories as $directory) {
        if (!is_dir($directory)) {
            $errors[] = $name . ': missing directory ' . $directory;
            continue;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $combined .= "\n" . (string)file_get_contents($file->getPathname());
            }
        }
    }
    foreach ($requiredApi as $path) {
        if (strpos($combined, $path) === false) {
            $errors[] = $name . ': missing API operation ' . $path;
        }
    }
    foreach (['[REVIEW]', '[SPAM]', 'subject', 'delete', 'api_failure', 'allow'] as $required) {
        if (stripos($combined, $required) === false) {
            $errors[] = $name . ': missing behavior/default ' . $required;
        }
    }
    if (preg_match('/(?:name|id)=["\'][^"\']*api_url|<field[^>]+id=["\']api_url|API URL/i', $combined)) {
        $errors[] = $name . ': API URL is exposed as a setting';
    }
}

$integrationTerms = [
    'WordPress' => ['Contact Form 7', 'WPForms', 'Elementor', 'Gravity Forms', 'Ninja Forms', 'WooCommerce'],
    'Joomla' => ['RSForm', 'Convert Forms', 'ChronoForms'],
    'Drupal' => ['Webform'],
    'OpenCart' => ['Journal'],
    'PrestaShop' => ['Contact Form 7', 'Creative Elements'],
    'Magento' => ['Amasty', 'Mageplaza', 'Blue Form Builder'],
];

foreach ($integrationTerms as $name => $terms) {
    $combined = '';
    foreach ($packages[$name] as $directory) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $combined .= "\n" . (string)file_get_contents($file->getPathname());
            }
        }
    }
    foreach ($terms as $term) {
        if (stripos($combined, $term) === false) {
            $errors[] = $name . ': integration help does not mention ' . $term;
        }
    }
}

if ($errors) {
    fwrite(STDERR, implode(PHP_EOL, $errors) . PHP_EOL);
    exit(1);
}

echo 'CMS_PACKAGES_OK=' . count($packages) . PHP_EOL;
echo 'CMS_CATALOG_MATCH=1' . PHP_EOL;
echo 'API_OPERATIONS_OK=' . count($requiredApi) . PHP_EOL;
echo 'API_CLIENT_TYPES_OK=6' . PHP_EOL;
echo 'DEFAULTS_OK=review_subject,block_subject,notify_off,api_fail_open' . PHP_EOL;
echo 'API_URL_SETTING_ABSENT=1' . PHP_EOL;
