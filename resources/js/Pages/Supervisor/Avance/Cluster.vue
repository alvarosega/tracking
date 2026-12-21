<template>
  <SupervisorLayout title="Avance > Sell Out">
    <div class="space-y-3 font-sans">
      <!-- ── BARRA DE FILTROS (Inicio, Corte, Cluster, Jerarquía 1, 2 y 3) ── -->
      <section
        ref="filtrosBarRef"
        class="relative apple-glass-card rounded-[14px] p-2.5 sm:p-3 border border-black/[0.06] shadow-xs"
        :class="dropdownAbierto ? 'z-[100]' : 'z-30'"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
            <!-- Inicio -->
            <div class="flex items-center gap-1.5 apple-control-pill rounded-[9px] px-2.5 py-1.5 text-[11px]">
              <label for="cluster-fecha-inicio" class="text-[9.5px] font-bold text-[#86868B] uppercase tracking-wider">Inicio</label>
              <input
                id="cluster-fecha-inicio"
                v-model="fechaInicio"
                type="date"
                :min="catalogo.min_fecha"
                :max="fechaCorte || catalogo.max_fecha"
                @keyup.enter="ejecutarConsulta"
                class="bg-transparent font-bold text-[#1D1D1F] focus:outline-none cursor-pointer font-mono text-[11px]"
              />
            </div>

            <!-- Corte -->
            <div class="flex items-center gap-1.5 apple-control-pill rounded-[9px] px-2.5 py-1.5 text-[11px]">
              <label for="cluster-fecha-corte" class="text-[9.5px] font-bold text-[#86868B] uppercase tracking-wider">Corte</label>
              <input
                id="cluster-fecha-corte"
                v-model="fechaCorte"
                type="date"
                :min="fechaInicio || catalogo.min_fecha"
                :max="catalogo.max_fecha"
                @keyup.enter="ejecutarConsulta"
                class="bg-transparent font-bold text-[#1D1D1F] focus:outline-none cursor-pointer font-mono text-[11px]"
              />
            </div>

            <!-- Presets rápidos de periodo -->
            <div class="inline-flex items-center bg-black/[0.04] p-0.5 rounded-[9px] border border-black/[0.06] text-[10px] font-bold">
              <button
                v-for="p in PRESETS_PERIODO"
                :key="p.id"
                type="button"
                @click="aplicarPresetPeriodo(p.id)"
                class="px-2 py-1 rounded-[7px] transition-all cursor-pointer"
                :class="presetActivo === p.id ? 'bg-white text-[#0071E3] shadow-2xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                :title="p.title"
              >
                {{ p.label }}
              </button>
            </div>

            <!-- Dropdowns Multi-Selección: Cluster, Jerarquía 1, 2 y 3 -->
            <div
              v-for="cfg in filtrosConfig"
              :key="cfg.id"
              class="relative inline-block text-left"
              :class="dropdownAbierto === cfg.id ? 'z-[101]' : 'z-10'"
            >
              <button
                type="button"
                @click="toggleDropdown(cfg.id)"
                class="flex items-center gap-1.5 apple-control-pill rounded-[9px] px-2.5 py-1.5 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer transition-colors"
                :class="cfg.seleccionados.length > 0 ? 'border-[#0071E3]/40' : ''"
              >
                <span class="text-[9.5px] font-bold text-[#86868B] uppercase tracking-wider">{{ cfg.label }}</span>
                <span
                  class="max-w-[110px] truncate text-[11px] font-bold"
                  :class="cfg.seleccionados.length > 0 ? 'text-[#0071E3]' : 'text-[#1D1D1F]'"
                >
                  {{ etiquetaFiltro(cfg.seleccionados) }}
                </span>
                <svg
                  class="w-3 h-3 text-[#86868B] transition-transform duration-150 shrink-0"
                  :class="dropdownAbierto === cfg.id ? 'rotate-180 text-[#0071E3]' : ''"
                  fill="none"
                  stroke="currentColor"
                  viewBox="0 0 24 24"
                >
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                </svg>
              </button>

              <!-- Popover -->
              <div
                v-if="dropdownAbierto === cfg.id"
                class="absolute top-full left-0 mt-1.5 w-60 bg-white/95 backdrop-blur-xl rounded-[12px] border border-black/[0.08] shadow-xl z-[102] p-2 space-y-1.5"
              >
                <div class="flex items-center justify-between px-1.5 pb-1 border-b border-black/[0.06] text-[10px]">
                  <span class="font-bold text-[#86868B] uppercase">{{ cfg.label }} ({{ cfg.opciones.length }})</span>
                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      @click="seleccionarTodosFiltro(cfg.id)"
                      class="text-[#0071E3] font-semibold hover:underline cursor-pointer"
                    >
                      Todos
                    </button>
                    <button
                      type="button"
                      @click="limpiarFiltro(cfg.id)"
                      class="text-[#86868B] font-semibold hover:underline cursor-pointer"
                    >
                      Limpiar
                    </button>
                  </div>
                </div>

                <div v-if="cfg.opciones.length > 6" class="px-0.5">
                  <input
                    v-model="busquedaDropdown[cfg.id]"
                    type="text"
                    :placeholder="`Buscar ${cfg.label.toLowerCase()}...`"
                    class="w-full text-[11px] bg-slate-50 border border-black/[0.08] rounded-[7px] px-2.5 py-1 focus:outline-none focus:border-[#0071E3] text-[#1D1D1F] placeholder-[#86868B]"
                  />
                </div>

                <div class="max-h-52 overflow-y-auto custom-scroll space-y-0.5">
                  <label
                    v-for="op in opcionesFiltradas(cfg)"
                    :key="op"
                    class="flex items-center gap-2 px-2 py-1 rounded-[7px] hover:bg-slate-100/80 cursor-pointer text-[11px] transition-colors"
                  >
                    <input
                      type="checkbox"
                      :checked="cfg.seleccionados.includes(op)"
                      @change="toggleValorFiltro(cfg.id, op)"
                      class="rounded border-slate-300 text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
                    />
                    <span class="font-medium text-[#1D1D1F] truncate flex-1" :title="op">{{ op }}</span>
                  </label>
                  <div v-if="opcionesFiltradas(cfg).length === 0" class="py-4 text-center text-[11px] text-[#86868B]">
                    Sin opciones disponibles
                  </div>
                </div>

                <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[10px] px-1">
                  <span class="text-[#86868B]">
                    {{ cfg.seleccionados.length === 0 ? 'Todos' : `${cfg.seleccionados.length} seleccionado(s)` }}
                  </span>
                  <button
                    type="button"
                    @click="aplicarYCerrarDropdown"
                    class="font-bold text-[#0071E3] hover:underline cursor-pointer"
                  >
                    Aplicar
                  </button>
                </div>
              </div>
            </div>
          </div>

          <!-- Acciones Derecha -->
          <div class="flex items-center gap-2 ml-auto">
            <button
              v-if="hayFiltrosActivos"
              type="button"
              @click="limpiarTodosFiltros"
              class="px-2.5 py-1.5 rounded-[9px] text-[11px] font-semibold text-[#6E6E73] hover:text-[#1D1D1F] hover:bg-black/[0.04] transition-colors cursor-pointer"
            >
              Limpiar filtros
            </button>

            <button
              type="button"
              @click="ejecutarConsulta"
              :disabled="cargando"
              class="flex items-center gap-1.5 px-3.5 py-1.5 rounded-[10px] text-[11px] font-semibold text-white bg-[#0071E3] hover:bg-[#0077ED] active:scale-[0.98] transition-all shadow-[0_2px_8px_rgba(0,113,227,0.3)] cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
            >
              <svg
                v-if="cargando"
                class="w-3.5 h-3.5 animate-spin text-white shrink-0"
                fill="none"
                viewBox="0 0 24 24"
              >
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
              </svg>
              <svg
                v-else
                class="w-3.5 h-3.5 text-white shrink-0"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
              <span>{{ cargando ? 'Consultando...' : 'Consultar' }}</span>
            </button>
          </div>
        </div>
      </section>

      <!-- ── SKELETON DE CARGA ── -->
      <div v-if="cargando" class="space-y-3">
        <div class="apple-glass-card rounded-[16px] p-5 border border-black/[0.06] space-y-4">
          <div class="flex items-center justify-between">
            <div class="h-4 w-44 rounded bg-black/[0.07] animate-pulse"></div>
            <div class="flex gap-2">
              <div class="h-10 w-28 rounded-[10px] bg-black/[0.05] animate-pulse"></div>
              <div class="h-10 w-28 rounded-[10px] bg-black/[0.05] animate-pulse"></div>
              <div class="h-10 w-24 rounded-[10px] bg-black/[0.05] animate-pulse"></div>
            </div>
          </div>
          <div class="h-[220px] w-full rounded-[12px] bg-black/[0.04] animate-pulse"></div>
        </div>
        <div class="apple-glass-card rounded-[16px] p-4 border border-black/[0.06] space-y-2.5">
          <div class="h-4 w-40 rounded bg-black/[0.07] animate-pulse"></div>
          <div v-for="i in 6" :key="i" class="h-8 w-full rounded bg-black/[0.04] animate-pulse"></div>
        </div>
      </div>

      <!-- ── MENSAJE DE ERROR ── -->
      <div
        v-else-if="errorMensaje"
        class="bg-red-50/85 backdrop-blur-xl border border-red-200 text-red-700 p-4 rounded-[14px] text-xs flex items-center justify-between gap-3"
      >
        <div class="flex items-center gap-2">
          <svg class="w-4 h-4 text-red-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
          </svg>
          <span>{{ errorMensaje }}</span>
        </div>
        <button
          type="button"
          @click="ejecutarConsulta"
          class="px-3 py-1 bg-red-600 text-white font-semibold rounded-[7px] text-[10.5px] hover:bg-red-700 cursor-pointer shrink-0"
        >
          Reintentar
        </button>
      </div>

      <!-- ── CONTENIDO PRINCIPAL: GRÁFICO + FOCOS DE DECISIÓN + MATRIZ ── -->
      <template v-else-if="meses.length > 0 && sellOut">
        <SellOutTrendChart
          :meses="meses"
          :serie="serieActivaGrafico"
          :seleccion="seleccionGrafico"
          :unidad="unidad"
          v-model:hoverMesIdx="hoverMesIdx"
          @seleccionar="seleccionGrafico = $event"
        />

        <!-- ── FOCOS DE DECISIÓN: TOP 5 CAÍDAS VS TOP 5 CRECIMIENTOS (Δ Bs) ── -->
        <section
          v-if="topCaidasRutas.length > 0 || topCrecimientosRutas.length > 0"
          class="apple-glass-card rounded-[14px] border border-black/[0.06] shadow-xs overflow-hidden"
        >
          <div class="px-4 py-2 bg-white/65 border-b border-black/[0.05] flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 text-[11px]">
              <span class="w-1.5 h-1.5 rounded-full bg-[#1D1D1F]"></span>
              <span class="font-bold uppercase tracking-wider text-[#1D1D1F]">Focos de Decisión</span>
              <span class="text-[10px] text-[#86868B] font-mono">
                {{ seleccionGrafico?.cluster ? `Rutas en ${seleccionGrafico.cluster}` : 'Todas las rutas' }} · impacto en Δ {{ unidad }}
              </span>
            </div>
            <button
              type="button"
              @click="focosAbiertos = !focosAbiertos"
              class="text-[10.5px] font-semibold text-[#0071E3] hover:underline cursor-pointer"
            >
              {{ focosAbiertos ? 'Ocultar' : 'Mostrar' }}
            </button>
          </div>

          <div v-if="focosAbiertos" class="grid grid-cols-1 lg:grid-cols-2 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] bg-white/80">
            <!-- Top 5 Caídas -->
            <div class="p-3 space-y-1.5">
              <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-rose-700 px-1">
                <span>Top 5 Caídas (Prioridad)</span>
                <span class="font-mono text-[9.5px] text-rose-600/80">Δ {{ unidad }} / %</span>
              </div>
              <div v-if="topCaidasRutas.length === 0" class="py-3 text-center text-[11px] text-[#86868B]">
                Sin rutas en caída en el periodo seleccionado.
              </div>
              <div v-else class="space-y-1">
                <button
                  v-for="(item, idx) in topCaidasRutas"
                  :key="`caida-${item.cluster}-${item.ruta}`"
                  type="button"
                  @click="seleccionGrafico = { cluster: item.cluster, ruta: item.ruta }"
                  class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-[8px] text-left transition-colors cursor-pointer"
                  :class="seleccionGrafico?.cluster === item.cluster && seleccionGrafico?.ruta === item.ruta
                    ? 'bg-rose-50 ring-1 ring-rose-300'
                    : 'hover:bg-rose-50/50'"
                >
                  <div class="flex items-center gap-2 min-w-0">
                    <span class="w-4 text-[10px] font-mono font-bold text-rose-400 shrink-0">{{ idx + 1 }}</span>
                    <span class="text-[11px] font-bold text-[#1D1D1F] truncate">{{ item.ruta }}</span>
                    <span class="text-[9.5px] font-mono text-[#86868B] bg-black/[0.04] px-1.5 py-0.2 rounded shrink-0">{{ item.cluster }}</span>
                  </div>
                  <div class="flex items-center gap-2 font-mono tabular-nums text-[11px] shrink-0">
                    <span class="font-bold text-rose-600">-{{ unidad }} {{ formatNum(Math.abs(item.dif_total)) }}</span>
                    <span class="min-w-[44px] text-right text-[10px] font-bold px-1 py-0.2 rounded bg-rose-50 text-rose-700">
                      {{ formatPct(item.crec_total_pct) }}
                    </span>
                  </div>
                </button>
              </div>
            </div>

            <!-- Top 5 Crecimientos -->
            <div class="p-3 space-y-1.5">
              <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-emerald-700 px-1">
                <span>Top 5 Crecimientos</span>
                <span class="font-mono text-[9.5px] text-emerald-600/80">Δ {{ unidad }} / %</span>
              </div>
              <div v-if="topCrecimientosRutas.length === 0" class="py-3 text-center text-[11px] text-[#86868B]">
                Sin rutas en crecimiento en el periodo seleccionado.
              </div>
              <div v-else class="space-y-1">
                <button
                  v-for="(item, idx) in topCrecimientosRutas"
                  :key="`crec-${item.cluster}-${item.ruta}`"
                  type="button"
                  @click="seleccionGrafico = { cluster: item.cluster, ruta: item.ruta }"
                  class="w-full flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-[8px] text-left transition-colors cursor-pointer"
                  :class="seleccionGrafico?.cluster === item.cluster && seleccionGrafico?.ruta === item.ruta
                    ? 'bg-emerald-50 ring-1 ring-emerald-300'
                    : 'hover:bg-emerald-50/50'"
                >
                  <div class="flex items-center gap-2 min-w-0">
                    <span class="w-4 text-[10px] font-mono font-bold text-emerald-500 shrink-0">{{ idx + 1 }}</span>
                    <span class="text-[11px] font-bold text-[#1D1D1F] truncate">{{ item.ruta }}</span>
                    <span class="text-[9.5px] font-mono text-[#86868B] bg-black/[0.04] px-1.5 py-0.2 rounded shrink-0">{{ item.cluster }}</span>
                  </div>
                  <div class="flex items-center gap-2 font-mono tabular-nums text-[11px] shrink-0">
                    <span class="font-bold text-emerald-600">+{{ unidad }} {{ formatNum(item.dif_total) }}</span>
                    <span class="min-w-[44px] text-right text-[10px] font-bold px-1 py-0.2 rounded bg-emerald-50 text-emerald-700">
                      {{ formatPct(item.crec_total_pct) }}
                    </span>
                  </div>
                </button>
              </div>
            </div>
          </div>
        </section>

        <SellOutMatrixTable
          :meses="meses"
          :sell-out="sellOut"
          :clusters="clusters"
          :clientes-por-ruta="clientesPorRuta"
          :cargando-clientes-ruta="cargandoClientesRuta"
          :unidad="unidad"
          :fecha-inicio="fechaInicioAplicada"
          :fecha-corte="fechaCorteAplicada"
          :seleccion="seleccionGrafico"
          v-model:hoverMesIdx="hoverMesIdx"
          @seleccionar="seleccionGrafico = $event"
          @cargar-clientes="cargarClientesRuta"
        />
      </template>

      <!-- ── SIN DATOS ── -->
      <div
        v-else
        class="apple-glass-card rounded-[16px] p-10 text-center border border-black/[0.06] text-xs text-[#86868B]"
      >
        No se encontraron datos de Sell Out para los filtros seleccionados.
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from 'vue'
import axios from 'axios'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import SellOutTrendChart from '@/Components/Supervisor/Avance/SellOutTrendChart.vue'
import SellOutMatrixTable from '@/Components/Supervisor/Avance/SellOutMatrixTable.vue'

