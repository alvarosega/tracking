<template>
  <SupervisorLayout title="Avance > Paretos & Scoring Multicriterio">
    <div class="space-y-2.5 font-sans">
      <!-- ── Barra de Filtros Centralizada (Fechas, Canales, Rutas, Clientes, Búsqueda) ── -->
      <AvanceFiltrosBar :menu-extra-abierto="menuClientesAbierto" @consultar="ejecutarConsulta">
        <template #after-rutas>
          <!-- Selector de Clientes (Multiselección con Buscador) -->
          <div
            class="relative inline-block text-left"
            :class="menuClientesAbierto ? 'z-[101]' : 'z-10'"
            ref="clientesDropdownRef"
          >
            <button
              type="button"
              @click="menuClientesAbierto = !menuClientesAbierto"
              class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
            >
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Clientes:</span>
              <span class="max-w-[130px] truncate text-[11px] font-bold text-[#0071E3]">{{ etiquetaClientesSeleccionados }}</span>
              <svg
                class="w-3 h-3 text-[#86868B] transition-transform duration-200 pointer-events-none"
                :class="menuClientesAbierto ? 'rotate-180 text-[#0071E3]' : ''"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
              </svg>
            </button>

            <!-- Dropdown Clientes -->
            <div
              v-if="menuClientesAbierto"
              class="absolute top-full left-0 mt-2 w-72 glass-dropdown rounded-[14px] z-[102] p-2 space-y-1 shadow-float bg-white/95 border border-black/[0.08]"
            >
              <div class="flex items-center justify-between px-1.5 pb-1.5 border-b border-black/[0.06] text-[10px]">
                <button type="button" @click="seleccionarTodosClientes" class="text-[#0071E3] font-bold hover:underline cursor-pointer">
                  Marcar todos
                </button>
                <button type="button" @click="deseleccionarTodosClientes" class="text-[#86868B] font-semibold hover:underline cursor-pointer">
                  Desmarcar todos
                </button>
              </div>

              <div class="relative pt-0.5">
                <input
                  v-model="filtroTextoCliente"
                  type="text"
                  placeholder="Buscar por código o nombre..."
                  class="w-full text-[10px] bg-white/90 rounded-[8px] px-2.5 py-1.5 focus:outline-none font-medium border border-black/[0.08] placeholder-[#86868B]"
                />
              </div>

              <div class="max-h-56 overflow-y-auto custom-scroll space-y-0.5 pt-1">
                <label
                  v-for="c in clientesOpcionesFiltradas"
                  :key="c.cliente_id"
                  class="flex items-center gap-2 px-2 py-1.5 rounded-[8px] hover:bg-blue-500/10 cursor-pointer text-[11px] transition-colors"
                >
                  <input
                    type="checkbox"
                    :checked="esClienteMarcado(c.cliente_id)"
                    @change="toggleCliente(c.cliente_id)"
                    class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer shrink-0"
                  />
                  <div class="truncate flex-1">
                    <span class="font-mono font-bold text-[#0071E3] mr-1">[{{ c.cliente_id }}]</span>
                    <span class="font-semibold text-[#1D1D1F]">{{ c.cliente }}</span>
                    <span v-if="c.ruta" class="text-[9px] text-[#86868B] ml-1">({{ c.ruta }})</span>
                  </div>
                </label>
                <div v-if="clientesOpcionesFiltradas.length === 0" class="py-3 text-center text-[10px] text-[#86868B]">
                  No se encontraron clientes
                </div>
              </div>

              <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9px] text-[#86868B] px-1 font-mono">
                <span>{{ clientesOpcionesDisponibles.length }} clientes</span>
                <button type="button" @click="menuClientesAbierto = false" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">
                  Cerrar
                </button>
              </div>
            </div>
          </div>
        </template>
      </AvanceFiltrosBar>

      <!-- ── Barra Superior: Pestañas (Matriz / Mapa), Filtros Contextuales y Conteo ── -->
      <section class="relative z-20 apple-glass-card rounded-[14px] p-2 shadow-xs flex flex-wrap items-center justify-between gap-2 border border-black/[0.06]">
        <!-- Pestañas Principales: Matriz por Ruta y Día | Mapa Analítico -->
        <div class="flex items-center gap-1.5">
          <div class="inline-flex apple-segmented p-0.5 rounded-[9px] text-[11px]">
            <button
              type="button"
              @click="cambiarVista('tabla')"
              class="px-3 py-1 rounded-[7px] transition-all cursor-pointer font-bold flex items-center gap-1.5"
              :class="vistaActiva === 'tabla'
                ? 'apple-segmented-active text-[#0071E3]'
                : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18M10 3v18M5 3h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2z" />
              </svg>
              <span>Matriz por Ruta y Día</span>
            </button>
            <button
              type="button"
              @click="cambiarVista('mapa')"
              class="px-3 py-1 rounded-[7px] transition-all cursor-pointer font-bold flex items-center gap-1.5"
              :class="vistaActiva === 'mapa'
                ? 'apple-segmented-active text-[#0071E3]'
                : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            >
              <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7" />
              </svg>
              <span>Mapa Analítico</span>
            </button>
          </div>
        </div>

        <!-- Filtros Contextuales -->
        <div class="flex items-center gap-2 text-[11px]">
          <!-- Selector Tipo de Negocio -->
          <div
            v-if="tiposNegocioDisponibles.length > 0"
            class="flex items-center gap-1.5 apple-control-pill rounded-[8px] px-2.5 py-1"
          >
            <label class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Negocio:</label>
            <select
              v-model="filtroTipoNegocio"
              class="bg-transparent text-[11px] font-bold text-[#1D1D1F] cursor-pointer focus:outline-none max-w-[120px] truncate"
            >
              <option value="">Todos</option>
              <option v-for="t in tiposNegocioDisponibles" :key="t" :value="t">{{ t }}</option>
            </select>
          </div>

          <!-- Toggle Inactivos -->
          <label class="flex items-center gap-1.5 px-2.5 py-1 rounded-[8px] apple-control-pill cursor-pointer text-[11px] font-semibold text-[#1D1D1F]">
            <input
              type="checkbox"
              v-model="mostrarInactivos"
              class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer"
            />
            <span class="hidden sm:inline">Mostrar Inactivos</span>
            <span class="sm:hidden">Inactivos</span>
          </label>
        </div>

        <!-- Universo Evaluado Badge -->
        <div class="flex items-center gap-2 text-[11px]">
          <span class="px-2.5 py-1 rounded-[8px] bg-sky-50 border border-sky-200 text-[#0071E3] font-bold font-mono">
            Evaluado: <strong class="text-[#0071E3]">{{ clientesFiltrados.length }}</strong> cl.
          </span>
        </div>
      </section>

      <!-- SKELETON LOADER -->
      <div v-if="cargando" class="apple-glass-card rounded-[14px] p-4 animate-pulse space-y-2">
        <div class="h-8 bg-black/[0.04] rounded-lg"></div>
        <div v-for="row in 7" :key="row" class="h-10 bg-black/[0.02] rounded-lg flex items-center px-3 gap-3">
          <div class="h-3 bg-black/[0.08] rounded w-8"></div>
          <div class="h-3 bg-black/[0.08] rounded w-28"></div>
          <div class="h-3 bg-black/[0.08] rounded w-16"></div>
          <div class="h-3 bg-black/[0.08] rounded w-20"></div>
          <div class="h-3 bg-black/[0.08] rounded flex-1"></div>
        </div>
      </div>

      <!-- Error Banner -->
      <div v-else-if="errorMensaje" class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold text-center">
        {{ errorMensaje }}
      </div>

      <!-- CONTENEDOR PRINCIPAL DE PESTAÑAS (MATRIZ | MAPA GIS) -->
      <div
        v-show="!cargando"
        id="paretoSplitContainer"
        class="relative z-10 flex flex-col items-stretch w-full min-h-[580px] h-[calc(100dvh-165px)] rounded-[14px] border border-black/[0.08] shadow-xs overflow-hidden bg-white/95"
      >
        <!-- PESTAÑA 1: MATRIZ ACORDEÓN POR RUTA -> DÍA DE VISITA (pan_ruteo) -> CLIENTE -->
        <section
          v-show="vistaActiva === 'tabla'"
          class="flex flex-col flex-1 min-h-0 w-full overflow-hidden relative bg-white"
        >
          <!-- Encabezado del Panel Tabla -->
          <div class="px-3 py-2 bg-slate-50/90 border-b border-black/[0.06] flex flex-wrap items-center justify-between gap-2 shrink-0">
            <div class="flex items-center gap-2 min-w-0">
              <span class="w-2 h-2 rounded-full bg-[#0071E3] shrink-0"></span>
              <span class="font-bold text-[12px] text-[#1D1D1F] truncate">Matriz por Ruta y Día de Visita</span>
              <span class="text-[10px] font-mono text-[#86868B] hidden sm:inline shrink-0">
                ({{ gruposRutaPareto.length }} rutas · {{ clientesFiltrados.length }} cli)
              </span>
            </div>

            <div class="flex flex-wrap items-center gap-1.5 shrink-0">
              <span
                class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-[7px] bg-white border border-black/[0.08] text-[10px] font-mono text-[#48484A]"
                title="Base de comparación para la columna Crec. vs 4M: promedio de los últimos 4 meses evaluados al mismo corte de días"
              >
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                <span>{{ etiquetaCorteL4m }}</span>
              </span>
            </div>
          </div>

          <!-- Tabla Matriz Acordeón Estilo NEXO (Nivel 1: Ruta -> Nivel 2: Día -> Nivel 3: Cliente -> Nivel 4: 6M) -->
          <div class="flex-1 overflow-x-auto overflow-y-auto custom-scroll relative">
            <table v-if="gruposRutaPareto.length > 0" class="w-full min-w-[740px] text-left border-separate border-spacing-0 font-sans text-[11px]">
              <thead class="bg-[#F8F8FA] text-[#1D1D1F] font-bold text-[9.5px] uppercase tracking-tight sticky top-0 z-20 shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)]">
                <tr>
                  <th class="py-2.5 px-2.5 w-[42px] text-center border-b border-black/[0.08]">#</th>
                  <th
                    @click="toggleSortRuta('ruta')"
                    class="py-2.5 px-2.5 min-w-[175px] border-b border-black/[0.08] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  >
                    <div class="flex items-center gap-1">
                      <span :class="sortRutaCol === 'ruta' ? 'text-[#0071E3]' : ''">Ruta / Preventista</span>
                      <span v-if="sortRutaCol === 'ruta'" class="text-[8px] text-[#0071E3]">{{ sortRutaDir === 'asc' ? '▲' : '▼' }}</span>
                    </div>
                  </th>
                  <th
                    @click="toggleSortRuta('total_clientes')"
                    class="py-2.5 px-2.5 text-right font-mono whitespace-nowrap border-b border-black/[0.08] cursor-pointer hover:bg-black/[0.04] transition-colors w-[80px]"
                  >
                    <span :class="sortRutaCol === 'total_clientes' ? 'text-[#0071E3]' : ''">Clientes</span>
                  </th>
                  <th
                    @click="toggleSortRuta('crecimiento_l4m')"
                    class="py-2.5 px-2.5 text-right font-mono whitespace-nowrap border-b border-black/[0.08] cursor-pointer hover:bg-black/[0.04] transition-colors w-[132px]"
                    title="Crecimiento o decrecimiento del volumen (Bs) vs el promedio al mismo corte de los últimos 4 meses"
                  >
                    <span :class="sortRutaCol === 'crecimiento_l4m' ? 'text-[#0071E3]' : ''">Crec. vs 4M</span>
                  </th>
                  <th
                    @click="toggleSortRuta('venta_mtd')"
                    class="py-2.5 px-2.5 text-right font-mono whitespace-nowrap border-b border-black/[0.08] cursor-pointer hover:bg-black/[0.04] transition-colors w-[108px]"
                  >
                    <span :class="sortRutaCol === 'venta_mtd' ? 'text-[#0071E3]' : ''">Monto Bs</span>
                  </th>
                  <th
                    @click="toggleSortRuta('indice_concentracion')"
                    class="py-2.5 px-2.5 text-right font-mono whitespace-nowrap border-b border-black/[0.08] cursor-pointer hover:bg-black/[0.04] transition-colors w-[108px]"
                    title="Índice de Concentración de Ventas (Pareto 80/20): % de clientes compradores que concentran el 80% de la venta"
                  >
                    <span :class="sortRutaCol === 'indice_concentracion' ? 'text-[#0071E3]' : ''">Índ. Conc.</span>
                  </th>
                  <th
                    @click="toggleSortRuta('drop_size')"
                    class="py-2.5 px-2.5 text-right font-mono whitespace-nowrap border-b border-black/[0.08] cursor-pointer hover:bg-black/[0.04] transition-colors w-[92px]"
                  >
                    <span :class="sortRutaCol === 'drop_size' ? 'text-[#0071E3]' : ''">Drop Size</span>
                  </th>
                </tr>
              </thead>

              <tbody class="divide-y divide-black/[0.04] bg-white">
                <template v-for="(r, rIdx) in gruposRutaPareto" :key="r.ruta">
                  <!-- NIVEL 1: FILA DE RUTA -->
                  <tr
                    @click="toggleRutaPareto(r.ruta)"
                    class="hover:bg-blue-50/40 transition-colors cursor-pointer"
                    :class="[
                      rutaExpandida === r.ruta ? 'bg-[#F8F8FA]' : '',
                      rutaExpandida !== null && rutaExpandida !== r.ruta ? 'opacity-45' : ''
                    ]"
                  >
                    <td class="py-2 px-2.5 text-center font-mono text-[10px] text-[#86868B] whitespace-nowrap">
                      <span
                        class="inline-flex items-center justify-center w-4 h-4 mr-0.5 rounded text-[#6E6E73] transition-transform duration-200"
                        :class="rutaExpandida === r.ruta ? 'rotate-90 text-[#0071E3]' : ''"
                      >
                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                          <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                        </svg>
                      </span>
                      <span>{{ rIdx + 1 }}</span>
                    </td>

                    <td class="py-2 px-2.5">
                      <div class="flex items-center gap-1.5">
                        <span class="font-bold text-[#1D1D1F]">{{ r.ruta }}</span>
                        <span class="text-[8.5px] font-mono px-1.5 py-0.2 rounded bg-black/[0.04] text-[#6E6E73]">{{ r.canal }}</span>
                      </div>
                      <div class="text-[10px] text-[#6E6E73] leading-snug break-words">{{ r.vendedor }}</div>
                    </td>

                    <td class="py-2 px-2.5 text-right font-mono font-semibold text-[#48484A] whitespace-nowrap">
                      {{ r.total_clientes }} Cli
                    </td>

                    <!-- Crecimiento / Decrecimiento de Volumen vs Corte 4M -->
                    <td
                      class="py-2 px-2.5 text-right font-mono whitespace-nowrap"
                      :title="getTooltipCrecimiento(r.crecimiento_l4m, `la ruta ${r.ruta}`)"
                    >
                      <template v-if="r.crecimiento_l4m && r.crecimiento_l4m.var_pct !== null">
                        <span
                          class="inline-block px-1.5 py-0.5 rounded-[5px] text-[10px] font-bold"
                          :class="getClaseBadgeCrecimiento(r.crecimiento_l4m)"
                        >
                          {{ r.crecimiento_l4m.estado === 'NUEVO' ? 'NUEVO' : `${r.crecimiento_l4m.var_pct > 0 ? '+' : ''}${r.crecimiento_l4m.var_pct.toFixed(1)}%` }}
                        </span>
                        <div class="text-[8.5px] text-[#86868B] mt-0.5">
                          {{ formatDifBs(r.crecimiento_l4m.dif_bs) }}
                        </div>
                      </template>
                      <span v-else class="text-[#C7C7CC]">-</span>
                    </td>

                    <td class="py-2 px-2.5 text-right font-mono font-bold text-[#1D1D1F] whitespace-nowrap">
                      Bs {{ formatNum(r.venta_mtd) }}
                    </td>

                    <td
                      class="py-2 px-2.5 text-right font-mono whitespace-nowrap"
                      :title="getTooltipConcentracion(r.concentracion, `la ruta ${r.ruta}`)"
                    >
                      <template v-if="r.concentracion && r.concentracion.indice !== null">
                        <span
                          class="inline-block px-1.5 py-0.5 rounded-[5px] text-[10px] font-bold"
                          :class="getClaseBadgeConcentracion(r.concentracion)"
                        >
                          {{ r.concentracion.indice.toFixed(1) }}%
                        </span>
                        <div class="text-[8.5px] text-[#86868B] mt-0.5">
                          {{ r.concentracion.clientes_80 }}/{{ r.concentracion.clientes_con_venta }} cli
                        </div>
                      </template>
                      <span v-else class="text-[#C7C7CC]">-</span>
                    </td>

                    <td class="py-2 px-2.5 text-right font-mono font-semibold text-[#48484A] whitespace-nowrap">
                      Bs {{ formatNum(r.drop_size) }}
                    </td>
                  </tr>

                  <!-- NIVEL 2: DÍAS DE VISITA DE LA RUTA (pan_ruteo) -->
                  <tr v-if="rutaExpandida === r.ruta" class="bg-black/[0.02]">
                    <td colspan="7" class="py-2 pl-3 pr-0 border-y border-black/[0.08]">
                      <div class="bg-white rounded-l-[10px] border-y border-l-2 border-l-[#0071E3]/40 border-black/[0.08] overflow-hidden shadow-2xs">
                        <table class="w-full text-left border-collapse text-[10.5px]">
                          <thead class="bg-[#F8F8FA] text-[#48484A] font-bold uppercase text-[9px] tracking-tight border-b border-black/[0.06]">
                            <tr>
                              <th class="py-1.5 px-2.5 w-[42px] text-center">#</th>
                              <th class="py-1.5 px-2.5 font-sans text-[#1D1D1F] min-w-[140px]">Día de Visita (pan_ruteo)</th>
                              <th class="py-1.5 px-2.5 text-right font-mono w-[80px]">Clientes</th>
                              <th
                                class="py-1.5 px-2.5 text-right font-mono w-[132px]"
                                title="Crecimiento o decrecimiento del volumen (Bs) del día vs el promedio al mismo corte de los últimos 4 meses"
                              >
                                Crec. vs 4M
                              </th>
                              <th class="py-1.5 px-2.5 text-right font-mono w-[108px]">Monto Bs</th>
                              <th
                                class="py-1.5 px-2.5 text-right font-mono w-[108px]"
                                title="Índice de Concentración de Ventas (Pareto 80/20): % de clientes compradores que concentran el 80% de la venta del día"
                              >
                                Índ. Conc.
                              </th>
                              <th class="py-1.5 px-2.5 text-right font-mono w-[92px]">Drop Size</th>
                            </tr>
                          </thead>

                          <tbody class="divide-y divide-black/[0.04] bg-white">
                            <template v-for="(g, gIdx) in r.dias" :key="g.key">
                              <!-- Fila de Día de Visita -->
                              <tr
                                @click="toggleDiaPareto(g.key)"
                                class="hover:bg-black/[0.025] transition-colors cursor-pointer"
                                :class="[
                                  diaExpandidoKey === g.key ? 'bg-[#F8F8FA]' : '',
                                  diaExpandidoKey !== null && diaExpandidoKey !== g.key ? 'opacity-45' : ''
                                ]"
                              >
                                <td class="py-2 px-2.5 text-center font-mono text-[10px] text-[#86868B] whitespace-nowrap">
                                  <span
                                    class="inline-flex items-center justify-center w-4 h-4 mr-0.5 rounded text-[#6E6E73] transition-transform duration-150"
                                    :class="diaExpandidoKey === g.key ? 'rotate-90 text-[#0071E3]' : ''"
                                  >
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                  </span>
                                  <span>{{ gIdx + 1 }}</span>
                                </td>

                                <td class="py-2 px-2.5 font-sans font-bold text-[#1D1D1F]">
                                  {{ g.dia }}
                                </td>

                                <td class="py-2 px-2.5 text-right font-mono font-medium text-[#48484A] whitespace-nowrap">
                                  {{ g.total_clientes }} Cli
                                </td>

                                <!-- Crecimiento / Decrecimiento de Volumen vs Corte 4M en este Día -->
                                <td
                                  class="py-2 px-2.5 text-right font-mono whitespace-nowrap"
                                  :title="getTooltipCrecimiento(g.crecimiento_l4m, `${g.dia} (${r.ruta})`)"
                                >
                                  <template v-if="g.crecimiento_l4m && g.crecimiento_l4m.var_pct !== null">
                                    <span
                                      class="inline-block px-1.5 py-0.5 rounded-[5px] text-[10px] font-bold"
                                      :class="getClaseBadgeCrecimiento(g.crecimiento_l4m)"
                                    >
                                      {{ g.crecimiento_l4m.estado === 'NUEVO' ? 'NUEVO' : `${g.crecimiento_l4m.var_pct > 0 ? '+' : ''}${g.crecimiento_l4m.var_pct.toFixed(1)}%` }}
                                    </span>
                                    <div class="text-[8.5px] text-[#86868B] mt-0.5">
                                      {{ formatDifBs(g.crecimiento_l4m.dif_bs) }}
                                    </div>
                                  </template>
                                  <span v-else class="text-[#C7C7CC]">-</span>
                                </td>

                                <td class="py-2 px-2.5 text-right font-mono font-bold text-[#1D1D1F] whitespace-nowrap">
                                  Bs {{ formatNum(g.venta_mtd) }}
                                </td>

                                <td
                                  class="py-2 px-2.5 text-right font-mono whitespace-nowrap"
                                  :title="getTooltipConcentracion(g.concentracion, `${g.dia} (${r.ruta})`)"
                                >
                                  <template v-if="g.concentracion && g.concentracion.indice !== null">
                                    <span
                                      class="inline-block px-1.5 py-0.5 rounded-[5px] text-[10px] font-bold"
                                      :class="getClaseBadgeConcentracion(g.concentracion)"
                                    >
                                      {{ g.concentracion.indice.toFixed(1) }}%
                                    </span>
                                    <div class="text-[8.5px] text-[#86868B] mt-0.5">
                                      {{ g.concentracion.clientes_80 }}/{{ g.concentracion.clientes_con_venta }} cli
                                    </div>
                                  </template>
                                  <span v-else class="text-[#C7C7CC]">-</span>
                                </td>

                                <td class="py-2 px-2.5 text-right font-mono font-semibold text-[#48484A] whitespace-nowrap">
                                  Bs {{ formatNum(g.drop_size) }}
                                </td>
                              </tr>

                              <!-- NIVEL 3: CLIENTES DEL DÍA (CON RANGO ACTIVO + DESGLOSE 6M) -->
                              <tr v-if="diaExpandidoKey === g.key" class="bg-[#F8F8FA]/80">
                                <td colspan="7" class="py-2 pl-3 pr-0 border-y border-black/[0.06]">
                                  <div class="bg-white rounded-l-[10px] border-y border-l-2 border-l-[#0071E3]/25 border-black/[0.07] overflow-hidden shadow-2xs">
                                    <!-- Barra interna del día: Buscador + Filtro Rápido por Rango -->
                                    <div class="px-2.5 py-2 bg-[#F8F8FA] border-b border-black/[0.06] flex flex-wrap items-center justify-between gap-2">
                                      <div class="relative min-w-[160px] flex-1 max-w-[220px]" @click.stop>
                                        <input
                                          v-model="busquedaClienteDia"
                                          type="text"
                                          placeholder="Buscar cliente o ID..."
                                          class="apple-control-pill rounded-[7px] pl-6 pr-2 py-1 text-[10px] w-full text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3]/30 font-sans"
                                        />
                                        <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                      </div>

                                      <!-- Chips Interactivos de Crecimiento del Día -->
                                      <div class="flex flex-wrap items-center gap-1 text-[9.5px]">
                                        <button
                                          type="button"
                                          @click.stop="filtroCrecDia = ''"
                                          class="px-2 py-0.5 rounded-[6px] font-bold border transition-colors cursor-pointer"
                                          :class="filtroCrecDia === ''
                                            ? 'bg-[#1D1D1F] text-white border-[#1D1D1F]'
                                            : 'bg-white text-[#48484A] border-black/[0.08] hover:bg-black/[0.03]'"
                                        >
                                          Todos ({{ g.total_clientes }})
                                        </button>
                                        <button
                                          type="button"
                                          @click.stop="filtroCrecDia = (filtroCrecDia === 'up' ? '' : 'up')"
                                          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-[6px] font-semibold border transition-all cursor-pointer"
                                          :class="filtroCrecDia === 'up'
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-400 ring-1 ring-emerald-300/50'
                                            : 'bg-white text-[#1D1D1F] border-black/[0.08] hover:bg-black/[0.03]'"
                                          title="Clientes con volumen superior al promedio al corte de los últimos 4 meses"
                                        >
                                          <span class="w-2 h-2 rounded-full shrink-0 bg-emerald-500"></span>
                                          <span>Crecen</span>
                                          <span class="font-mono font-bold">({{ g.crecimiento_l4m?.crecen || 0 }})</span>
                                        </button>
                                        <button
                                          type="button"
                                          @click.stop="filtroCrecDia = (filtroCrecDia === 'down' ? '' : 'down')"
                                          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-[6px] font-semibold border transition-all cursor-pointer"
                                          :class="filtroCrecDia === 'down'
                                            ? 'bg-rose-50 text-rose-700 border-rose-400 ring-1 ring-rose-300/50'
                                            : 'bg-white text-[#1D1D1F] border-black/[0.08] hover:bg-black/[0.03]'"
                                          title="Clientes con volumen inferior al promedio al corte de los últimos 4 meses"
                                        >
                                          <span class="w-2 h-2 rounded-full shrink-0 bg-rose-500"></span>
                                          <span>Caen</span>
                                          <span class="font-mono font-bold">({{ g.crecimiento_l4m?.caen || 0 }})</span>
                                        </button>
                                        <button
                                          type="button"
                                          @click.stop="filtroCrecDia = (filtroCrecDia === 'flat' ? '' : 'flat')"
                                          class="inline-flex items-center gap-1 px-2 py-0.5 rounded-[6px] font-semibold border transition-all cursor-pointer"
                                          :class="filtroCrecDia === 'flat'
                                            ? 'bg-slate-100 text-slate-700 border-slate-400 ring-1 ring-slate-300/50'
                                            : 'bg-white text-[#1D1D1F] border-black/[0.08] hover:bg-black/[0.03]'"
                                          title="Clientes sin variación o sin venta en ambos períodos"
                                        >
                                          <span class="w-2 h-2 rounded-full shrink-0 bg-slate-400"></span>
                                          <span>Sin cambio</span>
                                          <span class="font-mono font-bold">({{ g.crecimiento_l4m?.estables || 0 }})</span>
                                        </button>
                                      </div>
                                    </div>

                                    <!-- Tabla de Clientes del Día -->
                                    <div class="overflow-x-auto custom-scroll">
                                      <table class="w-full text-left border-collapse font-sans text-[10.5px]">
                                        <thead class="bg-[#FAFAFA] text-[#6E6E73] font-bold text-[9px] uppercase tracking-tight border-b border-black/[0.06]">
                                          <tr>
                                            <th class="py-1.5 px-1.5 w-7 text-center" title="Desglosar comportamiento 6 meses"></th>
                                            <th class="py-1.5 px-1.5 w-7 text-center">#</th>
                                            <th class="py-1.5 px-2 min-w-[175px]">Cliente</th>
                                            <th class="py-1.5 px-1.5 w-11 text-center">Fotos</th>
                                            <th class="py-1.5 px-2 text-right whitespace-nowrap">Monto Bs</th>
                                            <th
                                              class="py-1.5 px-2 text-right whitespace-nowrap"
                                              title="Participación del cliente sobre la venta total de este día y acumulado Pareto del día"
                                            >
                                              Índ. Conc.
                                            </th>
                                            <th class="py-1.5 px-2 text-right whitespace-nowrap">Drop Size</th>
                                            <th class="py-1.5 px-1.5 text-center whitespace-nowrap">Portafolio</th>
                                            <th class="py-1.5 px-1.5 text-center whitespace-nowrap">Consist.</th>
                                            <th
                                              class="py-1.5 px-2 text-right whitespace-nowrap"
                                              title="Crecimiento o decrecimiento del cliente vs su promedio al mismo corte en los últimos 4 meses"
                                            >
                                              Crec. vs 4M
                                            </th>
                                            <th class="py-1.5 px-1.5 w-9 text-center">GIS</th>
                                          </tr>
                                        </thead>

                                        <tbody class="divide-y divide-black/[0.04] bg-white">
                                          <template v-for="(c, cIdx) in clientesDelDiaFiltrados(g)" :key="`${g.key}-${c.cliente_id}`">
                                            <tr
                                              @click="toggleHistorialCliente(c.cliente_id)"
                                              class="hover:bg-blue-50/50 transition-colors cursor-pointer group"
                                              :class="{ 'bg-blue-50/80 ring-1 ring-inset ring-[#0071E3] font-medium': clienteSeleccionadoId === c.cliente_id }"
                                            >
                                              <!-- Botón Toggle Desglose 6M -->
                                              <td class="py-1.5 px-1 text-center align-middle" @click.stop>
                                                <button
                                                  type="button"
                                                  @click="toggleHistorialCliente(c.cliente_id)"
                                                  class="w-5 h-5 inline-flex items-center justify-center rounded hover:bg-slate-200/80 text-[#86868B] hover:text-[#1D1D1F] transition-all cursor-pointer"
                                                  :title="clientesExpandidos.has(c.cliente_id) ? 'Colapsar historial 6M' : 'Ver comportamiento 6 meses atrás'"
                                                >
                                                  <svg
                                                    class="w-3 h-3 transition-transform duration-200"
                                                    :class="clientesExpandidos.has(c.cliente_id) ? 'rotate-90 text-[#0071E3]' : ''"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    viewBox="0 0 24 24"
                                                  >
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                                                  </svg>
                                                </button>
                                              </td>

                                              <!-- # -->
                                              <td class="py-1.5 px-1.5 text-center text-[#86868B] text-[10px] font-mono align-middle">
                                                {{ cIdx + 1 }}
                                              </td>

                                              <!-- Cliente (completo, sin truncar) -->
                                              <td class="py-1.5 px-2 align-middle">
                                                <div class="font-bold text-[#1D1D1F] whitespace-normal break-words leading-snug">
                                                  {{ c.cliente }}
                                                </div>
                                                <div class="text-[9px] text-[#86868B] flex items-center gap-1 flex-wrap font-mono mt-0.5">
                                                  <span>ID: {{ c.cliente_id }}</span>
                                                  <span
                                                    class="px-1 py-0.2 rounded text-[8.5px] font-bold"
                                                    :class="getClaseParetoBadge(c.clasificacion || c._clase_monto)"
                                                    title="Clase Pareto por Volumen"
                                                  >
                                                    {{ c.clasificacion || c._clase_monto || 'C' }}
                                                  </span>
                                                  <span v-if="c.estado_cliente === 'INACTIVO'" class="px-1 py-0.2 rounded bg-rose-50 text-rose-700 font-bold">
                                                    INACTIVO
                                                  </span>
                                                </div>
                                              </td>

                                              <!-- Fotos -->
                                              <td class="py-1 px-1.5 text-center whitespace-nowrap align-middle" @click.stop>
                                                <button
                                                  v-if="c.cant_fotos > 0 || c.foto_reciente_url"
                                                  type="button"
                                                  @click="abrirModalFotos(c)"
                                                  class="relative group rounded-[6px] overflow-hidden border border-black/10 shadow-2xs hover:border-[#0071E3] hover:scale-105 transition-all cursor-pointer bg-slate-100 inline-flex items-center justify-center p-0.5"
                                                  :title="`Ver histórico de fotografías (${c.cant_fotos || 1} evidencias - Última: ${c.foto_reciente_fecha || 'registrada'})`"
                                                >
                                                  <img
                                                    v-if="c.foto_reciente_url"
                                                    :src="c.foto_reciente_url"
                                                    :alt="'Foto ' + c.cliente"
                                                    class="w-6 h-6 object-cover rounded-[4px]"
                                                    loading="lazy"
                                                  />
                                                  <div v-else class="w-6 h-6 flex items-center justify-center bg-blue-50 text-[#0071E3] rounded-[4px]">
                                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                                    </svg>
                                                  </div>
                                                  <span
                                                    v-if="(c.cant_fotos || 0) > 1"
                                                    class="absolute -top-1 -right-1 bg-[#0071E3] text-white text-[7.5px] font-bold rounded-full min-w-3.5 h-3.5 px-0.5 flex items-center justify-center border border-white font-mono shadow-2xs"
                                                  >
                                                    {{ c.cant_fotos }}
                                                  </span>
                                                </button>
                                                <button
                                                  v-else
                                                  type="button"
                                                  @click="abrirModalFotos(c)"
                                                  class="w-6 h-6 rounded-[6px] bg-black/[0.02] border border-black/[0.06] inline-flex items-center justify-center text-[#86868B] hover:text-[#0071E3] hover:bg-blue-50/50 hover:border-blue-200 transition-all cursor-pointer"
                                                  title="Consultar histórico de fotos de este cliente"
                                                >
                                                  <svg class="w-3.5 h-3.5 text-[#AEAEB2] group-hover:text-[#0071E3]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                                  </svg>
                                                </button>
                                              </td>

                                              <!-- Monto Bs -->
                                              <td class="py-1.5 px-2 text-right font-bold text-[#1D1D1F] whitespace-nowrap font-mono align-middle">
                                                <div>Bs {{ formatNum(c.venta_mtd) }}</div>
                                                <div class="text-[8.5px] text-[#86868B] font-normal">Global: {{ (c.pct_acumulado || 0).toFixed(1) }}%</div>
                                              </td>

                                              <!-- Índice de Concentración (% participación en el día + acumulado día) -->
                                              <td
                                                class="py-1.5 px-2 text-right font-mono whitespace-nowrap align-middle"
                                                :title="Number(c.venta_mtd || 0) > 0
                                                  ? `Participación en ${g.dia}: ${(c._part_dia_pct || 0).toFixed(1)}% (Acumulado día: ${(c._acum_dia_pct || 0).toFixed(1)}%). ${c._es_top80_dia ? 'Integra el núcleo Pareto 80% de este día.' : 'Fuera del 80% principal de este día.'}`
                                                  : `Sin venta facturada en ${g.dia}`"
                                              >
                                                <template v-if="Number(c.venta_mtd || 0) > 0">
                                                  <span
                                                    class="inline-block px-1.5 py-0.5 rounded-[5px] text-[9.5px] font-bold"
                                                    :class="c._es_top80_dia
                                                      ? 'bg-rose-50 text-rose-700 border border-rose-200'
                                                      : 'bg-slate-100 text-[#48484A] border border-black/[0.06]'"
                                                  >
                                                    {{ (c._part_dia_pct || 0).toFixed(1) }}%
                                                  </span>
                                                  <div class="text-[8.5px] text-[#86868B] mt-0.5">
                                                    Acum. {{ (c._acum_dia_pct || 0).toFixed(1) }}%
                                                  </div>
                                                </template>
                                                <span v-else class="text-[#C7C7CC] text-[10px]">0.0%</span>
                                              </td>

                                              <!-- Drop Size (clic abre detalle de facturas) -->
                                              <td class="py-1.5 px-2 text-right font-mono text-[#1D1D1F] whitespace-nowrap text-[10px] align-middle">
                                                <button
                                                  type="button"
                                                  @click.stop="abrirModalFrecuencia(c)"
                                                  class="px-1.5 py-0.5 rounded hover:bg-slate-100 text-[#1D1D1F] cursor-pointer font-mono text-[10px] transition-colors"
                                                  :title="`Drop Size (${c.facturas_efectivas || 0} facturas efectivas) · Clic para ver detalle de facturas`"
                                                >
                                                  Bs {{ formatNum(c.drop_size) }}
                                                </button>
                                              </td>

                                              <!-- Portafolio -->
                                              <td class="py-1.5 px-1.5 text-center whitespace-nowrap align-middle">
                                                <button
                                                  type="button"
                                                  @click.stop="abrirModalAmplitud(c)"
                                                  class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded hover:bg-slate-100 text-[#1D1D1F] cursor-pointer font-mono text-[10px]"
                                                  title="Ver desglose de SKUs y Marcas"
                                                >
                                                  <span><strong>{{ c.skus_distintos || 0 }}</strong>s</span>
                                                  <span class="text-slate-400">/</span>
                                                  <span><strong>{{ c.marcas_distintas || 0 }}</strong>m</span>
                                                </button>
                                              </td>

                                              <!-- Consistencia -->
                                              <td class="py-1.5 px-1.5 text-center whitespace-nowrap font-mono text-[10px] align-middle">
                                                <span
                                                  class="px-1.5 py-0.5 rounded font-bold"
                                                  :class="(c.meses_activos_6m || 0) >= 5 ? 'bg-emerald-50 text-emerald-800' : ((c.meses_activos_6m || 0) >= 3 ? 'bg-amber-50 text-amber-800' : 'bg-slate-100 text-slate-600')"
                                                  :title="`Activo ${c.meses_activos_6m || 0} de 6 meses (6M) y ${c.meses_activos_12m || 0} de 12 meses (12M)`"
                                                >
                                                  {{ c.meses_activos_6m || 0 }}/6m
                                                </span>
                                              </td>

                                              <!-- Crec. vs 4M (corte últimos 4 meses) -->
                                              <td
                                                class="py-1.5 px-2 text-right whitespace-nowrap align-middle font-mono"
                                                :title="getTooltipCrecimientoCliente(c)"
                                              >
                                                <template v-if="c.var_l4m_corte && c.var_l4m_corte.estado !== 'SIN VENTA'">
                                                  <span
                                                    class="inline-block px-1.5 py-0.5 rounded-[5px] text-[9.5px] font-bold"
                                                    :class="getClaseBadgeCrecimiento(c.var_l4m_corte)"
                                                  >
                                                    {{ c.var_l4m_corte.estado === 'NUEVO' ? 'NUEVO' : `${c.var_l4m_corte.var_pct > 0 ? '+' : ''}${Number(c.var_l4m_corte.var_pct || 0).toFixed(1)}%` }}
                                                  </span>
                                                  <div class="text-[8.5px] text-[#86868B] mt-0.5">
                                                    {{ formatDifBs(c.var_l4m_corte.var_bs) }}
                                                  </div>
                                                </template>
                                                <span v-else class="text-[#C7C7CC] text-[10px]">-</span>
                                              </td>

                                              <!-- GIS -->
                                              <td class="py-1.5 px-1 text-center whitespace-nowrap align-middle" @click.stop>
                                                <button
                                                  v-if="c.latitud && c.longitud"
                                                  type="button"
                                                  @click="enfocarClienteEnMapa(c)"
                                                  class="p-1 text-[#0071E3] hover:bg-sky-50 rounded cursor-pointer transition-colors"
                                                  title="Enfocar cliente en el Mapa"
                                                >
                                                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                                  </svg>
                                                </button>
                                                <span v-else class="text-[#C7C7CC] text-[10px] font-mono">-</span>
                                              </td>
                                            </tr>

                                            <!-- NIVEL 4: COMPORTAMIENTO 6 MESES ATRÁS -->
                                            <tr v-if="clientesExpandidos.has(c.cliente_id)" class="bg-slate-50/80 border-b border-black/[0.08]" @click.stop>
                                              <td colspan="11" class="p-3">
                                                <!-- Loading Skeleton -->
                                                <div v-if="cargandoHistorialCliente[c.cliente_id]" class="py-5 flex items-center justify-center gap-2 text-xs text-[#86868B] font-mono bg-white rounded-xl border border-black/[0.06]">
                                                  <svg class="w-4 h-4 animate-spin text-[#0071E3]" fill="none" viewBox="0 0 24 24">
                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                                                  </svg>
                                                  <span>Cargando comportamiento histórico 6 meses...</span>
                                                </div>

                                                <!-- Detalle 6M -->
                                                <div
                                                  v-else-if="historial6mClientes[c.cliente_id]"
                                                  class="rounded-xl border border-black/[0.08] bg-white p-3 shadow-xs space-y-3 font-sans"
                                                >
                                                  <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-black/[0.06]">
                                                    <div class="flex items-center gap-2 min-w-0">
                                                      <span class="w-2 h-2 rounded-full bg-[#0071E3] shrink-0"></span>
                                                      <span class="text-[11px] font-bold text-[#1D1D1F] uppercase tracking-wide truncate">
                                                        Comportamiento Histórico 6 Meses
                                                      </span>
                                                      <span class="text-[10px] text-[#86868B] font-mono shrink-0">
                                                        [{{ c.cliente_id }}]
                                                      </span>
                                                    </div>

                                                    <div class="flex flex-wrap items-center gap-1.5 font-mono text-[10px]">
                                                      <div class="px-2 py-0.5 rounded bg-slate-50 border border-black/[0.06] text-[#1D1D1F]">
                                                        <span class="text-[#86868B]">Total 6M:</span>
                                                        <strong class="text-[#0071E3] ml-1">Bs {{ formatNum(historial6mClientes[c.cliente_id].kpis.total_venta_6m) }}</strong>
                                                      </div>
                                                      <div class="px-2 py-0.5 rounded bg-slate-50 border border-black/[0.06] text-[#1D1D1F]">
                                                        <span class="text-[#86868B]">Prom. Mensual:</span>
                                                        <strong class="ml-1">Bs {{ formatNum(historial6mClientes[c.cliente_id].kpis.promedio_mensual_bs) }}</strong>
                                                      </div>
                                                      <div class="px-2 py-0.5 rounded bg-slate-50 border border-black/[0.06] text-[#1D1D1F]">
                                                        <span class="text-[#86868B]">Meses Activos:</span>
                                                        <strong class="ml-1" :class="historial6mClientes[c.cliente_id].kpis.meses_con_compra >= 5 ? 'text-emerald-700' : (historial6mClientes[c.cliente_id].kpis.meses_con_compra >= 3 ? 'text-amber-700' : 'text-slate-700')">
                                                          {{ historial6mClientes[c.cliente_id].kpis.meses_con_compra }} de 6
                                                        </strong>
                                                      </div>
                                                      <div class="px-2 py-0.5 rounded bg-slate-50 border border-black/[0.06] text-[#1D1D1F]">
                                                        <span class="text-[#86868B]">Facturas:</span>
                                                        <strong class="ml-1">{{ historial6mClientes[c.cliente_id].kpis.total_facturas_6m }}</strong>
                                                      </div>
                                                      <div class="px-2 py-0.5 rounded bg-slate-50 border border-black/[0.06] text-[#1D1D1F]">
                                                        <span class="text-[#86868B]">Drop Promedio:</span>
                                                        <strong class="ml-1">Bs {{ formatNum(historial6mClientes[c.cliente_id].kpis.drop_size_promedio_6m) }}</strong>
                                                      </div>
                                                      <div v-if="historial6mClientes[c.cliente_id].kpis.rutas_6m && historial6mClientes[c.cliente_id].kpis.rutas_6m !== '-'" class="px-2 py-0.5 rounded bg-slate-50 border border-black/[0.06] text-[#1D1D1F]">
                                                        <span class="text-[#86868B]">Rutas 6M:</span>
                                                        <strong class="text-[#0071E3] ml-1">{{ historial6mClientes[c.cliente_id].kpis.rutas_6m }}</strong>
                                                      </div>
                                                    </div>
                                                  </div>

                                                  <div class="overflow-x-auto rounded-lg border border-black/[0.06]">
                                                    <table class="w-full text-left border-collapse text-[10.5px]">
                                                      <thead>
                                                        <tr class="bg-slate-50 border-b border-black/[0.06] text-[9px] uppercase tracking-tight text-[#6E6E73] font-bold">
                                                          <th class="py-1.5 px-2.5">Mes Calendario</th>
                                                          <th class="py-1.5 px-2 text-center">Ruta(s) Facturada(s)</th>
                                                          <th class="py-1.5 px-2.5 text-right">Venta Facturada</th>
                                                          <th class="py-1.5 px-2 text-right">vs Mes Ant.</th>
                                                          <th class="py-1.5 px-2 text-center">Facturas</th>
                                                          <th class="py-1.5 px-2 text-right">Unidades</th>
                                                          <th class="py-1.5 px-2 text-right">Cajas</th>
                                                          <th class="py-1.5 px-2 text-center">SKUs</th>
                                                          <th class="py-1.5 px-2 text-center">Marcas</th>
                                                          <th class="py-1.5 px-2.5 text-right">Drop Size</th>
                                                        </tr>
                                                      </thead>
                                                      <tbody class="divide-y divide-black/[0.04]">
                                                        <tr
                                                          v-for="m in historial6mClientes[c.cliente_id].meses"
                                                          :key="m.ym"
                                                          class="hover:bg-slate-50/80 transition-colors font-mono"
                                                          :class="{ 'bg-sky-50/40 font-semibold': m.es_actual }"
                                                        >
                                                          <td class="py-1.5 px-2.5 whitespace-nowrap">
                                                            <span class="text-[#1D1D1F] font-bold">{{ m.label }}</span>
                                                            <span v-if="m.es_actual" class="ml-1.5 text-[8px] px-1 py-0.2 rounded bg-sky-100 text-[#0071E3] font-sans font-bold">
                                                              Período Activo
                                                            </span>
                                                          </td>
                                                          <td class="py-1.5 px-2 text-center whitespace-nowrap text-[9.5px]">
                                                            <span
                                                              v-if="m.rutas && m.rutas !== '-'"
                                                              class="font-mono font-bold text-[#1D1D1F] px-1.5 py-0.5 rounded bg-slate-100 border border-black/[0.06]"
                                                            >
                                                              {{ m.rutas }}
                                                            </span>
                                                            <span v-else class="text-[#86868B]">-</span>
                                                          </td>
                                                          <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F] whitespace-nowrap">
                                                            Bs {{ formatNum(m.venta_bs) }}
                                                          </td>
                                                          <td class="py-1.5 px-2 text-right whitespace-nowrap text-[9.5px]">
                                                            <span
                                                              v-if="m.var_mom_pct !== null"
                                                              class="font-bold px-1 py-0.2 rounded"
                                                              :class="m.tendencia === 'up' ? 'text-emerald-700 bg-emerald-50' : (m.tendencia === 'down' ? 'text-rose-700 bg-rose-50' : 'text-slate-500 bg-slate-100')"
                                                            >
                                                              {{ m.var_mom_pct > 0 ? '+' : '' }}{{ m.var_mom_pct }}%
                                                            </span>
                                                            <span v-else class="text-[#86868B]">-</span>
                                                          </td>
                                                          <td class="py-1.5 px-2 text-center text-[#1D1D1F] whitespace-nowrap">{{ m.facturas }} fac.</td>
                                                          <td class="py-1.5 px-2 text-right text-[#1D1D1F] whitespace-nowrap">{{ m.unidades }} u.</td>
                                                          <td class="py-1.5 px-2 text-right text-[#1D1D1F] whitespace-nowrap">{{ formatNum(m.cajas) }} cj.</td>
                                                          <td class="py-1.5 px-2 text-center text-[#1D1D1F] whitespace-nowrap">{{ m.skus }}</td>
                                                          <td class="py-1.5 px-2 text-center text-[#1D1D1F] whitespace-nowrap">{{ m.marcas }}</td>
                                                          <td class="py-1.5 px-2.5 text-right text-[#1D1D1F] whitespace-nowrap font-bold">Bs {{ formatNum(m.drop_size) }}</td>
                                                        </tr>
                                                      </tbody>
                                                    </table>
                                                  </div>

                                                  <div v-if="historial6mClientes[c.cliente_id].top_productos && historial6mClientes[c.cliente_id].top_productos.length > 0" class="pt-0.5">
                                                    <div class="text-[9.5px] font-bold text-[#86868B] uppercase tracking-wider mb-1.5 flex items-center justify-between">
                                                      <span>Top Productos Más Comprados (6 Meses)</span>
                                                      <span class="font-normal font-mono text-[8.5px] text-[#86868B]">Ranking por volumen total facturado</span>
                                                    </div>
                                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-2">
                                                      <div
                                                        v-for="p in historial6mClientes[c.cliente_id].top_productos"
                                                        :key="p.producto_id"
                                                        class="p-2 rounded-lg bg-slate-50/70 border border-black/[0.06] text-[10px] flex flex-col justify-between"
                                                      >
                                                        <div>
                                                          <div class="font-bold text-[#1D1D1F] line-clamp-2 leading-tight" :title="p.producto">
                                                            {{ p.producto }}
                                                          </div>
                                                          <div class="text-[9px] text-[#86868B] mt-0.5 truncate font-mono">
                                                            Marca: {{ p.marca || 'S/M' }}
                                                          </div>
                                                        </div>
                                                        <div class="mt-2 pt-1 border-t border-black/[0.04] flex items-center justify-between font-mono text-[9px]">
                                                          <span class="text-[#86868B]">{{ p.unidades }} u. ({{ formatNum(p.cajas) }} cj.)</span>
                                                          <span class="font-bold text-[#0071E3]">Bs {{ formatNum(p.total_bs) }}</span>
                                                        </div>
                                                      </div>
                                                    </div>
                                                  </div>
                                                </div>
                                              </td>
                                            </tr>
                                          </template>

                                          <tr v-if="clientesDelDiaFiltrados(g).length === 0">
                                            <td colspan="11" class="py-5 text-center text-[10.5px] text-[#86868B] font-sans">
                                              No se encontraron clientes en {{ g.dia }} para los filtros aplicados.
                                            </td>
                                          </tr>
                                        </tbody>
                                      </table>
                                    </div>
                                  </div>
                                </td>
                              </tr>
                            </template>
                          </tbody>
                        </table>
                      </div>
                    </td>
                  </tr>
                </template>
              </tbody>

              <!-- TFOOT CONSOLIDADO FIJO -->
              <tfoot class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-20 font-mono tabular-nums shadow-[inset_0_1px_0_rgba(0,0,0,0.08)] text-[10.5px]">
                <tr>
                  <td class="py-2 px-2.5 text-center text-[9.5px] text-[#6E6E73] font-sans">TOT</td>
                  <td class="py-2 px-2.5 text-[10px] text-[#6E6E73] font-sans">
                    CONSOLIDADO ({{ totalesGlobalesPareto.total_rutas }} Rutas)
                  </td>
                  <td class="py-2 px-2.5 text-right whitespace-nowrap text-[#48484A]">
                    {{ totalesGlobalesPareto.total_clientes }} Cli
                  </td>
                  <td
                    class="py-2 px-2.5 text-right whitespace-nowrap"
                    :title="getTooltipCrecimiento(totalesGlobalesPareto.crecimiento_l4m, 'el consolidado global')"
                  >
                    <template v-if="totalesGlobalesPareto.crecimiento_l4m && totalesGlobalesPareto.crecimiento_l4m.var_pct !== null">
                      <span
                        class="inline-block px-1.5 py-0.5 rounded-[5px] text-[10px] font-bold"
                        :class="getClaseBadgeCrecimiento(totalesGlobalesPareto.crecimiento_l4m)"
                      >
                        {{ totalesGlobalesPareto.crecimiento_l4m.estado === 'NUEVO' ? 'NUEVO' : `${totalesGlobalesPareto.crecimiento_l4m.var_pct > 0 ? '+' : ''}${totalesGlobalesPareto.crecimiento_l4m.var_pct.toFixed(1)}%` }}
                      </span>
                      <div class="text-[8.5px] text-[#86868B] font-normal mt-0.5">
                        {{ formatDifBs(totalesGlobalesPareto.crecimiento_l4m.dif_bs) }}
                      </div>
                    </template>
                    <span v-else class="text-[#C7C7CC]">-</span>
                  </td>
                  <td class="py-2 px-2.5 text-right whitespace-nowrap text-[#1D1D1F]">
                    Bs {{ formatNum(totalesGlobalesPareto.venta_mtd) }}
                  </td>
                  <td
                    class="py-2 px-2.5 text-right whitespace-nowrap"
                    :title="getTooltipConcentracion(totalesGlobalesPareto.concentracion, 'el consolidado global')"
                  >
                    <template v-if="totalesGlobalesPareto.concentracion && totalesGlobalesPareto.concentracion.indice !== null">
                      <span
                        class="inline-block px-1.5 py-0.5 rounded-[5px] text-[10px] font-bold"
                        :class="getClaseBadgeConcentracion(totalesGlobalesPareto.concentracion)"
                      >
                        {{ totalesGlobalesPareto.concentracion.indice.toFixed(1) }}%
                      </span>
                      <div class="text-[8.5px] text-[#86868B] font-normal mt-0.5">
                        {{ totalesGlobalesPareto.concentracion.clientes_80 }}/{{ totalesGlobalesPareto.concentracion.clientes_con_venta }} cli
                      </div>
                    </template>
                    <span v-else class="text-[#C7C7CC]">-</span>
                  </td>
                  <td class="py-2 px-2.5 text-right whitespace-nowrap text-[#48484A]">
                    Bs {{ formatNum(totalesGlobalesPareto.drop_size) }}
                  </td>
                </tr>
              </tfoot>
            </table>

            <div v-else class="p-10 text-center text-[#86868B] text-xs">
              No se encontraron clientes con los filtros seleccionados.
            </div>
          </div>

          <!-- Barra Inferior de la Tabla -->
          <div class="px-3 py-1.5 bg-slate-50 border-t border-black/[0.06] flex items-center justify-between gap-2 text-[10.5px] font-mono shrink-0">
            <div class="text-[#86868B]">
              Mostrando: <strong class="text-[#0071E3] font-bold">{{ gruposRutaPareto.length }}</strong> rutas · <strong class="text-[#1D1D1F] font-bold">{{ clientesFiltrados.length }}</strong> clientes
            </div>
            <div class="text-[#86868B] text-[10px] truncate">
              Agrupado por pan_ruteo · {{ etiquetaCorteL4m }}
            </div>
          </div>
        </section>

        <!-- PESTAÑA 2: MAPA GEOESPACIAL GIS (5 MAPAS DE CALOR ANALÍTICOS) -->
        <section
          v-show="vistaActiva === 'mapa'"
          class="flex flex-col flex-1 min-h-0 w-full overflow-hidden relative bg-slate-100"
        >
          <!-- Barra de Control Analítica del Mapa -->
          <div class="p-2 bg-white/95 border-b border-black/[0.06] flex flex-wrap items-center justify-between gap-2 text-[11px] shrink-0 z-20">
            <!-- Selector Principal de los 5 Mapas de Calor -->
            <div class="flex items-center gap-1.5">
              <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Mapa Analítico:</span>
              <select
                v-model="criterioColorMapa"
                @change="alCambiarCriterioMapa"
                class="apple-control-pill rounded-[8px] px-2.5 py-1 text-[11px] font-bold text-[#1D1D1F] cursor-pointer focus:outline-none"
              >
                <option value="volumen">1. Volumen Facturado (Bs / Unid / Cajas)</option>
                <option value="frecuencia">2. Frecuencia de Compra (Facturas Efectivas)</option>
                <option value="penetracion">3. Penetración de Portafolio (SKUs y Marcas)</option>
                <option value="drop_size">4. Drop Size Promedio (Bs / Factura)</option>
                <option value="consistencia">5. Consistencia Histórica (Meses Activos)</option>
              </select>
            </div>

            <!-- Sub-selectores Específicos según el Mapa de Calor Activo -->
            <div class="flex items-center gap-1.5">
              <!-- Sub-selector Volumen -->
              <div v-if="criterioColorMapa === 'volumen'" class="inline-flex apple-segmented p-0.5 rounded-[7px] text-[10.5px]">
                <button
                  type="button"
                  @click="subMetricaVolumen = 'bs'; actualizarCapasMapa(false)"
                  class="px-2 py-0.5 rounded-[5px] cursor-pointer font-bold transition-all"
                  :class="subMetricaVolumen === 'bs' ? 'apple-segmented-active text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#1D1D1F]'"
                >
                  Bs
                </button>
                <button
                  type="button"
                  @click="subMetricaVolumen = 'unidades'; actualizarCapasMapa(false)"
                  class="px-2 py-0.5 rounded-[5px] cursor-pointer font-bold transition-all"
                  :class="subMetricaVolumen === 'unidades' ? 'apple-segmented-active text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#1D1D1F]'"
                >
                  Unidades
                </button>
                <button
                  type="button"
                  @click="subMetricaVolumen = 'cajas'; actualizarCapasMapa(false)"
                  class="px-2 py-0.5 rounded-[5px] cursor-pointer font-bold transition-all"
                  :class="subMetricaVolumen === 'cajas' ? 'apple-segmented-active text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#1D1D1F]'"
                >
                  Cajas
                </button>
              </div>

              <!-- Sub-selector Penetración -->
              <div v-if="criterioColorMapa === 'penetracion'" class="inline-flex apple-segmented p-0.5 rounded-[7px] text-[10.5px]">
                <button
                  type="button"
                  @click="subMetricaPenetracion = 'skus'; actualizarCapasMapa(false)"
                  class="px-2 py-0.5 rounded-[5px] cursor-pointer font-bold transition-all"
                  :class="subMetricaPenetracion === 'skus' ? 'apple-segmented-active text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#1D1D1F]'"
                >
                  SKUs
                </button>
                <button
                  type="button"
                  @click="subMetricaPenetracion = 'marcas'; actualizarCapasMapa(false)"
                  class="px-2 py-0.5 rounded-[5px] cursor-pointer font-bold transition-all"
                  :class="subMetricaPenetracion === 'marcas' ? 'apple-segmented-active text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#1D1D1F]'"
                >
                  Marcas
                </button>
              </div>

              <!-- Sub-selector Consistencia -->
              <div v-if="criterioColorMapa === 'consistencia'" class="inline-flex apple-segmented p-0.5 rounded-[7px] text-[10.5px]">
                <button
                  type="button"
                  @click="subMetricaConsistencia = '6m'; actualizarCapasMapa(false)"
                  class="px-2 py-0.5 rounded-[5px] cursor-pointer font-bold transition-all"
                  :class="subMetricaConsistencia === '6m' ? 'apple-segmented-active text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#1D1D1F]'"
                >
                  6 Meses
                </button>
                <button
                  type="button"
                  @click="subMetricaConsistencia = '12m'; actualizarCapasMapa(false)"
                  class="px-2 py-0.5 rounded-[5px] cursor-pointer font-bold transition-all"
                  :class="subMetricaConsistencia === '12m' ? 'apple-segmented-active text-[#1D1D1F]' : 'text-[#86868B] hover:text-[#1D1D1F]'"
                >
                  12 Meses
                </button>
              </div>
            </div>

            <!-- Modos de Capas (Calor + Puntos) -->
            <div class="flex items-center gap-2">
              <label class="flex items-center gap-1 cursor-pointer font-bold text-[#1D1D1F] text-[10.5px]">
                <input
                  type="checkbox"
                  v-model="mapaCapas.calor"
                  @change="actualizarCapasMapa(false)"
                  class="rounded text-[#0071E3] focus:ring-0 cursor-pointer"
                />
                <span>Mancha Térmica</span>
              </label>
              <label class="flex items-center gap-1 cursor-pointer font-bold text-[#1D1D1F] text-[10.5px]">
                <input
                  type="checkbox"
                  v-model="mapaCapas.puntos"
                  @change="actualizarCapasMapa(false)"
                  class="rounded text-[#0071E3] focus:ring-0 cursor-pointer"
                />
                <span>Puntos Clientes</span>
              </label>

              <!-- Menú Desplegable de Rangos y Colores -->
              <div ref="refMenuCapas" class="relative inline-block text-left" :class="menuCapasAbierto ? 'z-[1001]' : 'z-20'">
                <button
                  type="button"
                  @click="menuCapasAbierto = !menuCapasAbierto"
                  class="flex items-center gap-1 apple-control-pill rounded-[6px] px-2 py-0.5 text-[10.5px] font-bold text-[#1D1D1F] cursor-pointer"
                >
                  <span>{{ resumenTextoBotonCapas }}</span>
                  <svg class="w-3 h-3 text-[#86868B] transition-transform" :class="{ 'rotate-180': menuCapasAbierto }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                  </svg>
                </button>

                <div
                  v-if="menuCapasAbierto"
                  class="absolute right-0 top-full mt-1.5 w-64 glass-dropdown rounded-xl shadow-float z-[1002] p-2.5 space-y-2 border border-black/[0.08]"
                >
                  <div class="flex justify-between items-center pb-1.5 border-b border-black/[0.06] text-[10px] font-bold text-[#86868B]">
                    <span>{{ configCriterioActual.titulo }}</span>
                    <div class="space-x-1.5">
                      <button type="button" @click="seleccionarTodasRangos(true)" class="text-[#0071E3] hover:underline cursor-pointer">Todas</button>
                      <span>|</span>
                      <button type="button" @click="seleccionarTodasRangos(false)" class="text-[#0071E3] hover:underline cursor-pointer">Ninguna</button>
                    </div>
                  </div>
                  <div class="space-y-1 text-[11px]">
                    <label
                      v-for="op in configCriterioActual.opciones"
                      :key="op.key"
                      class="flex items-center justify-between p-1.5 rounded hover:bg-slate-50 cursor-pointer"
                    >
                      <div class="flex items-center gap-2">
                        <input
                          type="checkbox"
                          v-model="capasRangosActivas[op.key]"
                          @change="actualizarCapasMapa(false)"
                          class="rounded text-[#0071E3] focus:ring-0 cursor-pointer"
                        />
                        <span class="font-bold text-[#1D1D1F] text-[10.5px]">{{ op.label }}</span>
                      </div>
                      <span
                        class="w-3 h-3 rounded-full border border-black/20 shrink-0"
                        :style="{ backgroundColor: op.color }"
                      ></span>
                    </label>
                  </div>
                </div>
              </div>

              <!-- Botón Centrar Mapa -->
              <button
                type="button"
                @click="centrarMapa"
                class="px-2.5 py-0.5 rounded border border-black/[0.08] bg-white hover:bg-slate-50 text-[10px] font-bold text-[#1D1D1F] cursor-pointer shadow-2xs"
                title="Reajustar y centrar vista del mapa a los clientes"
              >
                Centrar
              </button>
            </div>
          </div>

          <!-- Contenedor del Mapa Leaflet -->
          <div class="flex-1 w-full relative overflow-hidden z-0">
            <div id="mapaCalorParetoContainer" class="w-full h-full bg-slate-100 relative z-0"></div>

            <!-- Leyenda Flotante Dinámica: Cantidad de Clientes por Rango en Mancha -->
            <div
              class="absolute bottom-3 left-3 bg-white/95 backdrop-blur-md border border-black/[0.08] rounded-xl shadow-float text-[11px] z-[400] transition-all duration-200 max-w-[310px] pointer-events-auto"
            >
              <!-- Encabezado de la Leyenda -->
              <div class="px-2.5 py-1.5 border-b border-black/[0.06] flex items-center justify-between gap-2.5 bg-slate-50/70 rounded-t-xl">
                <div class="flex items-center gap-1.5 min-w-0">
                  <span
                    class="w-2.5 h-2.5 rounded-full shrink-0"
                    :class="mapaCapas.calor ? 'bg-rose-500 animate-pulse' : (mapaCapas.puntos ? 'bg-[#0071E3]' : 'bg-slate-300')"
                  ></span>
                  <div class="min-w-0">
                    <div class="font-bold text-[#1D1D1F] text-[11px] leading-tight truncate">{{ configCriterioActual.titulo }}</div>
                    <div class="text-[9px] text-[#86868B]">Distribución de clientes</div>
                  </div>
                </div>
                <div class="flex items-center gap-1 shrink-0">
                  <span class="text-[9.5px] font-mono font-bold px-1.5 py-0.5 rounded bg-white border border-black/[0.08] text-[#1D1D1F]">
                    {{ formatEntero(totalUsuariosCalorActivos) }} cl.
                  </span>
                  <button
                    type="button"
                    @click="leyendaCalorColapsada = !leyendaCalorColapsada"
                    class="w-5 h-5 rounded hover:bg-slate-200/60 flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] text-xs font-bold transition-colors cursor-pointer"
                    :title="leyendaCalorColapsada ? 'Expandir leyenda' : 'Minimizar leyenda'"
                  >
                    {{ leyendaCalorColapsada ? '+' : '–' }}
                  </button>
                </div>
              </div>

              <!-- Contenido Desplegado de la Leyenda -->
              <div v-show="!leyendaCalorColapsada" class="p-2.5 space-y-2">
                <!-- Escala Térmica Continua del Mapa de Calor -->
                <div class="space-y-1 pb-1.5 border-b border-black/[0.06]">
                  <div
                    class="h-2.5 w-full rounded-full border border-black/15"
                    style="background: linear-gradient(to right, #94A3B8 0%, #2563EB 18%, #06B6D4 34%, #16A34A 52%, #FACC15 70%, #F97316 84%, #EF4444 94%, #991B1B 100%);"
                  ></div>
                  <div class="flex items-center justify-between text-[9px] font-semibold text-[#86868B]">
                    <span>0 Bs (Gris) · Frío</span>
                    <span>Caliente (Mayor monto)</span>
                  </div>
                </div>

                <div class="space-y-1">
                  <div
                    v-for="op in configCriterioActual.opciones"
                    :key="op.key"
                    class="flex items-center justify-between gap-2 p-1 rounded hover:bg-slate-50 transition-colors cursor-pointer border border-transparent hover:border-black/[0.04]"
                    :class="{ 'opacity-40 line-through bg-slate-50/50': capasRangosActivas[op.key] === false }"
                    @click="conmutarRangoDesdeLeyenda(op.key)"
                    :title="capasRangosActivas[op.key] === false ? 'Haz clic para activar' : 'Haz clic para ocultar'"
                  >
                    <div class="flex items-center gap-1.5 min-w-0">
                      <span
                        class="w-3 h-3 rounded-full border border-black/20 shrink-0"
                        :style="{ backgroundColor: op.color }"
                      ></span>
                      <span class="text-[10px] font-medium text-[#1D1D1F] truncate">{{ op.label }}</span>
                    </div>
                    <div class="flex items-center gap-1 shrink-0 font-mono text-[10px]">
                      <span class="font-bold text-[#1D1D1F]">{{ formatEntero(conteoUsuariosPorRango[op.key] || 0) }}</span>
                      <span class="text-[9px] text-[#86868B]">
                        ({{ calcularPorcentaje(conteoUsuariosPorRango[op.key], totalUsuariosCalorTotal) }}%)
                      </span>
                    </div>
                  </div>
                </div>

                <!-- Pie de desglose métrico -->
                <div class="pt-1.5 border-t border-black/[0.06] flex items-center justify-between text-[9.5px] text-[#86868B] font-mono">
                  <span>Puntos con GPS:</span>
                  <span class="font-bold text-[#1D1D1F]">
                    {{ formatEntero(totalUsuariosCalorActivos) }} / {{ formatEntero(totalUsuariosCalorTotal) }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </section>
      </div>

      <!-- MODAL 1: AMPLITUD DE SKUs Y MARCAS (Productos Comprados) -->
      <div
        v-if="modalAmplitudVisible"
        class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs"
        @click.self="cerrarModalAmplitud"
      >
        <div class="bg-white rounded-2xl shadow-float max-w-2xl w-full p-4 space-y-3 max-h-[85vh] flex flex-col border border-black/[0.08]">
          <div class="flex items-center justify-between pb-2 border-b border-black/[0.06]">
            <div>
              <h3 class="text-[13px] font-bold text-[#1D1D1F]">3. Penetración de Portafolio: SKUs y Marcas Compradas</h3>
              <p class="text-[10px] text-[#86868B]">
                ID: <strong>{{ clienteAmplitudActivo?.cliente_id }}</strong> - {{ clienteAmplitudActivo?.cliente }} (Ruta: {{ clienteAmplitudActivo?.ruta }})
              </p>
            </div>
            <button type="button" @click="cerrarModalAmplitud" class="text-[#86868B] hover:text-[#1D1D1F] font-bold text-sm cursor-pointer">✕</button>
          </div>

          <div v-if="cargandoModalAmplitud" class="py-8 text-center text-[#86868B] text-xs animate-pulse">
            Cargando productos comprados...
          </div>

          <div v-else-if="itemsAmplitud.length > 0" class="overflow-y-auto custom-scroll flex-1">
            <table class="w-full text-left text-[11px] font-mono border-separate border-spacing-0">
              <thead class="bg-slate-100 text-[#6E6E73] font-bold text-[9px] uppercase sticky top-0 z-10 border-b border-black/[0.06]">
                <tr>
                  <th class="py-1.5 px-2.5">Jerarquía 1</th>
                  <th class="py-1.5 px-2.5">Marca (J3)</th>
                  <th class="py-1.5 px-2.5">Producto</th>
                  <th class="py-1.5 px-2.5 text-right">Unidades</th>
                  <th class="py-1.5 px-2.5 text-right">Total Bs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-black/[0.04]">
                <tr v-for="(it, itIdx) in itemsAmplitud" :key="itIdx" class="hover:bg-slate-50">
                  <td class="py-1.5 px-2.5 text-[#86868B] text-[10px] font-bold">{{ it.j1 }}</td>
                  <td class="py-1.5 px-2.5 font-bold text-[#0071E3] text-[10px]">{{ it.j3 || 'Sin Marca' }}</td>
                  <td class="py-1.5 px-2.5 font-medium text-[#1D1D1F]">{{ it.producto }}</td>
                  <td class="py-1.5 px-2.5 text-right font-medium text-[#1D1D1F]">{{ it.unidades }}</td>
                  <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(it.total_bs) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else class="py-8 text-center text-[#86868B] text-xs">
            No se registraron productos comprados en este período.
          </div>
        </div>
      </div>

      <!-- MODAL 2: FRECUENCIA DE COMPRA (Facturas por Fecha) -->
      <div
        v-if="modalFrecuenciaVisible"
        class="fixed inset-0 z-[70] flex items-center justify-center p-4 bg-black/40 backdrop-blur-xs"
        @click.self="cerrarModalFrecuencia"
      >
        <div class="bg-white rounded-2xl shadow-float max-w-xl w-full p-4 space-y-3 max-h-[85vh] flex flex-col border border-black/[0.08]">
          <div class="flex items-center justify-between pb-2 border-b border-black/[0.06]">
            <div>
              <h3 class="text-[13px] font-bold text-[#1D1D1F]">2. Frecuencia de Compra: Facturas Efectivas</h3>
              <p class="text-[10px] text-[#86868B]">
                ID: <strong>{{ clienteFrecuenciaActivo?.cliente_id }}</strong> - {{ clienteFrecuenciaActivo?.cliente }} (Ruta: {{ clienteFrecuenciaActivo?.ruta }})
              </p>
            </div>
            <button type="button" @click="cerrarModalFrecuencia" class="text-[#86868B] hover:text-[#1D1D1F] font-bold text-sm cursor-pointer">✕</button>
          </div>

          <div v-if="cargandoModalFrecuencia" class="py-8 text-center text-[#86868B] text-xs animate-pulse">
            Cargando pedidos del cliente...
          </div>

          <div v-else-if="itemsFrecuencia.length > 0" class="overflow-y-auto custom-scroll flex-1">
            <table class="w-full text-left text-[11px] font-mono border-separate border-spacing-0">
              <thead class="bg-slate-100 text-[#6E6E73] font-bold text-[9px] uppercase sticky top-0 z-10 border-b border-black/[0.06]">
                <tr>
                  <th class="py-1.5 px-2.5">Fecha</th>
                  <th class="py-1.5 px-2.5">Factura / Ticket</th>
                  <th class="py-1.5 px-2.5 text-center">SKUs</th>
                  <th class="py-1.5 px-2.5 text-right">Unidades</th>
                  <th class="py-1.5 px-2.5 text-right">Total Bs</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-black/[0.04]">
                <tr v-for="(f, fIdx) in itemsFrecuencia" :key="fIdx" class="hover:bg-slate-50">
                  <td class="py-1.5 px-2.5 font-bold text-[#1D1D1F]">{{ f.fecha }}</td>
                  <td class="py-1.5 px-2.5 text-[#86868B] font-mono">{{ f.nro_factura || '-' }}</td>
                  <td class="py-1.5 px-2.5 text-center font-medium text-[#1D1D1F]">{{ f.skus_dia }}</td>
                  <td class="py-1.5 px-2.5 text-right font-medium text-[#1D1D1F]">{{ f.unidades_dia }}</td>
                  <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(f.total_bs) }}</td>
                </tr>
              </tbody>
            </table>
          </div>

          <div v-else class="py-8 text-center text-[#86868B] text-xs">
            No se registraron compras en este período.
          </div>
        </div>
      </div>

      <!-- MODAL 3: EVIDENCIA FOTOGRÁFICA -->
      <ClienteFotosModal
        :show="modalFotosVisible"
        :cliente="clienteFotosActivo"
        endpoint-url="/supervisor/avance/paretos/fotos"
        @close="modalFotosVisible = false"
      />
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import axios from 'axios';
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue';
import AvanceFiltrosBar from './AvanceFiltrosBar.vue';
import ClienteFotosModal from '@/Pages/Supervisor/Preventas/ClienteFotosModal.vue';
import { useAvanceStore } from '@/Stores/avanceStore';
import { mapsConfig } from '@/Config/maps.js';

