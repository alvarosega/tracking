<template>
  <SupervisorLayout full-bleed title="Saneamiento | Ruteo Cronológico">
    <div class="flex-1 flex flex-col min-h-0 overflow-hidden bg-slate-900 text-slate-900 font-sans">
      <!-- Navegación de Submódulos Saneamiento Padrón -->
      <div class="bg-white/95 backdrop-blur-md border-b border-slate-200/90 px-3 sm:px-4 py-2 shrink-0 relative z-30">
        <AuditoriaSaneamientoSubTabs active-tab="cronologico" :compact="true" />
      </div>

      <!-- Barra de Controles y Filtros -->
      <div class="bg-white/95 backdrop-blur-md border-b border-slate-200/90 px-3 sm:px-4 py-2 shrink-0 relative z-20 space-y-2">
        <div class="flex items-center justify-between gap-2 flex-wrap">
          <!-- Filtros: Canal, Ruta, Día, Consultar -->
          <div class="flex items-center gap-2 flex-wrap">
            <!-- Canal -->
            <div class="flex items-center gap-1.5">
              <span class="text-[11px] font-semibold text-slate-500">Canal:</span>
              <select
                v-model="canalSeleccionado"
                @change="onCanalChange"
                class="h-8 px-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs font-semibold text-slate-800 focus:outline-none focus:border-sky-500 cursor-pointer"
              >
                <option value="">Todos</option>
                <option v-for="c in canales" :key="c" :value="c">{{ c }}</option>
              </select>
            </div>

            <!-- Ruta -->
            <div class="flex items-center gap-1.5">
              <span class="text-[11px] font-semibold text-slate-500">Ruta:</span>
              <select
                v-model="rutaSeleccionada"
                @change="cargarDatos"
                class="h-8 px-2.5 bg-slate-50 border border-slate-200 rounded-lg text-xs font-mono font-bold text-slate-900 focus:outline-none focus:border-sky-500 cursor-pointer max-w-[240px]"
              >
                <option value="" disabled>-- Seleccionar ruta --</option>
                <option v-for="r in rutasFiltradas" :key="r.ruta" :value="r.ruta">
                  {{ formatRuta(r.ruta) }} {{ r.vendedor ? `— ${r.vendedor}` : '' }}
                </option>
              </select>
            </div>

            <!-- Días de visita -->
            <div class="flex items-center bg-slate-100 p-0.5 rounded-lg border border-slate-200">
              <button
                v-for="d in diasSemana"
                :key="d.key"
                type="button"
                @click="seleccionarDia(d.key)"
                class="px-2 py-1 text-[11px] font-semibold rounded-md transition-all cursor-pointer flex items-center gap-1"
                :class="diaSeleccionado === d.key ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-500 hover:text-slate-900'"
                :title="d.label"
              >
                <span class="w-1.5 h-1.5 rounded-full shrink-0" :style="{ backgroundColor: d.color }"></span>
                <span>{{ d.corto }}</span>
              </button>
            </div>

            <!-- Botón Consultar -->
            <button
              type="button"
              @click="cargarDatos"
              :disabled="cargando || !rutaSeleccionada"
              class="h-8 px-3 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-xs font-bold transition-all shadow-xs flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
            >
              <span v-if="cargando" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
              <svg v-else class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
              </svg>
              <span>{{ cargando ? 'Cargando...' : 'Consultar' }}</span>
            </button>
          </div>

          <!-- Acciones de Ordenamiento y Guardado -->
          <div class="flex items-center gap-1.5 flex-wrap">
            <!-- Auto-ordenar por cercanía -->
            <button
              type="button"
              @click="autoOrdenarPorCercania"
              :disabled="clientes.length === 0"
              class="h-8 px-2.5 bg-sky-50 hover:bg-sky-100 text-sky-800 border border-sky-200 rounded-lg text-xs font-bold flex items-center gap-1.5 transition-colors cursor-pointer disabled:opacity-40"
              title="Sugerir secuencia automática por cercanía geográfica (si ya marcaste el #1, parte desde ese cliente)"
            >
              <svg class="w-3.5 h-3.5 text-sky-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
              </svg>
              <span>Auto-ordenar</span>
            </button>

            <!-- Limpiar Orden -->
            <button
              type="button"
              @click="limpiarOrden"
              :disabled="clientesOrdenados.length === 0"
              class="h-8 px-2.5 bg-white hover:bg-rose-50 text-rose-700 border border-slate-200 hover:border-rose-200 rounded-lg text-xs font-semibold transition-colors cursor-pointer disabled:opacity-40"
              title="Quitar todos los números de orden para volver a numerar"
            >
              Limpiar
            </button>

            <!-- Exportar Excel -->
            <button
              type="button"
              @click="exportarExcel"
              :disabled="clientes.length === 0"
              class="h-8 px-2.5 bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer disabled:opacity-40"
              title="Exportar secuencia a Excel"
            >
              <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5M16.5 12L12 16.5m0 0L7.5 12m4.5 4.5V3" />
              </svg>
              <span>Excel</span>
            </button>

            <!-- Guardar en BD -->
            <button
              type="button"
              @click="guardarOrden"
              :disabled="guardando || !rutaSeleccionada || clientes.length === 0"
              class="h-8 px-3.5 rounded-lg text-xs font-bold flex items-center gap-1.5 transition-all shadow-xs cursor-pointer disabled:opacity-50"
              :class="hayCambiosSinGuardar
                ? 'bg-[#0071E3] hover:bg-blue-600 text-white ring-2 ring-blue-300/60'
                : 'bg-slate-900 hover:bg-slate-800 text-white'"
            >
              <span v-if="guardando" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
              <svg v-else class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
              </svg>
              <span>{{ guardando ? 'Guardando...' : (hayCambiosSinGuardar ? 'Guardar Orden *' : 'Guardar Orden') }}</span>
            </button>
          </div>
        </div>

        <!-- Fila de Resumen Compacto -->
        <div class="flex items-center justify-between gap-2 flex-wrap pt-1.5 border-t border-slate-100 text-[11px] font-mono">
          <div class="flex items-center gap-2 flex-wrap">
            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 font-bold border border-slate-200">
              Total: {{ clientes.length }}
            </span>
            <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold border border-emerald-200">
              Ordenados: {{ clientesOrdenados.length }}
            </span>
            <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 font-bold border border-amber-200">
              Sin orden: {{ clientesSinOrden.length }}
            </span>
            <span v-if="distanciaTotalKm > 0" class="px-2 py-0.5 rounded bg-sky-50 text-sky-800 font-bold border border-sky-200">
              Recorrido est.: {{ distanciaTotalKm.toFixed(2) }} km
            </span>
            <span v-if="ultimaActualizacion" class="text-[10px] text-slate-400">
              Último guardado: {{ ultimaActualizacion }}
            </span>
          </div>

          <!-- Switch Móvil Lista / Mapa -->
          <div class="flex md:hidden items-center bg-slate-100 p-0.5 rounded-lg border border-slate-200">
            <button
              type="button"
              @click="vistaMovil = 'mapa'"
              class="px-2.5 py-0.5 rounded text-[11px] font-semibold cursor-pointer"
              :class="vistaMovil === 'mapa' ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-500'"
            >
              Mapa
            </button>
            <button
              type="button"
              @click="vistaMovil = 'lista'"
              class="px-2.5 py-0.5 rounded text-[11px] font-semibold cursor-pointer"
              :class="vistaMovil === 'lista' ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-500'"
            >
              Lista ({{ clientes.length }})
            </button>
          </div>
        </div>
      </div>

      <!-- Split Screen: Lista Ordenable + Mapa Leaflet -->
      <div class="flex-1 flex flex-col md:flex-row min-h-0 overflow-hidden relative">
        <!-- Panel Lateral Izquierdo: Lista de Secuencia -->
        <aside
          class="w-full md:w-[400px] bg-white border-r border-slate-200 flex flex-col shrink-0 z-20"
          :class="vistaMovil === 'lista' ? 'flex flex-1 h-full min-h-0 md:flex-initial' : 'hidden md:flex'"
        >
          <!-- Buscador y Filtro Lista -->
          <div class="p-2.5 bg-slate-50 border-b border-slate-200 space-y-2 shrink-0">
            <div class="relative">
              <input
                v-model="busqueda"
                type="text"
                placeholder="Buscar por nombre, ID o clúster..."
                class="w-full h-8 pl-8 pr-3 bg-white border border-slate-200 rounded-lg text-xs text-slate-800 placeholder:text-slate-400 focus:outline-none focus:border-sky-500"
              />
              <svg class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
              </svg>
            </div>

            <div class="flex items-center justify-between gap-1 text-[11px]">
              <div class="inline-flex bg-slate-200/80 p-0.5 rounded-lg">
                <button
                  type="button"
                  @click="filtroLista = 'todos'"
                  class="px-2 py-0.5 rounded-md font-semibold cursor-pointer transition-all"
                  :class="filtroLista === 'todos' ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-600'"
                >
                  Todos ({{ clientes.length }})
                </button>
                <button
                  type="button"
                  @click="filtroLista = 'ordenados'"
                  class="px-2 py-0.5 rounded-md font-semibold cursor-pointer transition-all"
                  :class="filtroLista === 'ordenados' ? 'bg-white text-emerald-800 shadow-2xs font-bold' : 'text-slate-600'"
                >
                  Ordenados ({{ clientesOrdenados.length }})
                </button>
                <button
                  type="button"
                  @click="filtroLista = 'sin_orden'"
                  class="px-2 py-0.5 rounded-md font-semibold cursor-pointer transition-all"
                  :class="filtroLista === 'sin_orden' ? 'bg-white text-amber-800 shadow-2xs font-bold' : 'text-slate-600'"
                >
                  Sin orden ({{ clientesSinOrden.length }})
                </button>
              </div>
              <span class="text-[10px] text-slate-400 font-mono">Arrastra o edita #</span>
            </div>
          </div>

          <!-- Listado Scrollable -->
          <div class="flex-1 overflow-y-auto divide-y divide-slate-100 custom-scroll">
            <div v-if="!rutaSeleccionada" class="p-8 text-center text-xs text-slate-400">
              Selecciona una <strong>ruta</strong> y un <strong>día de visita</strong> para ordenar sus clientes.
            </div>
            <div v-else-if="cargando" class="p-8 text-center text-xs text-slate-400 animate-pulse font-mono">
              Cargando clientes de {{ formatRuta(rutaSeleccionada) }} ({{ diaSeleccionado }})...
            </div>
            <div v-else-if="clientesFiltradosLista.length === 0" class="p-8 text-center text-xs text-slate-400">
              No se encontraron clientes para los filtros actuales.
            </div>

            <div
              v-for="c in clientesFiltradosLista"
              :key="c.cliente_id"
              :draggable="c.orden_visita !== null"
              @dragstart="onDragStart(c, $event)"
              @dragover.prevent="onDragOver(c)"
              @dragleave="onDragLeave(c)"
              @drop.prevent="onDrop(c)"
              @click="enfocarClienteEnMapa(c)"
              class="p-2.5 hover:bg-slate-50 transition-colors cursor-pointer flex items-center gap-2 border-l-3"
              :class="[
                clienteActivoId === c.cliente_id ? 'bg-sky-50/70 border-sky-500' : 'border-transparent',
                dragOverId === c.cliente_id ? 'ring-2 ring-inset ring-sky-400 bg-sky-50' : ''
              ]"
            >
              <!-- Handle + Número editable -->
              <div class="flex items-center gap-1 shrink-0" @click.stop>
                <span
                  v-if="c.orden_visita !== null"
                  class="text-slate-300 hover:text-slate-500 cursor-grab active:cursor-grabbing select-none text-xs px-0.5"
                  title="Arrastrar para reordenar"
                >
                  ⋮⋮
                </span>
                <input
                  v-if="c.orden_visita !== null"
                  type="number"
                  min="1"
                  :max="clientesOrdenados.length"
                  :value="c.orden_visita"
                  @change="moverAOrdenManual(c, $event.target.value)"
                  class="w-11 h-7 text-center font-mono font-bold text-xs rounded-lg border focus:outline-none focus:ring-1 focus:ring-sky-500"
                  :class="c.orden_visita === 1
                    ? 'bg-emerald-50 border-emerald-300 text-emerald-800'
                    : (c.orden_visita === clientesOrdenados.length ? 'bg-slate-900 border-slate-900 text-white' : 'bg-sky-50 border-sky-200 text-sky-900')"
                  title="Editar número de orden directamente"
                />
                <button
                  v-else
                  type="button"
                  @click="asignarSiguienteOrden(c)"
                  class="h-7 px-2 rounded-lg bg-slate-100 hover:bg-sky-600 hover:text-white text-slate-600 font-mono font-bold text-[10.5px] border border-slate-200 transition-colors cursor-pointer"
                  title="Asignar siguiente número de orden"
                >
                  + #{{ clientesOrdenados.length + 1 }}
                </button>
              </div>

              <!-- Info del Cliente -->
              <div class="min-w-0 flex-1">
                <div class="flex items-center gap-1.5 min-w-0">
                  <span class="text-xs font-semibold text-slate-900 truncate" :title="c.nombre">
                    {{ c.nombre }}
                  </span>
                  <span
                    v-if="c.cluster_t"
                    class="shrink-0 px-1.5 py-0.2 rounded bg-purple-50 text-purple-900 border border-purple-200 text-[9px] font-bold font-mono"
                  >
                    {{ c.cluster_t }}
                  </span>
                </div>
                <p class="text-[10.5px] text-slate-500 truncate">{{ c.direccion }}</p>
                <div class="flex items-center gap-2 mt-0.5 text-[9.5px] font-mono text-slate-400">
                  <span>ID: {{ c.cliente_id }}</span>
                  <span>•</span>
                  <span :class="c.tiene_gps ? 'text-emerald-700 font-semibold' : 'text-rose-600 font-semibold'">
                    {{ c.tiene_gps ? 'GPS' : 'SIN GPS' }}
                  </span>
                </div>
              </div>

              <!-- Acciones rápidas subir/bajar/quitar -->
              <div v-if="c.orden_visita !== null" class="flex items-center gap-0.5 shrink-0" @click.stop>
                <button
                  type="button"
                  @click="moverPaso(c, -1)"
                  :disabled="c.orden_visita <= 1"
                  class="w-6 h-6 rounded hover:bg-slate-200 text-slate-500 hover:text-slate-900 flex items-center justify-center cursor-pointer disabled:opacity-25"
                  title="Subir una posición"
                >
                  ▲
                </button>
                <button
                  type="button"
                  @click="moverPaso(c, 1)"
                  :disabled="c.orden_visita >= clientesOrdenados.length"
                  class="w-6 h-6 rounded hover:bg-slate-200 text-slate-500 hover:text-slate-900 flex items-center justify-center cursor-pointer disabled:opacity-25"
                  title="Bajar una posición"
                >
                  ▼
                </button>
                <button
                  type="button"
                  @click="quitarOrden(c)"
                  class="w-6 h-6 rounded hover:bg-rose-100 text-slate-400 hover:text-rose-700 flex items-center justify-center cursor-pointer font-bold"
                  title="Quitar del orden"
                >
                  ×
                </button>
              </div>
            </div>
          </div>
        </aside>

        <!-- Panel Derecho: Mapa Leaflet -->
        <div
          class="flex-1 relative min-h-[350px] md:min-h-0 bg-slate-950"
          :class="vistaMovil === 'mapa' ? 'block h-full w-full' : 'hidden md:block'"
        >
          <div id="map-cronologico" class="absolute inset-0 w-full h-full z-10"></div>

          <!-- Controles Superiores Flotantes en el Mapa -->
          <div class="absolute top-3 left-3 z-30 flex items-center gap-2 flex-wrap">
            <!-- Capas base -->
            <div class="bg-white/95 backdrop-blur-md border border-slate-200/90 rounded-xl p-1 shadow-md flex items-center gap-1 text-xs">
              <button
                v-for="(layer, key) in mapsConfig.tileLayers"
                :key="key"
                type="button"
                @click="cambiarCapaMapa(key)"
                class="px-2.5 py-1 rounded-lg font-medium text-[11px] transition-all cursor-pointer"
                :class="capaActual === key ? 'bg-slate-900 text-white font-semibold shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
              >
                {{ layer.name }}
              </button>
            </div>

            <!-- Modo Clic en Mapa: Numerar vs Inspeccionar -->
            <div class="bg-white/95 backdrop-blur-md border border-slate-200/90 rounded-xl p-1 shadow-md flex items-center gap-1 text-[11px]">
              <span class="text-[10px] font-mono text-slate-400 px-1.5 font-bold">Clic mapa:</span>
              <button
                type="button"
                @click="modoClicMapa = 'numerar'"
                class="px-2.5 py-1 rounded-lg font-bold transition-all cursor-pointer"
                :class="modoClicMapa === 'numerar' ? 'bg-[#0071E3] text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                title="Al hacer clic en un punto sin orden le asigna el siguiente número; si ya tiene orden, lo quita"
              >
                Numerar (1, 2, 3...)
              </button>
              <button
                type="button"
                @click="modoClicMapa = 'inspeccionar'"
                class="px-2.5 py-1 rounded-lg font-bold transition-all cursor-pointer"
                :class="modoClicMapa === 'inspeccionar' ? 'bg-slate-900 text-white shadow-2xs' : 'text-slate-600 hover:text-slate-900'"
                title="Al hacer clic solo selecciona y muestra los datos del cliente sin modificar su orden"
              >
                Solo ver
              </button>
            </div>
          </div>

          <!-- Toast Flotante -->
          <div
            v-if="toastMensaje"
            class="absolute top-3 right-3 z-[99995] px-3.5 py-2 bg-slate-900 text-white border border-slate-700 rounded-lg shadow-xl text-xs font-semibold"
          >
            {{ toastMensaje }}
          </div>

          <!-- Leyenda Compacta -->
          <div class="absolute bottom-3 right-3 z-30 bg-white/95 backdrop-blur-md border border-slate-200/90 rounded-xl px-3 py-2 shadow-xl text-[10.5px] font-mono flex items-center gap-3">
            <span class="flex items-center gap-1.5">
              <span class="w-4 h-4 rounded-full bg-emerald-600 text-white text-[9px] font-bold flex items-center justify-center">1</span>
              <span class="text-slate-700">Inicio</span>
            </span>
            <span class="flex items-center gap-1.5">
              <span class="w-4 h-4 rounded-full bg-[#0071E3] text-white text-[9px] font-bold flex items-center justify-center">n</span>
              <span class="text-slate-700">En secuencia</span>
            </span>
            <span class="flex items-center gap-1.5">
              <span class="w-4 h-4 rounded-full bg-slate-900 text-white text-[9px] font-bold flex items-center justify-center">F</span>
              <span class="text-slate-700">Fin</span>
            </span>
            <span class="flex items-center gap-1.5">
              <span class="w-3 h-3 rounded-full bg-slate-400 border-2 border-white shadow-xs"></span>
              <span class="text-slate-500">Sin orden</span>
            </span>
          </div>
        </div>
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import axios from 'axios';
import L from 'leaflet';
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue';
import AuditoriaSaneamientoSubTabs from '@/Components/AuditoriaSaneamientoSubTabs.vue';
import { mapsConfig } from '@/Config/maps';
import { formatRuta, getDiaColor, getRutaColor, registerRutasCatalogo } from '@/Config/colors';
import { descargarExcelXlsx } from '@/Utils/exportExcel';

