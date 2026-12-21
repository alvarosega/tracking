<template>
  <div
    :class="[
      'apple-glass-card rounded-[16px] p-3.5 sm:p-4 transition-all duration-200 relative overflow-hidden group',
      borderClass || ''
    ]"
  >
    <!-- Barra sutil superior de acento si se especifica -->
    <div
      v-if="accentColor"
      :class="['absolute top-0 left-0 right-0 h-[2px]', accentColorClass]"
    ></div>

    <div class="flex items-start justify-between">
      <div class="space-y-1">
        <span class="text-[11px] font-semibold uppercase tracking-wider text-[#6E6E73] font-mono">
          {{ label }}
        </span>
        <div class="flex items-baseline space-x-2">
          <span class="text-xl sm:text-2xl font-bold text-[#1D1D1F] font-mono tracking-tight tabular-nums">
            {{ value }}
          </span>
          <span v-if="unit" class="text-xs text-[#6E6E73] font-medium">
            {{ unit }}
          </span>
        </div>
      </div>

      <!-- Icono o badge indicador -->
      <div
        v-if="$slots.icon || iconBg"
        class="w-8 h-8 rounded-[10px] flex items-center justify-center shrink-0 border"
        :class="iconBg || 'bg-[#0071E3]/10 border-[#0071E3]/20 text-[#0071E3]'"
      >
        <slot name="icon" />
      </div>
    </div>

    <!-- Descripción o subtexto -->
    <div v-if="description || $slots.footer" class="mt-2.5 pt-2 border-t border-black/[0.06] flex items-center justify-between text-[11px] text-[#6E6E73]">
      <span>{{ description }}</span>
      <slot name="footer" />
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
  label: {
    type: String,
    required: true,
  },
  value: {
    type: [String, Number],
    required: true,
  },
  unit: {
    type: String,
    default: null,
  },
  description: {
    type: String,
    default: null,
  },
  accentColor: {
    type: String,
    default: null, // sky, emerald, amber, rose, slate
  },
  iconBg: {
    type: String,
    default: null,
  },
  borderClass: {
    type: String,
    default: null,
  }
});

const accentColorClass = computed(() => {
  const map = {
    sky: 'bg-[#0071E3]',
    emerald: 'bg-emerald-500',
    amber: 'bg-amber-500',
    rose: 'bg-rose-500',
    slate: 'bg-[#0071E3]',
  };
  return map[props.accentColor] || 'bg-[#0071E3]';
});
</script>