// Leaflet & Heat Plugin
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import '@/Utils/leaflet-heat.js';

const props = defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  meses: { type: Array, default: () => [] },
  fecha_inicio_default: { type: String, default: '' },
  fecha_corte_default: { type: String, default: '' },
  mes_default: { type: String, default: '' },
  dias_calendario: { type: Object, default: null },
});

const store = useAvanceStore();

// Estado de datos
const cargando = ref(false);
const errorMensaje = ref('');
const datosPareto = ref(null);

// Pestaña Activa ('tabla' | 'mapa')
const vistaActiva = ref('tabla');

function cambiarVista(tab) {
  vistaActiva.value = tab;
  if (tab === 'mapa') {
    nextTick(() => {
      if (!mapaInstancia) {
        inicializarMapa();
      } else {
        mapaInstancia.invalidateSize();
        actualizarCapasMapa(!mapaAjustadoInicial);
      }
    });
  }
}

// Filtros Locales
const filtroTipoNegocio = ref('');
const mostrarInactivos = ref(false);
const clienteSeleccionadoId = ref(null);

// Filtro Multiselección de Clientes
const menuClientesAbierto = ref(false);
const clientesDropdownRef = ref(null);
const filtroTextoCliente = ref('');
const clientesSeleccionados = ref([]);

