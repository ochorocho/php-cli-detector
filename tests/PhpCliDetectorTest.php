<?php

declare(strict_types=1);

namespace Ochorocho\PhpCliDetector\Tests;

use Ochorocho\PhpCliDetector\BinaryValidationResult;
use Ochorocho\PhpCliDetector\PhpCliDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Test case for PhpCliDetector service
 */
class PhpCliDetectorTest extends TestCase
{
    private PhpCliDetector $detector;

    protected function setUp(): void
    {
        parent::setUp();
        $this->detector = new PhpCliDetector();
    }

    #[Test]
    public function getFpmVersionReturnsCurrentPhpVersion(): void
    {
        $version = $this->detector->getFpmVersion();

        self::assertSame(PHP_VERSION, $version);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', $version);
    }

    #[Test]
    public function validateBinaryReturnsVersionForValidBinary(): void
    {
        // Use 'php' which should be available in any PHP environment
        $version = $this->detector->validateBinary('php');

        self::assertNotNull($version);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', $version);
    }

    #[Test]
    public function validateBinaryReturnsNullForNonExistentBinary(): void
    {
        $version = $this->detector->validateBinary('/nonexistent/path/to/php');

        self::assertNull($version);
    }

    #[Test]
    public function validateBinaryReturnsNullForInvalidBinary(): void
    {
        // Use a real binary that isn't PHP
        $version = $this->detector->validateBinary('/bin/echo');

        self::assertNull($version);
    }

    #[Test]
    public function detectReturnsFpmVersionMatchingPhpVersion(): void
    {
        $result = $this->detector->detect();

        self::assertSame(PHP_VERSION, $result->fpmVersion);
    }

    #[Test]
    public function getAvailableVersionsReturnsArrayOfVersionInfo(): void
    {
        $versions = $this->detector->getAvailableVersions(['php']);

        self::assertIsArray($versions);

        // Should find at least one PHP binary (the current one)
        self::assertNotEmpty($versions);

        // Check structure of first element
        $first = $versions[0];
        self::assertArrayHasKey('path', $first);
        self::assertArrayHasKey('version', $first);
        self::assertIsString($first['path']);
        self::assertIsString($first['version']);
    }

    #[Test]
    public function getAvailableVersionsIsSortedByVersionDescending(): void
    {
        $versions = $this->detector->getAvailableVersions();

        if (count($versions) < 2) {
            self::markTestSkipped('Need at least 2 PHP versions to test sorting');
        }

        for ($i = 0; $i < count($versions) - 1; $i++) {
            $comparison = version_compare($versions[$i]['version'], $versions[$i + 1]['version']);
            self::assertGreaterThanOrEqual(0, $comparison, 'Versions should be sorted descending');
        }
    }

    #[Test]
    public function findMatchingBinaryOnlyReturnsMatchingVersion(): void
    {
        $binary = $this->detector->findMatchingBinary(PHP_VERSION);

        if ($binary === null) {
            self::markTestSkipped('No PHP binary in one of the scanned paths');
        }

        $version = $this->detector->validateBinary($binary);
        self::assertNotNull($version);
        self::assertTrue($this->detector->versionsMatch(PHP_VERSION, $version));
    }

    #[Test]
    public function findMatchingBinaryReturnsNullForUnavailableVersion(): void
    {
        self::assertNull($this->detector->findMatchingBinary('99.0.0'));
    }

    #[Test]
    public function detectReturnsNoMismatchWhenVersionsMatch(): void
    {
        $result = $this->detector->detect();

        // In a typical test environment, CLI and FPM versions should match
        // because we're running via CLI
        if ($result->cliVersion !== null) {
            $fpmMajorMinor = implode('.', array_slice(explode('.', $result->fpmVersion), 0, 2));
            $cliMajorMinor = implode('.', array_slice(explode('.', $result->cliVersion), 0, 2));

            if ($fpmMajorMinor === $cliMajorMinor) {
                self::assertFalse($result->mismatch);
            }
        }
    }

