<template>
  <div class="chat-page">

    <!-- ── Sidebar ─────────────────────────────────── -->
    <aside class="sidebar">

      <div class="sidebar-top">
        <span class="sidebar-label">Медиапланы</span>
        <button class="new-chat-btn" @click="chatStore.createSession()">
          <svg width="11" height="11" viewBox="0 0 11 11" fill="none"><path d="M5.5 1v9M1 5.5h9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
          Новый чат
        </button>
      </div>

      <div class="sidebar-history">
        <span class="sidebar-label">История</span>
        <div class="history-list">
          <button
            v-for="s in chatStore.sessions"
            :key="s.id"
            :class="['history-item', { 'history-item--active': s.id === chatStore.activeSessionId }]"
            @click="chatStore.selectSession(s.id)"
          >
            {{ s.title }}
          </button>
          <div v-if="chatStore.sessions.length === 0" class="history-empty">
            Нет истории
          </div>
        </div>
      </div>

      <div class="sidebar-sources">
        <button class="sources-header" @click="openModal">
          <span class="sidebar-label">Источники</span>
          <span class="sources-badge">
            {{ sourcesBadge }}
          </span>
        </button>
        <div class="sources-list">
          <div v-for="file in activeSources" :key="file.id" class="source-item">
            <span
              class="source-dot"
              :style="{ background: colorForProject(file.project), opacity: isFileSelected(file.id) ? 1 : 0.3 }"
            ></span>
            <span
              class="source-name"
              :style="{ opacity: isFileSelected(file.id) ? 1 : 0.4 }"
              :title="file.name"
            >{{ file.name }}</span>
          </div>
          <div v-if="activeSources.length === 0" class="history-empty">
            Нет файлов
          </div>
        </div>
      </div>

      <!-- Source picker modal -->
      <Teleport to="body">
        <Transition name="modal">
          <div v-if="showModal" class="modal-backdrop" @click.self="closeModal">
            <div class="modal">
              <div class="modal-header">
                <span class="modal-title">Источники</span>
                <button class="modal-close" @click="closeModal">
                  <svg width="12" height="12" viewBox="0 0 12 12" fill="none">
                    <path d="M1 1l10 10M11 1L1 11" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>
                  </svg>
                </button>
              </div>

              <div class="modal-body">
                <label
                  v-for="file in activeSources"
                  :key="file.id"
                  class="modal-file-row"
                >
                  <input
                    type="checkbox"
                    class="modal-checkbox"
                    :checked="draftSelected.includes(file.id)"
                    @change="toggleDraft(file.id)"
                  />
                  <span class="source-dot" :style="{ background: colorForProject(file.project) }"></span>
                  <span class="modal-file-name">{{ file.name }}</span>
                  <span v-if="file.project" class="modal-file-team">{{ file.project }}</span>
                </label>
              </div>

              <div class="modal-footer">
                <button class="modal-btn-clear" @click="toggleAllDraft">
                  {{ draftSelected.length === allFileIds.length ? 'Снять все' : 'Выбрать все' }}
                </button>
                <button class="modal-btn-ok" @click="applyModal">
                  Готово
                </button>
              </div>
            </div>
          </div>
        </Transition>
      </Teleport>

    </aside>

    <!-- ── Main ────────────────────────────────────── -->
    <div class="chat-main">

      <!-- Team filter pills -->
      <div v-if="allProjects.length" class="main-header">
        <button
          v-for="(team, i) in allProjects"
          :key="team"
          :class="['team-pill', { 'team-pill--active': isProjectActive(team) }]"
          @click="chatStore.toggleProject(team)"
        >
          <span class="team-dot" :style="{ background: TEAM_COLORS[i % TEAM_COLORS.length] }"></span>
          {{ team }}
        </button>
      </div>

      <!-- Messages -->
      <div ref="scrollEl" class="messages">
        <div v-if="chatStore.messages.length === 0" class="messages-empty">
          Задайте вопрос по данным медиапланов
        </div>

        <template v-for="(msg, i) in chatStore.messages" :key="i">

          <div v-if="msg.role === 'user'" class="msg msg--user">
            <div class="msg-bubble">{{ msg.text }}</div>
            <div class="msg-avatar">Я</div>
          </div>

          <div v-else class="msg msg--assistant">
            <div class="msg-ai-label">AI</div>
            <div class="msg-content">
              <template v-if="msg.parsed">
                <p class="answer-text">{{ msg.parsed.answer }}</p>

                <div v-if="msg.parsed.metrics?.length" class="metrics-grid">
                  <div
                    v-for="m in msg.parsed.metrics"
                    :key="m.label"
                    :class="['metric-card', `metric-card--${m.trend}`]"
                  >
                    <span class="metric-value">{{ m.value }}</span>
                    <span class="metric-label">{{ m.label }}</span>
                  </div>
                </div>

              </template>

              <!-- Streaming: hide raw JSON, show loading dots -->
              <template v-else-if="chatStore.isStreaming && i === chatStore.messages.length - 1">
                <div class="streaming-dots">
                  <span></span><span></span><span></span>
                </div>
              </template>

              <!-- Plain text (non-JSON) response -->
              <template v-else>
                <p class="answer-text">{{ msg.text }}</p>
              </template>
            </div>
          </div>

        </template>

        <div v-if="error" class="error-msg">{{ error }}</div>
      </div>

      <!-- Suggestions + input -->
      <div class="bottom-area">
        <div class="suggestions">
          <button
            v-for="chip in SUGGESTIONS"
            :key="chip"
            class="suggestion-chip"
            :disabled="chatStore.isStreaming"
            @click="sendChip(chip)"
          >
            {{ chip }}
          </button>
        </div>

        <div class="input-row">
          <input
            ref="inputEl"
            v-model="question"
            class="question-input"
            :placeholder="inputPlaceholder"
            :disabled="chatStore.isStreaming"
            @keydown.enter.prevent="submit"
          />
          <button
            class="send-btn"
            :disabled="chatStore.isStreaming || !question.trim()"
            @click="submit"
          >
            <svg width="14" height="14" viewBox="0 0 14 14" fill="none">
              <path d="M7 12V2M2 7l5-5 5 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </button>
        </div>
      </div>

    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { useChatStore } from '../stores/chat'
