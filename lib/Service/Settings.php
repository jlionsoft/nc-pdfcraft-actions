<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Service;

use OCA\PdfCraftActions\AppInfo\Application;
use OCP\IAppConfig;

/**
 * Admin settings, set via occ, e.g.
 *   occ config:app:set pdfcraft_actions binary_path --value=/usr/bin/pdfcraft-cli
 */
final class Settings {
	public const MAX_COMBINE_FILES = 50;

	public function __construct(
		private IAppConfig $appConfig,
	) {
	}

	/** Absolute path to pdfcraft-cli, empty = search default locations */
	public function binaryPath(): string {
		return $this->appConfig->getValueString(Application::APP_ID, 'binary_path', '');
	}

	/** Timeout in seconds for interactive actions */
	public function timeout(): int {
		return max(5, $this->appConfig->getValueInt(Application::APP_ID, 'timeout', 60));
	}

	/** Timeout in seconds for background jobs (OCR, optimize) */
	public function batchTimeout(): int {
		return max(30, $this->appConfig->getValueInt(Application::APP_ID, 'batch_timeout', 900));
	}

	/** Maximum size of a single input file in bytes */
	public function maxFileSize(): int {
		return max(1, $this->appConfig->getValueInt(Application::APP_ID, 'max_file_size_mb', 200)) * 1024 * 1024;
	}

	public function maxFileSizeMb(): int {
		return intdiv($this->maxFileSize(), 1024 * 1024);
	}

	/** OCR language passed to `pdfcraft-cli batch --language` */
	public function ocrLanguage(): string {
		$value = $this->appConfig->getValueString(Application::APP_ID, 'ocr_language', 'en');
		return preg_match('/^[a-z]{2,3}(?:[+,][a-z]{2,3})*$/', $value) === 1 ? $value : 'en';
	}

	/** Folder with the OCR models, passed to pdfcraft-cli as PDFCRAFT_MODELS */
	public function modelsPath(): string {
		$configured = $this->appConfig->getValueString(Application::APP_ID, 'models_path', '');
		if ($configured !== '') {
			return $configured;
		}
		$fromEnv = getenv('PDFCRAFT_MODELS');
		if (is_string($fromEnv) && $fromEnv !== '') {
			return $fromEnv;
		}
		return is_dir('/opt/pdfcraft/models') ? '/opt/pdfcraft/models' : '';
	}
}
