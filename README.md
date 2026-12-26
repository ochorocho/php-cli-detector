# PHP CLI Detector

Finds the PHP CLI binary that matches the PHP version of the current web
request.

On shared hosting, `php` on the command line is often a different version from
the one serving web requests, or a CGI wrapper. Applications that start CLI
processes from a web request, such as Composer, then run with the wrong PHP.

## Installation

The package is not on Packagist yet, so add the repository to the
`composer.json` of your project:

```json
{
	"repositories": [
		{
			"type": "vcs",
			"url": "https://github.com/ochorocho/php-cli-detector"
		}
	],
	"require": {
		"ochorocho/php-cli-detector": "dev-main"
	}
}
```

## Usage

### Find the matching binary

```php
use Ochorocho\PhpCliDetector\PhpCliDetector;

$result = (new PhpCliDetector())->detect();

if ($result->cliBinary === null) {
    // No PHP CLI binary found
} elseif ($result->mismatch) {
    // Only a binary with a different version was found,
    // see $result->availableVersions for alternatives
} else {
    $process = new Process([$result->cliBinary, 'composer.phar', 'install']);
}
```

Pass the path to a `composer.phar` to `detect()` to prefer binaries that can
run it.

Detection starts several subprocesses, so cache the result. `DetectionResult`
only contains scalars and arrays.

### Validate a given binary

```php
$result = (new PhpCliDetector())->validateBinaryWithDetails('/usr/bin/php8.3');
$result->valid;
$result->errorCode; // One of the BinaryValidationResult::ERROR_* constants
```

This executes the given file. Never pass unchecked user input.

### Run CLI scripts with a CGI binary

Some hosts only provide a CGI binary. `CgiRuntime` creates a wrapper script
that passes the arguments on to the actual script:

```php
use Ochorocho\PhpCliDetector\CgiRuntime;
use Ochorocho\PhpCliDetector\SapiDetector;

if ((new SapiDetector())->isCgi($phpBinary)) {
    $wrapper = CgiRuntime::createWrapperScript($script, [$script, '--version']);
    try {
        $process = new Process(CgiRuntime::buildCommand($phpBinary, $wrapper));
        $process->run();
        $output = CgiRuntime::stripHeaders($process->getOutput());
    } finally {
        unlink($wrapper);
    }
}
```

## Development

```bash
composer install
composer test
composer phpstan
composer cs-fixer
```

## License

GPL-2.0-or-later
