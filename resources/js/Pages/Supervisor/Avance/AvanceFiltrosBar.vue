<template>
  <div
    class="relative apple-glass-card rounded-[14px] p-2 sm:p-2.5 flex flex-col md:flex-row md:flex-wrap md:items-center md:justify-between gap-2 mb-2.5 font-sans transition-all duration-150"
    :class="menuCanalAbierto || menuRutasAbierto || props.menuExtraAbierto ? 'z-[100]' : 'z-30'"
  >
    <!-- Cabecera Compacta Móvil (< md): Resumen + Botón Filtros + Botón Consultar -->
    <div class="flex md:hidden items-center justify-between gap-2 w-full">
      <button
        type="button"
        @click="filtrosMovilAbiertos = !filtrosMovilAbiertos"
        class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 text-[11px] font-bold text-[#1D1D1F] cursor-pointer min-w-0 flex-1 justify-between"
      >
        <div class="flex items-center gap-1.5 min-w-0 truncate">
          <svg class="w-3.5 h-3.5 text-[#0071E3] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
          </svg>
          <span class="shrink-0">Filtros</span>
          <span class="text-[10px] font-mono font-semibold text-[#6E6E73] truncate">
            · {{ store.fechaCorte || 'Hoy' }} · {{ etiquetaCanalesSeleccionados }}
          </span>
        </div>
        <svg
          class="w-3.5 h-3.5 text-[#86868B] transition-transform duration-150 shrink-0"
          :class="filtrosMovilAbiertos ? 'rotate-180 text-[#0071E3]' : ''"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
        </svg>
      </button>

      <button
        type="button"
        @click="onConsultarClick"
        :disabled="store.cargandoCumplimiento"
        class="flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] text-[11px] font-semibold text-white bg-[#0071E3] hover:bg-[#0077ED] active:scale-[0.98] transition-all shadow-[0_2px_8px_rgba(0,113,227,0.35)] cursor-pointer disabled:opacity-75 shrink-0"
      >
        <svg
          v-if="store.cargandoCumplimiento"
          class="w-3.5 h-3.5 animate-spin text-white shrink-0"
          fill="none"
          viewBox="0 0 24 24"
        >
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
        <svg
          v-else
          class="w-3.5 h-3.5 text-white shrink-0"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <span>{{ store.cargandoCumplimiento ? '...' : 'Consultar' }}</span>
      </button>
    </div>

    <!-- Grupo de Filtros (Colapsable en móvil, siempre visible en escritorio) -->
    <div
      class="w-full md:w-auto flex-wrap items-center gap-1.5 sm:gap-2"
      :class="filtrosMovilAbiertos ? 'grid grid-cols-2 sm:flex pt-1 border-t border-black/[0.06] md:border-t-0 md:pt-0' : 'hidden md:flex'"
    >
      <!-- Filtro Fecha Inicio -->
      <div class="flex items-center justify-between md:justify-start gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 min-w-0">
        <label class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Desde:</label>
        <input
          v-model="store.fechaInicio"
          type="date"
          @keyup.enter="onConsultarClick"
          class="bg-transparent text-[11px] font-bold text-[#1D1D1F] focus:outline-none cursor-pointer font-mono min-w-0 w-full md:w-auto"
        />
      </div>

      <!-- Filtro Fecha Corte -->
      <div class="flex items-center justify-between md:justify-start gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 min-w-0">
        <label class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Corte:</label>
        <input
          v-model="store.fechaCorte"
          type="date"
          @change="onFechaCorteChange"
          @keyup.enter="onConsultarClick"
          class="bg-transparent text-[11px] font-bold text-[#1D1D1F] focus:outline-none cursor-pointer font-mono min-w-0 w-full md:w-auto"
        />
      </div>

      <!-- Selector de Canal (Multiselección) -->
      <div class="relative inline-block text-left min-w-0" :class="menuCanalAbierto ? 'z-[101]' : 'z-10'" ref="canalDropdownRef">
        <button
          type="button"
          @click="menuCanalAbierto = !menuCanalAbierto; if (menuCanalAbierto) menuRutasAbierto = false"
          class="w-full md:w-auto flex items-center justify-between md:justify-start gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
        >
          <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Canal:</span>
          <span class="max-w-[110px] truncate text-[11px] font-bold text-[#0071E3]">{{ etiquetaCanalesSeleccionados }}</span>
          <svg
            class="w-3 h-3 text-[#86868B] transition-transform duration-200 pointer-events-none shrink-0"
            :class="menuCanalAbierto ? 'rotate-180 text-[#0071E3]' : ''"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>

        <!-- Dropdown Canales -->
        <div
          v-if="menuCanalAbierto"
          class="absolute top-full left-0 mt-2 w-[min(calc(100vw-2rem),14rem)] md:w-56 glass-dropdown rounded-[14px] z-[102] p-2 space-y-1 shadow-float"
        >
          <div class="flex items-center justify-between px-1.5 pb-1.5 border-b border-black/[0.06] text-[10px]">
            <button type="button" @click="seleccionarTodosCanales" class="text-[#0071E3] font-bold hover:underline cursor-pointer">Marcar todos</button>
            <button type="button" @click="deseleccionarTodosCanales" class="text-[#86868B] font-semibold hover:underline cursor-pointer">Desmarcar todos</button>
          </div>

          <div class="max-h-48 overflow-y-auto custom-scroll space-y-0.5 pt-0.5">
            <label
              v-for="c in canalesDisponiblesLimpios"
              :key="c"
              class="flex items-center gap-2 px-2 py-1.5 rounded-[8px] hover:bg-blue-500/10 cursor-pointer text-[11px] transition-colors"
            >
              <input
                type="checkbox"
                :checked="esCanalMarcado(c)"
                @change="toggleCanal(c)"
                class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
              />
              <span class="font-bold text-[#1D1D1F] truncate flex-1">
                {{ c }}
              </span>
            </label>
          </div>

          <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9px] text-[#86868B] px-1">
            <span>{{ canalesDisponiblesLimpios.length }} canales</span>
            <button type="button" @click="menuCanalAbierto = false" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">Cerrar</button>
          </div>
        </div>
      </div>

      <!-- Selector de Vendedores (cuando Ver: Por Vendedor está activo) -->
      <div v-if="props.modoVendedor" class="relative inline-block text-left min-w-0" :class="menuRutasAbierto ? 'z-[101]' : 'z-10'" ref="rutasDropdownRef">
        <button
          type="button"
          @click="menuRutasAbierto = !menuRutasAbierto; if (menuRutasAbierto) menuCanalAbierto = false"
          class="w-full md:w-auto flex items-center justify-between md:justify-start gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
        >
          <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Vendedores:</span>
          <span class="max-w-[130px] truncate text-[11px] font-bold text-[#0071E3]">{{ etiquetaVendedoresSeleccionados }}</span>
          <svg
            class="w-3 h-3 text-[#86868B] transition-transform duration-200 pointer-events-none shrink-0"
            :class="menuRutasAbierto ? 'rotate-180 text-[#0071E3]' : ''"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>

        <!-- Dropdown Vendedores -->
        <div
          v-if="menuRutasAbierto"
          class="absolute top-full right-0 md:left-0 md:right-auto mt-2 w-[min(calc(100vw-2rem),17rem)] md:w-72 glass-dropdown rounded-[14px] z-[102] p-2 space-y-1 shadow-float"
        >
          <div class="flex items-center justify-between px-1.5 pb-1.5 border-b border-black/[0.06] text-[10px]">
            <button type="button" @click="seleccionarTodosVendedores" class="text-[#0071E3] font-bold hover:underline cursor-pointer">Marcar todos</button>
            <button type="button" @click="deseleccionarTodosVendedores" class="text-[#86868B] font-semibold hover:underline cursor-pointer">Desmarcar todos</button>
          </div>

          <div class="relative pt-0.5">
            <input
              v-model="filtroTextoVendedor"
              type="text"
              placeholder="Buscar vendedor..."
              class="w-full text-[10px] bg-white/70 rounded-[8px] px-2.5 py-1.5 focus:outline-none font-medium border border-black/[0.06] placeholder-[#86868B]"
            />
          </div>

          <div class="max-h-52 overflow-y-auto custom-scroll space-y-0.5 pt-1">
            <label
              v-for="v in vendedoresOpcionesFiltradas"
              :key="v.vendedor"
              class="flex items-center gap-2 px-2 py-1.5 rounded-[8px] hover:bg-blue-500/10 cursor-pointer text-[11px] transition-colors"
            >
              <input
                type="checkbox"
                :checked="esVendedorMarcado(v.vendedor)"
                @change="toggleVendedor(v.vendedor)"
                class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
              />
              <span class="font-bold text-[#1D1D1F] truncate flex-1" :title="v.vendedor">
                {{ v.vendedor }}
                <span v-if="v.rutas && v.rutas.length > 0" class="font-normal text-[9.5px] text-[#86868B] ml-1">({{ v.rutas.slice(0, 2).join(', ') }}{{ v.rutas.length > 2 ? ' +' + (v.rutas.length - 2) : '' }})</span>
              </span>
            </label>
          </div>

          <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9px] text-[#86868B] px-1">
            <span>{{ vendedoresFiltradosPorCanal.length }} vendedores</span>
            <button type="button" @click="menuRutasAbierto = false" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">Cerrar</button>
          </div>
        </div>
      </div>

      <!-- Selector de Rutas (Multiselección) -->
      <div v-else class="relative inline-block text-left min-w-0" :class="menuRutasAbierto ? 'z-[101]' : 'z-10'" ref="rutasDropdownRef">
        <button
          type="button"
          @click="menuRutasAbierto = !menuRutasAbierto; if (menuRutasAbierto) menuCanalAbierto = false"
          class="w-full md:w-auto flex items-center justify-between md:justify-start gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
        >
          <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Rutas:</span>
          <span class="max-w-[120px] truncate text-[11px] font-bold text-[#0071E3]">{{ etiquetaRutasSeleccionadas }}</span>
          <svg
            class="w-3 h-3 text-[#86868B] transition-transform duration-200 pointer-events-none shrink-0"
            :class="menuRutasAbierto ? 'rotate-180 text-[#0071E3]' : ''"
            fill="none"
            stroke="currentColor"
            viewBox="0 0 24 24"
          >
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
          </svg>
        </button>

        <!-- Dropdown Rutas -->
        <div
          v-if="menuRutasAbierto"
          class="absolute top-full right-0 md:left-0 md:right-auto mt-2 w-[min(calc(100vw-2rem),16rem)] md:w-64 glass-dropdown rounded-[14px] z-[102] p-2 space-y-1 shadow-float"
        >
          <div class="flex items-center justify-between px-1.5 pb-1.5 border-b border-black/[0.06] text-[10px]">
            <button type="button" @click="seleccionarTodas" class="text-[#0071E3] font-bold hover:underline cursor-pointer">Marcar todas</button>
            <button type="button" @click="deseleccionarTodas" class="text-[#86868B] font-semibold hover:underline cursor-pointer">Desmarcar todas</button>
          </div>

          <div class="relative pt-0.5">
            <input
              v-model="filtroTextoRuta"
              type="text"
              placeholder="Buscar ruta..."
              class="w-full text-[10px] bg-white/70 rounded-[8px] px-2.5 py-1.5 focus:outline-none font-medium border border-black/[0.06] placeholder-[#86868B]"
            />
          </div>

          <div class="max-h-52 overflow-y-auto custom-scroll space-y-0.5 pt-1">
            <label
              v-for="r in rutasOpcionesFiltradas"
              :key="r.ruta"
              class="flex items-center gap-2 px-2 py-1.5 rounded-[8px] hover:bg-blue-500/10 cursor-pointer text-[11px] transition-colors"
            >
              <input
                type="checkbox"
                :checked="esRutaMarcada(r.ruta)"
                @change="toggleRuta(r.ruta)"
                class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
              />
              <span class="font-bold text-[#1D1D1F] truncate flex-1">
                {{ r.ruta }}
                <span v-if="r.vendedor" class="font-normal text-[10px] text-[#86868B] ml-1">({{ r.vendedor }})</span>
              </span>
            </label>
          </div>

          <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9px] text-[#86868B] px-1">
            <span>{{ rutasFiltradasPorCanal.length }} rutas</span>
            <button type="button" @click="menuRutasAbierto = false" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">Cerrar</button>
          </div>
        </div>
      </div>

      <!-- Slot para filtros adicionales (ej. Clientes) -->
      <slot name="after-rutas" />

      <!-- Buscador -->
      <div class="col-span-2 sm:col-span-1 flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1">
        <svg class="w-3.5 h-3.5 text-[#86868B] shrink-0 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <input
          v-model="store.busqueda"
          type="text"
          placeholder="Buscar ruta o vendedor..."
          @keyup.enter="onConsultarClick"
          class="bg-transparent text-[11px] font-medium text-[#1D1D1F] placeholder-[#86868B] focus:outline-none w-full md:w-36 lg:w-44"
        />
      </div>

      <!-- Botón Consultar Principal (Desktop) -->
      <button
        type="button"
        @click="onConsultarClick"
        :disabled="store.cargandoCumplimiento"
        class="hidden md:flex items-center gap-1.5 px-3.5 py-1.5 rounded-[10px] text-[11px] font-semibold text-white bg-[#0071E3] hover:bg-[#0077ED] active:scale-[0.98] transition-all duration-150 shadow-[0_2px_8px_rgba(0,113,227,0.35)] hover:shadow-[0_4px_12px_rgba(0,113,227,0.45)] cursor-pointer disabled:opacity-75 disabled:cursor-not-allowed shrink-0"
      >
        <svg
          v-if="store.cargandoCumplimiento"
          class="w-3.5 h-3.5 animate-spin text-white shrink-0"
          fill="none"
          viewBox="0 0 24 24"
        >
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
        <svg
          v-else
          class="w-3.5 h-3.5 text-white shrink-0"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <span>{{ store.cargandoCumplimiento ? 'Consultando...' : 'Consultar' }}</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useAvanceStore } from '@/Stores/avanceStore'

