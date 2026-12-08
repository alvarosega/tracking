<template>
  <SupervisorLayout title="Avance > Cluster vs LY">
    <div class="space-y-3 font-sans">
      <!-- ── BARRA DE FILTROS (Inicio y Corte) ── -->
      <section class="apple-glass-card rounded-[14px] p-2.5 sm:p-3 border border-black/[0.06] shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
          <div class="flex flex-wrap items-center gap-2">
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
          </div>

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

      <!-- ── CONTENIDO PRINCIPAL: GRÁFICO ARRIBA + MATRIZ ABAJO ── -->
      <template v-else-if="meses.length > 0 && sellOut">
        <SellOutTrendChart
          :meses="meses"
          :serie="serieActivaGrafico"
          :seleccion="seleccionGrafico"
          :unidad="unidad"
          v-model:hoverMesIdx="hoverMesIdx"
          @seleccionar="seleccionGrafico = $event"
        />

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
        No se encontraron datos de Sell Out para el rango seleccionado.
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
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
    }),
  },
})

const fechaInicio = ref(props.catalogo.fecha_inicio_default || '')
const fechaCorte = ref(props.catalogo.fecha_corte_default || '')
const fechaInicioAplicada = ref(fechaInicio.value)
const fechaCorteAplicada = ref(fechaCorte.value)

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

async function ejecutarConsulta() {
  cargando.value = true
  errorMensaje.value = ''
  hoverMesIdx.value = null
  clientesPorRuta.value = {}
  cargandoClientesRuta.value = {}

  try {
    const { data } = await axios.post('/supervisor/avance/cluster/matriz', {
      fecha_inicio: fechaInicio.value || null,
      fecha_corte: fechaCorte.value || null,
    })

    meses.value = Array.isArray(data?.meses) ? data.meses : []
    sellOut.value = data?.sell_out || null
    clusters.value = Array.isArray(data?.clusters) ? data.clusters : []
    unidad.value = data?.unidad || 'Bs'
    fechaInicioAplicada.value = data?.fecha_inicio || fechaInicio.value
    fechaCorteAplicada.value = data?.fecha_corte || fechaCorte.value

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
  ejecutarConsulta()
})
</script>
