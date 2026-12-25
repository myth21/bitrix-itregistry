<?php

namespace myth21\ITRegistry;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Web\HttpClient;
use JsonException;

final class ItCompanyChecker
{
    public const MODULE_ID = 'myth21.itregistry';
    public const API_URL_OPTION = 'NSI_SUGGEST_URL';
    public const MOCK_OPTION = 'USE_MOCK';
    public const DICTIONARY_NAME = 'PGS_Accredited_IT_Organizations';
    public const ACTIVE_STATUS = 'Действует';
    public const DEFAULT_API_URL = 'https://www.gosuslugi.ru/api/nsi/v1/dictionary/PGS_Accredited_IT_Organizations';

    // Юридические формы, которые удаляются при нормализации и подготовке поискового запроса.
    private const LEGAL_FORMS =
        'общество\s+с\s+ограниченной\s+ответственностью'
        . '|акционерное\s+общество'
        . '|публичное\s+акционерное\s+общество'
        . '|закрытое\s+акционерное\s+общество'
        . '|ооо|оао|зао|пао|ао';

    public static function check(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return self::emptyResult('empty');
        }

        // Тестовый режим позволяет проверять модуль без обращения к Госуслугам.
        $useMock = Option::get(self::MODULE_ID, self::MOCK_OPTION, 'N') === 'Y';

        if ($useMock) {
            return self::mockCheck($query);
        }

        $apiUrl = trim((string)Option::get(self::MODULE_ID, self::API_URL_OPTION, self::DEFAULT_API_URL));

