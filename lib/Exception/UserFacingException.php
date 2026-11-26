<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Exception;

use OCP\AppFramework\Http;

/**
 * An error whose (already translated) message is safe to show to the user.
 */
class UserFacingException extends \RuntimeException {
	public function __construct(
		string $message,
		private int $httpStatus = Http::STATUS_BAD_REQUEST,
		?\Throwable $previous = null,
	) {
		parent::__construct($message, 0, $previous);
	}

	public function getHttpStatus(): int {
		return $this->httpStatus;
	}
}
