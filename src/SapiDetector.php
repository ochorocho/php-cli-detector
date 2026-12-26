<?php

declare(strict_types=1);

namespace Ochorocho\PhpCliDetector;

use Symfony\Component\Process\Process;

/**
 * Detects the SAPI a PHP binary runs with
 */
class SapiDetector
{
    private const PROCESS_TIMEOUT_SECONDS = 5;

    /**
     * @return string|null SAPI name (e.g. "cli", "cgi-fcgi") or null if it can't be determined
     */
    public function detect(string $phpBinary): ?string
    {
        $sapi = trim($this->run([$phpBinary, '-r', 'echo php_sapi_name();']) ?? '');
        if (preg_match('/^[a-z][a-z0-9_-]*$/i', $sapi) === 1) {
            return $sapi;
        }

        // php-cgi doesn't support -r, but names its SAPI: "PHP 8.3.0 (cgi-fcgi) (built: ..."
        $version = $this->run([$phpBinary, '--version']) ?? '';
        if (preg_match('/^PHP \S+ \(([a-z][a-z0-9_-]*)\)/mi', $version, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * True if scripts must be run through CgiRuntime. An unknown SAPI is treated as CLI.
     */
    public function isCgi(string $phpBinary): bool
    {
        return !in_array($this->detect($phpBinary), [null, 'cli', 'phpdbg'], true);
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command): ?string
    {
        try {
            $process = new Process(
                $command,
                null,
                CgiRuntime::getCleanEnvironment(),
                null,
                self::PROCESS_TIMEOUT_SECONDS
            );
            $process->run();
        } catch (\Throwable) {
            return null;
        }

        return $process->isSuccessful() ? CgiRuntime::stripHeaders($process->getOutput()) : null;
    }
}
