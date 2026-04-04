<template>
  <Teleport to="body">
    <div class="overlay" @click.self="$emit('close')">
      <div class="modal">
        <div class="modal-header">
          <div>
            <div class="modal-title">{{ detail?.name }}</div>
            <div class="modal-meta">
              <span v-if="detail?.team">{{ detail.team }}</span>
              <span :class="['badge', `badge--${detail?.status}`]">{{ detail?.status }}</span>
              <span class="meta-text">{{ detail?.rows_count ?? 0 }} строк</span>
              <span v-if="detail?.failed_rows_count" class="meta-text meta-text--warn">
                {{ detail.failed_rows_count }} с ошибкой
              </span>
            </div>
          </div>
          <button class="close-btn" @click="$emit('close')">✕</button>
        </div>

        <div v-if="loading" class="modal-loading">Загрузка...</div>

        <template v-else-if="detail">
          <div class="columns-section">
            <div class="section-label">Колонки</div>
            <div class="columns-list">
              <span v-for="col in detail.columns" :key="col" class="col-chip">{{ col }}</span>
            </div>
          </div>

          <div class="rows-section">
            <div class="section-label">
              Данные
              <span class="meta-text">страница {{ detail.page }}</span>
            </div>
            <div class="table-wrap">
              <table class="rows-table">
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
              <button class="page-btn" :disabled="detail.page <= 1" @click="loadPage(detail.page - 1)">← Назад</button>
              <span class="meta-text">{{ detail.page }}</span>
              <button class="page-btn" :disabled="detail.rows.length < detail.limit" @click="loadPage(detail.page + 1)">Далее →</button>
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
  background: rgba(0, 0, 0, 0.4);
  z-index: 200;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 24px;
}
.modal {
  background: #fff;
  border-radius: 10px;
  width: 100%;
  max-width: 900px;
  max-height: 80vh;
  display: flex;
  flex-direction: column;
  box-shadow: 0 8px 32px rgba(0,0,0,0.15);
  overflow: hidden;
}
.modal-header {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  padding: 20px 24px 16px;
  border-bottom: 1px solid #e5e5e5;
  flex-shrink: 0;
}
.modal-title { font-size: 0.95rem; font-weight: 600; color: #111; margin-bottom: 6px; }
.modal-meta { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.close-btn {
  background: none;
  border: none;
  cursor: pointer;
  font-size: 0.85rem;
  color: #aaa;
  padding: 2px;
  line-height: 1;
  transition: color 0.15s;
  flex-shrink: 0;
}
.close-btn:hover { color: #333; }
.modal-loading { padding: 40px; text-align: center; color: #888; font-size: 0.9rem; }
.columns-section {
  padding: 16px 24px;
  border-bottom: 1px solid #e5e5e5;
  flex-shrink: 0;
}
.rows-section {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  flex: 1;
}
.section-label {
  font-size: 0.75rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #888;
  margin-bottom: 8px;
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 12px 24px 0;
}
.columns-list { display: flex; flex-wrap: wrap; gap: 6px; }
.col-chip {
  font-size: 0.75rem;
  padding: 2px 8px;
  border-radius: 4px;
  background: #f3f4f6;
  color: #374151;
  border: 1px solid #e5e7eb;
}
.table-wrap { overflow: auto; flex: 1; padding: 0 24px; }
.rows-table { width: 100%; border-collapse: collapse; font-size: 0.8rem; white-space: nowrap; }
.rows-table th {
  position: sticky;
  top: 0;
  background: #f9fafb;
  padding: 6px 12px;
  text-align: left;
  font-weight: 600;
  font-size: 0.72rem;
  color: #6b7280;
  border-bottom: 1px solid #e5e5e5;
}
.rows-table td { padding: 5px 12px; border-bottom: 1px solid #f3f4f6; color: #374151; }
.rows-table tbody tr:hover td { background: #f9fafb; }
.pagination {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 24px;
  border-top: 1px solid #e5e5e5;
  flex-shrink: 0;
}
.page-btn {
  background: none;
  border: 1px solid #e5e5e5;
  border-radius: 6px;
  padding: 4px 12px;
  font-size: 0.8rem;
  cursor: pointer;
  color: #374151;
  transition: background 0.15s;
}
.page-btn:hover:not(:disabled) { background: #f3f4f6; }
.page-btn:disabled { opacity: 0.4; cursor: default; }
.badge { padding: 2px 7px; border-radius: 4px; font-size: 0.72rem; font-weight: 500; }
.badge--queued     { background: #fef3c7; color: #92400e; }
.badge--processing { background: #dbeafe; color: #1e40af; }
.badge--active     { background: #d1fae5; color: #065f46; }
.badge--failed     { background: #fee2e2; color: #991b1b; }
.badge--archived   { background: #f3f4f6; color: #6b7280; }
.meta-text { font-size: 0.8rem; color: #888; }
.meta-text--warn { color: #dc2626; }
</style>
