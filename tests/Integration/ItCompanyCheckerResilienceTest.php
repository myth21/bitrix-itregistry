<?php

declare(strict_types=1);

namespace myth21\ITRegistry\Tests\Integration;

use Bitrix\Main\Config\Option;
use myth21\ITRegistry\ItCompanyChecker;

final class ItCompanyCheckerResilienceTest extends ItCompanyCheckerTestCase
{
    public function testHandlesMalformedJsonResponse(): void
    {
        self::api()->respond(200, '{"items": [');

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(1, self::api()->requestCount());
    }

    public function testHandlesUnexpectedItemsTypeInResponse(): void
    {
        self::respondJson(200, ['items' => 'not-an-array']);

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(1, self::api()->requestCount());
    }

    public function testHandlesApiErrorCodeInResponse(): void
    {
        self::respondJson(200, [
            'error' => ['code' => 42],
            'items' => [],
        ]);

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(1, self::api()->requestCount());
    }

    public function testHandlesApiErrorWithoutCodeInResponse(): void
    {
        self::respondJson(200, [
            'error' => ['message' => 'Internal API error'],
            'items' => [],
        ]);

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(1, self::api()->requestCount());
    }

    public function testHandlesNonNumericApiErrorCodeInResponse(): void
    {
        self::respondJson(200, [
            'error' => ['code' => 'error'],
            'items' => [],
        ]);

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(1, self::api()->requestCount());
    }

    public function testHandlesStringApiErrorInResponse(): void
    {
        self::respondJson(200, [
            'error' => 'Backend failure',
            'items' => [],
        ]);

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(1, self::api()->requestCount());
    }

    public function testTreatsZeroApiErrorCodeAsSuccess(): void
    {
        self::respondJson(200, [
            'error' => ['code' => 0],
            'items' => [],
        ]);

        self::assertSame([
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => 'not_found',
        ], ItCompanyChecker::check('7707049388'));
    }

    public function testTreatsNullApiErrorAsSuccess(): void
    {
        self::respondJson(200, [
            'error' => null,
            'items' => [],
        ]);

        self::assertSame([
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => 'not_found',
        ], ItCompanyChecker::check('7707049388'));
    }

    public function testReturnsApiUnavailableWhenItemsCannotBeParsed(): void
    {
        self::respondJson(200, [
            'items' => [
                null,
                'broken',
                123,
                [],
                ['attributeValues' => 'broken'],
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => ['unexpected' => 'value']],
                        'INN' => ['unexpected' => 'shape'],
                        'Status' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                    ],
                ],
            ],
        ]);

        $this->assertApiUnavailable(ItCompanyChecker::check('Ромашка'));
    }

    public function testDoesNotRetryClientErrorResponse(): void
    {
        self::api()->respond(404, 'Not Found', 'text/plain');

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(1, self::api()->requestCount());
    }

    public function testRetriesTooManyRequestsResponse(): void
    {
        self::api()->respond(429, 'Too Many Requests', 'text/plain');

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(2, self::api()->requestCount());
    }

    public function testRetriesAndReturnsApiUnavailableOnHttpServerError(): void
    {
        self::api()->respond(500, 'Internal Server Error');

        $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
        self::assertSame(2, self::api()->requestCount());
    }

    public function testDoesNotCallApiWhenConfiguredUrlIsUntrusted(): void
    {
        $previousApiUrl = Option::getRealValue(ItCompanyChecker::MODULE_ID, ItCompanyChecker::API_URL_OPTION);

        try {
            Option::set(
                ItCompanyChecker::MODULE_ID,
                ItCompanyChecker::API_URL_OPTION,
                'https://example.com/api/nsi/v1/dictionary/' . ItCompanyChecker::DICTIONARY_NAME
            );
            self::api()->clearRequests();

            $this->assertApiUnavailable(ItCompanyChecker::check('7707049388'));
            self::assertSame(0, self::api()->requestCount());
        } finally {
            Option::set(
                ItCompanyChecker::MODULE_ID,
                ItCompanyChecker::API_URL_OPTION,
                $previousApiUrl ?? self::api()->getApiUrl()
            );
        }
    }

    public function testReturnsNotFoundWhenOneItemParsedButDoesNotMatch(): void
    {
        // Некорректный ИНН не должен мешать разбору записи по названию и превращать ответ в api_unavailable.
        self::respondJson(200, [
            'items' => [
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Другая компания»'],
                        'INN' => ['asString' => ['nested' => 'value']],
                        'Status' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                    ],
                ],
            ],
        ]);

        self::assertSame([
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => 'not_found',
        ], ItCompanyChecker::check('Ромашка'));
    }

    private function assertApiUnavailable(array $result): void
    {
        self::assertSame([
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => 'api_unavailable',
        ], $result);
    }
}
