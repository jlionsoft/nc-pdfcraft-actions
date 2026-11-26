<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\BackgroundJob;

use OCA\PdfCraftActions\AppInfo\Application;
use OCA\PdfCraftActions\Exception\UserFacingException;
use OCA\PdfCraftActions\Service\PdfFileService;
use OCA\PdfCraftActions\Service\PdfOperations;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Notification\IManager as INotificationManager;
use Psr\Log\LoggerInterface;

/**
 * Runs OCR or optimization for one file and notifies the user afterwards.
 */
class ProcessPdfJob extends QueuedJob {
	public function __construct(
		ITimeFactory $time,
		private PdfOperations $operations,
		private PdfFileService $files,
		private INotificationManager $notificationManager,
		private IUserManager $userManager,
		private IFactory $l10nFactory,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		// OCR is CPU-heavy: do not run several of these at the same time
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		$uid = (string)($argument['uid'] ?? '');
		$fileId = (int)($argument['fileId'] ?? 0);
		$operation = (string)($argument['operation'] ?? '');

		$user = $this->userManager->get($uid);
		if ($user === null) {
			return;
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $this->l10nFactory->getUserLanguage($user));

		try {
			$sourceName = $this->files->getPdf($uid, $fileId)->getName();
		} catch (\Throwable) {
			$sourceName = '#' . $fileId;
		}

		$notification = $this->notificationManager->createNotification();
		$notification->setApp(Application::APP_ID)
			->setUser($uid)
			->setDateTime($this->time->getDateTime())
			->setObject('file', (string)$fileId);

		try {
			$result = $this->operations->batchStep($uid, $fileId, $operation, $l);
			$notification->setSubject('done', [
				'operation' => $operation,
				'resultId' => $result['fileId'],
				'resultName' => $result['name'],
			]);
		} catch (UserFacingException $e) {
			$notification->setSubject('failed', ['operation' => $operation, 'sourceName' => $sourceName, 'error' => $e->getMessage()]);
		} catch (\Throwable $e) {
			$this->logger->error('PDF background job failed', ['exception' => $e, 'fileId' => $fileId, 'operation' => $operation]);
			$notification->setSubject('failed', ['operation' => $operation, 'sourceName' => $sourceName, 'error' => '']);
		}

		$this->notificationManager->notify($notification);
	}
}
