<?php

use Bitrix\Main\Config\Option;
use Bitrix\Main\Context;
use Bitrix\Main\Loader;
use myth21\ITRegistry\ItCompanyChecker;

/** @var CMain $APPLICATION */
$moduleId = 'myth21.itregistry';

if (!Loader::includeModule($moduleId)) {
    return;
}

$rights = $APPLICATION->GetGroupRight($moduleId);
if ($rights < 'S') {
    $APPLICATION->AuthForm('Недостаточно прав');
    return;
}

$request = Context::getCurrent()->getRequest();
$isPostWithValidSessid = $request->isPost() && check_bitrix_sessid();
$isCheckAction = $isPostWithValidSessid
    && $rights >= 'S'
    && (
        $request->getPost('check_registry') !== null
        || $request->getPost('action') === 'check_registry'
    );

$settingsError = '';
$postedApiUrl = null;
$isApiUrlValid = true;

if ($isPostWithValidSessid && $rights >= 'W') {
    $rawApiUrl = $request->getPost(ItCompanyChecker::API_URL_OPTION);
    if ($rawApiUrl !== null) {
        if (!is_string($rawApiUrl)) {
            $isApiUrlValid = false;
            $settingsError = 'Недопустимый URL API. Используйте HTTPS-адрес, начинающийся с https://www.gosuslugi.ru/api/nsi/.';
        } else {
            $postedApiUrl = trim($rawApiUrl);
            if ($postedApiUrl !== '' && !ItCompanyChecker::isValidApiUrl($postedApiUrl)) {
                $isApiUrlValid = false;
                $settingsError = 'Недопустимый URL API. Используйте HTTPS-адрес, начинающийся с https://www.gosuslugi.ru/api/nsi/.';
            } else {
                Option::set(
                    $moduleId,
                    ItCompanyChecker::API_URL_OPTION,
                    $postedApiUrl !== '' ? $postedApiUrl : ItCompanyChecker::DEFAULT_API_URL
                );
            }
        }
    }

    if ($isApiUrlValid) {
        $postedMock = $request->getPost(ItCompanyChecker::MOCK_OPTION);
        if ($postedMock !== null) {
            Option::set($moduleId, ItCompanyChecker::MOCK_OPTION, $postedMock === 'Y' ? 'Y' : 'N');
        }
    }
}

if ($settingsError !== '') {
    CAdminMessage::ShowMessage([
        'MESSAGE' => $settingsError,
        'TYPE' => 'ERROR',
    ]);
}

if ($isCheckAction) {
    $rawCheckQuery = $request->getPost('check_query');
    $checkQuery = is_string($rawCheckQuery) ? trim($rawCheckQuery) : '';
}

if ($isCheckAction && $isApiUrlValid) {
    $queryLength = mb_strlen($checkQuery, 'UTF-8');

    if ($checkQuery === '') {
        $checkError = 'empty';
    } elseif ($queryLength < 2) {
        $checkError = 'short';
    } elseif ($queryLength > 128) {
        $checkError = 'too_long';
    } else {
        $checkResult = ItCompanyChecker::check($checkQuery);

        if (($checkResult['error'] ?? '') !== 'api_unavailable') {
            if (empty($checkResult['name'])) {
                $checkResult['name'] = preg_match('/^\d{10,12}$/', $checkQuery) ? '' : $checkQuery;
            }
            if (empty($checkResult['inn']) && preg_match('/^\d{10,12}$/', $checkQuery)) {
                $checkResult['inn'] = $checkQuery;
            }
        }
    }
} elseif ($isPostWithValidSessid && $rights >= 'W' && $isApiUrlValid) {
    CAdminMessage::ShowNote('Настройки сохранены.');
}

$useMock = Option::get($moduleId, ItCompanyChecker::MOCK_OPTION, 'N') === 'Y';
$apiUrl = Option::get($moduleId, ItCompanyChecker::API_URL_OPTION, ItCompanyChecker::DEFAULT_API_URL);
if ($settingsError !== '' && $postedApiUrl !== null) {
    $apiUrl = $postedApiUrl;
}
$checkQueryValue = (string)($checkQuery ?? '');
if ($useMock && $checkQueryValue === '') {
    $checkQueryValue = 'РОСТЕЛЕКОМ';
}
$formAction = htmlspecialcharsbx($APPLICATION->GetCurPage())
    . '?mid=' . urlencode($moduleId)
    . '&amp;lang=' . LANGUAGE_ID
    . '&amp;mid_menu=1';

$tabControl = new CAdminTabControl('myth21ItRegistryTabs', [
    [
        'DIV' => 'edit1',
        'TAB' => 'Настройки',
        'TITLE' => 'Источник данных реестра',
    ],
]);
?>
<form method="post" action="<?= $formAction ?>">
    <?= bitrix_sessid_post() ?>
    <?php $tabControl->Begin(); ?>
    <?php $tabControl->BeginNextTab(); ?>
    <tr>
        <td width="50%" class="adm-detail-content-cell-l">URL API реестра:</td>
        <td width="50%" class="adm-detail-content-cell-r">
            <input type="text"
                   name="NSI_SUGGEST_URL"
                   size="70"
                   value="<?= htmlspecialcharsbx($apiUrl) ?>"
                   <?= $rights < 'W' ? 'disabled' : '' ?>>
        </td>
    </tr>
    <tr>
        <td width="50%" class="adm-detail-content-cell-l"></td>
        <td width="50%" class="adm-detail-content-cell-r">
            <div class="adm-detail-hint">
                Допустимы только HTTPS-адреса, начинающиеся с https://www.gosuslugi.ru/api/nsi/.
            </div>
        </td>
    </tr>
    <?php $tabControl->End(); ?>
    <?php if ($rights >= 'W') { $tabControl->Buttons(); } ?>

