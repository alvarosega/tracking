<template>
  <section class="apple-glass-card rounded-[16px] p-4 sm:p-5 border border-black/[0.06] shadow-xs">
    <!-- Cabecera ejecutiva con Breadcrumb y Resumen de Serie -->
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-3.5 mb-3.5 border-b border-black/[0.06]">
      <!-- Izquierda: Título y Breadcrumb interactivo -->
      <div class="space-y-1">
        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
          <button
            type="button"
            @click="$emit('seleccionar', null)"
            class="font-bold uppercase tracking-wider transition-colors cursor-pointer"
            :class="!seleccion ? 'text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#0071E3]'"
          >
            Sell Out Total
          </button>

          <template v-if="seleccion?.cluster">
            <svg class="w-3 h-3 text-[#C7C7CC]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
            </svg>
            <button
              type="button"
              @click="$emit('seleccionar', { cluster: seleccion.cluster })"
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
            <button
              type="button"
              @click="$emit('seleccionar', { cluster: seleccion.cluster, ruta: seleccion.ruta })"
              class="font-bold uppercase tracking-wider transition-colors cursor-pointer"
              :class="!seleccion.clienteKey ? 'text-[#0071E3]' : 'text-[#86868B] hover:text-[#0071E3]'"
            >
              {{ seleccion.ruta }}
            </button>
          </template>

          <template v-if="seleccion?.clienteKey">
            <svg class="w-3 h-3 text-[#C7C7CC]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
            </svg>
            <span class="font-bold uppercase tracking-wider text-[#0071E3] truncate max-w-[240px]" :title="seleccion.clienteLabel">
              {{ seleccion.clienteLabel }}
            </span>
          </template>
        </div>

        <!-- Leyenda compacta -->
        <div class="flex items-center gap-4 text-[10.5px] font-medium text-[#6E6E73]">
          <div class="flex items-center gap-1.5">
            <span class="w-3 h-[2.5px] rounded-full bg-[#0071E3]"></span>
            <span class="text-[#1D1D1F] font-semibold">Sell Out TY</span>
          </div>
          <div class="flex items-center gap-1.5">
            <span class="w-3 h-0 border-t-2 border-dashed border-[#86868B]"></span>
            <span>Sell Out LY</span>
          </div>
          <span class="hidden sm:inline text-[#AEAEB2]">·</span>
          <span class="hidden sm:inline font-mono text-[10px] text-[#86868B]">
            {{ meses.length }} {{ meses.length === 1 ? 'mes' : 'meses' }}
          </span>
        </div>
      </div>

      <!-- Derecha: 5 KPIs ejecutivos de la serie activa -->
      <div v-if="serie" class="flex flex-wrap items-center gap-1.5 sm:gap-2">
        <div class="px-2.5 py-1.5 rounded-[10px] bg-black/[0.025] border border-black/[0.05]">
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Sell Out TY</div>
          <div class="text-[12.5px] font-bold font-mono tabular-nums text-[#1D1D1F]">
            {{ unidad }} {{ formatNum(serie.total_ty) }}
          </div>
        </div>

        <div class="px-2.5 py-1.5 rounded-[10px] bg-black/[0.025] border border-black/[0.05]">
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Sell Out LY</div>
          <div class="text-[12.5px] font-semibold font-mono tabular-nums text-[#6E6E73]">
            {{ unidad }} {{ formatNum(serie.total_ly) }}
          </div>
        </div>

        <div class="px-2.5 py-1.5 rounded-[10px] border" :class="badgeCrecimiento(serie.dif_total)">
          <div class="text-[8.5px] font-bold uppercase tracking-wider opacity-75">Variación (Δ {{ unidad }} / %)</div>
          <div class="flex items-baseline gap-1.5 font-mono tabular-nums">
            <span class="text-[12.5px] font-bold">{{ formatDelta(serie.dif_total) }}</span>
            <span class="text-[10.5px] font-bold opacity-85">{{ formatPct(serie.crec_total_pct) }}</span>
          </div>
        </div>

        <div
          v-if="!seleccion?.clienteKey"
          class="px-2.5 py-1.5 rounded-[10px] bg-black/[0.025] border border-black/[0.05]"
          :title="`Clientes activos TY: ${formatNum(serie.clientes_ty)} vs LY: ${formatNum(serie.clientes_ly)}`"
        >
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Clientes</div>
          <div class="flex items-baseline gap-1.5 font-mono tabular-nums">
            <span class="text-[12.5px] font-bold text-[#1D1D1F]">{{ formatNum(serie.clientes_ty) }}</span>
            <span class="text-[10px] font-semibold" :class="colorTextoVariacion(serie.crec_clientes_pct)">
              {{ formatPct(serie.crec_clientes_pct) }}
            </span>
          </div>
        </div>

        <div
          v-else
          class="px-2.5 py-1.5 rounded-[10px] bg-black/[0.025] border border-black/[0.05]"
          :title="`Facturas TY: ${formatNum(serie.facturas_ty)} vs LY: ${formatNum(serie.facturas_ly)}`"
        >
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Facturas</div>
          <div class="flex items-baseline gap-1.5 font-mono tabular-nums">
            <span class="text-[12.5px] font-bold text-[#1D1D1F]">{{ formatNum(serie.facturas_ty) }}</span>
            <span class="text-[10px] text-[#86868B]">LY {{ formatNum(serie.facturas_ly) }}</span>
          </div>
        </div>

        <div
          class="px-2.5 py-1.5 rounded-[10px] bg-black/[0.025] border border-black/[0.05]"
          :title="`Drop Size TY: ${unidad} ${formatDecimal(serie.drop_size_ty)} vs LY: ${unidad} ${formatDecimal(serie.drop_size_ly)}`"
        >
          <div class="text-[8.5px] font-bold uppercase tracking-wider text-[#86868B]">Drop Size</div>
          <div class="flex items-baseline gap-1.5 font-mono tabular-nums">
            <span class="text-[12.5px] font-bold text-[#1D1D1F]">{{ unidad }} {{ formatDecimal(serie.drop_size_ty) }}</span>
            <span class="text-[10px] font-semibold" :class="colorTextoVariacion(serie.crec_drop_size_pct)">
              {{ formatPct(serie.crec_drop_size_pct) }}
            </span>
          </div>
        </div>
      </div>
    </div>

    <!-- Lienzo SVG con proporciones reales (ResizeObserver, sin distorsión) -->
    <div
      ref="containerRef"
      class="relative w-full h-[244px] select-none"
      @mousemove="onMouseMove"
      @mouseleave="$emit('update:hoverMesIdx', null)"
    >
      <svg
        v-if="svgWidth > 0"
        :viewBox="`0 0 ${svgWidth} ${svgHeight}`"
        class="w-full h-full overflow-visible"
      >
        <defs>
          <linearGradient id="sellOutAreaGrad" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0%" stop-color="#0071E3" stop-opacity="0.16" />
            <stop offset="100%" stop-color="#0071E3" stop-opacity="0.0" />
          </linearGradient>
        </defs>

        <!-- Cuadrícula horizontal y etiquetas eje Y -->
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
              :x="padding.left - 10"
              :y="tick.y + 3.5"
              text-anchor="end"
              class="font-mono text-[10px] font-medium fill-[#86868B]"
            >
              {{ tick.label }}
            </text>
          </template>
        </g>

        <!-- Banda sutil para mes abierto (en curso) -->
        <rect
          v-if="ultimoMesAbierto && chartData.tyPts.length > 0"
          :x="Math.max(padding.left, chartData.tyPts[chartData.tyPts.length - 1].x - 26)"
          :y="padding.top"
          :width="Math.min(52, svgWidth - padding.right - Math.max(padding.left, chartData.tyPts[chartData.tyPts.length - 1].x - 26) + 14)"
          :height="svgHeight - padding.top - padding.bottom"
          rx="6"
          fill="rgba(0, 113, 227, 0.045)"
        />

        <!-- Línea guía vertical al hacer hover -->
        <line
          v-if="hoverMesIdx !== null && chartData.tyPts[hoverMesIdx]"
          :x1="chartData.tyPts[hoverMesIdx].x"
          :y1="padding.top"
          :x2="chartData.tyPts[hoverMesIdx].x"
          :y2="svgHeight - padding.bottom"
          stroke="rgba(0, 113, 227, 0.25)"
          stroke-width="1.5"
          stroke-dasharray="3 3"
        />

        <!-- Etiquetas eje X (Meses + % Crecimiento) -->
        <g>
          <template v-for="(m, idx) in meses" :key="'x-' + m.key">
            <text
              :x="obtenerX(idx)"
              :y="svgHeight - padding.bottom + 18"
              text-anchor="middle"
              class="font-mono text-[10.5px] font-semibold transition-colors"
              :class="hoverMesIdx === idx ? 'fill-[#0071E3]' : 'fill-[#6E6E73]'"
            >
              {{ m.nombre }} {{ String(m.anio).slice(2) }}
            </text>
            <text
              v-if="serie"
              :x="obtenerX(idx)"
              :y="svgHeight - padding.bottom + 33"
              text-anchor="middle"
              class="font-mono text-[9.5px] font-bold tabular-nums"
              :class="colorFillVariacion(valorDe(m.key).crec_pct)"
            >
              {{ formatPct(valorDe(m.key).crec_pct) }}
            </text>
          </template>
        </g>

        <!-- Área bajo la curva TY -->
        <path v-if="areaTY" :d="areaTY" fill="url(#sellOutAreaGrad)" />

        <!-- Serie LY (Discontinua) -->
        <path
          v-if="pathLY"
          :d="pathLY"
          fill="none"
          stroke="#98989D"
          stroke-width="1.75"
          stroke-dasharray="5 4"
          stroke-linecap="round"
          stroke-linejoin="round"
        />

        <!-- Serie TY (Principal: sólida en meses cerrados, punteada en el tramo del mes abierto) -->
        <path
          v-if="pathTYCerrado"
          :d="pathTYCerrado"
          fill="none"
          stroke="#0071E3"
          stroke-width="2.5"
          stroke-linecap="round"
          stroke-linejoin="round"
        />
        <path
          v-if="pathTYAbierto"
          :d="pathTYAbierto"
          fill="none"
          stroke="#0071E3"
          stroke-width="2.25"
          stroke-dasharray="4 4"
          stroke-linecap="round"
          stroke-linejoin="round"
          opacity="0.8"
        />

        <!-- Puntos LY -->
        <g>
          <circle
            v-for="(p, idx) in chartData.lyPts"
            :key="'ly-' + idx"
            :cx="p.x"
            :cy="p.y"
            :r="hoverMesIdx === idx ? 4.5 : 2.75"
            fill="#ffffff"
            stroke="#86868B"
            stroke-width="1.75"
          />
        </g>

        <!-- Puntos TY con halo en hover -->
        <g>
          <circle
            v-if="hoverMesIdx !== null && chartData.tyPts[hoverMesIdx]"
            :cx="chartData.tyPts[hoverMesIdx].x"
            :cy="chartData.tyPts[hoverMesIdx].y"
            r="9"
            fill="rgba(0, 113, 227, 0.14)"
          />
          <circle
            v-for="(p, idx) in chartData.tyPts"
            :key="'ty-' + idx"
            :cx="p.x"
            :cy="p.y"
            :r="hoverMesIdx === idx ? 5 : 3.25"
            :fill="hoverMesIdx === idx ? '#0071E3' : '#ffffff'"
            stroke="#0071E3"
            stroke-width="2"
          />
        </g>
      </svg>

      <!-- Tooltip flotante -->
      <div
        v-if="hoverMesIdx !== null && mesHover"
        class="pointer-events-none absolute top-1 z-30 bg-white/95 backdrop-blur-xl border border-black/[0.08] rounded-[12px] shadow-[0_8px_24px_rgba(15,23,42,0.12)] px-3.5 py-2.5 text-[11px] min-w-[205px]"
        :style="tooltipStyle"
      >
        <div class="flex items-center justify-between gap-3 pb-1.5 mb-1.5 border-b border-black/[0.06]">
          <span class="font-bold text-[#1D1D1F]">{{ mesHover.etiqueta }}</span>
          <span
            class="font-mono text-[10px] font-bold px-1.5 py-0.5 rounded-[5px]"
            :class="pillCrecimiento(valorHover.crec_pct)"
          >
            {{ formatPct(valorHover.crec_pct) }}
          </span>
        </div>
        <div class="space-y-1 font-mono tabular-nums text-[11px]">
          <div class="flex items-center justify-between gap-4">
            <span class="font-sans text-[#6E6E73] flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full bg-[#0071E3]"></span>
              Sell Out TY
            </span>
            <span class="font-bold text-[#1D1D1F]">{{ unidad }} {{ formatNum(valorHover.ty) }}</span>
          </div>
          <div class="flex items-center justify-between gap-4">
            <span class="font-sans text-[#6E6E73] flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full bg-[#98989D]"></span>
              Sell Out LY
            </span>
            <span class="text-[#6E6E73]">{{ unidad }} {{ formatNum(valorHover.ly) }}</span>
          </div>
          <div class="flex items-center justify-between gap-4 pt-1 border-t border-black/[0.06]">
            <span class="font-sans text-[#6E6E73]">Variación</span>
            <span class="font-bold" :class="colorTextoVariacion(valorHover.dif)">
              {{ formatDelta(valorHover.dif) }}
            </span>
          </div>
          <div class="flex items-center justify-between gap-4 text-[10px] text-[#6E6E73]">
            <span class="font-sans">Drop / {{ seleccion?.clienteKey ? 'Fac.' : 'Cli.' }}</span>
            <span>
              {{ unidad }} {{ formatDecimal(valorHover.drop_size_ty) }} ·
              {{ formatNum(seleccion?.clienteKey ? valorHover.facturas_ty : valorHover.clientes_ty) }}
            </span>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'

