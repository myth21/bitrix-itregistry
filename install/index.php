<?php

use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;

Loc::loadLanguageFile(__FILE__, 'ru');

class myth21_itregistry extends CModule
{
    public $MODULE_ID = 'myth21.itregistry';
    public $MODULE_VERSION;
    public $MODULE_VERSION_DATE;
    public $MODULE_NAME;
    public $MODULE_DESCRIPTION;
    public $PARTNER_NAME = "myth21";
    public $PARTNER_URI = "https://myth21.github.io/";

    public function __construct()
    {
        // Дублируем данные партнёра в конструкторе для совместимости с проверкой архива Marketplace.
        $this->PARTNER_NAME = "myth21";
        $this->PARTNER_URI = "https://myth21.github.io/";

        // Загружаем версию и дату выпуска из отдельного файла.
        $arModuleVersion = [];
        include __DIR__ . '/version.php';

        if (isset($arModuleVersion['VERSION'], $arModuleVersion['VERSION_DATE'])) {
            $this->MODULE_VERSION = $arModuleVersion['VERSION'];
            $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        }

        // Получаем название и описание модуля из языковых файлов.
        $this->MODULE_NAME = Loc::getMessage('MYTH21_ITREGISTRY_MODULE_NAME', null, 'ru');
        $this->MODULE_DESCRIPTION = Loc::getMessage('MYTH21_ITREGISTRY_MODULE_DESCRIPTION', null, 'ru');
    }

    public function DoInstall()
    {
        global $USER, $APPLICATION;

        // Установка модуля разрешена только администраторам.
        if (!$USER->IsAdmin()) {
            $APPLICATION->ThrowException(Loc::getMessage('MYTH21_ITREGISTRY_ACCESS_DENIED', null, 'ru'));
            return false;
        }

        // Регистрируем модуль, чтобы Битрикс мог использовать его классы и настройки.
        ModuleManager::registerModule($this->MODULE_ID);

        // Инициализируем настройки модуля.
        if (!$this->InstallDB() || !$this->InstallFiles()) {
            // При ошибке откатываем регистрацию и настройки модуля.
            $this->UnInstallDB();
            ModuleManager::unRegisterModule($this->MODULE_ID);

            $APPLICATION->ThrowException(Loc::getMessage('MYTH21_ITREGISTRY_INSTALL_FILES_ERROR', null, 'ru'));
            return false;
        }

        $APPLICATION->IncludeAdminFile(
            Loc::getMessage('MYTH21_ITREGISTRY_INSTALL_TITLE', null, 'ru'),
            __DIR__ . '/step.php'
        );
    }

    public function DoUninstall()
    {
        global $USER, $APPLICATION;

        // Удалять модуль также могут только администраторы.
        if (!$USER->IsAdmin()) {
            $APPLICATION->ThrowException(Loc::getMessage('MYTH21_ITREGISTRY_ACCESS_DENIED', null, 'ru'));
            return false;
        }

        $this->UnInstallFiles();

        // Удаляем настройки и снимаем модуль с регистрации в Битрикс.
        $this->UnInstallDB();
        ModuleManager::unRegisterModule($this->MODULE_ID);

        $APPLICATION->IncludeAdminFile(
            Loc::getMessage('MYTH21_ITREGISTRY_UNINSTALL_TITLE', null, 'ru'),
            __DIR__ . '/unstep.php'
        );
    }

    public function InstallDB()
    {
        // Устанавливаем значения по умолчанию, только если настройки ещё не заданы.
        if (Option::get($this->MODULE_ID, 'USE_MOCK', '') === '') {
            Option::set($this->MODULE_ID, 'USE_MOCK', 'N');
        }

        if (Option::get($this->MODULE_ID, 'NSI_SUGGEST_URL', '') === '') {
            // Адрес API справочника аккредитованных IT-организаций Госуслуг.
            Option::set(
                $this->MODULE_ID,
                'NSI_SUGGEST_URL',
                'https://www.gosuslugi.ru/api/nsi/v1/dictionary/PGS_Accredited_IT_Organizations'
            );
        }

        return true;
    }

    public function UnInstallDB()
    {
        // Удаляем все настройки, сохранённые модулем.
        Option::delete($this->MODULE_ID);
        return true;
    }

    public function InstallFiles()
    {
        // Модуль работает только в административной панели и не устанавливает публичные файлы.
        return true;
    }

    public function UnInstallFiles()
    {
        return true;
    }
}