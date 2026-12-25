<?php

declare(strict_types=1);

define('MYTH21_ITREGISTRY_TEST_MODE', true);

$documentRoot = getenv('BITRIX_DOCUMENT_ROOT');
if (!is_string($documentRoot) || $documentRoot === '') {
    $candidate = __DIR__;
    do {
        if (is_file($candidate . '/bitrix/modules/main/include/prolog_before.php')) {
            $documentRoot = $candidate;
            break;
        }
        $candidate = dirname($candidate);
    } while ($candidate !== dirname($candidate));

    if (!is_string($documentRoot) || $documentRoot === '') {
        throw new RuntimeException('Не удалось найти корень сайта 1С-Битрикс. Укажите его в переменной окружения BITRIX_DOCUMENT_ROOT.');
    }
}

$_SERVER['DOCUMENT_ROOT'] = $documentRoot;
$_SERVER['SCRIPT_NAME'] = '/bitrix/php_interface/include/phpunit.php';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';

define('NO_KEEP_STATISTIC', true);
define('NOT_CHECK_PERMISSIONS', true);
define('NO_AGENT_CHECK', true);
define('STOP_STATISTICS', true);

$_SESSION = $_SESSION ?? [];
$_SESSION['SESS_AUTH']['USER_ID'] = 1;

require_once $documentRoot . '/bitrix/modules/main/include/prolog_before.php';

if (!\Bitrix\Main\Loader::includeModule('myth21.itregistry')) {
    throw new RuntimeException('Не удалось подключить модуль myth21.itregistry.');
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'myth21\\ITRegistry\\Tests\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $relativePath = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/' . $relativePath . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
