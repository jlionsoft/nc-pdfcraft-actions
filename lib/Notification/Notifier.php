<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Notification;

use OCA\PdfCraftActions\AppInfo\Application;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;
use OCP\Notification\UnknownNotificationException;

class Notifier implements INotifier {
	public function __construct(
		private IFactory $l10nFactory,
		private IURLGenerator $url,
	) {
	}

	public function getID(): string {
		return Application::APP_ID;
	}

	public function getName(): string {
		return $this->l10nFactory->get(Application::APP_ID)->t('PDF actions');
	}

	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new UnknownNotificationException();
		}
		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();
		$operation = ($params['operation'] ?? '') === 'ocr' ? $l->t('Text recognition (OCR)') : $l->t('Optimization');

		$notification->setIcon($this->url->getAbsoluteURL($this->url->imagePath(Application::APP_ID, 'app-dark.svg')));

		switch ($notification->getSubject()) {
			case 'done':
				$notification->setParsedSubject($l->t('%1$s finished: "%2$s" was created', [$operation, (string)($params['resultName'] ?? '')]));
				$notification->setLink($this->url->linkToRouteAbsolute('files.view.showFile', ['fileid' => (int)($params['resultId'] ?? 0)]));
				return $notification;
			case 'failed':
				$notification->setParsedSubject($l->t('%1$s failed for "%2$s"', [$operation, (string)($params['sourceName'] ?? '')]));
				$error = (string)($params['error'] ?? '');
				if ($error !== '') {
					$notification->setParsedMessage($error);
				}
				return $notification;
			default:
				throw new UnknownNotificationException();
		}
	}
}
