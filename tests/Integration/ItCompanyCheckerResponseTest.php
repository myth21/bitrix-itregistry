<?php

declare(strict_types=1);

namespace myth21\ITRegistry\Tests\Integration;

use myth21\ITRegistry\ItCompanyChecker;
use PHPUnit\Framework\Attributes\DataProvider;

final class ItCompanyCheckerResponseTest extends ItCompanyCheckerTestCase
{
    public function testProcessesAccreditedCompanyResponseForInn(): void
    {
        self::respondJson(200, [
            'items' => [
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ПАО «Ростелеком»'],
                        'INN' => ['asString' => '7707049388'],
                        'OGRN' => ['asString' => '1027700198767'],
                        'Status' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                    ],
                ],
            ],
        ]);

        self::assertSame([
            'found' => true,
            'accredited' => true,
            'name' => 'ПАО «Ростелеком»',
            'inn' => '7707049388',
            'ogrn' => '1027700198767',
            'status' => ItCompanyChecker::ACTIVE_STATUS,
            'matches' => [
                [
                    'name' => 'ПАО «Ростелеком»',
                    'inn' => '7707049388',
                    'ogrn' => '1027700198767',
                    'status' => ItCompanyChecker::ACTIVE_STATUS,
                ],
            ],
            'error' => '',
        ], ItCompanyChecker::check('7707049388'));
    }

    public function testFiltersInactiveAndUnrelatedCompaniesByName(): void
    {
        self::respondJson(200, [
            'items' => [
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка»'],
                        'INN' => ['asString' => '7700000001'],
                        'OGRN' => ['asString' => '1027700000001'],
                        'Status' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                    ],
                ],
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка Плюс»'],
                        'INN' => ['asString' => '7700000002'],
                        'Status' => ['asString' => 'Аннулирована'],
                    ],
                ],
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Василёк»'],
                        'INN' => ['asString' => '7700000003'],
                        'Status' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                    ],
                ],
            ],
        ]);

        $result = ItCompanyChecker::check('ООО Ромашка');

        self::assertTrue($result['found']);
        self::assertTrue($result['accredited']);
        self::assertSame('ООО «Ромашка»', $result['name']);
        self::assertSame('7700000001', $result['inn']);
        self::assertCount(1, $result['matches']);
        self::assertSame('ООО «Ромашка»', $result['matches'][0]['name']);
    }

    public function testReturnsAllActiveMatchesWithExactMatchFirst(): void
    {
        self::respondJson(200, [
            'items' => [
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка Плюс»'],
                        'INN' => ['asString' => '7700000002'],
                        'OGRN' => ['asString' => '1027700000002'],
                        'Status' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                    ],
                ],
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка»'],
                        'INN' => ['asString' => '7700000001'],
                        'OGRN' => ['asString' => '1027700000001'],
                        'Status' => ['asString' => ItCompanyChecker::ACTIVE_STATUS],
                    ],
                ],
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка»'],
                        'INN' => ['asString' => '7700000009'],
                        'Status' => ['asString' => 'Аннулирована'],
                    ],
                ],
            ],
        ]);

        $result = ItCompanyChecker::check('ООО Ромашка');

        self::assertTrue($result['found']);
        self::assertTrue($result['accredited']);
        self::assertSame('7700000001', $result['inn']);
        self::assertSame([
            'ООО «Ромашка»',
            'ООО «Ромашка Плюс»',
        ], array_column($result['matches'], 'name'));
    }

    public function testDoesNotTreatMissingOrEmptyStatusAsActive(): void
    {
        self::respondJson(200, [
            'items' => [
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка»'],
                        'INN' => ['asString' => '7700000001'],
                    ],
                ],
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка»'],
                        'INN' => ['asString' => '7700000002'],
                        'Status' => ['asString' => ''],
                    ],
                ],
                [
                    'attributeValues' => [
                        'Name_Organization' => ['asString' => 'ООО «Ромашка»'],
                        'INN' => ['asString' => '7700000003'],
                        'Status' => ['asString' => '   '],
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

    public function testReadsAttributesWhenAttributeValuesIsEmpty(): void
    {
        self::respondJson(200, [
            'items' => [
                [
                    'attributeValues' => [],
                    'attributes' => [
                        ['name' => 'Name_Organization', 'value' => ['asString' => 'ООО «Ромашка»']],
                        ['name' => 'INN', 'value' => ['asString' => '7700000001']],
                        ['name' => 'OGRN', 'value' => ['asString' => '1027700000001']],
                        ['name' => 'Status', 'value' => ['asString' => ItCompanyChecker::ACTIVE_STATUS]],
                    ],
                ],
            ],
        ]);

        $result = ItCompanyChecker::check('7700000001');

        self::assertTrue($result['found']);
        self::assertSame('ООО «Ромашка»', $result['name']);
        self::assertSame('1027700000001', $result['ogrn']);
    }

    public function testIgnoresMalformedAttributeNames(): void
    {
        self::respondJson(200, [
            'items' => [
                [
                    'attributes' => [
                        ['name' => ['broken'], 'value' => 'ignored'],
                        ['name' => 'Name_Organization', 'value' => ['asString' => 'ООО «Ромашка»']],
                        ['name' => 'INN', 'value' => ['asString' => '7700000001']],
                        ['name' => 'Status', 'value' => ['asString' => ItCompanyChecker::ACTIVE_STATUS]],
                    ],
                ],
            ],
        ]);

        $result = ItCompanyChecker::check('7700000001');

        self::assertTrue($result['found']);
        self::assertSame('ООО «Ромашка»', $result['name']);
    }

    #[DataProvider('hyphenatedQueries')]
    public function testFindsHyphenatedCompanyAndKeepsHyphenInFilter(string $query, string $expectedFilter): void
    {
        // Формат ответа максимально приближен к реальному ответу API НСИ.
        self::respondJson(200, [
            'error' => [
                'code' => 0,
                'message' => 'operation completed',
            ],
            'fieldErrors' => [],
            'total' => 1,
            'items' => [
                [
                    'value' => '77204',
                    'title' => 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "1С-БИТРИКС" 7717586110',
                    'attributes' => [
                        [
                            'name' => 'OGRN',
                            'type' => 'STRING',
                            'value' => [
                                'asString' => '5077746476209',
                                'value' => '5077746476209',
                                'typeOfValue' => 'STRING',
                            ],
                        ],
                        [
                            'name' => 'INN',
                            'type' => 'STRING',
                            'value' => [
                                'asString' => '7717586110',
                                'value' => '7717586110',
                                'typeOfValue' => 'STRING',
                            ],
                        ],
                        [
                            'name' => 'Name_Organization',
                            'type' => 'STRING',
                            'value' => [
                                'asString' => 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "1С-БИТРИКС"',
                                'value' => 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "1С-БИТРИКС"',
                                'typeOfValue' => 'STRING',
                            ],
                        ],
                        [
                            'name' => 'Status',
                            'type' => 'STRING',
                            'value' => [
                                'asString' => ItCompanyChecker::ACTIVE_STATUS,
                                'value' => ItCompanyChecker::ACTIVE_STATUS,
                                'typeOfValue' => 'STRING',
                            ],
                        ],
                    ],
                    'attributeValues' => [
                        'OGRN' => '5077746476209',
                        'Status' => ItCompanyChecker::ACTIVE_STATUS,
                        'Name_Organization' => 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "1С-БИТРИКС"',
                        'INN' => '7717586110',
                        'id' => '77204',
                    ],
                ],
            ],
        ]);

        $result = ItCompanyChecker::check($query);

        self::assertSame([
            'found' => true,
            'accredited' => true,
            'name' => 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "1С-БИТРИКС"',
            'inn' => '7717586110',
            'ogrn' => '5077746476209',
            'status' => ItCompanyChecker::ACTIVE_STATUS,
            'matches' => [
                [
                    'name' => 'ОБЩЕСТВО С ОГРАНИЧЕННОЙ ОТВЕТСТВЕННОСТЬЮ "1С-БИТРИКС"',
                    'inn' => '7717586110',
                    'ogrn' => '5077746476209',
                    'status' => ItCompanyChecker::ACTIVE_STATUS,
                ],
            ],
            'error' => '',
        ], $result);

        $payload = json_decode((string)self::api()->lastRequest()['body'], true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(
            $expectedFilter,
            $payload['filter']['union']['subs'][1]['simple']['value']['asString'] ?? null
        );
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function hyphenatedQueries(): array
    {
        return [
            'uppercase' => ['1С-БИТРИКС', '1С-БИТРИКС'],
            'mixed case' => ['1С-Битрикс', '1С-Битрикс'],
            'with legal form' => ['ООО 1С-БИТРИКС', '1С-БИТРИКС'],
            'quoted' => ['"1С-БИТРИКС"', '1С-БИТРИКС'],
        ];
    }

    public function testReturnsNotFoundWhenRegistryHasNoMatches(): void
    {
        self::respondJson(200, ['items' => []]);

        self::assertSame([
            'found' => false,
            'accredited' => false,
            'name' => '',
            'inn' => '',
            'error' => 'not_found',
        ], ItCompanyChecker::check('7707049388'));
    }
}
