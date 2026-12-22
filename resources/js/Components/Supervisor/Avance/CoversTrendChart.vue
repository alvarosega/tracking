<template>
  <section class="apple-glass-card rounded-[16px] p-4 border border-black/[0.06] shadow-xs">
    <!-- Cabecera ejecutiva con Breadcrumb, Métrica y Resumen de la Serie Activa -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5 pb-3 mb-3 border-b border-black/[0.06]">
      <!-- Izquierda: Breadcrumb + Selector de Métrica -->
      <div class="space-y-1.5 min-w-0">
        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
          <button
            type="button"
            @click="$emit('seleccionar', null)"
            class="font-bold uppercase tracking-wider transition-colors cursor-pointer"
            :class="!seleccion ? 'text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#0071E3]'"
          >
            Total Covers
          </button>

          <template v-if="seleccion?.codigo">
            <svg class="w-3 h-3 text-[#C7C7CC]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
            </svg>
            <button
              type="button"
              @click="$emit('seleccionar', { codigo: seleccion.codigo })"
              class="font-mono font-bold transition-colors cursor-pointer"
              :class="!seleccion.cluster ? 'text-[#0071E3]' : 'text-[#86868B] hover:text-[#0071E3]'"
            >
              {{ seleccion.codigo }}
            </button>
          </template>

          <template v-if="seleccion?.cluster">
            <svg class="w-3 h-3 text-[#C7C7CC]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
            </svg>
            <button
              type="button"
              @click="$emit('seleccionar', { codigo: seleccion.codigo, cluster: seleccion.cluster })"
              class="font-bold uppercase tracking-wider transition-colors cursor-pointer"
              :class="!seleccion.ruta ? 'text-[#0071E3]' : 'text-[#86868B] hover:text-[#0071E3]'"
            >
              {{ seleccion.cluster }}
            </button>
          </template>

          <template v-if="seleccion?.ruta">
            <svg class="w-3 h-3 text-[#C7C7CC]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
            </svg>
            <span class="font-mono font-bold text-[#0071E3]">
              {{ seleccion.ruta }}
            </span>
          </template>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <div class="inline-flex items-center bg-black/[0.04] p-0.5 rounded-[8px] text-[10px]">
            <button
              v-for="m in METRICAS"
              :key="m.id"
              type="button"
              @click="metricaActiva = m.id"
              class="px-2 py-0.5 rounded-[6px] font-semibold transition-all cursor-pointer"
              :class="metricaActiva === m.id ? 'bg-white text-[#1D1D1F] shadow-2xs font-bold' : 'text-[#86868B] hover:text-[#1D1D1F]'"
            >
              {{ m.label }}
            </button>
          </div>
          <span class="font-mono text-[10px] text-[#86868B]">
            {{ fechas.length }} {{ fechas.length === 1 ? 'día' : 'días' }} con facturación
          </span>
        </div>
      </div>

      <!-- Derecha: Resumen compacto de la selección activa -->
      <div v-if="serie" class="flex flex-wrap items-center gap-1.5">
        <div class="px-2.5 py-1 rounded-[9px] bg-black/[0.025] border border-black/[0.05]">
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Venta</div>
          <div class="text-[12px] font-bold font-mono tabular-nums text-[#1D1D1F]">
            Bs {{ fmtNum(serie.venta_bs ?? serie.venta_total) }}
          </div>
        </div>
        <div class="px-2.5 py-1 rounded-[9px] bg-amber-50/70 border border-amber-200/70">
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-amber-800/80">Inversión Promo</div>
          <div class="flex items-baseline gap-1 font-mono tabular-nums">
            <span class="text-[12px] font-bold text-amber-800">Bs {{ fmtNum(serie.descuento_bs ?? serie.descuento_total) }}</span>
            <span class="text-[9.5px] font-semibold text-amber-700/80">{{ fmtPct(serie.desc_pct) }}</span>
          </div>
        </div>
        <div class="px-2.5 py-1 rounded-[9px] bg-black/[0.025] border border-black/[0.05]">
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Unidades</div>
          <div class="text-[12px] font-bold font-mono tabular-nums text-[#1D1D1F]">
            {{ fmtInt(serie.unidades ?? serie.unidades_total) }}
          </div>
        </div>
        <div class="px-2.5 py-1 rounded-[9px] bg-black/[0.025] border border-black/[0.05]">
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Clientes</div>
          <div class="text-[12px] font-bold font-mono tabular-nums text-[#0071E3]">
            {{ fmtInt(serie.clientes ?? serie.clientes_total) }}
          </div>
        </div>
        <div class="px-2.5 py-1 rounded-[9px] bg-black/[0.025] border border-black/[0.05]">
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Drop / Cli</div>
          <div class="text-[12px] font-bold font-mono tabular-nums text-[#1D1D1F]">
            Bs {{ fmtDec(serie.drop_cliente) }}
          </div>
        </div>
      </div>
    </div>

    <!-- Lienzo SVG -->
    <div
      ref="containerRef"
      class="relative w-full h-[190px] select-none"
      @mousemove="onMouseMove"
      @mouseleave="hoverIdx = null"
    >
      <div v-if="fechas.length === 0" class="w-full h-full flex items-center justify-center text-xs text-[#86868B]">
        Sin datos diarios en el rango seleccionado.
      </div>

      <svg
        v-else-if="svgWidth > 0"
        :viewBox="`0 0 ${svgWidth} ${svgHeight}`"
        class="w-full h-full overflow-visible"
      >
        <defs>
          <linearGradient id="coversAreaGrad" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" :stop-color="colorPrincipal" stop-opacity="0.18" />
            <stop offset="100%" :stop-color="colorPrincipal" stop-opacity="0.0" />
          </linearGradient>
        </defs>

        <!-- Cuadrícula Y -->
        <g>
          <template v-for="tick in chartData.yTicks" :key="tick.label">
            <line
              :x1="padding.left"
              :y1="tick.y"
              :x2="svgWidth - padding.right"
              :y2="tick.y"
              stroke="rgba(15, 23, 42, 0.06)"
              stroke-dasharray="3 3"
              stroke-width="1"
            />
            <text
              :x="padding.left - 8"
              :y="tick.y + 3.5"
              text-anchor="end"
              class="font-mono text-[9.5px] font-medium fill-[#86868B]"
            >
              {{ tick.label }}
            </text>
          </template>
        </g>

        <!-- Línea guía vertical hover -->
        <line
          v-if="hoverIdx !== null && chartData.pts[hoverIdx]"
          :x1="chartData.pts[hoverIdx].x"
          :y1="padding.top"
          :x2="chartData.pts[hoverIdx].x"
          :y2="svgHeight - padding.bottom"
          :stroke="colorPrincipal"
          stroke-opacity="0.28"
          stroke-width="1.5"
          stroke-dasharray="3 3"
        />

        <!-- Etiquetas eje X -->
        <g>
          <template v-for="(f, idx) in fechas" :key="'x-' + f">
            <text
              v-if="mostrarLabelX(idx)"
              :x="obtenerX(idx)"
              :y="svgHeight - padding.bottom + 18"
              text-anchor="middle"
              class="font-mono text-[9.5px] font-semibold"
              :class="hoverIdx === idx ? 'fill-[#0071E3]' : 'fill-[#86868B]'"
            >
              {{ formatearFechaCorta(f) }}
            </text>
          </template>
        </g>

        <!-- Área y Línea -->
        <path v-if="areaPath" :d="areaPath" fill="url(#coversAreaGrad)" />
        <path
          v-if="linePath"
          :d="linePath"
          fill="none"
          :stroke="colorPrincipal"
          stroke-width="2.25"
          stroke-linecap="round"
          stroke-linejoin="round"
        />

        <!-- Puntos -->
        <g>
          <circle
            v-if="hoverIdx !== null && chartData.pts[hoverIdx]"
            :cx="chartData.pts[hoverIdx].x"
            :cy="chartData.pts[hoverIdx].y"
            r="8"
            :fill="colorPrincipal"
            fill-opacity="0.16"
          />
          <circle
            v-for="(p, idx) in chartData.pts"
            :key="'pt-' + idx"
            :cx="p.x"
            :cy="p.y"
            :r="hoverIdx === idx ? 4.5 : (fechas.length <= 20 ? 3 : 2)"
            :fill="hoverIdx === idx ? colorPrincipal : '#ffffff'"
            :stroke="colorPrincipal"
            stroke-width="1.75"
          />
        </g>
      </svg>

      <!-- Tooltip flotante -->
      <div
        v-if="hoverIdx !== null && fechaHover"
        class="pointer-events-none absolute top-1 z-30 bg-white/95 backdrop-blur-xl border border-black/[0.08] rounded-[11px] shadow-[0_8px_24px_rgba(15,23,42,0.12)] px-3 py-2 text-[10.5px] min-w-[185px]"
        :style="tooltipStyle"
      >
        <div class="font-bold text-[#1D1D1F] pb-1 mb-1 border-b border-black/[0.06] font-mono">
          {{ fechaHover }}
        </div>
        <div class="space-y-0.5 font-mono tabular-nums">
          <div class="flex items-center justify-between gap-4">
            <span class="font-sans text-[#6E6E73]">Venta</span>
            <span class="font-bold text-[#1D1D1F]">Bs {{ fmtNum(valorHover.venta_bs) }}</span>
          </div>
          <div class="flex items-center justify-between gap-4">
            <span class="font-sans text-[#6E6E73]">Promo</span>
            <span class="font-bold text-amber-700">Bs {{ fmtNum(valorHover.descuento_bs) }}</span>
          </div>
          <div class="flex items-center justify-between gap-4">
            <span class="font-sans text-[#6E6E73]">Unidades</span>
            <span class="font-semibold text-[#1D1D1F]">{{ fmtInt(valorHover.unidades) }}</span>
          </div>
          <div class="flex items-center justify-between gap-4">
            <span class="font-sans text-[#6E6E73]">Clientes</span>
            <span class="font-semibold text-[#0071E3]">{{ fmtInt(valorHover.clientes) }}</span>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'

