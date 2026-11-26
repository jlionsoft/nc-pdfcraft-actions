/**
 * Registers the "PDF tools" submenu in the Files app (Nextcloud 35, @nextcloud/files v4).
 */
import type { IFileAction, INode } from '@nextcloud/files'
import type { AuditResult, FilesResult, QueueResult } from './api.ts'

import IconSplit from '@mdi/svg/svg/content-cut.svg?raw'
import IconExtract from '@mdi/svg/svg/file-export-outline.svg?raw'
import IconPdf from '@mdi/svg/svg/file-pdf-box.svg?raw'
import IconOptimize from '@mdi/svg/svg/arrow-collapse-all.svg?raw'
import IconRotate from '@mdi/svg/svg/rotate-right.svg?raw'
import IconCombine from '@mdi/svg/svg/set-merge.svg?raw'
import IconAudit from '@mdi/svg/svg/shield-search.svg?raw'
import IconMetadata from '@mdi/svg/svg/tag-text-outline.svg?raw'
import IconText from '@mdi/svg/svg/text-box-outline.svg?raw'
import IconOcr from '@mdi/svg/svg/text-recognition.svg?raw'
import { showError, showInfo, showSuccess, showWarning, TOAST_PERMANENT_TIMEOUT } from '@nextcloud/dialogs'
import { FileType, Permission, registerFileAction } from '@nextcloud/files'
import { n, t } from '@nextcloud/l10n'
import { announceCreated } from './announce.ts'
import { APP_ID, callApi, errorMessage } from './api.ts'
import { askCombine, askForm } from './dialogs.ts'

type Context = Parameters<NonNullable<IFileAction['enabled']>>[0]

const PARENT_ID = 'pdfcraft'
const PAGE_LIST = /^\s*\d+\s*(-\s*\d+\s*)?(,\s*\d+\s*(-\s*\d+\s*)?)*$/
const NUMBER = /^\s*\d+\s*$/

/** Translation with variables but without HTML escaping (output is rendered as text) */
function tt(text: string, vars: Record<string, string | number>): string {
	return t(APP_ID, text, vars, undefined, { escape: false })
}

function isPdf(node: INode): boolean {
	return node.type === FileType.File
		&& node.mime === 'application/pdf'
		&& (node.permissions & Permission.READ) !== 0
}

function pdfSelection({ nodes, folder }: Context): boolean {
	return nodes.length > 0
		&& nodes.every(isPdf)
		&& folder !== undefined
		&& (folder.permissions & Permission.CREATE) !== 0
}

const single = (context: Context) => context.nodes.length === 1 && pdfSelection(context)

function fileIdOf(node: INode): string {
	return String(node.fileid)
}

/** Runs a synchronous action that creates files and reports the result */
async function createFiles(endpoint: string, body: Record<string, unknown>): Promise<null> {
	const pending = showInfo(t(APP_ID, 'PdfCraft is working …'), { timeout: TOAST_PERMANENT_TIMEOUT })
	try {
		const { files } = await callApi<FilesResult>(endpoint, body)
		await announceCreated(files)
		showSuccess(n(APP_ID, 'Created %n item', 'Created %n items', files.length))
	} catch (error) {
		showError(errorMessage(error))
	} finally {
		pending.hideToast()
	}
	return null
}

/** Hands long-running work to a background job */
async function queue(nodes: INode[], operation: 'ocr' | 'optimize'): Promise<null[]> {
	try {
		const { queued } = await callApi<QueueResult>('queue', { fileIds: nodes.map(fileIdOf), operation })
		showSuccess(n(
			APP_ID,
			'Queued %n file. You will be notified when it is done.',
			'Queued %n files. You will be notified when they are done.',
			queued,
		))
	} catch (error) {
		showError(errorMessage(error))
	}
	return nodes.map(() => null)
}