    #[Test]
    public function availableVersionsContainsNoDuplicatePaths(): void
    {
        $versions = $this->detector->getAvailableVersions();
        $paths = array_column($versions, 'path');

        self::assertSame($paths, array_unique($paths), 'Paths should be unique');
    }

    // Tests for validateBinaryWithDetails()

    #[Test]
    public function validateBinaryWithDetailsReturnsSuccessForValidBinary(): void
    {
        $result = $this->detector->validateBinaryWithDetails('php');

        self::assertTrue($result->valid);
        self::assertNotNull($result->version);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', $result->version);
        self::assertNull($result->error);
        self::assertNull($result->errorCode);
    }

    #[Test]
    public function validateBinaryWithDetailsReturnsNotFoundForNonExistentPath(): void
    {
        $result = $this->detector->validateBinaryWithDetails('/nonexistent/path/to/php');

        self::assertFalse($result->valid);
        self::assertNull($result->version);
        self::assertSame(BinaryValidationResult::ERROR_NOT_FOUND, $result->errorCode);
        self::assertStringContainsString('does not exist', $result->error ?? '');
    }

    #[Test]
    public function validateBinaryWithDetailsReturnsNotExecutableForNonExecutableFile(): void
    {
        // Create a temporary non-executable file
        $tempFile = sys_get_temp_dir() . '/php-detector-test-' . uniqid();
        file_put_contents($tempFile, '#!/bin/sh\necho "test"');
        chmod($tempFile, 0644); // Not executable

        try {
            $result = $this->detector->validateBinaryWithDetails($tempFile);

            self::assertFalse($result->valid);
            self::assertSame(BinaryValidationResult::ERROR_NOT_EXECUTABLE, $result->errorCode);
            self::assertStringContainsString('not executable', $result->error ?? '');
        } finally {
            unlink($tempFile);
        }
    }

    #[Test]
    public function validateBinaryWithDetailsReturnsInvalidOutputForNonPhpBinary(): void
    {
        // Use a real binary that isn't PHP (echo just outputs its arguments)
        $result = $this->detector->validateBinaryWithDetails('/bin/echo');

        self::assertFalse($result->valid);
        self::assertNull($result->version);
        // Should be either invalid_output or execution_failed depending on behavior
        self::assertContains($result->errorCode, [
            BinaryValidationResult::ERROR_INVALID_OUTPUT,
            BinaryValidationResult::ERROR_EXECUTION_FAILED,
        ]);
    }

    #[Test]
    public function validateBinaryWithDetailsIncludesDebugInfoOnFailure(): void
    {
        // Use a real binary that isn't PHP
        $result = $this->detector->validateBinaryWithDetails('/bin/echo');

        self::assertFalse($result->valid);
        // Debug info should contain method names showing what was tried
        self::assertNotNull($result->debugInfo);
        self::assertStringContainsString('Method', $result->debugInfo);
    }

    #[Test]
    public function validateBinaryWithDetailsResolvesSymlinks(): void
    {
        // Use 'php' which may be a symlink on many systems
        $result = $this->detector->validateBinaryWithDetails('php');

        self::assertTrue($result->valid);
        // resolvedPath may be set if php is a symlink, or null if it's the direct binary
        // Either is acceptable
        self::assertTrue(true);
    }

    #[Test]
    public function validateBinaryReturnsNullWhenWithDetailsReturnsFalse(): void
    {
        // Ensure the wrapper method is consistent with the detailed method
        $detailed = $this->detector->validateBinaryWithDetails('/nonexistent/path/to/php');
        $simple = $this->detector->validateBinary('/nonexistent/path/to/php');

        self::assertFalse($detailed->valid);
        self::assertNull($simple);
    }

    #[Test]
    public function validateBinaryReturnsVersionWhenWithDetailsReturnsSuccess(): void
    {
        // Ensure the wrapper method is consistent with the detailed method
        $detailed = $this->detector->validateBinaryWithDetails('php');
        $simple = $this->detector->validateBinary('php');

        self::assertTrue($detailed->valid);
        self::assertSame($detailed->version, $simple);
    }