// Historial 6 Meses por Cliente (Acordeón de Fila)
const clientesExpandidos = ref(new Set());
const historial6mClientes = ref({});
const cargandoHistorialCliente = ref({});

// Estado de la Matriz Acordeón Estilo NEXO (Nivel 1: Ruta -> Nivel 2: Día -> Nivel 3: Cliente)
const esPantallaGrande = ref(typeof window !== 'undefined' ? window.innerWidth >= 1024 : true);
const rutaExpandida = ref(null);
const diaExpandidoKey = ref(null);
const busquedaClienteDia = ref('');
const filtroCrecDia = ref('');
const sortRutaCol = ref('venta_mtd');
const sortRutaDir = ref('desc');

const ORDEN_DIAS_SEMANA = {
  'Lunes': 1,
  'Martes': 2,
  'Miércoles': 3,
  'Jueves': 4,
  'Viernes': 5,
  'Sábado': 6,
  'Domingo': 7,
  'Sin Día': 8,
};

function normalizarDiaIndividual(raw) {
  const limpio = String(raw || '').trim();
  if (!limpio) return 'Sin Día';
  const norm = limpio.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase();
  if (norm === 'LUNES') return 'Lunes';
  if (norm === 'MARTES') return 'Martes';
  if (norm === 'MIERCOLES') return 'Miércoles';
  if (norm === 'JUEVES') return 'Jueves';
  if (norm === 'VIERNES') return 'Viernes';
  if (norm === 'SABADO') return 'Sábado';
  if (norm === 'DOMINGO') return 'Domingo';
  return 'Sin Día';
}