const props = defineProps({
  meses: { type: Array, default: () => [] },
  serie: { type: Object, default: null },
  seleccion: { type: Object, default: null },
  unidad: { type: String, default: 'Bs' },
  hoverMesIdx: { type: Number, default: null },
})

const emit = defineEmits(['seleccionar', 'update:hoverMesIdx'])

const containerRef = ref(null)
const svgWidth = ref(960)
const svgHeight = 244

const padding = {
  top: 16,
  right: 28,
  bottom: 44,
  left: 64,
}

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
  if (resizeObserver) {
    resizeObserver.disconnect()
  }
})

function valorDe(key) {
  return props.serie?.valores_mes?.[key] || { ty: 0, ly: 0, crec_pct: 0 }
}

function obtenerX(idx) {
  const n = props.meses.length
  const plotW = svgWidth.value - padding.left - padding.right
  if (n <= 1) return padding.left + plotW / 2
  return padding.left + idx * (plotW / (n - 1))
}

const chartData = computed(() => {
  if (!props.meses.length || !props.serie) {
    return { tyPts: [], lyPts: [], yTicks: [] }
  }

  let maxVal = 0
  for (const m of props.meses) {
    const v = valorDe(m.key)
    maxVal = Math.max(maxVal, Number(v.ty || 0), Number(v.ly || 0))
  }

  const techo = maxVal > 0 ? maxVal * 1.12 : 100
  const plotH = svgHeight - padding.top - padding.bottom
  const baseY = svgHeight - padding.bottom

  const toY = (val) => baseY - (Math.max(0, Number(val || 0)) / techo) * plotH

  const tyPts = props.meses.map((m, idx) => ({
    x: obtenerX(idx),
    y: toY(valorDe(m.key).ty),
  }))

  const lyPts = props.meses.map((m, idx) => ({
    x: obtenerX(idx),
    y: toY(valorDe(m.key).ly),
  }))

  const yTicks = [0, 0.25, 0.5, 0.75, 1].map((frac) => ({
    y: baseY - frac * plotH,
    label: formatCompacto(techo * frac),
  }))

  return { tyPts, lyPts, yTicks }
})

