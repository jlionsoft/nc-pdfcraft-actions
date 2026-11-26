import type { CreatedNode } from './api.ts'

import { emit } from '@nextcloud/event-bus'
import { defaultRootPath, getClient, getDefaultPropfind, resultToNode } from '@nextcloud/files/dav'

const client = getClient()

/** Tells the Files app about new nodes so they appear without a reload */
export async function announceCreated(created: CreatedNode[]): Promise<void> {
	for (const item of created) {
		try {
			const stat = await client.stat(`${defaultRootPath}${item.path}`, {
				details: true,
				data: getDefaultPropfind(),
			})
			// eslint-disable-next-line @typescript-eslint/no-explicit-any
			emit('files:node:created', resultToNode((stat as any).data))
		} catch {
			// Not fatal: the file exists, the list only needs a manual reload.
		}
	}
}
