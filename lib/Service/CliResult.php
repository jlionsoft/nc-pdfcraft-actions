<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Service;

final class CliResult {
	public function __construct(
		public readonly int $exitCode,
		public readonly string $stdout,
		public readonly string $stderr,
		public readonly bool $timedOut,
	) {
	}

	public function isSuccess(): bool {
		return !$this->timedOut && $this->exitCode === 0;
	}

	/** Short error text; includes per-file errors from a JSON report on stdout (e.g. `batch`) */
	public function errorSummary(int $max = 500): string {
		$stderr = trim(preg_replace('/^pdfcraft-cli:\s*/m', '', $this->stderr) ?? $this->stderr);
		$details = self::reportErrors($this->stdout);
		$text = trim($stderr . ($details !== '' ? ': ' . $details : ''));
		if ($text === '') {
			$text = trim($this->stdout);
		}
		return mb_substr($text, 0, $max);
	}
	
	/** Collects error texts from a JSON report without relying on its exact schema */
	private static function reportErrors(string $stdout): string {
		$json = json_decode(trim($stdout), true);
		if (!is_array($json)) {
			return '';
		}
		$errors = [];
		array_walk_recursive($json, function ($value, $key) use (&$errors): void {
			if (in_array($key, ['error', 'reason', 'message'], true) && is_string($value) && $value !== '') {
				$errors[] = $value;
			}
		});
		return implode('; ', array_unique($errors));
	}
}