function normalizarDiasCliente(c) {
  if (Array.isArray(c?.dias_visita_lista) && c.dias_visita_lista.length > 0) {
    return c.dias_visita_lista;
  }
  const partes = String(c?.dia || '').split(/[,;/|]+/).map(s => s.trim()).filter(Boolean);
  const unicos = Array.from(new Set(partes.map(normalizarDiaIndividual)));
  if (unicos.length === 0) return ['Sin Día'];
  return unicos.sort((a, b) => (ORDEN_DIAS_SEMANA[a] || 99) - (ORDEN_DIAS_SEMANA[b] || 99));
}

function etiquetaCortaRango(label) {
  const idx = String(label || '').indexOf('(');
  if (idx > 0) return label.slice(0, idx).trim();
  return String(label || '').trim();
}

function estiloBadgeRango(color) {
  return {
    backgroundColor: hexToRgba(color, 0.10),
    borderColor: hexToRgba(color, 0.35),
    color: '#1D1D1F',
  };
}

function toggleRutaPareto(ruta) {
  if (window.getSelection?.()?.toString()?.trim()) return;
  if (rutaExpandida.value === ruta) {
    rutaExpandida.value = null;
    diaExpandidoKey.value = null;
  } else {
    rutaExpandida.value = ruta;
    diaExpandidoKey.value = null;
    busquedaClienteDia.value = '';
    filtroCrecDia.value = '';
  }
}

