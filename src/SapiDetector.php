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
        try {
            $process = new Process(
                [$phpBinary, '-r', 'echo php_sapi_name();'],
                null,
                null,
                null,
                self::PROCESS_TIMEOUT_SECONDS
            );
            $process->run();
        } catch (\Throwable) {
            return null;
        }

        if (!$process->isSuccessful()) {
            return null;
        }

        $sapi = trim(CgiRuntime::stripHeaders($process->getOutput()));

        return preg_match('/^[a-z][a-z0-9_-]*$/i', $sapi) === 1 ? $sapi : null;
    }

    /**
     * True if scripts must be run through CgiRuntime. An unknown SAPI is treated as CLI.
     */
    public function isCgi(string $phpBinary): bool
    {
        return !in_array($this->detect($phpBinary), [null, 'cli', 'phpdbg'], true);
    }
}
