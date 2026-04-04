import { createRouter, createWebHistory } from 'vue-router'
import DashboardView from '../views/DashboardView.vue'
import TableView from '../views/TableView.vue'
import ChatView from '../views/ChatView.vue'

export default createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: DashboardView },
    { path: '/table', component: TableView },
    { path: '/chat', component: ChatView },
  ],
})
