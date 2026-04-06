<template>
  <div class="dashboard">
    <h1 class="page-title">Dashboard</h1>

    <FileUpload @done="onFileDone" />

    <FileDetailModal
      v-if="selectedFileId !== null"
      :file-id="selectedFileId"
      @close="selectedFileId = null"
    />

    <!-- KPI cards -->
    <section class="kpi-section">
      <div v-if="dashStore.loading" class="kpi-placeholder">
        <AppSpinner :size="14" />
      </div>
      <template v-else-if="dashStore.data">
        <div class="kpi-card">
          <span class="kpi-value">{{ dashStore.data.summary.total_files }}</span>
          <span class="kpi-label">Активных файлов</span>
        </div>
        <div class="kpi-card">
          <span class="kpi-value">{{ dashStore.data.summary.total_rows.toLocaleString('ru') }}</span>
          <span class="kpi-label">Строк данных</span>
        </div>
        <div class="kpi-card">
          <span class="kpi-value">{{ dashStore.data.summary.projects_count }}</span>
          <span class="kpi-label">Проектов</span>
        </div>
      </template>
    </section>

    <!-- Bar chart: rows by team -->
    <section v-if="dashStore.data && dashStore.data.by_project.length > 0" class="chart-section">
      <span class="section-title">Строк по командам</span>
      <div class="chart-wrap">
        <canvas ref="chartCanvas" />
      </div>
    </section>

    <!-- Files table -->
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
              <th class="col-team">Проект</th>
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
              <td class="col-team cell-muted">{{ f.project ?? '—' }}</td>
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
                      v-if="f.status === 'archived'"
                      title="Восстановить"
                      @click="filesStore.restore(f.id)"
                    >
                      <IconUnarchive :size="13" />
                    </AppButton>
                    <AppButton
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
import { onMounted, onUnmounted, ref, watch, nextTick } from 'vue'
import {
  Chart,
  BarController, BarElement,
  CategoryScale, LinearScale,
  Tooltip,
} from 'chart.js'
import FileUpload from '../components/FileUpload.vue'
import FileDetailModal from '../components/FileDetailModal.vue'
import AppBadge from '../components/ui/AppBadge.vue'
import AppButton from '../components/ui/AppButton.vue'
import AppSpinner from '../components/ui/AppSpinner.vue'
import { IconFile, IconArchive, IconUnarchive, IconTrash, IconRefresh, IconCheck, IconClose } from '../components/icons'
import { useFilesStore } from '../stores/files'
import { useDashboardStore } from '../stores/dashboard'

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip)

const filesStore   = useFilesStore()
const dashStore    = useDashboardStore()
const retrying     = ref<Set<number>>(new Set())
const confirmDelete = ref<number | null>(null)
const notification  = ref<string | null>(null)
const selectedFileId = ref<number | null>(null)
const chartCanvas   = ref<HTMLCanvasElement | null>(null)

let chart: Chart | null = null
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

watch(
  () => dashStore.data,
  async (data) => {
    if (!data || data.by_project.length === 0) return
    await nextTick()
    renderChart()
  },
)

function renderChart() {
  if (!chartCanvas.value) return
  chart?.destroy()

  const byTeam = dashStore.data!.by_project
  const style  = getComputedStyle(document.documentElement)
  const accent = style.getPropertyValue('--accent').trim() || '#5c6af6'
  const border = style.getPropertyValue('--border').trim() || '#e4e4e7'
  const textSecondary = style.getPropertyValue('--text-secondary').trim() || '#6b6b78'

  chart = new Chart(chartCanvas.value, {
    type: 'bar',
    data: {
      labels: byTeam.map(t => t.project ?? 'Без команды'),
      datasets: [{
        data: byTeam.map(t => t.rows),
        backgroundColor: accent,
        borderRadius: 4,
        borderSkipped: false,
      }],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: ctx => ` ${(ctx.parsed.y ?? 0).toLocaleString('ru')} строк`,
          },
        },
      },
      scales: {
        x: {
          grid: { color: border },
          ticks: { color: textSecondary, font: { size: 12 } },
        },
        y: {
          beginAtZero: true,
          grid: { color: border },
          ticks: { color: textSecondary, font: { size: 12 } },
        },
      },
    },
  })
}

onMounted(async () => {
  await Promise.all([filesStore.fetchFiles(), dashStore.fetchDashboard()])
})

onUnmounted(() => {
  if (pollTimer) clearTimeout(pollTimer)
  chart?.destroy()
})

async function onFileDone() {
  await Promise.all([filesStore.fetchFiles(), dashStore.fetchDashboard()])
}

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
  dashStore.fetchDashboard()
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

/* ─── KPI cards ───────────────────────────────────── */
.kpi-section {
  display: flex;
  gap: var(--space-4);
  margin-bottom: var(--space-5);
}

.kpi-placeholder {
  display: flex;
  align-items: center;
  padding: var(--space-4);
  color: var(--text-tertiary);
}

.kpi-card {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: var(--space-4) var(--space-5);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  background: var(--bg-subtle);
}

.kpi-value {
  font-size: 24px;
  font-weight: 600;
  color: var(--text);
  letter-spacing: -0.02em;
  font-variant-numeric: tabular-nums;
}

.kpi-label {
  font-size: 12px;
  color: var(--text-tertiary);
  font-weight: 500;
}

/* ─── Chart ───────────────────────────────────────── */
.chart-section {
  margin-bottom: var(--space-6);
}

.chart-wrap {
  height: 180px;
  margin-top: var(--space-3);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  padding: var(--space-4);
  background: var(--bg-subtle);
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
