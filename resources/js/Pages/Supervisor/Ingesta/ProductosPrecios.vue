<template>
  <SupervisorLayout title="Productos y Precios">
    <div class="space-y-4 max-w-7xl mx-auto pb-10 font-sans">
      <!-- Encabezado idéntico al resto de vistas de Ingesta -->
      <div class="apple-glass-card rounded-[18px] p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-sm border border-black/[0.04]">
        <div class="flex items-center gap-3">
          <Link
            :href="route('supervisor.ingesta.index')"
            class="px-2.5 py-1 text-[11px] font-semibold rounded-[10px] apple-control-pill text-[#6E6E73] hover:text-[#1D1D1F] transition-all flex items-center gap-1 cursor-pointer shrink-0"
          >
            &larr; Volver
          </Link>
          <div>
            <h1 class="text-[17px] font-bold text-[#1D1D1F] tracking-tight flex items-center gap-2 flex-wrap">
              <span>Productos y Precios</span>
              <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-black/[0.05] text-[#6E6E73] border border-black/[0.08]">
                dim_productos
              </span>
            </h1>
            <p class="text-[11px] text-[#86868B] mt-0.5">
              Carga del catálogo maestro ERP y gestión de precio lista y precio de marcaje por producto unificado.
            </p>
          </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <button
            v-if="cantidadPendientes > 0"
            type="button"
            @click="guardarTodosPendientes"
            :disabled="guardandoLote"
            class="px-3 py-1.5 text-[11px] font-bold rounded-[10px] bg-[#0071E3] text-white hover:bg-[#0077ED] transition-all cursor-pointer disabled:opacity-60 flex items-center gap-1.5"
          >
            <span v-if="guardandoLote" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
            <span>Guardar cambios ({{ cantidadPendientes }})</span>
          </button>

          <button
            type="button"
            @click="mostrarSubida = !mostrarSubida"
            class="px-3 py-1.5 text-[11px] font-semibold rounded-[10px] apple-control-pill text-[#0071E3] hover:border-[#0071E3]/40 transition-all flex items-center gap-1.5 cursor-pointer"
          >
            <span>{{ mostrarSubida ? 'Ocultar Carga ERP' : 'Cargar Archivo ERP' }}</span>
          </button>
        </div>
      </div>

      <!-- DropZone idéntico a Upload.vue -->
      <div v-if="mostrarSubida" class="space-y-3">
        <DropZone
          ref="dropZoneRef"
          :cargando="subiendo"
          @archivo-listo="ejecutarIngesta"
        />

        <!-- Alerta de Error con Diagnóstico -->
        <div
          v-if="errorCarga"
          class="p-4 rounded-[14px] bg-red-50 text-red-700 border border-red-200 text-[11px] font-semibold flex items-start justify-between gap-3 shadow-sm"
        >
          <div>
            <div class="font-bold text-[12px] mb-0.5">Discrepancia o Error en Ingesta:</div>
            <div class="leading-relaxed">{{ errorCarga }}</div>
          </div>
          <button
            type="button"
            @click="errorCarga = null"
            class="text-red-700 hover:opacity-70 cursor-pointer p-0.5"
            title="Cerrar alerta"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <!-- Resultados y Métricas de Ingesta Exitosa (mismo estilo 5-cards que Upload.vue) -->
        <div v-if="resultadoCarga" class="space-y-3 font-num">
          <div class="p-3.5 rounded-[14px] bg-emerald-50 text-emerald-800 border border-emerald-200 text-[11px] font-semibold flex items-center justify-between shadow-sm">
            <div>
              <span class="font-bold text-[12px]">Catálogo dim_productos procesado exitosamente</span>
              <span v-if="resultadoCarga.archivo" class="ml-1.5 text-[10px] opacity-90">
                · {{ resultadoCarga.archivo }}
              </span>
            </div>
            <button
              type="button"
              @click="mostrarSubida = false"
              class="text-[11px] underline font-bold hover:opacity-80 text-emerald-900 cursor-pointer"
            >
              Ocultar panel
            </button>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
            <div class="apple-glass-card rounded-[14px] p-3">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider block">Leídas</span>
              <div class="text-[19px] font-bold text-[#1D1D1F] mt-0.5 font-num">{{ formatNum(resultadoCarga.filas_leidas) }}</div>
            </div>
            <div class="apple-glass-card rounded-[14px] p-3">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider block">Nuevas</span>
              <div class="text-[19px] font-bold text-emerald-700 mt-0.5 font-num">{{ formatNum(resultadoCarga.nuevos) }}</div>
            </div>
            <div class="apple-glass-card rounded-[14px] p-3">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider block">Actualizadas</span>
              <div class="text-[19px] font-bold text-amber-600 mt-0.5 font-num">{{ formatNum(resultadoCarga.modificados) }}</div>
            </div>
            <div class="apple-glass-card rounded-[14px] p-3">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider block">Unificados</span>
              <div class="text-[19px] font-bold text-[#0071E3] mt-0.5 font-num">{{ formatNum(resultadoCarga.productos_unificados) }}</div>
            </div>
            <div class="apple-glass-card rounded-[14px] p-3">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider block">Activos</span>
              <div class="text-[19px] font-bold text-emerald-700 mt-0.5 font-num">{{ formatNum(resultadoCarga.activos) }}</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Barra de Filtros de Productos y Precios -->
      <div class="apple-glass-card rounded-[16px] p-2.5 sm:p-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
          <!-- Estado Activo (por defecto Solo Activos) -->
          <div class="inline-flex apple-segmented p-0.5 rounded-[10px] text-[11px]">
            <button
              type="button"
              @click="cambiarEstado('activos')"
              class="px-2.5 py-1 rounded-[8px] font-semibold transition-all cursor-pointer"
              :class="filtros.estado === 'activos' ? 'glass-active-pill font-bold' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              Activos ({{ resumen.activos }})
            </button>
            <button
              type="button"
              @click="cambiarEstado('inactivos')"
              class="px-2.5 py-1 rounded-[8px] font-semibold transition-all cursor-pointer"
              :class="filtros.estado === 'inactivos' ? 'glass-active-pill font-bold' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              Inactivos ({{ resumen.inactivos }})
            </button>
            <button
              type="button"
              @click="cambiarEstado('todos')"
              class="px-2.5 py-1 rounded-[8px] font-semibold transition-all cursor-pointer"
              :class="filtros.estado === 'todos' ? 'glass-active-pill font-bold' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              Todos
            </button>
          </div>

          <!-- Categoría -->
          <div class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px]">
            <span class="text-[9.5px] font-bold uppercase text-[#86868B]">Cat:</span>
            <select
              v-model="filtros.categoria"
              @change="cargarProductos"
              class="bg-transparent text-[11px] font-semibold text-[#1D1D1F] focus:outline-none cursor-pointer max-w-[160px]"
            >
              <option value="">Todas</option>
              <option v-for="c in categorias" :key="c" :value="c">{{ c }}</option>
            </select>
          </div>

          <!-- Filtro Precio -->
          <div class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px]">
            <span class="text-[9.5px] font-bold uppercase text-[#86868B]">Precio:</span>
            <select
              v-model="filtros.precio_filtro"
              @change="cargarProductos"
              class="bg-transparent text-[11px] font-semibold text-[#1D1D1F] focus:outline-none cursor-pointer"
            >
              <option value="todos">Todos</option>
              <option value="sin_precio">Sin precio ({{ resumen.sin_precio }})</option>
              <option value="con_precio">Con precio ({{ resumen.con_precio }})</option>
            </select>
          </div>

          <!-- Buscador -->
          <div class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1">
            <svg class="w-3.5 h-3.5 text-[#86868B] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
              v-model="filtros.search"
              @input="debounceBuscar"
              type="text"
              placeholder="Buscar producto, código o barra..."
              class="bg-transparent text-[11px] text-[#1D1D1F] placeholder-[#86868B] focus:outline-none w-40 sm:w-56"
            />
          </div>
        </div>

        <span class="text-[10.5px] font-mono text-[#6E6E73]">
          <strong class="text-[#1D1D1F]">{{ items.length }}</strong> productos unificados
        </span>
      </div>

      <!-- Toast de Notificación -->
      <div
        v-if="toast.visible"
        class="fixed bottom-5 right-5 z-[999] px-4 py-2.5 rounded-[12px] shadow-lg text-xs font-semibold border backdrop-blur-md"
        :class="toast.tipo === 'error'
          ? 'bg-red-50/95 border-red-200 text-red-800'
          : 'bg-emerald-50/95 border-emerald-200 text-emerald-900'"
      >
        {{ toast.mensaje }}
      </div>

      <!-- Tabla Unificada de Productos y Precios -->
      <section class="apple-glass-card rounded-[18px] shadow-sm overflow-hidden border border-black/[0.04]">
        <div class="px-4 py-3 border-b border-black/[0.06] flex items-center justify-between">
          <div>
            <h3 class="text-[13px] font-bold text-[#1D1D1F]">Lista de Precios Unificada</h3>
            <p class="text-[10px] text-[#86868B]">Los precios se aplican por nombre unificado a todos los códigos ERP que correspondan al mismo producto</p>
          </div>
          <span class="text-[10px] font-semibold text-[#86868B] font-num bg-black/[0.04] px-2 py-0.5 rounded-full border border-black/[0.05]">
            {{ resumen.total_catalogo_codigos }} códigos en catálogo
          </span>
        </div>

        <div class="overflow-x-auto max-h-[calc(100vh-270px)] overflow-y-auto custom-scroll">
          <table class="w-full text-left border-separate border-spacing-0 text-[11.5px]">
            <thead class="sticky top-0 z-20 text-[9.5px] uppercase tracking-wider font-bold text-[#6E6E73]">
              <tr>
                <th class="py-2.5 px-3.5 border-b border-black/[0.06] min-w-[260px]">Producto Unificado</th>
                <th class="py-2.5 px-2.5 border-b border-black/[0.06] min-w-[140px]">Categoría</th>
                <th class="py-2.5 px-2 border-b border-black/[0.06] text-center w-20">Estado</th>
                <th class="py-2.5 px-2.5 border-b border-black/[0.06] text-right w-36">Precio Lista (Bs)</th>
                <th class="py-2.5 px-2.5 border-b border-black/[0.06] text-right w-36">Precio Marcaje (Bs)</th>
                <th class="py-2.5 px-2 border-b border-black/[0.06] text-right w-24">Margen PDV</th>
                <th class="py-2.5 px-3.5 border-b border-black/[0.06] text-right w-24">Acción</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.05]">
              <tr v-if="cargando">
                <td colspan="7" class="py-10 text-center text-xs text-[#6E6E73] font-mono">
                  Cargando catálogo de productos...
                </td>
              </tr>
              <tr v-else-if="items.length === 0">
                <td colspan="7" class="py-12 text-center space-y-1.5">
                  <div class="text-xs font-semibold text-[#1D1D1F]">
                    No hay productos para los filtros seleccionados.
                  </div>
                  <div class="text-[11px] text-[#6E6E73]">
                    Arrastra tu archivo ERP en la zona de carga superior para poblar dim_productos.
                  </div>
                </td>
              </tr>

              <template v-for="item in items" :key="item.producto_norm">
                <tr class="transition-colors" :class="esEditado(item.producto_norm) ? 'bg-[#0071E3]/[0.05]' : ''">
                  <td class="py-2 px-3.5 align-middle border-b border-black/[0.04]">
                    <div class="font-semibold text-[#1D1D1F] leading-snug">
                      {{ item.producto }}
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                      <button
                        type="button"
                        @click="toggleCodigos(item.producto_norm)"
                        class="inline-flex items-center gap-1 text-[10px] font-mono font-semibold px-1.5 py-0.2 rounded-md border transition-colors cursor-pointer"
                        :class="item.total_codigos > 1
                          ? 'bg-[#0071E3]/10 text-[#0071E3] border-[#0071E3]/25 hover:bg-[#0071E3]/20'
                          : 'bg-white/60 text-[#6E6E73] border-black/[0.08] hover:text-[#1D1D1F]'"
                      >
                        <span>{{ item.total_codigos }} {{ item.total_codigos === 1 ? 'código' : 'códigos' }}</span>
                        <span>{{ expandidos[item.producto_norm] ? '▴' : '▾' }}</span>
                      </button>
                      <span v-if="item.precio_updated_at" class="text-[9.5px] font-mono text-[#86868B]">
                        Act: {{ item.precio_updated_at }}
                      </span>
                    </div>
                  </td>

                  <td class="py-2 px-2.5 align-middle border-b border-black/[0.04]">
                    <div class="text-[11px] font-medium text-[#1D1D1F] truncate max-w-[165px]" :title="item.categoria">
                      {{ item.categoria }}
                    </div>
                    <div v-if="item.proveedor" class="text-[9.5px] text-[#86868B] truncate max-w-[165px]">
                      {{ item.proveedor }}
                    </div>
                  </td>

                  <td class="py-2 px-2 text-center align-middle border-b border-black/[0.04]">
                    <span
                      class="inline-flex px-2 py-0.5 rounded-full text-[9.5px] font-bold font-mono"
                      :class="item.tiene_activo
                        ? 'bg-emerald-500/12 text-emerald-700 border border-emerald-500/25'
                        : 'bg-slate-200/70 text-slate-600 border border-slate-300/70'"
                    >
                      {{ item.tiene_activo ? 'ACTIVO' : 'INACTIVO' }}
                    </span>
                  </td>

                  <td class="py-2 px-2.5 text-right align-middle border-b border-black/[0.04]">
                    <input
                      type="number"
                      step="0.01"
                      min="0"
                      v-model="borradores[item.producto_norm].precio_lista"
                      @keyup.enter="guardarFila(item)"
                      placeholder="0.00"
                      class="w-28 text-right font-num font-semibold text-xs px-2 py-1 rounded-[8px] bg-white/75 border border-black/[0.12] text-[#1D1D1F] focus:outline-none"
                    />
                  </td>

                  <td class="py-2 px-2.5 text-right align-middle border-b border-black/[0.04]">
                    <input
                      type="number"
                      step="0.01"
                      min="0"
                      v-model="borradores[item.producto_norm].precio_marcaje"
                      @keyup.enter="guardarFila(item)"
                      placeholder="0.00"
                      class="w-28 text-right font-num font-semibold text-xs px-2 py-1 rounded-[8px] bg-white/75 border border-black/[0.12] text-[#1D1D1F] focus:outline-none"
                    />
                  </td>

                  <td class="py-2 px-2 text-right align-middle font-num text-[11px] border-b border-black/[0.04]">
                    <span
                      v-if="calcularMargen(item.producto_norm) !== null"
                      class="font-bold px-1.5 py-0.5 rounded-md"
                      :class="calcularMargen(item.producto_norm) >= 0
                        ? 'text-emerald-700 bg-emerald-500/10'
                        : 'text-rose-700 bg-rose-500/10'"
                    >
                      {{ calcularMargen(item.producto_norm).toFixed(1) }}%
                    </span>
                    <span v-else class="text-[#86868B]">-</span>
                  </td>

                  <td class="py-2 px-3.5 text-right align-middle border-b border-black/[0.04]">
                    <button
                      type="button"
                      @click="guardarFila(item)"
                      :disabled="guardandoFila[item.producto_norm] || !esEditado(item.producto_norm)"
                      class="px-2.5 py-1 rounded-[8px] text-[11px] font-semibold transition-all cursor-pointer disabled:opacity-40 disabled:cursor-default"
                      :class="esEditado(item.producto_norm)
                        ? 'bg-[#0071E3] text-white hover:bg-[#0077ED]'
                        : 'apple-control-pill text-[#6E6E73]'"
                    >
                      {{ guardandoFila[item.producto_norm] ? '...' : 'Guardar' }}
                    </button>
                  </td>
                </tr>

                <tr v-if="expandidos[item.producto_norm]" class="bg-white/35">
                  <td colspan="7" class="px-4 py-2.5 border-b border-black/[0.06]">
                    <div class="text-[10px] font-bold uppercase tracking-wider text-[#6E6E73] mb-1.5 font-mono">
                      Códigos ERP unificados bajo "{{ item.producto }}"
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-1.5">
                      <div
                        v-for="c in item.codigos"
                        :key="c.id_producto"
                        class="px-2.5 py-1.5 rounded-[10px] bg-white/70 border border-white/90 text-[10.5px] flex items-center justify-between gap-2"
                      >
                        <div class="min-w-0">
                          <div class="font-mono font-bold text-[#1D1D1F] truncate">
                            ID {{ c.id_producto }} · {{ c.codigo || 'S/C' }}
                          </div>
                          <div class="text-[10px] text-[#6E6E73] truncate" :title="c.descripcion">
                            {{ c.descripcion }}
                          </div>
                          <div v-if="c.codigo_barra" class="text-[9.5px] font-mono text-[#86868B]">
                            EAN: {{ c.codigo_barra }} · Conv: {{ c.conversion }}
                          </div>
                        </div>
                        <span
                          class="text-[9px] font-mono font-bold px-1.5 py-0.5 rounded shrink-0"
                          :class="c.activo === 'SI' ? 'bg-emerald-500/12 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                        >
                          {{ c.activo === 'SI' ? 'SI' : 'NO' }}
                        </span>
                      </div>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import DropZone from './Components/DropZone.vue'