const props = defineProps({
  catalogo: {
    type: Object,
    default: () => ({
      min_fecha: '',
      max_fecha: '',
      fecha_inicio_default: '',
      fecha_corte_default: '',
      clusters: [],
      jerarquias: [],
    }),
  },
})

const fechaInicio = ref(props.catalogo.fecha_inicio_default || '')
const fechaCorte = ref(props.catalogo.fecha_corte_default || '')
const fechaInicioAplicada = ref(fechaInicio.value)
const fechaCorteAplicada = ref(fechaCorte.value)

// Filtros multi-selección
const clustersSeleccionados = ref([])
const j1Seleccionadas = ref([])
const j2Seleccionadas = ref([])
const j3Seleccionadas = ref([])

// Snapshot de jerarquías aplicadas en la última consulta (para carga bajo demanda de clientes)
const j1Aplicadas = ref([])
const j2Aplicadas = ref([])
const j3Aplicadas = ref([])

const filtrosBarRef = ref(null)
const dropdownAbierto = ref(null)
const busquedaDropdown = reactive({
  clusters: '',
  j1: '',
  j2: '',
  j3: '',
})

// Opciones en cascada desde props.catalogo
const opcionesClusters = computed(() => Array.isArray(props.catalogo.clusters) ? props.catalogo.clusters : [])

