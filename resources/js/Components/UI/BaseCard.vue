<template>
  <div
    :class="[
      'apple-glass-card rounded-[16px] transition-all duration-200',
      hover ? 'hover:border-[#0071E3]/40' : '',
      paddingClasses[padding] || paddingClasses.md
    ]"
  >
    <!-- Card Header opcional -->
    <div
      v-if="$slots.header || title"
      class="flex items-center justify-between pb-3 mb-3 border-b border-black/[0.06]"
    >
      <div>
        <h3 v-if="title" class="text-xs font-bold text-[#1D1D1F] tracking-tight">
          {{ title }}
        </h3>
        <p v-if="subtitle" class="text-[11px] text-[#6E6E73] mt-0.5">
          {{ subtitle }}
        </p>
      </div>
      <div v-if="$slots.headerActions" class="flex items-center space-x-2">
        <slot name="headerActions" />
      </div>
    </div>

    <!-- Contenido Principal -->
    <slot />

    <!-- Card Footer opcional -->
    <div
      v-if="$slots.footer"
      class="pt-3 mt-3 border-t border-black/[0.06] text-xs text-[#6E6E73]"
    >
      <slot name="footer" />
    </div>
  </div>
</template>

<script setup>
defineProps({
  title: {
    type: String,
    default: null,
  },
  subtitle: {
    type: String,
    default: null,
  },
  padding: {
    type: String,
    default: 'md', // none, sm, md, lg
  },
  glass: {
    type: Boolean,
    default: false,
  },
  hover: {
    type: Boolean,
    default: false,
  }
});

const paddingClasses = {
  none: 'p-0',
  xs: 'p-2.5',
  sm: 'p-3 sm:p-3.5',
  md: 'p-4 sm:p-5',
  lg: 'p-5 sm:p-6',
};
</script>

