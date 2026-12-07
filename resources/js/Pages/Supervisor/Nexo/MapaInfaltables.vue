<template>
  <SupervisorLayout full-bleed title="NEXO > Mapa Infaltable (PPA)">
    <div class="flex-1 flex flex-col min-h-0 overflow-hidden p-2 sm:p-3 gap-2 sm:gap-2.5 font-sans">
      <!-- Barra de Filtros Compacta (Idéntica a Mapa de Padrón) -->
      <div class="relative z-[900] apple-glass-card rounded-[14px] p-2 sm:p-2.5 shrink-0">
        <!-- Cabecera Compacta Móvil (< md) -->
        <div class="flex md:hidden items-center justify-between gap-2">
          <Link
            :href="urlMatrizNexo()"
            class="flex items-center gap-1 apple-control-pill rounded-[10px] px-2.5 py-1.5 text-[11px] font-bold text-[#1D1D1F] hover:text-[#0071E3] shrink-0"
            title="Volver a la Matriz Sugerido NEXO"
          >
            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Matriz</span>
          </Link>

          <button
            type="button"
            @click="filtrosMovilAbiertos = !filtrosMovilAbiertos"
            class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer min-w-0 flex-1"
          >
            <svg class="w-3.5 h-3.5 text-[#0071E3] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
            </svg>
            <span class="font-bold text-[#1D1D1F] shrink-0">Filtros</span>
            <span class="text-[10px] text-[#6E6E73] truncate">· {{ etiquetaCanales }} · {{ etiquetaRutas }}</span>
            <span
              v-if="hayFiltrosPendientes"
              class="w-2 h-2 rounded-full bg-amber-400 shrink-0"
              title="Filtros modificados"
            ></span>
            <svg
              class="w-3.5 h-3.5 text-[#86868B] ml-auto shrink-0 transition-transform duration-150"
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
            @click="consultarDatos"
            :disabled="cargando"
            class="relative flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] text-[11px] font-semibold text-white bg-[#0071E3] hover:bg-[#0077ED] active:scale-[0.98] transition-all shadow-[0_2px_8px_rgba(0,113,227,0.35)] cursor-pointer disabled:opacity-70 shrink-0"
            :class="hayFiltrosPendientes && !cargando ? 'ring-2 ring-amber-400/90' : ''"
          >
            <svg v-if="cargando" class="w-3.5 h-3.5 animate-spin text-white shrink-0" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            <svg v-else class="w-3.5 h-3.5 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <span>{{ cargando ? '...' : 'Consultar' }}</span>
          </button>
        </div>

        <div
          class="items-center gap-1.5 sm:gap-2"
          :class="filtrosMovilAbiertos ? 'grid grid-cols-2 mt-2 pt-2 border-t border-black/[0.06] md:flex md:flex-wrap md:mt-0 md:pt-0 md:border-t-0' : 'hidden md:flex md:flex-wrap'"
        >
          <!-- 0. Volver a Matriz NEXO (Desktop >= md) -->
          <Link
            :href="urlMatrizNexo()"
            class="hidden md:inline-flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px] font-bold text-[#1D1D1F] hover:text-[#0071E3] hover:bg-white/90 transition-all shrink-0"
            title="Volver a la Matriz Sugerido NEXO conservando la ruta y cliente"
          >
            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M10.5 19.5L3 12m0 0l7.5-7.5M3 12h18" />
            </svg>
            <span>Matriz NEXO</span>
          </Link>

          <!-- 1. Canal -->
          <div class="relative" ref="canalMenuRef">
            <button
              type="button"
              @click="toggleMenu('canales')"
              class="w-full md:w-auto justify-between md:justify-start flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
            >
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Canal:</span>
              <span class="max-w-[115px] truncate font-bold text-[#0071E3]">{{ etiquetaCanales }}</span>
              <svg
                class="w-3 h-3 text-[#86868B] transition-transform duration-150 shrink-0"
                :class="menuAbierto === 'canales' ? 'rotate-180 text-[#0071E3]' : ''"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>

            <div
              v-if="menuAbierto === 'canales'"
              class="absolute top-full left-0 mt-2 w-[min(calc(100vw-2rem),14rem)] glass-dropdown rounded-[14px] z-[910] p-2 space-y-1 shadow-float"
            >
              <div class="flex items-center justify-between px-1.5 pb-1.5 border-b border-black/[0.06] text-[10px]">
                <button type="button" @click="seleccionarTodosCanales" class="text-[#0071E3] font-bold hover:underline cursor-pointer">Todos</button>
                <button type="button" @click="limpiarCanales" class="text-[#86868B] font-semibold hover:underline cursor-pointer">Limpiar</button>
              </div>
              <div class="max-h-48 overflow-y-auto custom-scroll space-y-0.5 pt-0.5">
                <label
                  v-for="c in canalesLimpios"
                  :key="c"
                  class="flex items-center gap-2 px-2 py-1.5 rounded-[8px] hover:bg-blue-500/10 cursor-pointer text-[11px]"
                >
                  <input
                    v-model="filtroCanales"
                    :value="c"
                    type="checkbox"
                    @change="sincronizarRutasPorCanal"
                    class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
                  />
                  <span class="font-bold text-[#1D1D1F] truncate flex-1">{{ c }}</span>
                </label>
              </div>
              <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9px] text-[#86868B] px-1">
                <span>Sin marcar = todos</span>
                <button type="button" @click="menuAbierto = null" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">Cerrar</button>
              </div>
            </div>
          </div>

          <!-- 2. Rutas -->
          <div class="relative" ref="rutasMenuRef">
            <button
              type="button"
              @click="toggleMenu('rutas')"
              class="w-full md:w-auto justify-between md:justify-start flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
            >
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Rutas:</span>
              <span class="max-w-[125px] truncate font-bold text-[#0071E3]">{{ etiquetaRutas }}</span>
              <svg
                class="w-3 h-3 text-[#86868B] transition-transform duration-150 shrink-0"
                :class="menuAbierto === 'rutas' ? 'rotate-180 text-[#0071E3]' : ''"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>

            <div
              v-if="menuAbierto === 'rutas'"
              class="absolute top-full right-0 md:right-auto md:left-0 mt-2 w-[min(calc(100vw-2rem),17rem)] glass-dropdown rounded-[14px] z-[910] p-2 space-y-1 shadow-float"
            >
              <div class="flex items-center justify-between px-1.5 pb-1.5 border-b border-black/[0.06] text-[10px]">
                <button type="button" @click="seleccionarTodasRutas" class="text-[#0071E3] font-bold hover:underline cursor-pointer">Todas</button>
                <button type="button" @click="limpiarRutas" class="text-[#86868B] font-semibold hover:underline cursor-pointer">Limpiar</button>
              </div>
              <input
                v-model="busquedaRutaTexto"
                type="text"
                placeholder="Buscar ruta o vendedor..."
                class="w-full text-[10px] bg-white/75 rounded-[8px] px-2.5 py-1.5 focus:outline-none font-medium border border-black/[0.06] placeholder-[#86868B]"
              />
              <div class="max-h-56 overflow-y-auto custom-scroll space-y-0.5 pt-0.5">
                <label
                  v-for="r in rutasOpcionesFiltradas"
                  :key="r.ruta"
                  class="flex items-center gap-2 px-2 py-1.5 rounded-[8px] hover:bg-blue-500/10 cursor-pointer text-[11px]"
                >
                  <input
                    v-model="filtroRutas"
                    :value="r.ruta"
                    type="checkbox"
                    class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
                  />
                  <span
                    class="w-2.5 h-2.5 rounded-full shrink-0 border border-black/15"
                    :style="{ backgroundColor: getRutaColor(r.ruta) }"
                  ></span>
                  <span class="font-bold text-[#1D1D1F] truncate flex-1">
                    {{ r.ruta }}
                    <span v-if="r.vendedor" class="font-normal text-[10px] text-[#86868B] ml-1">({{ r.vendedor }})</span>
                  </span>
                </label>
              </div>
              <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9px] text-[#86868B] px-1">
                <span>Sin marcar = todas ({{ rutasDisponiblesPorCanal.length }})</span>
                <button type="button" @click="menuAbierto = null" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">Cerrar</button>
              </div>
            </div>
          </div>

          <!-- 3. Días de Visita -->
          <div class="relative" ref="diasMenuRef">
            <button
              type="button"
              @click="toggleMenu('dias')"
              class="w-full md:w-auto justify-between md:justify-start flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
            >
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Días:</span>
              <span class="max-w-[115px] truncate font-bold text-[#0071E3]">{{ etiquetaDias }}</span>
              <svg
                class="w-3 h-3 text-[#86868B] transition-transform duration-150 shrink-0"
                :class="menuAbierto === 'dias' ? 'rotate-180 text-[#0071E3]' : ''"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>

            <div
              v-if="menuAbierto === 'dias'"
              class="absolute top-full left-0 mt-2 w-[min(calc(100vw-2rem),13.5rem)] glass-dropdown rounded-[14px] z-[910] p-2 space-y-1 shadow-float"
            >
              <div class="flex items-center justify-between px-1.5 pb-1.5 border-b border-black/[0.06] text-[10px]">
                <button type="button" @click="seleccionarTodosDias" class="text-[#0071E3] font-bold hover:underline cursor-pointer">Todos</button>
                <button type="button" @click="limpiarDias" class="text-[#86868B] font-semibold hover:underline cursor-pointer">Limpiar</button>
              </div>
              <div class="space-y-0.5 pt-0.5">
                <label
                  v-for="d in DIAS_SEMANA_CONFIG"
                  :key="d.key"
                  class="flex items-center gap-2 px-2 py-1.5 rounded-[8px] hover:bg-blue-500/10 cursor-pointer text-[11px]"
                >
                  <input
                    v-model="filtroDias"
                    :value="d.key"
                    type="checkbox"
                    class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
                  />
                  <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: d.color }"></span>
                  <span class="font-semibold text-[#1D1D1F]">{{ d.label }}</span>
                </label>
              </div>
              <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9px] text-[#86868B] px-1">
                <span>Sin marcar = todos</span>
                <button type="button" @click="menuAbierto = null" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">Cerrar</button>
              </div>
            </div>
          </div>

          <!-- 4. Fronteras de Ruta -->
          <label
            class="flex items-center justify-center md:justify-start gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
            title="Incluir o excluir polígonos de fronteras de ruta al consultar"
          >
            <input
              v-model="filtroVerFronteras"
              type="checkbox"
              class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer"
            />
            <span class="whitespace-nowrap">Fronteras Ruta</span>
          </label>

          <!-- 5. Estado Cliente -->
          <div class="col-span-2 md:col-span-1 flex md:inline-flex items-center justify-between md:justify-start apple-control-pill rounded-[10px] p-0.5 text-[10.5px] font-bold">
            <button
              v-for="est in estadosOpciones"
              :key="est.id"
              type="button"
              @click="filtroEstado = est.id"
              class="flex-1 md:flex-none px-2 py-1 rounded-[7px] transition-all cursor-pointer text-center"
              :class="filtroEstado === est.id ? 'bg-white text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              {{ est.label }}
            </button>
          </div>

          <!-- 6. Color por Ruta / Día -->
          <div class="col-span-2 md:col-span-1 flex md:inline-flex items-center gap-1 apple-control-pill rounded-[10px] p-0.5 text-[10.5px] font-bold">
            <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider pl-1.5 shrink-0">Color:</span>
            <button
              type="button"
              @click="filtroColorPor = 'ruta'"
              class="flex-1 md:flex-none px-2 py-1 rounded-[7px] transition-all cursor-pointer text-center"
              :class="filtroColorPor === 'ruta' ? 'bg-white text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              Ruta
            </button>
            <button
              type="button"
              @click="filtroColorPor = 'dia'"
              class="flex-1 md:flex-none px-2 py-1 rounded-[7px] transition-all cursor-pointer text-center"
              :class="filtroColorPor === 'dia' ? 'bg-white text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              Día
            </button>
          </div>

          <!-- 7. Radio Pareto PPA -->
          <div class="col-span-2 md:col-span-1 flex md:inline-flex items-center gap-0.5 apple-control-pill rounded-[10px] p-0.5 text-[10px] font-bold">
            <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider pl-1.5 pr-0.5 shrink-0">Radio:</span>
            <button
              v-for="op in opcionesRadio"
              :key="op.metros"
              type="button"
              @click="cambiarRadio(op.metros)"
              class="flex-1 md:flex-none px-1.5 py-1 rounded-[7px] font-mono transition-all cursor-pointer text-center"
              :class="radioMetros === op.metros ? 'bg-[#1D1D1F] text-white shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              {{ op.label }}
            </button>
          </div>

          <!-- 8. Corte -->
          <div class="flex items-center gap-1 apple-control-pill rounded-[10px] px-2 py-1 text-[10.5px]">
            <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Corte:</span>
            <input
              v-model="fechaCorte"
              type="date"
              @change="recargarAnalisisSiActivo"
              class="bg-transparent font-mono font-bold text-[10.5px] text-[#1D1D1F] focus:outline-none cursor-pointer"
            />
          </div>

          <!-- 9. Buscador de Cliente -->
          <div class="col-span-2 md:col-span-1 flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1.5 md:py-1">
            <svg class="w-3.5 h-3.5 text-[#86868B] shrink-0 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <input
              v-model="filtroBusqueda"
              type="text"
              placeholder="Buscar ID o cliente..."
              @keyup.enter="consultarDatos"
              class="bg-transparent text-[11px] font-medium text-[#1D1D1F] placeholder-[#86868B] focus:outline-none w-full md:w-32 lg:w-40"
            />
            <button
              v-if="filtroBusqueda"
              type="button"
              @click="filtroBusqueda = ''"
              class="text-[#86868B] hover:text-[#1D1D1F] text-[10px] font-bold cursor-pointer"
              title="Limpiar texto"
            >
              x
            </button>
          </div>

          <!-- 10. Botón Consultar Principal (Desktop >= md) -->
          <button
            type="button"
            @click="consultarDatos"
            :disabled="cargando"
            class="hidden md:flex relative items-center gap-1.5 px-3.5 py-1.5 rounded-[10px] text-[11px] font-semibold text-white bg-[#0071E3] hover:bg-[#0077ED] active:scale-[0.98] transition-all shadow-[0_2px_8px_rgba(0,113,227,0.35)] cursor-pointer disabled:opacity-70 shrink-0"
            :class="hayFiltrosPendientes && !cargando ? 'ring-2 ring-amber-400/90' : ''"
            :title="hayFiltrosPendientes ? 'Tienes filtros modificados: haz clic en Consultar para aplicar' : 'Consultar padrón y fronteras de ruta'"
          >
            <span
              v-if="hayFiltrosPendientes && !cargando"
              class="absolute -top-1 -right-1 w-2.5 h-2.5 rounded-full bg-amber-400 ring-2 ring-white"
            ></span>
            <svg v-if="cargando" class="w-3.5 h-3.5 animate-spin text-white shrink-0" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            <svg v-else class="w-3.5 h-3.5 text-white shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
            </svg>
            <span>{{ cargando ? 'Consultando...' : 'Consultar' }}</span>
          </button>
        </div>
      </div>

      <!-- Contenedor Principal del Mapa Full-Bleed (Sin menú lateral) -->
      <div class="relative flex-1 min-h-0 rounded-[16px] overflow-hidden apple-glass-card border border-white/80 shadow-[0_12px_36px_-6px_rgba(15,23,42,0.08)]">
        <div ref="mapContainer" class="w-full h-full z-10"></div>

        <!-- Overlay de Carga Padrón o Pareto -->
        <div
          v-if="cargando || cargandoAnalisis"
          class="absolute inset-0 z-[500] bg-white/35 backdrop-blur-[2px] flex items-center justify-center pointer-events-none"
        >
          <div class="glass-dropdown px-4 py-2.5 rounded-[12px] flex items-center gap-2.5 shadow-float text-xs font-semibold text-[#1D1D1F]">
            <span class="w-4 h-4 border-2 border-[#0071E3] border-t-transparent rounded-full animate-spin"></span>
            <span>{{ cargandoAnalisis ? `Calculando Infaltable (PPA) en radio ${radioEtiqueta}...` : 'Cargando padrón y fronteras de ruta...' }}</span>
          </div>
        </div>

        <!-- Mensaje de Error -->
        <div
          v-if="errorMsg"
          class="absolute top-3 left-1/2 -translate-x-1/2 z-[520] px-4 py-2 rounded-[10px] bg-red-50/95 border border-red-200 text-red-700 text-xs font-semibold shadow-md"
        >
          {{ errorMsg }}
        </div>

        <!-- Banner de Producto Resaltado (Mapa de Calor por Cantidad) -->
        <div
          v-if="clienteSeleccionado && productoResaltadoObj"
          class="absolute top-2.5 left-12 z-[460] max-w-[calc(100%-22rem)] px-3 py-1.5 rounded-[10px] bg-[#1D1D1F]/95 text-white shadow-md flex items-center gap-2 text-[10.5px]"
        >
          <span
            class="w-2.5 h-2.5 rounded-full shrink-0 border border-white/60"
            :style="{ backgroundColor: colorHeatmapProducto(productoResaltadoObj.pKey) }"
          ></span>
          <div class="min-w-0 truncate">
            <span class="font-semibold">{{ productoResaltadoObj.producto }}</span>
            <span class="text-white/70 font-mono ml-1.5">({{ productoResaltadoObj.clientes_count }} vec · intensidad por cant.)</span>
          </div>
          <button
            type="button"
            @click="productoResaltadoKey = null"
            class="px-1.5 py-0.5 rounded bg-white/15 hover:bg-white/25 text-[9.5px] font-bold shrink-0 cursor-pointer"
          >
            Ver todos
          </button>
        </div>

        <!-- Controles Flotantes Superiores Derecha (Capas, Recorrido, Etiquetas, Encuadrar) -->
        <div class="absolute top-2 right-2 sm:top-3 sm:right-3 z-[450] flex items-center gap-1 sm:gap-1.5 flex-wrap justify-end max-w-[calc(100%-3.75rem)] sm:max-w-none">
          <div class="inline-flex p-0.5 glass-dropdown rounded-[10px] shadow-md text-[10px] sm:text-[10.5px] font-bold">
            <button
              v-for="(layer, key) in mapsConfig.tileLayers"
              :key="key"
              type="button"
              @click="cambiarCapaMapa(key)"
              class="px-2 sm:px-2.5 py-1 rounded-[8px] transition-all cursor-pointer"
              :class="capaActual === key ? 'bg-[#0071E3] text-white shadow-xs' : 'text-[#48484A] hover:text-[#1D1D1F]'"
            >
              {{ layer.name }}
            </button>
          </div>

          <button
            v-if="leyendaFiltro?.dia && clientesConOrdenEnMapa.length > 0 && !clienteSeleccionado"
            type="button"
            @click="toggleLineasRecorrido"
            class="px-2 sm:px-2.5 py-1 sm:py-1.5 glass-dropdown rounded-[10px] shadow-md text-[10px] sm:text-[10.5px] font-bold transition-all cursor-pointer flex items-center gap-1"
            :class="mostrarLineasRecorrido ? 'text-[#0071E3]' : 'text-[#6E6E73]'"
            title="Mostrar u ocultar línea que une la secuencia cronológica (1 -> 2 -> 3...)"
          >
            <span
              class="w-2 h-2 rounded-full"
              :class="mostrarLineasRecorrido ? 'bg-[#0071E3]' : 'bg-[#AEAEB2]'"
            ></span>
            <span>Recorrido</span>
          </button>

          <button
            v-if="filtrosAplicados.verFronteras"
            type="button"
            @click="mostrarEtiquetasRuta = !mostrarEtiquetasRuta"
            class="px-2 sm:px-2.5 py-1 sm:py-1.5 glass-dropdown rounded-[10px] shadow-md text-[10px] sm:text-[10.5px] font-bold transition-all cursor-pointer"
            :class="mostrarEtiquetasRuta ? 'text-[#0071E3]' : 'text-[#6E6E73]'"
            title="Mostrar u ocultar nombres de ruta sobre los polígonos"
          >
            Etiquetas
          </button>

          <button
            type="button"
            @click="ajustarEncuadre"
            class="px-2 sm:px-2.5 py-1 sm:py-1.5 glass-dropdown rounded-[10px] shadow-md text-[10px] sm:text-[10.5px] font-bold text-[#1D1D1F] hover:text-[#0071E3] transition-all cursor-pointer"
            title="Ajustar vista al padrón y fronteras visibles"
          >
            Encuadrar
          </button>
        </div>

        <!-- Panel Flotante Inferior Izquierda: Resumen y Leyenda Matricial (Ruta × Día) -->
        <div
          class="absolute bottom-2 left-2 sm:bottom-3 sm:left-3 z-[450] glass-dropdown rounded-[12px] shadow-float overflow-hidden transition-all"
          :class="[
            leyendaAbierta ? 'max-w-[calc(100vw-1.75rem)] sm:max-w-[470px]' : 'max-w-[calc(100vw-1.75rem)] sm:max-w-[270px]',
            clienteSeleccionado ? 'hidden md:block' : ''
          ]"
        >
          <div
            @click="leyendaAbierta = !leyendaAbierta"
            class="px-2.5 sm:px-3 py-1.5 sm:py-2 flex items-center justify-between gap-2 sm:gap-3 cursor-pointer hover:bg-white/40 transition-colors"
          >
            <div class="flex items-center gap-1.5 sm:gap-2 text-[10px] sm:text-[10.5px] font-mono flex-wrap">
              <span class="font-bold text-[#1D1D1F]">{{ clientesEnMapa.length }}<span v-if="leyendaFiltro" class="text-[#86868B] font-normal">/{{ clientesVisibles.length }}</span> cli</span>
              <span class="text-[#86868B]">·</span>
              <span class="font-semibold text-[#0071E3]">{{ clientesConGpsVisibles.length }} GPS</span>
              <span class="text-[#86868B]">·</span>
              <span class="font-semibold text-[#48484A]">{{ fronterasRutas.length }} front.</span>
              <button
                v-if="leyendaFiltro"
                type="button"
                @click.stop="limpiarFiltroLeyenda"
                class="ml-1 px-1.5 py-0.5 rounded-[6px] bg-[#0071E3] text-white font-sans font-bold text-[9.5px] hover:bg-[#0077ED] transition-colors cursor-pointer"
                title="Quitar foco y mostrar todas las rutas y días"
              >
                {{ leyendaFiltro.ruta }}{{ leyendaFiltro.dia ? ` · ${leyendaFiltro.dia}` : '' }} ×
              </button>
            </div>
            <svg
              class="w-3.5 h-3.5 text-[#6E6E73] transition-transform duration-150 shrink-0"
              :class="leyendaAbierta ? 'rotate-180' : ''"
              fill="none"
              stroke="currentColor"
              viewBox="0 0 24 24"
            >
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7" />
            </svg>
          </div>

          <!-- Cuando hay un cliente seleccionado, mostrar también resumen compacto de canales en radio -->
          <div
            v-if="clienteSeleccionado && datosAnalisis && datosAnalisis.origen === 'PARETO_RADIO' && (datosAnalisis.canales_resumen?.length || 0) > 0"
            class="px-2.5 py-1.5 border-t border-black/[0.06] bg-blue-50/70 text-[9.5px]"
          >
            <div class="flex items-center justify-between gap-2 font-bold text-[#1D1D1F] mb-1">
              <span>Vecinos en {{ radioEtiqueta }} (Todos los canales)</span>
              <span class="font-mono text-[#0071E3]">{{ datosAnalisis.resumen.vecinos_con_compra }}/{{ datosAnalisis.resumen.vecinos_total }}</span>
            </div>
            <div class="flex flex-wrap gap-1">
              <span
                v-for="ch in datosAnalisis.canales_resumen"
                :key="ch.canal"
                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-white/90 border border-black/[0.08] font-mono text-[9px]"
              >
                <span class="w-2 h-2 rounded-full shrink-0" :style="{ backgroundColor: colorCanal(ch.canal) }"></span>
                <strong class="font-sans text-[#1D1D1F]">{{ ch.canal }}</strong>
                <span class="text-[#48484A]">{{ ch.con_compra }}/{{ ch.total }}</span>
              </span>
            </div>
          </div>

          <div v-if="leyendaAbierta" class="border-t border-black/[0.06] max-h-[42vh] sm:max-h-60 overflow-auto custom-scroll">
            <div v-if="matrizLeyenda.filas.length === 0" class="text-[10px] text-[#86868B] text-center py-3 px-4">
              Sin rutas ni clientes cargados
            </div>

            <table v-else class="w-full border-collapse text-[10px] font-mono">
              <thead class="sticky top-0 z-10 bg-white/95 backdrop-blur-md border-b border-black/[0.08]">
                <tr>
                  <th class="text-left font-sans font-bold text-[#48484A] px-2.5 py-1.5 whitespace-nowrap">
                    Ruta
                  </th>
                  <th
                    v-for="d in matrizLeyenda.dias"
                    :key="d.key"
                    class="text-center px-1.5 py-1.5 whitespace-nowrap"
                    :title="d.label"
                  >
                    <span
                      class="inline-flex items-center justify-center px-1.5 py-0.5 rounded-[5px] text-[9px] font-sans font-bold text-white shadow-2xs"
                      :style="{ backgroundColor: d.color }"
                    >
                      {{ d.corto }}
                    </span>
                  </th>
                  <th class="text-right font-sans font-bold text-[#1D1D1F] px-2.5 py-1.5 whitespace-nowrap">
                    Tot
                  </th>
                </tr>
              </thead>

              <tbody class="divide-y divide-black/[0.04]">
                <tr
                  v-for="fila in matrizLeyenda.filas"
                  :key="fila.ruta"
                  class="hover:bg-white/75 transition-colors"
                >
                  <td class="px-2.5 py-1 whitespace-nowrap">
                    <button
                      type="button"
                      @click="seleccionarRutaLeyenda(fila.ruta)"
                      class="flex items-center gap-1.5 text-left cursor-pointer group px-1 py-0.5 rounded-[5px] transition-colors"
                      :class="leyendaFiltro && norm(leyendaFiltro.ruta) === norm(fila.ruta) && !leyendaFiltro.dia ? 'bg-[#0071E3]/15 ring-1 ring-[#0071E3]' : ''"
                      title="Clic para aislar y enfocar esta ruta en el mapa"
                    >
                      <span
                        class="w-2.5 h-2.5 rounded-full shrink-0 border border-black/15"
                        :style="{ backgroundColor: fila.colorRuta }"
                      ></span>
                      <span class="font-sans font-bold text-[#1D1D1F] group-hover:text-[#0071E3] transition-colors">
                        {{ fila.ruta }}
                      </span>
                      <span
                        v-if="fila.tieneFrontera"
                        class="text-[8px] px-1 py-0.2 rounded bg-[#0071E3]/10 text-[#0071E3] font-bold"
                        title="Tiene frontera de ruta"
                      >
                        Pol
                      </span>
                    </button>
                  </td>

                  <td
                    v-for="d in matrizLeyenda.dias"
                    :key="d.key"
                    class="text-center px-1 py-1 whitespace-nowrap"
                  >
                    <button
                      v-if="(fila.porDia[d.key] || 0) > 0"
                      type="button"
                      @click="seleccionarRutaDiaLeyenda(fila.ruta, d.key)"
                      class="inline-flex items-center justify-center min-w-[24px] px-1.5 py-0.5 rounded-[5px] font-bold hover:scale-105 transition-all cursor-pointer"
                      :style="esCeldaLeyendaActiva(fila.ruta, d.key)
                        ? { backgroundColor: d.color, color: '#FFFFFF', border: '1px solid #0F172A', boxShadow: '0 1px 4px rgba(15,23,42,0.28)' }
                        : { backgroundColor: `${d.color}22`, color: '#1D1D1F', border: `1px solid ${d.color}66` }"
                      :title="`${fila.ruta} · ${d.label}: ${fila.porDia[d.key]} clientes (clic para mostrar solo este día y su orden)`"
                    >
                      {{ fila.porDia[d.key] }}
                    </button>
                    <span v-else class="text-[#C7C7CC]">·</span>
                  </td>

                  <td class="text-right px-2.5 py-1 font-bold text-[#1D1D1F] whitespace-nowrap">
                    {{ fila.total }}
                  </td>
                </tr>
              </tbody>

              <tfoot
                v-if="matrizLeyenda.filas.length > 1"
                class="sticky bottom-0 z-10 bg-white/95 backdrop-blur-md border-t border-black/[0.08] font-bold text-[#1D1D1F]"
              >
                <tr>
                  <td class="px-2.5 py-1.5 font-sans text-[9.5px] uppercase tracking-wider text-[#6E6E73]">
                    Total
                  </td>
                  <td
                    v-for="d in matrizLeyenda.dias"
                    :key="d.key"
                    class="text-center px-1 py-1.5"
                    :style="{ color: d.color }"
                  >
                    {{ matrizLeyenda.totalesPorDia[d.key] || 0 }}
                  </td>
                  <td class="text-right px-2.5 py-1.5 text-[#1D1D1F]">
                    {{ matrizLeyenda.totalGeneral }}
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </div>

        <!-- Tarjeta Flotante de Cliente Seleccionado: Magia de Infaltable (PPA) por Radio -->
        <div
          v-if="clienteSeleccionado"
          class="absolute inset-x-2 bottom-2 sm:inset-x-auto sm:top-14 sm:bottom-3 sm:right-3 z-[460] w-auto sm:w-[445px] max-h-[70vh] sm:max-h-none flex flex-col glass-dropdown rounded-[14px] shadow-float border border-white/80 overflow-hidden"
        >
          <!-- Cabecera de la tarjeta flotante -->
          <div class="px-3.5 py-2.5 bg-white/85 border-b border-black/[0.06] space-y-2 shrink-0">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span class="text-[10px] font-mono font-bold px-1.5 py-0.5 rounded bg-[#0071E3]/10 text-[#0071E3]">
                    ID {{ clienteSeleccionado.cliente_id }}
                  </span>
                  <span
                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold text-white"
                    :style="{ backgroundColor: getRutaColor(clienteSeleccionado.ruta) }"
                  >
                    {{ formatRuta(clienteSeleccionado.ruta) }}
                  </span>
                  <span
                    v-if="clienteSeleccionado.dia_norm"
                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold text-white"
                    :style="{ backgroundColor: getDiaColor(clienteSeleccionado.dia_norm) }"
                  >
                    {{ clienteSeleccionado.dia_norm }}
                  </span>
                  <span
                    v-if="datosAnalisis"
                    class="text-[9px] font-bold px-1.5 py-0.5 rounded-full border"
                    :class="datosAnalisis.origen === 'PARETO_RADIO'
                      ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                      : 'bg-amber-50 text-amber-700 border-amber-200'"
                  >
                    {{ datosAnalisis.origen === 'PARETO_RADIO' ? `Radio ${radioEtiqueta}` : 'Respaldo Ruta' }}
                  </span>
                </div>
                <h3 class="text-xs font-extrabold text-[#1D1D1F] mt-1 leading-snug">
                  {{ clienteSeleccionado.nombre || datosAnalisis?.cliente?.cliente }}
                </h3>
              </div>
              <div class="flex items-center gap-1 shrink-0">
                <Link
                  :href="urlMatrizNexo(clienteSeleccionado)"
                  class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-[#0071E3]/10 hover:bg-[#0071E3] text-[#0071E3] hover:text-white text-[10px] font-bold transition-colors cursor-pointer"
                  title="Abrir este cliente directamente en la Matriz Sugerido NEXO"
                >
                  <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.375 19.5h17.25m-17.25 0a1.125 1.125 0 01-1.125-1.125M3.375 19.5h7.5c.621 0 1.125-.504 1.125-1.125m-9.75 0V5.625m0 12.75v-1.5c0-.621.504-1.125 1.125-1.125m18.375 2.625V5.625m0 12.75c0 .621-.504 1.125-1.125 1.125m1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125m0 3.75h-7.5A1.125 1.125 0 0112 18.375m9.75-12.75c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125m19.5 0v1.5c0 .621-.504 1.125-1.125 1.125M2.25 5.625v1.5c0 .621.504 1.125 1.125 1.125m0 0h17.25" />
                  </svg>
                  <span>Matriz</span>
                </Link>
                <button
                  type="button"
                  @click="cerrarDetalleCliente"
                  class="w-6 h-6 rounded-md hover:bg-black/[0.06] text-[#6E6E73] hover:text-[#1D1D1F] flex items-center justify-center font-bold text-xs cursor-pointer shrink-0"
                  title="Cerrar y volver al mapa"
                >
                  ×
                </button>
              </div>
            </div>

            <!-- Tabs + Toggle Solo Compradores -->
            <div v-if="datosAnalisis" class="flex items-center justify-between gap-2 flex-wrap">
              <div class="inline-flex rounded-[8px] bg-black/[0.05] p-0.5 text-[9.5px] font-bold">
                <button
                  type="button"
                  @click="tabAnalisis = 'pareto'"
                  class="px-2 py-0.5 rounded-[6px] transition-all cursor-pointer"
                  :class="tabAnalisis === 'pareto' ? 'bg-white text-[#1D1D1F] shadow-2xs' : 'text-[#6E6E73]'"
                >
                  Productos ({{ productosMatrizCliente.length }})
                </button>
                <button
                  type="button"
                  @click="tabAnalisis = 'vecinos'"
                  class="px-2 py-0.5 rounded-[6px] transition-all cursor-pointer"
                  :class="tabAnalisis === 'vecinos' ? 'bg-white text-[#1D1D1F] shadow-2xs' : 'text-[#6E6E73]'"
                >
                  Vecinos ({{ datosAnalisis.vecinos.length }})
                </button>
              </div>

              <label class="inline-flex items-center gap-1 text-[9.5px] font-semibold text-[#48484A] cursor-pointer">
                <input v-model="soloVecinosCompradores" type="checkbox" class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer" />
                <span>Solo compradores</span>
              </label>
            </div>
          </div>

          <!-- Aviso de respaldo -->
          <div
            v-if="datosAnalisis && datosAnalisis.origen !== 'PARETO_RADIO'"
            class="px-3 py-1.5 bg-amber-50 border-b border-amber-200 text-amber-900 text-[9.5px] font-medium shrink-0"
          >
            <strong>Respaldo Ruta:</strong>
            {{ datosAnalisis.origen === 'PARETO_RUTA_SIN_GPS' ? 'Sin GPS válido.' : `Sin vecinos compradores en ${radioEtiqueta}.` }}
            Pareto de <strong>{{ datosAnalisis.mes_anterior?.etiqueta }}</strong> en ruta <strong>{{ datosAnalisis.cliente?.ruta }}</strong>.
          </div>

          <!-- Error / Carga interna -->
          <div v-if="cargandoAnalisis" class="p-6 text-center text-[11px] text-[#6E6E73]">
            Calculando Pareto geográfico...
          </div>
          <div v-else-if="errorAnalisis" class="p-3 m-2 rounded-[8px] bg-rose-50 border border-rose-200 text-rose-700 text-[10.5px]">
            {{ errorAnalisis }}
          </div>

          <!-- TAB MATRIZ DE PRODUCTOS (Hábito -> Infaltable (PPA) -> Ampliación) -->
          <template v-else-if="datosAnalisis && tabAnalisis === 'pareto'">
            <div class="px-3 py-1.5 bg-[#FAFBFD] border-b border-black/[0.05] flex items-center justify-between gap-2 text-[8.5px] font-semibold text-[#48484A] shrink-0 flex-wrap">
              <div class="flex items-center gap-2.5 flex-wrap">
                <span class="inline-flex items-center gap-1">
                  <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Hábito
                </span>
                <span class="inline-flex items-center gap-1">
                  <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span> Infaltable (PPA)
                </span>
                <span class="inline-flex items-center gap-1">
                  <span class="w-1.5 h-1.5 rounded-full bg-[#0071E3]"></span> Ampliación
                </span>
              </div>
              <span class="text-[8px] text-[#6E6E73] font-mono">Calor: baja → alta cant.</span>
            </div>
            <div class="flex-1 min-h-0 overflow-y-auto custom-scroll bg-white">
              <table class="w-full text-left border-collapse text-[9.5px]">
                <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[8.5px] font-bold sticky top-0 z-10 border-b border-black/[0.06]">
                  <tr>
                    <th class="py-1.5 px-1.5 w-7 text-center">#</th>
                    <th class="py-1.5 px-1.5">Producto · clic filtra calor</th>
                    <th class="py-1.5 px-1.5 text-right whitespace-nowrap">Sugerido</th>
                    <th class="py-1.5 px-1.5 text-right whitespace-nowrap">Venta Mes</th>
                    <th class="py-1.5 px-1.5 text-right whitespace-nowrap">% Av.</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04]">
                  <tr v-if="productosMatrizCliente.length === 0">
                    <td colspan="5" class="py-6 px-4 text-center text-[#6E6E73]">
                      Sin productos sugeridos ni compras registradas para este cliente.
                    </td>
                  </tr>
                  <tr
                    v-for="(item, pIdx) in productosMatrizCliente"
                    :key="`${item.pKey}-${pIdx}`"
                    @click="item.en_pareto ? toggleResaltarProducto(item.pKey) : null"
                    class="transition-colors border-l-[3px]"
                    :class="[
                      item.tipo === 'habito' ? 'border-l-emerald-500' : (item.tipo === 'infaltable' ? 'border-l-orange-500' : 'border-l-[#0071E3]'),
                      item.en_pareto ? 'cursor-pointer' : '',
                      productoResaltadoKey === item.pKey ? 'bg-slate-100 ring-1 ring-inset ring-slate-300' : 'hover:bg-black/[0.025]'
                    ]"
                  >
                    <td class="py-1.5 px-1.5 text-center font-mono font-bold text-[#86868B] align-top">{{ pIdx + 1 }}</td>
                    <td class="py-1.5 px-1.5 align-top">
                      <div class="font-semibold text-[#1D1D1F] leading-snug break-words">
                        <span
                          :class="(item.tipo === 'infaltable' || (item.en_pareto && productoResaltadoKey === item.pKey)) ? 'border-b-[2px] pb-[1px]' : ''"
                          :style="(item.tipo === 'infaltable' || (item.en_pareto && productoResaltadoKey === item.pKey)) ? { borderBottomColor: colorHeatmapProducto(item.pKey) } : {}"
                        >
                          {{ item.producto }}
                        </span>
                      </div>
                      <div class="flex items-center gap-1.5 flex-wrap mt-0.5">
                        <span
                          class="px-1 py-0.2 rounded text-[7.5px] font-bold"
                          :class="item.tipo === 'habito'
                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                            : (item.tipo === 'infaltable'
                              ? 'bg-orange-50 text-orange-700 border border-orange-200'
                              : 'bg-sky-50 text-[#0071E3] border border-sky-200')"
                        >
                          {{ item.estado }}
                        </span>
                        <span v-if="item.en_pareto && item.vecinos_count > 0" class="text-[8px] font-mono text-[#6E6E73]">
                          {{ item.vecinos_count }} vec ({{ formatPct(item.pct_penetracion) }})
                        </span>
                      </div>
                    </td>
                    <td class="py-1.5 px-1.5 text-right font-mono tabular-nums align-top whitespace-nowrap">
                      <template v-if="item.cant_sugerida > 0">
                        <div class="font-extrabold text-[#1D1D1F]">{{ item.cant_sugerida }} u</div>
                        <div class="text-[8px] text-[#6E6E73]">Bs {{ formatNum(item.monto_sugerido, 0) }}</div>
                      </template>
                      <span v-else class="text-[#AEAEB2]">—</span>
                    </td>
                    <td class="py-1.5 px-1.5 text-right font-mono tabular-nums align-top whitespace-nowrap">
                      <template v-if="item.cant_mtd > 0">
                        <div class="font-bold text-emerald-700">{{ item.cant_mtd }} u</div>
                        <div class="text-[8px] text-[#6E6E73]">Bs {{ formatNum(item.monto_mtd, 0) }}</div>
                      </template>
                      <span v-else class="text-[#AEAEB2]">0</span>
                    </td>
                    <td class="py-1.5 px-1.5 text-right font-mono tabular-nums font-bold align-top whitespace-nowrap">
                      <span
                        v-if="item.cant_sugerida > 0"
                        :class="item.pct_avance >= 100 ? 'text-emerald-700' : (item.pct_avance > 0 ? 'text-[#0071E3]' : 'text-[#86868B]')"
                      >
                        {{ Number(item.pct_avance || 0).toFixed(0) }}%
                      </span>
                      <span v-else class="text-[#0071E3] text-[8.5px]">+Nuevo</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <!-- TAB VECINOS -->
          <template v-else-if="datosAnalisis && tabAnalisis === 'vecinos'">
            <div class="px-2.5 py-1.5 border-b border-black/[0.06] bg-[#F8F8FA] shrink-0">
              <input
                v-model="busquedaVecino"
                type="text"
                placeholder="Buscar vecino por ID, nombre, canal o ruta..."
                class="w-full bg-white rounded-[7px] px-2 py-1 text-[10px] border border-black/[0.08] text-[#1D1D1F] focus:outline-none"
              />
            </div>
            <div class="flex-1 min-h-0 overflow-y-auto custom-scroll bg-white">
              <table class="w-full text-left border-collapse text-[9.5px]">
                <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[8.5px] font-bold sticky top-0 z-10 border-b border-black/[0.06]">
                  <tr>
                    <th class="py-1.5 px-2">Vecino</th>
                    <th class="py-1.5 px-1.5 whitespace-nowrap">Canal / Ruta</th>
                    <th class="py-1.5 px-1.5 text-right whitespace-nowrap">Dist.</th>
                    <th class="py-1.5 px-2 text-right whitespace-nowrap">Mes Ant.</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04]">
                  <tr
                    v-for="v in vecinosFiltrados"
                    :key="v.cliente_id"
                    @click="enfocarVecinoEnMapa(v)"
                    class="hover:bg-blue-50/40 transition-colors cursor-pointer"
                  >
                    <td class="py-1.5 px-2">
                      <div class="font-semibold text-[#1D1D1F] leading-snug">{{ v.cliente }}</div>
                      <div class="font-mono text-[8px] text-[#86868B] flex items-center gap-1.5">
                        <span>ID {{ v.cliente_id }}</span>
                        <button
                          type="button"
                          @click.stop="analizarVecinoDirecto(v)"
                          class="text-[#0071E3] hover:underline font-sans font-bold cursor-pointer"
                        >
                          Analizar
                        </button>
                      </div>
                    </td>
                    <td class="py-1.5 px-1.5 whitespace-nowrap">
                      <span
                        class="inline-block px-1 py-0.2 rounded text-[8px] font-bold text-white"
                        :style="{ backgroundColor: colorCanal(v.canal) }"
                      >
                        {{ v.canal }}
                      </span>
                      <div class="text-[8px] font-mono text-[#6E6E73]">{{ v.ruta }}</div>
                    </td>
                    <td class="py-1.5 px-1.5 text-right font-mono font-bold text-[#48484A] whitespace-nowrap">
                      {{ Math.round(v.distancia_m) }} m
                    </td>
                    <td class="py-1.5 px-2 text-right font-mono tabular-nums whitespace-nowrap">
                      <template v-if="v.compro_mes_anterior">
                        <div class="font-bold text-[#0071E3]">Bs {{ formatNum(v.monto_mes_anterior, 0) }}</div>
                        <div class="text-[8px] text-[#6E6E73]">{{ v.skus_mes_anterior }} SKUs</div>
                      </template>
                      <span v-else class="text-[#AEAEB2]">Sin compra</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <!-- Pie con acciones rápidas (Fotos + Google Maps) -->
          <div class="px-3 py-2 bg-white/85 border-t border-black/[0.06] flex items-center gap-2 shrink-0">
            <button
              type="button"
              @click="abrirFotosCliente(clienteSeleccionado)"
              class="flex-1 py-1 px-2 rounded-[8px] text-[10px] font-bold bg-[#0071E3] hover:bg-[#0077ED] text-white transition-colors cursor-pointer text-center"
            >
              Ver Fotos
            </button>
            <a
              v-if="clienteSeleccionado.latitud && clienteSeleccionado.longitud"
              :href="`https://www.google.com/maps?q=${clienteSeleccionado.latitud},${clienteSeleccionado.longitud}`"
              target="_blank"
              rel="noopener noreferrer"
              class="flex-1 py-1 px-2 rounded-[8px] text-[10px] font-bold bg-white hover:bg-[#F8F8FA] text-[#1D1D1F] border border-black/[0.1] transition-colors text-center"
            >
              Google Maps
            </a>
          </div>
        </div>
      </div>

      <!-- Modal de Fotos del PDV -->
      <ClienteFotosModal
        :show="modalFotosVisible"
        :cliente="clienteParaFotos"
        endpoint-url="/supervisor/nexo/fotos"
        @close="modalFotosVisible = false"
      />
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'
import L from 'leaflet'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import ClienteFotosModal from '@/Pages/Supervisor/Preventas/ClienteFotosModal.vue'
import { mapsConfig } from '@/Config/maps'
import { getRutaColor, getDiaColor, formatRuta, registerRutasCatalogo, DIAS_SEMANA_CONFIG } from '@/Config/colors'

