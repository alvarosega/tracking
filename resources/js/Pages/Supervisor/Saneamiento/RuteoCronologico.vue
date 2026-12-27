<template>
  <SupervisorLayout full-bleed title="Saneamiento | Ruteo Cronológico">
    <div class="flex-1 flex flex-col min-h-0 overflow-hidden bg-transparent text-[#1D1D1F] font-sans">
      <!-- Barra de Controles y Filtros (Estilo Avance KPIs / Apple Glass) -->
      <div class="apple-glass-card border-b border-white/80 px-3 sm:px-4 py-2 shrink-0 relative z-20 space-y-2">
        <div class="flex items-center justify-between gap-2 flex-wrap">
          <!-- Filtros: Canal, Ruta, Día, Consultar -->
          <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
            <!-- Canal -->
            <div class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Canal:</span>
              <select
                v-model="canalSeleccionado"
                @change="onCanalChange"
                class="bg-transparent text-[11px] font-bold text-[#0071E3] focus:outline-none cursor-pointer"
              >
                <option value="">Todos</option>
                <option v-for="c in canales" :key="c" :value="c">{{ c }}</option>
              </select>
            </div>

            <!-- Ruta -->
            <div class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 max-w-full">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Ruta:</span>
              <select
                v-model="rutaSeleccionada"
                @change="cargarDatos"
                class="bg-transparent text-[11px] font-mono font-bold text-[#1D1D1F] focus:outline-none cursor-pointer w-full sm:w-auto sm:max-w-[230px]"
              >
                <option value="" disabled>-- Seleccionar ruta --</option>
                <option v-for="r in rutasFiltradas" :key="r.ruta" :value="r.ruta">
                  {{ formatRuta(r.ruta) }} {{ r.vendedor ? `— ${r.vendedor}` : '' }}
                </option>
              </select>
            </div>

            <!-- Días de visita -->
            <div class="inline-flex items-center bg-black/[0.04] p-0.5 rounded-[10px] border border-black/[0.05] overflow-x-auto no-scrollbar max-w-full">
              <button
                v-for="d in diasSemana"
                :key="d.key"
                type="button"
                @click="seleccionarDia(d.key)"
                class="px-2 py-1 text-[11px] font-semibold rounded-[8px] transition-all cursor-pointer flex items-center gap-1"
                :class="diaSeleccionado === d.key ? 'bg-white text-[#0071E3] shadow-xs font-bold' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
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
              class="px-3.5 py-1.5 bg-[#0071E3] hover:bg-[#0077ED] active:scale-[0.98] text-white rounded-[10px] text-[11px] font-semibold transition-all shadow-[0_2px_8px_rgba(0,113,227,0.35)] flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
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
            <!-- Auto-ordenar por historial de visitas / cercanía -->
            <button
              type="button"
              @click="abrirModalAutoOrdenar"
              :disabled="clientes.length === 0"
              class="px-2.5 py-1.5 apple-control-pill text-[#0071E3] hover:bg-[#0071E3]/10 rounded-[10px] text-[11px] font-bold flex items-center gap-1.5 transition-colors cursor-pointer disabled:opacity-40"
              title="Sugerir secuencia automática según historial de visitas (Web + App) o cercanía GPS"
            >
              <svg class="w-3.5 h-3.5 text-[#0071E3]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9.813 15.904L9 18.75l-.813-2.846a4.5 4.5 0 00-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 003.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 003.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 00-3.09 3.09z" />
              </svg>
              <span>Auto-ordenar</span>
            </button>

            <!-- Limpiar Orden -->
            <button
              type="button"
              @click="limpiarOrden"
              :disabled="clientesOrdenados.length === 0"
              class="px-2.5 py-1.5 apple-control-pill text-[#C9342C] hover:bg-[#FDF0EF] rounded-[10px] text-[11px] font-semibold transition-colors cursor-pointer disabled:opacity-40"
              title="Quitar todos los números de orden para volver a numerar"
            >
              Limpiar
            </button>

            <!-- Exportar Excel -->
            <button
              type="button"
              @click="exportarExcel"
              :disabled="clientes.length === 0"
              class="px-2.5 py-1.5 bg-[#248A3D] hover:bg-[#1E7433] text-white rounded-[10px] text-[11px] font-semibold flex items-center gap-1.5 shadow-xs transition-colors cursor-pointer disabled:opacity-40"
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
              class="px-3.5 py-1.5 rounded-[10px] text-[11px] font-semibold flex items-center gap-1.5 transition-all cursor-pointer disabled:opacity-50"
              :class="hayCambiosSinGuardar
                ? 'bg-[#0071E3] hover:bg-[#0077ED] text-white shadow-[0_2px_8px_rgba(0,113,227,0.35)] ring-2 ring-[#0071E3]/30'
                : 'bg-[#1D1D1F] hover:bg-[#3A3A3C] text-white shadow-xs'"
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
        <div class="flex items-center justify-between gap-2 flex-wrap pt-1.5 border-t border-black/[0.06] text-[11px] font-mono">
          <div class="flex items-center gap-1.5 flex-wrap">
            <span class="px-2.5 py-0.5 rounded-[8px] apple-control-pill text-[#1D1D1F] font-bold">
              Total: {{ clientes.length }}
            </span>
            <span class="px-2.5 py-0.5 rounded-[8px] bg-[#EBF9EF] text-[#248A3D] font-bold border border-[#248A3D]/20">
              Ordenados: {{ clientesOrdenados.length }}
            </span>
            <span class="px-2.5 py-0.5 rounded-[8px] bg-[#FFF5E5] text-[#B25E00] font-bold border border-[#B25E00]/20">
              Sin orden: {{ clientesSinOrden.length }}
            </span>
            <span v-if="distanciaTotalKm > 0" class="px-2.5 py-0.5 rounded-[8px] bg-[#0071E3]/10 text-[#0071E3] font-bold border border-[#0071E3]/20">
              Recorrido est.: {{ distanciaTotalKm.toFixed(2) }} km
            </span>
            <span v-if="ultimaActualizacion" class="text-[10px] text-[#86868B] font-sans">
              Último guardado: {{ ultimaActualizacion }}
            </span>
          </div>

          <!-- Switch Móvil Lista / Mapa -->
          <div class="flex md:hidden items-center bg-black/[0.04] p-0.5 rounded-[10px] border border-black/[0.05]">
            <button
              type="button"
              @click="vistaMovil = 'mapa'"
              class="px-2.5 py-0.5 rounded-[8px] text-[11px] font-semibold cursor-pointer"
              :class="vistaMovil === 'mapa' ? 'bg-white text-[#0071E3] shadow-xs font-bold' : 'text-[#6E6E73]'"
            >
              Mapa
            </button>
            <button
              type="button"
              @click="vistaMovil = 'lista'"
              class="px-2.5 py-0.5 rounded-[8px] text-[11px] font-semibold cursor-pointer"
              :class="vistaMovil === 'lista' ? 'bg-white text-[#0071E3] shadow-xs font-bold' : 'text-[#6E6E73]'"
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
          class="w-full md:w-[400px] bg-white/95 backdrop-blur-md border-r border-black/[0.08] flex flex-col shrink-0 z-20"
          :class="vistaMovil === 'lista' ? 'flex flex-1 h-full min-h-0 md:flex-initial' : 'hidden md:flex'"
        >
          <!-- Buscador y Filtro Lista -->
          <div class="p-2.5 bg-[#F8F8FA] border-b border-black/[0.08] space-y-2 shrink-0">
            <div class="relative">
              <input
                v-model="busqueda"
                type="text"
                placeholder="Buscar por nombre, ID o clúster..."
                class="w-full h-8 pl-8 pr-3 apple-control-pill rounded-[10px] text-xs text-[#1D1D1F] placeholder:text-[#86868B] focus:outline-none focus:ring-1 focus:ring-[#0071E3]"
              />
              <svg class="w-3.5 h-3.5 absolute left-2.5 top-1/2 -translate-y-1/2 text-[#86868B]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
              </svg>
            </div>

            <div class="flex items-center justify-between gap-1 text-[11px]">
              <div class="inline-flex bg-black/[0.04] p-0.5 rounded-[10px] border border-black/[0.05]">
                <button
                  type="button"
                  @click="filtroLista = 'todos'"
                  class="px-2 py-0.5 rounded-[8px] font-semibold cursor-pointer transition-all"
                  :class="filtroLista === 'todos' ? 'bg-white text-[#0071E3] shadow-xs font-bold' : 'text-[#6E6E73]'"
                >
                  Todos ({{ clientes.length }})
                </button>
                <button
                  type="button"
                  @click="filtroLista = 'ordenados'"
                  class="px-2 py-0.5 rounded-[8px] font-semibold cursor-pointer transition-all"
                  :class="filtroLista === 'ordenados' ? 'bg-white text-[#248A3D] shadow-xs font-bold' : 'text-[#6E6E73]'"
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
                <div class="flex items-center gap-2 mt-0.5 text-[9.5px] font-mono text-slate-400 flex-wrap">
                  <span>ID: {{ c.cliente_id }}</span>
                  <span>•</span>
                  <span :class="c.tiene_gps ? 'text-emerald-700 font-semibold' : 'text-rose-600 font-semibold'">
                    {{ c.tiene_gps ? 'GPS' : 'SIN GPS' }}
                  </span>
                  <span
                    v-if="c.origen_orden === 'visitas' && c.hora_promedio"
                    class="px-1.5 py-0.2 rounded bg-sky-50 text-sky-800 border border-sky-200 font-bold"
                    :title="`Hora promedio de check-in calculada en ${c.visitas_count} jornada(s)`"
                  >
                    ~{{ c.hora_promedio }} ({{ c.visitas_count }}v)
                  </span>
                  <span
                    v-else-if="c.origen_orden === 'cercania_gps'"
                    class="px-1.5 py-0.2 rounded bg-amber-50 text-amber-800 border border-amber-200 font-bold"
                    title="No tuvo visitas en las jornadas elegidas; insertado por cercanía GPS"
                  >
                    +GPS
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

      <!-- Modal Selector de Jornadas para Auto-ordenamiento por Visitas -->
      <div
        v-if="modalAutoOrdenarAbierto"
        class="fixed inset-0 z-[100000] flex items-center justify-center p-4 bg-slate-950/55 backdrop-blur-xs"
        @click.self="cerrarModalAutoOrdenar"
      >
        <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden flex flex-col max-h-[85vh]">
          <!-- Header -->
          <div class="px-5 py-3.5 border-b border-slate-100 flex items-center justify-between gap-3 bg-slate-50/80">
            <div>
              <h3 class="text-sm font-bold text-slate-900">Auto-ordenar por Historial de Visitas</h3>
              <p class="text-[11px] text-slate-500 mt-0.5">
                Ruta <span class="font-mono font-bold text-slate-800">{{ formatRuta(rutaSeleccionada) }}</span> ·
                <span class="font-semibold text-slate-700">{{ diaSeleccionado }}</span>
                <span class="text-slate-400"> (Web + App móvil)</span>
              </p>
            </div>
            <button
              type="button"
              @click="cerrarModalAutoOrdenar"
              class="w-7 h-7 rounded-lg hover:bg-slate-200/80 text-slate-500 hover:text-slate-900 flex items-center justify-center font-bold cursor-pointer"
            >
              ×
            </button>
          </div>

          <!-- Body -->
          <div class="p-4 overflow-y-auto flex-1 space-y-3 custom-scroll">
            <p class="text-xs text-slate-600 leading-relaxed">
              Selecciona la jornada de <strong>{{ diaSeleccionado }}</strong> (por defecto la última visita) para ordenar los clientes por su hora de <em>check-in</em>.
              Los clientes sin visita en esa fecha se insertarán automáticamente por <strong>cercanía GPS</strong>.
            </p>

            <!-- Cargando fechas -->
            <div v-if="cargandoFechasVisitas" class="py-10 text-center space-y-2">
              <div class="w-5 h-5 border-2 border-[#0071E3] border-t-transparent rounded-full animate-spin mx-auto"></div>
              <p class="text-xs text-slate-500 font-mono">Buscando jornadas con visitas en los últimos 120 días...</p>
            </div>

            <!-- Sin fechas encontradas -->
            <div
              v-else-if="fechasDisponibles.length === 0"
              class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 space-y-1"
            >
              <p class="font-bold">No se encontraron visitas registradas para esta ruta en días {{ diaSeleccionado }}.</p>
              <p class="text-amber-800">
                Puedes usar el botón <strong>Solo Cercanía GPS</strong> para sugerir el orden geográfico directamente.
              </p>
            </div>

            <!-- Lista de fechas seleccionables -->
            <div v-else class="space-y-2">
              <div class="flex items-center justify-between text-[11px]">
                <span class="font-semibold text-slate-600">
                  Jornadas disponibles ({{ fechasDisponibles.length }}) · Seleccionadas:
                  <strong class="text-[#0071E3]">{{ fechasSeleccionadas.length }}</strong>
                </span>
                <div class="flex items-center gap-2">
                  <button
                    type="button"
                    @click="seleccionarUltimaFecha"
                    class="text-[#0071E3] hover:underline font-semibold cursor-pointer"
                  >
                    Última visita
                  </button>
                  <span class="text-slate-300">|</span>
                  <button
                    type="button"
                    @click="fechasSeleccionadas = []"
                    class="text-slate-500 hover:text-slate-800 hover:underline font-semibold cursor-pointer"
                  >
                    Ninguna
                  </button>
                </div>
              </div>

              <div class="divide-y divide-slate-100 border border-slate-200 rounded-xl overflow-hidden">
                <label
                  v-for="f in fechasDisponibles"
                  :key="f.fecha"
                  class="flex items-center justify-between gap-3 px-3.5 py-2.5 cursor-pointer transition-colors"
                  :class="fechasSeleccionadas.includes(f.fecha) ? 'bg-sky-50/70' : 'bg-white hover:bg-slate-50'"
                >
                  <div class="flex items-center gap-2.5 min-w-0">
                    <input
                      type="checkbox"
                      :value="f.fecha"
                      v-model="fechasSeleccionadas"
                      class="w-4 h-4 rounded border-slate-300 text-[#0071E3] focus:ring-[#0071E3] cursor-pointer"
                    />
                    <div class="min-w-0">
                      <div class="flex items-center gap-2">
                        <span class="text-xs font-mono font-bold text-slate-900">{{ f.fecha_fmt }}</span>
                        <span
                          v-if="f.preseleccionada"
                          class="px-1.5 py-0.2 rounded bg-sky-100 text-sky-800 text-[9.5px] font-bold"
                        >
                          Reciente
                        </span>
                      </div>
                      <div class="flex items-center gap-2 text-[10px] font-mono text-slate-500 mt-0.5">
                        <span>Web: <strong class="text-slate-700">{{ f.clientes_web }}</strong></span>
                        <span>•</span>
                        <span>App: <strong class="text-slate-700">{{ f.clientes_app }}</strong></span>
                      </div>
                    </div>
                  </div>

                  <div class="text-right shrink-0">
                    <div class="text-xs font-mono font-bold text-slate-900">
                      {{ f.total_visitados }} / {{ totalCarteraVisitas || clientes.length }}
                    </div>
                    <div
                      class="text-[10px] font-mono font-bold"
                      :class="f.cobertura_pct >= 60 ? 'text-emerald-700' : (f.cobertura_pct >= 30 ? 'text-amber-700' : 'text-rose-600')"
                    >
                      {{ f.cobertura_pct }}% cob.
                    </div>
                  </div>
                </label>
              </div>
            </div>
          </div>

          <!-- Footer -->
          <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/80 flex items-center justify-between gap-2 flex-wrap">
            <button
              type="button"
              @click="ejecutarSoloCercaniaDesdeModal"
              :disabled="calculandoAutoOrden"
              class="h-8 px-3 bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 rounded-lg text-xs font-semibold transition-colors cursor-pointer disabled:opacity-40"
              title="Ignorar visitas y ordenar solo por cercanía geográfica"
            >
              Solo Cercanía GPS
            </button>

            <div class="flex items-center gap-2">
              <button
                type="button"
                @click="cerrarModalAutoOrdenar"
                :disabled="calculandoAutoOrden"
                class="h-8 px-3 bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 rounded-lg text-xs font-semibold cursor-pointer"
              >
                Cancelar
              </button>
              <button
                type="button"
                @click="aplicarAutoOrdenPorVisitas"
                :disabled="calculandoAutoOrden || fechasSeleccionadas.length === 0"
                class="h-8 px-3.5 bg-[#0071E3] hover:bg-blue-600 text-white rounded-lg text-xs font-bold flex items-center gap-1.5 shadow-xs transition-all cursor-pointer disabled:opacity-40"
              >
                <span v-if="calculandoAutoOrden" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                <span>
                  {{ calculandoAutoOrden ? 'Calculando...' : `Calcular Orden (${fechasSeleccionadas.length})` }}
                </span>
              </button>
            </div>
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

