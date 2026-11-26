<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Service;

use OCA\PdfCraftActions\Exception\UserFacingException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Runs pdfcraft-cli without a shell, with a hard timeout and an output cap.
 */
final class PdfCraftCli {
	private const MAX_OUTPUT_BYTES = 32 * 1024 * 1024;
	private const DEFAULT_LOCATIONS = [
		'/usr/bin/pdfcraft-cli',
		'/usr/local/bin/pdfcraft-cli',
		'/opt/pdfcraft/pdfcraft-cli',
	];

	public function __construct(
		private Settings $settings,
		private IL10N $l,
		private LoggerInterface $logger,
	) {
	}

	public function binary(): string {
		$configured = $this->settings->binaryPath();
		$candidates = $configured !== '' ? [$configured] : self::DEFAULT_LOCATIONS;
		foreach ($candidates as $candidate) {
			if (is_file($candidate) && is_executable($candidate)) {
				return $candidate;
			}
		}
		$this->logger->error('pdfcraft-cli not found or not executable', ['candidates' => $candidates]);
		throw new UserFacingException(
			$this->l->t('PdfCraft is not installed on the server. Please contact your administrator.'),
			Http::STATUS_SERVICE_UNAVAILABLE,
		);
	}

	/**
	 * @param list<string> $args arguments after the binary, never passed through a shell
	 * @param string $workDir private temporary directory, used as cwd, HOME and TMPDIR
	 */
	public function run(array $args, string $workDir, ?int $timeout = null): CliResult {
		if (!function_exists('proc_open')) {
			throw new UserFacingException(
				$this->l->t('The server does not allow starting external programs. Please contact your administrator.'),
				Http::STATUS_SERVICE_UNAVAILABLE,
			);
		}

		$command = [$this->binary(), ...$args];
		$timeout ??= $this->settings->timeout();
		$env = [
			'PATH' => '/usr/local/bin:/usr/bin:/bin',
			'HOME' => $workDir,
			'TMPDIR' => $workDir,
			'LANG' => 'C.UTF-8',
		];

		$models = $this->settings->modelsPath();
		if ($models !== '') {
			$env['PDFCRAFT_MODELS'] = $models;
		}

		$pipes = [];
		$process = proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $workDir, $env);
		if (!is_resource($process)) {
			throw new \RuntimeException('Could not start pdfcraft-cli');
		}
		fclose($pipes[0]);
		stream_set_blocking($pipes[1], false);
		stream_set_blocking($pipes[2], false);

		$stdout = '';
		$stderr = '';
		$exitCode = -1;
		$timedOut = false;
		$deadline = microtime(true) + $timeout;

		while (true) {
			$read = [$pipes[1], $pipes[2]];
			$write = null;
			$except = null;
			$gotData = false;
			if (stream_select($read, $write, $except, 0, 200000) > 0) {
				foreach ($read as $stream) {
					$chunk = fread($stream, 65536);
					if ($chunk === false || $chunk === '') {
						continue;
					}
					$gotData = true;
					if ($stream === $pipes[1]) {
						$stdout .= $chunk;
					} else {
						$stderr .= $chunk;
					}
				}
			}

			$status = proc_get_status($process);
			if (!$status['running']) {
				$exitCode = (int)$status['exitcode'];
				$stdout .= (string)stream_get_contents($pipes[1]);
				$stderr .= (string)stream_get_contents($pipes[2]);
				break;
			}
			if (microtime(true) > $deadline || strlen($stdout) + strlen($stderr) > self::MAX_OUTPUT_BYTES) {
				proc_terminate($process, 9);
				$timedOut = true;
				break;
			}
			if (!$gotData) {
				usleep(20000);
			}
		}

		fclose($pipes[1]);
		fclose($pipes[2]);
		proc_close($process);

		$result = new CliResult($exitCode, $stdout, $stderr, $timedOut);
		if (!$result->isSuccess()) {
			// Only log the subcommand: arguments may contain user data.
			$this->logger->warning('pdfcraft-cli failed', [
				'command' => $args[0] ?? '',
				'exitCode' => $exitCode,
				'timedOut' => $timedOut,
				'stderr' => mb_substr($stderr, 0, 2000),
				'stdout' => mb_substr($stdout, 0, 2000),
			]);
		}
		return $result;
	}
}
