<?php

declare(strict_types=1);

namespace myth21\ITRegistry\Tests\Integration;

use myth21\ITRegistry\ItCompanyChecker;
use PHPUnit\Framework\Attributes\DataProvider;

final class ItCompanyCheckerRequestTest extends ItCompanyCheckerTestCase
{
    public function testSendsInnFilterToConfiguredEndpoint(): void
    {
        self::respondJson(200, ['items' => []]);

        ItCompanyChecker::check('7707049388');

        $request = self::api()->lastRequest();
        self::assertSame('POST', $request['method']);
        self::assertSame(
            '/api/nsi/v1/dictionary/' . ItCompanyChecker::DICTIONARY_NAME,
            parse_url((string)$request['uri'], PHP_URL_PATH)
        );
        self::assertStringContainsString('application/json', (string)($request['headers']['content-type'] ?? ''));
        self::assertSame(self::api()->getBaseUrl(), $request['headers']['origin'] ?? null);
        self::assertSame(self::api()->getBaseUrl() . '/itorgs', $request['headers']['referer'] ?? null);

        $payload = json_decode((string)$request['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([
            'treeFiltering' => 'ONELEVEL',
            'pageNum' => 1,
            'pageSize' => 255,
            'parentRefItemValue' => '',
            'selectAttributes' => ['*'],
            'filter' => [
                'union' => [
                    'unionKind' => 'AND',
                    'subs' => [
                        [
                            'simple' => [
                                'attributeName' => 'Status',
                                'condition' => 'EQUALS',
                                'value' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                            ],
                        ],
                        [
                            'simple' => [
                                'attributeName' => 'INN',
                                'condition' => 'EQUALS',
                                'value' => ['asString' => '7707049388'],
                            ],
                        ],
                    ],
                ],
            ],
        ], $payload);
    }

    public function testSendsNameContainsFilterWithoutLegalForm(): void
    {
        self::respondJson(200, ['items' => []]);

        ItCompanyChecker::check('ООО Ромашка');

        $request = self::api()->lastRequest();
        $payload = json_decode((string)$request['body'], true, 512, JSON_THROW_ON_ERROR);
        $subs = $payload['filter']['union']['subs'] ?? [];

        self::assertCount(2, $subs);
        self::assertSame([
            'simple' => [
                'attributeName' => 'Status',
                'condition' => 'EQUALS',
                'value' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
            ],
        ], $subs[0]);
        self::assertSame([
            'simple' => [
                'attributeName' => 'Name_Organization',
                'condition' => 'CONTAINS',
                'value' => ['asString' => 'Ромашка'],
            ],
        ], $subs[1]);
        self::assertSame(1, self::api()->requestCount());
    }

    #[DataProvider('nameQueries')]
    public function testNormalizesNameQueryConsistently(string $query, string $expected): void
    {
        self::respondJson(200, ['items' => []]);

        ItCompanyChecker::check($query);

        $payload = json_decode((string)self::api()->lastRequest()['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(
            $expected,
            $payload['filter']['union']['subs'][1]['simple']['value']['asString'] ?? null
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function nameQueries(): array
    {
        return [
            'quoted legal form' => ['"ООО Ромашка"', 'Ромашка'],
            'yo and punctuation' => ['ООО «Ромашёв-Плюс»', 'Ромашев-Плюс'],
            'extra spaces' => ['  ООО   Ромашка  ', 'Ромашка'],
            'hyphenated name' => ['1С-БИТРИКС', '1С-БИТРИКС'],
            'hyphenated mixed case' => ['1С-Битрикс', '1С-Битрикс'],
            'hyphenated with legal form' => ['ООО 1С-БИТРИКС', '1С-БИТРИКС'],
            'quoted hyphenated name' => ['"1С-БИТРИКС"', '1С-БИТРИКС'],
        ];
    }

    public function testDoesNotSendRequestForEmptyQuery(): void
    {
        self::api()->clearRequests();

        $result = ItCompanyChecker::check('   ');

        self::assertSame([
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => 'empty',
        ], $result);
        self::assertSame(0, self::api()->requestCount());
    }
}
