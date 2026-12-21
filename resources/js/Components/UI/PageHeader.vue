<template>
  <div class="apple-glass-card rounded-[16px] px-4 py-3.5 sm:px-5 sm:py-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
    <div class="space-y-0.5">
      <div class="flex items-center space-x-2">
        <span
          v-if="badge"
          class="text-[10px] font-mono font-semibold px-2 py-0.5 rounded-[7px] uppercase tracking-wider border"
          :class="badgeColorClass"
        >
          {{ badge }}
        </span>
        <h1 class="text-lg sm:text-xl font-bold tracking-tight text-[#1D1D1F]">
          {{ title }}
        </h1>
      </div>
      <p v-if="subtitle" class="text-xs text-[#6E6E73]">
        {{ subtitle }}
      </p>
    </div>

    <!-- Acciones y Chips en el extremo derecho -->
    <div class="flex items-center flex-wrap gap-2">
      <slot name="actions" />
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  title: {
    type: String,
    required: true,
  },
  subtitle: {
    type: String,
    default: null,
  },
  badge: {
    type: String,
    default: null,
  },
  badgeColor: {
    type: String,
    default: 'slate', // slate, emerald, sky, amber, rose
  }
});

const badgeColorClass = computed(() => {
  const map = {
    slate: 'bg-[#0071E3]/10 text-[#0071E3] border-[#0071E3]/25',
    emerald: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    sky: 'bg-[#0071E3]/10 text-[#0071E3] border-[#0071E3]/25',
    amber: 'bg-amber-50 text-amber-700 border-amber-200',
    rose: 'bg-rose-50 text-rose-700 border-rose-200',
  };
  return map[props.badgeColor] || map.slate;
});
</script>