function toggleDiaPareto(key) {
  if (window.getSelection?.()?.toString()?.trim()) return;
  if (diaExpandidoKey.value === key) {
    diaExpandidoKey.value = null;
  } else {
    diaExpandidoKey.value = key;
    busquedaClienteDia.value = '';
    filtroCrecDia.value = '';
  }
}

const etiquetaCorteL4m = computed(() => {
  const info = datosPareto.value?.corte_l4m_info;
  if (!info) return 'Base: prom. corte 4M';
  const rangoDias = info.dia_inicio === info.dia_corte
    ? `día ${info.dia_corte}`
    : `días ${info.dia_inicio}–${info.dia_corte}`;
  const meses = Array.isArray(info.meses) ? info.meses : [];
  if (meses.length >= 2) {
    return `Base 4M (${rangoDias}: ${meses[0]} a ${meses[meses.length - 1]})`;
  }
  return `Base 4M (${rangoDias})`;
});

function clasificarCrecimientoClienteL4m(c) {
  const vAct = Number(c?.venta_mtd || 0);
  const vRef = Number(c?.venta_l4m_corte_prom || 0);
  if (vAct > vRef) return 'up';
  if (vAct < vRef) return 'down';
  return 'flat';
}

function calcularCrecimientoL4m(clientesLista) {
  const lista = Array.isArray(clientesLista) ? clientesLista : [];
  let ventaActual = 0;
  let ventaBase4m = 0;
  let crecen = 0;
  let caen = 0;
  let estables = 0;

  for (const c of lista) {
    const vAct = Number(c.venta_mtd || 0);
    const vRef = Number(c.venta_l4m_corte_prom || 0);
    ventaActual += vAct;
    ventaBase4m += vRef;

    const dir = clasificarCrecimientoClienteL4m(c);
    if (dir === 'up') crecen++;
    else if (dir === 'down') caen++;
    else estables++;
  }

  ventaActual = Math.round(ventaActual * 100) / 100;
  ventaBase4m = Math.round(ventaBase4m * 100) / 100;
  const difBs = Math.round((ventaActual - ventaBase4m) * 100) / 100;

  if (ventaBase4m <= 0 && ventaActual <= 0) {
    return {
      venta_actual: 0,
      venta_base_4m: 0,
      dif_bs: 0,
      var_pct: null,
      estado: 'SIN VENTA',
      crecen,
      caen,
      estables,
    };
  }

  if (ventaBase4m <= 0 && ventaActual > 0) {
    return {
      venta_actual: ventaActual,
      venta_base_4m: 0,
      dif_bs: ventaActual,
      var_pct: 100.0,
      estado: 'NUEVO',
      crecen,
      caen,
      estables,
    };
  }

  const varPct = Math.round(((ventaActual - ventaBase4m) / ventaBase4m) * 1000) / 10;
  return {
    venta_actual: ventaActual,
    venta_base_4m: ventaBase4m,
    dif_bs: difBs,
    var_pct: varPct,
    estado: ventaActual <= 0 ? 'DESERCIÓN' : 'ACTIVO',
    crecen,
    caen,
    estables,
  };
}

function getClaseBadgeCrecimiento(crec) {
  if (!crec || crec.var_pct === null || crec.var_pct === undefined) {
    return 'text-[#C7C7CC]';
  }
  const pct = Number(crec.var_pct || 0);
  if (crec.estado === 'NUEVO' || pct > 0) {
    return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
  }
  if (pct < 0) {
    return 'bg-rose-50 text-rose-700 border border-rose-200';
  }
  return 'bg-slate-100 text-slate-600 border border-slate-200';
}

function formatDifBs(dif) {
  const val = Number(dif || 0);
  if (val > 0) return `+Bs ${formatNum(val)}`;
  if (val < 0) return `-Bs ${formatNum(Math.abs(val))}`;
  return 'Bs 0';
}

function getTooltipCrecimiento(crec, contextoLabel = 'este grupo') {
  if (!crec || crec.var_pct === null) {
    return `Sin venta actual ni en el corte de los últimos 4 meses en ${contextoLabel}.`;
  }
  const tipo = crec.var_pct > 0 ? 'Crecimiento' : (crec.var_pct < 0 ? 'Decrecimiento' : 'Sin variación');
  return `${tipo} vs ${etiquetaCorteL4m.value} en ${contextoLabel}: Actual Bs ${formatNum(crec.venta_actual)} vs Prom. 4M Bs ${formatNum(crec.venta_base_4m)} (${formatDifBs(crec.dif_bs)}). Clientes: ${crec.crecen} crecen, ${crec.caen} caen, ${crec.estables} sin cambio.`;
}

function getTooltipCrecimientoCliente(c) {
  const vAct = Number(c?.venta_mtd || 0);
  const vRef = Number(c?.venta_l4m_corte_prom || 0);
  const varObj = c?.var_l4m_corte;
  if (!varObj || varObj.estado === 'SIN VENTA') {
    return `Sin venta actual ni en el corte de los últimos 4 meses (${etiquetaCorteL4m.value}).`;
  }
  const dif = Math.round((vAct - vRef) * 100) / 100;
  return `Actual: Bs ${formatNum(vAct)} vs Prom. corte 4M: Bs ${formatNum(vRef)} (${formatDifBs(dif)}). ${etiquetaCorteL4m.value}.`;
}

function toggleSortRuta(col) {
  if (sortRutaCol.value === col) {
    sortRutaDir.value = sortRutaDir.value === 'desc' ? 'asc' : 'desc';
  } else {
    sortRutaCol.value = col;
    sortRutaDir.value = (col === 'ruta' || col === 'indice_concentracion') ? 'asc' : 'desc';
  }
}

// Cálculo del Índice de Concentración de Ventas (Pareto 80/20):
// % de clientes con venta que concentran el 80% del monto facturado del grupo
function calcularConcentracionPareto(clientesLista) {
  const lista = Array.isArray(clientesLista) ? clientesLista : [];
  const totalClientes = lista.length;
  const conVenta = lista
    .filter(c => Number(c.venta_mtd || 0) > 0)
    .sort((a, b) => Number(b.venta_mtd || 0) - Number(a.venta_mtd || 0));

  const clientesConVenta = conVenta.length;
  const ventaTotal = conVenta.reduce((acc, c) => acc + Number(c.venta_mtd || 0), 0);

  if (clientesConVenta === 0 || ventaTotal <= 0) {
    return {
      indice: null,
      clientes_80: 0,
      clientes_con_venta: 0,
      total_clientes: totalClientes,
      venta_80_pct: 0,
      venta_80_bs: 0,
    };
  }

  let acum = 0;
  let clientes80 = 0;
  for (const c of conVenta) {
    acum += Number(c.venta_mtd || 0);
    clientes80++;
    if ((acum / ventaTotal) >= 0.8) {
      break;
    }
  }

  const indice = Math.round((clientes80 / clientesConVenta) * 1000) / 10;
  const venta80Pct = Math.round((acum / ventaTotal) * 1000) / 10;

  return {
    indice,
    clientes_80: clientes80,
    clientes_con_venta: clientesConVenta,
    total_clientes: totalClientes,
    venta_80_pct: venta80Pct,
    venta_80_bs: Math.round(acum * 100) / 100,
  };
}

function getClaseBadgeConcentracion(conc) {
  if (!conc || conc.indice === null) {
    return 'text-[#C7C7CC]';
  }
  if (conc.clientes_con_venta === 1) {
    return 'bg-slate-100 text-slate-700 border border-slate-200';
  }
  if (conc.indice <= 20) {
    return 'bg-rose-50 text-rose-700 border border-rose-200';
  }
  if (conc.indice <= 40) {
    return 'bg-amber-50 text-amber-700 border border-amber-200';
  }
  return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
}

function getTooltipConcentracion(conc, contextoLabel = 'este grupo') {
  if (!conc || conc.indice === null) {
    return `Sin ventas facturadas en ${contextoLabel}.`;
  }
  if (conc.clientes_con_venta === 1) {
    return `1 único cliente con venta concentra el 100% del monto (Bs ${formatNum(conc.venta_80_bs)}). Cartera total en ${contextoLabel}: ${conc.total_clientes} clientes.`;
  }
  const nivelTxt = conc.indice <= 20
    ? 'Alta concentración'
    : (conc.indice <= 40 ? 'Concentración media' : 'Distribución diversificada');
  const pctCartera = conc.total_clientes > 0
    ? ((conc.clientes_80 / conc.total_clientes) * 100).toFixed(1)
    : '0.0';
  return `${nivelTxt} (Pareto 80/20): ${conc.clientes_80} de ${conc.clientes_con_venta} clientes compradores (${conc.indice.toFixed(1)}%) generan el ${conc.venta_80_pct.toFixed(1)}% de la venta (Bs ${formatNum(conc.venta_80_bs)}). Equivale al ${pctCartera}% de la cartera total (${conc.total_clientes} cli).`;
}