const props = defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  fecha_corte_default: { type: String, default: '' },
  cliente_id_inicial: { type: Number, default: null },
  ruta_inicial: { type: String, default: null },
  radio_inicial: { type: Number, default: 1000 },
})

const estadosOpciones = [
  { id: 'activos', label: 'Activos' },
  { id: 'inactivos', label: 'Inactivos' },
  { id: 'todos', label: 'Todos' },
]

const opcionesRadio = [
  { metros: 500, label: '500m' },
  { metros: 1000, label: '1km' },
  { metros: 1500, label: '1.5km' },
  { metros: 2000, label: '2km' },
]

const PALETA_CANALES = [
  '#0071E3', '#10B981', '#8B5CF6', '#EC4899', '#0EA5E9', '#14B8A6', '#F59E0B', '#6366F1',
]
const canalColorMap = new Map()
function colorCanal(canal) {
  const key = String(canal || 'SC').toUpperCase().trim()
  if (!canalColorMap.has(key)) {
    canalColorMap.set(key, PALETA_CANALES[canalColorMap.size % PALETA_CANALES.length])
  }
  return canalColorMap.get(key)
}

const canalesLimpios = computed(() => {
  return Array.from(new Set(
    (props.canales || [])
      .map(c => String(c || '').trim())
      .filter(c => c && c.toUpperCase() !== 'TODOS' && c.toUpperCase() !== 'TODAS')
  ))
})

