import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

export const APP_ID = 'pdfcraft_actions'

export interface CreatedNode {
	fileId: number
	name: string
	/** Path relative to the user's root folder, starting with "/" */
	path: string
}

export interface FilesResult { files: CreatedNode[] }
export interface AuditResult { clean: boolean, message: string }
export interface QueueResult { queued: number }

export async function callApi<T>(endpoint: string, body: Record<string, unknown>): Promise<T> {
	const response = await axios.post(
		generateOcsUrl('/apps/{appId}/api/v1/{endpoint}', { appId: APP_ID, endpoint }),
		body,
		{ headers: { 'OCS-APIRequest': 'true' } },
	)
	return response.data.ocs.data as T
}

export function errorMessage(error: unknown): string {
	const e = error as { response?: { data?: { ocs?: { data?: { message?: string } } } }, message?: string }
	return e.response?.data?.ocs?.data?.message ?? e.message ?? String(error)
}
