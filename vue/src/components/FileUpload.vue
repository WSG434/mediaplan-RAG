<template>
  <div
    class="upload-area"
    :class="{ 'is-dragging': isDragging }"
    @dragover.prevent="isDragging = true"
    @dragleave="isDragging = false"
    @drop.prevent="onDrop"
    @click="inputRef?.click()"
  >
    <input ref="inputRef" type="file" accept=".xlsx,.xls,.csv" multiple class="sr-only" @change="onFileChange" />

    <template v-if="!uploading">
      <IconUpload :size="20" class="upload-icon" />
      <p class="upload-label">Перетащите Excel-файл или <span class="upload-link">выберите</span></p>
      <p class="upload-hint">.xlsx, .xls, .csv</p>
    </template>

    <template v-else>
      <p class="upload-status">{{ statusLabel }}</p>
      <div class="progress-bar">
        <div class="progress-fill" :style="{ '--width': progressWidth }" />
      </div>
    </template>

    <p v-if="error" class="upload-error">{{ error }}</p>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import api from '../api/client'
import { useFilesStore } from '../stores/files'
import { IconUpload } from './icons'

const emit = defineEmits<{ done: [] }>()

const filesStore = useFilesStore()
const inputRef   = ref<HTMLInputElement | null>(null)
const isDragging = ref(false)
const uploading  = ref(false)
const status     = ref('')
const error      = ref('')

const TERMINAL = ['active', 'failed']

const statusLabel = computed(() => {
  const labels: Record<string, string> = {
    queued:     'В очереди...',
    processing: 'Обрабатывается...',
    active:     'Готово',
    failed:     'Ошибка обработки',
  }
  return labels[status.value] ?? status.value
})

const progressWidth = computed(() => {
  const map: Record<string, string> = { queued: '20%', processing: '60%', active: '100%' }
  return map[status.value] ?? '10%'
})

function onDrop(e: DragEvent) {
  isDragging.value = false
  const files = e.dataTransfer?.files
  if (files?.length) uploadFiles(Array.from(files))
}

function onFileChange(e: Event) {
  const files = (e.target as HTMLInputElement).files
  if (files?.length) uploadFiles(Array.from(files))
}

async function uploadFiles(files: File[]) {
  error.value     = ''
  uploading.value = true
  status.value    = 'queued'

  const ids: number[] = []
  for (const file of files) {
    const form = new FormData()
    form.append('file', file)
    try {
      const { data } = await api.post<{ id: number }>('/files', form, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      ids.push(data.id)
    } catch (e: any) {
      error.value = e?.response?.data?.error ?? `Ошибка загрузки ${file.name}`
    }
  }

  if (ids.length) pollAll(ids)
  else uploading.value = false
}

function pollAll(ids: number[]) {
  const pending = new Set(ids)
  const interval = setInterval(async () => {
    try {
      await Promise.all([...pending].map(async id => {
        const current = await filesStore.getStatus(id)
        if (TERMINAL.includes(current)) pending.delete(id)
        if (pending.size === 0 || id === ids[ids.length - 1]) status.value = current
      }))
      if (pending.size === 0) {
        clearInterval(interval)
        uploading.value = false
        await filesStore.fetchFiles()
        emit('done')
      }
    } catch {
      clearInterval(interval)
      uploading.value = false
    }
  }, 2000)
}
</script>

<style scoped>
.upload-area {
  border: 1.5px dashed var(--border-strong);
  border-radius: var(--radius-lg);
  background: var(--bg-subtle);
  padding: var(--space-6);
  text-align: center;
  cursor: pointer;
  transition: border-color 0.15s, background 0.15s;
}

.upload-area.is-dragging {
  border-color: var(--accent);
  background: var(--bg-hover);
}

.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip: rect(0,0,0,0);
  white-space: nowrap;
}

.upload-icon {
  color: var(--text-tertiary);
  margin-bottom: var(--space-2);
}

.upload-label {
  font-size: 13px;
  color: var(--text-secondary);
  margin: 0 0 var(--space-1);
}

.upload-link {
  color: var(--accent);
}

.upload-hint {
  font-size: 12px;
  color: var(--text-tertiary);
  margin: 0;
}

.upload-status {
  font-size: 13px;
  color: var(--text-secondary);
  margin: 0 0 var(--space-3);
}

.progress-bar {
  height: 4px;
  background: var(--border);
  border-radius: 2px;
  overflow: hidden;
}

.progress-fill {
  height: 100%;
  width: var(--width, 10%);
  background: var(--accent);
  border-radius: 2px;
  transition: width 0.4s ease;
}

.upload-error {
  font-size: 12px;
  color: var(--danger);
  margin: var(--space-2) 0 0;
}
</style>