const canalInicial = computed(() => {
  if (props.ruta_inicial) {
    const match = (props.catalogo_rutas || []).find(r => String(r?.ruta || '').trim().toUpperCase() === String(props.ruta_inicial).trim().toUpperCase())
    if (match?.canal) return [String(match.canal).trim()]
  }
  const tdb = canalesLimpios.value.find(c => c.toUpperCase() === 'TDB')
  return tdb ? [tdb] : (canalesLimpios.value.length > 0 ? [canalesLimpios.value[0]] : [])
})

// ── Filtros (exactos a Mapa de Padrón) ──
const filtroCanales = ref([...canalInicial.value])
const filtroRutas = ref(props.ruta_inicial ? [props.ruta_inicial] : [])
const filtroDias = ref([])
const filtroEstado = ref('activos')
const filtroColorPor = ref('ruta')
const filtroVerFronteras = ref(true)
const filtroBusqueda = ref('')
const busquedaRutaTexto = ref('')

const filtrosAplicados = ref({
  canales: [...canalInicial.value],
  rutas: props.ruta_inicial ? [props.ruta_inicial] : [],
  dias: [],
  estado: 'activos',
  colorPor: 'ruta',
  verFronteras: true,
  busqueda: '',
})

// ── Parámetros de Infaltable (PPA) ──
const radioMetros = ref(props.radio_inicial || 1000)
const fechaCorte = ref(props.fecha_corte_default || new Date().toISOString().slice(0, 10))

