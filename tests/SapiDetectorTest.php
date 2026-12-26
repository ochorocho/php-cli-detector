<?php

declare(strict_types=1);

namespace Ochorocho\PhpCliDetector\Tests;

use Ochorocho\PhpCliDetector\SapiDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SapiDetectorTest extends TestCase
{
    private ?string $fakeBinary = null;

    protected function tearDown(): void
    {
        if ($this->fakeBinary !== null) {
            unlink($this->fakeBinary);
            $this->fakeBinary = null;
        }
        parent::tearDown();
    }

    #[Test]
    public function detectReturnsCliForCliBinary(): void
    {
        self::assertSame('cli', (new SapiDetector())->detect('php'));
        self::assertFalse((new SapiDetector())->isCgi('php'));
    }

    #[Test]
    public function nonExistentBinaryIsUnknown(): void
    {
        self::assertNull((new SapiDetector())->detect('/nonexistent/path/to/php'));
        self::assertFalse((new SapiDetector())->isCgi('/nonexistent/path/to/php'));
    }

    #[Test]
    #[DataProvider('outputDataProvider')]
    public function detectParsesOutput(string $output, ?string $expectedSapi, bool $expectedCgi): void
    {
        $binary = $this->createFakeBinary($output);

        self::assertSame($expectedSapi, (new SapiDetector())->detect($binary));
        self::assertSame($expectedCgi, (new SapiDetector())->isCgi($binary));
    }

    /**
     * @return array<string, array{string, ?string, bool}>
     */
    public static function outputDataProvider(): array
    {
        return [
            'plain cgi' => ['cgi-fcgi', 'cgi-fcgi', true],
            'cgi with CRLF headers' => ['Content-type: text/html\r\n\r\ncgi-fcgi', 'cgi-fcgi', true],
            'cgi with LF headers' => ['Content-type: text/html\n\ncgi-fcgi', 'cgi-fcgi', true],
            'phpdbg' => ['phpdbg', 'phpdbg', false],
            'headers only' => ['Content-type: text/html\n\n', null, false],
            'not a SAPI name' => ['some other output', null, false],
        ];
    }

    private function createFakeBinary(string $output): string
    {
        $path = sys_get_temp_dir() . '/php-sapi-test-' . uniqid();
        file_put_contents($path, "#!/bin/sh\nprintf '" . $output . "'\n");
        chmod($path, 0755);

        return $this->fakeBinary = $path;
    }
}
