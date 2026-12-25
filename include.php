<?php

// Регистрируем классы модуля в автозагрузчике Битрикс.
\Bitrix\Main\Loader::registerAutoLoadClasses('myth21.itregistry', [
    // Класс проверки организаций по реестру аккредитованных IT-компаний.
    'myth21\ITRegistry\ItCompanyChecker' => 'lib/ItCompanyChecker.php',
]);