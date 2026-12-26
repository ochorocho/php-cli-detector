<?php

declare(strict_types=1);

namespace Ochorocho\PhpCliDetector\Tests;

use Ochorocho\PhpCliDetector\DetectionResult;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class DetectionResultTest extends TestCase
{
    #[Test]
    public function toArrayContainsAllValues(): void
    {
        $versions = [['path' => '/usr/bin/php8.2', 'version' => '8.2.1']];
        $result = new DetectionResult('8.3.0', '/usr/bin/php8.2', '8.2.1', true, $versions, null, '/usr/bin/php-cgi');

        self::assertSame([
            'fpmVersion' => '8.3.0',
            'cliBinary' => '/usr/bin/php8.2',
            'cliVersion' => '8.2.1',
            'mismatch' => true,
            'availableVersions' => $versions,
            'detectionMethod' => null,
            'cgiBinary' => '/usr/bin/php-cgi',
        ], $result->toArray());
    }

    #[Test]
    public function resultSurvivesSerialization(): void
    {
        $result = new DetectionResult('8.3.0', '/usr/bin/php', '8.3.0', false, [], 'candidates');

        self::assertEquals($result, unserialize(serialize($result)));
    }
}
