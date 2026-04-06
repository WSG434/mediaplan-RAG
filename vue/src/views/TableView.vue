<template>
  <div class="table-view">
    <div class="view-header">
      <div class="toolbar">
        <h1 class="page-title">Таблица</h1>

        <input
          v-model="searchQuery"
          class="search-input"
          placeholder="Поиск по всем полям..."
          @input="onSearchInput"
        />

        <div class="toolbar-right">
          <span class="row-count">
            {{ rows.length.toLocaleString('ru') }}
            <template v-if="!filtered"> из {{ total.toLocaleString('ru') }}</template>
          </span>
          <button class="ctrl-btn" :class="{ 'ctrl-btn--active': showFilters }" @click="showFilters = true">
            Фильтры
            <span v-if="activeFilterCount" class="filter-badge">{{ activeFilterCount }}</span>
          </button>
          <div class="col-picker-wrap" v-click-outside="closeColPanel">
            <button class="ctrl-btn" :class="{ 'ctrl-btn--active': showColPanel }" @click="toggleColPanel">
              Колонки <span class="col-badge">{{ displayColumns.length }}/{{ columns.length }}</span>
            </button>
            <div v-if="showColPanel" class="col-panel">
              <div class="col-panel-actions">
                <button class="panel-link" @click="selectAll">Все</button>
                <button class="panel-link" @click="deselectAll">Снять</button>
              </div>
              <div class="col-list">
                <label v-for="col in columns" :key="col" class="col-item">
                  <input type="checkbox" class="col-checkbox" :checked="visibleCols.has(col)" @change="toggleCol(col)" />
                  <span class="col-label">{{ col }}</span>
                </label>
              </div>
              <div v-if="presets.length" class="presets-section">
                <span class="presets-label">Пресеты</span>
                <div class="preset-chips">
                  <button v-for="p in presets" :key="p.name" class="preset-chip" @click="applyPreset(p)">{{ p.name }}</button>
                  <button v-for="p in presets" :key="'del-' + p.name" class="preset-del" @click.stop="deletePreset(p.name)">×</button>
                </div>
              </div>
              <div class="save-preset">
                <input v-model="newPresetName" class="preset-input" placeholder="Название пресета" @keydown.enter="savePreset" />
                <button class="panel-link" :disabled="!newPresetName.trim()" @click="savePreset">Сохранить</button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Filters modal -->
    <Teleport to="body">
      <div v-if="showFilters" class="filters-overlay" @click.self="showFilters = false">
        <div class="filters-modal">
          <div class="filters-header">
            <span class="filters-title">Фильтры</span>
            <div class="filters-header-actions">
              <button v-if="hasActiveFilters" class="clear-link" @click="clearFilters">Сбросить</button>
              <button class="close-btn" @click="showFilters = false">×</button>
            </div>
          </div>

          <div class="filters-body">
            <div class="filter-group">
              <label class="filter-label">Проект</label>
              <select v-model="selectedTeam" class="ctrl-select w-full" @change="reload">
                <option value="">Все проекты</option>
                <option v-for="p in teams" :key="p" :value="p">{{ p }}</option>
              </select>
            </div>

            <div class="filter-group">
              <label class="filter-label">Дата</label>
              <div class="date-row">
                <input type="date" v-model="dateFrom" class="ctrl-input" title="От" @change="reload" />
                <span class="date-sep">—</span>
                <input type="date" v-model="dateTo" class="ctrl-input" title="До" @change="reload" />
              </div>
              <select v-if="dateFrom || dateTo" v-model="dateCol" class="ctrl-select w-full" @change="reload">
                <option value="">по колонке...</option>
                <option v-for="col in columns" :key="col" :value="col">{{ col }}</option>
              </select>
            </div>

            <div class="filter-group">
              <label class="filter-label">Фильтры по полям</label>
              <div v-for="(f, i) in fieldFilters" :key="i" class="field-filter-row">
                <SearchableSelect
                  :model-value="f.col"
                  :options="columns"
                  placeholder="Поле..."
                  class="col-select"
                  @update:model-value="val => { f.col = val; onFieldColChange(i) }"
                />
                <template v-if="f.col && f.type === 'text'">
                  <select v-model="f.val" class="ctrl-select val-select" @change="reload">
                    <option value="">Все</option>
                    <option v-for="v in f.values" :key="v" :value="v">{{ v }}</option>
                  </select>
                </template>
                <template v-else-if="f.col && f.type === 'number'">
                  <input v-model="f.min" type="number" class="ctrl-input num-input" placeholder="от" @change="reload" />
                  <span class="date-sep">—</span>
                  <input v-model="f.max" type="number" class="ctrl-input num-input" placeholder="до" @change="reload" />
                </template>
                <button class="remove-filter-btn" @click="removeFieldFilter(i)">×</button>
              </div>
              <button class="add-filter-btn" @click="addFieldFilter">+ Добавить фильтр</button>
            </div>

            <div class="filter-group">
              <label class="filter-label">Пресеты фильтров</label>
              <div v-if="filterPresets.length" class="preset-chips">
                <span v-for="p in filterPresets" :key="p.name" class="preset-chip-wrap">
                  <button class="preset-chip" @click="applyFilterPreset(p)">{{ p.name }}</button>
                  <button class="preset-del" @click.stop="deleteFilterPreset(p.name)">×</button>
                </span>
              </div>
              <div class="save-preset">
                <input v-model="newFilterPresetName" class="preset-input" placeholder="Сохранить как..." @keydown.enter="saveFilterPreset" />
                <button class="panel-link" :disabled="!newFilterPresetName.trim()" @click="saveFilterPreset">Сохранить</button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </Teleport>

    <div class="table-wrap">
      <div v-if="loading && rows.length === 0" class="placeholder">
        <AppSpinner :size="16" /><span>Загрузка...</span>
      </div>
      <div v-else-if="!loading && rows.length === 0" class="placeholder">
        {{ teams.length === 0 ? 'Нет активных файлов' : 'Нет данных' }}
      </div>
      <template v-else>
        <div class="scroll-wrap">
          <table>
            <thead>
              <tr>
                <th class="col-meta sortable" :class="sortClass('_file')" @click="toggleSort('_file')">
                  <span class="th-inner">Файл
                    <span v-if="sortRank('_file')" class="sort-badge">
                      {{ sortDir('_file') === 'desc' ? '↓' : '↑' }}{{ sortColumns.length > 1 ? sortRank('_file') : '' }}
                    </span>
                  </span>
                </th>
                <th v-if="!selectedTeam" class="col-meta sortable" :class="sortClass('_project')" @click="toggleSort('_project')">
                  <span class="th-inner">Проект
                    <span v-if="sortRank('_project')" class="sort-badge">
                      {{ sortDir('_project') === 'desc' ? '↓' : '↑' }}{{ sortColumns.length > 1 ? sortRank('_project') : '' }}
                    </span>
                  </span>
                </th>
                <th
                  v-for="col in displayColumns"
                  :key="col"
                  class="sortable"
                  :class="sortClass(col)"
                  @click="toggleSort(col)"
                >
                  <span class="th-inner">
                    {{ col }}
                    <span v-if="sortRank(col)" class="sort-badge">
                      {{ sortDir(col) === 'desc' ? '↓' : '↑' }}{{ sortColumns.length > 1 ? sortRank(col) : '' }}
                    </span>
                  </span>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="row in rows" :key="row._id as number">
                <td class="col-meta cell-muted cell-truncate">{{ row._file }}</td>
                <td v-if="!selectedTeam" class="col-meta cell-muted">{{ row._project ?? '—' }}</td>
                <td v-for="col in displayColumns" :key="col" class="cell-data">{{ row[col] ?? '—' }}</td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Infinite scroll sentinel -->
        <div ref="sentinel" class="sentinel">
          <AppSpinner v-if="loading" :size="14" />
        </div>
      </template>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import api from '../api/client'