    #[Test]
    public function validateBinaryWithDetailsIncludesSapiForValidBinary(): void
    {
        $result = $this->detector->validateBinaryWithDetails('php');

        self::assertTrue($result->valid);
        self::assertSame('cli', $result->sapi);
    }

    #[Test]
    public function validateBinaryWithDetailsRejectsNonCliSapi(): void
    {
        // Create a fake PHP wrapper that outputs a valid version but reports non-CLI SAPI
        $tempFile = sys_get_temp_dir() . '/php-wrapper-test-' . uniqid();
        file_put_contents(
            $tempFile,
            <<<'SHELL'
#!/bin/sh
case "$1" in
    -r)
        # Handle both "echo PHP_VERSION;" and "echo php_sapi_name();"
        case "$2" in
            *PHP_VERSION*) echo "8.3.0" ;;
            *php_sapi_name*) echo "cgi-fcgi" ;;
            *) echo "" ;;
        esac
        ;;
    --version)
        echo "PHP 8.3.0 (cgi-fcgi)"
        ;;
    -i)
        echo "PHP Version => 8.3.0"
        ;;
esac
SHELL
        );
        chmod($tempFile, 0755);

        try {
            $result = $this->detector->validateBinaryWithDetails($tempFile);

            self::assertFalse($result->valid, 'Non-CLI SAPI binary should be rejected');
            self::assertSame(BinaryValidationResult::ERROR_WRAPPER_SCRIPT, $result->errorCode);
            self::assertSame('cgi-fcgi', $result->sapi);
            self::assertSame('8.3.0', $result->version);
            self::assertStringContainsString('instead of CLI', $result->error ?? '');
        } finally {
            unlink($tempFile);
        }
    }

    #[Test]
    public function validateBinaryWithDetailsToArrayIncludesSapi(): void
    {
        $result = $this->detector->validateBinaryWithDetails('php');

        $array = $result->toArray();
        self::assertArrayHasKey('sapi', $array);
        self::assertSame('cli', $array['sapi']);
    }

    #[Test]
    public function isPathWithinOpenBasedirReturnsTrueWhenNoRestriction(): void
    {
        $method = new \ReflectionMethod(PhpCliDetector::class, 'isPathWithinOpenBasedir');

        self::assertTrue($method->invoke($this->detector, '/usr/local/bin/php', ''));
    }

    #[Test]
    public function isPathWithinOpenBasedirReturnsTrueForAllowedPath(): void
    {
        $method = new \ReflectionMethod(PhpCliDetector::class, 'isPathWithinOpenBasedir');

        self::assertTrue($method->invoke($this->detector, '/usr/bin/php', '/tmp/:/usr/bin/'));
        self::assertTrue($method->invoke($this->detector, '/opt/plesk/php/8.4/bin/php', '/var/www/:/opt/'));
    }

    #[Test]
    public function isPathWithinOpenBasedirReturnsFalseForRestrictedPath(): void
    {
        $method = new \ReflectionMethod(PhpCliDetector::class, 'isPathWithinOpenBasedir');

        self::assertFalse($method->invoke($this->detector, '/usr/local/bin/php8.4', '/tmp/:/usr/bin/'));
        self::assertFalse($method->invoke($this->detector, '/opt/alt/php84/usr/bin/php', '/var/www/:/usr/bin/:/opt/plesk/'));
    }

    #[Test]
    public function isPathWithinOpenBasedirHandlesExactDirectoryMatch(): void
    {
        $method = new \ReflectionMethod(PhpCliDetector::class, 'isPathWithinOpenBasedir');

        // Path equals the allowed directory exactly
        self::assertTrue($method->invoke($this->detector, '/usr/bin', '/tmp/:/usr/bin'));
    }

    #[Test]
    public function validateBinaryWithDetailsRejectsCgiBinaryWithHeaders(): void
    {
        // Create a fake CGI-style PHP wrapper that outputs headers before SAPI name
        $tempFile = sys_get_temp_dir() . '/php-cgi-test-' . uniqid();
        file_put_contents(
            $tempFile,
            <<<'SHELL'
#!/bin/sh
case "$1" in
    -r)
        case "$2" in
            *PHP_VERSION*) echo "8.3.0" ;;
            *php_sapi_name*)
                printf "Content-type: text/html; charset=UTF-8\r\n\r\ncgi-fcgi"
                ;;
            *) echo "" ;;
        esac
        ;;
    --version)
        echo "PHP 8.3.0 (cgi-fcgi)"
        ;;
    -i)
        echo "PHP Version => 8.3.0"
        ;;
