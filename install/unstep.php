<?php

use Bitrix\Main\Localization\Loc;

global $APPLICATION;
Loc::loadLanguageFile(__FILE__, 'ru');

// Устанавливаем заголовок страницы завершения удаления модуля.
$APPLICATION->SetTitle(Loc::getMessage('MYTH21_ITREGISTRY_UNINSTALL_TITLE', null, 'ru'));

// Выводим информационный блок с результатом удаления.
echo BeginNote();
echo Loc::getMessage('MYTH21_ITREGISTRY_UNINSTALL_SUCCESS', null, 'ru');
echo EndNote();