const METRICAS = [
  { id: 'venta_bs', label: 'Venta', color: '#0071E3' },
  { id: 'descuento_bs', label: 'Promo', color: '#D97706' },
  { id: 'unidades', label: 'Unidades', color: '#059669' },
  { id: 'clientes', label: 'Clientes', color: '#6366F1' },
]

const props = defineProps({
  fechas: { type: Array, default: () => [] },
  serie: { type: Object, default: null },
  seleccion: { type: Object, default: null },
})

defineEmits(['seleccionar'])

const metricaActiva = ref('venta_bs')
const hoverIdx = ref(null)
const containerRef = ref(null)
const svgWidth = ref(960)
const svgHeight = 190

const padding = { top: 14, right: 20, bottom: 26, left: 56 }
let resizeObserver = null

onMounted(() => {
  if (containerRef.value) {
    svgWidth.value = Math.max(320, Math.round(containerRef.value.clientWidth))
    resizeObserver = new ResizeObserver((entries) => {
      for (const entry of entries) {
        if (entry.contentRect.width > 0) {
          svgWidth.value = Math.max(320, Math.round(entry.contentRect.width))
        }
      }
    })
    resizeObserver.observe(containerRef.value)
  }
})

onUnmounted(() => {
  if (resizeObserver) resizeObserver.disconnect()
})

