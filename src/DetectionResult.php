<?php

declare(strict_types=1);

namespace Ochorocho\PhpCliDetector;

/**
 * Result of a PHP CLI binary detection run
 *
 * Contains only scalars and arrays, so it can be cached.
 */
final class DetectionResult
{
    /**
     * @param string $fpmVersion PHP version of the current (web) process
     * @param bool $mismatch True if no CLI binary with the same major.minor version was found
     * @param array<array{path: string, version: string}> $availableVersions Only filled on a mismatch
     * @param string|null $detectionMethod "candidates", "scan" or null if there is no match
     * @param string|null $cgiBinary CGI binary with a matching version, only set on a mismatch. Must be run with CgiRuntime.
     */
    public function __construct(
        public readonly string $fpmVersion,
        public readonly ?string $cliBinary,
        public readonly ?string $cliVersion,
        public readonly bool $mismatch,
        public readonly array $availableVersions = [],
        public readonly ?string $detectionMethod = null,
        public readonly ?string $cgiBinary = null
    ) {}

    /**
     * @return array{fpmVersion: string, cliBinary: ?string, cliVersion: ?string, mismatch: bool, availableVersions: array<array{path: string, version: string}>, detectionMethod: ?string, cgiBinary: ?string}
     */
    public function toArray(): array
    {
        return [
            'fpmVersion' => $this->fpmVersion,
            'cliBinary' => $this->cliBinary,
            'cliVersion' => $this->cliVersion,
            'mismatch' => $this->mismatch,
            'availableVersions' => $this->availableVersions,
            'detectionMethod' => $this->detectionMethod,
            'cgiBinary' => $this->cgiBinary,
        ];
    }
}