const tuplasJerarquia = computed(() => Array.isArray(props.catalogo.jerarquias) ? props.catalogo.jerarquias : [])

const opcionesJ1 = computed(() => {
  const set = new Set()
  for (const t of tuplasJerarquia.value) {
    if (t.j1) set.add(t.j1)
  }
  return Array.from(set).sort((a, b) => a.localeCompare(b, 'es'))
})

const opcionesJ2 = computed(() => {
  const j1Sel = j1Seleccionadas.value
  const set = new Set()
  for (const t of tuplasJerarquia.value) {
    if (!t.j2) continue
    if (j1Sel.length > 0 && !j1Sel.includes(t.j1)) continue
    set.add(t.j2)
  }
  return Array.from(set).sort((a, b) => a.localeCompare(b, 'es'))
})

const opcionesJ3 = computed(() => {
  const j1Sel = j1Seleccionadas.value
  const j2Sel = j2Seleccionadas.value
  const set = new Set()
  for (const t of tuplasJerarquia.value) {
    if (!t.j3) continue
    if (j1Sel.length > 0 && !j1Sel.includes(t.j1)) continue
    if (j2Sel.length > 0 && !j2Sel.includes(t.j2)) continue
    set.add(t.j3)
  }
  return Array.from(set).sort((a, b) => a.localeCompare(b, 'es'))
})

