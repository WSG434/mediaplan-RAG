import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '../api/client'

export interface MediaFile {
  id: number
  name: string
  team: string | null
  status: string
  rows_count: number | null
  columns: string[] | null
  uploaded_at: string
}

export const useFilesStore = defineStore('files', () => {
  const files = ref<MediaFile[]>([])
  const loading = ref(false)

  async function fetchFiles() {
    loading.value = true
    try {
      const { data } = await api.get<MediaFile[]>('/files')
      files.value = data
    } finally {
      loading.value = false
    }
  }

  async function getStatus(id: number): Promise<string> {
    const { data } = await api.get<{ status: string }>(`/files/${id}/status`)
    return data.status
  }

  return { files, loading, fetchFiles, getStatus }
})