// Modal Auto-ordenar por Visitas
const modalAutoOrdenarAbierto = ref(false);
const cargandoFechasVisitas = ref(false);
const calculandoAutoOrden = ref(false);
const fechasDisponibles = ref([]);
const fechasSeleccionadas = ref([]);
const totalCarteraVisitas = ref(0);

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

async function abrirModalAutoOrdenar() {
  if (!rutaSeleccionada.value || clientes.value.length === 0) return;
  modalAutoOrdenarAbierto.value = true;
  cargandoFechasVisitas.value = true;
  fechasDisponibles.value = [];
  fechasSeleccionadas.value = [];
  totalCarteraVisitas.value = clientes.value.length;

  try {
    const url = typeof route === 'function'
      ? route('supervisor.saneamiento.cronologico.fechas-visitas')
      : '/supervisor/saneamiento/cronologico/fechas-visitas';
    const res = await axios.post(url, {
      ruta: rutaSeleccionada.value,
      dia: diaSeleccionado.value,
    });
    const lista = res.data?.fechas || [];
    fechasDisponibles.value = lista;
    totalCarteraVisitas.value = res.data?.total_cartera || clientes.value.length;
    fechasSeleccionadas.value = lista
      .filter(f => f.preseleccionada)
      .map(f => f.fecha);
  } catch (err) {
    console.error('Error al consultar fechas de visitas:', err);
    mostrarToast('No se pudieron cargar las fechas de visitas.');
  } finally {
    cargandoFechasVisitas.value = false;
  }
}