import AppSpinner from '../components/ui/AppSpinner.vue'
import SearchableSelect from '../components/ui/SearchableSelect.vue'
import { useSchemaStore } from '../stores/schema'

interface RowsResponse {
  data: Record<string, unknown>[]
  has_more: boolean
  total: number
  filtered: boolean
}

interface SortCol     { col: string; dir: 'asc' | 'desc' }
interface Preset      { name: string; columns: string[] }
interface FieldFilter {
  col: string
  type: 'text' | 'number'
  val: string
  min: string
  max: string
  values: string[]
}
interface FilterPreset {
  name: string
  team: string
  dateCol: string; dateFrom: string; dateTo: string
  filters: Array<{col: string; type: 'text' | 'number'; val?: string; min?: string; max?: string}>
}

const PRESETS_KEY        = 'phoenix:table:presets'
const FILTER_PRESETS_KEY = 'phoenix:table:filter-presets'

// ── click-outside directive ───────────────────────────
const handlers = new WeakMap<HTMLElement, (e: MouseEvent) => void>()
const vClickOutside = {
  mounted(el: HTMLElement, binding: { value: () => void }) {
    const h = (e: MouseEvent) => { if (!el.contains(e.target as Node)) binding.value() }
    handlers.set(el, h)
    document.addEventListener('mousedown', h)
  },
  unmounted(el: HTMLElement) {
    const h = handlers.get(el)
    if (h) document.removeEventListener('mousedown', h)
  },
}