// Podar selecciones hijas cuando cambia el padre
watch(opcionesJ2, (validas) => {
  if (j2Seleccionadas.value.length > 0) {
    const filtradas = j2Seleccionadas.value.filter((v) => validas.includes(v))
    if (filtradas.length !== j2Seleccionadas.value.length) {
      j2Seleccionadas.value = filtradas
    }
  }
})

watch(opcionesJ3, (validas) => {
  if (j3Seleccionadas.value.length > 0) {
    const filtradas = j3Seleccionadas.value.filter((v) => validas.includes(v))
    if (filtradas.length !== j3Seleccionadas.value.length) {
      j3Seleccionadas.value = filtradas
    }
  }
})

const filtrosConfig = computed(() => [
  { id: 'clusters', label: 'Cluster', opciones: opcionesClusters.value, seleccionados: clustersSeleccionados.value },
  { id: 'j1', label: 'Jerarquía 1', opciones: opcionesJ1.value, seleccionados: j1Seleccionadas.value },
  { id: 'j2', label: 'Jerarquía 2', opciones: opcionesJ2.value, seleccionados: j2Seleccionadas.value },
  { id: 'j3', label: 'Jerarquía 3', opciones: opcionesJ3.value, seleccionados: j3Seleccionadas.value },
])

const hayFiltrosActivos = computed(() => {
  return (
    clustersSeleccionados.value.length > 0 ||
    j1Seleccionadas.value.length > 0 ||
    j2Seleccionadas.value.length > 0 ||
    j3Seleccionadas.value.length > 0
  )
})

