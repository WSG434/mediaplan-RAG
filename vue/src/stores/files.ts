import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '../api/client'

export interface MediaFile {
  id: number
  name: string
  project: string | null
  status: string
  rows_count: number | null
  columns: string[] | null
  uploaded_at: string
}

export interface MediaFileDetail extends MediaFile {
  success_rows_count: number | null
  failed_rows_count: number | null
  rows: Record<string, unknown>[]
  page: number
  limit: number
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

  async function retry(id: number): Promise<void> {
    const file = files.value.find(f => f.id === id)
    if (file) file.status = 'queued'
    await api.post(`/files/${id}/retry`)
    await fetchFiles()
  }

  async function remove(id: number): Promise<void> {
    files.value = files.value.filter(f => f.id !== id)
    await api.delete(`/files/${id}`)
  }

  async function fetchDetail(id: number, page = 1): Promise<MediaFileDetail> {
    const { data } = await api.get<MediaFileDetail>(`/files/${id}`, { params: { page, limit: 50 } })
    return data
  }

  async function archive(id: number): Promise<void> {
    const file = files.value.find(f => f.id === id)
    if (file) file.status = 'archived'
    await api.post(`/files/${id}/archive`)
  }

  async function restore(id: number): Promise<void> {
    const file = files.value.find(f => f.id === id)
    if (file) file.status = 'active'
    await api.post(`/files/${id}/restore`)
  }

  return { files, loading, fetchFiles, getStatus, fetchDetail, retry, remove, archive, restore }
})