// ── state ─────────────────────────────────────────────
const schemaStore   = useSchemaStore()
const selectedTeam  = ref('')
const searchQuery   = ref('')
const dateCol       = ref('')
const dateFrom      = ref('')
const dateTo        = ref('')
const fieldFilters       = ref<FieldFilter[]>([])
const filterPresets      = ref<FilterPreset[]>(loadFilterPresets())
const newFilterPresetName = ref('')
const sortColumns        = ref<SortCol[]>([])
const rows          = ref<Record<string, unknown>[]>([])
const offset        = ref(0)
const hasMore       = ref(false)
const total         = ref(0)
const filtered      = ref(false)
const loading       = ref(false)
const showColPanel  = ref(false)
const showFilters   = ref(false)
const visibleCols   = ref(new Set<string>())
const newPresetName = ref('')
const presets       = ref<Preset[]>(loadPresets())
const sentinel      = ref<HTMLElement | null>(null)
let searchTimer: ReturnType<typeof setTimeout> | null = null
let observer: IntersectionObserver | null = null

// ── computed ──────────────────────────────────────────
const teams = computed(() => Object.keys(schemaStore.schema))

const columns = computed(() => {
  if (selectedTeam.value) return schemaStore.schema[selectedTeam.value] ?? []
  const seen = new Set<string>()
  for (const cols of Object.values(schemaStore.schema))
    for (const col of cols) seen.add(col)
  return [...seen]
})

const displayColumns = computed(() => columns.value.filter(c => visibleCols.value.has(c)))

const activeFieldFilters = computed(() => fieldFilters.value.filter(f =>
  f.col && (f.type === 'number' ? (f.min !== '' || f.max !== '') : f.val !== ''),
))

const hasActiveFilters = computed(() =>
  dateFrom.value !== '' || dateTo.value !== '' || selectedTeam.value !== '' || activeFieldFilters.value.length > 0,
)

const activeFilterCount = computed(() => [
  selectedTeam.value !== '',
  dateFrom.value !== '' || dateTo.value !== '',
  activeFieldFilters.value.length > 0,
].filter(Boolean).length)

// ── sort helpers ──────────────────────────────────────
function sortRank(col: string): number {
  const i = sortColumns.value.findIndex(s => s.col === col)
  return i >= 0 ? i + 1 : 0
}
function sortDir(col: string): 'asc' | 'desc' | null {
  return sortColumns.value.find(s => s.col === col)?.dir ?? null
}
function sortClass(col: string): string {
  const d = sortDir(col)
  return d ? `sorted sorted--${d}` : ''
}
function toggleSort(col: string) {
  const idx = sortColumns.value.findIndex(s => s.col === col)
  if (idx === -1) {
    sortColumns.value = [...sortColumns.value, { col, dir: 'desc' }]
  } else if (sortColumns.value[idx].dir === 'desc') {
    sortColumns.value = sortColumns.value.map((s, i) => i === idx ? { ...s, dir: 'asc' } : s)
  } else {
    sortColumns.value = sortColumns.value.filter((_, i) => i !== idx)
  }
  reload()
}

// ── column visibility ─────────────────────────────────
watch(columns, (cols) => {
  const next = new Set<string>()
  for (const c of cols) {
    if (visibleCols.value.size === 0 || visibleCols.value.has(c)) next.add(c)
  }
  visibleCols.value = next
}, { immediate: true })