function cerrarModalAutoOrdenar() {
  if (calculandoAutoOrden.value) return;
  modalAutoOrdenarAbierto.value = false;
}

function seleccionarUltimaFecha() {
  fechasSeleccionadas.value = fechasDisponibles.value
    .slice(0, 1)
    .map(f => f.fecha);
}

function ejecutarSoloCercaniaDesdeModal() {
  modalAutoOrdenarAbierto.value = false;
  autoOrdenarPorCercania();
}

async function aplicarAutoOrdenPorVisitas() {
  if (calculandoAutoOrden.value || fechasSeleccionadas.value.length === 0) return;
  calculandoAutoOrden.value = true;
  try {
    const url = typeof route === 'function'
      ? route('supervisor.saneamiento.cronologico.auto-ordenar-visitas')
      : '/supervisor/saneamiento/cronologico/auto-ordenar-visitas';
    const res = await axios.post(url, {
      ruta: rutaSeleccionada.value,
      dia: diaSeleccionado.value,
      fechas: fechasSeleccionadas.value,
    });

    const seq = res.data?.secuencia || [];
    const resumen = res.data?.resumen || {};
    const porId = new Map(seq.map(item => [Number(item.cliente_id), item]));

    clientes.value.forEach(c => {
      const match = porId.get(Number(c.cliente_id));
      if (match) {
        c.orden_visita = match.orden_visita;
        c.origen_orden = match.origen_orden || null;
        c.hora_promedio = match.hora_promedio || null;
        c.visitas_count = match.visitas_count || 0;
      } else {
        c.orden_visita = null;
        c.origen_orden = null;
        c.hora_promedio = null;
        c.visitas_count = 0;
      }
    });

    hayCambiosSinGuardar.value = true;
    modalAutoOrdenarAbierto.value = false;
    renderizarMapa(true);

    const nVis = resumen.por_visitas ?? 0;
    const nGps = resumen.por_cercania ?? 0;
    const nSin = resumen.sin_gps ?? 0;
    const partes = [`${nVis} por visitas`];
    if (nGps > 0) partes.push(`${nGps} por cercanía GPS`);
    if (nSin > 0) partes.push(`${nSin} sin GPS`);
    mostrarToast(`Orden calculado (${partes.join(', ')}). Revisa y presiona Guardar Orden.`);
  } catch (err) {
    console.error('Error al calcular auto-orden por visitas:', err);
    alert('Error al calcular el orden: ' + (err.response?.data?.message || err.message));
  } finally {
    calculandoAutoOrden.value = false;
  }
}

function autoOrdenarPorCercania() {
  if (clientes.value.length === 0) return;
  const conGps = clientes.value.filter(c => c.tiene_gps);
  const sinGps = clientes.value.filter(c => !c.tiene_gps);

  if (conGps.length === 0) {
    clientes.value.forEach((c, idx) => {
      c.orden_visita = idx + 1;
      c.origen_orden = null;
      c.hora_promedio = null;
      c.visitas_count = 0;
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
    c.origen_orden = null;
    c.hora_promedio = null;
    c.visitas_count = 0;
  });

  hayCambiosSinGuardar.value = true;
  renderizarMapa(true);
  mostrarToast(`Secuencia sugerida por cercanía (${secuencia.length} puntos GPS). Revisa y presiona Guardar Orden.`);
}

function limpiarOrden() {
  if (!confirm('¿Quitar el orden de todos los clientes de esta vista? (Se aplicará en BD al presionar Guardar Orden)')) return;
  clientes.value.forEach(c => {
    c.orden_visita = null;
    c.origen_orden = null;
    c.hora_promedio = null;
    c.visitas_count = 0;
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
