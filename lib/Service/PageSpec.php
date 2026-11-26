<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Service;

/**
 * Validation for page lists like "1,3,5-8".
 */
final class PageSpec {
	public const MAX_PAGE = 10000;
	private const LIST_RE = '/^\d+(?:-\d+)?(?:,\d+(?:-\d+)?)*$/';

	/** Normalizes "1, 3, 5 - 8" to "1,3,5-8", returns null if invalid */
	public static function normalize(string $spec): ?string {
		$spec = preg_replace('/\s+/', '', $spec) ?? '';
		if ($spec === '' || preg_match(self::LIST_RE, $spec) !== 1) {
			return null;
		}
		foreach (explode(',', $spec) as $part) {
			$bounds = array_map('intval', explode('-', $part));
			if (min($bounds) < 1 || max($bounds) > self::MAX_PAGE) {
				return null;
			}
			if (count($bounds) === 2 && $bounds[0] > $bounds[1]) {
				return null;
			}
		}
		return $spec;
	}

	/** Expands a normalized list into sorted single pages: "1,3-5" -> "1,3,4,5" */
	public static function expand(string $normalized): string {
		$pages = [];
		foreach (explode(',', $normalized) as $part) {
			[$from, $to] = array_pad(array_map('intval', explode('-', $part)), 2, null);
			$to ??= $from;
			for ($page = $from; $page <= $to; $page++) {
				$pages[$page] = true;
			}
		}
		ksort($pages);
		return implode(',', array_keys($pages));
	}
}
