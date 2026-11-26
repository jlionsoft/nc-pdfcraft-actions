import type { CombineFile, FormOptions } from './types.ts'

import { spawnDialog } from '@nextcloud/vue/functions/dialog'
import CombineDialog from './components/CombineDialog.vue'
import FormDialog from './components/FormDialog.vue'

export async function askForm(options: FormOptions): Promise<Record<string, string> | null> {
	const result = await spawnDialog(FormDialog, { ...options })
	return (result ?? null) as Record<string, string> | null
}

export async function askCombine(files: CombineFile[]): Promise<{ fileIds: string[], name: string } | null> {
	const result = await spawnDialog(CombineDialog, { files })
	return (result ?? null) as { fileIds: string[], name: string } | null
}
