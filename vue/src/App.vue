<template>
  <div v-if="!authenticated" class="auth-overlay">
    <div class="auth-modal">
      <span class="auth-logo"><IconLayers :size="16" /> Phoenix</span>
      <form @submit.prevent="submit">
        <input
          v-model="password"
          type="password"
          placeholder="Пароль"
          class="auth-input"
          autofocus
        />
        <p v-if="error" class="auth-error">Неверный пароль</p>
        <AppButton type="submit" class="auth-btn">Войти</AppButton>
      </form>
    </div>
  </div>

  <template v-else>
  <header class="app-header">
    <div class="header-inner">
      <span class="app-logo">
        <IconLayers :size="16" />
        Phoenix
      </span>

      <nav class="app-nav">
        <RouterLink to="/" exact-active-class="active">
          <IconLayoutDashboard :size="15" />
          Dashboard
        </RouterLink>
        <RouterLink to="/table" active-class="active">
          <IconTableRows :size="15" />
          Таблица
        </RouterLink>
        <RouterLink to="/chat" active-class="active">
          <IconMessageSquare :size="15" />
          Чат
        </RouterLink>
      </nav>

      <div class="header-actions">
        <AppButton :title="isDark ? 'Светлая тема' : 'Тёмная тема'" @click="toggleTheme">
          <IconSun v-if="isDark" :size="15" />
          <IconMoon v-else :size="15" />
        </AppButton>
      </div>
    </div>
  </header>

  <main class="app-main">
    <RouterView />
  </main>
  </template>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { IconLayers, IconSun, IconMoon, IconLayoutDashboard, IconTableRows, IconMessageSquare } from './components/icons'
import AppButton from './components/ui/AppButton.vue'

const PASSWORD = 'okkam'
const authenticated = ref(localStorage.getItem('auth') === PASSWORD)
const password = ref('')
const error = ref(false)

function submit() {
  if (password.value === PASSWORD) {
    localStorage.setItem('auth', PASSWORD)
    authenticated.value = true
  } else {
    error.value = true
    password.value = ''
  }
}

const isDark = ref(localStorage.getItem('theme') === 'dark')

function applyTheme(dark: boolean) {
  document.documentElement.classList.toggle('dark', dark)
}

applyTheme(isDark.value)

function toggleTheme() {
  isDark.value = !isDark.value
  localStorage.setItem('theme', isDark.value ? 'dark' : 'light')
  applyTheme(isDark.value)
}
</script>

<style scoped>
.app-header {
  position: sticky;
  top: 0;
  z-index: 10;
  background: color-mix(in srgb, var(--bg) 85%, transparent);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  border-bottom: 1px solid var(--border);
}

.header-inner {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: stretch;
  height: 56px;
  padding: 0 var(--space-6);
}

.app-logo {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  font-size: 14px;
  font-weight: 700;
  color: var(--text);
  letter-spacing: -0.02em;
  align-self: center;
}

.app-nav {
  display: flex;
  align-items: stretch;
  gap: 0;
}

.app-nav a {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 0 16px;
  font-size: 13px;
  font-weight: 500;
  color: var(--text-tertiary);
  text-decoration: none;
  border-bottom: 2px solid transparent;
  margin-bottom: -1px;
  transition: color 0.15s, border-color 0.15s;
  white-space: nowrap;
}

.app-nav a:hover {
  color: var(--text-secondary);
}

.app-nav a.active {
  color: var(--text);
  border-bottom-color: var(--accent);
}

.header-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  align-self: center;
}

.app-main {
  flex: 1;
  padding: var(--space-6);
}

.auth-overlay {
  position: fixed;
  inset: 0;
  background: var(--bg);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 100;
}

.auth-modal {
  display: flex;
  flex-direction: column;
  gap: var(--space-6);
  width: 100%;
  max-width: 320px;
}

.auth-logo {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  font-size: 15px;
  font-weight: 600;
  color: var(--text);
}

.auth-modal form {
  display: flex;
  flex-direction: column;
  gap: var(--space-3);
}

.auth-input {
  width: 100%;
  padding: 8px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius-md);
  background: var(--bg-subtle);
  color: var(--text);
  font-size: 14px;
  outline: none;
  box-sizing: border-box;
  transition: border-color 0.15s;
}

.auth-input:focus {
  border-color: var(--text-secondary);
}

.auth-error {
  font-size: 13px;
  color: var(--error, #e05252);
  margin: 0;
}

.auth-btn {
  width: 100%;
  justify-content: center;
}
</style>