<div class="adm-detail-block" style="max-width: 900px; margin-top: 24px;">
    <div class="adm-detail-title">Проверка IT-аккредитации организаций</div>
    <div class="adm-detail-content">
            <table class="adm-detail-content-table edit-table">
                <tr>
                    <td width="50%" class="adm-detail-content-cell-l">
                        <label for="itregistry-use-mock">Использовать тестовые данные:</label>
                    </td>
                    <td width="50%" class="adm-detail-content-cell-r">
                        <input type="hidden" name="USE_MOCK" value="N">
                        <input type="checkbox"
                               id="itregistry-use-mock"
                               name="USE_MOCK"
                               value="Y"
                                <?= $useMock ? 'checked' : '' ?>
                                <?= $rights < 'W' ? 'disabled' : '' ?>
                               onchange="var queryField = document.getElementById('itregistry-check-query'); if (queryField) { queryField.value = this.checked ? 'РОСТЕЛЕКОМ' : ''; }">
                    </td>
                </tr>
                <tr>
                    <td width="50%" class="adm-detail-content-cell-l">
                        <label for="itregistry-check-query">ИНН или название компании:</label>
                    </td>
                    <td width="50%" class="adm-detail-content-cell-r">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: nowrap;">
                            <input type="text"
                                   id="itregistry-check-query"
                                   name="check_query"
                                   size="50"
                                   maxlength="128"
                                   placeholder="Например: РОСТЕЛЕКОМ"
                                   style="flex: 1 1 auto; min-width: 0;"
                                   onkeydown="if (event.key === 'Enter') { event.preventDefault(); var button = document.getElementById('itregistry-check-submit'); if (button) { button.click(); } }"
                                   value="<?= htmlspecialcharsbx($checkQueryValue) ?>">
                            <input type="submit"
                                   id="itregistry-check-submit"
                                   name="check_registry"
                                   class="adm-btn"
                                   value="Проверить"
                                   style="flex: 0 0 auto;">
                        </div>
                    </td>
                </tr>
            </table>
        <?php if (($checkError ?? '') === 'empty'): ?>
            <div class="adm-info-message-wrap">
                <div class="adm-info-message-red">Введите ИНН или название компании.</div>
            </div>
        <?php elseif (($checkError ?? '') === 'short'): ?>
            <div class="adm-info-message-wrap">
                <div class="adm-info-message-red">Введите минимум 2 символа.</div>
            </div>
        <?php elseif (($checkError ?? '') === 'too_long'): ?>
            <div class="adm-info-message-wrap">
                <div class="adm-info-message-red">Введите не более 128 символов.</div>
            </div>
        <?php elseif (isset($checkResult)): ?>
            <?php
            $isApiUnavailable = ($checkResult['error'] ?? '') === 'api_unavailable';
            $matches = isset($checkResult['matches']) && is_array($checkResult['matches'])
                ? $checkResult['matches']
                : [];
            $resultName = (string)($checkResult['name'] ?? '');
            $resultInn = (string)($checkResult['inn'] ?? '');
            ?>
            <div class="adm-info-message-wrap">
                <div class="<?= !empty($checkResult['accredited']) ? 'adm-info-message-green' : 'adm-info-message-red' ?>">
                    <strong>
                        <?php if ($isApiUnavailable): ?>
                            Не удалось проверить компанию: API Госуслуг недоступен.
                        <?php elseif (!empty($checkResult['accredited']) && count($matches) > 1): ?>
                            В реестре найдено компаний: <?= count($matches) ?>.
                        <?php else: ?>
                            <?= !empty($checkResult['accredited'])
                                ? 'Компания входит в реестр аккредитованных ИТ-компаний.'
                                : 'Компания не входит в реестр аккредитованных ИТ-компаний.' ?>
                        <?php endif; ?>
                    </strong>
                    <?php if ($isApiUnavailable): ?>
                        <div>Проверьте доступность сервиса и настройки модуля.</div>
                    <?php elseif (!empty($checkResult['accredited']) && count($matches) > 1): ?>
                        <?php foreach ($matches as $match): ?>
                            <?php
                            $matchName = (string)($match['name'] ?? '');
                            $matchInn = (string)($match['inn'] ?? '');
                            ?>
                            <div style="margin-top: 8px; padding-top: 8px; border-top: 1px solid rgba(0, 0, 0, 0.12);">
                                <div>Название: <?= htmlspecialcharsbx($matchName !== '' ? $matchName : 'Не найдено') ?></div>
                                <div>ИНН: <?= htmlspecialcharsbx($matchInn !== '' ? $matchInn : 'Не найдено') ?></div>
                                <?php if (!empty($match['ogrn'])): ?>
                                    <div>ОГРН: <?= htmlspecialcharsbx((string)$match['ogrn']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($match['status'])): ?>
                                    <div>Статус: <?= htmlspecialcharsbx((string)$match['status']) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div>Название: <?= htmlspecialcharsbx($resultName !== '' ? $resultName : 'Не найдено') ?></div>
                        <div>ИНН: <?= htmlspecialcharsbx($resultInn !== '' ? $resultInn : 'Не найдено') ?></div>
                        <?php if (!empty($checkResult['ogrn'])): ?>
                            <div>ОГРН: <?= htmlspecialcharsbx((string)$checkResult['ogrn']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($checkResult['status'])): ?>
                            <div>Статус: <?= htmlspecialcharsbx((string)$checkResult['status']) ?></div>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if (!$isApiUnavailable && !empty($checkResult['mock'])): ?>
                        <div>Результат получен в демонстрационном режиме.</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
</form>
