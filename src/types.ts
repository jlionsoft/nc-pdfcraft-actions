export interface FormField {
	key: string
	label: string
	type?: 'text' | 'radio'
	placeholder?: string
	helperText?: string
	pattern?: RegExp
	required?: boolean
	initial?: string
	options?: { value: string, label: string }[]
}

export interface FormOptions {
	name: string
	submitLabel: string
	fields: FormField[]
	/** Cross-field validation, returns an error message or null */
	validate?: (values: Record<string, string>) => string | null
}

export interface CombineFile {
	fileId: string
	name: string
}