const menuAbierto = ref(null)
const filtrosMovilAbiertos = ref(false)
const canalMenuRef = ref(null)
const rutasMenuRef = ref(null)
const diasMenuRef = ref(null)
const leyendaAbierta = ref(typeof window !== 'undefined' ? window.innerWidth >= 768 : true)
const leyendaFiltro = ref(null)
const mostrarEtiquetasRuta = ref(true)
const mostrarLineasRecorrido = ref(true)
const cargando = ref(false)
const errorMsg = ref(null)

const clientes = ref([])
const fronterasRutas = ref([])
const clienteSeleccionado = ref(null)
const datosAnalisis = ref(null)
const cargandoAnalisis = ref(false)
const errorAnalisis = ref('')
const tabAnalisis = ref('pareto')
const busquedaVecino = ref('')
const soloVecinosCompradores = ref(true)
const productoResaltadoKey = ref(null)

const modalFotosVisible = ref(false)
const clienteParaFotos = ref(null)

// Leaflet refs
const mapContainer = ref(null)
const capaActual = ref(mapsConfig.defaultTileLayer || 'openStreetMap')
let map = null
let currentTileLayer = null
let canvasRenderer = null
let fronterasLayerGroup = null
let recorridoLayerGroup = null
let clientesLayerGroup = null
let radioLayerGroup = null
let vecinosLayerGroup = null
let highlightLayerGroup = null
const fronterasLayerByRuta = new Map()
let requestSequence = 0
let analisisSequence = 0

