<template>
  <SupervisorLayout title="Avance > Acumulado Covers">
    <div class="space-y-2.5 font-sans">
      <!-- Barra Superior de Filtros Transversales -->
      <AvanceFiltrosBar @consultar="consultarCovers" />

      <!-- Barra de Control de la Matriz -->
      <div class="apple-glass-card rounded-[14px] p-2 sm:p-2.5 flex flex-wrap items-center justify-between gap-2">
        <div class="relative w-56 sm:w-72">
          <input
            v-model="filtroTexto"
            type="text"
            placeholder="Buscar código, cluster o ruta..."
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

      <!-- Error -->
      <div
        v-if="errorMsg"
        class="p-3.5 rounded-[12px] bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold text-center"
      >
        {{ errorMsg }}
      </div>

      <!-- Skeleton Loader -->
      <div v-else-if="cargando" class="apple-glass-card rounded-[14px] p-5 animate-pulse space-y-2.5">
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
                    <span>Código / Cluster / Ruta</span>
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
                  <template v-for="cl in cod.clusters" :key="`${cod.codigo}::${cl.cluster}`">
                    <tr
                      @click="toggleExpandirCluster(cod.codigo, cl.cluster)"
                      class="bg-[#FAFAFC] hover:bg-blue-50/25 transition-colors cursor-pointer"
                      :class="estaClusterExpandido(cod.codigo, cl.cluster) ? '!bg-blue-50/20' : ''"
                    >
                      <td class="py-1.5 pl-8 pr-3 whitespace-nowrap">
                        <div class="flex items-center gap-1.5 pl-2 border-l-2 border-[#0071E3]/30">
                          <span
                            class="w-4 h-4 rounded hover:bg-black/[0.06] inline-flex items-center justify-center text-[#86868B] transition-transform duration-150 shrink-0"
                            :class="estaClusterExpandido(cod.codigo, cl.cluster) ? 'rotate-90 text-[#0071E3]' : ''"
                          >
                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                            </svg>
                          </span>
                          <span class="text-[11px] font-semibold text-[#3A3A3C]">
                            {{ cl.cluster }}
                          </span>
                          <span class="text-[9px] font-mono text-[#86868B] bg-black/[0.04] px-1.5 py-0.2 rounded">
                            {{ cl.rutas_count || (cl.rutas ? cl.rutas.length : 0) }} {{ (cl.rutas_count || (cl.rutas ? cl.rutas.length : 0)) === 1 ? 'ruta' : 'rutas' }}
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

                    <!-- Nivel 3: Rutas (fact_ventas.ruta) dentro del Cluster -->
                    <template v-if="estaClusterExpandido(cod.codigo, cl.cluster)">
                      <tr
                        v-for="rt in cl.rutas || []"
                        :key="`${cod.codigo}::${cl.cluster}::${rt.ruta}`"
                        class="bg-white hover:bg-blue-50/15 transition-colors"
                      >
                        <td class="py-1.5 pl-14 pr-3 whitespace-nowrap">
                          <div class="flex items-center gap-1.5 pl-2 border-l border-dashed border-black/[0.14]">
                            <span class="font-mono text-[10.5px] font-medium text-[#6E6E73]">
                              {{ rt.ruta }}
                            </span>
                          </div>
                        </td>
                        <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10.5px] text-[#0071E3]/85">
                          {{ fmt(rt.clientes) }}
                        </td>
                        <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10.5px] text-[#6E6E73]">
                          {{ fmt(rt.unidades) }}
                        </td>
                        <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10.5px] text-[#3A3A3C]">
                          {{ fmtBs(rt.venta_bs) }}
                        </td>
                        <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10.5px] text-amber-700/80">
                          {{ fmtBs(rt.descuento_bs) }}
                        </td>
                        <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10px] text-[#86868B]">
                          <div class="flex items-center justify-end gap-2">
                            <div class="w-14 h-1 rounded-full bg-black/[0.05] overflow-hidden hidden sm:block">
                              <div
                                class="h-full rounded-full bg-[#0071E3]/35"
                                :style="{ width: `${Math.min(100, Number(rt.share_pct || 0))}%` }"
                              ></div>
                            </div>
                            <span class="w-11 text-right">{{ fmtPct(rt.share_pct) }}</span>
                          </div>
                        </td>
                      </tr>
                    </template>
                  </template>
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
const errorMsg = ref('')
const codigos = ref([])
const totales = ref({})

const filtroTexto = ref('')
const columnaOrden = ref('venta_bs')
const ordenAsc = ref(false)

const codigosExpandidos = reactive(new Set())
const clustersExpandidos = reactive(new Set())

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

function claveCluster(codigo, cluster) {
  return `${codigo}::${cluster}`
}

function estaClusterExpandido(codigo, cluster) {
  return clustersExpandidos.has(claveCluster(codigo, cluster))
}

function toggleExpandirCluster(codigo, cluster) {
  const key = claveCluster(codigo, cluster)
  if (clustersExpandidos.has(key)) {
    clustersExpandidos.delete(key)
  } else {
    clustersExpandidos.add(key)
  }
}

const todoExpandido = computed(() => {
  if (codigosFiltrados.value.length === 0) return false
  return codigosFiltrados.value.every(c => codigosExpandidos.has(c.codigo))
})

function toggleExpandirTodo() {
  if (todoExpandido.value) {
    codigosExpandidos.clear()
    clustersExpandidos.clear()
  } else {
    codigosFiltrados.value.forEach(c => {
      codigosExpandidos.add(c.codigo)
      ;(c.clusters || []).forEach(cl => {
        clustersExpandidos.add(claveCluster(c.codigo, cl.cluster))
      })
    })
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
        if (matchCodigo) return c

        const clustersMatch = (c.clusters || [])
          .map(cl => {
            const matchCluster = String(cl.cluster || '').toLowerCase().includes(q)
            if (matchCluster) return cl
            const rutasMatch = (cl.rutas || []).filter(rt =>
              String(rt.ruta || '').toLowerCase().includes(q)
            )
            if (rutasMatch.length > 0) {
              return { ...cl, rutas: rutasMatch }
            }
            return null
          })
          .filter(Boolean)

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
  errorMsg.value = ''
  codigosExpandidos.clear()
  clustersExpandidos.clear()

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
  } catch (e) {
    console.error('Error al consultar acumulado de covers:', e)
    errorMsg.value = e?.response?.data?.message || e?.message || 'Error al consultar acumulado de covers'
    codigos.value = []
    totales.value = {}
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  store.init(props)
  consultarCovers()
})
</script>