const props = defineProps({
  initialData: {
    type: Object,
    default: () => ({ items: [], categorias: [], proveedores: [], resumen: {} }),
  },
})

const items = ref(props.initialData.items || [])
const categorias = ref(props.initialData.categorias || [])
const resumen = ref(props.initialData.resumen || {
  total_catalogo_codigos: 0,
  total_unificados: 0,
  activos: 0,
  inactivos: 0,
  con_precio: 0,
  sin_precio: 0,
  mostrando: 0,
})

const filtros = reactive({
  estado: 'activos',
  categoria: '',
  proveedor: '',
  precio_filtro: 'todos',
  search: '',
})

const borradores = reactive({})
const expandidos = reactive({})
const guardandoFila = reactive({})
const cargando = ref(false)
const guardandoLote = ref(false)

// Carga ERP con el mismo DropZone de Ingesta/Upload.vue
const mostrarSubida = ref((props.initialData.items || []).length === 0)
const dropZoneRef = ref(null)
const subiendo = ref(false)
const resultadoCarga = ref(null)
const errorCarga = ref(null)

// Toast
const toast = reactive({ visible: false, mensaje: '', tipo: 'success' })
let toastTimer = null
let searchTimer = null

function formatNum(val) {
  if (val === null || val === undefined) return '0'
  return Number(val).toLocaleString('es-BO')
}

