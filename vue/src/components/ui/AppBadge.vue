<template>
  <span :class="['badge', `badge--${status}`]">{{ status }}</span>
</template>

<script setup lang="ts">
defineProps<{ status: string }>()
</script>

<style scoped>
.badge {
  display: inline-block;
  padding: 2px 7px;
  border-radius: var(--radius-sm);
  font-size: 11px;
  font-weight: 500;
  line-height: 1.4;
  white-space: nowrap;
}

.badge--queued     { background: var(--status-queued-bg);     color: var(--status-queued-text); }
.badge--processing { background: var(--status-processing-bg); color: var(--status-processing-text); }
.badge--active     { background: var(--status-active-bg);     color: var(--status-active-text); }
.badge--failed     { background: var(--status-failed-bg);     color: var(--status-failed-text); }
.badge--archived   { background: var(--bg-subtle);            color: var(--text-tertiary); }
</style>
