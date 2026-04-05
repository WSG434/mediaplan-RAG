<template>
  <button :class="['btn', `btn--${variant}`]">
    <slot />
  </button>
</template>

<script setup lang="ts">
withDefaults(
  defineProps<{ variant?: 'ghost' | 'danger' | 'outline' | 'primary' }>(),
  { variant: 'ghost' },
)
</script>

<style scoped>
.btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: var(--space-1);
  border: none;
  cursor: pointer;
  font-family: inherit;
  font-size: 13px;
  font-weight: 500;
  line-height: 1;
  border-radius: var(--radius-md);
  transition: color 0.15s, background 0.15s;
}

.btn--ghost {
  background: transparent;
  color: var(--text-tertiary);
  padding: 4px 8px;
}
.btn--ghost:hover {
  color: var(--text);
  background: var(--bg-hover);
}

.btn--danger {
  background: transparent;
  color: var(--text-tertiary);
  padding: 4px;
}
.btn--danger:hover {
  color: var(--danger);
  background: var(--danger-bg);
}

.btn--outline {
  background: transparent;
  color: var(--text);
  padding: 4px 12px;
  border: 1px solid var(--border);
}
.btn--outline:hover {
  background: var(--bg-hover);
  border-color: var(--border-strong);
}

.btn--primary {
  background: var(--accent);
  color: #fff;
  padding: 6px 14px;
}
.btn--primary:hover {
  background: var(--accent-hover);
}

.btn:disabled {
  opacity: 0.4;
  cursor: default;
  pointer-events: none;
}
</style>
