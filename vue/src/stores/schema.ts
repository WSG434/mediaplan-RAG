import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '../api/client'

export const useSchemaStore = defineStore('schema', () => {
  const schema = ref<Record<string, string[]>>({})

  async function fetchSchema() {
    const { data } = await api.get<Record<string, string[]>>('/schema')
    schema.value = data
  }

  return { schema, fetchSchema }
})