function norm(val) {
  return String(val || '').trim().toUpperCase()
}

function normDia(val) {
  return String(val || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .trim()
    .toUpperCase()
}

function normListKey(arr) {
  return [...(arr || [])].map(norm).sort().join('|')
}

function formatNum(val, decimals = 2) {
  const n = Number(val || 0)
  return n.toLocaleString('en-US', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  })
}

function formatPct(val) {
  return `${formatNum(val, 1)}%`
}

const radioEtiqueta = computed(() => {
  return radioMetros.value >= 1000
    ? `${(radioMetros.value / 1000).toFixed(radioMetros.value % 1000 === 0 ? 0 : 1)} km`
    : `${radioMetros.value} m`
})

const hayFiltrosPendientes = computed(() => {
  const ap = filtrosAplicados.value
  return (
    normListKey(filtroCanales.value) !== normListKey(ap.canales) ||
    normListKey(filtroRutas.value) !== normListKey(ap.rutas) ||
    normListKey(filtroDias.value) !== normListKey(ap.dias) ||
    filtroEstado.value !== ap.estado ||
    filtroColorPor.value !== ap.colorPor ||
    Boolean(filtroVerFronteras.value) !== Boolean(ap.verFronteras) ||
    String(filtroBusqueda.value || '').trim() !== String(ap.busqueda || '').trim()
  )
})

const rutasDisponiblesPorCanal = computed(() => {
  const cat = props.catalogo_rutas || []
  const cSel = filtroCanales.value
  if (cSel.length === 0 || (canalesLimpios.value.length > 0 && cSel.length >= canalesLimpios.value.length)) {
    return cat
  }
  const setC = new Set(cSel.map(norm))
  return cat.filter(r => setC.has(norm(r.canal)))
})

const rutasOpcionesFiltradas = computed(() => {
  const lista = rutasDisponiblesPorCanal.value
  const q = busquedaRutaTexto.value.trim().toLowerCase()
  if (!q) return lista
  return lista.filter(r =>
    String(r.ruta || '').toLowerCase().includes(q) ||
    String(r.vendedor || '').toLowerCase().includes(q)
  )
})

const etiquetaCanales = computed(() => {
  const sel = filtroCanales.value
  if (sel.length === 0 || (canalesLimpios.value.length > 0 && sel.length >= canalesLimpios.value.length)) return 'TODOS'
  if (sel.length === 1) return sel[0]
  return `${sel.length} canales`
})

const etiquetaRutas = computed(() => {
  const sel = filtroRutas.value
  const total = rutasDisponiblesPorCanal.value.length
  if (sel.length === 0 || (total > 0 && sel.length >= total)) return 'TODAS'
  if (sel.length === 1) return sel[0]
  return `${sel.length} de ${total}`
})

const etiquetaDias = computed(() => {
  const sel = filtroDias.value
  if (sel.length === 0 || sel.length >= DIAS_SEMANA_CONFIG.length) return 'TODOS'
  if (sel.length <= 2) {
    return sel.map(k => DIAS_SEMANA_CONFIG.find(d => d.key === k)?.corto || k).join(', ')
  }
  return `${sel.length} días`
})

function toggleMenu(nombre) {
  menuAbierto.value = menuAbierto.value === nombre ? null : nombre
}

function sincronizarRutasPorCanal() {
  const validas = new Set(rutasDisponiblesPorCanal.value.map(r => norm(r.ruta)))
  filtroRutas.value = filtroRutas.value.filter(r => validas.has(norm(r)))
}

function seleccionarTodosCanales() {
  filtroCanales.value = [...canalesLimpios.value]
  sincronizarRutasPorCanal()
}

function limpiarCanales() {
  filtroCanales.value = []
  sincronizarRutasPorCanal()
}

function seleccionarTodasRutas() {
  filtroRutas.value = rutasDisponiblesPorCanal.value.map(r => r.ruta)
}

function limpiarRutas() {
  filtroRutas.value = []
}

function seleccionarTodosDias() {
  filtroDias.value = DIAS_SEMANA_CONFIG.map(d => d.key)
}

function limpiarDias() {
  filtroDias.value = []
}

function esClienteActivo(c) {
  const est = String(c?.estado || '').trim().toLowerCase()
  return est === '' || est === 'activo'
}

const clientesVisibles = computed(() => {
  const ap = filtrosAplicados.value
  let lista = clientes.value

  if (ap.dias.length > 0 && ap.dias.length < DIAS_SEMANA_CONFIG.length) {
    const diasSet = new Set(ap.dias.map(normDia))
    lista = lista.filter(c => diasSet.has(normDia(c.dia_norm)))
  }

  const q = String(ap.busqueda || '').trim().toLowerCase()
  if (q) {
    lista = lista.filter(c =>
      String(c.cliente_id || '').toLowerCase().includes(q) ||
      String(c.nombre || '').toLowerCase().includes(q) ||
      String(c.direccion || '').toLowerCase().includes(q) ||
      String(c.tipo_negocio || '').toLowerCase().includes(q) ||
      String(c.ruta || '').toLowerCase().includes(q)
    )
  }

  return lista
})

const clientesConGpsVisibles = computed(() => {
  return clientesVisibles.value.filter(c => c.tiene_gps && Number.isFinite(Number(c.latitud)) && Number.isFinite(Number(c.longitud)))
})

const clientesEnMapa = computed(() => {
  const f = leyendaFiltro.value
  if (!f) return clientesConGpsVisibles.value
  const rKey = norm(f.ruta)
  const dKey = f.dia ? normDia(f.dia) : null
  return clientesConGpsVisibles.value.filter(c => {
    if (norm(c.ruta) !== rKey) return false
    if (dKey && normDia(c.dia_norm) !== dKey) return false
    return true
  })
})

const clientesConOrdenEnMapa = computed(() => {
  return clientesEnMapa.value.filter(c => c.orden_visita !== null && Number(c.orden_visita) > 0)
})

function toggleLineasRecorrido() {
  mostrarLineasRecorrido.value = !mostrarLineasRecorrido.value
}