function obtenerRefFiltro(id) {
  if (id === 'clusters') return clustersSeleccionados
  if (id === 'j1') return j1Seleccionadas
  if (id === 'j2') return j2Seleccionadas
  return j3Seleccionadas
}

function toggleDropdown(id) {
  dropdownAbierto.value = dropdownAbierto.value === id ? null : id
}

function opcionesFiltradas(cfg) {
  const q = String(busquedaDropdown[cfg.id] || '').trim().toLowerCase()
  if (!q) return cfg.opciones
  return cfg.opciones.filter((op) => op.toLowerCase().includes(q))
}

function toggleValorFiltro(id, val) {
  const target = obtenerRefFiltro(id)
  if (target.value.includes(val)) {
    target.value = target.value.filter((v) => v !== val)
  } else {
    target.value = [...target.value, val]
  }
}

function seleccionarTodosFiltro(id) {
  // Vacío equivale a "Todos" (sin restricción)
  obtenerRefFiltro(id).value = []
}

function limpiarFiltro(id) {
  obtenerRefFiltro(id).value = []
}

function limpiarTodosFiltros() {
  clustersSeleccionados.value = []
  j1Seleccionadas.value = []
  j2Seleccionadas.value = []
  j3Seleccionadas.value = []
  dropdownAbierto.value = null
  ejecutarConsulta()
}