const props = defineProps({
  menuExtraAbierto: { type: Boolean, default: false },
  modoVendedor: { type: Boolean, default: false },
})

const store = useAvanceStore()
const emit = defineEmits(['consultar', 'cambio'])

const canalDropdownRef = ref(null)
const menuCanalAbierto = ref(false)
const rutasDropdownRef = ref(null)
const menuRutasAbierto = ref(false)
const filtroTextoRuta = ref('')
const filtroTextoVendedor = ref('')
const filtrosMovilAbiertos = ref(false)

const canalesDisponiblesLimpios = computed(() => {
  return (store.canalesDisponibles || []).filter(c => c && c !== 'TODOS' && c !== 'TODAS' && c !== '__NINGUNO__')
})

const etiquetaCanalesSeleccionados = computed(() => {
  const sel = store.canalesSeleccionados || []
  if (sel.includes('__NINGUNO__')) return 'Ninguno'
  const total = canalesDisponiblesLimpios.value.length
  if (sel.length === 0 || (total > 0 && sel.length >= total)) return 'TODOS'
  if (sel.length === 1) return sel[0]
  return `${sel.length} de ${total}`
})

function esCanalMarcado(canal) {
  const sel = store.canalesSeleccionados || []
  if (sel.includes('__NINGUNO__')) return false
  if (sel.length === 0) return true
  const cNorm = String(canal).trim().toUpperCase()
  return sel.map(c => String(c).trim().toUpperCase()).includes(cNorm)
}

