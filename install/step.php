<?php

use Bitrix\Main\Localization\Loc;

global $APPLICATION;
Loc::loadLanguageFile(__FILE__, 'ru');

// Устанавливаем заголовок страницы завершения установки.
$APPLICATION->SetTitle(Loc::getMessage('MYTH21_ITREGISTRY_INSTALL_TITLE', null, 'ru'));

// Выводим информационный блок с результатом установки.
echo BeginNote();
echo Loc::getMessage('MYTH21_ITREGISTRY_INSTALL_SUCCESS', null, 'ru');
echo EndNote();