function aplicarYCerrarDropdown() {
  dropdownAbierto.value = null
  ejecutarConsulta()
}

function etiquetaFiltro(sel) {
  if (!sel || sel.length === 0) return 'Todos'
  if (sel.length === 1) return sel[0]
  return `${sel.length} sel.`
}

function handleClickOutside(event) {
  if (filtrosBarRef.value && !filtrosBarRef.value.contains(event.target)) {
    dropdownAbierto.value = null
  }
}

const cargando = ref(false)
const errorMensaje = ref('')
const meses = ref([])
const sellOut = ref(null)
const clusters = ref([])
const clientesPorRuta = ref({})
const cargandoClientesRuta = ref({})
const unidad = ref('Bs')

const seleccionGrafico = ref(null)
const hoverMesIdx = ref(null)
const focosAbiertos = ref(true)

const PRESETS_PERIODO = [
  { id: 'mtd', label: 'MTD', title: 'Mes en curso al corte' },
  { id: '3m', label: '3M', title: 'Últimos 3 meses' },
  { id: '6m', label: '6M', title: 'Últimos 6 meses' },
  { id: 'ytd', label: 'YTD', title: 'Año corrido (desde enero)' },
]

function calcularFechasPreset(presetId) {
  const maxStr = props.catalogo.max_fecha || fechaCorte.value || new Date().toISOString().slice(0, 10)
  const [y, m, d] = maxStr.split('-').map(Number)
  const pad = (n) => String(n).padStart(2, '0')
  let iniDate = new Date(y, m - 1, 1)

  if (presetId === 'mtd') {
    iniDate = new Date(y, m - 1, 1)
  } else if (presetId === '3m') {
    iniDate = new Date(y, m - 3, 1)
  } else if (presetId === '6m') {
    iniDate = new Date(y, m - 6, 1)
  } else if (presetId === 'ytd') {
    iniDate = new Date(y, 0, 1)
  }

  let iniStr = `${iniDate.getFullYear()}-${pad(iniDate.getMonth() + 1)}-${pad(iniDate.getDate())}`
  if (props.catalogo.min_fecha && iniStr < props.catalogo.min_fecha) {
    iniStr = props.catalogo.min_fecha
  }
  return { inicio: iniStr, corte: `${y}-${pad(m)}-${pad(d)}` }
}

