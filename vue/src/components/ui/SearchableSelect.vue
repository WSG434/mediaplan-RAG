<template>
  <div class="ss-wrap" ref="wrapRef">
    <button type="button" class="ss-trigger" :class="{ 'ss-trigger--active': open, 'ss-trigger--filled': !!modelValue }" @click="toggle">
      <span class="ss-value">{{ modelValue || placeholder }}</span>
      <span class="ss-arrow">▾</span>
    </button>

    <div v-if="open" class="ss-dropdown">
      <input
        ref="inputRef"
        v-model="query"
        class="ss-search"
        placeholder="Поиск..."
        @keydown.escape="close"
        @keydown.enter.prevent="selectFirst"
      />
      <div class="ss-list">
        <button
          v-if="clearable && modelValue"
          type="button"
          class="ss-option ss-option--clear"
          @click="select('')"
        >{{ emptyLabel }}</button>
        <button
          v-for="opt in filtered"
          :key="opt"
          type="button"
          class="ss-option"
          :class="{ 'ss-option--active': opt === modelValue }"
          @click="select(opt)"
        >{{ opt }}</button>
        <span v-if="filtered.length === 0" class="ss-empty">Ничего не найдено</span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { ref, computed, nextTick, onMounted, onUnmounted } from 'vue'

const props = withDefaults(defineProps<{
  modelValue: string
  options: string[]
  placeholder?: string
  emptyLabel?: string
  clearable?: boolean
}>(), {
  placeholder: 'Выберите...',
  emptyLabel: 'Все',
  clearable: false,
})

const emit = defineEmits<{ 'update:modelValue': [string] }>()

const wrapRef  = ref<HTMLElement | null>(null)
const inputRef = ref<HTMLInputElement | null>(null)
const open     = ref(false)
const query    = ref('')

const filtered = computed(() => {
  const q = query.value.toLowerCase()
  return q ? props.options.filter(o => o.toLowerCase().includes(q)) : props.options
})

function toggle() { open.value ? close() : openDropdown() }

async function openDropdown() {
  open.value = true
  query.value = ''
  await nextTick()
  inputRef.value?.focus()
}

function close() { open.value = false }

function select(val: string) {
  emit('update:modelValue', val)
  close()
}

function selectFirst() {
  if (filtered.value.length > 0) select(filtered.value[0])
}

function onMousedown(e: MouseEvent) {
  if (!wrapRef.value?.contains(e.target as Node)) close()
}

onMounted(() => document.addEventListener('mousedown', onMousedown))
onUnmounted(() => document.removeEventListener('mousedown', onMousedown))
</script>

<style scoped>
.ss-wrap { position: relative; }

.ss-trigger {
  display: flex; align-items: center; justify-content: space-between; gap: var(--space-2);
  height: 32px; padding: 0 10px; width: 100%;
  border: 1px solid var(--border); border-radius: var(--radius-md);
  background: var(--bg-subtle); color: var(--text-secondary);
  font-size: 13px; cursor: pointer; outline: none;
  transition: border-color 0.15s;
  white-space: nowrap; overflow: hidden;
}
.ss-trigger--filled { color: var(--text); }
.ss-trigger--active, .ss-trigger:hover { border-color: var(--accent); }

.ss-value { overflow: hidden; text-overflow: ellipsis; flex: 1; text-align: left; }
.ss-arrow { font-size: 10px; color: var(--text-tertiary); flex-shrink: 0; }

.ss-dropdown {
  position: absolute; top: calc(100% + 4px); left: 0; z-index: 100;
  width: max(100%, 200px);
  background: var(--bg); border: 1px solid var(--border);
  border-radius: var(--radius-lg); box-shadow: var(--shadow-md);
  display: flex; flex-direction: column; overflow: hidden;
}

.ss-search {
  height: 32px; padding: 0 10px;
  border: none; border-bottom: 1px solid var(--border);
  background: var(--bg-subtle); color: var(--text);
  font-size: 13px; outline: none;
  flex-shrink: 0;
}

.ss-list {
  overflow-y: auto; max-height: 200px;
  display: flex; flex-direction: column;
}

.ss-option {
  padding: 7px 10px; text-align: left;
  border: none; background: none; cursor: pointer;
  font-size: 13px; color: var(--text);
  transition: background 0.1s;
  white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.ss-option:hover { background: var(--bg-hover); }
.ss-option--active { color: var(--accent); background: var(--bg-subtle); }
.ss-option--clear { color: var(--text-tertiary); font-style: italic; }

.ss-empty {
  padding: 8px 10px; font-size: 13px;
  color: var(--text-tertiary); text-align: center;
}
</style>