// Configuración de los 5 Mapas de Calor Analíticos
const criterioColorMapa = ref('volumen');
const subMetricaVolumen = ref('bs');
const subMetricaPenetracion = ref('skus');
const subMetricaConsistencia = ref('6m');

const mapaCapas = ref({
  calor: true,
  puntos: false,
});

// Gradiente térmico clásico de alto contraste (Azul -> Cian -> Verde -> Amarillo -> Naranja -> Rojo -> Carmesí)
const GRADIENTE_TERMICO_CLASICO = {
  0.15: '#1D4ED8',
  0.30: '#06B6D4',
  0.48: '#16A34A',
  0.66: '#FACC15',
  0.80: '#F97316',
  0.93: '#EF4444',
  1.00: '#991B1B',
};

const GRADIENTE_GRIS_CERO = {
  0.20: 'rgba(148, 163, 184, 0.22)',
  0.55: 'rgba(100, 116, 139, 0.48)',
  1.00: 'rgba(71, 85, 105, 0.72)',
};

const menuCapasAbierto = ref(false);
const refMenuCapas = ref(null);
const leyendaCalorColapsada = ref(false);

const CONFIG_HEATMAPS = {
  volumen: {
    titulo: '1. Volumen Facturado',
    obtenerConfig: (sub) => {
      if (sub === 'unidades') {
        return {
          titulo: 'Volumen Facturado (Unidades Físicas)',
          prefijoBoton: 'Volumen (U.)',
          opciones: [
            { key: 'vol_u_alto', label: 'Alto (> 100 u.)', color: '#DC2626', test: c => (c.unidades || 0) > 100 },
            { key: 'vol_u_medio', label: 'Medio (30 a 100 u.)', color: '#F97316', test: c => (c.unidades || 0) >= 30 && (c.unidades || 0) <= 100 },
            { key: 'vol_u_bajo', label: 'Bajo (1 a 29 u.)', color: '#22C55E', test: c => (c.unidades || 0) > 0 && (c.unidades || 0) < 30 },
            { key: 'vol_u_cero', label: 'Sin Venta (0 u.)', color: '#94A3B8', test: c => (c.unidades || 0) <= 0 },
          ],
          getIntensity: c => {
            const v = Number(c.unidades || 0);
            if (v <= 0) return 0;
            if (v > 100) return Math.min(1.05 + ((v - 100) / 220) * 0.35, 1.4);
            if (v >= 30) return 0.52 + ((v - 30) / 70) * 0.28;
            return 0.12 + (v / 30) * 0.18;
          },
        };
      }
      if (sub === 'cajas') {
        return {
          titulo: 'Volumen Facturado (Cajas Físicas)',
          prefijoBoton: 'Volumen (Cj.)',
          opciones: [
            { key: 'vol_c_alto', label: 'Alto (> 5 cj.)', color: '#DC2626', test: c => (c.cajas || 0) > 5 },
            { key: 'vol_c_medio', label: 'Medio (1.5 a 5 cj.)', color: '#F97316', test: c => (c.cajas || 0) >= 1.5 && (c.cajas || 0) <= 5 },
            { key: 'vol_c_bajo', label: 'Bajo (> 0 a < 1.5 cj.)', color: '#22C55E', test: c => (c.cajas || 0) > 0 && (c.cajas || 0) < 1.5 },
            { key: 'vol_c_cero', label: 'Sin Venta (0 cj.)', color: '#94A3B8', test: c => (c.cajas || 0) <= 0 },
          ],
          getIntensity: c => {
            const v = Number(c.cajas || 0);
            if (v <= 0) return 0;
            if (v > 5) return Math.min(1.05 + ((v - 5) / 10) * 0.35, 1.4);
            if (v >= 1.5) return 0.52 + ((v - 1.5) / 3.5) * 0.28;
            return 0.12 + (v / 1.5) * 0.18;
          },
        };
      }
      return {
        titulo: 'Volumen Facturado (Bolivianos MTD)',
        prefijoBoton: 'Volumen (Bs)',
        opciones: [
          { key: 'vol_alto', label: 'Alto (> 1.000 Bs)', color: '#DC2626', test: c => (c.venta_mtd || 0) > 1000 },
          { key: 'vol_medio', label: 'Medio-Alto (500 a 1.000 Bs)', color: '#F97316', test: c => (c.venta_mtd || 0) >= 500 && (c.venta_mtd || 0) <= 1000 },
          { key: 'vol_bajo_medio', label: 'Medio-Bajo (151 a 499 Bs)', color: '#16A34A', test: c => (c.venta_mtd || 0) > 150 && (c.venta_mtd || 0) < 500 },
          { key: 'vol_bajo', label: 'Bajo (1 a 150 Bs)', color: '#2563EB', test: c => (c.venta_mtd || 0) > 0 && (c.venta_mtd || 0) <= 150 },
          { key: 'vol_cero', label: 'Sin Venta (0 Bs)', color: '#94A3B8', test: c => (c.venta_mtd || 0) <= 0 },
        ],
        getIntensity: c => {
          const v = Number(c.venta_mtd || 0);
          if (v <= 0) return 0;
          if (v > 1000) return Math.min(0.88 + ((v - 1000) / 2500) * 0.12, 1.0);
          if (v >= 500) return 0.64 + ((v - 500) / 500) * 0.20;
          if (v > 150) return 0.40 + ((v - 150) / 350) * 0.20;
          return 0.16 + (v / 150) * 0.18;
        },
      };
    },
  },
  frecuencia: {
    titulo: '2. Frecuencia de Compra',
    obtenerConfig: () => ({
      titulo: 'Frecuencia de Compra (Facturas Efectivas)',
      prefijoBoton: 'Frecuencia',
      opciones: [
        { key: 'frec_4', label: 'Alta (≥ 4 facturas)', color: '#DC2626', test: c => (c.facturas_efectivas || 0) >= 4 },
        { key: 'frec_3', label: 'Media-Alta (3 facturas)', color: '#F97316', test: c => (c.facturas_efectivas || 0) === 3 },
        { key: 'frec_2', label: 'Media (2 facturas)', color: '#FACC15', test: c => (c.facturas_efectivas || 0) === 2 },
        { key: 'frec_1', label: 'Ocasional (1 factura)', color: '#06B6D4', test: c => (c.facturas_efectivas || 0) === 1 },
        { key: 'frec_0', label: 'Sin facturas (0)', color: '#94A3B8', test: c => (c.facturas_efectivas || 0) <= 0 },
      ],
      getIntensity: c => {
        const v = Number(c.facturas_efectivas || 0);
        if (v <= 0) return 0;
        if (v >= 4) return 1.35;
        if (v === 3) return 0.90;
        if (v === 2) return 0.55;
        return 0.20;
      },
    }),
  },
  penetracion: {
    titulo: '3. Penetración de Portafolio',
    obtenerConfig: (sub) => {
      if (sub === 'marcas') {
        return {
          titulo: 'Penetración de Portafolio (Marcas Distintas)',
          prefijoBoton: 'Marcas',
          opciones: [
            { key: 'marca_alta', label: 'Alta (≥ 5 marcas)', color: '#DC2626', test: c => (c.marcas_distintas || 0) >= 5 },
            { key: 'marca_media', label: 'Media (2 a 4 marcas)', color: '#F97316', test: c => (c.marcas_distintas || 0) >= 2 && (c.marcas_distintas || 0) <= 4 },
            { key: 'marca_baja', label: 'Baja (1 marca)', color: '#22C55E', test: c => (c.marcas_distintas || 0) === 1 },
            { key: 'marca_cero', label: 'Sin marcas (0)', color: '#94A3B8', test: c => (c.marcas_distintas || 0) <= 0 },
          ],
          getIntensity: c => (c.marcas_distintas || 0) <= 0 ? 0 : Math.min(Math.max((c.marcas_distintas || 0) / 6, 0.25), 1.0),
        };
      }
      return {
        titulo: 'Penetración de Portafolio (SKUs Distintos)',
        prefijoBoton: 'SKUs',
        opciones: [
          { key: 'sku_alto', label: 'Alto (> 8 SKUs)', color: '#DC2626', test: c => (c.skus_distintos || 0) > 8 },
          { key: 'sku_medio', label: 'Medio (4 a 8 SKUs)', color: '#F97316', test: c => (c.skus_distintos || 0) >= 4 && (c.skus_distintos || 0) <= 8 },
          { key: 'sku_bajo', label: 'Bajo (1 a 3 SKUs)', color: '#22C55E', test: c => (c.skus_distintos || 0) >= 1 && (c.skus_distintos || 0) <= 3 },
          { key: 'sku_cero', label: 'Sin SKUs (0)', color: '#94A3B8', test: c => (c.skus_distintos || 0) <= 0 },
        ],
        getIntensity: c => (c.skus_distintos || 0) <= 0 ? 0 : Math.min(Math.max((c.skus_distintos || 0) / 12, 0.25), 1.0),
      };
    },
  },
  drop_size: {
    titulo: '4. Drop Size Promedio',
    obtenerConfig: () => ({
      titulo: 'Drop Size Promedio (Bs / Factura Efectiva)',
      prefijoBoton: 'Drop Size',
      opciones: [
        { key: 'drop_alto', label: 'Alto (> 500 Bs/fac)', color: '#DC2626', test: c => (c.drop_size || 0) > 500 },
        { key: 'drop_medio', label: 'Medio (200 a 500 Bs/fac)', color: '#F97316', test: c => (c.drop_size || 0) >= 200 && (c.drop_size || 0) <= 500 },
        { key: 'drop_bajo', label: 'Bajo (< 200 Bs/fac)', color: '#22C55E', test: c => (c.drop_size || 0) > 0 && (c.drop_size || 0) < 200 },
        { key: 'drop_cero', label: 'Sin Venta (0 Bs)', color: '#94A3B8', test: c => (c.drop_size || 0) <= 0 },
      ],
      getIntensity: c => (c.drop_size || 0) <= 0 ? 0 : Math.min(Math.max((c.drop_size || 0) / 600, 0.22), 1.0),
    }),
  },
  consistencia: {
    titulo: '5. Consistencia Histórica',
    obtenerConfig: (sub) => {
      if (sub === '12m') {
        return {
          titulo: 'Consistencia Histórica (Últimos 12 Meses)',
          prefijoBoton: 'Consistencia 12M',
          opciones: [
            { key: 'cons_12m_alta', label: 'Alta Fidelidad (10 a 12 meses)', color: '#DC2626', test: c => (c.meses_activos_12m || 0) >= 10 },
            { key: 'cons_12m_media', label: 'Media Fidelidad (6 a 9 meses)', color: '#F97316', test: c => (c.meses_activos_12m || 0) >= 6 && (c.meses_activos_12m || 0) <= 9 },
            { key: 'cons_12m_baja', label: 'Baja / Esporádico (1 a 5 meses)', color: '#22C55E', test: c => (c.meses_activos_12m || 0) >= 1 && (c.meses_activos_12m || 0) <= 5 },
            { key: 'cons_12m_cero', label: 'Sin Actividad (0 meses)', color: '#94A3B8', test: c => (c.meses_activos_12m || 0) <= 0 },
          ],
          getIntensity: c => (c.meses_activos_12m || 0) <= 0 ? 0 : Math.min(Math.max((c.meses_activos_12m || 0) / 12, 0.22), 1.0),
        };
      }
      return {
        titulo: 'Consistencia Histórica (Últimos 6 Meses)',
        prefijoBoton: 'Consistencia 6M',
        opciones: [
          { key: 'cons_6m_alta', label: 'Núcleo Fiel (5 a 6 meses)', color: '#DC2626', test: c => (c.meses_activos_6m || 0) >= 5 },
          { key: 'cons_6m_media', label: 'Intermitente (3 a 4 meses)', color: '#F97316', test: c => (c.meses_activos_6m || 0) >= 3 && (c.meses_activos_6m || 0) <= 4 },
          { key: 'cons_6m_baja', label: 'Esporádico (1 a 2 meses)', color: '#22C55E', test: c => (c.meses_activos_6m || 0) >= 1 && (c.meses_activos_6m || 0) <= 2 },
          { key: 'cons_6m_cero', label: 'Sin Actividad (0 meses)', color: '#94A3B8', test: c => (c.meses_activos_6m || 0) <= 0 },
        ],
        getIntensity: c => (c.meses_activos_6m || 0) <= 0 ? 0 : Math.min(Math.max((c.meses_activos_6m || 0) / 6, 0.22), 1.0),
      };
    },
  },
};

const capasRangosActivas = ref({});

const configCriterioActual = computed(() => {
  const criterio = CONFIG_HEATMAPS[criterioColorMapa.value] || CONFIG_HEATMAPS.volumen;
  let sub = null;
  if (criterioColorMapa.value === 'volumen') sub = subMetricaVolumen.value;
  if (criterioColorMapa.value === 'penetracion') sub = subMetricaPenetracion.value;
  if (criterioColorMapa.value === 'consistencia') sub = subMetricaConsistencia.value;
  return criterio.obtenerConfig(sub);
});

watch(configCriterioActual, (newCfg) => {
  if (!newCfg?.opciones) return;
  newCfg.opciones.forEach(op => {
    if (capasRangosActivas.value[op.key] === undefined) {
      capasRangosActivas.value[op.key] = true;
    }
  });
}, { immediate: true });

const resumenTextoBotonCapas = computed(() => {
  const cfg = configCriterioActual.value;
  const total = cfg.opciones.length;
  const activos = cfg.opciones.filter(op => capasRangosActivas.value[op.key] !== false).length;
  return `${cfg.prefijoBoton} (${activos}/${total})`;
});

function seleccionarTodasRangos(marcar) {
  const cfg = configCriterioActual.value;
  cfg.opciones.forEach(op => {
    capasRangosActivas.value[op.key] = marcar;
  });
  actualizarCapasMapaDebounced(false);
}

function alCambiarCriterioMapa() {
  const cfg = configCriterioActual.value;
  cfg.opciones.forEach(op => {
    if (capasRangosActivas.value[op.key] === undefined) {
      capasRangosActivas.value[op.key] = true;
    }
  });
  actualizarCapasMapaDebounced(false);
}

function conmutarRangoDesdeLeyenda(key) {
  capasRangosActivas.value[key] = !capasRangosActivas.value[key];
  actualizarCapasMapaDebounced(false);
}

function resolverGrupoYColorCliente(c) {
  const cfg = configCriterioActual.value;
  for (const op of cfg.opciones) {
    if (op.test(c)) {
      return { key: op.key, color: op.color, label: op.label, intensity: cfg.getIntensity(c) };
    }
  }
  const lastOp = cfg.opciones[cfg.opciones.length - 1];
  return { key: lastOp.key, color: lastOp.color, label: lastOp.label, intensity: 0.60 };
}