const presetActivo = computed(() => {
  for (const p of PRESETS_PERIODO) {
    const r = calcularFechasPreset(p.id)
    if (fechaInicio.value === r.inicio && fechaCorte.value === r.corte) {
      return p.id
    }
  }
  return null
})

function aplicarPresetPeriodo(presetId) {
  const r = calcularFechasPreset(presetId)
  fechaInicio.value = r.inicio
  fechaCorte.value = r.corte
  ejecutarConsulta()
}

const rutasParaFocos = computed(() => {
  const list = []
  const clFiltro = seleccionGrafico.value?.cluster || null
  for (const cl of clusters.value) {
    if (clFiltro && cl.cluster !== clFiltro) continue
    for (const rt of cl.rutas || []) {
      list.push({
        cluster: cl.cluster,
        ruta: rt.ruta,
        total_ty: Number(rt.total_ty || 0),
        total_ly: Number(rt.total_ly || 0),
        dif_total: Number(rt.dif_total || 0),
        crec_total_pct: Number(rt.crec_total_pct || 0),
      })
    }
  }
  return list
})

const topCaidasRutas = computed(() => {
  return rutasParaFocos.value
    .filter((r) => r.dif_total < 0)
    .sort((a, b) => a.dif_total - b.dif_total)
    .slice(0, 5)
})

const topCrecimientosRutas = computed(() => {
  return rutasParaFocos.value
    .filter((r) => r.dif_total > 0)
    .sort((a, b) => b.dif_total - a.dif_total)
    .slice(0, 5)
})