import { useFilesStore } from '../stores/files'
import { useSchemaStore } from '../stores/schema'

const TEAM_COLORS = ['#5c6af6', '#f59e0b', '#22c55e', '#ec4899', '#06b6d4', '#8b5cf6']

const SUGGESTIONS = [
  'Покажи бюджет по командам',
  'Сравни команды',
  'Где лучший ROI?',
  'Самый эффективный канал',
]

const chatStore   = useChatStore()
const filesStore  = useFilesStore()
const schemaStore = useSchemaStore()

const question     = ref('')
const error        = ref<string | null>(null)
const scrollEl     = ref<HTMLElement | null>(null)
const showModal    = ref(false)
const draftSelected = ref<number[]>([])

const allProjects = computed(() => Object.keys(schemaStore.schema))

const activeSources = computed(() =>
  filesStore.files.filter(f => f.status === 'active'),
)

const inputPlaceholder = computed(() =>
  chatStore.isStreaming ? 'Генерирую ответ…' : 'Спросите про кампании, бюджеты, каналы…',
)

function colorForProject(team: string | null): string {
  const idx = allProjects.value.indexOf(team ?? '')
  return TEAM_COLORS[Math.max(0, idx) % TEAM_COLORS.length]
}

function isProjectActive(team: string): boolean {
  return chatStore.selectedProjects.length === 0 || chatStore.selectedProjects.includes(team)
}

function isFileSelected(id: number): boolean {
  return chatStore.selectedFileIds.length === 0 || chatStore.selectedFileIds.includes(id)
}

const sourcesBadge = computed(() => {
  const sel = chatStore.selectedFileIds.length
  const total = activeSources.value.length
  return sel === 0 || sel === total ? 'Все' : `${sel} / ${total}`
})

const allFileIds = computed(() => activeSources.value.map(f => f.id))

function openModal() {
  // always work with explicit IDs inside the modal
  draftSelected.value = chatStore.selectedFileIds.length > 0
    ? [...chatStore.selectedFileIds]
    : [...allFileIds.value]
  showModal.value = true
}

function closeModal() {
  showModal.value = false
}

function applyModal() {
  const isAll = draftSelected.value.length === allFileIds.value.length
  chatStore.selectedFileIds = isAll ? [] : [...draftSelected.value]
  showModal.value = false
}

function toggleDraft(id: number) {
  const idx = draftSelected.value.indexOf(id)
  if (idx >= 0) draftSelected.value.splice(idx, 1)
  else draftSelected.value.push(id)
}

function toggleAllDraft() {
  const allSelected = draftSelected.value.length === allFileIds.value.length
  draftSelected.value = allSelected ? [] : [...allFileIds.value]
}