function toggleCanal(canal) {
  const todos = canalesDisponiblesLimpios.value
  const cNorm = String(canal).trim().toUpperCase()
  let actuales = (store.canalesSeleccionados || []).filter(c => c !== '__NINGUNO__')

  if (!store.canalesSeleccionados || store.canalesSeleccionados.length === 0 || store.canalesSeleccionados.length >= todos.length) {
    actuales = todos.filter(c => String(c).trim().toUpperCase() !== cNorm)
  } else if (actuales.map(c => String(c).trim().toUpperCase()).includes(cNorm)) {
    actuales = actuales.filter(c => String(c).trim().toUpperCase() !== cNorm)
  } else {
    actuales.push(canal)
  }

  if (actuales.length === 0) {
    store.canalesSeleccionados = ['__NINGUNO__']
  } else if (actuales.length >= todos.length) {
    store.canalesSeleccionados = []
  } else {
    store.canalesSeleccionados = actuales
  }
}

function seleccionarTodosCanales() {
  store.canalesSeleccionados = []
}

function deseleccionarTodosCanales() {
  store.canalesSeleccionados = ['__NINGUNO__']
}

const rutasFiltradasPorCanal = computed(() => {
  return store.rutasPermitidasPorCanal || []
})

const rutasOpcionesFiltradas = computed(() => {
  const lista = rutasFiltradasPorCanal.value
  if (!filtroTextoRuta.value.trim()) return lista
  const q = filtroTextoRuta.value.toLowerCase().trim()
  return lista.filter(r => (r.ruta && r.ruta.toLowerCase().includes(q)) || (r.vendedor && r.vendedor.toLowerCase().includes(q)))
})