function mostrarToast(mensaje, tipo = 'success') {
  toast.visible = true
  toast.mensaje = mensaje
  toast.tipo = tipo
  clearTimeout(toastTimer)
  toastTimer = setTimeout(() => {
    toast.visible = false
  }, 3200)
}

function sincronizarBorradores(lista) {
  for (const item of lista) {
    borradores[item.producto_norm] = {
      precio_lista: item.precio_lista !== null && item.precio_lista !== undefined ? String(item.precio_lista) : '',
      precio_marcaje: item.precio_marcaje !== null && item.precio_marcaje !== undefined ? String(item.precio_marcaje) : '',
    }
  }
}

sincronizarBorradores(items.value)

function normalizarNum(v) {
  if (v === null || v === undefined || v === '') return null
  const n = Number(v)
  return Number.isFinite(n) ? Number(n.toFixed(2)) : null
}

function esEditado(norm) {
  const item = items.value.find(i => i.producto_norm === norm)
  const draft = borradores[norm]
  if (!item || !draft) return false
  return normalizarNum(draft.precio_lista) !== normalizarNum(item.precio_lista)
    || normalizarNum(draft.precio_marcaje) !== normalizarNum(item.precio_marcaje)
}

const cantidadPendientes = computed(() => {
  return items.value.filter(i => esEditado(i.producto_norm)).length
})

