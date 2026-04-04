<template>
  <div
    class="upload-area"
    :class="{ 'drag-over': isDragging }"
    @dragover.prevent="isDragging = true"
    @dragleave="isDragging = false"
    @drop.prevent="onDrop"
  >
    <input
      ref="inputRef"
      type="file"
      accept=".xlsx,.xls"
      class="hidden"
      @change="onFileChange"
    />

    <div v-if="!uploading" class="upload-prompt" @click="inputRef?.click()">
      <p>Перетащите Excel-файл или <span class="link">выберите</span></p>
      <p class="hint">.xlsx, .xls</p>
    </div>

    <div v-else class="upload-status">
      <p>{{ statusLabel }}</p>
      <div class="progress-bar">
        <div class="progress-fill" :style="{ width: progressWidth }" />
      </div>
    </div>

    <div v-if="error" class="error">{{ error }}</div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed } from 'vue'
import api from '../api/client'
import { useFilesStore } from '../stores/files'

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
  const file = e.dataTransfer?.files[0]
  if (file) uploadFile(file)
}

function onFileChange(e: Event) {
  const file = (e.target as HTMLInputElement).files?.[0]
  if (file) uploadFile(file)
}

async function uploadFile(file: File) {
  error.value    = ''
  uploading.value = true
  status.value   = 'queued'

  const form = new FormData()
  form.append('file', file)

  let fileId: number
  try {
    const { data } = await api.post<{ id: number }>('/files', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    fileId = data.id
  } catch (e: any) {
    const msg = e?.response?.data?.error ?? 'Ошибка загрузки'
    error.value = msg
    uploading.value = false
    return
  }

  await poll(fileId)
}

async function poll(id: number) {
  const interval = setInterval(async () => {
    try {
      const current = await filesStore.getStatus(id)
      status.value = current
      if (TERMINAL.includes(current)) {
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
  border: 2px dashed #ccc;
  border-radius: 8px;
  padding: 32px;
  text-align: center;
  cursor: pointer;
  transition: border-color 0.2s;
}
.upload-area.drag-over { border-color: #4f46e5; }
.hidden { display: none; }
.upload-prompt p { margin: 4px 0; }
.link { color: #4f46e5; text-decoration: underline; }
.hint { font-size: 0.8rem; color: #888; }
.progress-bar { height: 6px; background: #eee; border-radius: 3px; margin-top: 12px; }
.progress-fill { height: 100%; background: #4f46e5; border-radius: 3px; transition: width 0.4s; }
.error { color: #dc2626; margin-top: 8px; font-size: 0.9rem; }
</style>
