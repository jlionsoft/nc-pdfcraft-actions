<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Service;

use OCA\PdfCraftActions\Exception\UserFacingException;
use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\IL10N;

/**
 * One method per context menu action. Every action works on copies in a private
 * temporary directory and stores results as new files next to the source.
 */
final class PdfOperations {
	public const BATCH_OPERATIONS = ['ocr', 'optimize'];

	public function __construct(
		private PdfFileService $files,
		private PdfCraftCli $cli,
		private Settings $settings,
		private IL10N $l,
	) {
	}

	/** @return list<array{fileId: int, name: string, path: string}> */
	public function extract(string $uid, int $fileId, string $pages): array {
		$spec = $this->pages($pages);
		$source = $this->files->getPdf($uid, $fileId);
		$folder = $this->files->targetFolder($source);

		return $this->inWorkDir(function (string $dir) use ($uid, $source, $folder, $spec): array {
			$in = $this->files->copyToWorkDir($source, $dir . '/in', 'input.pdf');
			$out = $dir . '/output.pdf';
			$this->check($this->cli->run(['extract', $in, '--pages', $spec, '--out', $out], $dir), $dir);
			$name = $this->l->t('%1$s (pages %2$s)', [PdfFileService::baseName($source), $spec]) . '.pdf';
			return [$this->files->describe($uid, $this->files->storeFile($folder, $out, $name))];
		});
	}