function calcularMargen(norm) {
  const draft = borradores[norm]
  if (!draft) return null
  const pl = normalizarNum(draft.precio_lista)
  const pm = normalizarNum(draft.precio_marcaje)
  if (pl === null || pm === null || pl <= 0) return null
  return ((pm - pl) / pl) * 100
}

function toggleCodigos(norm) {
  expandidos[norm] = !expandidos[norm]
}

function cambiarEstado(nuevoEstado) {
  filtros.estado = nuevoEstado
  cargarProductos()
}

function debounceBuscar() {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    cargarProductos()
  }, 320)
}

async function cargarProductos() {
  cargando.value = true
  try {
    const res = await axios.post(route('supervisor.ingesta.productos.data'), {
      estado: filtros.estado,
      categoria: filtros.categoria,
      proveedor: filtros.proveedor,
      precio_filtro: filtros.precio_filtro,
      search: filtros.search,
    })
    items.value = res.data?.items || []
    categorias.value = res.data?.categorias || categorias.value
    resumen.value = res.data?.resumen || resumen.value
    sincronizarBorradores(items.value)
  } catch (err) {
    mostrarToast(err.response?.data?.message || 'Error al cargar productos.', 'error')
  } finally {
    cargando.value = false
  }
}

async function guardarFila(item) {
  const norm = item.producto_norm
  const draft = borradores[norm]
  if (!draft) return

  guardandoFila[norm] = true
  try {
    const res = await axios.post(route('supervisor.ingesta.productos.precios'), {
      producto: item.producto,
      precio_lista: draft.precio_lista === '' ? null : draft.precio_lista,
      precio_marcaje: draft.precio_marcaje === '' ? null : draft.precio_marcaje,
    })
    item.precio_lista = normalizarNum(draft.precio_lista)
    item.precio_marcaje = normalizarNum(draft.precio_marcaje)
    mostrarToast(res.data?.message || 'Precio guardado.')
  } catch (err) {
    mostrarToast(err.response?.data?.message || 'Error al guardar el precio.', 'error')
  } finally {
    guardandoFila[norm] = false
  }
}

