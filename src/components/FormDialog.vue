<script setup lang="ts">
import type { FormField } from '../types.ts'

import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCheckboxRadioSwitch from '@nextcloud/vue/components/NcCheckboxRadioSwitch'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, reactive } from 'vue'
import { APP_ID } from '../api.ts'

const props = defineProps<{
	name: string
	submitLabel: string
	fields: FormField[]
	validate?: (values: Record<string, string>) => string | null
}>()

const emit = defineEmits<{
	close: [values: Record<string, string> | null]
}>()

const values = reactive<Record<string, string>>(Object.fromEntries(props.fields.map((field) => [field.key, field.initial ?? ''])))

function fieldError(field: FormField): string | null {
	const value = (values[field.key] ?? '').trim()
	if (value === '') {
		return field.required ? t(APP_ID, 'This field is required') : null
	}
	if (field.pattern && !field.pattern.test(value)) {
		return t(APP_ID, 'Invalid input')
	}
	return null
}

function helperText(field: FormField): string {
	const error = fieldError(field)
	return (values[field.key] ?? '') !== '' && error ? error : (field.helperText ?? '')
}

const formError = computed(() => props.validate?.(values) ?? null)
const isValid = computed(() => props.fields.every((field) => fieldError(field) === null) && formError.value === null)

function submit() {
	if (isValid.value) {
		emit('close', { ...values })
	}
}

function cancel() {
	emit('close', null)
}
</script>

<template>
	<NcDialog :name="name" :open="true" size="small" @update:open="(open: boolean) => !open && cancel()">
		<form class="pdfcraft-form" @submit.prevent="submit">
			<template v-for="field in fields" :key="field.key">
				<fieldset v-if="field.type === 'radio'" class="pdfcraft-form__radio">
					<legend>{{ field.label }}</legend>
					<NcCheckboxRadioSwitch
						v-for="option in field.options"
						:key="option.value"
						v-model="values[field.key]"
						type="radio"
						:name="field.key"
						:value="option.value">
						{{ option.label }}
					</NcCheckboxRadioSwitch>
				</fieldset>
				<NcTextField
					v-else
					v-model="values[field.key]"
					:label="field.label"
					:placeholder="field.placeholder"
					:helper-text="helperText(field)"
					:error="(values[field.key] ?? '') !== '' && fieldError(field) !== null" />
			</template>
			<p v-if="formError" class="pdfcraft-form__error">
				{{ formError }}
			</p>
			<!-- lets Enter submit the form -->
			<button type="submit" hidden />
		</form>

		<template #actions>
			<NcButton variant="tertiary" @click="cancel">
				{{ t(APP_ID, 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!isValid" @click="submit">
				{{ submitLabel }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.pdfcraft-form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
}

.pdfcraft-form__radio legend {
	font-weight: bold;
}

.pdfcraft-form__error {
	color: var(--color-text-error, var(--color-error));
}
</style>