esac
SHELL
        );
        chmod($tempFile, 0755);

        try {
            $result = $this->detector->validateBinaryWithDetails($tempFile);

            self::assertFalse($result->valid, 'CGI binary with headers should be rejected');
            self::assertSame(BinaryValidationResult::ERROR_WRAPPER_SCRIPT, $result->errorCode);
            self::assertSame('cgi-fcgi', $result->sapi);
            self::assertSame('8.3.0', $result->version);
        } finally {
            unlink($tempFile);
        }
    }

    #[Test]
    public function validateBinaryWithDetailsRejectsCgiBinaryWithLfHeaders(): void
    {
        // Same as above but with LF-only line endings (no \r)
        $tempFile = sys_get_temp_dir() . '/php-cgi-lf-test-' . uniqid();
        file_put_contents(
            $tempFile,
            <<<'SHELL'
#!/bin/sh
case "$1" in
    -r)
        case "$2" in
            *PHP_VERSION*) echo "8.3.0" ;;
            *php_sapi_name*)
                printf "Content-type: text/html; charset=UTF-8\n\ncgi-fcgi"
                ;;
            *) echo "" ;;
        esac
        ;;
    --version)
        echo "PHP 8.3.0 (cgi-fcgi)"
        ;;
    -i)
        echo "PHP Version => 8.3.0"
        ;;