async function guardarTodosPendientes() {
  const modificados = items.value.filter(i => esEditado(i.producto_norm))
  if (modificados.length === 0) return

  guardandoLote.value = true
  try {
    const payload = modificados.map(item => ({
      producto: item.producto,
      precio_lista: borradores[item.producto_norm].precio_lista === '' ? null : borradores[item.producto_norm].precio_lista,
      precio_marcaje: borradores[item.producto_norm].precio_marcaje === '' ? null : borradores[item.producto_norm].precio_marcaje,
    }))
    const res = await axios.post(route('supervisor.ingesta.productos.precios'), { items: payload })
    for (const item of modificados) {
      item.precio_lista = normalizarNum(borradores[item.producto_norm].precio_lista)
      item.precio_marcaje = normalizarNum(borradores[item.producto_norm].precio_marcaje)
    }
    mostrarToast(res.data?.message || 'Precios guardados correctamente.')
  } catch (err) {
    mostrarToast(err.response?.data?.message || 'Error al guardar los precios.', 'error')
  } finally {
    guardandoLote.value = false
  }
}

async function ejecutarIngesta(file) {
  subiendo.value = true
  errorCarga.value = null
  resultadoCarga.value = null

  const formData = new FormData()
  formData.append('file', file)

  try {
    const res = await axios.post(route('supervisor.ingesta.upload.productos'), formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
      timeout: 300000,
    })
    resultadoCarga.value = res.data?.detalle || res.data
    if (dropZoneRef.value) dropZoneRef.value.limpiar()
    mostrarToast('Catálogo dim_productos actualizado correctamente.')
    await cargarProductos()
  } catch (err) {
    errorCarga.value = err.response?.data?.message || err.message || 'Error al procesar el archivo de productos.'
  } finally {
    subiendo.value = false
  }
}
</script>