const props = defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  submoduloActivo: { type: String, default: 'cronologico' },
});

const diasSemana = [
  { key: 'LUNES', corto: 'LUN', label: 'LUNES', color: getDiaColor('LUNES') },
  { key: 'MARTES', corto: 'MAR', label: 'MARTES', color: getDiaColor('MARTES') },
  { key: 'MIERCOLES', corto: 'MIÉ', label: 'MIÉRCOLES', color: getDiaColor('MIERCOLES') },
  { key: 'JUEVES', corto: 'JUE', label: 'JUEVES', color: getDiaColor('JUEVES') },
  { key: 'VIERNES', corto: 'VIE', label: 'VIERNES', color: getDiaColor('VIERNES') },
  { key: 'SABADO', corto: 'SÁB', label: 'SÁBADO', color: getDiaColor('SABADO') },
  { key: 'DOMINGO', corto: 'DOM', label: 'DOMINGO', color: getDiaColor('DOMINGO') },
];

const canalSeleccionado = ref(props.canales?.includes('TDB') ? 'TDB' : (props.canales?.[0] || ''));
const rutaSeleccionada = ref('');
const diaSeleccionado = ref('LUNES');
const cargando = ref(false);
const guardando = ref(false);
const hayCambiosSinGuardar = ref(false);
const ultimaActualizacion = ref(null);
const toastMensaje = ref('');
const vistaMovil = ref('mapa');
const capaActual = ref(mapsConfig.defaultTileLayer || 'openStreetMap');
const modoClicMapa = ref('numerar'); // 'numerar' | 'inspeccionar'

