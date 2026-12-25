<?php

// Значения настроек модуля, используемые при первоначальной установке.
$myth21_itregistry_default_option = [
    // Отключаем тестовый режим: поиск выполняется через реальный API Госуслуг.
    'USE_MOCK' => 'N',

    // Адрес API НСИ для получения сведений из реестра аккредитованных IT-организаций.
    'NSI_SUGGEST_URL' => 'https://www.gosuslugi.ru/api/nsi/v1/dictionary/PGS_Accredited_IT_Organizations',
];