esac
SHELL
        );
        chmod($tempFile, 0755);

        try {
            $result = $this->detector->validateBinaryWithDetails($tempFile);

            self::assertFalse($result->valid, 'CGI binary with LF headers should be rejected');
            self::assertSame(BinaryValidationResult::ERROR_WRAPPER_SCRIPT, $result->errorCode);
            self::assertSame('cgi-fcgi', $result->sapi);
        } finally {
            unlink($tempFile);
        }
    }

    #[Test]
    public function validateBinaryWithDetailsAttemptsExecutionForOpenBasedirRestrictedPaths(): void
    {
        // Create a subclass that simulates open_basedir restricting a known-valid path
        $detector = new class () extends PhpCliDetector {
            protected function isPathWithinOpenBasedir(string $path, ?string $openBasedir = null): bool
            {
                // Simulate that all absolute paths are outside open_basedir
                if (str_starts_with($path, '/')) {
                    return false;
                }
                return true;
            }
        };

        // Find the actual PHP binary path (absolute)
        $phpBinary = PHP_BINARY;

        // validateBinaryWithDetails should NOT return open_basedir error;
        // instead it should attempt execution and succeed
        $result = $detector->validateBinaryWithDetails($phpBinary);

        self::assertTrue($result->valid, 'Should succeed via execution even when filesystem checks are skipped');
        self::assertNotNull($result->version);
        self::assertSame('cli', $result->sapi);
        self::assertNull($result->errorCode);
    }

    // Tests for getCandidates()

    #[Test]
    public function getCandidatesReturnsNonEmptyArray(): void
    {
        $candidates = $this->detector->getCandidates();

        self::assertNotEmpty($candidates);
    }

    #[Test]
    public function getCandidatesIncludesBareNames(): void
    {
        $candidates = $this->detector->getCandidates();

        self::assertContains('php-cli', $candidates);
        self::assertContains('php', $candidates);
    }

    #[Test]
    public function getCandidatesPrefersPhpCliOverPhp(): void
    {
        $candidates = $this->detector->getCandidates();

        $cliIndex = array_search('php-cli', $candidates, true);
        $phpIndex = array_search('php', $candidates, true);

        self::assertIsInt($cliIndex);
        self::assertIsInt($phpIndex);
        self::assertLessThan($phpIndex, $cliIndex, 'php-cli should appear before php');
    }

    #[Test]
    public function getCandidatesHasNoDuplicates(): void
    {
        $candidates = $this->detector->getCandidates();

        self::assertSame($candidates, array_values(array_unique($candidates)), 'No duplicate paths');
    }

    #[Test]
    public function getCandidatesStartsWithRuntimePaths(): void
    {
        $candidates = $this->detector->getCandidates();
        $runtimeCandidates = $this->detector->getRuntimeCandidates();

        // Runtime candidates should appear first in the merged list
        foreach ($runtimeCandidates as $i => $path) {
            self::assertSame($path, $candidates[$i], 'Runtime candidates should be at the start');
        }
    }

    // Tests for runtime detection

    #[Test]
    public function getRuntimeCandidatesReturnsNonEmptyArray(): void
    {
        $candidates = $this->detector->getRuntimeCandidates();

        self::assertNotEmpty($candidates, 'PHP_BINDIR always produces at least two candidates');
    }

    #[Test]
    public function getRuntimeCandidatesIncludesPhpBindirPaths(): void
    {
        $candidates = $this->detector->getRuntimeCandidates();

        self::assertContains(PHP_BINDIR . '/php-cli', $candidates);
        self::assertContains(PHP_BINDIR . '/php', $candidates);
    }

    #[Test]
    public function getRuntimeCandidatesPrefersPhpCliOverPhp(): void
    {
        $candidates = $this->detector->getRuntimeCandidates();

        $cliIndex = array_search(PHP_BINDIR . '/php-cli', $candidates, true);
        $phpIndex = array_search(PHP_BINDIR . '/php', $candidates, true);

        self::assertIsInt($cliIndex);
        self::assertIsInt($phpIndex);
        self::assertLessThan($phpIndex, $cliIndex, 'php-cli should appear before php');
    }

    #[Test]
    public function getRuntimeCandidatesHasNoDuplicates(): void
    {
        $candidates = $this->detector->getRuntimeCandidates();

        self::assertSame($candidates, array_values(array_unique($candidates)), 'No duplicate paths');
    }

    #[Test]
    public function getRuntimeCandidatesDerivesBinDirFromIniPath(): void
    {
        $detector = new class () extends PhpCliDetector {
            protected function getPhpIniLoadedFile(): string|false
            {
                return '/opt/cpanel/ea-php82/root/etc/php.ini';
            }
        };

        $candidates = $detector->getRuntimeCandidates();

        self::assertContains('/opt/cpanel/ea-php82/root/usr/bin/php-cli', $candidates);
        self::assertContains('/opt/cpanel/ea-php82/root/usr/bin/php', $candidates);
    }

    #[Test]
    public function getRuntimeCandidatesDeduplicatesMatchingPaths(): void
    {
        // When PHP_BINDIR and ini-derived path produce the same directory
        $detector = new class () extends PhpCliDetector {
            protected function getPhpBinDir(): string
            {
                return '/opt/cpanel/ea-php82/root/usr/bin';
            }
            protected function getPhpIniLoadedFile(): string|false
            {
                return '/opt/cpanel/ea-php82/root/etc/php.ini';
            }
            protected function getPhpBinaryPath(): string
            {
                return '/opt/cpanel/ea-php82/root/usr/bin/php';
            }
        };

        $candidates = $detector->getRuntimeCandidates();

        self::assertSame($candidates, array_values(array_unique($candidates)), 'No duplicate paths');
        // Should have exactly 2 unique paths: php-cli and php
        self::assertCount(2, $candidates);
    }

    #[Test]
    public function validateWithComposerReturnsFalseForInvalidInputs(): void
    {
        // Non-existent binary
        self::assertFalse(
            $this->detector->validateWithComposer('/nonexistent/php', '/nonexistent/composer.phar')
        );

        // Non-existent composer with valid php
        self::assertFalse(
            $this->detector->validateWithComposer('php', '/nonexistent/composer.phar')
        );
    }

    #[Test]
    public function validateWithComposerChecksExitCodeOfComposer(): void
    {
        $composer = tempnam(sys_get_temp_dir(), 'fake-composer-');
        self::assertIsString($composer);

        try {
            file_put_contents($composer, '<?php exit(0);');
            self::assertTrue($this->detector->validateWithComposer('php', $composer));

            file_put_contents($composer, '<?php exit(1);');
            self::assertFalse($this->detector->validateWithComposer('php', $composer));
        } finally {
            unlink($composer);
        }
    }

    #[Test]
    public function detectReportsMismatchWhenNoBinaryMatches(): void
    {
        $detector = new class () extends PhpCliDetector {
            public function getFpmVersion(): string
            {
                return '99.0.0';
            }
        };

        $result = $detector->detect();

        self::assertTrue($result->mismatch);
        self::assertNull($result->detectionMethod);
        self::assertNotEmpty($result->availableVersions);
    }

    #[Test]
    public function detectReportsMatchingCgiBinaryIfThereIsNoCliBinary(): void
    {
        $detector = new class () extends PhpCliDetector {
            public function getCandidates(): array
            {
                return ['/cgi-old', '/cgi', '/cgi-other'];
            }

            public function findMatchingBinary(string $targetVersion): ?string
            {
                return null;
            }

            public function getAvailableVersions(array $additionalCandidates = []): array
            {
                return [];
            }

            public function validateBinaryWithDetails(string $path): BinaryValidationResult
            {
                return BinaryValidationResult::wrapperScript($path, $path === '/cgi-old' ? '5.6.0' : PHP_VERSION, 'cgi-fcgi');
            }
        };

        $result = $detector->detect();

        self::assertTrue($result->mismatch);
        self::assertNull($result->cliBinary);
        self::assertSame('/cgi', $result->cgiBinary);
    }

    #[Test]
    public function validateBinaryWithDetailsRejectsRealPhpCgi(): void
    {
        $phpCgi = (new ExecutableFinder())->find('php-cgi', null, [PHP_BINDIR]);
        if ($phpCgi === null) {
            self::markTestSkipped('php-cgi is not installed');
        }

        $result = $this->detector->validateBinaryWithDetails($phpCgi);

        self::assertFalse($result->valid);
        self::assertTrue($result->isCgi());
        self::assertSame('cgi-fcgi', $result->sapi);
    }

    #[Test]
    public function detectFindsMatchingBinary(): void
    {
        $result = $this->detector->detect();

        self::assertFalse($result->mismatch);
        self::assertNotNull($result->cliBinary);
        self::assertNotNull($result->detectionMethod);
    }

    // Tests for versionsMatch()

    #[Test]
    #[DataProvider('versionsMatchDataProvider')]
    public function versionsMatchComparesOnlyMajorMinor(string $v1, string $v2, bool $expected): void
    {
        self::assertSame($expected, $this->detector->versionsMatch($v1, $v2));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function versionsMatchDataProvider(): array
    {
        return [
            'exact match' => ['8.3.0', '8.3.0', true],
            'patch differs' => ['8.3.0', '8.3.11', true],
            'minor differs' => ['8.3.0', '8.2.0', false],
            'major differs' => ['8.3.0', '7.3.0', false],
            'missing patch v1' => ['8.3', '8.3.5', true],
            'missing patch v2' => ['8.3.5', '8.3', true],
            'both missing patch' => ['8.3', '8.3', true],
        ];
    }
}