        return self::checkApi($query, $apiUrl);
    }

    public static function isValidApiUrl(string $apiUrl): bool
    {
        $apiUrl = trim($apiUrl);

        // Пробельные и управляющие символы могут использоваться для подмены или некорректной интерпретации URL.
        if ($apiUrl === '' || preg_match('/[\x00-\x20\x7f]/', $apiUrl)) {
            return false;
        }

        $parts = parse_url($apiUrl);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string)($parts['scheme'] ?? ''));
        $host = strtolower((string)($parts['host'] ?? ''));

        // Запрещаем URL с авторизационными данными и fragment-частью.
        if ($host === '' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return false;
        }

        if (isset($parts['port']) && ((int)$parts['port'] < 1 || (int)$parts['port'] > 65535)) {
            return false;
        }

        // Дополнительная проверка корректности URL средствами PHP.
        if (filter_var($apiUrl, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        // Интеграционные тесты используют локальный HTTP-сервер вместо реального API.
        // В обычном режиме такие адреса не допускаются.
        if (
            defined('MYTH21_ITREGISTRY_TEST_MODE')
            && MYTH21_ITREGISTRY_TEST_MODE === true
            && $scheme === 'http'
            && in_array($host, ['127.0.0.1', 'localhost'], true)
        ) {
            return true;
        }

        $path = (string)($parts['path'] ?? '');

        // В production разрешён только HTTPS-адрес Госуслуг с путём API НСИ.
        return $scheme === 'https'
            && $host === 'www.gosuslugi.ru'
            && (!isset($parts['port']) || (int)$parts['port'] === 443)
            && strncmp($path, '/api/nsi/', strlen('/api/nsi/')) === 0;
    }

    private static function checkApi(string $query, string $apiUrl): array
    {
        $endpoint = self::resolveEndpoint($apiUrl);

        if (!self::isValidApiUrl($endpoint)) {
            return self::apiUnavailable();
        }

        // ИНН ищется по точному совпадению, название организации — по частичному.
        $isInn = self::isInn($query);

        // Формируем условия фильтрации справочника.
        // Первое условие всегда исключает организации с неактивным статусом.
        $subs = [
            [
                'simple' => [
                    'attributeName' => 'Status',
                    'condition' => 'EQUALS',
                    'value' => ['asString' => self::ACTIVE_STATUS],
                ],
            ],
        ];

        if ($isInn) {
            $subs[] = [
                'simple' => [
                    'attributeName' => 'INN',
                    'condition' => 'EQUALS',
                    'value' => ['asString' => $query],
                ],
            ];
        } else {
            $subs[] = [
                'simple' => [
                    'attributeName' => 'Name_Organization',
                    'condition' => 'CONTAINS',
                    // Убираем организационно-правовую форму и внешние кавычки из поисковой строки.
                    'value' => ['asString' => self::prepareNameSearch($query)],
                ],
            ];
        }

        // Параметры запроса к API НСИ.
        $payload = [
            'treeFiltering' => 'ONELEVEL',
            'pageNum' => 1,
            'pageSize' => 255,
            'parentRefItemValue' => '',
            'selectAttributes' => ['*'],
            'filter' => [
                'union' => [
                    'unionKind' => 'AND',
                    'subs' => $subs,
                ],
            ],
        ];

        try {
            // Origin и Referer формируются на основании адреса API.
            $origin = self::getOrigin($endpoint);
            $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

            $response = false;
            $status = 0;

            // Делаем не более двух попыток при сетевых ошибках и временных сбоях сервера.
            for ($attempt = 0; $attempt < 2; $attempt++) {
                $http = new HttpClient([
                    'socketTimeout' => 10,
                    'streamTimeout' => 15,
                ]);

                $http->setHeader('Accept', 'application/json, text/plain, */*');
                $http->setHeader('Content-Type', 'application/json');
                $http->setHeader('Origin', $origin);
                $http->setHeader('Referer', $origin . '/itorgs');
                $http->setHeader('User-Agent', 'Mozilla/5.0 (compatible; Bitrix IT Registry Module/1.1)');

                try {
                    $response = $http->post($endpoint, $body);
                    $status = (int)$http->getStatus();
                } catch (\Throwable $exception) {
                    // Исключение HTTP-клиента считаем сетевой ошибкой и пробуем ещё раз.
                    $response = false;
                    $status = 0;
                }

                // Успешный HTTP-ответ — дальнейшие попытки не нужны.
                if ($response !== false && $status >= 200 && $status < 300) {
                    break;
                }

                // Повторяем только сетевые ошибки, 429 и 5xx; клиентские 4xx не повторяем.
                $isRetryable = $response === false
                    || $status === 0
                    || $status === 429
                    || $status >= 500;

                if (!$isRetryable) {
                    break;
                }

                // Небольшая задержка перед повторным запросом.
                if ($attempt === 0) {
                    usleep(250000);
                }
            }

            // Ошибка соединения или HTTP-статус вне диапазона 2xx.
            if ($response === false || $status < 200 || $status >= 300) {
                return self::apiUnavailable();
            }

            // JSON_THROW_ON_ERROR позволяет обработать некорректный JSON через исключение.
            $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);

            // Проверяем структуру ответа и наличие массива элементов справочника.
            if (
                !is_array($decoded)
                || self::hasApiError($decoded)
                || !isset($decoded['items'])
                || !is_array($decoded['items'])
            ) {
                return self::apiUnavailable();
            }

            // Дополнительно проверяем совпадения на стороне модуля.
            $parsedItems = 0;
            $matches = self::findMatches($decoded['items'], $query, $isInn, $parsedItems);

            if ($matches === []) {
                // Непустой список без единой распознанной записи означает несовместимый формат ответа,
                // а не отсутствие компании в реестре.
                if ($decoded['items'] !== [] && $parsedItems === 0) {
                    return self::apiUnavailable();
                }

                return self::emptyResult('not_found');
            }

            // Первым элементом списка считается наиболее точное совпадение.
            $primary = $matches[0];

            return [
                'found' => true,
                'accredited' => true,
                'name' => $primary['name'],
                'inn' => $primary['inn'],
                'ogrn' => $primary['ogrn'],
                'status' => $primary['status'],
                'matches' => $matches,
                'error' => '',
            ];
        } catch (JsonException $exception) {
            // Ошибка кодирования запроса или декодирования ответа API.
            return self::apiUnavailable();
        }
    }

    /**
     * @param array<int, mixed> $items
     * @param int $parsedItems Количество записей, которые удалось привести к внутренней структуре.
     * @return array<int, array{name: string, inn: string, ogrn: string, status: string}>
     */
    private static function findMatches(array $items, string $query, bool $isInn, int &$parsedItems): array
    {
        $parsedItems = 0;
        $normalizedQuery = self::normalize($query);

        // Точные совпадения храним отдельно, чтобы показывать их раньше частичных.
        $exactMatches = [];
        $otherMatches = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            // Приводим элемент справочника к единой структуре независимо от формата API.
            $data = self::extractItem($item);

            if ($data['name'] === '' && $data['inn'] === '') {
                continue;
            }

            $parsedItems++;

            // Оставляем только записи со статусом «Действует».
            // Пустой или отсутствующий статус не считается подтверждением аккредитации.
            if (
                $data['status'] === ''
                || self::normalize($data['status']) !== self::normalize(self::ACTIVE_STATUS)
            ) {
                continue;
            }

            $isExact = false;

            if ($isInn) {
                // Для ИНН допускается только полное совпадение.
                if ($data['inn'] !== $query) {
                    continue;
                }

                $isExact = true;
            } else {
                if ($data['name'] === '') {
                    continue;
                }

                $normalizedName = self::normalize($data['name']);

                // Сначала проверяем полное совпадение нормализованных названий.
                $isExact = $normalizedQuery !== '' && $normalizedName === $normalizedQuery;

                // Если полного совпадения нет, допускаем вхождение поисковой строки в название.
                $isContains = $normalizedQuery !== ''
                    && (
                        mb_stripos($data['name'], $query, 0, 'UTF-8') !== false
                        || mb_stripos($normalizedName, $normalizedQuery, 0, 'UTF-8') !== false
                    );

                if (!$isExact && !$isContains) {
                    continue;
                }
            }

            // ИНН используется как ключ уникальности; если его нет — используется название.
            $key = mb_strtolower($data['inn'] !== '' ? $data['inn'] : $data['name'], 'UTF-8');

            if ($isExact) {
                $exactMatches[$key] = $data;
            } else {
                $otherMatches[$key] = $data;
            }
        }

        // Объединяем результаты, сохраняя приоритет точных совпадений.
        return array_values(array_merge($exactMatches, $otherMatches));
    }

    /**
     * @param array<string, mixed> $item
     * @return array{name: string, inn: string, ogrn: string, status: string}
     */
    private static function extractItem(array $item): array
    {
        $attributes = [];

        // API может возвращать атрибуты в одном из двух форматов.
        if (isset($item['attributeValues']) && is_array($item['attributeValues'])) {
            $attributes = $item['attributeValues'];
        }

        if (isset($item['attributes']) && is_array($item['attributes'])) {
            // Во втором формате каждый атрибут представлен отдельным объектом с name и value.
            // Дополняем отсутствующие поля, если attributeValues пуст или неполон.
            foreach ($item['attributes'] as $attribute) {
                if (
                    !is_array($attribute)
                    || !isset($attribute['name'])
                    || (!is_string($attribute['name']) && !is_int($attribute['name']))
                ) {
                    continue;
                }

                $name = (string)$attribute['name'];
                if (!array_key_exists($name, $attributes)) {
                    $attributes[$name] = $attribute['value'] ?? '';
                }
            }
        }

        // Извлекаем нужные поля и приводим значения к строкам.
        $name = self::stringify($attributes['Name_Organization'] ?? '');
        $inn = self::stringify($attributes['INN'] ?? '');
        $ogrn = self::stringify($attributes['OGRN'] ?? '');
        $status = self::stringify($attributes['Status'] ?? '');

        // Резервный вариант: некоторые ответы могут содержать данные непосредственно в полях элемента.
        if ($name === '') {
            $name = self::stringify($item['name'] ?? '');

            if ($name === '' && isset($item['fullname'])) {
                $name = self::stringify($item['fullname']);

                // В некоторых форматах ИНН добавлен в конец полного названия через запятую.
                $name = trim((string)preg_replace('/,\s*ИНН\s*[—\x{2013}-]?\s*\d+$/u', '', $name));
            }
        }

        if ($inn === '') {
            $inn = self::stringify($item['inn'] ?? '');
        }

        return [
            'name' => $name,
            'inn' => $inn,
            'ogrn' => $ogrn,
            'status' => $status,
        ];
    }

    /**
     * @param mixed $value
     */
    private static function stringify($value): string
    {
        // Простые скалярные значения сразу приводим к строке.
        if (is_string($value) || is_int($value) || is_float($value)) {
            return trim((string)$value);
        }

        if (is_array($value)) {
            // Вложенные значения API могут содержать строку в ключе asString или value.
            foreach (['asString', 'value'] as $key) {
                if (
                    isset($value[$key])
                    && (is_string($value[$key]) || is_int($value[$key]) || is_float($value[$key]))
                ) {
                    return trim((string)$value[$key]);
                }
            }
        }

        // Неизвестные форматы значений не преобразуем в строку автоматически.
        return '';
    }

    private static function resolveEndpoint(string $apiUrl): string
    {
        $apiUrl = trim($apiUrl);

        if ($apiUrl === '') {
            return self::DEFAULT_API_URL;
        }

        // Старый тестовый адрес из первой версии модуля заменяем актуальным endpoint.
        if (stripos($apiUrl, 'pgu-dev2-fed.test.gosuslugi.ru') !== false) {
            return self::DEFAULT_API_URL;
        }

        $parts = parse_url($apiUrl);
        if ($parts === false || empty($parts['host'])) {
            return $apiUrl;
        }

        $path = rtrim((string)($parts['path'] ?? ''), '/');

        // Если URL уже указывает на нужный справочник, оставляем его без изменений.
        if (stripos($path, self::DICTIONARY_NAME) !== false) {
            return $apiUrl;
        }

        $scheme = ($parts['scheme'] ?? 'https') . '://';
        $host = $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        // Поддерживаем старый формат адреса API nsi-suggest.
        if (preg_match('#^(.*)/api/nsi-suggest(?:/.*)?$#i', $path, $matches)) {
            return $scheme . $host . $matches[1] . '/api/nsi/v1/dictionary/' . self::DICTIONARY_NAME;
        }

        // Поддерживаем базовый адрес API НСИ без указания конкретного справочника.
        if (preg_match('#^(.*)/api/nsi(?:/v\d+)?$#i', $path, $matches)) {
            return $scheme . $host . $matches[1] . '/api/nsi/v1/dictionary/' . self::DICTIONARY_NAME;
        }

        return $apiUrl;
    }

    private static function hasApiError(array $decoded): bool
    {
        if (!array_key_exists('error', $decoded)) {
            return false;
        }

        $error = $decoded['error'];

        if ($error === null || $error === false || $error === '' || $error === []) {
            return false;
        }

        if (is_int($error) || is_float($error)) {
            return (float)$error !== 0.0;
        }

        if (is_string($error)) {
            return trim($error) !== '';
        }

        if (!is_array($error)) {
            return true;
        }

        if (array_key_exists('code', $error)) {
            $code = $error['code'];

            if (is_int($code)) {
                return $code !== 0;
            }

            if (is_string($code)) {
                $code = trim($code);

                return $code === ''
                    || preg_match('/^-?\d+$/', $code) !== 1
                    || (int)$code !== 0;
            }

            return true;
        }

        return true;
    }

    private static function getOrigin(string $endpoint): string
    {
        $parts = parse_url($endpoint);

        if ($parts === false || empty($parts['host'])) {
            return 'https://www.gosuslugi.ru';
        }

        // Origin содержит только схему, хост и при необходимости порт, без пути API.
        $origin = ($parts['scheme'] ?? 'https') . '://' . $parts['host'];

        if (isset($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }

        return $origin;
    }

    private static function prepareNameSearch(string $query): string
    {
        // Приводим букву «ё» к «е» как при локальном сравнении названий.
        $search = str_replace(['ё', 'Ё'], ['е', 'Е'], trim($query));

        // Убираем кавычки и лишние пробелы, но сохраняем дефисы и другие значимые
        // знаки: API ищет вхождение по исходному названию организации.
        $search = preg_replace('/[\s"\'«»“”„`]+/u', ' ', $search) ?? $search;
        $search = trim($search);

        // Убираем организационно-правовую форму в начале строки, чтобы расширить поиск по названию.
        $search = preg_replace(
            '/^(?:' . self::LEGAL_FORMS . ')\s+/iu',
            '',
            $search
        ) ?? $search;

        // Если после очистки строка оказалась пустой, используем исходный запрос.
        return $search !== '' ? trim($search) : trim($query);
    }

    private static function isInn(string $query): bool
    {
        // ИНН состоит из 10 или 12 цифр.
        return (bool)preg_match('/^\d{10,12}$/', $query);
    }

    private static function apiUnavailable(): array
    {
        // Единый формат результата при недоступности API или некорректном ответе.
        return [
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => 'api_unavailable',
        ];
    }

    private static function emptyResult(string $error = ''): array
    {
        // Единый формат результата, когда организация не найдена или запрос пустой.
        return [
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => $error,
        ];
    }

    private static function mockCheck(string $query): array
    {
        // Набор тестовых организаций для проверки интерфейса без реального API.
        $companies = [
            [
                'name' => 'ООО «Ростелеком Информационные Технологии»',
                'inn' => '1234567890',
                'ogrn' => '1234567890123',
                'status' => self::ACTIVE_STATUS,
            ],
            [
                'name' => 'ООО «Ростелеком-Цифровые Регионы»',
                'inn' => '9876543210',
                'ogrn' => '9876543210987',
                'status' => self::ACTIVE_STATUS,
            ],
            [
                'name' => 'ПАО «Ростелеком»',
                'inn' => '1212121212',
                'ogrn' => '2121212121212',
                'status' => 'Аннулирована',
            ],
        ];

        $isInn = self::isInn(trim($query));
        $normalizedQuery = self::normalize($query);
        $exactMatches = [];
        $otherMatches = [];

        foreach ($companies as $company) {
            // В тестовом режиме также исключаем записи с неактивным статусом.
            if (self::normalize($company['status']) !== self::normalize(self::ACTIVE_STATUS)) {
                continue;
            }

            $isExact = false;

            if ($isInn) {
                if ($company['inn'] !== trim($query)) {
                    continue;
                }

                $isExact = true;
            } else {
                $normalizedName = self::normalize($company['name']);
                $isExact = $normalizedQuery !== '' && $normalizedName === $normalizedQuery;

                $isContains = $normalizedQuery !== ''
                    && (
                        mb_stripos($company['name'], $query, 0, 'UTF-8') !== false
                        || mb_stripos($normalizedName, $normalizedQuery, 0, 'UTF-8') !== false
                    );

                if (!$isExact && !$isContains) {
                    continue;
                }
            }

            if ($isExact) {
                $exactMatches[] = $company;
            } else {
                $otherMatches[] = $company;
            }
        }

        // Точные совпадения выводятся раньше частичных, как и при поиске через API.
        $matches = array_merge($exactMatches, $otherMatches);

        if ($matches === []) {
            return [
                'found' => false,
                'accredited' => false,
                'name' => '',
                'inn' => '',
                'error' => 'not_found',
                'mock' => true,
            ];
        }

        $primary = $matches[0];

        return [
            'found' => true,
            'accredited' => true,
            'name' => $primary['name'],
            'inn' => $primary['inn'],
            'ogrn' => $primary['ogrn'],
            'status' => $primary['status'],
            'matches' => $matches,
            'error' => '',
            'mock' => true,
        ];
    }

    private static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');

        // Приводим варианты написания к единому виду:
        // ё заменяем на е, кавычки удаляем, чтобы они не влияли на сравнение.
        $value = str_replace(
            ['ё', '«', '»', '"', '“', '”', '„', "'", '`'],
            ['е', ' ', ' ', ' ', ' ', ' ', ' ', ' ', ' '],
            $value
        );

        // Удаляем организационно-правовую форму, знаки препинания и лишние пробелы.
        $value = preg_replace('/\b(?:' . self::LEGAL_FORMS . ')\b/iu', ' ', $value) ?? $value;
        $value = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }
}