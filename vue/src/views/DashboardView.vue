<template>
  <div class="dashboard">
    <h1>Dashboard</h1>

    <div v-if="notification" class="notification">{{ notification }}</div>

    <FileUpload @done="filesStore.fetchFiles()" />

    <FileDetailModal
      v-if="selectedFileId !== null"
      :file-id="selectedFileId"
      @close="selectedFileId = null"
    />

    <section class="files-section">
      <h2>Файлы</h2>
      <p v-if="filesStore.loading">Загрузка...</p>
      <p v-else-if="filesStore.files.length === 0">Нет файлов</p>
      <table v-else class="files-table">
        <thead>
          <tr>
            <th>Имя</th>
            <th>Команда</th>
            <th>Статус</th>
            <th>Строк</th>
            <th>Колонки</th>
            <th>Загружен</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="f in filesStore.files" :key="f.id" class="clickable-row" @click="selectedFileId = f.id">
            <td>{{ f.name }}</td>
            <td>{{ f.team ?? '—' }}</td>
            <td>
              <div class="status-cell">
                <span :class="['badge', `badge--${f.status}`]">{{ f.status }}</span>
                <button
                  v-if="f.status === 'failed' && !retrying.has(f.id)"
                  class="icon-btn"
                  title="Повторить обработку"
                  @click="handleRetry(f.id)"
                >↺</button>
                <span v-if="retrying.has(f.id)" class="retry-spinner">↺</span>
              </div>
            </td>
            <td>{{ f.rows_count ?? '—' }}</td>
            <td class="columns-cell">{{ f.columns?.join(', ') ?? '—' }}</td>
            <td>{{ new Date(f.uploaded_at).toLocaleString('ru') }}</td>
            <td class="actions-cell" @click.stop>
              <div class="actions">
                <button
                  v-if="f.status === 'active'"
                  class="icon-btn"
                  title="Архивировать"
                  @click="filesStore.archive(f.id)"
                >⊘</button>
                <template v-if="confirmDelete !== f.id">
                  <button
                    v-if="f.status !== 'archived'"
                    class="icon-btn icon-btn--danger"
                    title="Удалить файл"
                    @click="confirmDelete = f.id"
                  >✕</button>
                </template>
                <span v-else class="confirm-delete">
                  Удалить?
                  <button class="icon-btn icon-btn--danger" title="Да, удалить" @click="handleDelete(f.id)">✓</button>
                  <button class="icon-btn" title="Отмена" @click="confirmDelete = null">✕</button>
                </span>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  </div>
</template>

<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import FileUpload from '../components/FileUpload.vue'
import FileDetailModal from '../components/FileDetailModal.vue'
import { useFilesStore } from '../stores/files'

const filesStore = useFilesStore()
const retrying = ref<Set<number>>(new Set())
const confirmDelete = ref<number | null>(null)
const notification = ref<string | null>(null)
const selectedFileId = ref<number | null>(null)

const ACTIVE_STATUSES = ['queued', 'processing']
let pollTimer: ReturnType<typeof setTimeout> | null = null

function schedulePoll() {
  const hasActive = filesStore.files.some(f => ACTIVE_STATUSES.includes(f.status))
  if (hasActive) {
    pollTimer = setTimeout(async () => {
      await filesStore.fetchFiles()
      schedulePoll()
    }, 2500)
  }
}

watch(
  () => filesStore.files.map(f => f.status),
  () => {
    if (pollTimer) clearTimeout(pollTimer)
    schedulePoll()
  },
)

onMounted(() => filesStore.fetchFiles())
onUnmounted(() => { if (pollTimer) clearTimeout(pollTimer) })

async function handleRetry(id: number) {
  retrying.value.add(id)
  notification.value = null
  try {
    await filesStore.retry(id)
    notification.value = 'Файл отправлен на повторную обработку'
    setTimeout(() => { notification.value = null }, 3000)
  } finally {
    retrying.value.delete(id)
  }
}

async function handleDelete(id: number) {
  confirmDelete.value = null
  await filesStore.remove(id)
}
</script>

<style scoped>
.dashboard { max-width: 1100px; margin: 0 auto; padding: 24px; }
h1 { margin-bottom: 24px; }
.files-section { margin-top: 32px; }
h2 { margin-bottom: 12px; }
.files-table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
.files-table th, .files-table td { padding: 8px 12px; border: 1px solid #e5e7eb; text-align: left; }
.files-table th { background: #f9fafb; font-weight: 600; }
.clickable-row { cursor: pointer; }
.clickable-row:hover td { background: #f9fafb; }
.columns-cell { max-width: 280px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.actions-cell { white-space: nowrap; width: 1%; }
.actions { display: flex; align-items: center; gap: 6px; }
.status-cell { display: flex; align-items: center; gap: 6px; }
.badge { padding: 2px 8px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; white-space: nowrap; }
.badge--queued     { background: #fef3c7; color: #92400e; }
.badge--processing { background: #dbeafe; color: #1e40af; }
.badge--active     { background: #d1fae5; color: #065f46; }
.badge--failed     { background: #fee2e2; color: #991b1b; }
.badge--archived   { background: #f3f4f6; color: #6b7280; }
.icon-btn {
  background: none;
  border: none;
  cursor: pointer;
  font-size: 0.9rem;
  color: #9ca3af;
  line-height: 1;
  padding: 0;
  transition: color 0.15s;
}
.icon-btn:hover { color: #374151; }
.icon-btn--danger { color: #d1d5db; }
.icon-btn--danger:hover { color: #dc2626; }
.confirm-delete {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.8rem;
  color: #374151;
}
.retry-spinner {
  font-size: 1rem;
  color: #9ca3af;
  animation: spin 0.8s linear infinite;
  display: inline-block;
}
@keyframes spin { to { transform: rotate(360deg); } }
.notification {
  position: fixed;
  top: 16px;
  right: 16px;
  background: #d1fae5;
  color: #065f46;
  padding: 10px 16px;
  border-radius: 8px;
  font-size: 0.875rem;
  font-weight: 500;
  box-shadow: 0 2px 8px rgba(0,0,0,0.1);
  z-index: 100;
}
</style>