async function scrollToBottom() {
  await nextTick()
  if (scrollEl.value) scrollEl.value.scrollTop = scrollEl.value.scrollHeight
}

function sendChip(text: string) {
  question.value = text
  submit()
}

async function submit() {
  const q = question.value.trim()
  if (!q || chatStore.isStreaming) return

  error.value = null
  question.value = ''

  chatStore.addMessage({ role: 'user', text: q })
  chatStore.addMessage({ role: 'assistant', text: '' })
  chatStore.isStreaming = true
  await scrollToBottom()

  try {
    const response = await fetch('/api/chat', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        question: q,
        fileIds: chatStore.selectedFileIds,
        projects: chatStore.selectedFileIds.length === 0 ? chatStore.selectedProjects : [],
      }),
    })

    if (!response.ok || !response.body) throw new Error('Ошибка сервера')

    const reader  = response.body.getReader()
    const decoder = new TextDecoder()
    let buf      = ''
    let fullText = ''

    while (true) {
      const { done, value } = await reader.read()
      if (done) break

      buf += decoder.decode(value, { stream: true })
      const lines = buf.split('\n')
      buf = lines.pop() ?? ''

      for (const line of lines) {
        if (!line.startsWith('data: ')) continue
        const payload = line.slice(6)
        if (payload === '[DONE]') {
          chatStore.finalizeLastAssistant(fullText)
          await scrollToBottom()
          break
        }
        try {
          const { text } = JSON.parse(payload)
          fullText += text
          chatStore.updateLastAssistant(fullText)
          await scrollToBottom()
        } catch { /* skip malformed */ }
      }
    }
  } catch (e) {
    chatStore.messages.at(-1) // keep empty assistant bubble
    chatStore.finalizeLastAssistant(e instanceof Error ? e.message : 'Неизвестная ошибка')
    error.value = null
  } finally {
    chatStore.isStreaming = false
  }
}

onMounted(async () => {
  await Promise.all([filesStore.fetchFiles(), schemaStore.fetchSchema()])
  await scrollToBottom()
})
</script>

<style scoped>
/* ─── Layout ─────────────────────────────────────── */
.chat-page {
  display: grid;
  grid-template-columns: 196px 1fr;
  height: calc(100vh - 52px - 64px);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  overflow: hidden;
  background: var(--bg);
}

/* ─── Sidebar ─────────────────────────────────────── */
.sidebar {
  display: flex;
  flex-direction: column;
  background: var(--bg-subtle);
  border-right: 1px solid var(--border);
  min-height: 0;
}

.sidebar-top {
  padding: var(--space-3) var(--space-3) var(--space-2);
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.sidebar-label {
  font-size: 10px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--text-tertiary);
  padding: 0 var(--space-1);
}

.new-chat-btn {
  display: flex;
  align-items: center;
  gap: var(--space-1);
  width: 100%;
  padding: 6px 10px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--bg);
  color: var(--text);
  font-size: 12px;
  font-weight: 500;
  font-family: inherit;
  cursor: pointer;
  transition: background 0.15s, border-color 0.15s;
}

.new-chat-btn:hover {
  background: var(--bg-hover);
  border-color: var(--border-strong);
}

.sidebar-history {
  flex: 1;
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  padding: var(--space-3);
  padding-top: var(--space-2);
  overflow: hidden;
}

.history-list {
  display: flex;
  flex-direction: column;
  gap: 1px;
  overflow-y: auto;
  flex: 1;
}

.history-item {
  text-align: left;
  width: 100%;
  padding: 6px 8px;
  border: none;
  border-radius: var(--radius-md);
  background: transparent;
  color: var(--text-secondary);
  font-size: 12px;
  font-family: inherit;
  cursor: pointer;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: background 0.1s, color 0.1s;
}

.history-item:hover {
  background: var(--bg-hover);
  color: var(--text);
}

.history-item--active {
  background: var(--bg);
  color: var(--text);
  font-weight: 500;
  box-shadow: var(--shadow-sm);
}

.history-empty {
  font-size: 11px;
  color: var(--text-tertiary);
  padding: 4px 8px;
}

.sidebar-sources {
  padding: var(--space-3);
  border-top: 1px solid var(--border);
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
}

.sources-list {
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.source-item {
  display: flex;
  align-items: center;
  gap: var(--space-2);
}

.source-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex-shrink: 0;
}