const ultimoMesAbierto = computed(() => {
  if (!props.meses.length) return false
  return props.meses[props.meses.length - 1]?.es_cerrado === false
})

const pathTYCerrado = computed(() => {
  const pts = chartData.value.tyPts
  if (!pts.length) return ''
  const slice = ultimoMesAbierto.value && pts.length >= 2 ? pts.slice(0, -1) : pts
  return slice.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
})

const pathTYAbierto = computed(() => {
  const pts = chartData.value.tyPts
  if (!ultimoMesAbierto.value || pts.length < 2) return ''
  const a = pts[pts.length - 2]
  const b = pts[pts.length - 1]
  return `M ${a.x.toFixed(1)} ${a.y.toFixed(1)} L ${b.x.toFixed(1)} ${b.y.toFixed(1)}`
})

const pathLY = computed(() => {
  const pts = chartData.value.lyPts
  if (!pts.length) return ''
  return pts.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
})

const areaTY = computed(() => {
  const pts = chartData.value.tyPts
  if (pts.length < 2) return ''
  const baseY = svgHeight - padding.bottom
  const linea = pts.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
  return `${linea} L ${pts[pts.length - 1].x.toFixed(1)} ${baseY} L ${pts[0].x.toFixed(1)} ${baseY} Z`
})