function esCeldaLeyendaActiva(ruta, diaKey) {
  const f = leyendaFiltro.value
  return Boolean(f && norm(f.ruta) === norm(ruta) && f.dia && normDia(f.dia) === normDia(diaKey))
}

function seleccionarRutaLeyenda(ruta) {
  const f = leyendaFiltro.value
  if (f && norm(f.ruta) === norm(ruta) && !f.dia) {
    limpiarFiltroLeyenda()
    return
  }
  cerrarDetalleCliente()
  leyendaFiltro.value = { ruta: formatRuta(ruta), dia: null }
  renderRecorrido()
  renderClientes()
  enfocarRuta(ruta)
}

function seleccionarRutaDiaLeyenda(ruta, diaKey) {
  if (esCeldaLeyendaActiva(ruta, diaKey)) {
    limpiarFiltroLeyenda()
    return
  }
  cerrarDetalleCliente()
  leyendaFiltro.value = { ruta: formatRuta(ruta), dia: normDia(diaKey) }
  mostrarLineasRecorrido.value = true
  renderRecorrido()
  renderClientes()
  enfocarRutaDia(ruta, diaKey)
}

function limpiarFiltroLeyenda() {
  cerrarDetalleCliente()
  leyendaFiltro.value = null
  renderRecorrido()
  renderClientes()
  ajustarEncuadre()
}

const matrizLeyenda = computed(() => {
  const fronterasSet = new Set(fronterasRutas.value.map(f => norm(f.ruta)))
  const filasMap = new Map()
  const totalesPorDia = {}

  clientesVisibles.value.forEach(c => {
    const r = formatRuta(c.ruta)
    const dKey = normDia(c.dia_norm)
    if (!filasMap.has(r)) {
      filasMap.set(r, {
        ruta: r,
        colorRuta: getRutaColor(r),
        tieneFrontera: fronterasSet.has(norm(r)),
        porDia: {},
        total: 0,
      })
    }
    const fila = filasMap.get(r)
    fila.total += 1
    if (dKey) {
      fila.porDia[dKey] = (fila.porDia[dKey] || 0) + 1
      totalesPorDia[dKey] = (totalesPorDia[dKey] || 0) + 1
    }
  })

  fronterasRutas.value.forEach(f => {
    const r = formatRuta(f.ruta)
    if (!filasMap.has(r)) {
      filasMap.set(r, {
        ruta: r,
        colorRuta: getRutaColor(r),
        tieneFrontera: true,
        porDia: {},
        total: 0,
      })
    }
  })

  const dias = DIAS_SEMANA_CONFIG.filter(d => (totalesPorDia[d.key] || 0) > 0)
  const filas = Array.from(filasMap.values()).sort((a, b) =>
    a.ruta.localeCompare(b.ruta, undefined, { numeric: true })
  )

  return {
    dias,
    filas,
    totalesPorDia,
    totalGeneral: clientesVisibles.value.length,
  }
})

// ── Computeds del Pareto y Matriz de Productos ──
const infaltablesCliente = computed(() => {
  return (datosAnalisis.value?.pareto || []).filter(x => x.estado_en_pedido === 'INFALTABLE')
})

const productosMatrizCliente = computed(() => {
  return datosAnalisis.value?.productos_matriz || []
})

// Paleta de tonos HSL diferenciados por producto para el mapa de calor de Infaltables
const HEATMAP_HUES = [24, 265, 174, 345, 215, 145, 38, 295, 195, 10, 240, 120]

const mapaHuesProductos = computed(() => {
  const map = new Map()
  let idx = 0
  // Asignar primero colores a los Infaltables (PPA) de la matriz del cliente
  productosMatrizCliente.value.forEach(p => {
    if (p.tipo === 'infaltable' && p.pKey && !map.has(p.pKey)) {
      map.set(p.pKey, HEATMAP_HUES[idx % HEATMAP_HUES.length])
      idx++
    }
  })
  // Asignar al resto de productos presentes en matriz/pareto si se hace clic sobre ellos
  productosMatrizCliente.value.forEach(p => {
    if (p.pKey && !map.has(p.pKey)) {
      map.set(p.pKey, HEATMAP_HUES[idx % HEATMAP_HUES.length])
      idx++
    }
  })
  return map
})

function hueHeatmapProducto(pKey) {
  return mapaHuesProductos.value.get(pKey) ?? 24
}

function colorHeatmapProducto(pKey, intensidad = 0.72) {
  const hue = hueHeatmapProducto(pKey)
  // intensidad: 0 (poca cantidad -> tonalidad clara) a 1 (alta cantidad -> tonalidad profunda y saturada)
  const t = Math.max(0, Math.min(1, Number(intensidad) || 0))
  const lightness = Math.round(74 - t * 38) // 74% (claro) -> 36% (oscuro intenso)
  const saturation = Math.round(82 + t * 14) // 82% -> 96%
  return `hsl(${hue}, ${saturation}%, ${lightness}%)`
}

const productoResaltadoObj = computed(() => {
  if (!productoResaltadoKey.value || !datosAnalisis.value?.pareto) return null
  return datosAnalisis.value.pareto.find(p => p.pKey === productoResaltadoKey.value) || null
})

const vecinosFiltrados = computed(() => {
  let list = datosAnalisis.value?.vecinos || []
  if (soloVecinosCompradores.value) {
    list = list.filter(v => v.compro_mes_anterior)
  }
  if (productoResaltadoKey.value) {
    list = list.filter(v => Array.isArray(v.productos_keys) && v.productos_keys.includes(productoResaltadoKey.value))
  }
  const q = busquedaVecino.value.trim().toLowerCase()
  if (q) {
    list = list.filter(v =>
      String(v.cliente_id || '').includes(q) ||
      String(v.cliente || '').toLowerCase().includes(q) ||
      String(v.ruta || '').toLowerCase().includes(q) ||
      String(v.canal || '').toLowerCase().includes(q)
    )
  }
  return list
})

// ── Leaflet ──
function initMap() {
  if (!mapContainer.value || map) return
  const def = mapsConfig.defaultLocation
  canvasRenderer = L.canvas({ padding: 0.5 })
  map = L.map(mapContainer.value, {
    center: [def.lat, def.lng],
    zoom: def.zoom,
    minZoom: def.minZoom,
    maxZoom: def.maxZoom,
    zoomControl: true,
    preferCanvas: true,
  })

  aplicarCapaMapa(capaActual.value)
  fronterasLayerGroup = L.layerGroup().addTo(map)
  recorridoLayerGroup = L.layerGroup().addTo(map)
  clientesLayerGroup = L.layerGroup().addTo(map)
  radioLayerGroup = L.layerGroup().addTo(map)
  vecinosLayerGroup = L.layerGroup().addTo(map)
  highlightLayerGroup = L.layerGroup().addTo(map)

  map.on('click', () => {
    cerrarDetalleCliente()
  })
}

function aplicarCapaMapa(nombreCapa) {
  if (!map || !mapsConfig.tileLayers[nombreCapa]) return
  if (currentTileLayer) {
    map.removeLayer(currentTileLayer)
  }
  const conf = mapsConfig.tileLayers[nombreCapa]
  currentTileLayer = L.tileLayer(conf.url, {
    attribution: conf.attribution,
    subdomains: conf.subdomains || 'abc',
    maxZoom: conf.maxZoom || 19,
  }).addTo(map)
}

function cambiarCapaMapa(nombreCapa) {
  capaActual.value = nombreCapa
  aplicarCapaMapa(nombreCapa)
}

function renderFronteras() {
  if (!map || !fronterasLayerGroup) return
  fronterasLayerGroup.clearLayers()
  fronterasLayerByRuta.clear()

  if (!filtrosAplicados.value.verFronteras) return

  fronterasRutas.value.forEach(fr => {
    if (!fr.geojson) return
    const color = getRutaColor(fr.ruta)
    try {
      const layer = L.geoJSON(fr.geojson, {
        style: {
          color,
          weight: 3,
          opacity: 0.92,
          fillColor: color,
          fillOpacity: 0.11,
        },
      })

      layer.bindTooltip(
        `<span style="font-weight:700;font-size:10px;color:${color};">${formatRuta(fr.ruta)}</span>`,
        {
          permanent: mostrarEtiquetasRuta.value,
          direction: 'center',
          className: 'nexo-ruta-tooltip',
        }
      )

      layer.addTo(fronterasLayerGroup)
      fronterasLayerByRuta.set(norm(fr.ruta), layer)
    } catch (err) {
      console.warn('[MapaInfaltables] Error al dibujar frontera:', fr.ruta, err)
    }
  })
}

function renderRecorrido() {
  if (!map || !recorridoLayerGroup) return
  recorridoLayerGroup.clearLayers()

  if (!leyendaFiltro.value?.dia || !mostrarLineasRecorrido.value || clienteSeleccionado.value) return

  const puntos = [...clientesConOrdenEnMapa.value].sort(
    (a, b) => Number(a.orden_visita) - Number(b.orden_visita)
  )
  if (puntos.length < 2) return

  const coords = puntos.map(p => [Number(p.latitud), Number(p.longitud)])
  const color = getDiaColor(leyendaFiltro.value.dia)

  L.polyline(coords, {
    renderer: canvasRenderer,
    color,
    weight: 2.6,
    opacity: 0.82,
    dashArray: '6 4',
  }).addTo(recorridoLayerGroup)
}

