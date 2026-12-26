<?php

declare(strict_types=1);

namespace Ochorocho\PhpCliDetector\Tests;

use Ochorocho\PhpCliDetector\CgiRuntime;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class CgiRuntimeTest extends TestCase
{
    #[Test]
    #[DataProvider('outputDataProvider')]
    public function stripHeadersReturnsBody(string $output, string $expected): void
    {
        self::assertSame($expected, CgiRuntime::stripHeaders($output));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function outputDataProvider(): array
    {
        return [
            'one header, LF' => ["Content-type: text/html\n\ncli", 'cli'],
            'one header, CRLF' => ["Content-type: text/html\r\n\r\ncli", 'cli'],
            'multiple headers, LF' => ["Content-type: text/html\nX-Powered-By: PHP/8.3.0\n\n8.3.0", '8.3.0'],
            'multiple headers, CRLF' => ["Content-type: text/html\r\nX-Powered-By: PHP/8.3.0\r\n\r\n8.3.0", '8.3.0'],
            'empty body' => ["Content-type: text/html\n\n", ''],
            'version only' => ['8.3.0', '8.3.0'],
            'multiple lines' => ["Installing packages\nDone", "Installing packages\nDone"],
            'empty' => ['', ''],
            'path' => ['/usr/bin/php', '/usr/bin/php'],
        ];
    }

    #[Test]
    public function wrapperScriptPassesArgumentsToTarget(): void
    {
        $directory = sys_get_temp_dir() . "/cgi runtime's test " . uniqid();
        mkdir($directory);
        $target = $directory . '/target.php';
        file_put_contents($target, '<?php echo json_encode([$argc, $argv, $_SERVER["argv"]]);');
        $argv = [$target, '--option=value', "it's"];
        $wrapper = CgiRuntime::createWrapperScript($target, $argv);

        try {
            $process = new Process(CgiRuntime::buildCommand('php', $wrapper));
            $process->mustRun();

            self::assertSame([3, $argv, $argv], json_decode($process->getOutput(), true));
        } finally {
            unlink($wrapper);
            unlink($target);
            rmdir($directory);
        }
    }

    #[Test]
    public function wrapperScriptIsOnlyAccessibleByOwner(): void
    {
        $wrapper = CgiRuntime::createWrapperScript('/path/to/script.php', []);

        try {
            self::assertSame(0600, fileperms($wrapper) & 0777);
        } finally {
            unlink($wrapper);
        }
    }

    #[Test]
    public function cleanEnvironmentOnlyRemovesRequestVariables(): void
    {
        $environment = [
            'PATH' => '/usr/bin',
            'HOME' => '/home/user',
            'COMPOSER_HOME' => '/tmp/composer',
            'SCRIPT_FILENAME' => '/var/www/index.php',
            'REQUEST_METHOD' => 'GET',
            'REDIRECT_STATUS' => '200',
            'HTTP_HOST' => 'example.com',
        ];

        self::assertSame([
            'SCRIPT_FILENAME' => false,
            'REQUEST_METHOD' => false,
            'REDIRECT_STATUS' => false,
            'HTTP_HOST' => false,
        ], CgiRuntime::getCleanEnvironment($environment));
    }

    #[Test]
    public function cleanEnvironmentKeepsEverythingOnCommandLine(): void
    {
        self::assertSame([], CgiRuntime::getCleanEnvironment());
    }
}