	/** @return list<array{fileId: int, name: string, path: string}> */
	public function split(string $uid, int $fileId, string $mode, string $value): array {
		if ($mode === 'every') {
			$every = filter_var(trim($value), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => PageSpec::MAX_PAGE]]);
			if ($every === false) {
				throw new UserFacingException($this->l->t('Please enter a page count of at least 1'));
			}
			$splitArgs = ['--every', (string)$every];
		} elseif ($mode === 'before') {
			$splitArgs = ['--before', PageSpec::expand($this->pages($value))];
		} else {
			throw new UserFacingException($this->l->t('Unknown split mode'));
		}
		$source = $this->files->getPdf($uid, $fileId);
		$folder = $this->files->targetFolder($source);

		return $this->inWorkDir(function (string $dir) use ($uid, $source, $folder, $splitArgs): array {
			$in = $this->files->copyToWorkDir($source, $dir . '/in', 'input.pdf');
			$outDir = $dir . '/parts';
			mkdir($outDir, 0700);
			$this->check($this->cli->run(['split', $in, ...$splitArgs, '--out-dir', $outDir], $dir), $dir);

			$parts = $this->pdfsIn($outDir);
			if ($parts === []) {
				throw new UserFacingException($this->l->t('PdfCraft did not create any files'), Http::STATUS_INTERNAL_SERVER_ERROR);
			}
			$base = PdfFileService::baseName($source);
			$target = $this->files->newFolder($folder, $this->l->t('%s (split)', [$base]));
			$digits = strlen((string)count($parts));
			foreach ($parts as $index => $part) {
				$this->files->storeFile($target, $part, sprintf('%s %0' . $digits . 'd.pdf', $base, $index + 1));
			}
			return [$this->files->describe($uid, $target)];
		});
	}

	/** @return list<array{fileId: int, name: string, path: string}> */
	public function edit(string $uid, int $fileId, string $rotatePages, int $angle, string $deletePages, ?string $title, ?string $author): array {
		$editArgs = [];
		if (trim($rotatePages) !== '') {
			if (!in_array($angle, [90, 180, 270], true)) {
				throw new UserFacingException($this->l->t('Rotation must be 90, 180 or 270 degrees'));
			}
			array_push($editArgs, '--rotate', PageSpec::expand($this->pages($rotatePages)) . ':' . $angle);
		}
		if (trim($deletePages) !== '') {
			array_push($editArgs, '--delete', PageSpec::expand($this->pages($deletePages)));
		}
		foreach (['--title' => $title, '--author' => $author] as $flag => $value) {
			if ($value !== null && trim($value) !== '') {
				array_push($editArgs, $flag, $this->metadata($value));
			}
		}
		if ($editArgs === []) {
			throw new UserFacingException($this->l->t('Nothing to do: please enter pages to rotate or delete, a title or an author'));
		}
		$source = $this->files->getPdf($uid, $fileId);
		$folder = $this->files->targetFolder($source);

		return $this->inWorkDir(function (string $dir) use ($uid, $source, $folder, $editArgs): array {
			$in = $this->files->copyToWorkDir($source, $dir . '/in', 'input.pdf');
			$out = $dir . '/output.pdf';
			$this->check($this->cli->run(['edit', $in, ...$editArgs, '--out', $out], $dir), $dir);
			$name = $this->l->t('%s (edited)', [PdfFileService::baseName($source)]) . '.pdf';
			return [$this->files->describe($uid, $this->files->storeFile($folder, $out, $name))];
		});
	}

	/** @return list<array{fileId: int, name: string, path: string}> */
	public function text(string $uid, int $fileId): array {
		$source = $this->files->getPdf($uid, $fileId);
		$folder = $this->files->targetFolder($source);

		return $this->inWorkDir(function (string $dir) use ($uid, $source, $folder): array {
			$in = $this->files->copyToWorkDir($source, $dir . '/in', 'input.pdf');
			$result = $this->cli->run(['text', $in], $dir);
			$this->check($result, $dir);
			// pdfcraft-cli separates pages with form feeds
			$content = str_replace("\f", "\n\n", $result->stdout);
			$file = $this->files->storeContent($folder, $content, PdfFileService::baseName($source) . '.txt');
			return [$this->files->describe($uid, $file)];
		});
	}

	/** @return array{clean: bool, message: string} */
	public function audit(string $uid, int $fileId): array {
		$source = $this->files->getPdf($uid, $fileId);

		return $this->inWorkDir(function (string $dir) use ($source): array {
			$in = $this->files->copyToWorkDir($source, $dir . '/in', 'input.pdf');
			$result = $this->cli->run(['audit', $in], $dir);
			if ($result->timedOut) {
				throw new UserFacingException($this->l->t('PdfCraft took too long and was stopped'), Http::STATUS_GATEWAY_TIMEOUT);
			}
			$output = str_replace($dir . '/', '', trim($result->stdout . "\n" . $result->errorSummary(2000)));
			// `audit` exits non-zero when it finds faux redactions, but also on other errors.
			// TODO: tell both cases apart once the exact output format of `pdfcraft-cli audit` is verified.
			return [
				'clean' => $result->exitCode === 0,
				'message' => mb_substr($output, 0, 4000),
			];
		});
	}

	/**
	 * @param list<int> $fileIds in the desired order
	 * @return list<array{fileId: int, name: string, path: string}>
	 */
	public function combine(string $uid, array $fileIds, string $name): array {
		$ids = array_values(array_unique($fileIds));
		if (count($ids) < 2) {
			throw new UserFacingException($this->l->t('Please select at least two PDF files'));
		}
		if (count($ids) > Settings::MAX_COMBINE_FILES) {
			throw new UserFacingException($this->l->t('You can combine at most %s files at once', [(string)Settings::MAX_COMBINE_FILES]));
		}
		$sources = array_map(fn (int $id): File => $this->files->getPdf($uid, $id), $ids);
		$folder = $this->files->targetFolder($sources[0]);
		$targetName = $this->files->validateUserPdfName($name !== '' ? $name : $this->l->t('Combined'));

		return $this->inWorkDir(function (string $dir) use ($uid, $sources, $folder, $targetName): array {
			$inputs = [];
			foreach ($sources as $index => $source) {
				// One subfolder per input keeps the original file name, which PdfCraft
				// likely uses for the per-file bookmark, and avoids name clashes.
				$inputs[] = $this->files->copyToWorkDir($source, sprintf('%s/in/%03d', $dir, $index), $source->getName());
			}
			$out = $dir . '/combined.pdf';
			$this->check($this->cli->run(['combine', ...$inputs, '--out', $out], $dir), $dir);
			return [$this->files->describe($uid, $this->files->storeFile($folder, $out, $targetName))];
		});
	}

	/**
	 * Long-running steps, called from the background job.
	 *
	 * @param IL10N $l translations in the user's language for the result file name
	 * @return array{fileId: int, name: string, path: string}
	 */
	public function batchStep(string $uid, int $fileId, string $operation, IL10N $l): array {
		if (!in_array($operation, self::BATCH_OPERATIONS, true)) {
			throw new \InvalidArgumentException('Unknown operation ' . $operation);
		}
		$source = $this->files->getPdf($uid, $fileId);
		$folder = $this->files->targetFolder($source);
		$suffix = $operation === 'ocr' ? 'OCR' : $l->t('optimized');

		return $this->inWorkDir(function (string $dir) use ($uid, $source, $folder, $operation, $suffix): array {
			$in = $this->files->copyToWorkDir($source, $dir . '/in', 'input.pdf');
			$outDir = $dir . '/out';
			mkdir($outDir, 0700);
			// TODO: verify that `batch` accepts single files as input (it also offers --recursive for folders).
			$args = ['batch', $in, '--steps', $operation, '--out-dir', $outDir, '--stop-on-error'];
			if ($operation === 'ocr') {
				array_push($args, '--language', $this->settings->ocrLanguage());
			}
			$this->check($this->cli->run($args, $dir, $this->settings->batchTimeout()), $dir);

			$outputs = $this->pdfsIn($outDir);
			if ($outputs === []) {
				throw new UserFacingException($this->l->t('PdfCraft did not create any files'), Http::STATUS_INTERNAL_SERVER_ERROR);
			}
			$name = sprintf('%s (%s).pdf', PdfFileService::baseName($source), $suffix);
			return $this->files->describe($uid, $this->files->storeFile($folder, $outputs[0], $name));
		});
	}

	/**
	 * @template T
	 * @param callable(string): T $fn
	 * @return T
	 */
	private function inWorkDir(callable $fn): mixed {
		$dir = $this->files->createWorkDir();
		try {
			return $fn($dir);
		} finally {
			$this->files->removeWorkDir($dir);
		}
	}

	private function check(CliResult $result, string $workDir): void {
		if ($result->timedOut) {
			throw new UserFacingException($this->l->t('PdfCraft took too long and was stopped'), Http::STATUS_GATEWAY_TIMEOUT);
		}
		if ($result->exitCode !== 0) {
			$detail = str_replace($workDir . '/', '', $result->errorSummary());
			throw new UserFacingException($this->l->t('PdfCraft could not process the file: %s', [$detail]), Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}

	private function pages(string $spec): string {
		$normalized = PageSpec::normalize($spec);
		if ($normalized === null) {
			throw new UserFacingException($this->l->t('"%s" is not a valid page list. Use for example 1,3,5-8', [$spec]));
		}
		return $normalized;
	}

	private function metadata(string $value): string {
		$value = trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '');
		if (mb_strlen($value) > 500) {
			throw new UserFacingException($this->l->t('Title and author can be at most 500 characters long'));
		}
		if (str_starts_with($value, '-')) {
			// Would otherwise be parsed as a CLI option
			throw new UserFacingException($this->l->t('Title and author must not start with "-"'));
		}
		return $value;
	}

	/** @return list<string> */
	private function pdfsIn(string $dir): array {
		$found = [];
		$items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
		foreach ($items as $item) {
			if ($item->isFile() && strtolower($item->getExtension()) === 'pdf') {
				$found[] = $item->getPathname();
			}
		}
		natsort($found);
		return array_values($found);
	}
}