// Convertidor de color HEX a RGBA para gradientes de capas de calor
function hexToRgba(hex, alpha) {
  let c = String(hex || '#94A3B8').replace('#', '').trim();
  if (c.length === 3) {
    c = c.split('').map(x => x + x).join('');
  }
  const num = parseInt(c, 16);
  if (isNaN(num)) return `rgba(148, 163, 184, ${alpha})`;
  const r = (num >> 16) & 255;
  const g = (num >> 8) & 255;
  const b = num & 255;
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

// Generador de gradiente cromático monocromático idéntico al color de la leyenda
function generarGradientePorColor(hex) {
  return {
    0.20: hexToRgba(hex, 0.20),
    0.50: hexToRgba(hex, 0.55),
    0.80: hexToRgba(hex, 0.85),
    1.00: hex,
  };
}

// Instancias de Mapa Leaflet
let mapaInstancia = null;
let capasTermicas = [];
let capaPuntos = null;
let marcadorEnfocado = null;
let mapaAjustadoInicial = false;
let debounceMapaTimer = null;

function centrarMapa() {
  if (!mapaInstancia) return;
  const clientes = clientesParaMapa.value;
  const bounds = [];
  for (const c of clientes) {
    const lat = parseFloat(c.latitud);
    const lon = parseFloat(c.longitud);
    if (!isNaN(lat) && !isNaN(lon) && Math.abs(lat) > 0.0001 && Math.abs(lon) > 0.0001) {
      bounds.push([lat, lon]);
    }
  }
  if (bounds.length > 0) {
    mapaInstancia.fitBounds(bounds, { padding: [25, 25], maxZoom: 14 });
  }
}

// Modales
const modalAmplitudVisible = ref(false);
const clienteAmplitudActivo = ref(null);
const itemsAmplitud = ref([]);
const cargandoModalAmplitud = ref(false);

const modalFrecuenciaVisible = ref(false);
const clienteFrecuenciaActivo = ref(null);
const itemsFrecuencia = ref([]);
const cargandoModalFrecuencia = ref(false);

const modalFotosVisible = ref(false);
const clienteFotosActivo = ref(null);

const tiposNegocioDisponibles = computed(() => {
  return datosPareto.value?.tipos_negocio_disponibles || [];
});

// Opciones para el filtro multiselección de Clientes
const clientesOpcionesDisponibles = computed(() => {
  if (!datosPareto.value?.clientes) return [];
  let lista = datosPareto.value.clientes;

  if (!mostrarInactivos.value) {
    lista = lista.filter(c => c.estado_cliente === 'ACTIVO');
  }

  const canales = store.filtrosAplicados?.canalesSeleccionados || [];
  if (canales.length > 0) {
    const selCanales = new Set(canales.map(c => String(c).trim().toUpperCase()));
    lista = lista.filter(c => selCanales.has(String(c.canal || '').trim().toUpperCase()));
  }

  const rutas = store.filtrosAplicados?.rutasSeleccionadas || [];
  if (rutas.length > 0) {
    const selRutas = new Set(rutas.map(r => String(r).trim().toUpperCase()));
    lista = lista.filter(r => selRutas.has(String(r.ruta || '').trim().toUpperCase()));
  }

  if (filtroTipoNegocio.value) {
    lista = lista.filter(c => c.tipo_negocio === filtroTipoNegocio.value);
  }

  return lista;
});

const clientesOpcionesFiltradas = computed(() => {
  const todos = clientesOpcionesDisponibles.value;
  const q = filtroTextoCliente.value.trim().toLowerCase();
  if (!q) {
    return todos.slice(0, 80);
  }
  return todos.filter(c =>
    String(c.cliente_id).includes(q) ||
    String(c.cliente || '').toLowerCase().includes(q) ||
    String(c.ruta || '').toLowerCase().includes(q)
  ).slice(0, 80);
});

const etiquetaClientesSeleccionados = computed(() => {
  const sel = clientesSeleccionados.value;
  const total = clientesOpcionesDisponibles.value.length;
  if (sel.includes(-1)) return 'Ninguno';
  if (sel.length === 0 || (total > 0 && sel.length >= total)) return 'TODOS';
  if (sel.length === 1) {
    const c = clientesOpcionesDisponibles.value.find(x => x.cliente_id === sel[0]);
    return c ? `[${c.cliente_id}] ${c.cliente}` : `ID ${sel[0]}`;
  }
  return `${sel.length} de ${total}`;
});

function esClienteMarcado(clienteId) {
  const sel = clientesSeleccionados.value;
  if (sel.includes(-1)) return false;
  if (sel.length === 0) return true;
  return sel.includes(Number(clienteId));
}

function toggleCliente(clienteId) {
  const id = Number(clienteId);
  const todos = clientesOpcionesDisponibles.value.map(c => Number(c.cliente_id));
  let actuales = (clientesSeleccionados.value || []).filter(x => x !== -1);

  if (actuales.length === 0 || actuales.length >= todos.length) {
    actuales = todos.filter(x => x !== id);
  } else if (actuales.includes(id)) {
    actuales = actuales.filter(x => x !== id);
  } else {
    actuales.push(id);
  }
  clientesSeleccionados.value = actuales.length === 0 ? [-1] : actuales;
  actualizarCapasMapaDebounced(true);
}

function seleccionarTodosClientes() {
  clientesSeleccionados.value = [];
  actualizarCapasMapaDebounced(true);
}

function deseleccionarTodosClientes() {
  clientesSeleccionados.value = [-1];
  actualizarCapasMapaDebounced(true);
}

async function toggleHistorialCliente(clienteId) {
  const cid = Number(clienteId);
  if (clientesExpandidos.value.has(cid)) {
    clientesExpandidos.value.delete(cid);
    return;
  }

  clientesExpandidos.value.add(cid);

  if (historial6mClientes.value[cid]) {
    return;
  }

  cargandoHistorialCliente.value[cid] = true;
  try {
    const res = await axios.post('/supervisor/avance/paretos/cliente-historial', {
      cliente_id: cid,
      fecha_corte: store.filtrosAplicados?.fechaCorte || store.fechaCorte,
    });
    historial6mClientes.value[cid] = res.data;
  } catch (err) {
    console.error('Error al cargar historial 6M del cliente:', err);
  } finally {
    cargandoHistorialCliente.value[cid] = false;
  }
}

// Filtrado Reactivo de Clientes Pareto
const clientesFiltrados = computed(() => {
  if (!datosPareto.value?.clientes) return [];
  let lista = datosPareto.value.clientes;

  if (!mostrarInactivos.value) {
    lista = lista.filter(c => c.estado_cliente === 'ACTIVO');
  }

  const canales = store.filtrosAplicados?.canalesSeleccionados || [];
  if (canales.length > 0) {
    const selCanales = new Set(canales.map(c => String(c).trim().toUpperCase()));
    lista = lista.filter(c => selCanales.has(String(c.canal || '').trim().toUpperCase()));
  }

  const rutas = store.filtrosAplicados?.rutasSeleccionadas || [];
  if (rutas.length > 0) {
    const selRutas = new Set(rutas.map(r => String(r).trim().toUpperCase()));
    lista = lista.filter(r => selRutas.has(String(r.ruta || '').trim().toUpperCase()));
  }

  if (filtroTipoNegocio.value) {
    lista = lista.filter(c => c.tipo_negocio === filtroTipoNegocio.value);
  }

  const busqueda = store.filtrosAplicados?.busqueda || '';
  if (busqueda.trim()) {
    const q = busqueda.toLowerCase().trim();
    lista = lista.filter(c =>
      String(c.cliente || '').toLowerCase().includes(q) ||
      String(c.cliente_id || '').toLowerCase().includes(q) ||
      String(c.ruta || '').toLowerCase().includes(q) ||
      String(c.vendedor || '').toLowerCase().includes(q)
    );
  }

  // Filtro de Clientes Seleccionados
  if (clientesSeleccionados.value.includes(-1)) {
    return [];
  }
  if (clientesSeleccionados.value.length > 0) {
    const selIds = new Set(clientesSeleccionados.value);
    lista = lista.filter(c => selIds.has(Number(c.cliente_id)));
  }

  return lista;
});

// Agrupación estilo NEXO: Nivel 1 (Ruta) -> Nivel 2 (Día de Visita desde pan_ruteo) -> Nivel 3 (Clientes con Rango)
const gruposRutaPareto = computed(() => {
  const clientes = clientesFiltrados.value;
  const opciones = configCriterioActual.value?.opciones || [];
  const rutasMap = new Map();

  const crearContadoresRango = () => opciones.map(op => ({
    key: op.key,
    label: op.label,
    corto: etiquetaCortaRango(op.label),
    color: op.color,
    count: 0,
  }));

  for (const c of clientes) {
    const rutaKey = String(c.ruta || 'SIN RUTA').trim().toUpperCase();
    const rangoInfo = resolverGrupoYColorCliente(c);
    const dias = normalizarDiasCliente(c);

    if (!rutasMap.has(rutaKey)) {
      rutasMap.set(rutaKey, {
        ruta: rutaKey,
        canal: c.canal || 'S/C',
        vendedor: c.vendedor || 'No Asignado',
        total_clientes: 0,
        venta_mtd: 0,
        unidades: 0,
        cajas: 0,
        facturas_efectivas: 0,
        rangosMap: Object.fromEntries(crearContadoresRango().map(r => [r.key, r])),
        clientes: [],
        diasMap: new Map(),
      });
    }

    const rObj = rutasMap.get(rutaKey);
    rObj.total_clientes++;
    rObj.venta_mtd += Number(c.venta_mtd || 0);
    rObj.unidades += Number(c.unidades || 0);
    rObj.cajas += Number(c.cajas || 0);
    rObj.facturas_efectivas += Number(c.facturas_efectivas || 0);
    rObj.clientes.push(c);
    if (rangoInfo?.key && rObj.rangosMap[rangoInfo.key]) {
      rObj.rangosMap[rangoInfo.key].count++;
    }

    for (const dia of dias) {
      if (!rObj.diasMap.has(dia)) {
        rObj.diasMap.set(dia, {
          key: `${rutaKey}::${dia}`,
          dia,
          orden: ORDEN_DIAS_SEMANA[dia] || 99,
          total_clientes: 0,
          venta_mtd: 0,
          unidades: 0,
          cajas: 0,
          facturas_efectivas: 0,
          rangosMap: Object.fromEntries(crearContadoresRango().map(r => [r.key, r])),
          clientes: [],
        });
      }

      const dObj = rObj.diasMap.get(dia);
      dObj.total_clientes++;
      dObj.venta_mtd += Number(c.venta_mtd || 0);
      dObj.unidades += Number(c.unidades || 0);
      dObj.cajas += Number(c.cajas || 0);
      dObj.facturas_efectivas += Number(c.facturas_efectivas || 0);
      if (rangoInfo?.key && dObj.rangosMap[rangoInfo.key]) {
        dObj.rangosMap[rangoInfo.key].count++;
      }
      dObj.clientes.push(c);
    }
  }

  const resultado = Array.from(rutasMap.values()).map(r => {
    const dias = Array.from(r.diasMap.values())
      .sort((a, b) => a.orden - b.orden)
      .map(d => {
        d.clientes.sort((a, b) => Number(b.venta_mtd || 0) - Number(a.venta_mtd || 0));
        const ventaDiaTotal = d.venta_mtd;
        let acumDia = 0;
        let yaPaso80 = false;
        const clientesEnriquecidos = d.clientes.map(c => {
          const v = Math.max(0, Number(c.venta_mtd || 0));
          const partDiaPct = ventaDiaTotal > 0 ? Math.round((v / ventaDiaTotal) * 1000) / 10 : 0;
          let acumDiaPct = 0;
          let esTop80Dia = false;
          if (v > 0 && ventaDiaTotal > 0) {
            acumDia += v;
            acumDiaPct = Math.round((acumDia / ventaDiaTotal) * 1000) / 10;
            if (!yaPaso80) {
              esTop80Dia = true;
              if ((acumDia / ventaDiaTotal) >= 0.8) {
                yaPaso80 = true;
              }
            }
          } else {
            acumDiaPct = ventaDiaTotal > 0 ? 100 : 0;
          }
          return {
            ...c,
            _part_dia_pct: partDiaPct,
            _acum_dia_pct: acumDiaPct,
            _es_top80_dia: esTop80Dia,
          };
        });

        return {
          key: d.key,
          dia: d.dia,
          orden: d.orden,
          total_clientes: d.total_clientes,
          venta_mtd: Math.round(d.venta_mtd * 100) / 100,
          unidades: d.unidades,
          cajas: Math.round(d.cajas * 100) / 100,
          facturas_efectivas: d.facturas_efectivas,
          drop_size: d.facturas_efectivas > 0 ? Math.round((d.venta_mtd / d.facturas_efectivas) * 100) / 100 : 0,
          concentracion: calcularConcentracionPareto(d.clientes),
          crecimiento_l4m: calcularCrecimientoL4m(d.clientes),
          rangos: opciones.map(op => d.rangosMap[op.key]),
          clientes: clientesEnriquecidos,
        };
      });

    return {
      ruta: r.ruta,
      canal: r.canal,
      vendedor: r.vendedor,
      total_clientes: r.total_clientes,
      venta_mtd: Math.round(r.venta_mtd * 100) / 100,
      unidades: r.unidades,
      cajas: Math.round(r.cajas * 100) / 100,
      facturas_efectivas: r.facturas_efectivas,
      drop_size: r.facturas_efectivas > 0 ? Math.round((r.venta_mtd / r.facturas_efectivas) * 100) / 100 : 0,
      concentracion: calcularConcentracionPareto(r.clientes),
      crecimiento_l4m: calcularCrecimientoL4m(r.clientes),
      rangos: opciones.map(op => r.rangosMap[op.key]),
      dias,
    };
  });

  const col = sortRutaCol.value;
  const dir = sortRutaDir.value === 'asc' ? 1 : -1;
  resultado.sort((a, b) => {
    if (col === 'ruta') {
      return a.ruta.localeCompare(b.ruta, 'es', { numeric: true }) * dir;
    }
    if (col === 'indice_concentracion') {
      const va = a.concentracion?.indice ?? null;
      const vb = b.concentracion?.indice ?? null;
      if (va === null && vb === null) return a.ruta.localeCompare(b.ruta, 'es', { numeric: true });
      if (va === null) return 1;
      if (vb === null) return -1;
      return ((va - vb) * dir) || a.ruta.localeCompare(b.ruta, 'es', { numeric: true });
    }
    if (col === 'crecimiento_l4m') {
      const va = a.crecimiento_l4m?.var_pct ?? null;
      const vb = b.crecimiento_l4m?.var_pct ?? null;
      if (va === null && vb === null) return a.ruta.localeCompare(b.ruta, 'es', { numeric: true });
      if (va === null) return 1;
      if (vb === null) return -1;
      return ((va - vb) * dir) || a.ruta.localeCompare(b.ruta, 'es', { numeric: true });
    }
    return ((Number(a[col] || 0) - Number(b[col] || 0)) * dir)
      || a.ruta.localeCompare(b.ruta, 'es', { numeric: true });
  });

  return resultado;
});

const totalesGlobalesPareto = computed(() => {
  const rutas = gruposRutaPareto.value;
  const opciones = configCriterioActual.value?.opciones || [];
  const rangosTot = Object.fromEntries(opciones.map(op => [op.key, {
    key: op.key,
    label: op.label,
    corto: etiquetaCortaRango(op.label),
    color: op.color,
    count: 0,
  }]));

  let totalClientes = 0;
  let ventaMtd = 0;
  let unidades = 0;
  let cajas = 0;
  let facturas = 0;

  for (const r of rutas) {
    totalClientes += r.total_clientes;
    ventaMtd += r.venta_mtd;
    unidades += r.unidades;
    cajas += r.cajas;
    facturas += r.facturas_efectivas;
    for (const rg of r.rangos) {
      if (rangosTot[rg.key]) {
        rangosTot[rg.key].count += rg.count;
      }
    }
  }

  return {
    total_rutas: rutas.length,
    total_clientes: totalClientes,
    venta_mtd: Math.round(ventaMtd * 100) / 100,
    unidades,
    cajas: Math.round(cajas * 100) / 100,
    facturas_efectivas: facturas,
    drop_size: facturas > 0 ? Math.round((ventaMtd / facturas) * 100) / 100 : 0,
    concentracion: calcularConcentracionPareto(clientesFiltrados.value),
    crecimiento_l4m: calcularCrecimientoL4m(clientesFiltrados.value),
    rangos: opciones.map(op => rangosTot[op.key]),
  };
});

function clientesDelDiaFiltrados(grupoDia) {
  let lista = grupoDia?.clientes || [];
  if (filtroCrecDia.value) {
    lista = lista.filter(c => clasificarCrecimientoClienteL4m(c) === filtroCrecDia.value);
  }
  const q = busquedaClienteDia.value.trim().toLowerCase();
  if (q) {
    lista = lista.filter(c =>
      String(c.cliente || '').toLowerCase().includes(q) ||
      String(c.cliente_id || '').toLowerCase().includes(q)
    );
  }
  return lista;
}

const clientesParaMapa = computed(() => {
  return clientesFiltrados.value.filter(c => {
    const lat = parseFloat(c.latitud);
    const lon = parseFloat(c.longitud);
    return !isNaN(lat) && !isNaN(lon) && Math.abs(lat) > 0.0001 && Math.abs(lon) > 0.0001;
  });
});

const conteoUsuariosPorRango = computed(() => {
  const clientes = clientesParaMapa.value;
  const conteos = { total: 0 };
  const opciones = configCriterioActual.value?.opciones || [];
  opciones.forEach(op => {
    conteos[op.key] = 0;
  });

  for (const c of clientes) {
    conteos.total++;
    const info = resolverGrupoYColorCliente(c);
    if (info && info.key) {
      conteos[info.key] = (conteos[info.key] || 0) + 1;
    }
  }

  return conteos;
});

const totalUsuariosCalorActivos = computed(() => {
  const opciones = configCriterioActual.value?.opciones || [];
  return opciones.reduce((acc, op) => {
    const activo = capasRangosActivas.value[op.key] !== false;
    return activo ? acc + (conteoUsuariosPorRango.value[op.key] || 0) : acc;
  }, 0);
});

const totalUsuariosCalorTotal = computed(() => {
  return conteoUsuariosPorRango.value.total || 0;
});

function actualizarCapasMapaDebounced(forzarAjuste = false) {
  if (debounceMapaTimer) clearTimeout(debounceMapaTimer);
  debounceMapaTimer = setTimeout(() => {
    actualizarCapasMapa(forzarAjuste);
  }, 100);
}

watch([filtroTipoNegocio, mostrarInactivos, () => store.filtrosAplicados?.busqueda, clientesSeleccionados], () => {
  actualizarCapasMapaDebounced(false);
});

watch([() => store.filtrosAplicados?.canalesSeleccionados, () => store.filtrosAplicados?.rutasSeleccionadas], () => {
  actualizarCapasMapaDebounced(true);
});

function inicializarMapa() {
  const container = document.getElementById('mapaCalorParetoContainer');
  if (!container || mapaInstancia) return;

  const loc = mapsConfig.defaultLocation;
  mapaInstancia = L.map(container, {
    center: [loc.lat, loc.lng],
    zoom: loc.zoom,
    zoomControl: true,
    preferCanvas: true,
  });

  const tileCfg = mapsConfig.tileLayers.openStreetMap;
  L.tileLayer(tileCfg.url, {
    attribution: tileCfg.attribution,
    maxZoom: tileCfg.maxZoom,
  }).addTo(mapaInstancia);

  mapaInstancia.on('zoomend', () => {
    const canvasHeat = document.querySelectorAll('.leaflet-heatmap-layer');
    canvasHeat.forEach((c, idx) => {
      c.style.opacity = (canvasHeat.length > 1 && idx === 0) ? '0.55' : '0.92';
    });
  });

  actualizarCapasMapa(true);
}

function generarPopupHtml(c) {
  const mtdFormateado = Number(c.venta_mtd || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 });
  const dropFormateado = Number(c.drop_size || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 });
  const colEstado = c.estado_cliente === 'ACTIVO' ? '#059669' : '#DC2626';

  return `
    <div style="font-family:-apple-system,BlinkMacSystemFont,sans-serif; min-width:240px; line-height:1.4; font-size:11px; padding:2px;">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
        <div style="display:flex; align-items:center; gap:4px;">
          <span style="font-size:9px; font-weight:800; padding:2px 6px; border-radius:4px; background:#EFF6FF; color:#1E3A8A; border:1px solid #BFDBFE;">
            Clase ${c.clasificacion || c._clase_monto || 'C'} · ${c.tipo_negocio || 'Cliente'}
          </span>
          <span style="font-size:9px; font-weight:800; padding:2px 6px; border-radius:4px; background:#F1F5F9; color:#334155; border:1px solid #CBD5E1; font-family:ui-monospace, monospace;">
            Cód: ${c.cliente_id}
          </span>
        </div>
        <span style="font-size:9px; font-weight:bold; color:${colEstado};">
          ${c.estado_cliente || 'ACTIVO'}
        </span>
      </div>

      <div style="font-size:12px; font-weight:800; color:#0F172A;">${c.cliente}</div>
      <div style="font-size:10px; color:#475569;">${c.direccion || 'Sin Dirección'}</div>
      <div style="font-size:10px; color:#64748B; margin-top:2px;">Ruta: <b>${c.ruta}</b> · Prev: ${c.vendedor || 'S/A'}</div>

      <div style="margin-top:6px; padding:6px; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; font-size:10px; display:grid; grid-template-columns:1fr 1fr; gap:4px;">
        <div><b>1. Volumen Bs:</b><br><span style="color:#0F172A; font-weight:bold;">Bs ${mtdFormateado}</span></div>
        <div><b>1. Unid / Cajas:</b><br><span style="color:#0F172A;">${c.unidades || 0} u. / ${c.cajas || 0} cj.</span></div>
        <div><b>2. Frecuencia:</b><br><span style="color:#0F172A; font-weight:bold;">${c.facturas_efectivas || 0} fac. efectivas</span></div>
        <div><b>3. Portafolio:</b><br><span style="color:#0F172A;">${c.skus_distintos || 0} SKUs · ${c.marcas_distintas || 0} Mrc</span></div>
        <div><b>4. Drop Size:</b><br><span style="color:#0F172A; font-weight:bold;">Bs ${dropFormateado}</span></div>
        <div><b>5. Consistencia:</b><br><span style="color:#0F172A;">${c.meses_activos_6m || 0}m (6M) / ${c.meses_activos_12m || 0}m (12M)</span></div>
      </div>

      <div style="margin-top:6px; display:flex; gap:4px; flex-wrap:wrap;">
        <button onclick="window.__abrirModalAmplitudPorId(${c.cliente_id})"
                style="flex:1; background:#0071E3; color:#FFF; font-size:9px; font-weight:bold; padding:4px 6px; border-radius:4px; border:none; cursor:pointer;">
          Ver SKUs / Marcas
        </button>
        <button onclick="window.__abrirModalFrecuenciaPorId(${c.cliente_id})"
                style="flex:1; background:#0F766E; color:#FFF; font-size:9px; font-weight:bold; padding:4px 6px; border-radius:4px; border:none; cursor:pointer;">
          Ver Facturas
        </button>
        ${c.tiene_fotos ? `
          <button onclick="window.__abrirModalFotosPorId(${c.cliente_id})"
                  style="flex:1; background:#D97706; color:#FFF; font-size:9px; font-weight:bold; padding:4px 6px; border-radius:4px; border:none; cursor:pointer;">
            Fotos
          </button>
        ` : ''}
      </div>
    </div>
  `;
}

