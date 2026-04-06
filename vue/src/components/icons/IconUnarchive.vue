<template>
  <svg :width="size" :height="size" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
    <polyline points="21 8 21 21 3 21 3 8" />
    <rect x="1" y="3" width="22" height="5" rx="1" />
    <line x1="12" y1="12" x2="12" y2="17" />
    <polyline points="9 14 12 11 15 14" />
  </svg>
</template>
<script setup lang="ts">
defineProps<{ size?: number }>()
</script>
