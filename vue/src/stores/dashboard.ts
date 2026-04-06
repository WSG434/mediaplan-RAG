import { defineStore } from 'pinia'
import { ref } from 'vue'
import api from '../api/client'

export interface TeamStat {
  project: string | null
  files: number
  rows: number
}

export interface DashboardData {
  summary: {
    total_files: number
    total_rows: number
    projects_count: number
  }
  by_project: TeamStat[]
}

export const useDashboardStore = defineStore('dashboard', () => {
  const data = ref<DashboardData | null>(null)
  const loading = ref(false)

  async function fetchDashboard() {
    loading.value = true
    try {
      const { data: res } = await api.get<DashboardData>('/dashboard')
      data.value = res
    } finally {
      loading.value = false
    }
  }

  return { data, loading, fetchDashboard }
})
