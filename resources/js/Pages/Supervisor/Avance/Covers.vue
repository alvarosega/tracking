<template>
  <SupervisorLayout title="Avance > Acumulado Covers">
    <div class="space-y-2.5 font-sans">
      <!-- Barra Superior de Filtros Transversales -->
      <AvanceFiltrosBar @consultar="consultarCovers" />

      <!-- Resumen Ejecutivo Compacto -->
      <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
        <div class="apple-glass-card rounded-[12px] px-3 py-2 border border-black/[0.06]">
          <div class="text-[9px] font-bold uppercase tracking-wider text-[#86868B]">Códigos</div>
          <div class="text-[15px] font-bold font-mono tabular-nums text-[#1D1D1F] mt-0.5">
            {{ fmt(totales.codigos_total) }}
          </div>
        </div>
        <div class="apple-glass-card rounded-[12px] px-3 py-2 border border-black/[0.06]">
          <div class="text-[9px] font-bold uppercase tracking-wider text-[#86868B]">Clientes Únicos</div>
          <div class="text-[15px] font-bold font-mono tabular-nums text-[#0071E3] mt-0.5">
            {{ fmt(totales.clientes_total) }}
          </div>
        </div>
        <div class="apple-glass-card rounded-[12px] px-3 py-2 border border-black/[0.06]">
          <div class="text-[9px] font-bold uppercase tracking-wider text-[#86868B]">Unidades</div>
          <div class="text-[15px] font-bold font-mono tabular-nums text-[#1D1D1F] mt-0.5">
            {{ fmt(totales.unidades_total) }}
          </div>
        </div>
        <div class="apple-glass-card rounded-[12px] px-3 py-2 border border-black/[0.06]">
          <div class="text-[9px] font-bold uppercase tracking-wider text-[#86868B]">Venta Total</div>
          <div class="text-[15px] font-bold font-mono tabular-nums text-[#1D1D1F] mt-0.5">
            {{ fmtBs(totales.venta_total) }}
          </div>
        </div>
        <div class="col-span-2 sm:col-span-1 apple-glass-card rounded-[12px] px-3 py-2 border border-black/[0.06]">
          <div class="text-[9px] font-bold uppercase tracking-wider text-[#86868B]">Inversión Promo</div>
          <div class="text-[15px] font-bold font-mono tabular-nums text-amber-700 mt-0.5">
            {{ fmtBs(totales.descuento_total) }}
          </div>
        </div>
      </div>

      <!-- Barra de Control de la Matriz -->
      <div class="apple-glass-card rounded-[14px] p-2 sm:p-2.5 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
          <div class="relative w-52 sm:w-64">
            <input
              v-model="filtroTexto"
              type="text"
              placeholder="Buscar código o cluster..."
              class="w-full pl-7 pr-2.5 py-1 text-xs rounded-[8px] bg-black/[0.04] border-0 text-[#1D1D1F] placeholder-[#86868B] focus:ring-1 focus:ring-[#0071E3] focus:bg-white transition-all font-medium"
            />
            <svg class="w-3.5 h-3.5 text-[#86868B] absolute left-2 top-1.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
          </div>

          <button
            v-if="codigosFiltrados.length > 0"
            type="button"
            @click="toggleExpandirTodo"
            class="px-2.5 py-1 text-[11px] font-semibold rounded-[8px] text-[#0071E3] hover:bg-blue-50/70 transition-colors cursor-pointer whitespace-nowrap"
          >
            {{ todoExpandido ? 'Colapsar todo' : 'Expandir todo' }}
          </button>
        </div>

        <div class="flex items-center gap-1.5 ml-auto">
          <button
            type="button"
            @click="copiarTablaAlPortapapeles"
            :disabled="codigosFiltrados.length === 0"
            class="flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-semibold rounded-[8px] transition-all cursor-pointer shadow-xs border whitespace-nowrap"
            :class="copiadoExitoso
              ? 'bg-[#EBF9EF] text-[#248A3D] border-[#34C759]/40 font-bold'
              : 'border-[#E5E5EA] bg-white text-[#1D1D1F] hover:bg-[#F5F5F7] disabled:opacity-50'"
            title="Copiar tabla al portapapeles"
          >
            <svg v-if="!copiadoExitoso" class="w-3.5 h-3.5 text-[#6E6E73]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3" />
            </svg>
            <svg v-else class="w-3.5 h-3.5 text-[#248A3D]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
            </svg>
            <span>{{ copiadoExitoso ? 'Copiado' : 'Copiar' }}</span>
          </button>

          <button
            type="button"
            @click="exportarExcel"
            :disabled="codigosFiltrados.length === 0"
            class="flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-semibold rounded-[8px] transition-all cursor-pointer shadow-xs border border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100 disabled:opacity-50 whitespace-nowrap"
            title="Exportar a Excel (.xlsx)"
          >
            <svg class="w-3.5 h-3.5 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
            </svg>
            <span>Excel</span>
          </button>
        </div>
      </div>

      <!-- Skeleton Loader -->
      <div v-if="cargando" class="apple-glass-card rounded-[14px] p-5 animate-pulse space-y-2.5">
        <div class="h-6 bg-black/[0.05] rounded-md w-1/4"></div>
        <div class="h-9 bg-black/[0.04] rounded-md"></div>
        <div class="h-9 bg-black/[0.04] rounded-md"></div>
        <div class="h-9 bg-black/[0.04] rounded-md"></div>
      </div>

      <!-- Matriz Dinámica: Nivel 1 (Código escala_producto) -> Nivel 2 (Cluster fact_ventas.cluster_t) -->
      <div v-else class="apple-glass-card rounded-[14px] overflow-hidden shadow-xs border border-black/[0.06]">
        <div class="overflow-x-auto custom-scroll">
          <table class="w-full text-left border-collapse text-xs">
            <thead>
              <tr class="bg-[#F8F8FA] border-b border-black/[0.07] text-[10px] font-bold text-[#6E6E73] uppercase tracking-wider">
                <th class="py-2.5 px-3 whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('codigo')">
                  <div class="flex items-center gap-1">
                    <span>Código (escala_producto) / Cluster</span>
                    <span v-if="columnaOrden === 'codigo'" class="text-[#0071E3]">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </div>
                </th>
                <th class="py-2.5 px-3 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('clientes')">
                  <span>Clientes</span>
                  <span v-if="columnaOrden === 'clientes'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                </th>
                <th class="py-2.5 px-3 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('unidades')">
                  <span>Unidades</span>
                  <span v-if="columnaOrden === 'unidades'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                </th>
                <th class="py-2.5 px-3 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('venta_bs')">
                  <span>Venta (Bs)</span>
                  <span v-if="columnaOrden === 'venta_bs'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                </th>
                <th class="py-2.5 px-3 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('descuento_bs')">
                  <span>Inversión Promo (Bs)</span>
                  <span v-if="columnaOrden === 'descuento_bs'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                </th>
                <th class="py-2.5 px-3 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F] w-36" @click="ordenarPor('share_pct')">
                  <span>% Part.</span>
                  <span v-if="columnaOrden === 'share_pct'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                </th>
              </tr>
            </thead>

            <tbody class="divide-y divide-black/[0.045] bg-white">
              <tr v-if="codigosFiltrados.length === 0">
                <td colspan="6" class="py-10 px-4 text-center text-xs text-[#86868B]">
                  No se encontraron códigos de escala_producto en el rango y filtros seleccionados.
                </td>
              </tr>

              <template v-for="cod in codigosFiltrados" :key="cod.codigo">
                <!-- Nivel 1: Código escala_producto -->
                <tr
                  @click="toggleExpandir(cod.codigo)"
                  class="transition-colors cursor-pointer group"
                  :class="estaExpandido(cod.codigo) ? 'bg-blue-50/35' : 'hover:bg-black/[0.02]'"
                >
                  <td class="py-2 px-3 whitespace-nowrap">
                    <div class="flex items-center gap-2">
                      <span
                        class="w-4 h-4 rounded hover:bg-black/[0.06] inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 shrink-0"
                        :class="estaExpandido(cod.codigo) ? 'rotate-90 text-[#0071E3]' : ''"
                      >
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </span>
                      <span class="font-mono font-bold text-[11.5px] text-[#1D1D1F]">
                        {{ cod.codigo }}
                      </span>
                      <span class="text-[9.5px] font-mono font-semibold text-[#6E6E73] bg-black/[0.045] px-1.5 py-0.5 rounded">
                        {{ cod.clusters_count }} {{ cod.clusters_count === 1 ? 'cluster' : 'clusters' }}
                      </span>
                    </div>
                  </td>
                  <td class="py-2 px-3 text-right font-mono tabular-nums font-bold text-[#0071E3]">
                    {{ fmt(cod.clientes) }}
                  </td>
                  <td class="py-2 px-3 text-right font-mono tabular-nums font-semibold text-[#1D1D1F]">
                    {{ fmt(cod.unidades) }}
                  </td>
                  <td class="py-2 px-3 text-right font-mono tabular-nums font-bold text-[#1D1D1F]">
                    {{ fmtBs(cod.venta_bs) }}
                  </td>
                  <td class="py-2 px-3 text-right font-mono tabular-nums font-semibold text-amber-700">
                    {{ fmtBs(cod.descuento_bs) }}
                  </td>
                  <td class="py-2 px-3 text-right font-mono tabular-nums">
                    <div class="flex items-center justify-end gap-2">
                      <div class="w-14 h-1.5 rounded-full bg-black/[0.06] overflow-hidden hidden sm:block">
                        <div
                          class="h-full rounded-full bg-[#0071E3]"
                          :style="{ width: `${Math.min(100, Number(cod.share_pct || 0))}%` }"
                        ></div>
                      </div>
                      <span class="font-bold text-[#1D1D1F] w-11 text-right">{{ fmtPct(cod.share_pct) }}</span>
                    </div>
                  </td>
                </tr>

                <!-- Nivel 2: Clusters (fact_ventas.cluster_t) donde se facturó el código -->
                <template v-if="estaExpandido(cod.codigo)">
                  <tr
                    v-for="cl in cod.clusters"
                    :key="`${cod.codigo}::${cl.cluster}`"
                    class="bg-[#FAFAFC] hover:bg-blue-50/20 transition-colors"
                  >
                    <td class="py-1.5 pl-9 pr-3 whitespace-nowrap">
                      <div class="flex items-center gap-2 pl-2 border-l-2 border-[#0071E3]/30">
                        <span class="text-[11px] font-semibold text-[#3A3A3C]">
                          {{ cl.cluster }}
                        </span>
                      </div>
                    </td>
                    <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[11px] text-[#0071E3] font-medium">
                      {{ fmt(cl.clientes) }}
                    </td>
                    <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[11px] text-[#3A3A3C]">
                      {{ fmt(cl.unidades) }}
                    </td>
                    <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[11px] font-medium text-[#1D1D1F]">
                      {{ fmtBs(cl.venta_bs) }}
                    </td>
                    <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[11px] text-amber-700/90">
                      {{ fmtBs(cl.descuento_bs) }}
                    </td>
                    <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10.5px] text-[#6E6E73]">
                      <div class="flex items-center justify-end gap-2">
                        <div class="w-14 h-1 rounded-full bg-black/[0.06] overflow-hidden hidden sm:block">
                          <div
                            class="h-full rounded-full bg-[#0071E3]/55"
                            :style="{ width: `${Math.min(100, Number(cl.share_pct || 0))}%` }"
                          ></div>
                        </div>
                        <span class="w-11 text-right">{{ fmtPct(cl.share_pct) }}</span>
                      </div>
                    </td>
                  </tr>
                </template>
              </template>
            </tbody>

            <tfoot v-if="codigosFiltrados.length > 0">
              <tr class="bg-[#F5F5F7] border-t border-black/[0.08] font-bold text-[#1D1D1F]">
                <td class="py-2.5 px-3 uppercase text-[10.5px] tracking-wider">
                  Total Consolidado ({{ codigosFiltrados.length }} códigos)
                </td>
                <td class="py-2.5 px-3 text-right font-mono tabular-nums text-[#0071E3]">
                  {{ fmt(totales.clientes_total) }}
                </td>
                <td class="py-2.5 px-3 text-right font-mono tabular-nums">
                  {{ fmt(totales.unidades_total) }}
                </td>
                <td class="py-2.5 px-3 text-right font-mono tabular-nums">
                  {{ fmtBs(totales.venta_total) }}
                </td>
                <td class="py-2.5 px-3 text-right font-mono tabular-nums text-amber-800">
                  {{ fmtBs(totales.descuento_total) }}
                </td>
                <td class="py-2.5 px-3 text-right font-mono tabular-nums">
                  100.0%
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import axios from 'axios'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import AvanceFiltrosBar from '@/Pages/Supervisor/Avance/AvanceFiltrosBar.vue'
import { useAvanceStore } from '@/Stores/avanceStore'
import { descargarExcelXlsx } from '@/Utils/exportExcel'

const props = defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  meses: { type: Array, default: () => [] },
  fecha_inicio_default: { type: String, default: '' },
  fecha_corte_default: { type: String, default: '' },
  mes_default: { type: String, default: '' },
  dias_calendario: { type: Object, default: () => ({}) },
})

const store = useAvanceStore()

const cargando = ref(false)
const codigos = ref([])
const totales = ref({})
const rangoInfo = ref({})

const filtroTexto = ref('')
const columnaOrden = ref('venta_bs')
const ordenAsc = ref(false)
const copiadoExitoso = ref(false)

const codigosExpandidos = reactive(new Set())

const fmt = (v) => (Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
const fmtBs = (v) => `Bs ${(Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
const fmtPct = (v) => `${(Number(v) || 0).toFixed(1)}%`

function estaExpandido(codigo) {
  return codigosExpandidos.has(codigo)
}

function toggleExpandir(codigo) {
  if (codigosExpandidos.has(codigo)) {
    codigosExpandidos.delete(codigo)
  } else {
    codigosExpandidos.add(codigo)
  }
}

const todoExpandido = computed(() => {
  if (codigosFiltrados.value.length === 0) return false
  return codigosFiltrados.value.every(c => codigosExpandidos.has(c.codigo))
})

function toggleExpandirTodo() {
  if (todoExpandido.value) {
    codigosExpandidos.clear()
  } else {
    codigosFiltrados.value.forEach(c => codigosExpandidos.add(c.codigo))
  }
}

function ordenarPor(col) {
  if (columnaOrden.value === col) {
    ordenAsc.value = !ordenAsc.value
  } else {
    columnaOrden.value = col
    ordenAsc.value = col === 'codigo'
  }
}

const codigosFiltrados = computed(() => {
  let list = codigos.value || []
  const q = filtroTexto.value.trim().toLowerCase()

  if (q) {
    list = list
      .map(c => {
        const matchCodigo = String(c.codigo || '').toLowerCase().includes(q)
        const clustersMatch = (c.clusters || []).filter(cl =>
          String(cl.cluster || '').toLowerCase().includes(q)
        )
        if (matchCodigo) return c
        if (clustersMatch.length > 0) {
          return { ...c, clusters: clustersMatch }
        }
        return null
      })
      .filter(Boolean)
  }

  const col = columnaOrden.value
  const asc = ordenAsc.value ? 1 : -1

  return [...list].sort((a, b) => {
    const va = a[col]
    const vb = b[col]
    if (typeof va === 'string') {
      return asc * va.localeCompare(vb)
    }
    return asc * ((Number(va) || 0) - (Number(vb) || 0))
  })
})

async function consultarCovers() {
  cargando.value = true
  codigosExpandidos.clear()

  try {
    const payload = {
      fecha_inicio: store.fechaInicio,
      fecha_corte: store.fechaCorte,
      canales: store.canalesSeleccionados,
      rutas: store.rutasSeleccionadas,
    }

    const res = await axios.post(route('supervisor.avance.covers.data'), payload)
    codigos.value = res.data.codigos || []
    totales.value = res.data.totales || {}
    rangoInfo.value = res.data.rango || {}
  } catch (e) {
    console.error('Error al consultar acumulado de covers:', e)
  } finally {
    cargando.value = false
  }
}

async function copiarTablaAlPortapapeles() {
  if (codigosFiltrados.value.length === 0) return

  const headers = ['Código', 'Cluster', 'Clientes', 'Unidades', 'Venta (Bs)', 'Inversión Promo (Bs)', '% Participación']
  const lineas = [headers.join('\t')]

  codigosFiltrados.value.forEach(c => {
    lineas.push([
      c.codigo,
      'TOTAL CÓDIGO',
      c.clientes,
      c.unidades,
      c.venta_bs,
      c.descuento_bs,
      `${c.share_pct}%`,
    ].join('\t'))

    ;(c.clusters || []).forEach(cl => {
      lineas.push([
        c.codigo,
        cl.cluster,
        cl.clientes,
        cl.unidades,
        cl.venta_bs,
        cl.descuento_bs,
        `${cl.share_pct}%`,
      ].join('\t'))
    })
  })

  lineas.push([
    'CONSOLIDADO',
    'TODOS',
    totales.value.clientes_total || 0,
    totales.value.unidades_total || 0,
    totales.value.venta_total || 0,
    totales.value.descuento_total || 0,
    '100.0%',
  ].join('\t'))

  try {
    await navigator.clipboard.writeText(lineas.join('\n'))
    copiadoExitoso.value = true
    setTimeout(() => { copiadoExitoso.value = false }, 2200)
  } catch (err) {
    console.error('Error al copiar al portapapeles:', err)
  }
}

function exportarExcel() {
  if (codigosFiltrados.value.length === 0) return

  const rows = [
    ['Código (escala_producto)', 'Cluster (cluster_t)', 'Clientes', 'Unidades', 'Venta (Bs)', 'Inversión Promo (Bs)', '% Participación'],
  ]

  codigosFiltrados.value.forEach(c => {
    rows.push([
      c.codigo,
      'TOTAL CÓDIGO',
      c.clientes,
      c.unidades,
      c.venta_bs,
      c.descuento_bs,
      c.share_pct / 100,
    ])
    ;(c.clusters || []).forEach(cl => {
      rows.push([
        c.codigo,
        cl.cluster,
        cl.clientes,
        cl.unidades,
        cl.venta_bs,
        cl.descuento_bs,
        cl.share_pct / 100,
      ])
    })
  })

  rows.push([
    'CONSOLIDADO',
    'TODOS',
    totales.value.clientes_total || 0,
    totales.value.unidades_total || 0,
    totales.value.venta_total || 0,
    totales.value.descuento_total || 0,
    1,
  ])

  const mesStr = store.fechaInicio ? store.fechaInicio.substring(0, 7) : 'MTD'
  descargarExcelXlsx(rows, `Acumulado_Covers_${mesStr}`, 'Covers por Código')
}

onMounted(() => {
  store.init(props)
  consultarCovers()
})
</script>
