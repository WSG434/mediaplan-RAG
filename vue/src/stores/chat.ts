import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

export interface Metric {
  label: string
  value: string
  trend: 'best' | 'worst' | 'neutral'
}

export interface ParsedResponse {
  answer: string
  metrics: Metric[]
  recommendation: string
  sources: number[]
}

export interface ChatMessage {
  role: 'user' | 'assistant'
  text: string
  parsed?: ParsedResponse
}

export interface ChatSession {
  id: string
  title: string
  messages: ChatMessage[]
  createdAt: number
}

const SESSIONS_KEY = 'phoenix:chat:sessions'
const ACTIVE_KEY   = 'phoenix:chat:activeId'

function loadSessions(): ChatSession[] {
  try { return JSON.parse(localStorage.getItem(SESSIONS_KEY) ?? '[]') } catch { return [] }
}

export const useChatStore = defineStore('chat', () => {
  const sessions        = ref<ChatSession[]>(loadSessions())
  const activeSessionId = ref<string | null>(
    localStorage.getItem(ACTIVE_KEY) ?? sessions.value[0]?.id ?? null,
  )
  const isStreaming     = ref(false)
  const selectedProjects   = ref<string[]>([])
  const selectedFileIds = ref<number[]>([])

  const activeSession = computed(() =>
    sessions.value.find(s => s.id === activeSessionId.value) ?? null,
  )

  const messages = computed(() => activeSession.value?.messages ?? [])

  function createSession(): ChatSession {
    const session: ChatSession = {
      id: crypto.randomUUID(),
      title: 'Новый чат',
      messages: [],
      createdAt: Date.now(),
    }
    sessions.value.unshift(session)
    activeSessionId.value = session.id
    persist()
    return session
  }

  function selectSession(id: string) {
    activeSessionId.value = id
    localStorage.setItem(ACTIVE_KEY, id)
  }

  function addMessage(msg: ChatMessage) {
    const session = activeSession.value ?? createSession()
    session.messages.push(msg)
    if (msg.role === 'user' && session.title === 'Новый чат') {
      session.title = msg.text.length > 42 ? msg.text.slice(0, 42) + '…' : msg.text
    }
    persist()
  }

  function updateLastAssistant(text: string) {
    const last = messages.value.at(-1)
    if (last?.role === 'assistant') last.text = text
  }

  function finalizeLastAssistant(text: string) {
    const last = messages.value.at(-1)
    if (!last || last.role !== 'assistant') return
    last.text = text
    try { last.parsed = JSON.parse(text) } catch { /* plain text */ }
    persist()
  }

  function toggleProject(project: string) {
    const idx = selectedProjects.value.indexOf(project)
    if (idx >= 0) selectedProjects.value.splice(idx, 1)
    else selectedProjects.value.push(project)
  }

  function persist() {
    localStorage.setItem(SESSIONS_KEY, JSON.stringify(sessions.value.slice(0, 30)))
    if (activeSessionId.value) localStorage.setItem(ACTIVE_KEY, activeSessionId.value)
  }

  return {
    sessions, activeSessionId, activeSession, messages, isStreaming, selectedProjects, selectedFileIds,
    createSession, selectSession, addMessage, updateLastAssistant, finalizeLastAssistant, toggleProject,
  }
})