function actualizarCapasMapa(forzarAjusteBounds = false) {
  if (!mapaInstancia || vistaActiva.value !== 'mapa') return;

  // Limpiar capas térmicas anteriores
  if (capasTermicas && capasTermicas.length > 0) {
    capasTermicas.forEach(capa => {
      try {
        if (mapaInstancia && mapaInstancia.hasLayer(capa)) {
          mapaInstancia.removeLayer(capa);
        }
      } catch (e) {
        // ignore
      }
    });
    capasTermicas = [];
  }

  // Limpiar capa de puntos anteriores
  if (capaPuntos && mapaInstancia) {
    mapaInstancia.removeLayer(capaPuntos);
    capaPuntos = null;
  }

  const clientes = clientesParaMapa.value;
  if (clientes.length === 0) return;

  const bounds = [];
  const markers = [];
  const calorActivo = Boolean(mapaCapas.value.calor);
  const puntosActivos = Boolean(mapaCapas.value.puntos);
  const cfg = configCriterioActual.value;

  // Capa base gris suave para clientes en 0 + capa térmica principal continua para clientes con venta
  const puntosCalor = [];
  const puntosCero = [];
  const markersPorCategoria = {};
  if (cfg?.opciones) {
    cfg.opciones.forEach(op => {
      markersPorCategoria[op.key] = [];
    });
  }

  for (const c of clientes) {
    const lat = parseFloat(c.latitud);
    const lon = parseFloat(c.longitud);
    if (isNaN(lat) || isNaN(lon) || (lat === 0 && lon === 0)) continue;

    bounds.push([lat, lon]);
    const info = resolverGrupoYColorCliente(c);
    const permiso = capasRangosActivas.value[info.key] !== false;

    if (!permiso) continue;

    if (calorActivo) {
      if ((info.intensity || 0) > 0) {
        const peso = Math.max(0.15, Math.min(1.0, info.intensity));
        puntosCalor.push([lat, lon, peso]);
      } else {
        puntosCero.push([lat, lon, 0.45]);
      }
    }

    if (puntosActivos) {
      const marker = L.circleMarker([lat, lon], {
        radius: calorActivo ? 3.5 : 5.0,
        fillColor: info.color,
        fillOpacity: calorActivo ? 0.78 : 0.90,
        color: '#FFFFFF',
        weight: calorActivo ? 1.0 : 1.5,
      });
      marker.bindPopup(() => generarPopupHtml(c));
      if (!markersPorCategoria[info.key]) {
        markersPorCategoria[info.key] = [];
      }
      markersPorCategoria[info.key].push(marker);
    }
  }

  // Orden inverso para apilar los marcadores de mayor valor encima
  const opcionesOrdenadas = [...(cfg?.opciones || [])].reverse();

  // 1. Capa base gris para clientes con valor 0 (Sin Venta / Sin Actividad)
  if (calorActivo && typeof L.heatLayer === 'function' && puntosCero.length > 0) {
    const heatCero = L.heatLayer(puntosCero, {
      radius: 26,
      blur: 20,
      maxZoom: 11,
      max: 1.0,
      minOpacity: 0.18,
      gradient: GRADIENTE_GRIS_CERO,
    }).addTo(mapaInstancia);
    capasTermicas.push(heatCero);
  }

  // 2. Capa térmica principal continua (Azul -> Cian -> Verde -> Amarillo -> Naranja -> Rojo -> Carmesí)
  if (calorActivo && typeof L.heatLayer === 'function' && puntosCalor.length > 0) {
    const heatLayer = L.heatLayer(puntosCalor, {
      radius: 36,
      blur: 26,
      maxZoom: 11,
      max: 1.0,
      minOpacity: 0.22,
      gradient: GRADIENTE_TERMICO_CLASICO,
    }).addTo(mapaInstancia);

    capasTermicas.push(heatLayer);

    nextTick(() => {
      const canvasHeat = document.querySelectorAll('.leaflet-heatmap-layer');
      canvasHeat.forEach((c, idx) => {
        // Si hay capa gris de fondo, mantenerla más sutil que la capa térmica principal
        c.style.opacity = (puntosCero.length > 0 && idx === 0) ? '0.55' : '0.92';
      });
    });
  }

  if (puntosActivos) {
    const markersOrdenados = [];
    for (const op of opcionesOrdenadas) {
      const lista = markersPorCategoria[op.key] || [];
      markersOrdenados.push(...lista);
    }
    if (markersOrdenados.length > 0) {
      capaPuntos = L.layerGroup(markersOrdenados);
      mapaInstancia.addLayer(capaPuntos);
    }
  }

  if (bounds.length > 0 && !marcadorEnfocado && (!mapaAjustadoInicial || forzarAjusteBounds)) {
    mapaInstancia.fitBounds(bounds, { padding: [25, 25], maxZoom: 14 });
    mapaAjustadoInicial = true;
  }
}

function enfocarClienteEnMapa(cliente) {
  clienteSeleccionadoId.value = cliente.cliente_id;

  if (!cliente.latitud || !cliente.longitud || (cliente.latitud === 0 && cliente.longitud === 0)) {
    return;
  }

  if (vistaActiva.value !== 'mapa') {
    vistaActiva.value = 'mapa';
  }

  nextTick(() => {
    if (!mapaInstancia) {
      inicializarMapa();
    }
    if (mapaInstancia) {
      mapaInstancia.invalidateSize();
      mapaInstancia.flyTo([cliente.latitud, cliente.longitud], 17, { animate: true, duration: 0.6 });

      if (marcadorEnfocado) {
        mapaInstancia.removeLayer(marcadorEnfocado);
      }

      marcadorEnfocado = L.circleMarker([cliente.latitud, cliente.longitud], {
        radius: 9,
        fillColor: '#0071E3',
        fillOpacity: 1.0,
        color: '#FFFFFF',
        weight: 3,
      }).addTo(mapaInstancia);

      marcadorEnfocado.bindPopup(generarPopupHtml(cliente)).openPopup();
    }
  });
}

function getClaseParetoBadge(clase) {
  if (clase === 'A') return 'bg-emerald-50 text-emerald-800 border border-emerald-300 font-bold';
  if (clase === 'B') return 'bg-amber-50 text-amber-800 border border-amber-300 font-bold';
  return 'bg-slate-100 text-slate-600 border border-slate-300';
}

function getMicroBadge(clase) {
  if (clase === 'A') return 'bg-emerald-100 text-emerald-900 font-bold';
  if (clase === 'B') return 'bg-amber-100 text-amber-900 font-bold';
  return 'bg-slate-200 text-slate-700';
}

function getClaseTendencia(v) {
  if (!v || v.var_pct === undefined) return 'text-slate-400';
  if (v.tendencia === 'up') return 'text-emerald-700 font-bold';
  if (v.tendencia === 'down') return 'text-rose-700 font-bold';
  return 'text-slate-500';
}

function formatVarPct(v) {
  if (!v || v.var_pct === undefined) return '-';
  if (v.estado === 'NUEVO') return 'NUEVO';
  if (v.estado === 'DESERCIÓN') return 'DESERC.';
  if (v.estado === 'SIN VENTA') return '-';
  const flecha = v.tendencia === 'up' ? '+' : '';
  return `${flecha}${v.var_pct.toFixed(0)}%`;
}

function formatNum(v) {
  if (v === null || v === undefined) return '0.00';
  return Number(v).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function formatEntero(n) {
  return Number(n || 0).toLocaleString('es-BO', { maximumFractionDigits: 0 });
}

function calcularPorcentaje(parcial, total) {
  if (!total || total <= 0) return '0.0';
  return ((Number(parcial || 0) / total) * 100).toFixed(1);
}

// Modales
async function abrirModalAmplitud(cliente) {
  clienteAmplitudActivo.value = cliente;
  modalAmplitudVisible.value = true;
  cargandoModalAmplitud.value = true;
  itemsAmplitud.value = [];
  try {
    const res = await axios.post('/supervisor/avance/paretos/detalle-amplitud', {
      cliente_id: cliente.cliente_id,
      fecha_inicio: store.filtrosAplicados?.fechaInicio || store.fechaInicio,
      fecha_corte: store.filtrosAplicados?.fechaCorte || store.fechaCorte,
    });
    itemsAmplitud.value = res.data?.items || [];
  } catch (err) {
    console.error('Error cargando amplitud:', err);
  } finally {
    cargandoModalAmplitud.value = false;
  }
}

function cerrarModalAmplitud() {
  modalAmplitudVisible.value = false;
  clienteAmplitudActivo.value = null;
  itemsAmplitud.value = [];
}

async function abrirModalFrecuencia(cliente) {
  clienteFrecuenciaActivo.value = cliente;
  modalFrecuenciaVisible.value = true;
  cargandoModalFrecuencia.value = true;
  itemsFrecuencia.value = [];
  try {
    const res = await axios.post('/supervisor/avance/paretos/detalle-frecuencia', {
      cliente_id: cliente.cliente_id,
      fecha_inicio: store.filtrosAplicados?.fechaInicio || store.fechaInicio,
      fecha_corte: store.filtrosAplicados?.fechaCorte || store.fechaCorte,
    });
    itemsFrecuencia.value = res.data?.compras || [];
  } catch (err) {
    console.error('Error cargando frecuencia:', err);
  } finally {
    cargandoModalFrecuencia.value = false;
  }
}

function cerrarModalFrecuencia() {
  modalFrecuenciaVisible.value = false;
  clienteFrecuenciaActivo.value = null;
  itemsFrecuencia.value = [];
}

function abrirModalFotos(cliente) {
  clienteFotosActivo.value = cliente;
  modalFotosVisible.value = true;
}

async function ejecutarConsulta() {
  if (marcadorEnfocado && mapaInstancia) {
    mapaInstancia.removeLayer(marcadorEnfocado);
    marcadorEnfocado = null;
  }

  clientesExpandidos.value = new Set();
  historial6mClientes.value = {};
  cargandoHistorialCliente.value = {};
  clientesSeleccionados.value = [];
  rutaExpandida.value = null;
  diaExpandidoKey.value = null;
  busquedaClienteDia.value = '';
  filtroCrecDia.value = '';

  cargando.value = true;
  errorMensaje.value = '';

  try {
    const res = await axios.post('/supervisor/avance/paretos/data', {
      fecha_inicio: store.filtrosAplicados?.fechaInicio || store.fechaInicio,
      fecha_corte: store.filtrosAplicados?.fechaCorte || store.fechaCorte,
    });
    datosPareto.value = res.data;
  } catch (err) {
    console.error('Error al cargar datos de Pareto:', err);
    errorMensaje.value = err?.response?.data?.message || 'Error al consultar los datos de análisis Pareto.';
  } finally {
    cargando.value = false;
    mapaAjustadoInicial = false;
    if (vistaActiva.value === 'mapa') {
      nextTick(() => {
        if (!mapaInstancia) {
          inicializarMapa();
        } else {
          mapaInstancia.invalidateSize();
          actualizarCapasMapa(true);
        }
      });
    }
  }
}

function handleClickOutside(e) {
  if (refMenuCapas.value && !refMenuCapas.value.contains(e.target)) {
    menuCapasAbierto.value = false;
  }
  if (clientesDropdownRef.value && !clientesDropdownRef.value.contains(e.target)) {
    menuClientesAbierto.value = false;
  }
}

function handleResize() {
  esPantallaGrande.value = window.innerWidth >= 1024;
  if (mapaInstancia) {
    mapaInstancia.invalidateSize();
  }
}

onMounted(() => {
  store.inicializarDesdeStorage(props);

  document.addEventListener('click', handleClickOutside);
  window.addEventListener('resize', handleResize);

  window.__abrirModalAmplitudPorId = (clienteId) => {
    const c = datosPareto.value?.clientes?.find(x => x.cliente_id === clienteId);
    if (c) abrirModalAmplitud(c);
  };
  window.__abrirModalFrecuenciaPorId = (clienteId) => {
    const c = datosPareto.value?.clientes?.find(x => x.cliente_id === clienteId);
    if (c) abrirModalFrecuencia(c);
  };
  window.__abrirModalFotosPorId = (clienteId) => {
    const c = datosPareto.value?.clientes?.find(x => x.cliente_id === clienteId);
    if (c) abrirModalFotos(c);
  };

  if (vistaActiva.value === 'mapa') {
    nextTick(() => {
      inicializarMapa();
    });
  }

  ejecutarConsulta();
});

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside);
  window.removeEventListener('resize', handleResize);
  delete window.__abrirModalAmplitudPorId;
  delete window.__abrirModalFrecuenciaPorId;
  delete window.__abrirModalFotosPorId;

  if (mapaInstancia) {
    mapaInstancia.remove();
    mapaInstancia = null;
  }
});
</script>

<style>
#mapaCalorParetoContainer .leaflet-tile-pane {
  filter: saturate(0.38) contrast(0.96);
}
</style>

