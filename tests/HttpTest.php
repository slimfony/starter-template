<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Slimfony\Core\Kernel;
use Slimfony\Core\Log\RequestContext;
use Slimfony\Core\Observability\MetricsRegistry;
use Slimfony\Core\Observability\Storage;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The real configuration (config/services.php and config/routes.php), compiled by `slimfony warmup` as the image build
 * does, in a real Kernel as public/index.php boots it; only the metrics live in memory instead of APCu.
 * METRICS_TOKEN is set in phpunit.xml.dist.
 */
final class HttpTest extends TestCase
{
    private const string METRICS_TOKEN = 'test-metrics-token-0123456789';

    private static string $cacheDir = '';
    private Kernel $kernel;

    #[\Override]
    public static function setUpBeforeClass(): void
    {
        self::$cacheDir = sys_get_temp_dir() . '/app-test-cache-' . bin2hex(random_bytes(4));
        $root = \dirname(__DIR__);
        exec(implode(' ', array_map(escapeshellarg(...), [\PHP_BINARY, "$root/vendor/bin/slimfony", 'warmup', "$root/config/services.php", "$root/config/routes.php", self::$cacheDir])) . ' 2>&1', $output, $status);
        self::assertSame(0, $status, implode("\n", $output));
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        $files = glob(self::$cacheDir . '/*');
        array_map(unlink(...), false === $files ? [] : $files);
        rmdir(self::$cacheDir);
    }

    #[\Override]
    protected function setUp(): void
    {
        $storage = new class implements Storage {
            /** @var array<string, int> */
            private array $values = [];

            #[\Override]
            public function add(string $key, int $by): void
            {
                $this->values[$key] = ($this->values[$key] ?? 0) + $by;
            }

            #[\Override]
            public function set(string $key, int $value): void
            {
                $this->values[$key] = $value;
            }

            #[\Override]
            public function all(): array
            {
                return $this->values;
            }
        };

        $this->kernel = new Kernel(
            __DIR__ . '/../config/services.php',
            __DIR__ . '/../config/routes.php',
            cacheDir: self::$cacheDir,
            synthetic: [RequestContext::class => new RequestContext(), LoggerInterface::class => new NullLogger(), MetricsRegistry::class => new MetricsRegistry($storage)],
        );
    }

    private function get(string $path, string $authorization = ''): Response
    {
        $request = Request::create($path);
        if ('' !== $authorization) {
            $request->headers->set('Authorization', $authorization);
        }
        $response = $this->kernel->handle($request);
        $this->kernel->reset();

        return $response;
    }

    public function testHealthAndReadiness(): void
    {
        self::assertSame('ok', $this->get('/healthz')->getContent());
        self::assertSame('{"status":"ok"}', $this->get('/readyz')->getContent());
    }

    public function testHello(): void
    {
        $response = $this->get('/hello/world');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"message":"hello world"}', $response->getContent());
        self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        self::assertNotNull($response->headers->get('X-Request-Id'));
    }

    public function testAnUnknownPathIsAProblemResponse(): void
    {
        $response = $this->get('/nope');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    public function testMetricsNeedTheToken(): void
    {
        self::assertSame(401, $this->get('/metrics')->getStatusCode());
        self::assertSame(401, $this->get('/metrics', 'Bearer wrong-token-0123456789')->getStatusCode());

        $this->get('/hello/world');
        $response = $this->get('/metrics', 'Bearer ' . self::METRICS_TOKEN);

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('http_requests_total{method="GET",route="hello",status="200"} 1', (string) $response->getContent());
    }
}