const colorPrincipal = computed(() => {
  return METRICAS.find(m => m.id === metricaActiva.value)?.color || '#0071E3'
})

function valorDe(fecha) {
  return props.serie?.serie_diaria?.[fecha] || { venta_bs: 0, descuento_bs: 0, unidades: 0, clientes: 0 }
}

function obtenerX(idx) {
  const n = props.fechas.length
  const plotW = svgWidth.value - padding.left - padding.right
  if (n <= 1) return padding.left + plotW / 2
  return padding.left + idx * (plotW / (n - 1))
}

function mostrarLabelX(idx) {
  const n = props.fechas.length
  if (n <= 12) return true
  const step = Math.ceil(n / 10)
  return idx === 0 || idx === n - 1 || idx % step === 0
}

function formatearFechaCorta(f) {
  if (!f || f.length < 10) return f
  return `${f.slice(8, 10)}/${f.slice(5, 7)}`
}

const chartData = computed(() => {
  if (!props.fechas.length || !props.serie) return { pts: [], yTicks: [] }
  const key = metricaActiva.value
  let maxVal = 0
  for (const f of props.fechas) {
    maxVal = Math.max(maxVal, Number(valorDe(f)[key] || 0))
  }
  const techo = maxVal > 0 ? maxVal * 1.15 : 10
  const plotH = svgHeight - padding.top - padding.bottom
  const baseY = svgHeight - padding.bottom
  const toY = (v) => baseY - (Math.max(0, Number(v || 0)) / techo) * plotH

  const pts = props.fechas.map((f, idx) => ({
    x: obtenerX(idx),
    y: toY(valorDe(f)[key]),
  }))

  const yTicks = [0, 0.33, 0.66, 1].map((frac) => ({
    y: baseY - frac * plotH,
    label: fmtCompacto(techo * frac),
  }))

  return { pts, yTicks }
})

const linePath = computed(() => {
  const pts = chartData.value.pts
  if (!pts.length) return ''
  return pts.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
})

const areaPath = computed(() => {
  const pts = chartData.value.pts
  if (pts.length < 2) return ''
  const baseY = svgHeight - padding.bottom
  return `${linePath.value} L ${pts[pts.length - 1].x.toFixed(1)} ${baseY} L ${pts[0].x.toFixed(1)} ${baseY} Z`
})

const fechaHover = computed(() => (hoverIdx.value !== null ? props.fechas[hoverIdx.value] || null : null))
const valorHover = computed(() => (fechaHover.value ? valorDe(fechaHover.value) : { venta_bs: 0, descuento_bs: 0, unidades: 0, clientes: 0 }))

const tooltipStyle = computed(() => {
  if (hoverIdx.value === null || !props.fechas.length) return {}
  const x = obtenerX(hoverIdx.value)
  if (x > svgWidth.value * 0.65) {
    return { right: `${Math.max(12, svgWidth.value - x + 14)}px` }
  }
  return { left: `${Math.max(padding.left, x + 14)}px` }
})

function onMouseMove(e) {
  if (!containerRef.value || !props.fechas.length) return
  const rect = containerRef.value.getBoundingClientRect()
  const relX = e.clientX - rect.left
  let best = 0
  let bestDist = Infinity
  props.fechas.forEach((_, idx) => {
    const dist = Math.abs(obtenerX(idx) - relX)
    if (dist < bestDist) {
      bestDist = dist
      best = idx
    }
  })
  hoverIdx.value = best
}

const fmtInt = (v) => (Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
const fmtNum = (v) => (Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
const fmtDec = (v) => (Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const fmtPct = (v) => `${(Number(v) || 0).toFixed(1)}%`

function fmtCompacto(val) {
  const n = Number(val || 0)
  if (n >= 1_000_000) return `${(n / 1_000_000).toFixed(1)}M`
  if (n >= 1_000) return `${(n / 1_000).toFixed(0)}K`
  return n.toFixed(0)
}
</script>
