<template>
  <div class="dashboard">
    <h1 class="page-title">Dashboard</h1>

    <FileUpload @done="filesStore.fetchFiles()" />

    <FileDetailModal
      v-if="selectedFileId !== null"
      :file-id="selectedFileId"
      @close="selectedFileId = null"
    />

    <section class="files-section">
      <div class="section-header">
        <span class="section-title">Файлы</span>
        <span v-if="filesStore.files.length" class="file-count">{{ filesStore.files.length }}</span>
      </div>

      <div class="table-container">
        <div v-if="filesStore.loading" class="table-placeholder">
          <AppSpinner :size="16" />
          <span>Загрузка...</span>
        </div>
        <div v-else-if="filesStore.files.length === 0" class="table-placeholder">
          Нет файлов
        </div>
        <table v-else>
          <thead>
            <tr>
              <th class="col-name">Имя</th>
              <th class="col-status">Статус</th>
              <th class="col-team">Команда</th>
              <th class="col-rows">Строк</th>
              <th class="col-cols">Колонки</th>
              <th class="col-date">Загружен</th>
              <th class="col-actions"></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="f in filesStore.files"
              :key="f.id"
              class="file-row"
              @click="selectedFileId = f.id"
            >
              <td class="col-name">
                <span class="file-name">
                  <IconFile :size="13" class="file-icon" />
                  {{ f.name }}
                </span>
              </td>
              <td class="col-status">
                <span class="status-cell">
                  <AppBadge :status="f.status" />
                  <AppButton
                    v-if="f.status === 'failed' && !retrying.has(f.id)"
                    title="Повторить"
                    @click.stop="handleRetry(f.id)"
                  >
                    <IconRefresh :size="12" />
                  </AppButton>
                  <AppSpinner v-if="retrying.has(f.id)" :size="12" />
                </span>
              </td>
              <td class="col-team cell-muted">{{ f.team ?? '—' }}</td>
              <td class="col-rows cell-muted cell-num">{{ f.rows_count ?? '—' }}</td>
              <td class="col-cols cell-muted cell-truncate">{{ f.columns?.join(', ') ?? '—' }}</td>
              <td class="col-date cell-muted">{{ fmtDate(f.uploaded_at) }}</td>
              <td class="col-actions" @click.stop>
                <span class="row-actions">
                  <template v-if="confirmDelete !== f.id">
                    <AppButton
                      v-if="f.status === 'active'"
                      title="Архивировать"
                      @click="filesStore.archive(f.id)"
                    >
                      <IconArchive :size="13" />
                    </AppButton>
                    <AppButton
                      v-if="f.status !== 'archived'"
                      variant="danger"
                      title="Удалить"
                      @click="confirmDelete = f.id"
                    >
                      <IconTrash :size="13" />
                    </AppButton>
                  </template>
                  <template v-else>
                    <span class="confirm-label">Удалить?</span>
                    <AppButton variant="danger" title="Да" @click="handleDelete(f.id)">
                      <IconCheck :size="12" />
                    </AppButton>
                    <AppButton title="Отмена" @click="confirmDelete = null">
                      <IconClose :size="12" />
                    </AppButton>
                  </template>
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <Teleport to="body">
      <Transition name="toast">
        <div v-if="notification" class="toast">{{ notification }}</div>
      </Transition>
    </Teleport>
  </div>
</template>

<script setup lang="ts">
import { onMounted, onUnmounted, ref, watch } from 'vue'
import FileUpload from '../components/FileUpload.vue'
import FileDetailModal from '../components/FileDetailModal.vue'
import AppBadge from '../components/ui/AppBadge.vue'
import AppButton from '../components/ui/AppButton.vue'
import AppSpinner from '../components/ui/AppSpinner.vue'
import { IconFile, IconArchive, IconTrash, IconRefresh, IconCheck, IconClose } from '../components/icons'
import { useFilesStore } from '../stores/files'

