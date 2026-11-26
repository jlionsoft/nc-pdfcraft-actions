<script setup lang="ts">
import type { CombineFile } from '../types.ts'

import IconArrowDown from '@mdi/svg/svg/arrow-down.svg?raw'
import IconArrowUp from '@mdi/svg/svg/arrow-up.svg?raw'
import { t } from '@nextcloud/l10n'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import NcIconSvgWrapper from '@nextcloud/vue/components/NcIconSvgWrapper'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, ref } from 'vue'
import { APP_ID } from '../api.ts'

const props = defineProps<{
	files: CombineFile[]
}>()

const emit = defineEmits<{
	close: [result: { fileIds: string[], name: string } | null]
}>()

const order = ref<CombineFile[]>([...props.files])
const name = ref(t(APP_ID, 'Combined') + '.pdf')

const isValid = computed(() => name.value.trim() !== '' && !/[/\\]/.test(name.value))

function move(index: number, delta: number) {
	const target = index + delta
	if (target < 0 || target >= order.value.length) {
		return
	}
	const list = [...order.value]
	;[list[index], list[target]] = [list[target]!, list[index]!]
	order.value = list
}

function submit() {
	if (isValid.value) {
		emit('close', { fileIds: order.value.map((file) => file.fileId), name: name.value.trim() })
	}
}
</script>

<template>
	<NcDialog
		:name="t(APP_ID, 'Combine {count} PDF files', { count: files.length })"
		:open="true"
		size="normal"
		@update:open="(open: boolean) => !open && emit('close', null)">
		<form class="pdfcraft-combine" @submit.prevent="submit">
			<h3>{{ t(APP_ID, 'Order') }}</h3>
			<ol class="pdfcraft-combine__list">
				<li v-for="(file, index) in order" :key="file.fileId">
					<span class="pdfcraft-combine__name">{{ file.name }}</span>
					<NcButton
						variant="tertiary"
						:aria-label="t(APP_ID, 'Move up')"
						:disabled="index === 0"
						@click="move(index, -1)">
						<template #icon>
							<NcIconSvgWrapper :svg="IconArrowUp" />
						</template>
					</NcButton>
					<NcButton
						variant="tertiary"
						:aria-label="t(APP_ID, 'Move down')"
						:disabled="index === order.length - 1"
						@click="move(index, 1)">
						<template #icon>
							<NcIconSvgWrapper :svg="IconArrowDown" />
						</template>
					</NcButton>
				</li>
			</ol>
			<NcTextField v-model="name" :label="t(APP_ID, 'File name')" />
			<button type="submit" hidden />
		</form>

		<template #actions>
			<NcButton variant="tertiary" @click="emit('close', null)">
				{{ t(APP_ID, 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!isValid" @click="submit">
				{{ t(APP_ID, 'Combine') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.pdfcraft-combine {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
}

.pdfcraft-combine__list li {
	display: flex;
	align-items: center;
	gap: var(--default-grid-baseline);
}

.pdfcraft-combine__name {
	flex: 1;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}
</style>
