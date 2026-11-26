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

	/** Short error text without the "pdfcraft-cli: " prefix */
	public function errorSummary(int $max = 500): string {
		$text = trim($this->stderr !== '' ? $this->stderr : $this->stdout);
		$text = preg_replace('/^pdfcraft-cli:\s*/m', '', $text) ?? $text;
		return mb_substr($text, 0, $max);
	}
}