const filesStore = useFilesStore()
const retrying = ref<Set<number>>(new Set())
const confirmDelete = ref<number | null>(null)
const notification = ref<string | null>(null)
const selectedFileId = ref<number | null>(null)

const ACTIVE_STATUSES = ['queued', 'processing']
let pollTimer: ReturnType<typeof setTimeout> | null = null

function fmtDate(iso: string) {
  return new Date(iso).toLocaleString('ru', {
    day: '2-digit', month: '2-digit', year: '2-digit',
    hour: '2-digit', minute: '2-digit',
  })
}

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
.dashboard {
  max-width: 1080px;
  margin: 0 auto;
}

.page-title {
  font-size: 20px;
  font-weight: 600;
  letter-spacing: -0.01em;
  color: var(--text);
  margin: 0 0 var(--space-5);
}

/* ─── Section ─────────────────────────────────────── */
.files-section {
  margin-top: var(--space-6);
}

.section-header {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}

.section-title {
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
}

.file-count {
  font-size: 11px;
  font-weight: 500;
  color: var(--text-tertiary);
  background: var(--bg-subtle);
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 1px 7px;
  line-height: 1.6;
}

/* ─── Table wrapper ───────────────────────────────── */
.table-container {
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  overflow: hidden;
}

.table-placeholder {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-2);
  padding: var(--space-7);
  color: var(--text-tertiary);
}

/* ─── Table ───────────────────────────────────────── */
table {
  width: 100%;
  border-collapse: collapse;
}

thead th {
  padding: 7px 12px;
  background: var(--bg-subtle);
  font-size: 11px;
  font-weight: 500;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--text-tertiary);
  text-align: left;
  border-bottom: 1px solid var(--border);
  white-space: nowrap;
}

tbody td {
  padding: 9px 12px;
  border-bottom: 1px solid var(--border);
  font-size: 13px;
  color: var(--text);
  vertical-align: middle;
}

tbody tr:last-child td {
  border-bottom: none;
}

.file-row {
  cursor: pointer;
  transition: background 0.1s;
}

.file-row:hover td {
  background: var(--bg-hover);
}

/* ─── Cell variants ───────────────────────────────── */
.cell-muted  { color: var(--text-secondary) !important; }
.cell-num    { text-align: right; font-variant-numeric: tabular-nums; }
.cell-truncate {
  max-width: 200px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

/* ─── Column sizing ───────────────────────────────── */
.col-name    { width: 30%; }
.col-status  { width: 140px; }
.col-team    { width: 110px; }
.col-rows    { width: 70px; text-align: right; }
.col-date    { width: 130px; white-space: nowrap; }
.col-actions { width: 80px; white-space: nowrap; }

/* ─── File name ───────────────────────────────────── */
.file-name {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  font-weight: 500;
}

.file-icon {
  color: var(--text-tertiary);
  flex-shrink: 0;
}

/* ─── Status cell ─────────────────────────────────── */
.status-cell {
  display: inline-flex;
  align-items: center;
  gap: var(--space-1);
}

/* ─── Row actions ─────────────────────────────────── */
.row-actions {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  opacity: 0;
  transition: opacity 0.15s;
}

.file-row:hover .row-actions {
  opacity: 1;
}

.confirm-label {
  font-size: 11px;
  color: var(--text-secondary);
  padding: 0 var(--space-1);
  white-space: nowrap;
}

/* ─── Toast ───────────────────────────────────────── */
.toast {
  position: fixed;
  top: 16px;
  right: 16px;
  padding: 10px 16px;
  border-radius: var(--radius-lg);
  font-size: 13px;
  font-weight: 500;
  box-shadow: var(--shadow-md);
  max-width: 320px;
  z-index: 1000;
  background: var(--status-active-bg);
  color: var(--status-active-text);
  border: 1px solid var(--border);
}

.toast-enter-active,
.toast-leave-active { transition: opacity 0.2s, transform 0.2s; }
.toast-enter-from,
.toast-leave-to     { opacity: 0; transform: translateY(-4px); }
</style>