function toggleCol(col: string) {
  const s = new Set(visibleCols.value)
  s.has(col) ? s.delete(col) : s.add(col)
  visibleCols.value = s
}
function selectAll()   { visibleCols.value = new Set(columns.value) }
function deselectAll() { visibleCols.value = new Set() }
function toggleColPanel() { showColPanel.value = !showColPanel.value }
function closeColPanel()  { showColPanel.value = false }

// ── presets ───────────────────────────────────────────
function loadPresets(): Preset[] {
  try { return JSON.parse(localStorage.getItem(PRESETS_KEY) ?? '[]') } catch { return [] }
}
function persistPresets() { localStorage.setItem(PRESETS_KEY, JSON.stringify(presets.value)) }
function savePreset() {
  const name = newPresetName.value.trim()
  if (!name) return
  presets.value = [...presets.value.filter(p => p.name !== name), { name, columns: [...visibleCols.value] }]
  persistPresets()
  newPresetName.value = ''
}
function applyPreset(p: Preset) { visibleCols.value = new Set(p.columns.filter(c => columns.value.includes(c))) }
function deletePreset(name: string) { presets.value = presets.value.filter(p => p.name !== name); persistPresets() }

// ── data fetching ─────────────────────────────────────
async function fetchRows(append = false) {
  if (loading.value) return
  loading.value = true
  try {
    const params: Record<string, string | number> = { offset: offset.value, limit: 50 }
    if (selectedTeam.value)  params.team     = selectedTeam.value
    if (searchQuery.value)   params.search   = searchQuery.value
    if (dateCol.value)       params.date_col = dateCol.value
    if (dateFrom.value)      params.date_from = dateFrom.value
    if (dateTo.value)        params.date_to   = dateTo.value
    if (activeFieldFilters.value.length) {
      params.filters = JSON.stringify(activeFieldFilters.value.map(f =>
        f.type === 'number'
          ? { col: f.col, min: f.min, max: f.max }
          : { col: f.col, val: f.val },
      ))
    }
    if (sortColumns.value.length) {
      params.sort = sortColumns.value.map(s => `${s.col}:${s.dir}`).join(',')
    }

    const { data } = await api.get<RowsResponse>('/rows', { params })

    rows.value     = append ? [...rows.value, ...data.data] : data.data
    hasMore.value  = data.has_more
    total.value    = data.total
    filtered.value = data.filtered
    offset.value   = rows.value.length
  } finally {
    loading.value = false
  }
}

function reload() {
  offset.value = 0
  rows.value   = []
  fetchRows()
}

function onSearchInput() {
  if (searchTimer) clearTimeout(searchTimer)
  searchTimer = setTimeout(reload, 350)
}

// ── field filters ─────────────────────────────────────
function addFieldFilter() {
  fieldFilters.value = [...fieldFilters.value, { col: '', type: 'text', val: '', min: '', max: '', values: [] }]
}

function removeFieldFilter(i: number) {
  fieldFilters.value = fieldFilters.value.filter((_, idx) => idx !== i)
  reload()
}

async function onFieldColChange(i: number) {
  const f = fieldFilters.value[i]
  f.val = ''; f.min = ''; f.max = ''; f.values = []
  if (!f.col) { reload(); return }
  const params: Record<string, string> = { col: f.col }
  if (selectedTeam.value) params.team = selectedTeam.value
  const { data } = await api.get<string[]>('/values', { params })
  const nonEmpty = data.filter(v => v !== null && v !== '')
  const isNumeric = nonEmpty.length > 0 && nonEmpty.every(v => !isNaN(Number(v)) && v.trim() !== '')
  f.type   = isNumeric ? 'number' : 'text'
  f.values = isNumeric ? [] : data
  reload()
}

// ── filter presets ────────────────────────────────────
function loadFilterPresets(): FilterPreset[] {
  try { return JSON.parse(localStorage.getItem(FILTER_PRESETS_KEY) ?? '[]') } catch { return [] }
}
function persistFilterPresets() { localStorage.setItem(FILTER_PRESETS_KEY, JSON.stringify(filterPresets.value)) }

