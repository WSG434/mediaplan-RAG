import { defineStore } from 'pinia'
import { ref } from 'vue'

export interface ChatMessage {
  role: 'user' | 'assistant'
  text: string
}

export const useChatStore = defineStore('chat', () => {
  const messages = ref<ChatMessage[]>([])

  function addMessage(msg: ChatMessage) {
    messages.value.push(msg)
  }

  function updateLastAssistant(text: string) {
    const last = messages.value.at(-1)
    if (last?.role === 'assistant') {
      last.text = text
    }
  }

  return { messages, addMessage, updateLastAssistant }
})