.source-name {
  font-size: 11px;
  color: var(--text-secondary);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ─── Main ────────────────────────────────────────── */
.chat-main {
  display: flex;
  flex-direction: column;
  min-height: 0;
  overflow: hidden;
}

/* ─── Team pills ──────────────────────────────────── */
.main-header {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: var(--space-1);
  padding: var(--space-2) var(--space-4);
  border-bottom: 1px solid var(--border);
  flex-shrink: 0;
}

.team-pill {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 4px 10px;
  border: 1px solid var(--border);
  border-radius: 20px;
  background: transparent;
  color: var(--text-secondary);
  font-size: 12px;
  font-weight: 500;
  font-family: inherit;
  cursor: pointer;
  transition: background 0.15s, color 0.15s, border-color 0.15s;
}

.team-pill:hover {
  background: var(--bg-hover);
  color: var(--text);
}

.team-pill--active {
  background: var(--bg-subtle);
  color: var(--text);
  border-color: var(--border-strong);
}

.team-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex-shrink: 0;
  opacity: 0.5;
}

.team-pill--active .team-dot {
  opacity: 1;
}

/* ─── Messages ────────────────────────────────────── */
.messages {
  flex: 1;
  overflow-y: auto;
  padding: var(--space-4) var(--space-5);
  display: flex;
  flex-direction: column;
  gap: var(--space-5);
}

.messages-empty {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--text-tertiary);
  font-size: 14px;
}

/* ─── User message ────────────────────────────────── */
.msg { display: flex; gap: var(--space-2); align-items: flex-start; }

.msg--user {
  justify-content: flex-end;
}

.msg-bubble {
  max-width: 65%;
  background: var(--bg-subtle);
  border: 1px solid var(--border);
  color: var(--text);
  padding: 9px 14px;
  border-radius: var(--radius-lg);
  border-bottom-right-radius: 4px;
  font-size: 13px;
  line-height: 1.5;
}

.msg-avatar {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--bg-subtle);
  border: 1px solid var(--border);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 10px;
  font-weight: 600;
  color: var(--text-secondary);
  flex-shrink: 0;
}

/* ─── Assistant message ───────────────────────────── */
.msg--assistant { align-items: flex-start; }

.msg-ai-label {
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--accent);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 10px;
  font-weight: 700;
  color: #fff;
  flex-shrink: 0;
}

.msg-content {
  flex: 1;
  min-width: 0;
}

.answer-text {
  font-size: 14px;
  line-height: 1.65;
  color: var(--text);
  margin: 2px 0 var(--space-3);
  white-space: pre-wrap;
}

.streaming-dots {
  display: flex;
  gap: 4px;
  align-items: center;
  height: 28px;
}

.streaming-dots span {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--text-tertiary);
  animation: dot-bounce 1.2s ease-in-out infinite;
}

.streaming-dots span:nth-child(2) { animation-delay: 0.2s; }
.streaming-dots span:nth-child(3) { animation-delay: 0.4s; }

@keyframes dot-bounce {
  0%, 80%, 100% { transform: scale(0.7); opacity: 0.4; }
  40%           { transform: scale(1);   opacity: 1; }
}

/* ─── Metric cards ────────────────────────────────── */
.metrics-grid {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
  margin-bottom: var(--space-3);
}

.metric-card {
  display: flex;
  flex-direction: column;
  gap: 3px;
  padding: 10px 16px;
  border-radius: var(--radius-lg);
  border: 1px solid var(--border);
  min-width: 100px;
  background: var(--bg-subtle);
}

.metric-card--best  { background: var(--status-active-bg);  border-color: var(--status-active-text); }
.metric-card--worst { background: var(--danger-bg);         border-color: var(--danger); }

.metric-value {
  font-size: 17px;
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  color: var(--text);
  letter-spacing: -0.02em;
}

.metric-label {
  font-size: 11px;
  color: var(--text-secondary);
}

/* ─── Recommendation ──────────────────────────────── */
.recommendation {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 10px 14px;
  background: var(--bg-subtle);
  border: 1px solid var(--border);
  border-left: 3px solid var(--accent);
  border-radius: var(--radius-md);
  border-top-left-radius: 0;
  border-bottom-left-radius: 0;
}

.rec-label {
  font-size: 10px;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.08em;
  color: var(--text-tertiary);
}

.rec-text {
  font-size: 13px;
  color: var(--text);
  line-height: 1.5;
}

/* ─── Error ───────────────────────────────────────── */
.error-msg {
  font-size: 13px;
  color: var(--danger);
  padding: var(--space-3) var(--space-4);
  background: var(--danger-bg);
  border-radius: var(--radius-md);
}

