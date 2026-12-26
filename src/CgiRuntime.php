<?php

declare(strict_types=1);

namespace Ochorocho\PhpCliDetector;

/**
 * Helpers to run CLI scripts with a CGI PHP binary
 *
 * For hosts that don't provide a real CLI binary.
 */
final class CgiRuntime
{
    /**
     * Variables describing the web request, in addition to HTTP_*, ORIG_* and REDIRECT_*
     */
    private const REQUEST_VARIABLES = [
        'AUTH_TYPE', 'CONTENT_LENGTH', 'CONTENT_TYPE', 'DOCUMENT_ROOT', 'DOCUMENT_URI',
        'GATEWAY_INTERFACE', 'HTTPS', 'PATH_INFO', 'PATH_TRANSLATED', 'PHP_AUTH_DIGEST',
        'PHP_AUTH_PW', 'PHP_AUTH_USER', 'PHP_SELF', 'QUERY_STRING', 'REMOTE_ADDR',
        'REMOTE_HOST', 'REMOTE_IDENT', 'REMOTE_PORT', 'REMOTE_USER', 'REQUEST_METHOD',
        'REQUEST_SCHEME', 'REQUEST_TIME', 'REQUEST_TIME_FLOAT', 'REQUEST_URI',
        'SCRIPT_FILENAME', 'SCRIPT_NAME', 'SCRIPT_URI', 'SCRIPT_URL', 'SERVER_ADDR',
        'SERVER_ADMIN', 'SERVER_NAME', 'SERVER_PORT', 'SERVER_PROTOCOL',
        'SERVER_SIGNATURE', 'SERVER_SOFTWARE',
    ];

    /**
     * Environment for a Symfony Process that removes the variables of the current web request
     *
     * If they are inherited, php-cgi ignores its arguments and runs
     * SCRIPT_FILENAME, the script of the web request, again. Newer versions of
     * symfony/process remove them too.
     *
     * @param array<string, mixed>|null $environment Defaults to the current environment
     * @return array<string, false>
     */
    public static function getCleanEnvironment(?array $environment = null): array
    {
        if ($environment === null) {
            if (in_array(PHP_SAPI, ['cli', 'phpdbg'], true)) {
                return [];
            }
            $environment = getenv() + $_ENV;
        }

        $remove = array_filter(
            array_map(strval(...), array_keys($environment)),
            static fn(string $name): bool => in_array($name, self::REQUEST_VARIABLES, true)
                || preg_match('/^(HTTP|ORIG|REDIRECT)_/', $name) === 1
        );

        return array_fill_keys($remove, false);
    }

    /**
     * Remove the HTTP headers a CGI binary prints before the script output
     */
    public static function stripHeaders(string $output): string
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9-]*:\s/', $output) !== 1) {
            return $output;
        }

        foreach (["\r\n\r\n", "\n\n"] as $separator) {
            $position = strpos($output, $separator);
            if ($position !== false) {
                return substr($output, $position + strlen($separator));
            }
        }

        return $output;
    }

    /**
     * Create a temporary script that sets argv/argc and requires the target script
     *
     * The caller must delete the file. It contains all arguments, which may
     * include credentials.
     *
     * @param array<string> $argv Including the script name as first element
     */
    public static function createWrapperScript(string $targetScript, array $argv): string
    {
        $escapedArgv = var_export($argv, true);
        $escapedTarget = var_export($targetScript, true);

        $script = <<<PHP
<?php
// CGI wrapper: inject argv/argc and require target script
\$_SERVER['argv'] = {$escapedArgv};
\$_SERVER['argc'] = count(\$_SERVER['argv']);
\$GLOBALS['argv'] = \$_SERVER['argv'];
\$GLOBALS['argc'] = \$_SERVER['argc'];
require {$escapedTarget};
PHP;

        $wrapperPath = tempnam(sys_get_temp_dir(), 'php-cgi-wrapper-');
        if ($wrapperPath === false) {
            throw new \RuntimeException('Failed to create temporary CGI wrapper script');
        }

        // Restrict access before writing, /tmp may be shared with other users
        @chmod($wrapperPath, 0600);

        if (file_put_contents($wrapperPath, $script) === false) {
            @unlink($wrapperPath);
            throw new \RuntimeException(sprintf('Failed to write CGI wrapper script: %s', $wrapperPath));
        }

        return $wrapperPath;
    }

    /**
     * Command line that runs a wrapper script without CGI headers and HTML errors
     *
     * @return list<string>
     */
    public static function buildCommand(string $phpBinary, string $wrapperPath): array
    {
        return [
            $phpBinary,
            '-d', 'register_argc_argv=0',
            '-d', 'default_mimetype=',
            '-d', 'html_errors=0',
            $wrapperPath,
        ];
    }
}