function renderClientes() {
  if (!map || !clientesLayerGroup) return
  clientesLayerGroup.clearLayers()

  const haySeleccion = Boolean(clienteSeleccionado.value)
  const modoColor = filtrosAplicados.value.colorPor
  const enFocoRutaDia = Boolean(leyendaFiltro.value?.dia)
  const enFocoSoloRuta = Boolean(leyendaFiltro.value && !leyendaFiltro.value.dia)

  clientesEnMapa.value.forEach(c => {
    const activo = esClienteActivo(c)
    const orden = c.orden_visita !== null && Number(c.orden_visita) > 0 ? Number(c.orden_visita) : null
    const fillColor = (enFocoRutaDia || enFocoSoloRuta || modoColor === 'dia')
      ? getDiaColor(c.dia_norm)
      : getRutaColor(c.ruta)

    const tooltipHtml = `<div style="font-size:10.5px;line-height:1.3;">${
      orden ? `<span style="display:inline-block;padding:0 5px;border-radius:4px;background:${fillColor};color:#fff;font-weight:800;font-family:monospace;margin-right:4px;">#${orden}</span>` : ''
    }<strong>${c.cliente_id}</strong> · ${c.nombre || ''}<br/><span style="color:#64748B;">${formatRuta(c.ruta)} · ${c.dia_norm || 'Sin día'}</span><br/><span style="color:#0071E3;font-weight:700;font-size:9.5px;">Clic para analizar Infaltable (PPA)</span></div>`

    let marker

    if (!haySeleccion && enFocoRutaDia && orden !== null) {
      const esPrimero = orden === 1
      const size = esPrimero ? 24 : (orden >= 100 ? 22 : 20)
      const bg = activo ? fillColor : '#94A3B8'
      const borderColor = activo ? (esPrimero ? '#0F172A' : '#FFFFFF') : '#E11D48'
      const borderWidth = esPrimero ? 2.5 : 1.8

      const icon = L.divIcon({
        className: 'nexo-orden-pin',
        iconSize: [size, size],
        iconAnchor: [size / 2, size / 2],
        html: `<div style="width:${size}px;height:${size}px;border-radius:9999px;background:${bg};color:#FFFFFF;border:${borderWidth}px solid ${borderColor};box-shadow:0 1px 4px rgba(15,23,42,0.35);display:flex;align-items:center;justify-content:center;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:800;font-size:${orden >= 100 ? 8.5 : 9.5}px;line-height:1;">${orden}</div>`,
      })

      marker = L.marker([Number(c.latitud), Number(c.longitud)], {
        icon,
        zIndexOffset: esPrimero ? 500 : (100 - Math.min(orden, 99)),
      })
    } else {
      marker = L.circleMarker([Number(c.latitud), Number(c.longitud)], {
        renderer: canvasRenderer,
        radius: haySeleccion ? 3.5 : (activo ? (enFocoRutaDia ? 6.5 : 5.5) : 4.5),
        fillColor: haySeleccion ? '#94A3B8' : (activo ? fillColor : '#94A3B8'),
        color: haySeleccion ? '#FFFFFF' : (activo ? '#FFFFFF' : '#E11D48'),
        weight: haySeleccion ? 0.6 : (activo ? 1.4 : 1.6),
        opacity: haySeleccion ? 0.25 : 1,
        fillOpacity: haySeleccion ? 0.16 : (activo ? 0.92 : 0.75),
      })
    }

    if (!haySeleccion) {
      marker.bindTooltip(tooltipHtml, { direction: 'top', offset: [0, (enFocoRutaDia && orden !== null) ? -10 : -6] })
    }

    marker.on('click', (e) => {
      L.DomEvent.stopPropagation(e)
      seleccionarCliente(c)
    })

    marker.addTo(clientesLayerGroup)
  })
}

function renderRadioYVecinos(ajustarVista = false) {
  if (!map || !radioLayerGroup || !vecinosLayerGroup || !highlightLayerGroup) return
  radioLayerGroup.clearLayers()
  vecinosLayerGroup.clearLayers()
  highlightLayerGroup.clearLayers()

  const cli = datosAnalisis.value?.cliente
  if (!cli || !cli.geo_valido) return

  const lat0 = Number(cli.latitud)
  const lng0 = Number(cli.longitud)

  // 1. Círculo del radio
  const circulo = L.circle([lat0, lng0], {
    radius: Number(datosAnalisis.value?.radio_metros || radioMetros.value),
    color: '#0071E3',
    weight: 2.2,
    dashArray: '6 4',
    fillColor: '#0071E3',
    fillOpacity: 0.08,
  }).addTo(radioLayerGroup)

  // 2. Mapa de calor por producto (color por producto, tonalidad e intensidad por cantidad comprada)
  const pKeyFiltro = productoResaltadoKey.value
  const vecinos = datosAnalisis.value?.vecinos || []
  const infaltablesKeys = productosMatrizCliente.value
    .filter(p => p.tipo === 'infaltable' && p.pKey)
    .map(p => p.pKey)
  const keysActivas = pKeyFiltro ? [pKeyFiltro] : infaltablesKeys
  const nombrePorKey = new Map()
  productosMatrizCliente.value.forEach(p => {
    if (p.pKey) nombrePorKey.set(p.pKey, p.producto)
  })
  ;(datosAnalisis.value?.pareto || []).forEach(p => {
    if (p.pKey && !nombrePorKey.has(p.pKey)) nombrePorKey.set(p.pKey, p.producto)
  })

  // Calcular cantidad máxima comprada por producto entre los vecinos para normalizar tonalidad (0..1)
  const maxCantPorKey = new Map()
  vecinos.forEach(v => {
    const cMap = v.productos_cantidades || {}
    keysActivas.forEach(k => {
      const c = Number(cMap[k] || (Array.isArray(v.productos_keys) && v.productos_keys.includes(k) ? 1 : 0))
      if (c > 0) {
        maxCantPorKey.set(k, Math.max(maxCantPorKey.get(k) || 1, c))
      }
    })
  })

  vecinos.forEach(v => {
    if (soloVecinosCompradores.value && !v.compro_mes_anterior) return
    const cMap = v.productos_cantidades || {}

    // Evaluar qué productos activos (Infaltables o SKU filtrado) compró este vecino y en qué cantidad
    const comprasActivas = []
    keysActivas.forEach(k => {
      const cant = Number(cMap[k] || (Array.isArray(v.productos_keys) && v.productos_keys.includes(k) ? 1 : 0))
      if (cant > 0) {
        const maxC = Math.max(1, maxCantPorKey.get(k) || 1)
        const intensidad = maxC > 1 ? Math.min(1, Math.max(0.15, cant / maxC)) : 0.7
        comprasActivas.push({
          pKey: k,
          producto: nombrePorKey.get(k) || k,
          cantidad: cant,
          intensidad,
        })
      }
    })
    comprasActivas.sort((a, b) => b.cantidad - a.cantidad)
    const compraDominante = comprasActivas[0] || null

    // Dibujar manchas difusas (radial-gradient) de mapa de calor por cantidad comprada
    if (comprasActivas.length > 0) {
      comprasActivas.forEach((ca) => {
        const hue = hueHeatmapProducto(ca.pKey)
        const t = ca.intensidad
        const sizePx = Math.round(95 + t * 145) // 95px (baja cant.) -> 240px (alta cant.)
        const lCore = Math.round(62 - t * 24)   // tonalidad más oscura a mayor cantidad
        const lMid = Math.round(72 - t * 16)
        const aCore = (0.26 + t * 0.44).toFixed(2)
        const aMid = (0.14 + t * 0.24).toFixed(2)

        const heatIcon = L.divIcon({
          className: 'nexo-heat-blob',
          html: `<div style="width:${sizePx}px;height:${sizePx}px;border-radius:9999px;background:radial-gradient(circle, hsla(${hue},95%,${lCore}%,${aCore}) 0%, hsla(${hue},92%,${lMid}%,${aMid}) 42%, hsla(${hue},90%,${lMid}%,0) 74%);filter:blur(7px);pointer-events:none;"></div>`,
          iconSize: [sizePx, sizePx],
          iconAnchor: [Math.round(sizePx / 2), Math.round(sizePx / 2)],
        })

        const heatMarker = L.marker([Number(v.latitud), Number(v.longitud)], {
          icon: heatIcon,
          interactive: false,
          zIndexOffset: -200,
        })
        heatMarker.addTo(vecinosLayerGroup)
      })
    }

    // Punto discreto únicamente para tooltip/detalle del vecino sin tapar las manchas de calor
    const marker = L.circleMarker([Number(v.latitud), Number(v.longitud)], {
      renderer: canvasRenderer,
      radius: compraDominante ? 3.8 : 2.8,
      fillColor: compraDominante ? colorHeatmapProducto(compraDominante.pKey, compraDominante.intensidad) : '#94A3B8',
      color: '#FFFFFF',
      weight: compraDominante ? 1.2 : 0.6,
      opacity: compraDominante ? 0.9 : (pKeyFiltro ? 0.15 : 0.4),
      fillOpacity: compraDominante ? 0.85 : (pKeyFiltro ? 0.12 : 0.35),
    })

    const detalleCalorHtml = comprasActivas.length > 0
      ? `<div style="margin-top:5px;padding-top:4px;border-top:1px solid rgba(0,0,0,0.08);font-size:10px;">
          ${comprasActivas.slice(0, 4).map(ca => `
            <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:2px;">
              <span style="display:inline-flex;align-items:center;gap:4px;min-width:0;">
                <span style="width:7px;height:7px;border-radius:9999px;background:${colorHeatmapProducto(ca.pKey, ca.intensidad)};display:inline-block;flex-shrink:0;"></span>
                <span style="font-weight:700;color:#1D1D1F;">${ca.producto}</span>
              </span>
              <strong style="font-family:monospace;color:#1D1D1F;flex-shrink:0;">${ca.cantidad} u</strong>
            </div>
          `).join('')}
        </div>`
      : ''

    const html = `
      <div style="font-size:11px;line-height:1.35;min-width:185px;">
        <div style="font-weight:800;color:#1D1D1F;">${v.cliente_id} · ${v.cliente}</div>
        <div style="color:#6E6E73;font-size:10px;margin-top:2px;">
          <span style="display:inline-block;padding:1px 5px;border-radius:4px;background:${colorCanal(v.canal)};color:#fff;font-weight:700;margin-right:4px;">${v.canal}</span>
          <strong>${v.ruta}</strong> · ${v.dia_visita}
        </div>
        <div style="margin-top:4px;font-family:monospace;font-size:10px;color:#1D1D1F;">
          Distancia: <strong>${Math.round(v.distancia_m)} m</strong><br/>
          Mes ant.: <strong>${v.compro_mes_anterior ? `Bs ${formatNum(v.monto_mes_anterior, 2)} (${v.skus_mes_anterior} SKUs)` : 'Sin compra'}</strong>
        </div>
        ${detalleCalorHtml}
      </div>
    `
    marker.bindTooltip(html, { direction: 'top', offset: [0, -6] })
    marker.bindPopup(html)
    marker.on('click', (e) => {
      L.DomEvent.stopPropagation(e)
    })
    marker.addTo(vecinosLayerGroup)
  })

  // 3. Pin principal del cliente evaluado
  const targetIcon = L.divIcon({
    className: 'nexo-infaltable-target-pin',
    html: `<div style="width:22px;height:22px;border-radius:9999px;background:#1D1D1F;border:3px solid #FFFFFF;box-shadow:0 0 0 3px rgba(0,113,227,0.45),0 4px 10px rgba(0,0,0,0.35);display:flex;align-items:center;justify-content:center;">
      <div style="width:7px;height:7px;border-radius:9999px;background:#38BDF8;"></div>
    </div>`,
    iconSize: [22, 22],
    iconAnchor: [11, 11],
  })

  const targetMarker = L.marker([lat0, lng0], { icon: targetIcon, zIndexOffset: 1000 })
  targetMarker.bindTooltip(
    `<div style="font-size:11px;line-height:1.3;">
      <div style="font-size:9px;text-transform:uppercase;font-weight:800;color:#0071E3;">Cliente Evaluado</div>
      <strong>${cli.cliente_id}</strong> · ${cli.cliente}<br/>
      <span style="color:#6E6E73;">${cli.ruta} · ${cli.canal} · ${cli.dia_visita}</span>
    </div>`,
    { direction: 'top', offset: [0, -12] }
  )
  targetMarker.on('click', (e) => {
    L.DomEvent.stopPropagation(e)
  })
  targetMarker.addTo(highlightLayerGroup)

  if (ajustarVista) {
    map.fitBounds(circulo.getBounds(), { paddingTopLeft: [40, 40], paddingBottomRight: [window.innerWidth >= 640 ? 470 : 40, 40], maxZoom: 16 })
  }
}

async function seleccionarCliente(c) {
  clienteSeleccionado.value = c
  tabAnalisis.value = 'pareto'
  busquedaVecino.value = ''
  productoResaltadoKey.value = null
  renderRecorrido()
  renderClientes()
  await cargarAnalisisCliente(c.cliente_id, c.ruta, true)
}

async function cargarAnalisisCliente(clienteId, ruta, ajustarVista = true) {
  const reqId = ++analisisSequence
  cargandoAnalisis.value = true
  errorAnalisis.value = ''

  try {
    const res = await axios.post('/supervisor/nexo/mapa-infaltables/data', {
      cliente_id: Number(clienteId),
      fecha_corte: fechaCorte.value,
      radio_metros: radioMetros.value,
      ruta: ruta ? String(ruta) : undefined,
    })
    if (reqId !== analisisSequence) return
    datosAnalisis.value = res.data
    if (res.data?.cliente && clienteSeleccionado.value && Number(clienteSeleccionado.value.cliente_id) === Number(clienteId)) {
      clienteSeleccionado.value = {
        ...clienteSeleccionado.value,
        nombre: clienteSeleccionado.value.nombre || res.data.cliente.cliente,
        ruta: clienteSeleccionado.value.ruta || res.data.cliente.ruta,
        dia_norm: clienteSeleccionado.value.dia_norm || res.data.cliente.dia_visita,
        latitud: clienteSeleccionado.value.latitud ?? res.data.cliente.latitud,
        longitud: clienteSeleccionado.value.longitud ?? res.data.cliente.longitud,
        tiene_gps: Boolean(res.data.cliente.geo_valido),
      }
    }
    renderRadioYVecinos(ajustarVista)
  } catch (err) {
    if (reqId !== analisisSequence) return
    console.error('[MapaInfaltables] Error analizando cliente:', err)
    errorAnalisis.value = err?.response?.data?.message || 'No se pudo cargar el Pareto Infaltable (PPA) del cliente.'
  } finally {
    if (reqId === analisisSequence) {
      cargandoAnalisis.value = false
    }
  }
}

function analizarVecinoDirecto(v) {
  seleccionarCliente({
    cliente_id: v.cliente_id,
    nombre: v.cliente,
    ruta: v.ruta,
    dia_norm: v.dia_visita,
    latitud: v.latitud,
    longitud: v.longitud,
    tiene_gps: Boolean(v.latitud && v.longitud),
    estado: 'Activo',
  })
}

function urlMatrizNexo(cli = null) {
  const params = new URLSearchParams()
  const targetCli = cli || clienteSeleccionado.value
  const rutaTarget = targetCli?.ruta || leyendaFiltro.value?.ruta || (filtroRutas.value.length === 1 ? filtroRutas.value[0] : '')
  if (rutaTarget) params.set('ruta', String(rutaTarget))
  if (targetCli?.cliente_id) params.set('cliente_id', String(targetCli.cliente_id))
  if (fechaCorte.value) params.set('fecha_corte', String(fechaCorte.value))
  const qs = params.toString()
  return qs ? `/supervisor/nexo/coberturas-core?${qs}` : '/supervisor/nexo/coberturas-core'
}

function cerrarDetalleCliente() {
  clienteSeleccionado.value = null
  datosAnalisis.value = null
  productoResaltadoKey.value = null
  errorAnalisis.value = ''
  if (radioLayerGroup) radioLayerGroup.clearLayers()
  if (vecinosLayerGroup) vecinosLayerGroup.clearLayers()
  if (highlightLayerGroup) highlightLayerGroup.clearLayers()
  renderRecorrido()
  renderClientes()
}

function cambiarRadio(metros) {
  radioMetros.value = metros
  if (clienteSeleccionado.value) {
    cargarAnalisisCliente(clienteSeleccionado.value.cliente_id, clienteSeleccionado.value.ruta, true)
  }
}

function recargarAnalisisSiActivo() {
  if (clienteSeleccionado.value) {
    cargarAnalisisCliente(clienteSeleccionado.value.cliente_id, clienteSeleccionado.value.ruta, false)
  }
}

function toggleResaltarProducto(pKey) {
  productoResaltadoKey.value = productoResaltadoKey.value === pKey ? null : pKey
}

function enfocarVecinoEnMapa(v) {
  if (!map || !v?.latitud || !v?.longitud) return
  map.flyTo([Number(v.latitud), Number(v.longitud)], 17, { duration: 0.45 })
}

function abrirFotosCliente(c) {
  clienteParaFotos.value = c
  modalFotosVisible.value = true
}

function ajustarEncuadre() {
  if (!map) return
  const bounds = L.latLngBounds([])

  if (filtrosAplicados.value.verFronteras) {
    fronterasLayerByRuta.forEach(layer => {
      try {
        const b = layer.getBounds()
        if (b && b.isValid()) bounds.extend(b)
      } catch {}
    })
  }

  clientesConGpsVisibles.value.forEach(c => {
    bounds.extend([Number(c.latitud), Number(c.longitud)])
  })

  if (bounds.isValid()) {
    map.fitBounds(bounds, { padding: [36, 36], maxZoom: 16 })
  }
}

function enfocarRuta(ruta) {
  if (!map) return
  const key = norm(ruta)
  const poly = fronterasLayerByRuta.get(key)
  if (poly) {
    try {
      const b = poly.getBounds()
      if (b && b.isValid()) {
        map.fitBounds(b, { padding: [44, 44], maxZoom: 16 })
        return
      }
    } catch {}
  }

  const pts = clientesConGpsVisibles.value.filter(c => norm(c.ruta) === key)
  if (pts.length > 0) {
    const b = L.latLngBounds(pts.map(c => [Number(c.latitud), Number(c.longitud)]))
    if (b.isValid()) map.fitBounds(b, { padding: [44, 44], maxZoom: 16 })
  }
}

function enfocarRutaDia(ruta, diaKey) {
  if (!map) return
  const rKey = norm(ruta)
  const dKey = normDia(diaKey)
  const pts = clientesConGpsVisibles.value.filter(c => norm(c.ruta) === rKey && normDia(c.dia_norm) === dKey)
  if (pts.length > 0) {
    const b = L.latLngBounds(pts.map(c => [Number(c.latitud), Number(c.longitud)]))
    if (b.isValid()) map.fitBounds(b, { padding: [48, 48], maxZoom: 16 })
  }
}

async function consultarDatos(abrirClienteInicial = false) {
  const reqId = ++requestSequence
  menuAbierto.value = null
  filtrosMovilAbiertos.value = false
  cargando.value = true
  errorMsg.value = null
  cerrarDetalleCliente()

  const snapshot = {
    canales: [...filtroCanales.value],
    rutas: [...filtroRutas.value],
    dias: [...filtroDias.value],
    estado: filtroEstado.value,
    colorPor: filtroColorPor.value,
    verFronteras: Boolean(filtroVerFronteras.value),
    busqueda: String(filtroBusqueda.value || '').trim(),
  }
  filtrosAplicados.value = snapshot

  const canalesEnviar = (snapshot.canales.length > 0 && snapshot.canales.length < canalesLimpios.value.length)
    ? snapshot.canales
    : []

  const totalRutasCanal = rutasDisponiblesPorCanal.value.length
  const rutasEnviar = (snapshot.rutas.length > 0 && (totalRutasCanal === 0 || snapshot.rutas.length < totalRutasCanal))
    ? snapshot.rutas
    : []

  const diasEnviar = (snapshot.dias.length > 0 && snapshot.dias.length < DIAS_SEMANA_CONFIG.length)
    ? snapshot.dias
    : []

  try {
    const res = await axios.post('/supervisor/nexo/mapa-infaltables/padron', {
      canales: canalesEnviar,
      rutas: rutasEnviar,
      dias: diasEnviar,
      ver_frontera_rutas: snapshot.verFronteras,
      ver_frontera_dias: false,
      solo_activos: snapshot.estado === 'activos',
      estado_cliente: snapshot.estado,
      modo_vista: 'original',
    })

    if (reqId !== requestSequence) return

    clientes.value = res.data?.clientes || []
    fronterasRutas.value = snapshot.verFronteras ? (res.data?.fronteras_rutas || []) : []
    leyendaFiltro.value = null

    renderFronteras()
    renderRecorrido()
    renderClientes()

    if (abrirClienteInicial && props.cliente_id_inicial) {
      const match = clientes.value.find(c => Number(c.cliente_id) === Number(props.cliente_id_inicial))
      if (match) {
        await seleccionarCliente(match)
        return
      }
      await seleccionarCliente({
        cliente_id: props.cliente_id_inicial,
        nombre: `Cliente #${props.cliente_id_inicial}`,
        ruta: props.ruta_inicial || '',
        dia_norm: '',
        tiene_gps: false,
      })
      return
    }

    if (snapshot.busqueda && clientesConGpsVisibles.value.length === 1) {
      const unico = clientesConGpsVisibles.value[0]
      await seleccionarCliente(unico)
    } else {
      ajustarEncuadre()
    }
  } catch (err) {
    if (reqId !== requestSequence) return
    console.error('[MapaInfaltables] Error al consultar datos:', err)
    errorMsg.value = err?.response?.data?.message || err?.message || 'Error al cargar el padrón y fronteras.'
  } finally {
    if (reqId === requestSequence) {
      cargando.value = false
    }
  }
}

