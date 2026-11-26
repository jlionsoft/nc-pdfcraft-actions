<?php

declare(strict_types=1);

namespace OCA\PdfCraftActions\Listener;

use OCA\Files\Event\LoadAdditionalScriptsEvent;
use OCA\PdfCraftActions\AppInfo\Application;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\Util;

/**
 * Loads the file action registrations whenever the Files app is rendered.
 *
 * @template-implements IEventListener<Event>
 */
class LoadFilesScriptsListener implements IEventListener {
	public function handle(Event $event): void {
		if (!$event instanceof LoadAdditionalScriptsEvent) {
			return;
		}
		Util::addTranslations(Application::APP_ID);
		// Built by Vite into js/pdfcraft_actions-init.mjs
		Util::addInitScript(Application::APP_ID, Application::APP_ID . '-init');
	}
}
