<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Controller;

use OCA\PdfCraftActions\AppInfo\Application;
use OCA\PdfCraftActions\BackgroundJob\ProcessPdfJob;
use OCA\PdfCraftActions\Exception\UserFacingException;
use OCA\PdfCraftActions\Service\PdfFileService;
use OCA\PdfCraftActions\Service\PdfOperations;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\OCSController;
use OCP\BackgroundJob\IJobList;
use OCP\Files\NotPermittedException;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * OCS API behind the Files context menu actions.
 * Base URL: /ocs/v2.php/apps/pdfcraft_actions/api/v1/
 *
 * File ids are accepted as strings so that large ids survive JavaScript numbers.
 */
final class ActionController extends OCSController {
	private const MAX_QUEUE = 50;

	public function __construct(
		IRequest $request,
		private PdfOperations $operations,
		private PdfFileService $files,
		private IJobList $jobList,
		private IUserSession $userSession,
		private IL10N $l,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/extract')]
	public function extract(string $fileId, string $pages): DataResponse {
		return $this->handle(fn (string $uid): array => [
			'files' => $this->operations->extract($uid, $this->id($fileId), $pages),
		]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/split')]
	public function split(string $fileId, string $mode, string $value): DataResponse {
		return $this->handle(fn (string $uid): array => [
			'files' => $this->operations->split($uid, $this->id($fileId), $mode, $value),
		]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/edit')]
	public function edit(
		string $fileId,
		string $rotatePages = '',
		int $angle = 90,
		string $deletePages = '',
		?string $title = null,
		?string $author = null,
	): DataResponse {
		return $this->handle(fn (string $uid): array => [
			'files' => $this->operations->edit($uid, $this->id($fileId), $rotatePages, $angle, $deletePages, $title, $author),
		]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/text')]
	public function text(string $fileId): DataResponse {
		return $this->handle(fn (string $uid): array => [
			'files' => $this->operations->text($uid, $this->id($fileId)),
		]);
	}

	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/audit')]
	public function audit(string $fileId): DataResponse {
		return $this->handle(fn (string $uid): array => $this->operations->audit($uid, $this->id($fileId)));
	}

	/** @param list<string> $fileIds */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 10, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/combine')]
	public function combine(array $fileIds, string $name = ''): DataResponse {
		return $this->handle(fn (string $uid): array => [
			'files' => $this->operations->combine($uid, array_map($this->id(...), $fileIds), $name),
		]);
	}

	/** @param list<string> $fileIds */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 300)]
	#[ApiRoute(verb: 'POST', url: '/api/v1/queue')]
	public function queue(array $fileIds, string $operation): DataResponse {
		return $this->handle(function (string $uid) use ($fileIds, $operation): array {
			if (!in_array($operation, PdfOperations::BATCH_OPERATIONS, true)) {
				throw new UserFacingException($this->l->t('Unknown operation'));
			}
			$ids = array_values(array_unique(array_map($this->id(...), $fileIds)));
			if ($ids === []) {
				throw new UserFacingException($this->l->t('File not found'), Http::STATUS_NOT_FOUND);
			}
			if (count($ids) > self::MAX_QUEUE) {
				throw new UserFacingException($this->l->t('You can queue at most %s files at once', [(string)self::MAX_QUEUE]));
			}
			// Fail early for the whole selection instead of sending error notifications later
			foreach ($ids as $id) {
				$this->files->targetFolder($this->files->getPdf($uid, $id));
			}
			foreach ($ids as $id) {
				$this->jobList->add(ProcessPdfJob::class, ['uid' => $uid, 'fileId' => $id, 'operation' => $operation]);
			}
			return ['queued' => count($ids)];
		});
	}

	private function id(mixed $value): int {
		$value = (string)$value;
		if ($value === '' || !ctype_digit($value)) {
			throw new UserFacingException($this->l->t('File not found'), Http::STATUS_NOT_FOUND);
		}
		return (int)$value;
	}

	/** @param callable(string): array<string, mixed> $action */
	private function handle(callable $action): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['message' => $this->l->t('Not logged in')], Http::STATUS_UNAUTHORIZED);
		}
		try {
			return new DataResponse($action($user->getUID()));
		} catch (UserFacingException $e) {
			return new DataResponse(['message' => $e->getMessage()], $e->getHttpStatus());
		} catch (NotPermittedException $e) {
			return new DataResponse(['message' => $this->l->t('You are not allowed to do this')], Http::STATUS_FORBIDDEN);
		} catch (\Throwable $e) {
			$this->logger->error('PDF action failed', ['exception' => $e]);
			return new DataResponse(['message' => $this->l->t('An unexpected error occurred')], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
