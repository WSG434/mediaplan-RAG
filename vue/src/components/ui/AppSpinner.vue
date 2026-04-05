<template>
  <span class="spinner" :style="{ '--sz': `${size}px` }" />
</template>

<script setup lang="ts">
withDefaults(defineProps<{ size?: number }>(), { size: 14 })
</script>

<style scoped>
.spinner {
  display: inline-block;
  flex-shrink: 0;
  width: var(--sz, 14px);
  height: var(--sz, 14px);
  border: 1.5px solid var(--border);
  border-top-color: var(--text-secondary);
  border-radius: 50%;
  animation: spin 0.7s linear infinite;
}

@keyframes spin { to { transform: rotate(360deg); } }
</style>