function saveFilterPreset() {
  const name = newFilterPresetName.value.trim()
  if (!name) return
  const preset: FilterPreset = {
    name,
    team: selectedTeam.value,
    dateCol: dateCol.value, dateFrom: dateFrom.value, dateTo: dateTo.value,
    filters: fieldFilters.value.filter(f => f.col).map(f =>
      f.type === 'number'
        ? { col: f.col, type: 'number', min: f.min, max: f.max }
        : { col: f.col, type: 'text', val: f.val }
    ),
  }
  filterPresets.value = [...filterPresets.value.filter(p => p.name !== name), preset]
  persistFilterPresets()
  newFilterPresetName.value = ''
}

async function applyFilterPreset(p: FilterPreset) {
  selectedTeam.value = p.team
  dateCol.value      = p.dateCol
  dateFrom.value     = p.dateFrom
  dateTo.value       = p.dateTo
  fieldFilters.value = []
  for (const f of p.filters) {
    const params: Record<string, string> = { col: f.col }
    if (selectedTeam.value) params.team = selectedTeam.value
    const { data } = await api.get<string[]>('/values', { params })
    const isNumeric = f.type === 'number'
    fieldFilters.value = [...fieldFilters.value, {
      col: f.col, type: isNumeric ? 'number' : 'text',
      val: f.val ?? '', min: f.min ?? '', max: f.max ?? '',
      values: isNumeric ? [] : data,
    }]
  }
  reload()
}

function deleteFilterPreset(name: string) {
  filterPresets.value = filterPresets.value.filter(p => p.name !== name)
  persistFilterPresets()
}

function clearFilters() {
  searchQuery.value = ''
  dateCol.value     = ''
  dateFrom.value    = ''
  dateTo.value      = ''
  selectedTeam.value = ''
  fieldFilters.value = []
  reload()
}

// ── infinite scroll ───────────────────────────────────
function setupObserver() {
  observer = new IntersectionObserver(
    ([entry]) => {
      if (entry.isIntersecting && hasMore.value && !loading.value) {
        fetchRows(true)
      }
    },
    { rootMargin: '200px' },
  )
}

// Re-attach observer whenever sentinel mounts/unmounts (e.g. after reload)
watch(sentinel, (el) => {
  observer?.disconnect()
  if (el) observer?.observe(el)
})

// ── lifecycle ─────────────────────────────────────────
watch(teams, (t) => { if (t.length > 0 && rows.value.length === 0) reload() })

onMounted(async () => {
  setupObserver()
  await schemaStore.fetchSchema()
  if (teams.value.length > 0) await fetchRows()
})

onUnmounted(() => observer?.disconnect())
</script>

<style scoped>
.table-view { max-width: 100%; }

/* ─── Toolbar ─────────────────────────────────────── */
.view-header { margin-bottom: var(--space-5); }

.toolbar {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: center;
  gap: var(--space-4);
}

.page-title {
  font-size: 20px;
  font-weight: 600;
  letter-spacing: -0.01em;
  color: var(--text);
  margin: 0;
  white-space: nowrap;
}

.search-input {
  width: 320px;
  height: 34px;
  padding: 0 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--bg-subtle);
  color: var(--text);
  font-size: 13px;
  outline: none;
  transition: border-color 0.15s, box-shadow 0.15s, width 0.2s;
}
.search-input:focus {
  width: 480px;
  border-color: var(--accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 12%, transparent);
}

.toolbar-right {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: var(--space-2);
}

.row-count {
  font-size: 12px; color: var(--text-tertiary);
  font-variant-numeric: tabular-nums; white-space: nowrap;
}

/* ─── Shared controls ─────────────────────────────── */
.ctrl-select, .ctrl-input, .ctrl-btn {
  height: 32px;
  padding: 0 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--bg-subtle);
  color: var(--text);
  font-size: 13px;
  outline: none;
  transition: border-color 0.15s;
}
.ctrl-select { cursor: pointer; }
.ctrl-select:focus, .ctrl-input:focus { border-color: var(--accent); }
.w-full { width: 100%; box-sizing: border-box; }

.ctrl-btn {
  display: inline-flex; align-items: center; gap: var(--space-2);
  cursor: pointer; white-space: nowrap;
}
.ctrl-btn:hover, .ctrl-btn--active { border-color: var(--accent); color: var(--text); }

