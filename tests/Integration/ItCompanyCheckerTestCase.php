<?php

declare(strict_types=1);

namespace myth21\ITRegistry\Tests\Integration;

use Bitrix\Main\Config\Option;
use myth21\ITRegistry\ItCompanyChecker;
use myth21\ITRegistry\Tests\Support\FakeRegistryApi;
use PHPUnit\Framework\TestCase;
use RuntimeException;

abstract class ItCompanyCheckerTestCase extends TestCase
{
    protected static ?FakeRegistryApi $api = null;
    private static ?string $previousApiUrl = null;
    private static ?string $previousMock = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$previousApiUrl = Option::getRealValue(ItCompanyChecker::MODULE_ID, ItCompanyChecker::API_URL_OPTION);
        self::$previousMock = Option::getRealValue(ItCompanyChecker::MODULE_ID, ItCompanyChecker::MOCK_OPTION);

        self::$api = new FakeRegistryApi();
        self::$api->start();

        Option::set(ItCompanyChecker::MODULE_ID, ItCompanyChecker::API_URL_OPTION, self::$api->getApiUrl());
        Option::set(ItCompanyChecker::MODULE_ID, ItCompanyChecker::MOCK_OPTION, 'N');
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$api !== null) {
            self::$api->stop();
            self::$api = null;
        }

        self::restoreOption(ItCompanyChecker::API_URL_OPTION, self::$previousApiUrl);
        self::restoreOption(ItCompanyChecker::MOCK_OPTION, self::$previousMock);

        parent::tearDownAfterClass();
    }

    protected static function api(): FakeRegistryApi
    {
        if (self::$api === null) {
            throw new RuntimeException('Тестовый API не инициализирован.');
        }

        return self::$api;
    }

    protected static function respondJson(int $status, array $payload): void
    {
        self::api()->respondJson($status, $payload);
    }

    private static function restoreOption(string $name, ?string $value): void
    {
        if ($value === null) {
            Option::delete(ItCompanyChecker::MODULE_ID, ['name' => $name]);
            return;
        }

        Option::set(ItCompanyChecker::MODULE_ID, $name, $value);
    }
}