const etiquetaRutasSeleccionadas = computed(() => {
  const sel = store.rutasSeleccionadas || []
  if (sel.includes('__NINGUNA__')) return 'Ninguna'
  const total = rutasFiltradasPorCanal.value.length
  if (sel.length === 0 || (total > 0 && sel.length >= total)) return 'TODAS'
  if (sel.length === 1) return sel[0]
  return `${sel.length} de ${total}`
})

function esRutaMarcada(ruta) {
  const sel = store.rutasSeleccionadas || []
  if (sel.includes('__NINGUNA__')) return false
  if (sel.length === 0) return true
  const rNorm = String(ruta).trim().toUpperCase()
  return sel.map(r => String(r).trim().toUpperCase()).includes(rNorm)
}

function toggleRuta(ruta) {
  const todas = rutasFiltradasPorCanal.value.map(r => r.ruta)
  const sel = (store.rutasSeleccionadas || []).filter(r => r !== '__NINGUNA__')
  const rNorm = String(ruta).trim().toUpperCase()
  let actuales = []

  if (!store.rutasSeleccionadas || store.rutasSeleccionadas.length === 0 || store.rutasSeleccionadas.length >= todas.length) {
    actuales = todas.filter(r => String(r).trim().toUpperCase() !== rNorm)
  } else if (sel.map(r => String(r).trim().toUpperCase()).includes(rNorm)) {
    actuales = sel.filter(r => String(r).trim().toUpperCase() !== rNorm)
  } else {
    actuales = [...sel, ruta]
  }

  if (actuales.length === 0) {
    store.rutasSeleccionadas = ['__NINGUNA__']
  } else if (actuales.length >= todas.length) {
    store.rutasSeleccionadas = []
  } else {
    store.rutasSeleccionadas = actuales
  }
}