/* ─── Bottom area ─────────────────────────────────── */
.bottom-area {
  border-top: 1px solid var(--border);
  padding: var(--space-3) var(--space-4);
  display: flex;
  flex-direction: column;
  gap: var(--space-2);
  flex-shrink: 0;
}

.suggestions {
  display: flex;
  flex-wrap: wrap;
  gap: var(--space-2);
}

.suggestion-chip {
  padding: 5px 12px;
  border: 1px solid var(--border);
  border-radius: 20px;
  background: transparent;
  color: var(--text-secondary);
  font-size: 12px;
  font-family: inherit;
  cursor: pointer;
  transition: background 0.15s, color 0.15s;
}

.suggestion-chip:hover:not(:disabled) {
  background: var(--bg-hover);
  color: var(--text);
}

.suggestion-chip:disabled {
  opacity: 0.4;
  cursor: default;
}

.input-row {
  display: flex;
  gap: var(--space-2);
  align-items: center;
}

.question-input {
  flex: 1;
  background: var(--bg-subtle);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  color: var(--text);
  font-family: inherit;
  font-size: 13px;
  padding: 9px 14px;
  outline: none;
  transition: border-color 0.15s;
}

.question-input::placeholder {
  color: var(--text-tertiary);
}

.question-input:focus {
  border-color: var(--accent);
}

.question-input:disabled {
  opacity: 0.5;
}

.send-btn {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  border: none;
  background: var(--accent);
  color: #fff;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  flex-shrink: 0;
  transition: background 0.15s, opacity 0.15s;
}

.send-btn:hover:not(:disabled) {
  background: var(--accent-hover);
}

.send-btn:disabled {
  opacity: 0.4;
  cursor: default;
}

/* ─── Sources header ──────────────────────────────── */
.sources-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  background: none;
  border: none;
  padding: 0 var(--space-1);
  cursor: pointer;
  border-radius: var(--radius-sm);
  transition: background 0.1s;
}

.sources-header:hover {
  background: var(--bg-hover);
}

.sources-badge {
  font-size: 10px;
  font-weight: 500;
  color: var(--text-tertiary);
  background: var(--bg-hover);
  border: 1px solid var(--border);
  border-radius: 8px;
  padding: 1px 6px;
}

/* ─── Modal ───────────────────────────────────────── */
.modal-backdrop {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.4);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100;
}

.modal {
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: var(--radius-xl);
  box-shadow: var(--shadow-md);
  width: 320px;
  display: flex;
  flex-direction: column;
  overflow: hidden;
}

.modal-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 14px 16px 12px;
  border-bottom: 1px solid var(--border);
}

.modal-title {
  font-size: 13px;
  font-weight: 600;
  color: var(--text);
}

.modal-close {
  background: none;
  border: none;
  cursor: pointer;
  color: var(--text-tertiary);
  padding: 2px;
  display: flex;
  border-radius: var(--radius-sm);
  transition: color 0.15s;
}

.modal-close:hover { color: var(--text); }

.modal-body {
  padding: 8px 0;
  max-height: 300px;
  overflow-y: auto;
}

.modal-file-row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px 16px;
  cursor: pointer;
  transition: background 0.1s;
}

.modal-file-row:hover { background: var(--bg-hover); }

.modal-checkbox {
  width: 15px;
  height: 15px;
  cursor: pointer;
  flex-shrink: 0;
  accent-color: var(--accent);
}

.modal-file-name {
  font-size: 12px;
  color: var(--text);
  flex: 1;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.modal-file-team {
  font-size: 11px;
  color: var(--text-tertiary);
  flex-shrink: 0;
}

.modal-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 12px 16px;
  border-top: 1px solid var(--border);
  gap: var(--space-2);
}

.modal-btn-clear {
  background: none;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  color: var(--text-secondary);
  font-size: 12px;
  font-family: inherit;
  padding: 5px 12px;
  cursor: pointer;
  transition: background 0.15s;
}

.modal-btn-clear:hover { background: var(--bg-hover); }

.modal-btn-ok {
  background: var(--accent);
  border: none;
  border-radius: var(--radius-md);
  color: #fff;
  font-size: 12px;
  font-weight: 500;
  font-family: inherit;
  padding: 6px 16px;
  cursor: pointer;
  transition: background 0.15s;
}

.modal-btn-ok:hover { background: var(--accent-hover); }

.modal-enter-active, .modal-leave-active { transition: opacity 0.15s; }
.modal-enter-from,  .modal-leave-to      { opacity: 0; }
</style>