.filter-badge {
  display: inline-flex; align-items: center; justify-content: center;
  width: 16px; height: 16px; border-radius: 50%;
  background: var(--accent); color: #fff;
  font-size: 10px; font-weight: 600; line-height: 1;
}

.col-badge { font-size: 11px; color: var(--text-tertiary); }

/* ─── Filters modal ───────────────────────────────── */
.filters-overlay {
  position: fixed; inset: 0; z-index: 200;
  display: flex; align-items: flex-start; justify-content: flex-end;
  padding: 64px var(--space-6) var(--space-6);
  background: rgba(0,0,0,0.25);
}

.filters-modal {
  width: 320px;
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: var(--radius-xl);
  box-shadow: var(--shadow-md);
  display: flex; flex-direction: column;
  overflow: hidden;
}

.filters-header {
  display: flex; align-items: center; justify-content: space-between;
  padding: var(--space-4) var(--space-5);
  border-bottom: 1px solid var(--border);
}

.filters-title {
  font-size: 14px; font-weight: 600; color: var(--text);
}

.filters-header-actions {
  display: flex; align-items: center; gap: var(--space-3);
}

.clear-link {
  font-size: 12px; color: var(--accent);
  background: none; border: none; cursor: pointer; padding: 0;
}
.clear-link:hover { text-decoration: underline; }

.close-btn {
  width: 24px; height: 24px;
  display: flex; align-items: center; justify-content: center;
  border: none; background: none; cursor: pointer;
  font-size: 18px; color: var(--text-tertiary); border-radius: var(--radius-sm);
  transition: color 0.1s, background 0.1s;
}
.close-btn:hover { color: var(--text); background: var(--bg-hover); }

.filters-body {
  padding: var(--space-5);
  display: flex; flex-direction: column; gap: var(--space-5);
  overflow-y: auto;
}

.filter-group { display: flex; flex-direction: column; gap: var(--space-2); }

.filter-label {
  font-size: 11px; font-weight: 500; text-transform: uppercase;
  letter-spacing: 0.06em; color: var(--text-tertiary);
}

.date-row { display: flex; align-items: center; gap: var(--space-2); }
.date-row .ctrl-input { flex: 1; min-width: 0; }
.date-sep { font-size: 12px; color: var(--text-tertiary); flex-shrink: 0; }

.field-filter-row {
  display: flex; align-items: center; gap: var(--space-1);
}
.col-select { width: 130px; flex-shrink: 0; }
.val-select { flex: 1; min-width: 0; }
.num-input  { width: 72px; flex-shrink: 0; }

.remove-filter-btn {
  flex-shrink: 0; width: 26px; height: 26px;
  display: flex; align-items: center; justify-content: center;
  border: none; background: none; cursor: pointer;
  font-size: 16px; color: var(--text-tertiary); border-radius: var(--radius-sm);
  transition: color 0.1s;
}
.remove-filter-btn:hover { color: var(--danger); }

.add-filter-btn {
  font-size: 12px; color: var(--accent);
  background: none; border: 1px dashed var(--border);
  border-radius: var(--radius-md); cursor: pointer;
  padding: 5px 10px; width: 100%; text-align: center;
  transition: border-color 0.15s, color 0.15s;
}
.add-filter-btn:hover { border-color: var(--accent); }

.preset-chip-wrap { display: inline-flex; align-items: center; }

.preset-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: var(--space-2); }

/* ─── Column picker ───────────────────────────────── */
.col-picker-wrap { position: relative; }