function formatNum(val) {
  return Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function formatPct(val) {
  const n = Number(val || 0)
  return `${n > 0 ? '+' : ''}${n.toFixed(1)}%`
}

async function ejecutarConsulta() {
  dropdownAbierto.value = null
  cargando.value = true
  errorMensaje.value = ''
  hoverMesIdx.value = null
  clientesPorRuta.value = {}
  cargandoClientesRuta.value = {}

  const payloadJ1 = [...j1Seleccionadas.value]
  const payloadJ2 = [...j2Seleccionadas.value]
  const payloadJ3 = [...j3Seleccionadas.value]

  try {
    const { data } = await axios.post('/supervisor/avance/cluster/matriz', {
      fecha_inicio: fechaInicio.value || null,
      fecha_corte: fechaCorte.value || null,
      clusters: clustersSeleccionados.value,
      jerarquia1: payloadJ1,
      jerarquia2: payloadJ2,
      jerarquia3: payloadJ3,
    })

    meses.value = Array.isArray(data?.meses) ? data.meses : []
    sellOut.value = data?.sell_out || null
    clusters.value = Array.isArray(data?.clusters) ? data.clusters : []
    unidad.value = data?.unidad || 'Bs'
    fechaInicioAplicada.value = data?.fecha_inicio || fechaInicio.value
    fechaCorteAplicada.value = data?.fecha_corte || fechaCorte.value
    j1Aplicadas.value = payloadJ1
    j2Aplicadas.value = payloadJ2
    j3Aplicadas.value = payloadJ3

    if (seleccionGrafico.value) {
      const clFound = clusters.value.find((c) => c.cluster === seleccionGrafico.value.cluster)
      if (!clFound) {
        seleccionGrafico.value = null
      } else if (seleccionGrafico.value.ruta) {
        const rtFound = (clFound.rutas || []).find((r) => r.ruta === seleccionGrafico.value.ruta)
        if (!rtFound) {
          seleccionGrafico.value = { cluster: clFound.cluster }
        } else if (seleccionGrafico.value.clienteKey) {
          seleccionGrafico.value = { cluster: clFound.cluster, ruta: rtFound.ruta }
        }
      }
    }
  } catch (err) {
    errorMensaje.value = err?.response?.data?.message || 'Error al consultar los datos de Sell Out.'
  } finally {
    cargando.value = false
  }
}

async function cargarClientesRuta({ cluster, ruta }) {
  const key = `${cluster}::${ruta}`
  if (clientesPorRuta.value[key] || cargandoClientesRuta.value[key]) return

  cargandoClientesRuta.value = { ...cargandoClientesRuta.value, [key]: true }
  try {
    const { data } = await axios.post('/supervisor/avance/cluster/clientes', {
      cluster,
      ruta,
      fecha_inicio: fechaInicioAplicada.value || fechaInicio.value || null,
      fecha_corte: fechaCorteAplicada.value || fechaCorte.value || null,
      jerarquia1: j1Aplicadas.value,
      jerarquia2: j2Aplicadas.value,
      jerarquia3: j3Aplicadas.value,
    })
    clientesPorRuta.value = {
      ...clientesPorRuta.value,
      [key]: Array.isArray(data?.clientes) ? data.clientes : [],
    }
  } catch {
    clientesPorRuta.value = { ...clientesPorRuta.value, [key]: [] }
  } finally {
    cargandoClientesRuta.value = { ...cargandoClientesRuta.value, [key]: false }
  }
}

const serieActivaGrafico = computed(() => {
  if (seleccionGrafico.value) {
    const clFound = clusters.value.find((c) => c.cluster === seleccionGrafico.value.cluster)
    if (clFound) {
      if (seleccionGrafico.value.ruta) {
        const rtFound = (clFound.rutas || []).find((r) => r.ruta === seleccionGrafico.value.ruta)
        if (rtFound) {
          if (seleccionGrafico.value.clienteKey) {
            const listaCli = clientesPorRuta.value[`${clFound.cluster}::${rtFound.ruta}`] || []
            const cliFound = listaCli.find((c) => c.cliente_key === seleccionGrafico.value.clienteKey)
            if (cliFound) return cliFound
          }
          return rtFound
        }
      }
      return clFound
    }
  }
  return sellOut.value
})

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
  ejecutarConsulta()
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
})
</script>
