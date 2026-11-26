<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Service;

use OCA\PdfCraftActions\Exception\UserFacingException;
use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IFilenameValidator;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IL10N;
use OCP\ITempManager;

/**
 * Moves files between Nextcloud storage and a private temporary work directory.
 * Results are always written through the Files API (cache, versions, quota stay consistent).
 */
final class PdfFileService {
	public const PDF_MIME = 'application/pdf';

	public function __construct(
		private IRootFolder $rootFolder,
		private ITempManager $tempManager,
		private IFilenameValidator $filenameValidator,
		private Settings $settings,
		private IL10N $l,
	) {
	}

	public function userFolder(string $uid): Folder {
		return $this->rootFolder->getUserFolder($uid);
	}

	public function getPdf(string $uid, int $fileId): File {
		$node = $this->userFolder($uid)->getFirstNodeById($fileId);
		if (!$node instanceof File) {
			throw new UserFacingException($this->l->t('File not found'), Http::STATUS_NOT_FOUND);
		}
		if ($node->getMimetype() !== self::PDF_MIME) {
			throw new UserFacingException($this->l->t('"%s" is not a PDF file', [$node->getName()]));
		}
		if (!$node->isReadable()) {
			throw new UserFacingException($this->l->t('You are not allowed to read "%s"', [$node->getName()]), Http::STATUS_FORBIDDEN);
		}
		if ($node->getSize() > $this->settings->maxFileSize()) {
			throw new UserFacingException(
				$this->l->t('"%1$s" is larger than the allowed %2$s MB', [$node->getName(), (string)$this->settings->maxFileSizeMb()]),
				Http::STATUS_REQUEST_ENTITY_TOO_LARGE,
			);
		}
		return $node;
	}

	/** Results go next to the source file */
	public function targetFolder(File $source): Folder {
		$folder = $source->getParent();
		if (!$folder->isCreatable()) {
			throw new UserFacingException($this->l->t('You are not allowed to create files in "%s"', [$folder->getName()]), Http::STATUS_FORBIDDEN);
		}
		return $folder;
	}

	public function createWorkDir(): string {
		$dir = $this->tempManager->getTemporaryFolder('pdfcraft');
		if ($dir === false) {
			throw new \RuntimeException('Could not create a temporary folder');
		}
		return rtrim($dir, '/');
	}

	public function removeWorkDir(string $dir): void {
		if ($dir === '' || !is_dir($dir)) {
			return;
		}
		$items = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST,
		);
		foreach ($items as $item) {
			$item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
		}
		@rmdir($dir);
	}

	public function copyToWorkDir(File $file, string $dir, string $localName): string {
		if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
			throw new \RuntimeException('Could not create ' . $dir);
		}
		$target = $dir . '/' . $this->sanitizeName($localName);
		$in = $file->fopen('r');
		if ($in === false) {
			throw new \RuntimeException('Could not read ' . $file->getPath());
		}
		$out = fopen($target, 'wb');
		if ($out === false) {
			fclose($in);
			throw new \RuntimeException('Could not write ' . $target);
		}
		try {
			stream_copy_to_stream($in, $out);
		} finally {
			fclose($in);
			fclose($out);
		}
		return $target;
	}

	public function storeFile(Folder $folder, string $localPath, string $desiredName): File {
		$name = $folder->getNonExistingName($this->sanitizeName($desiredName));
		$handle = fopen($localPath, 'rb');
		if ($handle === false) {
			throw new \RuntimeException('Could not open ' . $localPath);
		}
		try {
			return $folder->newFile($name, $handle);
		} finally {
			if (is_resource($handle)) {
				fclose($handle);
			}
		}
	}

	public function storeContent(Folder $folder, string $content, string $desiredName): File {
		return $folder->newFile($folder->getNonExistingName($this->sanitizeName($desiredName)), $content);
	}

	public function newFolder(Folder $parent, string $desiredName): Folder {
		return $parent->newFolder($parent->getNonExistingName($this->sanitizeName($desiredName)));
	}

	/** Validates a file name typed by the user, appends .pdf if missing */
	public function validateUserPdfName(string $name): string {
		$name = trim($name);
		if (!str_ends_with(strtolower($name), '.pdf')) {
			$name .= '.pdf';
		}
		if (!$this->filenameValidator->isFilenameValid($name)) {
			throw new UserFacingException($this->l->t('"%s" is not a valid file name', [$name]));
		}
		return $name;
	}

	public function sanitizeName(string $name): string {
		$name = preg_replace('/[\x00-\x1F\x7F\/\\\\]/u', '_', $name) ?? 'result';
		$extension = pathinfo($name, PATHINFO_EXTENSION);
		$base = pathinfo($name, PATHINFO_FILENAME);
		if (mb_strlen($base) > 180) {
			$base = mb_substr($base, 0, 180);
		}
		return $extension !== '' ? $base . '.' . $extension : $base;
	}

	public static function baseName(File $file): string {
		return pathinfo($file->getName(), PATHINFO_FILENAME);
	}

	/** @return array{fileId: int, name: string, path: string} */
	public function describe(string $uid, Node $node): array {
		return [
			'fileId' => (int)$node->getId(),
			'name' => $node->getName(),
			'path' => (string)$this->userFolder($uid)->getRelativePath($node->getPath()),
		];
	}
}