.col-panel {
  position: absolute; top: calc(100% + 6px); right: 0; z-index: 50;
  width: 260px; background: var(--bg);
  border: 1px solid var(--border); border-radius: var(--radius-lg);
  box-shadow: var(--shadow-md); padding: var(--space-3);
  display: flex; flex-direction: column; gap: var(--space-3);
}
.col-panel-actions { display: flex; gap: var(--space-3); }
.panel-link {
  font-size: 12px; color: var(--accent);
  background: none; border: none; cursor: pointer; padding: 0;
}
.panel-link:disabled { color: var(--text-tertiary); cursor: default; }
.col-list { max-height: 260px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px; }
.col-item {
  display: flex; align-items: center; gap: var(--space-2);
  padding: 4px var(--space-1); border-radius: var(--radius-sm);
  cursor: pointer; transition: background 0.1s;
}
.col-item:hover { background: var(--bg-hover); }
.col-checkbox { width: 14px; height: 14px; flex-shrink: 0; accent-color: var(--accent); }
.col-label { font-size: 13px; color: var(--text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

.presets-section {
  border-top: 1px solid var(--border); padding-top: var(--space-3);
  display: flex; flex-direction: column; gap: var(--space-2);
}
.presets-label { font-size: 11px; font-weight: 500; text-transform: uppercase; letter-spacing: 0.06em; color: var(--text-tertiary); }
.preset-chips { display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
.preset-chip {
  font-size: 12px; padding: 3px 8px;
  border: 1px solid var(--border); border-radius: 10px;
  background: var(--bg-subtle); color: var(--text-secondary); cursor: pointer;
  transition: border-color 0.1s, color 0.1s;
}
.preset-chip:hover { border-color: var(--accent); color: var(--text); }
.preset-del {
  font-size: 13px; line-height: 1; padding: 2px 5px;
  border: none; background: none; color: var(--text-tertiary);
  cursor: pointer; border-radius: var(--radius-sm); margin-left: -4px;
  transition: color 0.1s;
}
.preset-del:hover { color: var(--danger); }
.save-preset {
  border-top: 1px solid var(--border); padding-top: var(--space-3);
  display: flex; gap: var(--space-2); align-items: center;
}
.preset-input {
  flex: 1; height: 28px; padding: 0 8px;
  border: 1px solid var(--border); border-radius: var(--radius-md);
  background: var(--bg-subtle); color: var(--text); font-size: 13px;
  outline: none; transition: border-color 0.15s; min-width: 0;
}
.preset-input:focus { border-color: var(--accent); }

/* ─── Table ───────────────────────────────────────── */
.table-wrap { border: 1px solid var(--border); border-radius: var(--radius-lg); overflow: hidden; }

.placeholder {
  display: flex; align-items: center; justify-content: center;
  gap: var(--space-2); padding: var(--space-7);
  color: var(--text-tertiary); font-size: 13px;
}

.scroll-wrap {
  overflow-x: auto;
  scrollbar-width: thin;
  scrollbar-color: var(--border-strong) transparent;
}

.scroll-wrap::-webkit-scrollbar {
  height: 6px;
}
.scroll-wrap::-webkit-scrollbar-track {
  background: transparent;
}
.scroll-wrap::-webkit-scrollbar-thumb {
  background: var(--border-strong);
  border-radius: 3px;
}
.scroll-wrap::-webkit-scrollbar-thumb:hover {
  background: var(--text-tertiary);
}

table { border-collapse: collapse; width: max-content; min-width: 100%; }

thead th {
  padding: 7px 12px;
  background: var(--bg-subtle);
  font-size: 11px; font-weight: 500; text-transform: uppercase;
  letter-spacing: 0.06em; color: var(--text-tertiary);
  text-align: left; border-bottom: 1px solid var(--border);
  white-space: nowrap; position: sticky; top: 0;
}

.sortable { cursor: pointer; user-select: none; }
.sortable:hover { color: var(--text); background: var(--bg-hover); }
.sorted { color: var(--text); }

.th-inner { display: inline-flex; align-items: center; gap: 4px; }

.sort-badge {
  display: inline-flex; align-items: center;
  font-size: 10px; font-weight: 600;
  color: var(--accent); letter-spacing: 0;
}

tbody td {
  padding: 8px 12px; border-bottom: 1px solid var(--border);
  font-size: 13px; color: var(--text);
  white-space: nowrap; vertical-align: middle;
}
tbody tr:last-child td { border-bottom: none; }
tbody tr:hover td { background: var(--bg-hover); }

.col-meta { width: 130px; min-width: 130px; }
.cell-muted { color: var(--text-secondary) !important; }
.cell-truncate { max-width: 160px; overflow: hidden; text-overflow: ellipsis; }
.cell-data { max-width: 200px; overflow: hidden; text-overflow: ellipsis; }

/* ─── Sentinel ────────────────────────────────────── */
.sentinel {
  display: flex; justify-content: center;
  padding: var(--space-3); min-height: 40px;
  color: var(--text-tertiary);
}
</style>