function seleccionarTodas() {
  store.rutasSeleccionadas = []
}

function deseleccionarTodas() {
  store.rutasSeleccionadas = ['__NINGUNA__']
}

const vendedoresFiltradosPorCanal = computed(() => {
  return store.vendedoresPermitidosPorCanal || []
})

const vendedoresOpcionesFiltradas = computed(() => {
  const lista = vendedoresFiltradosPorCanal.value
  if (!filtroTextoVendedor.value.trim()) return lista
  const q = filtroTextoVendedor.value.toLowerCase().trim()
  return lista.filter(v =>
    (v.vendedor && v.vendedor.toLowerCase().includes(q)) ||
    (Array.isArray(v.rutas) && v.rutas.some(r => String(r).toLowerCase().includes(q)))
  )
})

const etiquetaVendedoresSeleccionados = computed(() => {
  const sel = store.vendedoresSeleccionados || []
  if (sel.includes('__NINGUNO__')) return 'Ninguno'
  const total = vendedoresFiltradosPorCanal.value.length
  if (sel.length === 0 || (total > 0 && sel.length >= total)) return 'TODOS'
  if (sel.length === 1) return sel[0]
  return `${sel.length} de ${total}`
})

function esVendedorMarcado(vendedor) {
  const sel = store.vendedoresSeleccionados || []
  if (sel.includes('__NINGUNO__')) return false
  if (sel.length === 0) return true
  const vNorm = String(vendedor).trim().toUpperCase()
  return sel.map(v => String(v).trim().toUpperCase()).includes(vNorm)
}

function toggleVendedor(vendedor) {
  const todos = vendedoresFiltradosPorCanal.value.map(v => v.vendedor)
  const sel = (store.vendedoresSeleccionados || []).filter(v => v !== '__NINGUNO__')
  const vNorm = String(vendedor).trim().toUpperCase()
  let actuales = []

  if (!store.vendedoresSeleccionados || store.vendedoresSeleccionados.length === 0 || store.vendedoresSeleccionados.length >= todos.length) {
    actuales = todos.filter(v => String(v).trim().toUpperCase() !== vNorm)
  } else if (sel.map(v => String(v).trim().toUpperCase()).includes(vNorm)) {
    actuales = sel.filter(v => String(v).trim().toUpperCase() !== vNorm)
  } else {
    actuales = [...sel, vendedor]
  }

  if (actuales.length === 0) {
    store.vendedoresSeleccionados = ['__NINGUNO__']
  } else if (actuales.length >= todos.length) {
    store.vendedoresSeleccionados = []
  } else {
    store.vendedoresSeleccionados = actuales
  }
}

function seleccionarTodosVendedores() {
  store.vendedoresSeleccionados = []
}

function deseleccionarTodosVendedores() {
  store.vendedoresSeleccionados = ['__NINGUNO__']
}

function onFechaCorteChange() {
  if (store.fechaCorte && typeof store.fechaCorte === 'string' && store.fechaCorte.length >= 7) {
    const ym = store.fechaCorte.slice(0, 7)
    store.mes = ym
    store.fechaInicio = `${ym}-01`
  }
}

function onConsultarClick() {
  menuCanalAbierto.value = false
  menuRutasAbierto.value = false
  filtrosMovilAbiertos.value = false
  store.aplicarFiltros()
  emit('consultar')
}

function handleClickOutside(event) {
  if (rutasDropdownRef.value && !rutasDropdownRef.value.contains(event.target)) {
    menuRutasAbierto.value = false
  }
  if (canalDropdownRef.value && !canalDropdownRef.value.contains(event.target)) {
    menuCanalAbierto.value = false
  }
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
})
</script>