const busqueda = ref('');
const filtroLista = ref('todos'); // 'todos' | 'ordenados' | 'sin_orden'
const clienteActivoId = ref(null);

const clientes = ref([]);
const fronteraRuta = ref(null);
const fronteraDia = ref(null);

// Drag & drop state
const draggedClienteId = ref(null);
const dragOverId = ref(null);

// Leaflet instances
let map = null;
let currentTileLayer = null;
let fronterasLayer = null;
let polylineLayer = null;
let markersLayer = null;
const markersMap = new Map();

const rutasFiltradas = computed(() => {
  const list = props.catalogo_rutas || [];
  if (!canalSeleccionado.value) return list;
  const target = canalSeleccionado.value.trim().toUpperCase();
  return list.filter(r => String(r.canal || '').trim().toUpperCase() === target);
});

const clientesOrdenados = computed(() => {
  return clientes.value
    .filter(c => c.orden_visita !== null && c.orden_visita > 0)
    .sort((a, b) => a.orden_visita - b.orden_visita);
});

const clientesSinOrden = computed(() => {
  return clientes.value
    .filter(c => c.orden_visita === null || c.orden_visita <= 0)
    .sort((a, b) => String(a.nombre || '').localeCompare(String(b.nombre || '')));
});

const clientesFiltradosLista = computed(() => {
  let list;
  if (filtroLista.value === 'ordenados') {
    list = clientesOrdenados.value;
  } else if (filtroLista.value === 'sin_orden') {
    list = clientesSinOrden.value;
  } else {
    list = [...clientesOrdenados.value, ...clientesSinOrden.value];
  }

  const q = busqueda.value.trim().toLowerCase();
  if (!q) return list;
  return list.filter(c =>
    String(c.nombre || '').toLowerCase().includes(q) ||
    String(c.cliente_id || '').includes(q) ||
    String(c.cluster_t || '').toLowerCase().includes(q) ||
    String(c.direccion || '').toLowerCase().includes(q)
  );
});

