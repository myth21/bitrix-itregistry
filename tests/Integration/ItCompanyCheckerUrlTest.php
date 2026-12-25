<?php

declare(strict_types=1);

namespace myth21\ITRegistry\Tests\Integration;

use myth21\ITRegistry\ItCompanyChecker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ItCompanyCheckerUrlTest extends TestCase
{
    #[DataProvider('validUrls')]
    public function testAcceptsTrustedGosuslugiUrlsAndTestLocalhost(string $url): void
    {
        self::assertTrue(ItCompanyChecker::isValidApiUrl($url));
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsMalformedOrUnsupportedUrls(string $url): void
    {
        self::assertFalse(ItCompanyChecker::isValidApiUrl($url));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function validUrls(): array
    {
        return [
            'default api url' => [ItCompanyChecker::DEFAULT_API_URL],
            'trusted api base path' => ['https://www.gosuslugi.ru/api/nsi/'],
            'trusted api with default port' => ['https://www.gosuslugi.ru:443/api/nsi/v1/'],
            'localhost with port for integration tests' => ['http://127.0.0.1:8080/api/registry'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidUrls(): array
    {
        return [
            'empty' => [''],
            'whitespace only' => ['   '],
            'missing scheme' => ['example.com/api'],
            'ftp scheme' => ['ftp://example.com/api'],
            'http scheme' => ['http://www.gosuslugi.ru/api/nsi/v1/'],
            'javascript scheme' => ['javascript:alert(1)'],
            'file scheme' => ['file:///etc/passwd'],
            'missing host' => ['https:///api'],
            'host with space' => ['https://exa mple.com/api'],
            'line break inside url' => ["https://example.com/a\nb"],
            'port out of range' => ['https://example.com:70000/api'],
            'untrusted host' => ['https://example.com/api/nsi/v1/'],
            'lookalike host' => ['https://www.gosuslugi.ru.example.com/api/nsi/v1/'],
            'untrusted path' => ['https://www.gosuslugi.ru/api/nsi-evil/v1/'],
            'non-default port' => ['https://www.gosuslugi.ru:8443/api/nsi/v1/'],
        ];
    }
}