function handleClickOutside(e) {
  if (!menuAbierto.value) return
  const target = e.target
  const dentroCanal = canalMenuRef.value && canalMenuRef.value.contains(target)
  const dentroRutas = rutasMenuRef.value && rutasMenuRef.value.contains(target)
  const dentroDias = diasMenuRef.value && diasMenuRef.value.contains(target)
  if (!dentroCanal && !dentroRutas && !dentroDias) {
    menuAbierto.value = null
  }
}

function handleKeyDown(e) {
  if (e.key === 'Escape') {
    if (menuAbierto.value) {
      menuAbierto.value = null
    } else if (clienteSeleccionado.value) {
      cerrarDetalleCliente()
    }
  }
}

function handleWindowResize() {
  if (map) {
    map.invalidateSize()
  }
}

watch(mostrarEtiquetasRuta, () => {
  renderFronteras()
})

watch(mostrarLineasRecorrido, () => {
  renderRecorrido()
})

watch([soloVecinosCompradores, productoResaltadoKey], () => {
  if (clienteSeleccionado.value && datosAnalisis.value) {
    renderRadioYVecinos(false)
  }
})

watch(filtrosMovilAbiertos, async () => {
  await nextTick()
  if (map) {
    map.invalidateSize()
  }
})

onMounted(async () => {
  registerRutasCatalogo(props.catalogo_rutas)
  document.addEventListener('pointerdown', handleClickOutside, true)
  document.addEventListener('keydown', handleKeyDown)
  window.addEventListener('resize', handleWindowResize)
  await nextTick()
  initMap()
  await consultarDatos(Boolean(props.cliente_id_inicial))
})

onBeforeUnmount(() => {
  document.removeEventListener('pointerdown', handleClickOutside, true)
  document.removeEventListener('keydown', handleKeyDown)
  window.removeEventListener('resize', handleWindowResize)
  if (map) {
    map.remove()
    map = null
  }
})
</script>

<style>
.nexo-ruta-tooltip {
  background: rgba(255, 255, 255, 0.88);
  backdrop-filter: blur(6px);
  border: 1px solid rgba(15, 23, 42, 0.12);
  border-radius: 6px;
  padding: 1px 6px;
  box-shadow: 0 2px 6px rgba(15, 23, 42, 0.12);
}
.nexo-ruta-tooltip::before {
  display: none;
}
.nexo-orden-pin,
.nexo-infaltable-target-pin {
  background: transparent;
  border: none;
}
</style>
