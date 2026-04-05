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
    <div class="header-col">
      <span class="app-logo">
        <IconLayers :size="16" />
        Phoenix
      </span>
    </div>

    <nav class="app-nav">
      <RouterLink to="/">Dashboard</RouterLink>
      <RouterLink to="/table">Таблица</RouterLink>
      <RouterLink to="/chat">Чат</RouterLink>
    </nav>

    <div class="header-col header-col--end">
      <AppButton :title="isDark ? 'Светлая тема' : 'Тёмная тема'" @click="toggleTheme">
        <IconSun v-if="isDark" :size="15" />
        <IconMoon v-else :size="15" />
      </AppButton>
    </div>
  </header>

  <main class="app-main">
    <RouterView />
  </main>
  </template>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { IconLayers, IconSun, IconMoon } from './components/icons'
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
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: center;
  padding: 0 var(--space-6);
  height: 52px;
  border-bottom: 1px solid var(--border);
  background: var(--bg);
  position: sticky;
  top: 0;
  z-index: 10;
}

.header-col {
  display: flex;
  align-items: center;
}

.header-col--end {
  justify-content: flex-end;
}

.app-logo {
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
  font-size: 14px;
  font-weight: 600;
  color: var(--text);
  letter-spacing: -0.01em;
}

.app-nav {
  display: flex;
  align-items: center;
  gap: 2px;
  background: var(--bg-subtle);
  border: 1px solid var(--border);
  border-radius: var(--radius-lg);
  padding: 3px;
}

.app-nav a {
  font-size: 13px;
  font-weight: 500;
  color: var(--text-secondary);
  text-decoration: none;
  padding: 5px 14px;
  border-radius: var(--radius-md);
  transition: color 0.15s, background 0.15s;
  white-space: nowrap;
}

.app-nav a:hover {
  color: var(--text);
}

.app-nav a.router-link-active {
  color: var(--text);
  background: var(--bg);
  box-shadow: var(--shadow-sm);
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