const mesHover = computed(() => {
  if (props.hoverMesIdx === null) return null
  return props.meses[props.hoverMesIdx] || null
})

const valorHover = computed(() => {
  if (!mesHover.value) return { ty: 0, ly: 0, crec_pct: 0 }
  return valorDe(mesHover.value.key)
})

const tooltipStyle = computed(() => {
  if (props.hoverMesIdx === null || !props.meses.length) return {}
  const x = obtenerX(props.hoverMesIdx)
  const nearRight = x > svgWidth.value * 0.65
  if (nearRight) {
    return { right: `${Math.max(12, svgWidth.value - x + 14)}px` }
  }
  return { left: `${Math.max(padding.left, x + 14)}px` }
})

function onMouseMove(e) {
  if (!containerRef.value || !props.meses.length) return
  const rect = containerRef.value.getBoundingClientRect()
  const relX = e.clientX - rect.left

  let mejorIdx = 0
  let menorDist = Infinity
  props.meses.forEach((_, idx) => {
    const dist = Math.abs(obtenerX(idx) - relX)
    if (dist < menorDist) {
      menorDist = dist
      mejorIdx = idx
    }
  })
  emit('update:hoverMesIdx', mejorIdx)
}

function formatNum(val) {
  return Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function formatDecimal(val) {
  return Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
}

function formatDelta(val) {
  const n = Number(val || 0)
  const sign = n > 0 ? '+' : (n < 0 ? '-' : '')
  return `${sign}${props.unidad} ${formatNum(Math.abs(n))}`
}

function formatPct(val) {
  const n = Number(val || 0)
  return `${n > 0 ? '+' : ''}${n.toFixed(1)}%`
}

function colorTextoVariacion(val) {
  const n = Number(val || 0)
  if (n > 0) return 'text-emerald-600'
  if (n < 0) return 'text-rose-600'
  return 'text-[#6E6E73]'
}

function colorFillVariacion(val) {
  const n = Number(val || 0)
  if (n > 0) return 'fill-emerald-600'
  if (n < 0) return 'fill-rose-600'
  return 'fill-[#86868B]'
}

function formatCompacto(val) {
  const n = Number(val || 0)
  if (n >= 1_000_000) return `${(n / 1_000_000).toFixed(1)}M`
  if (n >= 1_000) return `${(n / 1_000).toFixed(0)}K`
  return n.toFixed(0)
}

function badgeCrecimiento(val) {
  const n = Number(val || 0)
  if (n > 0) return 'bg-emerald-50/80 border-emerald-200/80 text-emerald-700'
  if (n < 0) return 'bg-rose-50/80 border-rose-200/80 text-rose-700'
  return 'bg-black/[0.025] border-black/[0.05] text-[#6E6E73]'
}

function pillCrecimiento(val) {
  const n = Number(val || 0)
  if (n > 0) return 'bg-emerald-50 text-emerald-700'
  if (n < 0) return 'bg-rose-50 text-rose-700'
  return 'bg-black/[0.05] text-[#6E6E73]'
}
</script>