const actions: IFileAction[] = [
	{
		id: PARENT_ID,
		displayName: () => t(APP_ID, 'PDF tools'),
		iconSvgInline: () => IconPdf,
		order: 60,
		enabled: pdfSelection,
		exec: async () => null,
	},
	{
		id: 'pdfcraft-extract',
		parent: PARENT_ID,
		order: 10,
		displayName: () => t(APP_ID, 'Extract pages …'),
		iconSvgInline: () => IconExtract,
		enabled: single,
		async exec({ nodes }) {
			const node = nodes[0]!
			const values = await askForm({
				name: tt('Extract pages from "{file}"', { file: node.basename }),
				submitLabel: t(APP_ID, 'Extract'),
				fields: [{
					key: 'pages',
					label: t(APP_ID, 'Pages'),
					placeholder: '1,3,5-8',
					helperText: t(APP_ID, 'Page numbers and ranges, e.g. 1,3,5-8'),
					pattern: PAGE_LIST,
					required: true,
				}],
			})
			return values ? createFiles('extract', { fileId: fileIdOf(node), pages: values.pages }) : null
		},
	},
	{
		id: 'pdfcraft-split',
		parent: PARENT_ID,
		order: 20,
		displayName: () => t(APP_ID, 'Split …'),
		iconSvgInline: () => IconSplit,
		enabled: single,
		async exec({ nodes }) {
			const node = nodes[0]!
			const values = await askForm({
				name: tt('Split "{file}"', { file: node.basename }),
				submitLabel: t(APP_ID, 'Split'),
				fields: [
					{
						key: 'mode',
						type: 'radio',
						label: t(APP_ID, 'Mode'),
						initial: 'every',
						options: [
							{ value: 'every', label: t(APP_ID, 'Every n pages') },
							{ value: 'before', label: t(APP_ID, 'Before the given pages') },
						],
					},
					{
						key: 'value',
						label: t(APP_ID, 'Pages'),
						placeholder: '10',
						helperText: t(APP_ID, 'Number of pages per part, or pages to split before'),
						pattern: PAGE_LIST,
						required: true,
					},
				],
				validate: (v) => (v.mode === 'every' && v.value && !NUMBER.test(v.value))
					? t(APP_ID, 'For "every n pages" enter a single number')
					: null,
			})
			return values ? createFiles('split', { fileId: fileIdOf(node), mode: values.mode, value: values.value }) : null
		},
	},
	{
		id: 'pdfcraft-pages',
		parent: PARENT_ID,
		order: 30,
		displayName: () => t(APP_ID, 'Rotate or delete pages …'),
		iconSvgInline: () => IconRotate,
		enabled: single,
		async exec({ nodes }) {
			const node = nodes[0]!
			const values = await askForm({
				name: tt('Rotate or delete pages in "{file}"', { file: node.basename }),
				submitLabel: t(APP_ID, 'Apply'),
				fields: [
					{ key: 'rotatePages', label: t(APP_ID, 'Pages to rotate'), placeholder: '1,3', pattern: PAGE_LIST },
					{
						key: 'angle',
						type: 'radio',
						label: t(APP_ID, 'Rotation'),
						initial: '90',
						options: [
							{ value: '90', label: t(APP_ID, '90° clockwise') },
							{ value: '180', label: t(APP_ID, '180°') },
							{ value: '270', label: t(APP_ID, '90° counter-clockwise') },
						],
					},
					{ key: 'deletePages', label: t(APP_ID, 'Pages to delete'), placeholder: '2,5-6', pattern: PAGE_LIST },
				],
				validate: (v) => (!v.rotatePages?.trim() && !v.deletePages?.trim())
					? t(APP_ID, 'Enter pages to rotate or to delete')
					: null,
			})
			return values
				? createFiles('edit', {
					fileId: fileIdOf(node),
					rotatePages: values.rotatePages,
					angle: Number(values.angle),
					deletePages: values.deletePages,
				})
				: null
		},
	},
	{
		id: 'pdfcraft-metadata',
		parent: PARENT_ID,
		order: 40,
		displayName: () => t(APP_ID, 'Edit title and author …'),
		iconSvgInline: () => IconMetadata,
		enabled: single,
		async exec({ nodes }) {
			const node = nodes[0]!
			const values = await askForm({
				name: tt('Document properties of "{file}"', { file: node.basename }),
				submitLabel: t(APP_ID, 'Save'),
				fields: [
					{ key: 'title', label: t(APP_ID, 'Title') },
					{ key: 'author', label: t(APP_ID, 'Author') },
				],
				validate: (v) => (!v.title?.trim() && !v.author?.trim()) ? t(APP_ID, 'Enter a title or an author') : null,
			})
			return values
				? createFiles('edit', { fileId: fileIdOf(node), title: values.title || null, author: values.author || null })
				: null
		},
	},
	{
		id: 'pdfcraft-combine',
		parent: PARENT_ID,
		order: 50,
		displayName: () => t(APP_ID, 'Combine into one PDF …'),
		iconSvgInline: () => IconCombine,
		enabled: (context) => context.nodes.length >= 2 && pdfSelection(context),
		exec: async () => null,
		async execBatch({ nodes }) {
			const files = [...nodes]
				.sort((a, b) => a.basename.localeCompare(b.basename, undefined, { numeric: true }))
				.map((node) => ({ fileId: fileIdOf(node), name: node.basename }))
			const result = await askCombine(files)
			if (result) {
				await createFiles('combine', { fileIds: result.fileIds, name: result.name })
			}
			return nodes.map(() => null)
		},
	},
	{
		id: 'pdfcraft-text',
		parent: PARENT_ID,
		order: 60,
		displayName: () => t(APP_ID, 'Extract text'),
		iconSvgInline: () => IconText,
		enabled: single,
		exec: async ({ nodes }) => createFiles('text', { fileId: fileIdOf(nodes[0]!) }),
	},
	{
		id: 'pdfcraft-audit',
		parent: PARENT_ID,
		order: 70,
		displayName: () => t(APP_ID, 'Check redactions'),
		iconSvgInline: () => IconAudit,
		enabled: single,
		async exec({ nodes }) {
			const node = nodes[0]!
			const pending = showInfo(t(APP_ID, 'PdfCraft is working …'), { timeout: TOAST_PERMANENT_TIMEOUT })
			try {
				const result = await callApi<AuditResult>('audit', { fileId: fileIdOf(node) })
				if (result.clean) {
					showSuccess(tt('No hidden text found under redactions in "{file}"', { file: node.basename }))
				} else {
					showWarning(
						tt('Possible problems in "{file}": {details}', { file: node.basename, details: result.message }),
						{ timeout: TOAST_PERMANENT_TIMEOUT },
					)
				}
			} catch (error) {
				showError(errorMessage(error))
			} finally {
				pending.hideToast()
			}
			return null
		},
	},
	{
		id: 'pdfcraft-ocr',
		parent: PARENT_ID,
		order: 80,
		displayName: () => t(APP_ID, 'Make searchable (OCR)'),
		iconSvgInline: () => IconOcr,
		enabled: pdfSelection,
		exec: async ({ nodes }) => (await queue(nodes, 'ocr'))[0] ?? null,
		execBatch: async ({ nodes }) => queue(nodes, 'ocr'),
	},
	{
		id: 'pdfcraft-optimize',
		parent: PARENT_ID,
		order: 90,
		displayName: () => t(APP_ID, 'Optimize file size'),
		iconSvgInline: () => IconOptimize,
		enabled: pdfSelection,
		exec: async ({ nodes }) => (await queue(nodes, 'optimize'))[0] ?? null,
		execBatch: async ({ nodes }) => queue(nodes, 'optimize'),
	},
]

for (const action of actions) {
	registerFileAction(action)
}
