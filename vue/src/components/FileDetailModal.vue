<template>
  <Teleport to="body">
    <div class="overlay" @click.self="$emit('close')">
      <div class="modal">
        <div class="modal-header">
          <div class="modal-info">
            <p class="modal-title">{{ detail?.name }}</p>
            <div class="modal-meta">
              <span v-if="detail?.project" class="meta-text">{{ detail.project }}</span>
              <AppBadge v-if="detail?.status" :status="detail.status" />
              <span class="meta-text">{{ detail?.rows_count ?? 0 }} строк</span>
              <span v-if="detail?.failed_rows_count" class="meta-text meta-warn">
                {{ detail.failed_rows_count }} с ошибкой
              </span>
            </div>
          </div>
          <AppButton title="Закрыть" @click="$emit('close')">
            <IconClose :size="15" />
          </AppButton>
        </div>

        <div v-if="loading" class="modal-loading">
          <AppSpinner :size="18" />
        </div>

        <template v-else-if="detail">
          <div class="columns-section">
            <p class="section-label">Колонки</p>
            <div class="chip-list">
              <span v-for="col in detail.columns" :key="col" class="chip">{{ col }}</span>
            </div>
          </div>

          <div class="rows-section">
            <p class="section-label">
              Данные
              <span class="meta-text">страница {{ detail.page }}</span>
            </p>
            <div class="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th v-for="col in detail.columns" :key="col">{{ col }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(row, i) in detail.rows" :key="i">
                    <td v-for="col in detail.columns" :key="col">{{ row[col] ?? '—' }}</td>
                  </tr>
                </tbody>
              </table>
            </div>

            <div class="pagination">
              <AppButton variant="outline" :disabled="detail.page <= 1" @click="loadPage(detail.page - 1)">
                ← Назад
              </AppButton>
              <span class="meta-text">{{ detail.page }}</span>
              <AppButton variant="outline" :disabled="detail.rows.length < detail.limit" @click="loadPage(detail.page + 1)">
                Далее →
              </AppButton>
            </div>
          </div>
        </template>
      </div>
    </div>
  </Teleport>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue'
import { useFilesStore, type MediaFileDetail } from '../stores/files'
import AppBadge from './ui/AppBadge.vue'
import AppButton from './ui/AppButton.vue'
import AppSpinner from './ui/AppSpinner.vue'
import { IconClose } from './icons'

const props = defineProps<{ fileId: number }>()
defineEmits<{ close: [] }>()

const filesStore = useFilesStore()
const detail = ref<MediaFileDetail | null>(null)
const loading = ref(true)

async function loadPage(page: number) {
  loading.value = true
  detail.value = await filesStore.fetchDetail(props.fileId, page)
  loading.value = false
}

watch(() => props.fileId, () => loadPage(1), { immediate: true })
</script>

<style scoped>
.overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  z-index: 200;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-5);
}

.modal {
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: var(--radius-xl);
  width: 100%;
  max-width: 900px;
  max-height: 80vh;
  display: flex;
  flex-direction: column;
  box-shadow: var(--shadow-md);
  overflow: hidden;
}

/* ─── Header ────────────────────── */
.modal-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: var(--space-4);
  padding: var(--space-5);
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}

.modal-info {
  min-width: 0;
}

.modal-title {
  font-size: 14px;
  font-weight: 600;
  color: var(--text);
  margin: 0 0 var(--space-2);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.modal-meta {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  flex-wrap: wrap;
}

/* ─── Loading ───────────────────── */
.modal-loading {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: var(--space-7);
}

/* ─── Columns section ───────────── */
.columns-section {
  padding: var(--space-4) var(--space-5);
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}

/* ─── Rows section ──────────────── */
.rows-section {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  flex: 1;
}

.section-label {
  display: flex;
  align-items: center;
  gap: var(--space-2);
  font-size: 11px;
  font-weight: 500;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--text-tertiary);
  margin: 0 0 var(--space-2);
}

.rows-section .section-label {
  padding: var(--space-3) var(--space-5) 0;
}

/* ─── Chips ─────────────────────── */
.chip-list {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-1);
}

.chip {
  font-size: 11px;
  font-weight: 500;
  padding: 2px 7px;
  border-radius: var(--radius-sm);
  background: var(--bg-subtle);
  color: var(--text-secondary);
  border: 1px solid var(--border);
}

/* ─── Table ─────────────────────── */
.table-wrap {
  overflow: auto;
  flex: 1;
  padding: 0 var(--space-5);
}

table {
  width: 100%;
  border-collapse: collapse;
  white-space: nowrap;
}

thead th {
  position: sticky;
  top: 0;
  background: var(--bg-subtle);
  padding: 6px 12px;
  text-align: left;
  font-size: 11px;
  font-weight: 500;
  text-transform: uppercase;
  letter-spacing: 0.06em;
  color: var(--text-tertiary);
  border-bottom: 1px solid var(--border);
}

tbody td {
  padding: 6px 12px;
  border-bottom: 1px solid var(--border);
  font-size: 13px;
  color: var(--text);
}

tbody tr:hover td {
  background: var(--bg-hover);
}

/* ─── Pagination ────────────────── */
.pagination {
  display: flex;
  align-items: center;
  gap: var(--space-3);
  padding: var(--space-3) var(--space-5);
  border-top: 1px solid var(--border);
  flex-shrink: 0;
}

/* ─── Shared ────────────────────── */
.meta-text {
  font-size: 12px;
  color: var(--text-secondary);
}

.meta-warn {
  color: var(--danger);
}
</style>
