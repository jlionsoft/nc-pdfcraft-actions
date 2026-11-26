import { createAppConfig } from '@nextcloud/vite-config'

// Output: js/pdfcraft_actions-init.mjs (loaded via Util::addInitScript)
export default createAppConfig({
	init: 'src/init.ts',
}, {
	// Inject component CSS from the JS bundle, so no extra Util::addStyle() is needed
	inlineCSS: true,
})