const distanciaTotalKm = computed(() => {
  const pts = clientesOrdenados.value.filter(c => c.tiene_gps);
  if (pts.length < 2) return 0;
  let total = 0;
  for (let i = 1; i < pts.length; i++) {
    total += haversineKm(pts[i - 1].latitud, pts[i - 1].longitud, pts[i].latitud, pts[i].longitud);
  }
  return total;
});

function haversineKm(lat1, lon1, lat2, lon2) {
  const R = 6371;
  const toRad = d => (d * Math.PI) / 180;
  const dLat = toRad(lat2 - lat1);
  const dLon = toRad(lon2 - lon1);
  const a =
    Math.sin(dLat / 2) ** 2 +
    Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

function mostrarToast(msg) {
  toastMensaje.value = msg;
  setTimeout(() => {
    if (toastMensaje.value === msg) toastMensaje.value = '';
  }, 4000);
}

function onCanalChange() {
  const disponibles = rutasFiltradas.value;
  if (disponibles.length > 0 && !disponibles.some(r => r.ruta === rutaSeleccionada.value)) {
    rutaSeleccionada.value = disponibles[0].ruta;
    cargarDatos();
  }
}

function seleccionarDia(diaKey) {
  if (diaSeleccionado.value === diaKey) return;
  diaSeleccionado.value = diaKey;
  if (rutaSeleccionada.value) {
    cargarDatos();
  }
}

function renormalizarSecuencia() {
  const ordenados = clientes.value
    .filter(c => c.orden_visita !== null && c.orden_visita > 0)
    .sort((a, b) => a.orden_visita - b.orden_visita);
  ordenados.forEach((c, idx) => {
    c.orden_visita = idx + 1;
  });
}

function asignarSiguienteOrden(c) {
  if (!c) return;
  const nextOrd = clientesOrdenados.value.length + 1;
  c.orden_visita = nextOrd;
  hayCambiosSinGuardar.value = true;
  clienteActivoId.value = c.cliente_id;
  renderizarMapa(true);
}

function quitarOrden(c) {
  if (!c) return;
  c.orden_visita = null;
  renormalizarSecuencia();
  hayCambiosSinGuardar.value = true;
  renderizarMapa(true);
}

function moverPaso(c, delta) {
  if (!c || c.orden_visita === null) return;
  const ordenados = [...clientesOrdenados.value];
  const idx = ordenados.findIndex(item => item.cliente_id === c.cliente_id);
  const targetIdx = idx + delta;
  if (idx < 0 || targetIdx < 0 || targetIdx >= ordenados.length) return;
  const [moved] = ordenados.splice(idx, 1);
  ordenados.splice(targetIdx, 0, moved);
  ordenados.forEach((item, i) => {
    item.orden_visita = i + 1;
  });
  hayCambiosSinGuardar.value = true;
  renderizarMapa(true);
}

function moverAOrdenManual(c, valorRaw) {
  const n = parseInt(valorRaw, 10);
  if (isNaN(n) || n < 1) {
    quitarOrden(c);
    return;
  }
  const ordenados = [...clientesOrdenados.value];
  const idx = ordenados.findIndex(item => item.cliente_id === c.cliente_id);
  if (idx < 0) return;
  const targetIdx = Math.max(0, Math.min(ordenados.length - 1, n - 1));
  const [moved] = ordenados.splice(idx, 1);
  ordenados.splice(targetIdx, 0, moved);
  ordenados.forEach((item, i) => {
    item.orden_visita = i + 1;
  });
  hayCambiosSinGuardar.value = true;
  renderizarMapa(true);
}

function onDragStart(c, event) {
  if (c.orden_visita === null) return;
  draggedClienteId.value = c.cliente_id;
  if (event?.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move';
  }
}

function onDragOver(c) {
  if (draggedClienteId.value && draggedClienteId.value !== c.cliente_id && c.orden_visita !== null) {
    dragOverId.value = c.cliente_id;
  }
}

function onDragLeave(c) {
  if (dragOverId.value === c.cliente_id) {
    dragOverId.value = null;
  }
}

function onDrop(targetCli) {
  const fromId = draggedClienteId.value;
  draggedClienteId.value = null;
  dragOverId.value = null;
  if (!fromId || fromId === targetCli.cliente_id || targetCli.orden_visita === null) return;

  const ordenados = [...clientesOrdenados.value];
  const fromIdx = ordenados.findIndex(i => i.cliente_id === fromId);
  const toIdx = ordenados.findIndex(i => i.cliente_id === targetCli.cliente_id);
  if (fromIdx < 0 || toIdx < 0) return;

  const [moved] = ordenados.splice(fromIdx, 1);
  ordenados.splice(toIdx, 0, moved);
  ordenados.forEach((item, i) => {
    item.orden_visita = i + 1;
  });
  hayCambiosSinGuardar.value = true;
  renderizarMapa(true);
}

function autoOrdenarPorCercania() {
  if (clientes.value.length === 0) return;
  const conGps = clientes.value.filter(c => c.tiene_gps);
  const sinGps = clientes.value.filter(c => !c.tiene_gps);

  if (conGps.length === 0) {
    clientes.value.forEach((c, idx) => {
      c.orden_visita = idx + 1;
    });
    hayCambiosSinGuardar.value = true;
    renderizarMapa(true);
    mostrarToast('Sin coordenadas GPS; se asignó orden alfabético.');
    return;
  }

  // Si el usuario ya marcó un cliente como #1 con GPS, partimos desde ese punto
  let inicio = conGps.find(c => c.orden_visita === 1);
  if (!inicio) {
    // Punto inicial: el más al norte-oeste (latitud mayor)
    inicio = [...conGps].sort((a, b) => b.latitud - a.latitud || a.longitud - b.longitud)[0];
  }

  const pendientes = new Map(conGps.map(c => [c.cliente_id, c]));
  const secuencia = [];
  let actual = inicio;
  pendientes.delete(actual.cliente_id);
  secuencia.push(actual);

  while (pendientes.size > 0) {
    let masCercano = null;
    let minDist = Infinity;
    for (const cand of pendientes.values()) {
      const d = haversineKm(actual.latitud, actual.longitud, cand.latitud, cand.longitud);
      if (d < minDist) {
        minDist = d;
        masCercano = cand;
      }
    }
    if (!masCercano) break;
    pendientes.delete(masCercano.cliente_id);
    secuencia.push(masCercano);
    actual = masCercano;
  }

  // Agregar al final los sin GPS (si hubiera)
  const finalList = [...secuencia, ...sinGps];
  finalList.forEach((c, idx) => {
    c.orden_visita = idx + 1;
  });

  hayCambiosSinGuardar.value = true;
  renderizarMapa(true);
  mostrarToast(`Secuencia sugerida por cercanía (${secuencia.length} puntos GPS). Revisa y presiona Guardar Orden.`);
}

function limpiarOrden() {
  if (!confirm('¿Quitar el orden de todos los clientes de esta vista? (Se aplicará en BD al presionar Guardar Orden)')) return;
  clientes.value.forEach(c => {
    c.orden_visita = null;
  });
  hayCambiosSinGuardar.value = true;
  renderizarMapa(true);
}

async function cargarDatos() {
  if (!rutaSeleccionada.value) return;
  cargando.value = true;
  try {
    const url = typeof route === 'function'
      ? route('supervisor.saneamiento.cronologico.data')
      : '/supervisor/saneamiento/cronologico/data';
    const res = await axios.post(url, {
      ruta: rutaSeleccionada.value,
      dia: diaSeleccionado.value,
    });
    clientes.value = (res.data?.clientes || []).map(c => ({ ...c }));
    fronteraRuta.value = res.data?.frontera_ruta || null;
    fronteraDia.value = res.data?.frontera_dia || null;
    ultimaActualizacion.value = res.data?.resumen?.ultima_actualizacion || null;
    hayCambiosSinGuardar.value = false;
    clienteActivoId.value = null;
    renderizarMapa(false);
  } catch (err) {
    console.error('Error al cargar ruteo cronológico:', err);
    mostrarToast('Error al cargar datos de la ruta.');
  } finally {
    cargando.value = false;
  }
}

async function guardarOrden() {
  if (!rutaSeleccionada.value || guardando.value) return;
  guardando.value = true;
  try {
    const secuencia = clientesOrdenados.value.map((c, idx) => ({
      cliente_id: c.cliente_id,
      orden: idx + 1,
    }));
    const url = typeof route === 'function'
      ? route('supervisor.saneamiento.cronologico.guardar')
      : '/supervisor/saneamiento/cronologico/guardar';
    const res = await axios.post(url, {
      ruta: rutaSeleccionada.value,
      dia: diaSeleccionado.value,
      secuencia,
    });
    if (res.data?.success) {
      hayCambiosSinGuardar.value = false;
      mostrarToast(res.data.message || 'Orden cronológico guardado exitosamente.');
      await cargarDatos();
    }
  } catch (err) {
    console.error('Error al guardar ruteo cronológico:', err);
    alert('Error al guardar orden: ' + (err.response?.data?.message || err.message));
  } finally {
    guardando.value = false;
  }
}

function exportarExcel() {
  const lista = [...clientesOrdenados.value, ...clientesSinOrden.value];
  if (lista.length === 0) return;

  const rows = [
    ['Orden Visita', 'Código Cliente', 'Cliente', 'Clúster', 'Dirección', 'Ruta', 'Día', 'Latitud', 'Longitud'],
    ...lista.map(c => [
      c.orden_visita ?? '',
      c.cliente_id,
      c.nombre,
      c.cluster_t || '',
      c.direccion || '',
      rutaSeleccionada.value,
      diaSeleccionado.value,
      c.tiene_gps ? c.latitud : '',
      c.tiene_gps ? c.longitud : '',
    ]),
  ];

  descargarExcelXlsx(rows, `ruteo_cronologico_${rutaSeleccionada.value}_${diaSeleccionado.value}.xlsx`, 'Ruteo Cronologico');
}

// ── MAPA LEAFLET ──

function cambiarCapaMapa(nombreCapa) {
  if (!map || !mapsConfig.tileLayers[nombreCapa]) return;
  capaActual.value = nombreCapa;
  if (currentTileLayer) {
    map.removeLayer(currentTileLayer);
  }
  const layerConf = mapsConfig.tileLayers[nombreCapa];
  currentTileLayer = L.tileLayer(layerConf.url, {
    maxZoom: layerConf.maxZoom || 19,
    subdomains: layerConf.subdomains || 'abc',
    attribution: layerConf.attribution,
  }).addTo(map);
}

function initMap() {
  const container = document.getElementById('map-cronologico');
  if (!container) return;
  if (map) {
    map.remove();
    map = null;
  }
  if (container._leaflet_id) {
    container._leaflet_id = null;
  }

  const loc = mapsConfig.defaultLocation;
  map = L.map('map-cronologico', { zoomControl: false }).setView([loc.lat, loc.lng], loc.zoom);
  L.control.zoom({ position: 'topright' }).addTo(map);
  cambiarCapaMapa(capaActual.value);

  fronterasLayer = L.featureGroup().addTo(map);
  polylineLayer = L.featureGroup().addTo(map);
  markersLayer = L.featureGroup().addTo(map);

  setTimeout(() => {
    if (map) map.invalidateSize();
  }, 200);
}

function escapeHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

function renderizarMapa(mantenerVista = false) {
  if (!map) return;

  fronterasLayer.clearLayers();
  polylineLayer.clearLayers();
  markersLayer.clearLayers();
  markersMap.clear();

  const bounds = [];

  // Polígono de ruta y día (contexto suave)
  if (fronteraRuta.value?.geojson) {
    const colorRuta = getRutaColor(rutaSeleccionada.value);
    const layer = L.geoJSON(fronteraRuta.value.geojson, {
      style: { color: colorRuta, weight: 3, opacity: 0.7, fill: false },
    }).addTo(fronterasLayer);
    bounds.push(layer.getBounds());
  }
  if (fronteraDia.value?.geojson) {
    const colorDia = getDiaColor(diaSeleccionado.value);
    const layer = L.geoJSON(fronteraDia.value.geojson, {
      style: { color: colorDia, weight: 2, dashArray: '4, 4', opacity: 0.8, fillColor: colorDia, fillOpacity: 0.05 },
    }).addTo(fronterasLayer);
    bounds.push(layer.getBounds());
  }

  // Polilínea de secuencia 1 -> 2 -> 3 ...
  const ordenadosGps = clientesOrdenados.value.filter(c => c.tiene_gps);
  if (ordenadosGps.length >= 2) {
    const latlngs = ordenadosGps.map(c => [c.latitud, c.longitud]);
    L.polyline(latlngs, {
      color: '#0071E3',
      weight: 3.5,
      opacity: 0.85,
      dashArray: '8, 6',
    }).addTo(polylineLayer);
  }

  const totalOrd = clientesOrdenados.value.length;

  clientes.value.forEach(c => {
    if (!c.tiene_gps) return;

    const tieneOrden = c.orden_visita !== null && c.orden_visita > 0;
    const esInicio = tieneOrden && c.orden_visita === 1;
    const esFin = tieneOrden && c.orden_visita === totalOrd && totalOrd > 1;
    const esActivo = clienteActivoId.value === c.cliente_id;

    let marker;
    if (tieneOrden) {
      const bg = esInicio ? '#059669' : (esFin ? '#0F172A' : '#0071E3');
      const ring = esActivo ? 'box-shadow: 0 0 0 4px rgba(56,189,248,0.65);' : 'box-shadow: 0 2px 6px rgba(15,23,42,0.45);';
      const icon = L.divIcon({
        className: 'crono-num-icon',
        html: `<div style="width: 24px; height: 24px; border-radius: 9999px; background: ${bg}; color: #ffffff; border: 2px solid #ffffff; font-family: ui-monospace, monospace; font-size: 10.5px; font-weight: 800; display: flex; align-items: center; justify-content: center; ${ring}">${c.orden_visita}</div>`,
        iconSize: [24, 24],
        iconAnchor: [12, 12],
      });
      marker = L.marker([c.latitud, c.longitud], { icon, zIndexOffset: 500 + (esActivo ? 200 : 0) });
    } else {
      marker = L.circleMarker([c.latitud, c.longitud], {
        radius: esActivo ? 8 : 6.5,
        fillColor: '#64748B',
        color: esActivo ? '#38BDF8' : '#FFFFFF',
        weight: esActivo ? 3 : 2,
        opacity: 1,
        fillOpacity: 0.9,
      });
    }

    marker.bindTooltip(`
      <div style="font-size: 11px; line-height: 1.35;">
        <div style="font-weight: 700; color: #0F172A;">
          ${tieneOrden ? `<span style="color:#0071E3;">#${c.orden_visita}</span> ` : ''}${escapeHtml(c.nombre)}
          ${c.cluster_t ? `<span style="font-size:9px; padding:1px 4px; border-radius:3px; background:#FAF5FF; color:#581C87; border:1px solid #E9D5FF; margin-left:4px;">${escapeHtml(c.cluster_t)}</span>` : ''}
        </div>
        <div style="color: #64748B; font-size: 10px;">${escapeHtml(c.direccion)}</div>
        <div style="font-family: monospace; font-size: 9.5px; color: #475569; margin-top: 2px;">
          ID: ${c.cliente_id} • ${modoClicMapa.value === 'numerar' ? (tieneOrden ? 'Clic para quitar orden' : 'Clic para asignar #' + (totalOrd + 1)) : 'Solo lectura'}
        </div>
      </div>
    `, { direction: 'top', offset: [0, -10], opacity: 0.96 });

    marker.on('click', () => {
      clienteActivoId.value = c.cliente_id;
      if (modoClicMapa.value === 'numerar') {
        if (c.orden_visita !== null && c.orden_visita > 0) {
          quitarOrden(c);
        } else {
          asignarSiguienteOrden(c);
        }
      } else {
        renderizarMapa(true);
      }
    });

    marker.addTo(markersLayer);
    markersMap.set(c.cliente_id, marker);
    bounds.push(L.latLng(c.latitud, c.longitud));
  });

  if (!mantenerVista && bounds.length > 0) {
    try {
      const grp = L.featureGroup([fronterasLayer, markersLayer]).getBounds();
      if (grp.isValid()) {
        map.fitBounds(grp, { padding: [35, 35], maxZoom: 16 });
      }
    } catch {
      // Fallback
    }
  }
}

function enfocarClienteEnMapa(c) {
  clienteActivoId.value = c.cliente_id;
  if (map && c.tiene_gps) {
    vistaMovil.value = 'mapa';
    nextTick(() => {
      map.invalidateSize();
      map.setView([c.latitud, c.longitud], Math.max(map.getZoom(), 16), { animate: true });
      const m = markersMap.get(c.cliente_id);
      if (m) m.openTooltip();
    });
  }
}

watch(vistaMovil, (val) => {
  if (val === 'mapa') {
    nextTick(() => {
      if (map) map.invalidateSize();
    });
  }
});

onMounted(() => {
  registerRutasCatalogo(props.catalogo_rutas);
  if (rutasFiltradas.value.length > 0) {
    rutaSeleccionada.value = rutasFiltradas.value[0].ruta;
  }
  nextTick(() => {
    initMap();
    if (rutaSeleccionada.value) {
      cargarDatos();
    }
  });
});

onUnmounted(() => {
  if (map) {
    map.remove();
    map = null;
  }
});
</script>

<style scoped>
.custom-scroll::-webkit-scrollbar {
  width: 6px;
  height: 6px;
}
.custom-scroll::-webkit-scrollbar-thumb {
  background-color: rgba(100, 116, 139, 0.3);
  border-radius: 9999px;
}
.custom-scroll::-webkit-scrollbar-track {
  background: transparent;
}
</style>
