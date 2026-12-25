<?php

declare(strict_types=1);

namespace myth21\ITRegistry\Tests\Support;

use myth21\ITRegistry\ItCompanyChecker;
use RuntimeException;

final class FakeRegistryApi
{
    /** @var resource|null */
    private $process = null;

    private ?string $tempDir = null;
    private ?string $responseFile = null;
    private ?string $requestsFile = null;
    private ?string $baseUrl = null;
    private ?string $apiUrl = null;

    public function start(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/myth21-itregistry-test-' . bin2hex(random_bytes(6));
        if (!mkdir($this->tempDir, 0700, true) && !is_dir($this->tempDir)) {
            throw new RuntimeException('Не удалось создать временную директорию для теста.');
        }

        $this->responseFile = $this->tempDir . '/response.json';
        $this->requestsFile = $this->tempDir . '/requests.jsonl';

        $routerFile = $this->tempDir . '/router.php';
        file_put_contents($routerFile, self::routerScript());

        $port = self::findFreePort();
        $serverLog = $this->tempDir . '/server.log';
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $serverLog, 'a'],
            2 => ['file', $serverLog, 'a'],
        ];

        $this->process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, $routerFile],
            $descriptors,
            $pipes,
            $this->tempDir
        );

        if (!is_resource($this->process)) {
            $this->removeTempDir();
            throw new RuntimeException('Не удалось запустить тестовый HTTP-сервер.');
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        try {
            self::waitForServer($port, $serverLog);
        } catch (\Throwable $exception) {
            $this->stop();
            throw $exception;
        }

        $this->baseUrl = 'http://127.0.0.1:' . $port;
        $this->apiUrl = $this->baseUrl . '/api/nsi/v1/dictionary/' . ItCompanyChecker::DICTIONARY_NAME;

        $this->clearRequests();
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);

            $deadline = microtime(true) + 3.0;
            do {
                $status = proc_get_status($this->process);
                if (!is_array($status) || !$status['running']) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $deadline);

            $status = proc_get_status($this->process);
            if (is_array($status) && $status['running']) {
                proc_terminate($this->process, 9);
            }

            proc_close($this->process);
        }

        $this->process = null;
        $this->removeTempDir();
    }

    public function __destruct()
    {
        $this->stop();
    }

    public function getBaseUrl(): string
    {
        if ($this->baseUrl === null) {
            throw new RuntimeException('Тестовый HTTP-сервер ещё не запущен.');
        }

        return $this->baseUrl;
    }

    public function getApiUrl(): string
    {
        if ($this->apiUrl === null) {
            throw new RuntimeException('Тестовый HTTP-сервер ещё не запущен.');
        }

        return $this->apiUrl;
    }

    public function respond(int $status, string $body, string $contentType = 'application/json'): void
    {
        if ($this->responseFile === null) {
            throw new RuntimeException('Тестовый HTTP-сервер ещё не запущен.');
        }

        $response = json_encode([
            'status' => $status,
            'content_type' => $contentType,
            'body' => $body,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        file_put_contents($this->responseFile, $response, LOCK_EX);
        $this->clearRequests();
    }

    public function respondJson(int $status, array $payload): void
    {
        $this->respond($status, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function clearRequests(): void
    {
        if ($this->requestsFile !== null) {
            @unlink($this->requestsFile);
        }
    }

    public function requestCount(): int
    {
        if ($this->requestsFile === null || !is_file($this->requestsFile)) {
            return 0;
        }

        $lines = file($this->requestsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return is_array($lines) ? count($lines) : 0;
    }

    /**
     * @return array{method: string, uri: string, headers: array<string, string>, body: string}
     */
    public function lastRequest(): array
    {
        if ($this->requestsFile === null || !is_file($this->requestsFile)) {
            throw new RuntimeException('Модуль не отправил HTTP-запрос.');
        }

        $lines = file($this->requestsFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!is_array($lines) || $lines === []) {
            throw new RuntimeException('Модуль не отправил HTTP-запрос.');
        }

        $request = json_decode((string)end($lines), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($request)) {
            throw new RuntimeException('Не удалось разобрать сохранённый HTTP-запрос.');
        }

        return $request;
    }

    private static function routerScript(): string
    {
        return <<<'PHP'
<?php

$directory = __DIR__;

$headers = [];
if (function_exists('getallheaders')) {
    foreach (getallheaders() as $name => $value) {
        $headers[strtolower((string)$name)] = (string)$value;
    }
}

$request = [
    'method' => $_SERVER['REQUEST_METHOD'] ?? '',
    'uri' => $_SERVER['REQUEST_URI'] ?? '',
    'headers' => $headers,
    'body' => file_get_contents('php://input'),
];
file_put_contents(
    $directory . '/requests.jsonl',
    json_encode($request, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
    FILE_APPEND | LOCK_EX
);

$response = json_decode((string)file_get_contents($directory . '/response.json'), true);
if (!is_array($response)) {
    http_response_code(500);
    header('Content-Type: text/plain');
    echo 'Broken response configuration';
    return;
}

http_response_code((int)($response['status'] ?? 200));
header('Content-Type: ' . (string)($response['content_type'] ?? 'application/json'));
echo (string)($response['body'] ?? '');
PHP;
    }

    private static function findFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        if (!is_resource($socket)) {
            throw new RuntimeException('Не удалось выделить свободный порт: ' . $errorMessage);
        }

        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $separatorPosition = strrpos((string)$address, ':');
        if ($separatorPosition === false) {
            throw new RuntimeException('Не удалось определить номер свободного порта.');
        }

        return (int)substr((string)$address, $separatorPosition + 1);
    }

    private static function waitForServer(int $port, string $logFile): void
    {
        $deadline = microtime(true) + 5.0;

        do {
            $connection = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.1);
            if (is_resource($connection)) {
                fclose($connection);
                return;
            }
            usleep(50000);
        } while (microtime(true) < $deadline);

        $log = is_file($logFile) ? (string)file_get_contents($logFile) : '';
        throw new RuntimeException('Тестовый HTTP-сервер не запустился: ' . $log);
    }

    private function removeTempDir(): void
    {
        if ($this->tempDir === null || !is_dir($this->tempDir)) {
            return;
        }

        foreach (glob($this->tempDir . '/*') ?: [] as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
        @rmdir($this->tempDir);
        $this->tempDir = null;
    }
}
