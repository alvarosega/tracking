<template>
  <SupervisorLayout :title="tituloPagina">
    <div class="space-y-2.5 font-sans">
      <!-- Barra Superior de Filtros Transversales -->
      <AvanceFiltrosBar
        :modo-vendedor="esModoVendedorActivo && (esVolumenKpi || modoActivo === 'resumen')"
        @consultar="ejecutarConsulta"
      >
        <template #after-rutas>
          <!-- Selector Único para evaluar por Ruta o por Vendedor (KPI Volumen y Resumen Multi-KPI) al lado de los filtros -->
          <div
            v-if="esVolumenKpi || modoActivo === 'resumen'"
            class="flex items-center gap-1.5 apple-control-pill rounded-[10px] p-0.5"
            title="Alternar medición entre ventas por Ruta (fact_ventas.ruta) o por Vendedor (fact_ventas.vendedor)"
          >
            <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider pl-2">Ver:</span>
            <div class="inline-flex items-center rounded-[8px] bg-black/[0.04] p-0.5 text-[10.5px] font-bold">
              <button
                type="button"
                @click="setEvaluarPorVendedor(false)"
                :class="!esModoVendedorActivo ? 'bg-white text-[#0071E3] font-bold shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer"
              >
                Por Ruta
              </button>
              <button
                type="button"
                @click="setEvaluarPorVendedor(true)"
                :class="esModoVendedorActivo ? 'bg-white text-[#0071E3] font-bold shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer"
              >
                Por Vendedor
              </button>
            </div>
          </div>

          <!-- Checkbox Validar App para Pizarra Unilever -->
          <label
            v-if="modoActivo === 'pizarra_unilever'"
            class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px] font-semibold text-[#1D1D1F] cursor-pointer"
            title="Al estar marcado (Modo Web y App), suma también lo registrado en la app móvil. Desmarcado: Modo Solo Web."
          >
            <input
              v-model="store.validarApp"
              type="checkbox"
              @change="ejecutarConsulta"
              class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer"
            />
            <span class="whitespace-nowrap">Validar App</span>
            <span class="text-[9.5px] font-normal text-[#86868B]">({{ store.validarApp ? 'Web + App' : 'Solo Web' }})</span>
          </label>

          <!-- Botón de criterios cuando se abre en modo dedicado (NEXO) -->
          <button
            v-if="esModoFijo && kpiActualMeta"
            type="button"
            @click="abrirModalInfoKpi(kpiActualMeta)"
            class="flex items-center gap-1 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px] font-semibold text-[#6E6E73] hover:text-[#0071E3] transition-colors cursor-pointer"
            title="Ver criterio y parámetros de esta vista"
          >
            <span class="font-bold">?</span>
            <span class="hidden sm:inline">Criterios</span>
          </button>
        </template>
      </AvanceFiltrosBar>

      <!-- Segmented Control de KPIs Oficiales (oculto cuando se abre como vista dedicada en NEXO) -->
      <div
        v-if="!esModoFijo"
        class="apple-glass-card rounded-[14px] p-1.5 flex items-center gap-1 w-full overflow-x-auto custom-scroll"
      >
        <button
          type="button"
          @click="cambiarModo('resumen')"
          class="px-3 py-1.5 rounded-[9px] text-[11px] transition-all whitespace-nowrap cursor-pointer shrink-0 font-bold"
          :class="modoActivo === 'resumen'
            ? 'glass-active-pill font-bold shadow-xs'
            : 'text-[#6E6E73] hover:text-[#1D1D1F] hover:bg-white/60 font-semibold'"
        >
          Resumen Multi-KPI
        </button>

        <div class="h-4 w-px bg-black/[0.08] mx-0.5 shrink-0"></div>

        <div
          v-for="kpi in kpisListaVisible"
          :key="kpi.id"
          class="inline-flex items-center gap-0.5 shrink-0"
        >
          <button
            type="button"
            @click="cambiarModo(kpi.id)"
            class="px-2.5 py-1.5 rounded-[9px] text-[11px] transition-all whitespace-nowrap cursor-pointer font-bold"
            :class="modoActivo === kpi.id
              ? 'glass-active-pill font-bold shadow-xs'
              : 'text-[#6E6E73] hover:text-[#1D1D1F] hover:bg-white/60 font-semibold'"
          >
            {{ kpi.nombre }}
          </button>
          <button
            type="button"
            @click.stop="abrirModalInfoKpi(kpi)"
            class="text-[10px] text-[#86868B] hover:text-[#0071E3] font-bold px-1 py-0.5 rounded hover:bg-white/60 transition-colors cursor-pointer"
            title="Ver criterio y reglas de este KPI"
          >
            ?
          </button>
        </div>
      </div>

      <!-- SKELETON LOADER -->
      <div
        v-if="store.cargandoCumplimiento"
        class="flex flex-col min-h-[320px] rounded-[16px] apple-glass-card overflow-hidden border border-white/80 shadow-[0_12px_36px_-6px_rgba(15,23,42,0.06)]"
        :class="alturaContenedorTabla"
      >
        <div class="flex-1 min-h-0 overflow-hidden">
          <table class="w-full text-left border-separate border-spacing-0">
            <thead>
              <tr class="bg-[#F8F8FA]">
                <th class="py-3 px-3 border-b border-black/[0.08] w-10 text-center">
                  <div class="h-2.5 w-4 mx-auto rounded bg-black/[0.08] animate-pulse"></div>
                </th>
                <th class="py-3 px-3 border-b border-black/[0.08] min-w-[180px]">
                  <div class="h-2.5 w-28 rounded bg-black/[0.08] animate-pulse"></div>
                </th>
                <th
                  v-for="col in (modoActivo === 'cob_core' ? 6 : (esCobertura ? 6 : 4))"
                  :key="col"
                  class="py-3 px-3 border-b border-black/[0.08] text-right"
                >
                  <div class="h-2.5 w-20 ml-auto rounded bg-black/[0.08] animate-pulse"></div>
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.04] bg-white/70">
              <tr v-for="row in 14" :key="row">
                <td class="py-2.5 px-3 text-center">
                  <div class="h-3 w-4 mx-auto rounded bg-black/[0.06] animate-pulse"></div>
                </td>
                <td class="py-2.5 px-3">
                  <div class="flex items-center gap-2">
                    <div class="w-3.5 h-3.5 rounded bg-black/[0.06] animate-pulse shrink-0"></div>
                    <div class="space-y-1.5 flex-1">
                      <div class="h-3 rounded bg-black/[0.08] animate-pulse" :class="row % 2 === 0 ? 'w-24' : 'w-32'"></div>
                      <div class="h-2 rounded bg-black/[0.05] animate-pulse" :class="row % 3 === 0 ? 'w-36' : 'w-28'"></div>
                    </div>
                  </div>
                </td>
                <td
                  v-for="col in (modoActivo === 'cob_core' ? 6 : (esCobertura ? 6 : 4))"
                  :key="col"
                  class="py-2.5 px-3 text-right"
                >
                  <div
                    class="h-3 ml-auto rounded bg-black/[0.06] animate-pulse"
                    :class="(row + col) % 3 === 0 ? 'w-16' : ((row + col) % 2 === 0 ? 'w-20' : 'w-14')"
                  ></div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="bg-[#F8F8FA] border-t border-black/[0.08] px-3 py-2.5 flex items-center justify-between gap-4 shrink-0">
          <div class="flex items-center gap-3">
            <div class="h-3 w-10 rounded bg-black/[0.08] animate-pulse"></div>
            <div class="h-3 w-32 rounded bg-black/[0.08] animate-pulse"></div>
          </div>
          <div class="flex items-center gap-6">
            <div v-for="col in (modoActivo === 'cob_core' ? 6 : (esCobertura ? 6 : 4))" :key="col" class="h-3 w-16 rounded bg-black/[0.08] animate-pulse"></div>
          </div>
        </div>
      </div>

      <!-- Error -->
      <div v-else-if="store.errorCumplimiento" class="p-4 rounded-[12px] bg-red-50/80 backdrop-blur-md text-red-700 border border-red-200/80 text-[12px] font-semibold text-center">
        {{ store.errorCumplimiento }}
      </div>

      <!-- ── VISTA 1: RESUMEN MULTI-KPI ── -->
      <section
        v-else-if="modoActivo === 'resumen' && rutasFiltradas.length > 0"
        class="h-[calc(100vh-9.5rem)] flex flex-col rounded-[16px] apple-glass-card overflow-hidden border border-white/80 shadow-[0_12px_36px_-6px_rgba(15,23,42,0.06)]"
      >
        <!-- Contenedor con SCROLL INTERNO (Vertical para filas + Horizontal para KPIs) -->
        <div class="flex-1 min-h-0 overflow-auto custom-scroll relative">
          <table class="w-full text-left border-separate border-spacing-0 text-[11px]">
            <thead class="text-[#1D1D1F] font-bold text-[10px] uppercase tracking-tight">
              <tr>
                <!-- Columna # congelada -->
                <th class="sticky top-0 left-0 z-40 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] w-10 text-center shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)]">
                  #
                </th>
                <!-- Columna Ruta congelada -->
                <th
                  @click="toggleSortResumen('ruta')"
                  class="sticky top-0 left-10 z-40 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] min-w-[160px] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08),inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors group/th"
                  title="Ordenar por Ruta"
                >
                  <div class="flex items-center gap-1.5">
                    <span :class="sortResumenCol === 'ruta' ? 'text-[#0071E3] font-bold' : ''">
                      {{ esModoVendedorActivo ? 'Vendedor / Rutas' : 'Ruta / Preventista' }}
                    </span>
                    <svg v-if="sortResumenCol === 'ruta'" class="w-3 h-3 text-[#0071E3] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path v-if="sortResumenDir === 'desc'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
                      <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7" />
                    </svg>
                  </div>
                </th>
                <!-- Columnas de KPIs congeladas arriba -->
                <th
                  v-for="kpi in kpisListaVisible"
                  :key="kpi.id"
                  @click="toggleSortResumen(kpi.id)"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-center whitespace-nowrap cursor-pointer hover:bg-black/[0.04] transition-colors shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] group/th"
                  :class="sortResumenCol === kpi.id ? 'bg-blue-50/70' : ''"
                  :title="`Ordenar por ${kpi.nombre}`"
                >
                  <div class="flex items-center justify-center gap-1.5">
                    <span :class="sortResumenCol === kpi.id ? 'text-[#0071E3] font-bold' : ''">{{ kpi.corto }}</span>
                    <svg v-if="sortResumenCol === kpi.id" class="w-3 h-3 text-[#0071E3] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path v-if="sortResumenDir === 'desc'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
                      <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7" />
                    </svg>
                    <button
                      type="button"
                      @click.stop="cambiarModo(kpi.id)"
                      class="p-0.5 rounded hover:bg-black/[0.08] text-[#86868B] hover:text-[#0071E3] transition-colors ml-0.5"
                      :title="`Ver detalle monográfico de ${kpi.nombre}`"
                    >
                      <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                      </svg>
                    </button>
                  </div>
                </th>
                <!-- Columna Score Promedio -->
                <th
                  @click="toggleSortResumen('score_promedio')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-center whitespace-nowrap cursor-pointer hover:bg-black/[0.04] transition-colors shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)]"
                  title="Ordenar por Score Promedio"
                >
                  <div class="flex items-center justify-center gap-1">
                    <span :class="sortResumenCol === 'score_promedio' ? 'text-[#0071E3] font-bold' : ''">Score</span>
                  </div>
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.04] bg-white/70">
              <tr
                v-for="(r, idx) in rutasFiltradas"
                :key="esModoVendedorActivo ? (r.clave_id || r.vendedor || idx) : r.ruta"
                class="hover:bg-blue-50/40 transition-colors group"
              >
                <td class="py-2 px-3 text-center font-mono font-bold text-[#86868B] text-[10px] sticky left-0 z-20 bg-white group-hover:bg-blue-50/40">
                  {{ idx + 1 }}
                </td>
                <td class="py-2 px-3 font-sans sticky left-10 z-20 bg-white group-hover:bg-blue-50/40 shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)]">
                  <template v-if="esModoVendedorActivo">
                    <div class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer inline-flex items-center gap-1.5" @click="cambiarModo('vol_general')">
                      <span class="truncate max-w-[155px]" :title="r.vendedor">{{ r.vendedor || 'No Asignado' }}</span>
                      <span v-if="r.canal" class="text-[9px] font-mono px-1 py-0.2 rounded bg-black/[0.04] text-[#6E6E73] shrink-0">{{ r.canal }}</span>
                    </div>
                    <div class="text-[10px] text-[#6E6E73] truncate max-w-[175px]" :title="resumenRutasVendedor(r)">
                      {{ resumenRutasVendedor(r) }}
                    </div>
                  </template>
                  <template v-else>
                    <div class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer inline-flex items-center gap-1.5" @click="cambiarModo('vol_general')">
                      <span>{{ r.ruta }}</span>
                      <span v-if="r.canal" class="text-[9px] font-mono px-1 py-0.2 rounded bg-black/[0.04] text-[#6E6E73]">{{ r.canal }}</span>
                    </div>
                    <div class="text-[10px] text-[#6E6E73] truncate max-w-[150px]">{{ r.vendedor || 'No Asignado' }}</div>
                  </template>
                </td>
                <td
                  v-for="kpi in kpisListaVisible"
                  :key="kpi.id"
                  class="py-2 px-3 text-center whitespace-nowrap"
                  :class="sortResumenCol === kpi.id ? 'bg-blue-50/20' : ''"
                >
                  <div class="flex flex-col items-center gap-0.5">
                    <template v-if="kpi.id === 'cob_core'">
                      <div class="flex items-center justify-center font-mono">
                        <span class="font-bold text-[12px] text-[#1D1D1F]">
                          {{ r.kpis?.[kpi.id]?.logrado ?? 0 }} Cli
                        </span>
                      </div>
                      <div class="text-[9px] text-[#86868B] font-mono">
                        Histórico 3M
                      </div>
                    </template>
                    <template v-else>
                      <div class="flex items-center justify-center font-mono">
                        <span
                          class="font-bold text-[12px]"
                          :class="colorKpiResumen(kpi.id, r.kpis?.[kpi.id])"
                          :title="r.kpis?.[kpi.id]?.pct_ritmo !== undefined ? `Ritmo esperado: ${formatPct(r.kpis?.[kpi.id]?.pct_ritmo)}` : undefined"
                        >
                          {{ formatPct(r.kpis?.[kpi.id]?.pct) }}
                        </span>
                      </div>
                      <div class="text-[9px] text-[#86868B] font-mono">
                        {{ formatLogroResumen(r.kpis?.[kpi.id]?.logrado, kpi.tipo) }} / {{ formatLogroResumen(r.kpis?.[kpi.id]?.meta, kpi.tipo) }}
                      </div>
                    </template>
                  </div>
                </td>
                <!-- Score Promedio -->
                <td class="py-2 px-3 text-center font-mono font-bold text-[12px]" :class="colorPct(r.score_promedio)">
                  {{ formatPct(r.score_promedio) }}
                </td>
              </tr>
            </tbody>

            <!-- Totales Fijos Abajo -->
            <tfoot v-if="totalesResumen" class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-30 font-mono tabular-nums shadow-[inset_0_1px_0_rgba(0,0,0,0.08)]">
              <tr>
                <td class="py-2.5 px-3 text-center text-[10px] text-[#6E6E73] sticky bottom-0 left-0 z-40 bg-[#F8F8FA] font-sans">TOTAL</td>
                <td class="py-2.5 px-3 text-[10px] text-[#6E6E73] sticky bottom-0 left-10 z-40 bg-[#F8F8FA] font-sans shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)]">
                  CONSOLIDADO ({{ rutasFiltradas.length }})
                </td>
                <td
                  v-for="kpi in kpisListaVisible"
                  :key="kpi.id"
                  class="py-2.5 px-3 text-center sticky bottom-0 z-30 bg-[#F8F8FA]"
                >
                  <div class="flex flex-col items-center gap-0.5">
                    <template v-if="kpi.id === 'cob_core'">
                      <span class="font-bold text-[12px] text-[#1D1D1F]">
                        {{ totalesResumen[kpi.id]?.logrado ?? 0 }} Cli
                      </span>
                      <span class="text-[9px] text-[#6E6E73]">
                        Sin Meta
                      </span>
                    </template>
                    <template v-else>
                      <span
                        class="font-bold text-[12px]"
                        :class="colorKpiResumen(kpi.id, totalesResumen[kpi.id])"
                        :title="totalesResumen[kpi.id]?.pct_ritmo !== undefined ? `Ritmo consolidado: ${formatPct(totalesResumen[kpi.id]?.pct_ritmo)}` : undefined"
                      >
                        {{ formatPct(totalesResumen[kpi.id]?.pct) }}
                      </span>
                      <span class="text-[9px] text-[#6E6E73]">
                        {{ formatLogroResumen(totalesResumen[kpi.id]?.logrado, kpi.tipo) }} / {{ formatLogroResumen(totalesResumen[kpi.id]?.meta, kpi.tipo) }}
                      </span>
                    </template>
                  </div>
                </td>
                <td class="py-2.5 px-3 text-center sticky bottom-0 z-30 bg-[#F8F8FA] text-[12px]" :class="colorPct(promedioGlobalScore)">
                  {{ formatPct(promedioGlobalScore) }}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>

      <!-- ── VISTA 2: DETALLE MONOGRÁFICO POR KPI (1 al 7) ── -->
      <section
        v-else-if="modoActivo !== 'resumen' && modoActivo !== 'pizarra_unilever' && itemsMonograficoFiltrados.length > 0"
        class="flex flex-col rounded-[16px] apple-glass-card overflow-hidden border border-white/80 shadow-[0_12px_36px_-6px_rgba(15,23,42,0.06)]"
        :class="alturaContenedorTabla"
      >
        <div class="flex-1 min-h-0 overflow-auto custom-scroll relative">
          <table
            class="w-full text-left border-separate border-spacing-0 text-[11px]"
            :class="modoActivo === 'cob_core' ? 'table-fixed min-w-[820px]' : ''"
          >
            <colgroup v-if="modoActivo === 'cob_core'">
              <col class="w-[44px]" />
              <col />
              <col class="w-[100px]" />
              <col class="w-[96px]" />
              <col class="w-[132px]" />
              <col class="w-[112px]" />
              <col class="w-[116px]" />
              <col class="w-[76px]" />
            </colgroup>
            <thead class="text-[#1D1D1F] font-bold text-[10px] uppercase tracking-tight">
              <tr>
                <th class="sticky top-0 left-0 z-40 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] w-[44px] text-center shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)]">#</th>
                <th
                  @click="toggleSortKpi(esModoVendedorActivo && esVolumenKpi ? 'vendedor' : 'ruta')"
                  class="sticky top-0 left-[44px] z-40 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] min-w-[170px] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08),inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors group/th"
                  :title="esModoVendedorActivo && esVolumenKpi ? 'Ordenar por Vendedor' : 'Ordenar por Ruta'"
                >
                  <div class="flex items-center gap-1.5">
                    <span :class="(sortKpiCol === 'ruta' || sortKpiCol === 'vendedor') ? 'text-[#0071E3] font-bold' : ''">
                      {{ (esModoVendedorActivo && esVolumenKpi) ? 'Vendedor / Rutas Facturadas' : 'Ruta / Preventista' }}
                    </span>
                    <svg v-if="sortKpiCol === 'ruta' || sortKpiCol === 'vendedor'" class="w-3 h-3 text-[#0071E3] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path v-if="sortKpiDir === 'desc'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
                      <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7" />
                    </svg>
                  </div>
                </th>
                <template v-if="modoActivo === 'cob_core'">
                  <th
                    @click="toggleSortKpi('cartera')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] text-[#1D1D1F] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono whitespace-nowrap shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'cartera' ? 'bg-black/[0.05]' : ''"
                  >
                    Cartera Oficial
                  </th>
                  <th
                    @click="toggleSortKpi('pct_cobertura_minima')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] text-[#1D1D1F] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono whitespace-nowrap shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'pct_cobertura_minima' ? 'bg-black/[0.05]' : ''"
                    title="Cobertura con monto mínimo del canal (igual que Cobertura 100% de Avance KPIs)"
                  >
                    Cobertura
                  </th>
                  <th
                    @click="toggleSortKpi('total_sugerido')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] text-[#1D1D1F] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono whitespace-nowrap shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'total_sugerido' ? 'bg-black/[0.05]' : ''"
                    title="Total Compra Sugerida Mes (Hábito + Infaltable PPA), independiente de la fecha de corte"
                  >
                    Compra Sugerida Mes
                  </th>
                  <th
                    @click="toggleSortKpi('objetivo_al_corte')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] text-[#1D1D1F] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono whitespace-nowrap shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'objetivo_al_corte' ? 'bg-black/[0.05]' : ''"
                    title="Objetivo acumulado al día de corte según jornadas transcurridas por día de visita (objetivo mensual como referencia debajo)"
                  >
                    Objetivo al Día
                  </th>
                  <th
                    @click="toggleSortKpi('venta_acumulada')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] text-[#1D1D1F] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono whitespace-nowrap shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'venta_acumulada' ? 'bg-black/[0.05]' : ''"
                    title="Venta total real facturada del mes (incluye excedentes sobre el sugerido y Ampliación de Portafolio)"
                  >
                    Venta Acumulada
                  </th>
                  <th
                    @click="toggleSortKpi('pct_avance_cob_core')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] text-[#1D1D1F] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono whitespace-nowrap shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'pct_avance_cob_core' ? 'bg-black/[0.05]' : ''"
                    title="Porcentaje de avance contra el Objetivo al Día (Venta Acumulada / Objetivo al Día)"
                  >
                    % Avance
                  </th>
                </template>
                <template v-else>
                  <th
                    @click="toggleSortKpi('meta')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'meta' ? 'bg-blue-50/70' : ''"
                  >
                    Meta Mes
                  </th>
                  <th
                    @click="toggleSortKpi('logrado')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'logrado' ? 'bg-blue-50/70' : ''"
                  >
                    Logrado
                  </th>
                  <th
                    v-if="!esCobertura"
                    @click="toggleSortKpi('pct')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'pct' ? 'bg-blue-50/70' : ''"
                    :title="pctLinealEsperado > 0 ? `Colores evaluados según avance lineal esperado: ${formatPct(pctLinealEsperado)} (${diasCalendarioActivo?.transcurridos ?? 0}/${diasCalendarioActivo?.totales ?? 0} días hábiles)` : undefined"
                  >
                    <div>% Avance</div>
                    <div v-if="pctLinealEsperado > 0" class="text-[9px] font-normal text-[#86868B] normal-case tracking-normal">
                      Lineal {{ formatPct(pctLinealEsperado) }}
                    </div>
                  </th>
                  <th
                    @click="toggleSortKpi('brecha')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'brecha' ? 'bg-blue-50/70' : ''"
                  >
                    Brecha
                  </th>
                  <!-- Columnas exclusivas de Cobertura: Venta Apertura vs Venta Repetición -->
                  <th
                    v-if="esCobertura"
                    @click="toggleSortKpi('venta_apertura')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  >
                    Venta Apertura
                  </th>
                  <th
                    v-if="esCobertura"
                    @click="toggleSortKpi('venta_repeticion')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  >
                    Venta Repetición
                  </th>
                  <th
                    v-if="esCobertura"
                    @click="toggleSortKpi('pct')"
                    class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] text-right font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                    :class="sortKpiCol === 'pct' ? 'bg-blue-50/70' : ''"
                  >
                    % Avance
                  </th>
                </template>
              </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.04] bg-white/70 font-mono tabular-nums">
              <template v-for="(r, idx) in itemsMonograficoFiltrados" :key="r.clave_id || r.ruta">
                <tr
                  class="hover:bg-blue-50/40 transition-colors group"
                  :class="{ 'focus-dimmed': hayItemExpandido && !isItemExpandido(r) }"
                >
                  <td class="py-2 px-3 text-center font-bold text-[#86868B] text-[10px] sticky left-0 z-20 bg-white group-hover:bg-blue-50/40">
                    {{ idx + 1 }}
                  </td>
                  <td class="py-2 px-3 font-sans sticky left-[44px] z-20 bg-white group-hover:bg-blue-50/40 shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)]">
                    <div class="flex items-center gap-1.5">
                      <button
                        type="button"
                        @click="toggleDetalleItem(r)"
                        class="w-5 h-5 rounded hover:bg-black/[0.05] inline-flex items-center justify-center text-[#86868B] hover:text-[#0071E3] transition-transform cursor-pointer shrink-0"
                        :class="isItemExpandido(r) ? 'rotate-90 text-[#0071E3] font-bold' : ''"
                        :title="(esModoVendedorActivo && esVolumenKpi) ? 'Ver ventas del vendedor por día y cliente' : 'Ver desglose de clientes y días'"
                      >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </button>
                      <div class="min-w-0">
                        <template v-if="esModoVendedorActivo && esVolumenKpi">
                          <div
                            class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer inline-flex items-center gap-1"
                            @click="toggleDetalleItem(r)"
                          >
                            <span>{{ r.vendedor }}</span>
                          </div>
                          <div class="text-[10px] text-[#6E6E73] truncate max-w-[190px]" :title="resumenRutasVendedor(r)">
                            {{ resumenRutasVendedor(r) }}
                            <span v-if="r.canal" class="text-[9px] font-mono px-1 py-0.2 rounded bg-black/[0.04] text-[#6E6E73] ml-1">{{ r.canal }}</span>
                          </div>
                        </template>
                        <template v-else>
                          <div
                            class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer inline-flex items-center gap-1"
                            @click="toggleDetalleItem(r)"
                          >
                            <span>{{ r.ruta }}</span>
                          </div>
                          <div class="text-[10px] text-[#6E6E73] leading-snug break-words">{{ r.vendedor || 'No Asignado' }}</div>
                        </template>
                      </div>
                    </div>
                  </td>
                  <template v-if="modoActivo === 'cob_core'">
                    <td class="py-2 px-3 text-right font-medium text-[#48484A] whitespace-nowrap">{{ r.cartera ?? 0 }} Cli</td>
                    <td
                      class="py-2 px-3 text-right font-mono whitespace-nowrap"
                      :title="`Cobertura con monto mínimo del canal: ${r.cobertura_minima ?? 0} de ${r.cartera ?? 0} clientes (${formatPct(r.pct_cobertura_minima)})`"
                    >
                      <div class="font-bold text-[#1D1D1F]">{{ r.cobertura_minima ?? 0 }} Cli</div>
                      <div class="text-[9px] font-semibold" :class="colorPct(r.pct_cobertura_minima)">{{ formatPct(r.pct_cobertura_minima) }}</div>
                    </td>
                    <td
                      class="py-2 px-3 text-right font-mono whitespace-nowrap"
                      :title="(r.total_sugerido || 0) > 0 ? `Total Compra Sugerida: Bs ${formatNum(r.total_sugerido, 2)}` : ''"
                    >
                      <template v-if="(r.total_sugerido || 0) > 0">
                        <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(r.total_sugerido, 2) }}</div>
                      </template>
                      <span v-else class="text-[#86868B]">-</span>
                    </td>
                    <td
                      class="py-2 px-3 text-right font-mono whitespace-nowrap"
                      :title="(r.objetivo_mes || 0) > 0 ? `Objetivo al Día: Bs ${formatNum(r.objetivo_al_corte, 2)} | Objetivo mensual: Bs ${formatNum(r.objetivo_mes, 2)}` : ''"
                    >
                      <template v-if="(r.objetivo_mes || 0) > 0">
                        <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(r.objetivo_al_corte, 2) }}</div>
                        <div class="text-[9px] text-[#86868B] font-normal">Mes Bs {{ formatNum(r.objetivo_mes, 2) }}</div>
                      </template>
                      <span v-else class="text-[#86868B]">-</span>
                    </td>
                    <td
                      class="py-2 px-3 text-right font-mono font-semibold whitespace-nowrap"
                      :class="(r.venta_acumulada || 0) > 0 ? 'text-[#0071E3]' : 'text-[#86868B] font-normal'"
                      title="Venta total real facturada del mes (incluye excedentes y Ampliación de Portafolio)"
                    >
                      {{ (r.venta_acumulada || 0) > 0 ? `Bs ${formatNum(r.venta_acumulada, 2)}` : '-' }}
                    </td>
                    <td
                      class="py-2 px-3 text-right font-mono font-bold text-[12px] whitespace-nowrap"
                      :class="(r.objetivo_al_corte || 0) > 0 ? colorPct(r.pct_avance_cob_core) : 'text-[#86868B] font-normal'"
                      :title="(r.objetivo_al_corte || 0) > 0 ? `Venta Acumulada (Bs ${formatNum(r.venta_acumulada, 2)}) / Objetivo al Día (Bs ${formatNum(r.objetivo_al_corte, 2)})` : ''"
                    >
                      {{ (r.objetivo_al_corte || 0) > 0 ? `${formatNum(r.pct_avance_cob_core, 2)}%` : '-' }}
                    </td>
                  </template>
                  <template v-else>
                    <td class="py-2 px-3 text-right font-medium text-[#1D1D1F]">{{ formatValorKpi(r.meta) }}</td>
                    <td class="py-2 px-3 text-right font-bold text-[#1D1D1F]">{{ formatValorKpi(r.logrado) }}</td>
                    <td
                      v-if="!esCobertura"
                      class="py-2 px-3 text-right font-bold text-[12px]"
                      :class="colorAvanceKpi(r)"
                      :title="tooltipAvanceLineal(r)"
                    >
                      {{ formatPct(r.pct) }}
                    </td>
                    <td class="py-2 px-3 text-right font-medium" :class="r.brecha > 0 ? 'text-red-600' : 'text-emerald-600'">
                      {{ formatValorKpi(r.brecha) }}
                    </td>
                    <!-- Cobertura: Venta Apertura vs Venta Repetición -->
                    <td v-if="esCobertura" class="py-2 px-3 text-right">
                      <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(r.venta_apertura ?? r.venta_cobertura, 1) }}</div>
                      <div class="text-[9px] text-[#6E6E73] font-sans">{{ formatPct(r.pct_apertura) }}</div>
                    </td>
                    <td v-if="esCobertura" class="py-2 px-3 text-right">
                      <div class="font-bold" :class="(r.venta_repeticion || 0) > 0 ? 'text-[#0071E3]' : 'text-[#86868B]'">
                        Bs {{ formatNum(r.venta_repeticion, 1) }}
                      </div>
                      <div class="text-[9px] text-[#86868B] font-sans">
                        <span v-if="(r.clientes_repeticion || 0) > 0" class="text-[#0071E3] font-semibold">{{ r.clientes_repeticion }} cli ({{ formatPct(r.pct_repeticion) }})</span>
                        <span v-else>0 cli (0%)</span>
                      </div>
                    </td>
                    <td
                      v-if="esCobertura"
                      class="py-2 px-3 text-right font-bold text-[12px]"
                      :class="colorAvanceKpi(r)"
                    >
                      {{ formatPct(r.pct) }}
                    </td>
                  </template>
                </tr>

                <!-- FILA EXPANDIBLE: Desglose directo de la Ruta (Venta por Día vs Por Clientes) -->
                <tr v-if="isItemExpandido(r)" class="bg-black/[0.02]">
                  <td
                    :colspan="modoActivo === 'cob_core' ? 8 : (esCobertura ? 8 : 6)"
                    class="border-y border-black/[0.08] shadow-[inset_0_2px_4px_rgba(0,0,0,0.02)] font-sans"
                    :class="modoActivo === 'cob_core' ? 'py-2 pl-3 pr-0' : 'p-3.5'"
                  >
                    <div
                      class="bg-white/95 backdrop-blur-xl shadow-md"
                      :class="modoActivo === 'cob_core' ? 'rounded-l-[10px] border-y border-l-2 border-l-[#0071E3]/35 border-black/[0.08] overflow-hidden' : 'rounded-[12px] border border-black/[0.08] p-3 space-y-2.5'"
                    >
                      <!-- Cabecera del Desglose de Ruta con Switch Principal (solo Volumen y Cobertura 100%; Cobertura Core abre directo por Día de Visita) -->
                      <div v-if="modoActivo !== 'cob_core'" class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-black/[0.06]">
                        <!-- Switch Principal para Volumen: Por Día de Visita vs Por Fecha vs Por Producto -->
                        <div v-if="!esCobertura" class="inline-flex apple-control-pill p-0.5 rounded-[8px] text-[10px]">
                          <button
                            type="button"
                            @click="modoDetalleRuta = 'clientes'"
                            class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold flex items-center gap-1.5"
                            :class="modoDetalleRuta === 'clientes' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                            title="Ver clientes agrupados por día de visita"
                          >
                            <span>Por Día de Visita</span>
                          </button>
                          <button
                            type="button"
                            @click="modoDetalleRuta = 'dias'"
                            class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold flex items-center gap-1.5"
                            :class="modoDetalleRuta === 'dias' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                            title="Ver ventas agrupadas por fecha"
                          >
                            <span>Por Fecha</span>
                          </button>
                          <button
                            type="button"
                            @click="modoDetalleRuta = 'productos'"
                            class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold flex items-center gap-1.5"
                            :class="modoDetalleRuta === 'productos' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                            title="Ver ventas agrupadas por producto"
                          >
                            <span>Por Producto</span>
                          </button>
                        </div>

                        <div v-if="!esCobertura && modoDetalleRuta === 'productos'" class="flex flex-wrap items-center gap-2">
                          <input
                            v-model="busquedaProductoVolumen"
                            type="text"
                            placeholder="Buscar producto o código..."
                            class="text-[10px] bg-black/[0.03] border border-black/[0.06] rounded-[7px] px-2 py-1 w-48 focus:outline-none font-medium"
                          />
                        </div>

                        <div v-if="modoDetalleRuta === 'clientes'" class="flex flex-wrap items-center justify-between gap-2 w-full" :class="!esCobertura ? 'w-auto' : ''">
                          <!-- Controles secundarios de clientes (solo para Cobertura 100%) -->
                          <div v-if="esCobertura" class="inline-flex apple-control-pill p-0.5 rounded-[8px] text-[10px]">
                            <button
                              type="button"
                              @click="filtroClientesTab = 'todos'"
                              class="px-2 py-0.5 rounded-[6px] transition-all cursor-pointer font-bold"
                              :class="filtroClientesTab === 'todos' ? 'glass-active-pill text-[#0071E3]' : 'text-[#6E6E73]'"
                            >
                              Todos ({{ carteraClientes.length }})
                            </button>
                            <button
                              type="button"
                              @click="filtroClientesTab = 'compradores'"
                              class="px-2 py-0.5 rounded-[6px] transition-all cursor-pointer font-bold"
                              :class="filtroClientesTab === 'compradores' ? 'glass-active-pill text-[#0071E3]' : 'text-[#6E6E73]'"
                            >
                              Cubiertos ({{ clientesCubiertos.length }})
                            </button>
                            <button
                              v-if="clientesBajoUmbral.length > 0"
                              type="button"
                              @click="filtroClientesTab = 'bajo_umbral'"
                              class="px-2 py-0.5 rounded-[6px] transition-all cursor-pointer font-bold"
                              :class="filtroClientesTab === 'bajo_umbral' ? 'glass-active-pill text-amber-700' : 'text-[#6E6E73]'"
                              :title="`Clientes con compra que no alcanzaron el umbral mínimo del canal (${reglaCoberturaRuta?.operador || '>='} Bs ${reglaCoberturaRuta?.min || 0})`"
                            >
                              Bajo Umbral ({{ clientesBajoUmbral.length }})
                            </button>
                            <button
                              type="button"
                              @click="filtroClientesTab = 'sin_compra'"
                              class="px-2 py-0.5 rounded-[6px] transition-all cursor-pointer font-bold"
                              :class="filtroClientesTab === 'sin_compra' ? 'glass-active-pill text-red-700' : 'text-[#6E6E73]'"
                            >
                              Sin Compra ({{ clientesSinCompra.length }})
                            </button>
                          </div>

                          <div class="flex flex-wrap items-center gap-2">
                            <input
                              v-model="busquedaClienteTexto"
                              type="text"
                              placeholder="Buscar cliente..."
                              class="text-[10px] bg-black/[0.03] border border-black/[0.06] rounded-[7px] px-2 py-1 w-40 focus:outline-none font-medium"
                            />

                            <!-- Botón para descargar PDF cuando tengamos seleccionado 'sin_compra' o 'bajo_umbral' en Cobertura 100% -->
                            <button
                              v-if="esCobertura && modoActivo !== 'cob_core' && (filtroClientesTab === 'sin_compra' || filtroClientesTab === 'bajo_umbral')"
                              type="button"
                              @click.stop="descargarPdfSinCompraRuta(r)"
                              class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[7px] bg-red-50 hover:bg-red-100 text-red-700 border border-red-200/80 text-[10px] font-bold transition-all shadow-xs cursor-pointer active:scale-95"
                              :title="`Descargar lista de ${clientesSinCobertura.length} clientes no cubiertos (sin compra y bajo umbral) en PDF agrupados por día de visita`"
                            >
                              <svg class="w-3.5 h-3.5 text-red-600 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                              </svg>
                              <span>Descargar PDF ({{ clientesSinCobertura.length }})</span>
                            </button>
                          </div>
                        </div>
                      </div>

                      <!-- Estado de Carga (Skeleton de tabla de desglose) -->
                      <div v-if="cargandoClientes" class="border border-black/[0.06] rounded-[8px] overflow-hidden bg-white">
                        <div class="bg-[#F8F8FA] border-b border-black/[0.06] px-3 py-2 flex items-center gap-3">
                          <div class="h-2.5 w-6 rounded bg-black/[0.08] animate-pulse"></div>
                          <div class="h-2.5 w-14 rounded bg-black/[0.08] animate-pulse"></div>
                          <div class="h-2.5 w-36 rounded bg-black/[0.08] animate-pulse"></div>
                          <div class="h-2.5 w-10 rounded bg-black/[0.08] animate-pulse ml-auto"></div>
                          <div class="h-2.5 w-16 rounded bg-black/[0.08] animate-pulse"></div>
                          <div class="h-2.5 w-20 rounded bg-black/[0.08] animate-pulse"></div>
                          <div class="h-2.5 w-16 rounded bg-black/[0.08] animate-pulse"></div>
                        </div>
                        <div class="divide-y divide-black/[0.04]">
                          <div v-for="sk in 6" :key="sk" class="px-3 py-2 flex items-center gap-3">
                            <div class="h-3 w-6 rounded bg-black/[0.05] animate-pulse"></div>
                            <div class="h-3 w-12 rounded bg-black/[0.06] animate-pulse"></div>
                            <div class="h-3 rounded bg-black/[0.07] animate-pulse" :class="sk % 2 === 0 ? 'w-44' : 'w-36'"></div>
                            <div class="w-6 h-6 rounded-md bg-black/[0.05] animate-pulse ml-auto"></div>
                            <div class="h-3 w-14 rounded bg-black/[0.05] animate-pulse"></div>
                            <div class="h-3 w-20 rounded bg-black/[0.06] animate-pulse"></div>
                            <div class="h-3 w-14 rounded bg-black/[0.06] animate-pulse"></div>
                          </div>
                        </div>
                      </div>

                      <!-- Error al Cargar -->
                      <div v-else-if="errorCargaClientes" class="py-4 px-3 text-center text-[11px] text-red-600 bg-red-50/60 rounded-[8px] border border-red-200 font-medium">
                        <span>{{ errorCargaClientes }}</span>
                        <button
                          type="button"
                          @click="reintentarDetalleItem(r)"
                          class="underline ml-2 text-[#0071E3] font-bold cursor-pointer hover:text-blue-800"
                        >
                          Reintentar
                        </button>
                      </div>

                      <!-- TABLA A: VENTAS POR DÍA Y ACUMULADO PROGRESIVO -->
                      <div
                        v-else-if="modoDetalleRuta === 'dias' && diasRuta.length > 0"
                        class="overflow-y-auto custom-scroll border border-black/[0.06] rounded-[8px] max-h-[450px]"
                      >
                        <table class="w-full text-left border-collapse text-[10px]">
                          <thead class="bg-[#F8F8FA] text-[#6E6E73] font-bold uppercase sticky top-0 z-10 text-[9px] tracking-wider border-b border-black/[0.06]">
                            <tr>
                              <th class="py-1.5 px-2.5 w-12 text-center">#</th>
                              <th
                                class="py-1.5 px-2.5 w-28 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortDiasCol === 'fecha' ? 'text-[#0071E3]' : ''"
                                @click="ordenarDias('fecha')"
                                title="Ordenar por Fecha"
                              >
                                <div class="flex items-center gap-1">
                                  <span>Fecha</span>
                                  <span v-if="sortDiasCol === 'fecha'" class="text-[10px]">{{ sortDiasDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 w-28 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortDiasCol === 'dia_semana' ? 'text-[#0071E3]' : ''"
                                @click="ordenarDias('dia_semana')"
                                title="Ordenar por Día Semana"
                              >
                                <div class="flex items-center gap-1">
                                  <span>Día Semana</span>
                                  <span v-if="sortDiasCol === 'dia_semana'" class="text-[10px]">{{ sortDiasDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-center w-28 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortDiasCol === 'total_clientes' ? 'text-[#0071E3]' : ''"
                                @click="ordenarDias('total_clientes')"
                                title="Ordenar por Compradores"
                              >
                                <div class="flex items-center justify-center gap-1">
                                  <span>Compradores</span>
                                  <span v-if="sortDiasCol === 'total_clientes'" class="text-[10px]">{{ sortDiasDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-right w-32 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortDiasCol === 'venta_total' ? 'text-[#0071E3]' : ''"
                                @click="ordenarDias('venta_total')"
                                title="Ordenar por Venta Día"
                              >
                                <div class="flex items-center justify-end gap-1">
                                  <span>Venta Día (Bs)</span>
                                  <span v-if="sortDiasCol === 'venta_total'" class="text-[10px]">{{ sortDiasDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-right w-36 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortDiasCol === 'venta_acumulada' ? 'text-[#0071E3]' : ''"
                                @click="ordenarDias('venta_acumulada')"
                                title="Ordenar por Acumulado"
                              >
                                <div class="flex items-center justify-end gap-1">
                                  <span>Acumulado (Bs)</span>
                                  <span v-if="sortDiasCol === 'venta_acumulada'" class="text-[10px]">{{ sortDiasDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                            </tr>
                          </thead>
                          <tbody class="divide-y divide-black/[0.03] bg-white font-mono tabular-nums">
                            <template v-for="(dia, didx) in diasRutaOrdenados" :key="dia.fecha">
                              <tr
                                class="hover:bg-blue-50/30 transition-colors"
                                :class="{ 'focus-dimmed': diaSeleccionadoInline !== null && diaSeleccionadoInline !== dia.fecha }"
                              >
                                <td class="py-1.5 px-2.5 text-center text-[#86868B] whitespace-nowrap">
                                  <button
                                    type="button"
                                    @click="toggleDiaInline(dia.fecha)"
                                    class="inline-flex items-center justify-center w-4 h-4 mr-1 rounded hover:bg-black/10 transition-transform duration-200 cursor-pointer text-[#6E6E73] hover:text-[#0071E3]"
                                    :class="diaSeleccionadoInline === dia.fecha ? 'rotate-90 text-[#0071E3]' : ''"
                                    title="Desglosar clientes del día"
                                  >
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                  </button>
                                  <span>{{ didx + 1 }}</span>
                                </td>
                                <td class="py-1.5 px-2.5 font-bold text-[#1D1D1F]">{{ dia.fecha }}</td>
                                <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ dia.dia_semana }}</td>
                                <td class="py-1.5 px-2.5 text-center font-bold text-[#1D1D1F]">{{ dia.total_clientes }} cli</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(dia.venta_total, 2) }}</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">Bs {{ formatNum(dia.venta_acumulada, 2) }}</td>
                              </tr>
                              <!-- Detalle Nivel 2 dentro de Fecha: Switch Por Cliente / Por Producto + Nivel 3 -->
                              <tr v-if="diaSeleccionadoInline === dia.fecha" class="bg-blue-50/20">
                                <td colspan="6" class="p-2.5 border-y border-black/[0.05]">
                                  <div class="apple-glass-card rounded-[10px] p-2.5 space-y-2 bg-white/95 border border-black/[0.06] shadow-sm">
                                    <!-- Barra Nivel 2: Switch Por Cliente / Por Producto + Buscador -->
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                      <div class="inline-flex apple-control-pill p-0.5 rounded-[8px] text-[10px] font-sans">
                                        <button
                                          type="button"
                                          @click="modoSubDiaVolumen = 'clientes'; subDiaExpandidoKey = null"
                                          class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold"
                                          :class="modoSubDiaVolumen === 'clientes' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                                        >
                                          Por Cliente
                                        </button>
                                        <button
                                          type="button"
                                          @click="modoSubDiaVolumen = 'productos'; subDiaExpandidoKey = null"
                                          class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold"
                                          :class="modoSubDiaVolumen === 'productos' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                                        >
                                          Por Producto
                                        </button>
                                      </div>

                                      <div class="relative">
                                        <input
                                          v-model="busquedaSubDiaVolumen"
                                          type="text"
                                          :placeholder="modoSubDiaVolumen === 'clientes' ? 'Buscar cliente...' : 'Buscar producto o código...'"
                                          class="apple-control-pill rounded-[8px] pl-6 pr-2.5 py-1 text-[10px] w-48 text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3] font-sans"
                                        />
                                        <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                      </div>
                                    </div>

                                    <!-- Nivel 2A: Por Cliente dentro de la Fecha -> Nivel 3: Productos -->
                                    <div v-if="modoSubDiaVolumen === 'clientes'" class="overflow-x-auto custom-scroll border border-black/[0.06] rounded-[8px] max-h-[300px]">
                                      <table class="w-full text-left border-collapse text-[10px] font-mono">
                                        <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[8.5px] tracking-wider sticky top-0 z-10 border-b border-black/[0.06]">
                                          <tr>
                                            <th class="py-1.5 px-2.5 w-10 text-center">#</th>
                                            <th class="py-1.5 px-2.5 w-20">ID</th>
                                            <th class="py-1.5 px-2.5 font-sans">Cliente</th>
                                            <th class="py-1.5 px-2 text-center w-12">Foto</th>
                                            <th class="py-1.5 px-2.5 font-sans w-24">Día</th>
                                            <th class="py-1.5 px-2.5 w-24">Factura(s)</th>
                                            <th class="py-1.5 px-2.5 text-right w-20">Cant (u)</th>
                                            <th class="py-1.5 px-2.5 text-right w-28">Monto Bs</th>
                                          </tr>
                                        </thead>
                                        <tbody class="divide-y divide-black/[0.03] bg-white">
                                          <template v-for="(cDia, cDiaIdx) in clientesPorFechaVolumen(dia.fecha)" :key="cDia.cliente_id">
                                            <tr
                                              @click="toggleSubDiaExpandido(`c:${cDia.cliente_id}`)"
                                              class="hover:bg-blue-50/30 transition-colors cursor-pointer"
                                              :class="[
                                                subDiaExpandidoKey === `c:${cDia.cliente_id}` ? 'bg-blue-50/25' : '',
                                                subDiaExpandidoKey !== null && subDiaExpandidoKey !== `c:${cDia.cliente_id}` ? 'focus-dimmed' : ''
                                              ]"
                                            >
                                              <td class="py-1.5 px-2.5 text-center text-[#86868B] whitespace-nowrap">
                                                <span
                                                  class="w-3.5 h-3.5 inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 mr-0.5"
                                                  :class="subDiaExpandidoKey === `c:${cDia.cliente_id}` ? 'rotate-90 text-[#0071E3]' : ''"
                                                >
                                                  <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                  </svg>
                                                </span>
                                                <span>{{ cDiaIdx + 1 }}</span>
                                              </td>
                                              <td class="py-1.5 px-2.5 font-bold text-[#6E6E73]">{{ cDia.cliente_id }}</td>
                                              <td class="py-1.5 px-2.5 font-sans font-medium text-[#1D1D1F]">{{ cDia.cliente }}</td>
                                              <td class="py-1 px-2 text-center whitespace-nowrap" @click.stop>
                                                <button
                                                  v-if="cDia.foto_pdv"
                                                  type="button"
                                                  @click.stop="abrirModalFotos(cDia)"
                                                  class="rounded-md overflow-hidden border border-black/10 hover:border-[#0071E3] inline-flex items-center justify-center p-0.5 cursor-pointer bg-slate-100"
                                                  title="Ver fotografía del PDV"
                                                >
                                                  <img :src="cDia.foto_pdv" :alt="'PDV ' + cDia.cliente" class="w-6 h-6 object-cover rounded" loading="lazy" />
                                                </button>
                                                <button
                                                  v-else
                                                  type="button"
                                                  @click.stop="abrirModalFotos(cDia)"
                                                  class="w-6 h-6 rounded-md bg-black/[0.03] border border-black/[0.06] inline-flex items-center justify-center text-[#86868B] hover:text-[#0071E3] cursor-pointer"
                                                  title="Consultar historial de visitas"
                                                >
                                                  <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                                  </svg>
                                                </button>
                                              </td>
                                              <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ cDia.dia_visita || 'Sin Día' }}</td>
                                              <td class="py-1.5 px-2.5 text-[#6E6E73]">{{ cDia.facturas || 'S/F' }}</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F]">{{ cDia.cantidad }} u</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(cDia.monto_bs, 2) }}</td>
                                            </tr>
                                            <!-- Nivel 3: Productos comprados por este Cliente en esta Fecha -->
                                            <tr v-if="subDiaExpandidoKey === `c:${cDia.cliente_id}`" class="bg-[#F8F8FA]/70">
                                              <td colspan="8" class="p-2 border-y border-black/[0.05]">
                                                <div class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden">
                                                  <table class="w-full text-left text-[9.5px] font-mono">
                                                    <thead class="bg-[#FAFAFA] text-[#86868B] uppercase text-[8.5px] border-b border-black/[0.04]">
                                                      <tr>
                                                        <th class="py-1.5 px-2.5 font-sans">Producto</th>
                                                        <th class="py-1.5 px-2.5">Factura</th>
                                                        <th class="py-1.5 px-2.5 text-right">Cant</th>
                                                        <th class="py-1.5 px-2.5 text-right">P. Unit</th>
                                                        <th class="py-1.5 px-2.5 text-right">Total Bs</th>
                                                      </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-black/[0.02]">
                                                      <tr v-for="(pIt, pItIdx) in cDia.productos" :key="pItIdx" class="hover:bg-blue-50/20">
                                                        <td class="py-1.5 px-2.5 font-sans">
                                                          <span class="font-mono font-bold text-[#6E6E73] text-[9px] mr-1">[{{ pIt.codigo }}]</span>
                                                          <span class="font-medium text-[#1D1D1F]">{{ pIt.producto }}</span>
                                                        </td>
                                                        <td class="py-1.5 px-2.5 text-[#6E6E73]">{{ pIt.nro_factura }}</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ pIt.cantidad }} u</td>
                                                        <td class="py-1.5 px-2.5 text-right text-[#6E6E73]">{{ pIt.precio_unitario > 0 ? `Bs ${formatNum(pIt.precio_unitario, 2)}` : '-' }}</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(pIt.monto_bs, 2) }}</td>
                                                      </tr>
                                                    </tbody>
                                                  </table>
                                                </div>
                                              </td>
                                            </tr>
                                          </template>
                                        </tbody>
                                      </table>
                                    </div>

                                    <!-- Nivel 2B: Por Producto dentro de la Fecha -> Nivel 3: Clientes -->
                                    <div v-else class="overflow-x-auto custom-scroll border border-black/[0.06] rounded-[8px] max-h-[300px]">
                                      <table class="w-full text-left border-collapse text-[10px] font-mono">
                                        <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[8.5px] tracking-wider sticky top-0 z-10 border-b border-black/[0.06]">
                                          <tr>
                                            <th class="py-1.5 px-2.5 w-10 text-center">#</th>
                                            <th class="py-1.5 px-2.5 font-sans">Producto</th>
                                            <th class="py-1.5 px-2.5 text-center w-20">Clientes</th>
                                            <th class="py-1.5 px-2.5 text-right w-20">Cant (u)</th>
                                            <th class="py-1.5 px-2.5 text-right w-24">P. Unit</th>
                                            <th class="py-1.5 px-2.5 text-right w-28">Monto Bs</th>
                                          </tr>
                                        </thead>
                                        <tbody class="divide-y divide-black/[0.03] bg-white">
                                          <template v-for="(pDia, pDiaIdx) in productosPorFechaVolumen(dia.fecha)" :key="pDia.producto_key">
                                            <tr
                                              @click="toggleSubDiaExpandido(`p:${pDia.producto_key}`)"
                                              class="hover:bg-blue-50/30 transition-colors cursor-pointer"
                                              :class="[
                                                subDiaExpandidoKey === `p:${pDia.producto_key}` ? 'bg-blue-50/25' : '',
                                                subDiaExpandidoKey !== null && subDiaExpandidoKey !== `p:${pDia.producto_key}` ? 'focus-dimmed' : ''
                                              ]"
                                            >
                                              <td class="py-1.5 px-2.5 text-center text-[#86868B] whitespace-nowrap">
                                                <span
                                                  class="w-3.5 h-3.5 inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 mr-0.5"
                                                  :class="subDiaExpandidoKey === `p:${pDia.producto_key}` ? 'rotate-90 text-[#0071E3]' : ''"
                                                >
                                                  <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                  </svg>
                                                </span>
                                                <span>{{ pDiaIdx + 1 }}</span>
                                              </td>
                                              <td class="py-1.5 px-2.5 font-sans">
                                                <span class="font-mono font-bold text-[#6E6E73] text-[9px] mr-1">[{{ pDia.codigo }}]</span>
                                                <span class="font-medium text-[#1D1D1F]">{{ pDia.producto }}</span>
                                              </td>
                                              <td class="py-1.5 px-2.5 text-center font-bold text-[#1D1D1F]">{{ pDia.total_clientes }} cli</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ pDia.cantidad }} u</td>
                                              <td class="py-1.5 px-2.5 text-right text-[#6E6E73]">{{ pDia.precio_unitario > 0 ? `Bs ${formatNum(pDia.precio_unitario, 2)}` : '-' }}</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(pDia.monto_bs, 2) }}</td>
                                            </tr>
                                            <!-- Nivel 3: Clientes que compraron este Producto en esta Fecha -->
                                            <tr v-if="subDiaExpandidoKey === `p:${pDia.producto_key}`" class="bg-[#F8F8FA]/70">
                                              <td colspan="6" class="p-2 border-y border-black/[0.05]">
                                                <div class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden">
                                                  <table class="w-full text-left text-[9.5px] font-mono">
                                                    <thead class="bg-[#FAFAFA] text-[#86868B] uppercase text-[8.5px] border-b border-black/[0.04]">
                                                      <tr>
                                                        <th class="py-1.5 px-2.5 w-20">ID</th>
                                                        <th class="py-1.5 px-2.5 font-sans">Cliente</th>
                                                        <th class="py-1.5 px-2.5 font-sans w-24">Día</th>
                                                        <th class="py-1.5 px-2.5">Factura</th>
                                                        <th class="py-1.5 px-2.5 text-right">Cant</th>
                                                        <th class="py-1.5 px-2.5 text-right">Total Bs</th>
                                                      </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-black/[0.02]">
                                                      <tr v-for="(cIt, cItIdx) in pDia.clientes" :key="cItIdx" class="hover:bg-blue-50/20">
                                                        <td class="py-1.5 px-2.5 font-bold text-[#6E6E73]">{{ cIt.cliente_id }}</td>
                                                        <td class="py-1.5 px-2.5 font-sans font-medium text-[#1D1D1F]">{{ cIt.cliente }}</td>
                                                        <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ cIt.dia_visita || 'Sin Día' }}</td>
                                                        <td class="py-1.5 px-2.5 text-[#6E6E73]">{{ cIt.nro_factura }}</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ cIt.cantidad }} u</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(cIt.monto_bs, 2) }}</td>
                                                      </tr>
                                                    </tbody>
                                                  </table>
                                                </div>
                                              </td>
                                            </tr>
                                          </template>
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

                      <!-- Estado vacío para días -->
                      <div
                        v-else-if="modoDetalleRuta === 'dias' && diasRuta.length === 0"
                        class="py-8 text-center text-[11px] text-[#86868B] bg-white rounded-[8px] border border-black/[0.06] font-medium"
                      >
                        No se registraron ventas en los días del periodo para la ruta {{ r.ruta }}.
                      </div>

                      <!-- COBERTURA CORE: ACORDEÓN ANIDADO DE 5 NIVELES (Ruta -> Día de Visita -> Cliente -> Producto -> Histórico Producto) -->
                      <div
                        v-else-if="modoActivo === 'cob_core' && gruposDiaCobCore.length > 0"
                        class="bg-white"
                      >
                        <table class="w-full table-fixed text-left border-collapse text-[10px]">
                          <colgroup>
                            <col class="w-[44px]" />
                            <col />
                            <col class="w-[100px]" />
                            <col class="w-[96px]" />
                            <col class="w-[132px]" />
                            <col class="w-[112px]" />
                            <col class="w-[116px]" />
                            <col class="w-[76px]" />
                          </colgroup>
                          <thead class="bg-[#F8F8FA] text-[#48484A] font-bold uppercase text-[9.5px] tracking-tight border-b border-black/[0.06]">
                            <tr>
                              <th class="py-2 px-3 text-center">#</th>
                              <th class="py-2 px-3 font-sans text-[#1D1D1F] whitespace-nowrap">Día de Visita</th>
                              <th class="py-2 px-3 text-right font-mono text-[#1D1D1F] whitespace-nowrap">Cartera Oficial</th>
                              <th class="py-2 px-3 text-right font-mono text-[#1D1D1F] whitespace-nowrap" title="Clientes cubiertos con monto mínimo del canal">Cobertura</th>
                              <th class="py-2 px-3 text-right font-mono text-[#1D1D1F] whitespace-nowrap" title="Compra Sugerida Mes">Compra Sugerida Mes</th>
                              <th class="py-2 px-3 text-right font-mono text-[#1D1D1F] whitespace-nowrap" title="Objetivo al Día">Objetivo al Día</th>
                              <th class="py-2 px-3 text-right font-mono text-[#1D1D1F] whitespace-nowrap" title="Venta total real facturada del mes para los clientes del día">Venta Acumulada</th>
                              <th class="py-2 px-3 text-right font-mono text-[#1D1D1F] whitespace-nowrap" title="Venta Acumulada / Objetivo al Día">% Avance</th>
                            </tr>
                          </thead>
                          <tbody class="divide-y divide-black/[0.04] bg-white font-mono tabular-nums">
                            <template v-for="(g, gidx) in gruposDiaCobCore" :key="g.dia">
                              <!-- NIVEL 2: Fila de Día de Visita -->
                              <tr
                                @click="toggleDiaCobCore(g.dia)"
                                class="hover:bg-black/[0.025] transition-colors cursor-pointer"
                                :class="[
                                  esDiaCobCoreExpandido(g.dia) ? 'bg-[#F8F8FA]' : '',
                                  hayDiaCobCoreExpandido && !esDiaCobCoreExpandido(g.dia) ? 'focus-dimmed' : ''
                                ]"
                              >
                                <td class="py-2 px-3 text-center text-[#86868B] whitespace-nowrap">
                                  <span
                                    class="inline-flex items-center justify-center w-4 h-4 mr-0.5 rounded text-[#6E6E73] transition-transform duration-200"
                                    :class="esDiaCobCoreExpandido(g.dia) ? 'rotate-90 text-[#1D1D1F]' : ''"
                                  >
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                  </span>
                                  <span>{{ gidx + 1 }}</span>
                                </td>
                                <td class="py-2 px-3 font-sans font-bold text-[11px] text-[#1D1D1F] truncate">
                                  {{ g.dia }}
                                </td>
                                <td class="py-2 px-3 text-right font-medium text-[#48484A] whitespace-nowrap">
                                  {{ g.total_clientes }} Cli
                                </td>
                                <td
                                  class="py-2 px-3 text-right whitespace-nowrap"
                                  :title="`Cobertura con monto mínimo en ${g.dia}: ${g.cobertura_minima} de ${g.total_clientes} clientes (${formatPct(g.pct_cobertura_minima)})`"
                                >
                                  <div class="font-bold text-[#1D1D1F]">{{ g.cobertura_minima }} Cli</div>
                                  <div class="text-[8.5px] font-semibold" :class="colorPct(g.pct_cobertura_minima)">{{ formatPct(g.pct_cobertura_minima) }}</div>
                                </td>
                                <td
                                  class="py-2 px-3 text-right whitespace-nowrap"
                                  :title="`Total Compra Sugerida del día: Bs ${formatNum(g.total_sugerido, 2)}`"
                                >
                                  <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(g.total_sugerido, 2) }}</div>
                                </td>
                                <td
                                  class="py-2 px-3 text-right whitespace-nowrap"
                                  :title="`Objetivo por jornada: Bs ${formatNum(g.objetivo_por_jornada, 2)} (${g.jornadas_corte}/${g.jornadas_mes} jornadas) | Mensual: Bs ${formatNum(g.total_objetivo, 2)}`"
                                >
                                  <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(g.total_objetivo_al_corte, 2) }}</div>
                                  <div class="text-[8.5px] text-[#86868B] font-normal">
                                    <span v-if="g.jornadas_mes > 0">{{ g.jornadas_corte }}/{{ g.jornadas_mes }} · </span>Mes Bs {{ formatNum(g.total_objetivo, 2) }}
                                  </div>
                                </td>
                                <td
                                  class="py-2 px-3 text-right font-semibold whitespace-nowrap"
                                  :class="g.total_venta_acumulada > 0 ? 'text-[#0071E3]' : 'text-[#86868B] font-normal'"
                                  title="Venta total real facturada del mes para los clientes de este día"
                                >
                                  {{ g.total_venta_acumulada > 0 ? `Bs ${formatNum(g.total_venta_acumulada, 2)}` : '-' }}
                                </td>
                                <td
                                  class="py-2 px-3 text-right font-bold text-[11px] whitespace-nowrap"
                                  :class="g.total_objetivo_al_corte > 0 ? colorPct(g.pct_avance) : 'text-[#86868B] font-normal'"
                                  :title="g.total_objetivo_al_corte > 0 ? `Venta Acumulada (Bs ${formatNum(g.total_venta_acumulada, 2)}) / Objetivo al Día (Bs ${formatNum(g.total_objetivo_al_corte, 2)})` : ''"
                                >
                                  {{ g.total_objetivo_al_corte > 0 ? `${formatNum(g.pct_avance, 2)}%` : '-' }}
                                </td>
                              </tr>

                              <!-- NIVEL 3: Acordeón de Clientes del Día -->
                              <tr v-if="esDiaCobCoreExpandido(g.dia)" class="bg-[#F8F8FA]/80">
                                <td colspan="8" class="py-2 pl-3 pr-0 border-y border-black/[0.06]">
                                  <div class="bg-white rounded-l-[10px] border-y border-l-2 border-l-[#0071E3]/25 border-black/[0.07] overflow-hidden shadow-2xs">
                                    <div>
                                      <table class="w-full table-fixed text-left border-collapse text-[10px]">
                                        <colgroup>
                                          <col class="w-[38px]" />
                                          <col class="w-[56px]" />
                                          <col />
                                          <col class="w-[112px]" />
                                          <col class="w-[42px]" />
                                          <col class="w-[88px]" />
                                          <col class="w-[132px]" />
                                          <col class="w-[112px]" />
                                          <col class="w-[116px]" />
                                          <col class="w-[76px]" />
                                        </colgroup>
                                        <thead class="bg-[#F8F8FA] text-[#48484A] font-bold uppercase text-[9.5px] tracking-tight border-b border-black/[0.06]">
                                          <tr>
                                            <th
                                              class="py-2 px-2 text-center cursor-pointer hover:bg-black/[0.04] transition-colors whitespace-nowrap"
                                              :class="sortClientesCol === 'orden_visita' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                              @click="ordenarClientes('orden_visita')"
                                              title="Ordenar por orden cronológico de visita"
                                            >
                                              <div class="flex items-center justify-center gap-0.5">
                                                <span>#</span>
                                                <span v-if="sortClientesCol === 'orden_visita'" class="text-[8px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                              </div>
                                            </th>
                                            <th
                                              class="py-2 px-2 cursor-pointer hover:bg-black/[0.04] transition-colors whitespace-nowrap"
                                              :class="sortClientesCol === 'cliente_id' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                              @click="ordenarClientes('cliente_id')"
                                              title="Ordenar por ID"
                                            >
                                              <div class="flex items-center gap-1">
                                                <span>ID</span>
                                                <span v-if="sortClientesCol === 'cliente_id'" class="text-[9px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                              </div>
                                            </th>
                                            <th class="py-1.5 px-2.5 font-sans whitespace-normal">
                                              <div class="flex flex-wrap items-center gap-x-2 gap-y-1 min-w-0">
                                                <button
                                                  type="button"
                                                  @click="ordenarClientes('cliente')"
                                                  class="inline-flex items-center gap-1 cursor-pointer hover:text-[#1D1D1F] transition-colors uppercase shrink-0"
                                                  :class="sortClientesCol === 'cliente' ? 'text-[#1D1D1F]' : ''"
                                                >
                                                  <span class="font-bold">Cliente</span>
                                                  <span v-if="sortClientesCol === 'cliente'" class="text-[9px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                                </button>
                                                <div class="relative normal-case font-normal min-w-0 flex-1 max-w-[180px]" @click.stop>
                                                  <input
                                                    v-model="busquedaClienteTexto"
                                                    type="text"
                                                    placeholder="Buscar cliente..."
                                                    class="apple-control-pill rounded-[7px] pl-6 pr-2 py-0.5 text-[10px] w-full text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-black/20 font-sans"
                                                  />
                                                  <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                  </svg>
                                                </div>
                                              </div>
                                            </th>
                                            <th
                                              class="py-1.5 px-1.5 text-center font-mono whitespace-nowrap"
                                              title="Estado de visitas del mes: P=Preventa · D=Sin Dinero · C=Cerrada · A=Ausente · S=Con Stock · ×=No visitado · Vacío=Pendiente"
                                            >
                                              <div
                                                v-if="casillasVisitasMesCobCore(g.dia).length > 0"
                                                class="inline-flex items-center justify-center gap-0.5"
                                              >
                                                <span
                                                  v-for="cas in casillasVisitasMesCobCore(g.dia)"
                                                  :key="cas.fecha"
                                                  class="inline-flex items-center justify-center w-5 text-[9px] font-bold"
                                                  :class="cas.yaPaso ? 'text-[#0071E3]' : 'text-[#86868B]'"
                                                  :title="`${g.dia} ${cas.fechaFmt}`"
                                                >
                                                  {{ cas.diaNum }}
                                                </span>
                                              </div>
                                              <span v-else class="font-sans">Visitas</span>
                                            </th>
                                            <th class="py-2 px-1.5 text-center font-mono whitespace-nowrap">Foto</th>
                                            <th
                                              class="py-2 px-2 text-center font-mono cursor-pointer hover:bg-black/[0.04] transition-colors whitespace-nowrap"
                                              :class="sortClientesCol === 'cumple_cobertura_minima' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                              @click="ordenarClientes('cumple_cobertura_minima')"
                                              title="Cobertura con monto mínimo del canal (igual que Cobertura 100%)"
                                            >
                                              <div class="flex items-center justify-center gap-1">
                                                <span>Cobertura</span>
                                                <span v-if="sortClientesCol === 'cumple_cobertura_minima'" class="text-[9px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                              </div>
                                            </th>
                                            <th
                                              class="py-2 px-3 text-right font-mono cursor-pointer hover:bg-black/[0.04] transition-colors whitespace-nowrap"
                                              :class="sortClientesCol === 'total_sugerido' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                              @click="ordenarClientes('total_sugerido')"
                                              title="Ordenar por Compra Sugerida Mes (Bs)"
                                            >
                                              <div class="flex items-center justify-end gap-1">
                                                <span>Compra Sugerida Mes</span>
                                                <span v-if="sortClientesCol === 'total_sugerido'" class="text-[9px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                              </div>
                                            </th>
                                            <th
                                              class="py-2 px-3 text-right font-mono cursor-pointer hover:bg-black/[0.04] transition-colors whitespace-nowrap"
                                              :class="sortClientesCol === 'cuota_objetivo' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                              @click="ordenarClientes('cuota_objetivo')"
                                              title="Ordenar por Objetivo al Día del Cliente (Bs)"
                                            >
                                              <div class="flex items-center justify-end gap-1">
                                                <span>Objetivo al Día</span>
                                                <span v-if="sortClientesCol === 'cuota_objetivo'" class="text-[9px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                              </div>
                                            </th>
                                            <th
                                              class="py-2 px-3 text-right font-mono cursor-pointer hover:bg-black/[0.04] transition-colors whitespace-nowrap"
                                              :class="sortClientesCol === 'venta_acumulada' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                              @click="ordenarClientes('venta_acumulada')"
                                              title="Ordenar por Venta Acumulada real facturada en el mes (Bs)"
                                            >
                                              <div class="flex items-center justify-end gap-1">
                                                <span>Venta Acumulada</span>
                                                <span v-if="sortClientesCol === 'venta_acumulada'" class="text-[9px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                              </div>
                                            </th>
                                            <th
                                              class="py-2 px-3 text-right font-mono cursor-pointer hover:bg-black/[0.04] transition-colors whitespace-nowrap"
                                              :class="sortClientesCol === 'pct_avance_sugerido' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                              @click="ordenarClientes('pct_avance_sugerido')"
                                              title="Ordenar por % Avance (Venta Acumulada / Objetivo al Día)"
                                            >
                                              <div class="flex items-center justify-end gap-1">
                                                <span>% Avance</span>
                                                <span v-if="sortClientesCol === 'pct_avance_sugerido'" class="text-[9px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                              </div>
                                            </th>
                                          </tr>
                                        </thead>
                                        <tbody class="divide-y divide-black/[0.03] bg-white font-mono tabular-nums">
                                          <template v-for="(cli, cidx) in clientesDelDiaFiltrados(g)" :key="cli.cliente_id">
                                            <tr
                                              :data-nexo-cliente-id="cli.cliente_id"
                                              @click="toggleClienteAccordion(cli, r.ruta || cli.ruta || '')"
                                              class="hover:bg-black/[0.025] transition-colors cursor-pointer"
                                              :class="[
                                                clienteExpandidoId === cli.cliente_id ? 'bg-black/[0.03]' : '',
                                                clienteExpandidoId !== null && clienteExpandidoId !== cli.cliente_id ? 'focus-dimmed' : ''
                                              ]"
                                            >
                                              <td class="py-1.5 px-2 text-center text-[#86868B] whitespace-nowrap align-middle">
                                                <span
                                                  class="inline-flex items-center justify-center w-4 h-4 mr-0.5 rounded text-[#6E6E73] transition-transform duration-200"
                                                  :class="clienteExpandidoId === cli.cliente_id ? 'rotate-90 text-[#1D1D1F]' : ''"
                                                >
                                                  <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                  </svg>
                                                </span>
                                                <span
                                                  class="font-bold text-[#1D1D1F]"
                                                  :title="cli.orden_visita ? `Orden cronológico #${cli.orden_visita}` : 'Sin orden cronológico registrado'"
                                                >
                                                  {{ cidx + 1 }}
                                                </span>
                                              </td>
                                              <td class="py-1.5 px-2 font-bold text-[#6E6E73] whitespace-nowrap align-middle">{{ cli.cliente_id }}</td>
                                              <td class="py-1.5 px-2.5 font-sans font-medium text-[#1D1D1F] whitespace-normal break-words leading-snug align-middle" :title="cli.cliente">{{ cli.cliente }}</td>
                                              <td class="py-1.5 px-1.5 text-center whitespace-nowrap align-middle" @click.stop>
                                                <div
                                                  v-if="casillasVisitasMesCobCore(g.dia).length > 0"
                                                  class="inline-flex items-center justify-center gap-0.5"
                                                >
                                                  <span
                                                    v-for="cas in casillasVisitasMesCobCore(g.dia)"
                                                    :key="cas.fecha"
                                                    class="inline-flex items-center justify-center w-5 h-5 rounded-[4px] border text-[9px] font-mono font-extrabold leading-none transition-colors select-none"
                                                    :class="estadoCasillaVisitaCobCore(cli, cas).clases"
                                                    :title="estadoCasillaVisitaCobCore(cli, cas).tooltip"
                                                  >
                                                    {{ estadoCasillaVisitaCobCore(cli, cas).letra }}
                                                  </span>
                                                </div>
                                                <span v-else class="text-[#AEAEB2]">-</span>
                                              </td>
                                              <td class="py-1 px-1.5 text-center whitespace-nowrap align-middle" @click.stop>
                                                <button
                                                  v-if="cli.foto_pdv"
                                                  type="button"
                                                  @click.stop="abrirModalFotos(cli)"
                                                  class="relative group rounded-md overflow-hidden border border-black/10 shadow-2xs hover:border-black/40 hover:scale-105 transition-all cursor-pointer bg-slate-100 inline-flex items-center justify-center p-0.5"
                                                  :title="`Ver fotografía del PDV (${cli.total_fotos || 1} evidencias registradas)`"
                                                >
                                                  <img
                                                    :src="cli.foto_pdv"
                                                    :alt="'PDV ' + cli.cliente"
                                                    class="w-7 h-7 object-cover rounded"
                                                    loading="lazy"
                                                  />
                                                  <span
                                                    v-if="(cli.total_fotos || 0) > 1"
                                                    class="absolute -top-1 -right-1 bg-[#1D1D1F] text-white text-[7px] font-bold rounded-full w-3.5 h-3.5 flex items-center justify-center border border-white"
                                                  >
                                                    {{ cli.total_fotos }}
                                                  </span>
                                                </button>
                                                <button
                                                  v-else
                                                  type="button"
                                                  @click.stop="abrirModalFotos(cli)"
                                                  class="w-7 h-7 rounded-md bg-black/[0.03] border border-black/[0.06] inline-flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] hover:bg-black/[0.06] transition-colors cursor-pointer"
                                                  title="Sin fotografía registrada"
                                                >
                                                  <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                                  </svg>
                                                </button>
                                              </td>
                                              <td
                                                class="py-1.5 px-2 text-center font-sans whitespace-nowrap align-middle"
                                                :title="cli.cumple_cobertura_minima
                                                  ? `Cubierto (${cli.umbral_operador || '>='} Bs ${cli.umbral_minimo || 0})`
                                                  : ((cli.venta_acumulada || 0) > 0 ? `Bajo umbral mínimo (${cli.umbral_operador || '>='} Bs ${cli.umbral_minimo || 0})` : 'Sin compra')"
                                              >
                                                <span
                                                  v-if="cli.cumple_cobertura_minima"
                                                  class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                                >
                                                  Cubierto
                                                </span>
                                                <span
                                                  v-else-if="(cli.venta_acumulada || 0) > 0"
                                                  class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                                >
                                                  Bajo Umbral
                                                </span>
                                                <span v-else class="text-[#C7C7CC] font-mono">-</span>
                                              </td>
                                              <td
                                                class="py-1.5 px-3 text-right whitespace-nowrap"
                                                :title="(cli.total_sugerido || 0) > 0 ? `Total Compra Sugerida del cliente: Bs ${formatNum(cli.total_sugerido, 2)}` : ''"
                                              >
                                                <template v-if="(cli.total_sugerido || 0) > 0">
                                                  <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(cli.total_sugerido, 2) }}</div>
                                                </template>
                                                <span v-else class="text-[9px] text-[#86868B] font-sans font-medium italic">
                                                  Pendiente
                                                </span>
                                              </td>
                                              <td
                                                class="py-1.5 px-3 text-right whitespace-nowrap"
                                                :title="(cli.cuota_objetivo || 0) > 0 ? `Objetivo al Día: Bs ${formatNum(objetivoAlCorteCliente(cli), 2)} (${cli.jornadas_corte_dia ?? g.jornadas_corte}/${cli.jornadas_mes_dia ?? g.jornadas_mes} jornadas) | Mensual: Bs ${formatNum(cli.cuota_objetivo, 2)}` : ''"
                                              >
                                                <template v-if="(cli.cuota_objetivo || 0) > 0">
                                                  <div class="font-medium text-[#1D1D1F]">Bs {{ formatNum(objetivoAlCorteCliente(cli), 2) }}</div>
                                                  <div class="text-[8.5px] text-[#86868B] font-normal">Mes Bs {{ formatNum(cli.cuota_objetivo, 2) }}</div>
                                                </template>
                                                <span v-else class="text-[#86868B]">-</span>
                                              </td>
                                              <td
                                                class="py-1.5 px-3 text-right whitespace-nowrap"
                                                :class="(cli.venta_acumulada || 0) > 0 ? 'font-semibold text-[#0071E3]' : 'text-[#86868B]'"
                                                title="Venta total real facturada del cliente en el mes"
                                              >
                                                {{ (cli.venta_acumulada || 0) > 0 ? `Bs ${formatNum(cli.venta_acumulada, 2)}` : '-' }}
                                              </td>
                                              <td
                                                class="py-1.5 px-3 text-right font-bold whitespace-nowrap"
                                                :class="objetivoAlCorteCliente(cli) > 0 && (cli.venta_acumulada || 0) > 0 ? colorPct(pctAvanceClienteObjetivo(cli)) : 'text-[#86868B] font-normal'"
                                                :title="objetivoAlCorteCliente(cli) > 0 ? `Venta Acumulada (Bs ${formatNum(cli.venta_acumulada, 2)}) / Objetivo al Día (Bs ${formatNum(objetivoAlCorteCliente(cli), 2)})` : ''"
                                              >
                                                {{ objetivoAlCorteCliente(cli) > 0 && (cli.venta_acumulada || 0) > 0 ? `${formatNum(pctAvanceClienteObjetivo(cli), 1)}%` : '-' }}
                                              </td>
                                            </tr>

                                            <!-- NIVEL 4: Acordeón de Productos del Cliente -->
                                            <tr v-if="clienteExpandidoId === cli.cliente_id" class="bg-[#F5F5F7]/80">
                                              <td colspan="10" class="py-2 pl-3 pr-0 border-y border-black/[0.06]">
                                                <div class="bg-white rounded-l-[10px] border-y border-l-2 border-l-[#0071E3]/20 border-black/[0.07] overflow-hidden shadow-2xs">
                                                  <!-- Skeleton de productos -->
                                                  <div v-if="cargandoAccordionCliente && !detalleClienteFechasMap[cli.cliente_id]" class="overflow-hidden bg-white">
                                                    <div class="bg-[#F8F8FA] border-b border-black/[0.06] px-3 py-2 flex items-center justify-between gap-4">
                                                      <div class="flex items-center gap-2.5">
                                                        <div class="h-2.5 w-16 rounded bg-black/[0.08] animate-pulse"></div>
                                                        <div class="h-5 w-44 rounded-[7px] bg-black/[0.05] animate-pulse"></div>
                                                      </div>
                                                      <div class="flex items-center gap-6">
                                                        <div class="h-2.5 w-24 rounded bg-black/[0.08] animate-pulse"></div>
                                                        <div class="h-2.5 w-20 rounded bg-black/[0.08] animate-pulse"></div>
                                                      </div>
                                                    </div>
                                                    <div class="divide-y divide-black/[0.04]">
                                                      <div v-for="skp in 4" :key="skp" class="px-3 py-2.5 flex items-center justify-between gap-4">
                                                        <div class="flex items-center gap-2">
                                                          <div class="w-3.5 h-3.5 rounded bg-black/[0.06] animate-pulse"></div>
                                                          <div class="h-3 rounded bg-black/[0.07] animate-pulse" :class="skp % 2 === 0 ? 'w-56' : 'w-44'"></div>
                                                        </div>
                                                        <div class="flex items-center gap-6">
                                                          <div class="h-3 w-20 rounded bg-black/[0.06] animate-pulse"></div>
                                                          <div class="h-3 w-24 rounded bg-black/[0.06] animate-pulse"></div>
                                                        </div>
                                                      </div>
                                                    </div>
                                                  </div>

                                                  <template v-else-if="detalleClienteFechasMap[cli.cliente_id]">
                                                    <div
                                                      v-if="detalleClienteFechasMap[cli.cliente_id]?.resumen_cobertura?.estado_desarrollo === 'pendiente_desarrollo' || totalClienteSugeridoBs(cli.cliente_id) === 0"
                                                      class="px-3 pt-2 flex items-center gap-2"
                                                    >
                                                      <div class="px-2 py-0.5 rounded bg-black/[0.04] text-[#48484A] border border-black/[0.08] text-[10px] font-sans font-semibold">
                                                        Pendiente de desarrollo (Sin hábitos consolidados)
                                                      </div>
                                                    </div>

                                                    <div>
                                                      <table class="w-full table-fixed text-left border-collapse text-[10px] font-mono whitespace-nowrap">
                                                        <colgroup>
                                                          <col />
                                                          <col class="w-[124px]" />
                                                          <col class="w-[180px]" />
                                                          <col class="w-[116px]" />
                                                          <col class="w-[76px]" />
                                                        </colgroup>
                                                        <thead class="bg-[#F8F8FA] text-[#48484A] uppercase text-[9.5px] tracking-tight border-b border-black/[0.06]">
                                                          <tr>
                                                            <th class="py-1.5 px-3 text-left font-sans whitespace-normal">
                                                              <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 min-w-0">
                                                                <button
                                                                  type="button"
                                                                  @click="ordenarProductos('producto')"
                                                                  class="inline-flex items-center gap-1 cursor-pointer hover:text-[#1D1D1F] transition-colors uppercase shrink-0"
                                                                >
                                                                  <span class="text-[#1D1D1F] font-bold">Producto</span>
                                                                  <span v-if="sortProdCol === 'producto'" class="text-[8px] text-[#1D1D1F]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                                </button>
                                                                <div class="relative normal-case font-normal shrink-0" @click.stop>
                                                                  <input
                                                                    v-model="busquedaHistorialCliente"
                                                                    type="text"
                                                                    placeholder="Buscar producto..."
                                                                    class="apple-control-pill rounded-[7px] pl-6 pr-2 py-0.5 text-[10px] w-44 text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-black/20 font-sans"
                                                                  />
                                                                  <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                                  </svg>
                                                                </div>
                                                                <div class="inline-flex items-center gap-3 normal-case font-medium text-[9px] text-[#48484A] shrink-0">
                                                                  <span class="inline-flex items-center gap-1">
                                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                                    <span class="border-b-[1.5px] border-emerald-500/60 pb-0.2">Hábito de compra</span>
                                                                  </span>
                                                                  <span class="inline-flex items-center gap-1">
                                                                    <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                                                                    <span class="border-b-[1.5px] border-orange-500/70 pb-0.2">Infaltable (PPA)</span>
                                                                  </span>
                                                                  <span class="inline-flex items-center gap-1">
                                                                    <span class="w-1.5 h-1.5 rounded-full bg-[#0071E3]"></span>
                                                                    <span class="border-b-[1.5px] border-[#0071E3]/70 pb-0.2">Ampliación de Portafolio</span>
                                                                  </span>
                                                                  <a
                                                                    :href="urlMapaInfaltables(cli, r.ruta || cli.ruta || '')"
                                                                    @click.stop
                                                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-[6px] bg-orange-50 hover:bg-orange-100 text-orange-700 border border-orange-200 font-bold text-[9px] transition-colors"
                                                                    title="Abrir Mapa Infaltable (PPA) (radio 1 km, todos los canales, mes anterior)"
                                                                  >
                                                                    <svg class="w-2.5 h-2.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                                      <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                                      <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                                                    </svg>
                                                                    <span>Mapa 1 km</span>
                                                                  </a>
                                                                </div>
                                                              </div>
                                                            </th>
                                                            <th class="py-2 px-3 text-right font-mono cursor-pointer hover:bg-black/[0.04] whitespace-nowrap" @click="ordenarProductos('monto_sugerido')">
                                                              <div class="flex items-center justify-end gap-1">
                                                                <span class="text-[#1D1D1F] font-bold">Sugerido a Comprar</span>
                                                                <span v-if="sortProdCol === 'monto_sugerido'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                              </div>
                                                            </th>
                                                            <th class="py-2 px-3 text-right font-mono cursor-pointer hover:bg-black/[0.04] whitespace-nowrap" @click="ordenarProductos('monto_match_mtd')">
                                                              <div class="flex items-center justify-end gap-1">
                                                                <span class="text-[#1D1D1F] font-bold">Venta MTD</span>
                                                                <span v-if="sortProdCol === 'monto_match_mtd'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                              </div>
                                                            </th>
                                                            <th class="py-2 px-3 text-right font-mono cursor-pointer hover:bg-black/[0.04] whitespace-nowrap" @click="ordenarProductos('total_bs_mes_actual')" title="Venta total real facturada del producto en el mes">
                                                              <div class="flex items-center justify-end gap-1">
                                                                <span class="text-[#1D1D1F] font-bold">Venta Acumulada</span>
                                                                <span v-if="sortProdCol === 'total_bs_mes_actual'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                              </div>
                                                            </th>
                                                            <th class="py-2 px-3 text-right font-mono whitespace-nowrap">
                                                              <span class="text-[#1D1D1F] font-bold">% Avance</span>
                                                            </th>
                                                          </tr>
                                                        </thead>
                                                        <tbody class="divide-y divide-black/[0.03] bg-white">
                                                          <template v-for="(prod, pidx) in productosHistorialFiltrados(cli.cliente_id)" :key="prod.producto || prod.codigo || pidx">
                                                            <tr
                                                              @click="toggleProductoCobCore(prod)"
                                                              class="transition-colors"
                                                              :class="[
                                                                puedeExpandirProductoCobCore(prod) ? 'hover:bg-black/[0.025] cursor-pointer' : 'cursor-default',
                                                                puedeExpandirProductoCobCore(prod) && productoExpandidoKey === (prod.producto || prod.codigo) ? 'bg-black/[0.03]' : '',
                                                                productoExpandidoKey !== null && productoExpandidoKey !== (prod.producto || prod.codigo) ? 'focus-dimmed' : ''
                                                              ]"
                                                            >
                                                              <td
                                                                class="py-2 px-3 font-sans whitespace-normal align-middle"
                                                                :class="{
                                                                  'border-l-[3px] border-l-emerald-500/80': tipoProductoCobCore(prod) === 'habito',
                                                                  'border-l-[3px] border-l-orange-500/85': tipoProductoCobCore(prod) === 'infaltable',
                                                                  'border-l-[3px] border-l-[#0071E3]/85': tipoProductoCobCore(prod) === 'innovacion',
                                                                }"
                                                              >
                                                                <div class="flex items-start gap-1.5 min-w-0">
                                                                  <span
                                                                    v-if="puedeExpandirProductoCobCore(prod)"
                                                                    class="mt-0.5 w-4 h-4 inline-flex items-center justify-center rounded text-[#6E6E73] transition-transform duration-150 shrink-0"
                                                                    :class="productoExpandidoKey === (prod.producto || prod.codigo) ? 'rotate-90 text-[#1D1D1F]' : ''"
                                                                  >
                                                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                                    </svg>
                                                                  </span>
                                                                  <span v-else class="w-4 h-4 shrink-0"></span>
                                                                  <span
                                                                    class="font-medium text-[#1D1D1F] whitespace-normal break-words leading-snug"
                                                                    :class="{
                                                                      'border-b-[1.5px] border-emerald-500/60 pb-0.5': tipoProductoCobCore(prod) === 'habito',
                                                                      'border-b-[1.5px] border-orange-500/70 pb-0.5': tipoProductoCobCore(prod) === 'infaltable',
                                                                      'border-b-[1.5px] border-[#0071E3]/70 pb-0.5': tipoProductoCobCore(prod) === 'innovacion',
                                                                    }"
                                                                    :title="prod.producto || ''"
                                                                  >{{ prod.producto }}</span>
                                                                </div>
                                                              </td>
                                                              <td class="py-2 px-3 text-right">
                                                                <template v-if="(prod.monto_sugerido || 0) > 0">
                                                                  <span class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(prod.monto_sugerido, 2) }}</span>
                                                                  <span v-if="prod.cant_sugerida > 0" class="ml-1 text-[9.5px] font-medium text-[#6E6E73]">({{ prod.cant_sugerida }} u)</span>
                                                                </template>
                                                                <span v-else class="text-[9px] text-[#86868B] italic">-</span>
                                                              </td>
                                                              <td class="py-2 px-3 text-right">
                                                                <div class="inline-flex items-center justify-end gap-2">
                                                                  <span
                                                                    v-if="(prod.cant_sugerida || 0) > 0 && (prod.cumple_sugerido || (prod.total_cantidad_mes_actual || 0) >= (prod.cant_sugerida || 0))"
                                                                    class="inline-flex items-center gap-0.5 text-[8.5px] px-1.5 py-0.5 rounded font-sans font-bold bg-[#1D1D1F] text-white"
                                                                    title="Cumplió la cantidad sugerida de este producto"
                                                                  >
                                                                    <svg class="w-2.5 h-2.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                                      <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                                    </svg>
                                                                    <span>Compró</span>
                                                                  </span>
                                                                  <span
                                                                    v-else-if="(prod.cant_sugerida || 0) > 0 && (prod.total_cantidad_mes_actual || 0) > 0"
                                                                    class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-semibold bg-black/[0.06] text-[#1D1D1F] border border-black/[0.08]"
                                                                    :title="`Compró ${prod.total_cantidad_mes_actual || 0} de ${prod.cant_sugerida || 0} u sugeridas`"
                                                                  >
                                                                    Parcial
                                                                  </span>
                                                                  <span
                                                                    v-else-if="(prod.cant_sugerida || 0) <= 0 && (prod.total_cantidad_mes_actual || 0) > 0"
                                                                    class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-semibold bg-[#0071E3]/10 text-[#0071E3] border border-[#0071E3]/20"
                                                                    title="Ampliación de Portafolio: producto comprado en MTD fuera de Hábito de compra e Infaltable (PPA) (no suma al % de avance del pedido sugerido)"
                                                                  >
                                                                    Ampliación de Portafolio
                                                                  </span>
                                                                  <span
                                                                    v-else
                                                                    class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-medium bg-black/[0.03] text-[#86868B]"
                                                                  >
                                                                    Sin compra
                                                                  </span>
                                                                  <template v-if="(prod.total_cantidad_mes_actual || 0) > 0 && (prod.monto_sugerido || 0) > 0">
                                                                    <span class="font-bold text-[#1D1D1F]">
                                                                      Bs {{ formatNum(montoMatchProductoCobCore(prod), 2) }}
                                                                      <span class="font-normal text-[9.5px] text-[#6E6E73]">({{ cantMatchProductoCobCore(prod) }} u)</span>
                                                                    </span>
                                                                  </template>
                                                                </div>
                                                              </td>
                                                              <td class="py-2 px-3 text-right whitespace-nowrap">
                                                                <template v-if="(prod.total_cantidad_mes_actual || 0) > 0">
                                                                  <span class="font-semibold text-[#0071E3]">Bs {{ formatNum(prod.total_bs_mes_actual, 2) }}</span>
                                                                  <span class="ml-1 text-[9.5px] font-normal text-[#0071E3]/75">({{ prod.total_cantidad_mes_actual }} u)</span>
                                                                </template>
                                                                <span v-else class="text-[#86868B]">-</span>
                                                              </td>
                                                              <td
                                                                class="py-2 px-3 text-right font-bold whitespace-nowrap"
                                                                :class="(prod.monto_sugerido || 0) > 0 && (prod.total_cantidad_mes_actual || 0) > 0 ? colorPct(pctAvanceProductoCobCore(prod)) : 'text-[#86868B] font-normal'"
                                                              >
                                                                {{ (prod.monto_sugerido || 0) > 0 && (prod.total_cantidad_mes_actual || 0) > 0 ? `${formatNum(pctAvanceProductoCobCore(prod), 0)}%` : '-' }}
                                                              </td>
                                                            </tr>

                                                            <!-- NIVEL 5: Detalle del Producto (Hábito -> Historial directo; Infaltable -> Motivo; Ampliación -> No expandible) -->
                                                            <tr
                                                              v-if="puedeExpandirProductoCobCore(prod) && productoExpandidoKey === (prod.producto || prod.codigo)"
                                                              class="bg-[#F8F8FA]/80"
                                                            >
                                                              <td colspan="5" class="py-2.5 pl-4 pr-3 border-y border-black/[0.06] whitespace-normal">
                                                                <div class="space-y-2.5">
                                                                  <!-- Solo para Infaltables: mostrar por qué es infaltable (Pareto geográfico 1 km) -->
                                                                  <div
                                                                    v-if="tipoProductoCobCore(prod) === 'infaltable'"
                                                                    class="px-3 py-2 rounded-[8px] border border-black/[0.07] border-l-[3px] border-l-orange-500 bg-white text-[#1D1D1F] text-[10px] font-sans flex flex-wrap items-center justify-between gap-2 shadow-2xs"
                                                                  >
                                                                    <div class="font-medium text-[#48484A]">
                                                                      <span class="font-bold text-orange-600">
                                                                        {{ prod.pareto_ruta_info?.origen === 'PARETO_RADIO'
                                                                          ? `Infaltable (PPA) (Radio ${Math.round((prod.pareto_ruta_info.radio_metros || 1000) / 1000)} km · Todos los canales):`
                                                                          : 'Infaltable (PPA) (Respaldo Pareto de Ruta):' }}
                                                                      </span>
                                                                      <template v-if="prod.pareto_ruta_info">
                                                                        <span v-if="prod.pareto_ruta_info.rank" class="font-mono font-bold text-[#1D1D1F] ml-1">Top #{{ prod.pareto_ruta_info.rank }}</span>
                                                                        en {{ prod.pareto_ruta_info.mes_anterior || 'mes anterior' }}, comprado por
                                                                        <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.pareto_ruta_info.clientes_count }}</span>
                                                                        <template v-if="prod.pareto_ruta_info.origen === 'PARETO_RADIO' && prod.pareto_ruta_info.vecinos_con_compra > 0">
                                                                          de <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.pareto_ruta_info.vecinos_con_compra }}</span> vecinos ({{ formatPct(prod.pareto_ruta_info.pct_penetracion) }})
                                                                        </template>
                                                                        <template v-else>
                                                                          clientes
                                                                        </template>
                                                                        con <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.pareto_ruta_info.total_cantidad }} u</span>
                                                                        (Bs {{ formatNum(prod.pareto_ruta_info.total_monto, 0) }}).
                                                                      </template>
                                                                      <template v-else>
                                                                        producto del Pareto de la zona sin compras propias en el periodo evaluado.
                                                                      </template>
                                                                    </div>
                                                                    <div class="flex items-center gap-2 shrink-0">
                                                                      <div v-if="(prod.cant_sugerida || 0) > 0" class="font-mono text-[9.5px] font-bold text-[#1D1D1F] whitespace-nowrap">
                                                                        Sugerido: {{ prod.cant_sugerida }} u × Bs {{ formatNum(prod.precio_ultima_compra, 2) }} = Bs {{ formatNum(prod.monto_sugerido, 2) }}
                                                                      </div>
                                                                      <a
                                                                        :href="urlMapaInfaltables(cli, r.ruta || cli.ruta || '')"
                                                                        @click.stop
                                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-[6px] bg-orange-50 hover:bg-orange-100 text-orange-700 border border-orange-200 font-bold text-[9px] whitespace-nowrap transition-colors"
                                                                      >
                                                                        Ver en Mapa
                                                                      </a>
                                                                    </div>
                                                                  </div>

                                                                  <!-- Para Hábito de compra (u otro con historial): mostrar directamente el historial de compras -->
                                                                  <div
                                                                    v-if="tipoProductoCobCore(prod) !== 'infaltable'"
                                                                    class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden shadow-2xs"
                                                                  >
                                                                    <div class="px-3 py-1.5 bg-[#F8F8FA] border-b border-black/[0.06] flex items-center justify-between text-[10px]">
                                                                      <div class="flex items-center gap-1.5 font-sans font-bold text-[#1D1D1F]">
                                                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                                        <span>Histórico de Compras (Últimos {{ mesesCerradosRuta.length || 3 }} Meses Cerrados)</span>
                                                                      </div>
                                                                      <span class="text-[9px] text-[#48484A] font-mono font-bold">
                                                                        {{ (prod.compras_3m || []).length }} compra(s) · {{ prod.total_cantidad_3m || 0 }} u · Bs {{ formatNum(prod.total_bs_3m, 2) }}
                                                                      </span>
                                                                    </div>
                                                                    <div class="max-h-[190px] overflow-y-auto custom-scroll">
                                                                      <table class="w-full table-fixed text-left text-[9.5px] font-mono">
                                                                        <colgroup>
                                                                          <col class="w-[110px]" />
                                                                          <col class="w-[90px]" />
                                                                          <col class="w-[135px]" />
                                                                          <col />
                                                                        </colgroup>
                                                                        <thead class="bg-[#FAFAFA] text-[#48484A] uppercase text-[8.5px] font-bold sticky top-0 border-b border-black/[0.05]">
                                                                          <tr>
                                                                            <th class="py-1.5 px-3">Fecha</th>
                                                                            <th class="py-1.5 px-3 text-right">Cant</th>
                                                                            <th class="py-1.5 px-3 text-right">Total Bs</th>
                                                                            <th class="py-1.5 px-3 font-sans">Preventista</th>
                                                                          </tr>
                                                                        </thead>
                                                                        <tbody class="divide-y divide-black/[0.02]">
                                                                          <tr v-for="(it, itidx) in (prod.compras_3m || [])" :key="itidx" class="hover:bg-black/[0.02]">
                                                                            <td class="py-1.5 px-3 font-semibold text-[#1D1D1F]">{{ it.fecha }}</td>
                                                                            <td class="py-1.5 px-3 text-right font-semibold text-[#48484A]">{{ it.cantidad }} u</td>
                                                                            <td class="py-1.5 px-3 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(it.monto_bs, 2) }}</td>
                                                                            <td class="py-1.5 px-3 font-sans text-[#6E6E73] truncate">{{ it.vendedor }}</td>
                                                                          </tr>
                                                                          <tr v-if="!(prod.compras_3m && prod.compras_3m.length > 0)">
                                                                            <td colspan="4" class="py-3 text-center text-[#86868B] font-sans">
                                                                              Sin compras registradas en los últimos 3 meses cerrados.
                                                                            </td>
                                                                          </tr>
                                                                        </tbody>
                                                                      </table>
                                                                    </div>
                                                                  </div>

                                                                  <div v-if="prod.compras_mes_actual && prod.compras_mes_actual.length > 0" class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden shadow-2xs">
                                                                    <div class="px-3 py-1.5 bg-[#F8F8FA] border-b border-black/[0.06] flex items-center justify-between text-[10px]">
                                                                      <div class="flex items-center gap-1.5 font-sans font-bold text-[#1D1D1F]">
                                                                        <span class="w-1.5 h-1.5 rounded-full bg-[#1D1D1F]"></span>
                                                                        <span>Compras Mes Actual (MTD)</span>
                                                                      </div>
                                                                      <span class="text-[9px] text-[#48484A] font-mono font-bold">
                                                                        {{ prod.compras_mes_actual.length }} compra(s) · {{ prod.total_cantidad_mes_actual || 0 }} u · Bs {{ formatNum(prod.total_bs_mes_actual, 2) }}
                                                                      </span>
                                                                    </div>
                                                                    <div class="max-h-[160px] overflow-y-auto custom-scroll">
                                                                      <table class="w-full table-fixed text-left text-[9.5px] font-mono">
                                                                        <colgroup>
                                                                          <col class="w-[110px]" />
                                                                          <col class="w-[90px]" />
                                                                          <col class="w-[135px]" />
                                                                          <col />
                                                                        </colgroup>
                                                                        <thead class="bg-[#FAFAFA] text-[#48484A] uppercase text-[8.5px] font-bold sticky top-0 border-b border-black/[0.05]">
                                                                          <tr>
                                                                            <th class="py-1.5 px-3">Fecha</th>
                                                                            <th class="py-1.5 px-3 text-right">Cant</th>
                                                                            <th class="py-1.5 px-3 text-right">Total Bs</th>
                                                                            <th class="py-1.5 px-3 font-sans">Preventista</th>
                                                                          </tr>
                                                                        </thead>
                                                                        <tbody class="divide-y divide-black/[0.02]">
                                                                          <tr v-for="(it, itidx) in (prod.compras_mes_actual || [])" :key="itidx" class="hover:bg-black/[0.02]">
                                                                            <td class="py-1.5 px-3 font-semibold text-[#1D1D1F]">{{ it.fecha }}</td>
                                                                            <td class="py-1.5 px-3 text-right font-semibold text-[#48484A]">{{ it.cantidad }} u</td>
                                                                            <td class="py-1.5 px-3 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(it.monto_bs, 2) }}</td>
                                                                            <td class="py-1.5 px-3 font-sans text-[#6E6E73] truncate">{{ it.vendedor }}</td>
                                                                          </tr>
                                                                        </tbody>
                                                                      </table>
                                                                    </div>
                                                                  </div>
                                                                </div>
                                                              </td>
                                                            </tr>
                                                          </template>
                                                        </tbody>
                                                        <tfoot class="bg-[#F8F8FA] border-t-2 border-black/[0.08] text-[10px] font-mono font-bold">
                                                          <tr>
                                                            <td class="py-2 px-3 font-sans text-[#1D1D1F]">
                                                              TOTAL CLIENTE ({{ productosHistorialFiltrados(cli.cliente_id).length }} productos)
                                                            </td>
                                                            <td class="py-2 px-3 text-right text-[#1D1D1F]">
                                                              <div>Bs {{ formatNum(totalClienteSugeridoBs(cli.cliente_id), 2) }}</div>
                                                              <div class="text-[9px] text-[#6E6E73] font-normal">{{ totalClienteSugeridoCant(cli.cliente_id) }} u</div>
                                                            </td>
                                                            <td class="py-2 px-3 text-right">
                                                              <div :class="totalClienteMtdBs(cli.cliente_id) > 0 ? 'text-[#1D1D1F]' : 'text-[#86868B]'">
                                                                Bs {{ formatNum(totalClienteMtdBs(cli.cliente_id), 2) }}
                                                              </div>
                                                              <div class="text-[9px] text-[#6E6E73] font-normal">{{ totalClienteMtdCant(cli.cliente_id) }} u</div>
                                                            </td>
                                                            <td class="py-2 px-3 text-right">
                                                              <div :class="totalClienteVentaAcumuladaBs(cli.cliente_id) > 0 ? 'text-[#0071E3]' : 'text-[#86868B]'">
                                                                Bs {{ formatNum(totalClienteVentaAcumuladaBs(cli.cliente_id), 2) }}
                                                              </div>
                                                              <div class="text-[9px] text-[#0071E3]/75 font-normal">{{ totalClienteVentaAcumuladaCant(cli.cliente_id) }} u</div>
                                                            </td>
                                                            <td
                                                              class="py-2 px-3 text-right"
                                                              :class="totalClienteSugeridoBs(cli.cliente_id) > 0 ? colorPct((totalClienteMtdBs(cli.cliente_id) / totalClienteSugeridoBs(cli.cliente_id)) * 100) : 'text-[#86868B] font-normal'"
                                                            >
                                                              {{ totalClienteSugeridoBs(cli.cliente_id) > 0 ? `${formatNum((totalClienteMtdBs(cli.cliente_id) / totalClienteSugeridoBs(cli.cliente_id)) * 100, 1)}%` : '-' }}
                                                            </td>
                                                          </tr>
                                                        </tfoot>
                                                      </table>
                                                      <div v-if="productosHistorialFiltrados(cli.cliente_id).length === 0" class="text-center py-6 text-[11px] text-[#86868B] font-sans">
                                                        No se encontraron productos registrados para este cliente.
                                                      </div>
                                                    </div>
                                                  </template>
                                                </div>
                                              </td>
                                            </tr>
                                          </template>
                                          <tr v-if="clientesDelDiaFiltrados(g).length === 0">
                                            <td colspan="10" class="py-4 text-center text-[10.5px] text-[#86868B] font-sans">
                                              No se encontraron clientes para la búsqueda aplicada en {{ g.dia }}.
                                            </td>
                                          </tr>
                                        </tbody>
                                        <tfoot class="bg-[#F8F8FA] text-[#1D1D1F] font-bold font-mono tabular-nums border-t border-black/[0.08]">
                                          <tr>
                                            <td colspan="5" class="py-1.5 px-3 text-left text-[10px] text-[#6E6E73] font-sans">
                                              TOTAL {{ g.dia.toUpperCase() }} ({{ clientesDelDiaFiltrados(g).length }} clientes)
                                            </td>
                                            <td class="py-1.5 px-2 text-center whitespace-nowrap">
                                              <div class="text-[#1D1D1F]">{{ g.cobertura_minima }} Cli</div>
                                              <div class="text-[8.5px] font-semibold" :class="colorPct(g.pct_cobertura_minima)">{{ formatPct(g.pct_cobertura_minima) }}</div>
                                            </td>
                                            <td class="py-1.5 px-3 text-right whitespace-nowrap">
                                              <div class="text-[#1D1D1F]">Bs {{ formatNum(g.total_sugerido, 2) }}</div>
                                            </td>
                                            <td class="py-1.5 px-3 text-right whitespace-nowrap">
                                              <div class="text-[#1D1D1F]">Bs {{ formatNum(g.total_objetivo_al_corte, 2) }}</div>
                                              <div class="text-[8.5px] text-[#86868B] font-normal">Mes Bs {{ formatNum(g.total_objetivo, 2) }}</div>
                                            </td>
                                            <td class="py-1.5 px-3 text-right text-[#0071E3] whitespace-nowrap">
                                              Bs {{ formatNum(g.total_venta_acumulada, 2) }}
                                            </td>
                                            <td
                                              class="py-1.5 px-3 text-right whitespace-nowrap"
                                              :class="g.total_objetivo_al_corte > 0 ? colorPct(g.pct_avance) : 'text-[#86868B] font-normal'"
                                            >
                                              {{ g.total_objetivo_al_corte > 0 ? `${formatNum(g.pct_avance, 2)}%` : '-' }}
                                            </td>
                                          </tr>
                                        </tfoot>
                                      </table>
                                    </div>
                                  </div>
                                </td>
                              </tr>
                            </template>
                          </tbody>
                          <tfoot class="bg-[#F8F8FA] text-[#1D1D1F] font-bold font-mono tabular-nums border-t border-black/[0.08]">
                            <tr>
                              <td colspan="2" class="py-2 px-3 text-left text-[10px] text-[#6E6E73] font-sans">
                                TOTAL RUTA {{ r.ruta }} ({{ gruposDiaCobCore.length }} días)
                              </td>
                              <td class="py-2 px-3 text-right text-[#48484A] whitespace-nowrap">
                                {{ carteraClientes.length }} Cli
                              </td>
                              <td class="py-2 px-3 text-right whitespace-nowrap">
                                <div class="text-[#1D1D1F]">{{ totalCoberturaMinimaRuta }} Cli</div>
                                <div class="text-[8.5px] font-semibold" :class="colorPct(pctCoberturaMinimaRuta)">{{ formatPct(pctCoberturaMinimaRuta) }}</div>
                              </td>
                              <td class="py-2 px-3 text-right whitespace-nowrap">
                                <div class="text-[#1D1D1F]">Bs {{ formatNum(totales3mRuta.total_sugerido || totalSugeridoCartera, 2) }}</div>
                              </td>
                              <td class="py-2 px-3 text-right whitespace-nowrap">
                                <div class="text-[#1D1D1F]">Bs {{ formatNum(totalObjetivoAlCorteRuta, 2) }}</div>
                                <div class="text-[8.5px] text-[#86868B] font-normal">Mes Bs {{ formatNum(totales3mRuta.objetivo_mes || totalObjetivoClientes, 2) }}</div>
                              </td>
                              <td class="py-2 px-3 text-right text-[#0071E3] whitespace-nowrap">
                                Bs {{ formatNum(totalVentaAcumuladaCartera, 2) }}
                              </td>
                              <td
                                class="py-2 px-3 text-right whitespace-nowrap"
                                :class="totalObjetivoAlCorteRuta > 0 ? colorPct(pctAvanceTotalRutaObjetivo) : 'text-[#86868B] font-normal'"
                              >
                                {{ totalObjetivoAlCorteRuta > 0 ? `${formatNum(pctAvanceTotalRutaObjetivo, 2)}%` : '-' }}
                              </td>
                            </tr>
                          </tfoot>
                        </table>
                      </div>

                      <div
                        v-else-if="modoActivo === 'cob_core' && gruposDiaCobCore.length === 0"
                        class="py-8 text-center text-[11px] text-[#86868B] bg-white rounded-[8px] border border-black/[0.06] font-medium"
                      >
                        No se encontraron clientes registrados para la ruta {{ r.ruta }}.
                      </div>

                      <!-- TABLA B: DESGLOSE POR CLIENTES INDIVIDUALES (Volumen General y Cobertura 100%) -->
                      <div
                        v-else-if="modoActivo !== 'cob_core' && modoDetalleRuta === 'clientes' && clientesRutaFiltrados.length > 0"
                        class="overflow-y-auto custom-scroll border border-black/[0.06] rounded-[8px] max-h-[450px]"
                      >
                        <table class="w-full text-left border-collapse text-[10px]">
                          <thead class="bg-[#F8F8FA] text-[#6E6E73] font-bold uppercase sticky top-0 z-10 text-[9px] tracking-wider border-b border-black/[0.06]">
                            <tr>
                              <th class="py-1.5 px-2.5 w-12 text-center">#</th>
                              <th
                                class="py-1.5 px-2.5 w-20 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortClientesCol === 'cliente_id' ? 'text-[#0071E3]' : ''"
                                @click="ordenarClientes('cliente_id')"
                                title="Ordenar por ID"
                              >
                                <div class="flex items-center gap-1">
                                  <span>ID</span>
                                  <span v-if="sortClientesCol === 'cliente_id'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortClientesCol === 'cliente' ? 'text-[#0071E3]' : ''"
                                @click="ordenarClientes('cliente')"
                                title="Ordenar por Nombre de Cliente"
                              >
                                <div class="flex items-center gap-1">
                                  <span>Cliente</span>
                                  <span v-if="sortClientesCol === 'cliente'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2 text-center w-14 font-mono"
                                title="Fotografía del Punto de Venta (visitas)"
                              >
                                <span>Foto</span>
                              </th>
                              <th
                                class="py-1.5 px-2.5 w-20 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortClientesCol === 'dia_visita' ? 'text-[#0071E3]' : ''"
                                @click="ordenarClientes('dia_visita')"
                                title="Ordenar por Día de Visita"
                              >
                                <div class="flex items-center gap-1">
                                  <span>Día</span>
                                  <span v-if="sortClientesCol === 'dia_visita'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>

                              <template v-if="modoActivo === 'cob_core' && vistaCobCore === 'clientes'">
                                <th
                                  class="py-1.5 px-2.5 text-right w-28 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'total_sugerido' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                  @click="ordenarClientes('total_sugerido')"
                                  title="Ordenar por Total Sugerido a Comprar (Bs)"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>Sugerido a Comprar (Bs)</span>
                                    <span v-if="sortClientesCol === 'total_sugerido'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                                <th
                                  class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'monto_bs' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                  @click="ordenarClientes('monto_bs')"
                                  title="Ordenar por Compra Repuesta Mes Actual (MTD)"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>MTD (Bs)</span>
                                    <span v-if="sortClientesCol === 'monto_bs'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                                <th
                                  class="py-1.5 px-2.5 text-right w-28 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'pct_aporte_sugerido_ruta' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                  @click="ordenarClientes('pct_aporte_sugerido_ruta')"
                                  title="Porcentaje que aporta la compra repuesta del cliente al total sugerido de la ruta"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>% Aporte Ruta</span>
                                    <span v-if="sortClientesCol === 'pct_aporte_sugerido_ruta'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                              </template>
                              <template v-else-if="modoActivo === 'cob_core' && vistaCobCore === 'historico'">
                                <th
                                  v-for="mesObj in mesesCerradosRuta"
                                  :key="mesObj.ym"
                                  class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === `mes_${mesObj.ym}` ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                  @click="ordenarClientes(`mes_${mesObj.ym}`)"
                                  :title="`Ordenar por ${mesObj.nombre}`"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>{{ mesObj.corto }} (Bs)</span>
                                    <span v-if="sortClientesCol === `mes_${mesObj.ym}`" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                                <th
                                  class="py-1.5 px-2.5 text-right w-28 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'total_monto_3m' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                  @click="ordenarClientes('total_monto_3m')"
                                  title="Ordenar por Total Histórico"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>Total {{ mesesCerradosRuta.length }}M (Bs)</span>
                                    <span v-if="sortClientesCol === 'total_monto_3m'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                                <th
                                  class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'peso_3m' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                  @click="ordenarClientes('peso_3m')"
                                  title="Ordenar por Peso en Acumulado Histórico de la Ruta"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>Peso {{ mesesCerradosRuta.length }}M (%)</span>
                                    <span v-if="sortClientesCol === 'peso_3m'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                                <th
                                  class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'total_sugerido' ? 'text-[#1D1D1F] bg-black/[0.04]' : ''"
                                  @click="ordenarClientes('total_sugerido')"
                                  title="Ordenar por Total Sugerido a Comprar (Bs)"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>Sugerido a Comprar (Bs)</span>
                                    <span v-if="sortClientesCol === 'total_sugerido'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                              </template>
                              <template v-else-if="esCobertura">
                                <th class="py-1.5 px-2.5 text-center w-20 font-mono">
                                  <span>Padrón</span>
                                </th>
                                <th
                                  class="py-1.5 px-2.5 text-center w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'tiene_logro' ? 'text-[#0071E3]' : ''"
                                  @click="ordenarClientes('tiene_logro')"
                                  title="Ordenar por estado de cobertura"
                                >
                                  <div class="flex items-center justify-center gap-1">
                                    <span>Cubiertos</span>
                                    <span v-if="sortClientesCol === 'tiene_logro'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                                <th class="py-1.5 px-2.5 text-center w-24 font-mono">
                                  <span>Bajo Umbral</span>
                                </th>
                                <th class="py-1.5 px-2.5 text-center w-24 font-mono">
                                  <span>Sin Compra</span>
                                </th>
                                <th class="py-1.5 px-2.5 text-right w-24 font-mono">
                                  <span>Avance</span>
                                </th>
                              </template>
                              <template v-else>
                                <th
                                  class="py-1.5 px-2.5 text-right w-28 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'monto_bs' ? 'text-[#0071E3]' : ''"
                                  @click="ordenarClientes('monto_bs')"
                                  title="Ordenar por Monto Bs"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>Monto Bs</span>
                                    <span v-if="sortClientesCol === 'monto_bs'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                                <th
                                  class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                  :class="sortClientesCol === 'pct_ruta' ? 'text-[#0071E3]' : ''"
                                  @click="ordenarClientes('pct_ruta')"
                                  title="Ordenar por % Aporte"
                                >
                                  <div class="flex items-center justify-end gap-1">
                                    <span>% Aporte</span>
                                    <span v-if="sortClientesCol === 'pct_ruta'" class="text-[10px]">{{ sortClientesDir === 'asc' ? '▲' : '▼' }}</span>
                                  </div>
                                </th>
                              </template>
                            </tr>
                          </thead>
                          <tbody class="divide-y divide-black/[0.03] bg-white font-mono tabular-nums">
                            <template v-for="fila in filasTablaClientes" :key="fila.key">
                              <!-- Fila Subnivel: Agrupación por Día de Visita (Volumen General y Cobertura 100%) -->
                              <tr
                                v-if="fila.tipo === 'dia'"
                                @click="toggleDiaVisitaAvance(fila.grupo.dia)"
                                class="bg-[#F4F6FA] hover:bg-blue-50/70 transition-colors cursor-pointer border-y border-black/[0.06]"
                                :class="{
                                  'bg-blue-50/50': esDiaVisitaAvanceExpandido(fila.grupo.dia),
                                  'opacity-60': hayDiaVisitaAvanceExpandido && !esDiaVisitaAvanceExpandido(fila.grupo.dia)
                                }"
                              >
                                <td colspan="5" class="py-2 px-2.5 font-sans">
                                  <div class="flex flex-wrap items-center gap-2">
                                    <span
                                      class="inline-flex items-center justify-center w-4 h-4 rounded bg-white border border-black/[0.08] text-[#0071E3] transition-transform duration-200 shrink-0"
                                      :class="esDiaVisitaAvanceExpandido(fila.grupo.dia) ? 'rotate-90' : ''"
                                    >
                                      <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                      </svg>
                                    </span>
                                    <span class="font-bold text-[11px] text-[#1D1D1F] uppercase tracking-wide">
                                      {{ fila.grupo.dia }}
                                    </span>
                                    <span
                                      v-if="!esCobertura"
                                      class="text-[9.5px] font-mono font-bold px-1.5 py-0.5 rounded-full bg-white border border-black/[0.08] text-[#48484A]"
                                    >
                                      {{ fila.grupo.total_clientes }} {{ fila.grupo.total_clientes === 1 ? 'cliente' : 'clientes' }}
                                    </span>
                                  </div>
                                </td>
                                <template v-if="esCobertura">
                                  <td class="py-2 px-2.5 text-center font-mono font-bold text-[#1D1D1F] whitespace-nowrap">
                                    {{ fila.grupo.padron }}
                                  </td>
                                  <td class="py-2 px-2.5 text-center font-mono font-bold text-emerald-700 whitespace-nowrap">
                                    {{ fila.grupo.cubiertos }}
                                  </td>
                                  <td
                                    class="py-2 px-2.5 text-center font-mono font-bold whitespace-nowrap"
                                    :class="fila.grupo.bajo_umbral > 0 ? 'text-amber-700' : 'text-[#86868B] font-normal'"
                                  >
                                    {{ fila.grupo.bajo_umbral }}
                                  </td>
                                  <td
                                    class="py-2 px-2.5 text-center font-mono font-bold whitespace-nowrap"
                                    :class="fila.grupo.sin_compra > 0 ? 'text-rose-700' : 'text-[#86868B] font-normal'"
                                  >
                                    {{ fila.grupo.sin_compra }}
                                  </td>
                                  <td
                                    class="py-2 px-2.5 text-right font-mono font-bold whitespace-nowrap"
                                    :class="colorPct(fila.grupo.pct_cobertura)"
                                  >
                                    {{ formatPct(fila.grupo.pct_cobertura) }}
                                  </td>
                                </template>
                                <template v-else>
                                  <td class="py-2 px-2.5 text-right font-mono font-bold text-[#1D1D1F] whitespace-nowrap">
                                    Bs {{ formatNum(fila.grupo.total_monto_bs, 2) }}
                                  </td>
                                  <td class="py-2 px-2.5 text-right font-mono font-bold text-[#0071E3] whitespace-nowrap">
                                    {{ formatPct(fila.grupo.pct_ruta) }}
                                  </td>
                                </template>
                              </tr>
                              <template v-else>
                                <template v-for="{ cli, cidx } in [fila]" :key="cli.cliente_id">
                              <tr
                                class="hover:bg-blue-50/30 transition-colors"
                                :class="{ 'focus-dimmed': clienteExpandidoId !== null && clienteExpandidoId !== cli.cliente_id }"
                              >
                                <td class="py-1.5 px-2.5 text-center text-[#86868B] whitespace-nowrap">
                                  <button
                                    v-if="modoActivo === 'cob_core' ? (cli.tiene_logro || (cli.monto_bs || 0) > 0 || (cli.total_monto_3m || 0) > 0 || (cli.total_sugerido || 0) > 0) : (cli.tiene_logro || (cli.monto_bs || 0) > 0)"
                                    type="button"
                                    @click="toggleClienteAccordion(cli, r.ruta || cli.ruta || '')"
                                    class="inline-flex items-center justify-center w-4 h-4 mr-1 rounded hover:bg-black/10 transition-transform duration-200 cursor-pointer text-[#6E6E73] hover:text-[#0071E3]"
                                    :class="clienteExpandidoId === cli.cliente_id ? 'rotate-90 text-[#0071E3]' : ''"
                                    :title="modoActivo === 'cob_core' ? 'Desglosar historial de compras' : 'Ver productos y compras facturadas'"
                                  >
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                  </button>
                                  <span v-else class="inline-block w-4 mr-1"></span>
                                  <span>{{ cidx + 1 }}</span>
                                </td>
                                <td class="py-1.5 px-2.5 font-bold text-[#6E6E73]">{{ cli.cliente_id }}</td>
                                <td class="py-1.5 px-2.5 font-sans font-medium text-[#1D1D1F]">
                                  {{ cli.cliente }}
                                </td>
                                <!-- Evidencia Fotográfica del PDV -->
                                <td class="py-1 px-2 text-center whitespace-nowrap">
                                  <button
                                    v-if="cli.foto_pdv"
                                    type="button"
                                    @click.stop="abrirModalFotos(cli)"
                                    class="relative group rounded-md overflow-hidden border border-black/10 shadow-2xs hover:border-[#0071E3] hover:scale-110 transition-all cursor-pointer bg-slate-100 inline-flex items-center justify-center p-0.5"
                                    :title="`Ver fotografía del PDV (${cli.total_fotos || 1} evidencias registradas - Clic para ver)`"
                                  >
                                    <img
                                      :src="cli.foto_pdv"
                                      :alt="'PDV ' + cli.cliente"
                                      class="w-7 h-7 object-cover rounded"
                                      loading="lazy"
                                    />
                                    <span
                                      v-if="(cli.total_fotos || 0) > 1"
                                      class="absolute -top-1 -right-1 bg-sky-600 text-white text-[7px] font-bold rounded-full w-3.5 h-3.5 flex items-center justify-center border border-white"
                                    >
                                      {{ cli.total_fotos }}
                                    </span>
                                  </button>
                                  <button
                                    v-else
                                    type="button"
                                    @click.stop="abrirModalFotos(cli)"
                                    class="w-7 h-7 rounded-md bg-black/[0.03] border border-black/[0.06] inline-flex items-center justify-center text-[#86868B] hover:text-[#0071E3] hover:bg-blue-50/50 transition-colors cursor-pointer"
                                    title="Sin fotografía registrada (clic para consultar historial de visitas)"
                                  >
                                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                  </button>
                                </td>
                                <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ cli.dia_visita || cli.dia }}</td>

                                <template v-if="modoActivo === 'cob_core' && vistaCobCore === 'clientes'">
                                  <td class="py-1.5 px-2.5 text-right font-mono font-semibold text-[#1D1D1F]">
                                    <span v-if="(cli.total_sugerido || 0) > 0">
                                      Bs {{ formatNum(cli.total_sugerido, 2) }}
                                    </span>
                                    <span v-else class="text-[9px] text-[#86868B] font-sans font-medium italic">
                                      Pendiente
                                    </span>
                                  </td>
                                  <td class="py-1.5 px-2.5 text-right font-mono" :class="cli.monto_bs > 0 ? 'text-[#1D1D1F] font-bold' : 'text-[#86868B]'">
                                    {{ cli.monto_bs > 0 ? `Bs ${formatNum(cli.monto_bs, 2)}` : '-' }}
                                  </td>
                                  <td
                                    class="py-1.5 px-2.5 text-right font-mono"
                                    :class="(cli.monto_bs || 0) > 0 ? 'font-bold text-[#1D1D1F]' : 'text-[#86868B]'"
                                    :title="`Aporte de este cliente al total sugerido de la ruta`"
                                  >
                                    {{ (cli.monto_bs || 0) > 0 ? `${formatNum(pctAporteSugeridoRuta(cli), 2)}%` : '-' }}
                                  </td>
                                </template>
                                <template v-else-if="modoActivo === 'cob_core' && vistaCobCore === 'historico'">
                                  <td
                                    v-for="mesObj in mesesCerradosRuta"
                                    :key="mesObj.ym"
                                    class="py-1.5 px-2.5 text-right font-mono text-[#48484A]"
                                  >
                                    {{ (cli.meses_bs?.[mesObj.ym] || 0) > 0 ? `Bs ${formatNum(cli.meses_bs[mesObj.ym], 2)}` : '-' }}
                                  </td>
                                  <td class="py-1.5 px-2.5 text-right font-mono font-bold text-[#1D1D1F]">
                                    Bs {{ formatNum(cli.total_monto_3m, 2) }}
                                  </td>
                                  <td class="py-1.5 px-2.5 text-right font-mono font-semibold text-[#48484A]">
                                    {{ formatPct(cli.peso_3m) }}
                                  </td>
                                  <td class="py-1.5 px-2.5 text-right font-mono font-semibold text-[#1D1D1F]">
                                    <span v-if="(cli.total_sugerido || 0) > 0">
                                      Bs {{ formatNum(cli.total_sugerido, 2) }}
                                    </span>
                                    <span v-else class="text-[9px] text-[#86868B] font-sans font-medium italic">
                                      Pendiente
                                    </span>
                                  </td>
                                </template>
                                <template v-else-if="esCobertura">
                                  <td class="py-1.5 px-2.5 text-center font-mono text-[#86868B]">
                                    1
                                  </td>
                                  <td class="py-1.5 px-2.5 text-center font-sans">
                                    <span
                                      v-if="cli.tiene_logro"
                                      class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                    >
                                      Sí
                                    </span>
                                    <span v-else class="text-[#C7C7CC] font-mono">-</span>
                                  </td>
                                  <td class="py-1.5 px-2.5 text-center font-sans">
                                    <span
                                      v-if="!cli.tiene_logro && ((cli.monto_bs || 0) > 0 || (cli.cantidad || 0) > 0)"
                                      class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                    >
                                      Sí
                                    </span>
                                    <span v-else class="text-[#C7C7CC] font-mono">-</span>
                                  </td>
                                  <td class="py-1.5 px-2.5 text-center font-sans">
                                    <span
                                      v-if="!cli.tiene_logro && (cli.monto_bs || 0) <= 0 && (cli.cantidad || 0) <= 0"
                                      class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-rose-50 text-rose-700 border border-rose-200"
                                    >
                                      Sí
                                    </span>
                                    <span v-else class="text-[#C7C7CC] font-mono">-</span>
                                  </td>
                                  <td class="py-1.5 px-2.5 text-right font-mono font-bold whitespace-nowrap">
                                    <span v-if="cli.tiene_logro" class="text-emerald-700">100.0%</span>
                                    <span v-else class="text-rose-600">0.0%</span>
                                  </td>
                                </template>
                                <template v-else>
                                  <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F]">
                                    Bs {{ formatNum(cli.monto_bs, 2) }}
                                  </td>
                                  <td class="py-1.5 px-2.5 text-right text-[#6E6E73]">
                                    {{ formatPct(cli.pct_ruta) }}
                                  </td>
                                </template>
                              </tr>
                              <!-- Detalle acordeón de productos, sugeridos y compras del cliente -->
                              <tr v-if="clienteExpandidoId === cli.cliente_id" :class="modoActivo === 'cob_core' ? 'bg-[#F8F8FA]/80' : 'bg-blue-50/20'">
                                <td :colspan="modoActivo === 'cob_core' ? (vistaCobCore === 'historico' ? (8 + mesesCerradosRuta.length) : 8) : (esCobertura ? 10 : 7)" class="p-3 border-y border-black/[0.05]">
                                  <div class="apple-glass-card rounded-[12px] p-3 space-y-3 bg-white/95 border border-black/[0.06] shadow-sm">
                                    <!-- Indicador de carga (Skeleton de productos) -->
                                    <div v-if="cargandoAccordionCliente && !detalleClienteFechasMap[cli.cliente_id]" class="border border-black/[0.06] rounded-[10px] overflow-hidden bg-white">
                                      <div class="bg-[#F8F8FA] border-b border-black/[0.06] px-3 py-2 flex items-center justify-between gap-4">
                                        <div class="flex items-center gap-2.5">
                                          <div class="h-2.5 w-16 rounded bg-black/[0.08] animate-pulse"></div>
                                          <div class="h-5 w-44 rounded-[7px] bg-black/[0.05] animate-pulse"></div>
                                        </div>
                                        <div class="flex items-center gap-6">
                                          <div class="h-2.5 w-24 rounded bg-black/[0.08] animate-pulse"></div>
                                          <div class="h-2.5 w-20 rounded bg-black/[0.08] animate-pulse"></div>
                                        </div>
                                      </div>
                                      <div class="divide-y divide-black/[0.04]">
                                        <div v-for="skp in 4" :key="skp" class="px-3 py-2.5 flex items-center justify-between gap-4">
                                          <div class="flex items-center gap-2">
                                            <div class="w-3.5 h-3.5 rounded bg-black/[0.06] animate-pulse"></div>
                                            <div class="h-3 rounded bg-black/[0.07] animate-pulse" :class="skp % 2 === 0 ? 'w-56' : 'w-44'"></div>
                                          </div>
                                          <div class="flex items-center gap-6">
                                            <div class="h-3 w-20 rounded bg-black/[0.06] animate-pulse"></div>
                                            <div class="h-3 w-24 rounded bg-black/[0.06] animate-pulse"></div>
                                          </div>
                                        </div>
                                      </div>
                                    </div>

                                    <template v-else-if="detalleClienteFechasMap[cli.cliente_id]">
                                      <!-- Aviso Pendiente de Desarrollo para Cobertura Core > Clientes (el buscador va integrado en la cabecera de Producto) -->
                                      <div
                                        v-if="modoActivo === 'cob_core' && vistaCobCore === 'clientes' && (detalleClienteFechasMap[cli.cliente_id]?.resumen_cobertura?.estado_desarrollo === 'pendiente_desarrollo' || totalClienteSugeridoBs(cli.cliente_id) === 0)"
                                        class="flex items-center gap-2"
                                      >
                                        <div class="px-2 py-0.5 rounded bg-black/[0.04] text-[#48484A] border border-black/[0.08] text-[10px] font-sans font-semibold">
                                          Pendiente de desarrollo (Sin hábitos consolidados)
                                        </div>
                                      </div>

                                      <!-- Barra Compacta para Volumen General y Cobertura 100%: solo Switch Por Producto / Por Fecha + Buscador -->
                                      <div
                                        v-if="modoActivo !== 'cob_core'"
                                        class="flex flex-wrap items-center justify-between gap-2"
                                      >
                                        <div class="inline-flex apple-control-pill p-0.5 rounded-[8px] text-[10px] font-sans">
                                          <button
                                            type="button"
                                            @click="modoHistorialCliente = 'productos'"
                                            class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold"
                                            :class="modoHistorialCliente === 'productos' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                                          >
                                            Por Producto
                                          </button>
                                          <button
                                            type="button"
                                            @click="modoHistorialCliente = 'fechas'"
                                            class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold"
                                            :class="modoHistorialCliente === 'fechas' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                                          >
                                            Por Fecha
                                          </button>
                                        </div>

                                        <div class="relative">
                                          <input
                                            v-model="busquedaHistorialCliente"
                                            type="text"
                                            :placeholder="modoHistorialCliente === 'fechas' ? 'Buscar fecha, factura o producto...' : 'Buscar producto o código...'"
                                            class="apple-control-pill rounded-[8px] pl-6 pr-2.5 py-1 text-[10px] w-52 text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3] font-sans"
                                          />
                                          <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                          </svg>
                                        </div>
                                      </div>

                                      <!-- TABLA POR FECHA DEL CLIENTE (Volumen General y Cobertura 100%) -->
                                      <div
                                        v-if="modoActivo !== 'cob_core' && modoHistorialCliente === 'fechas'"
                                        class="overflow-x-auto custom-scroll border border-black/[0.06] rounded-[10px]"
                                      >
                                        <table class="w-full text-left border-collapse text-[10px] font-mono whitespace-nowrap">
                                          <thead class="bg-[#F8F8FA] text-[#86868B] uppercase text-[9px] tracking-wider sticky top-0 z-10 border-b border-black/[0.06]">
                                            <tr>
                                              <th class="py-2 px-3 text-left font-sans text-[#1D1D1F] font-bold">Fecha</th>
                                              <th class="py-2 px-3 text-left font-sans text-[#1D1D1F] font-bold">Factura(s)</th>
                                              <th class="py-2 px-3 text-right font-sans text-[#1D1D1F] font-bold">SKUs</th>
                                              <th class="py-2 px-3 text-right font-sans text-[#1D1D1F] font-bold">Cantidad (u)</th>
                                              <th class="py-2 px-3 text-right font-sans text-emerald-900 font-bold bg-emerald-50/40">Total Facturado (Bs)</th>
                                            </tr>
                                          </thead>
                                          <tbody class="divide-y divide-black/[0.03] bg-white">
                                            <template v-for="fItem in fechasHistorialFiltradas(cli.cliente_id)" :key="fItem.fecha">
                                              <tr
                                                @click="toggleFechaClienteExpandida(fItem.fecha)"
                                                class="hover:bg-blue-50/30 transition-colors cursor-pointer"
                                                :class="[
                                                  fechaClienteExpandida === fItem.fecha ? 'bg-blue-50/25' : '',
                                                  fechaClienteExpandida !== null && fechaClienteExpandida !== fItem.fecha ? 'focus-dimmed' : ''
                                                ]"
                                              >
                                                <td class="py-2 px-3 font-bold text-[#1D1D1F]">
                                                  <div class="flex items-center gap-1.5">
                                                    <span
                                                      class="w-4 h-4 inline-flex items-center justify-center rounded text-[#6E6E73] transition-transform duration-150"
                                                      :class="fechaClienteExpandida === fItem.fecha ? 'rotate-90 text-[#0071E3]' : ''"
                                                    >
                                                      <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                      </svg>
                                                    </span>
                                                    <span>{{ fItem.fecha }}</span>
                                                  </div>
                                                </td>
                                                <td class="py-2 px-3 text-[#6E6E73]">{{ fItem.facturas || 'S/F' }}</td>
                                                <td class="py-2 px-3 text-right text-[#6E6E73]">{{ (fItem.items || []).length }}</td>
                                                <td class="py-2 px-3 text-right font-bold text-[#1D1D1F]">{{ fItem.total_cantidad || 0 }} u</td>
                                                <td class="py-2 px-3 text-right font-bold text-emerald-700 bg-emerald-50/20">Bs {{ formatNum(fItem.total_bs, 2) }}</td>
                                              </tr>
                                              <tr v-if="fechaClienteExpandida === fItem.fecha" class="bg-[#F8F8FA]/60">
                                                <td colspan="5" class="p-2.5 border-y border-black/[0.06]">
                                                  <div class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden">
                                                    <table class="w-full text-left text-[9.5px] font-mono">
                                                      <thead class="bg-[#FAFAFA] text-[#86868B] uppercase text-[8.5px] border-b border-black/[0.04]">
                                                        <tr>
                                                          <th class="py-1.5 px-2.5 font-sans">Producto</th>
                                                          <th class="py-1.5 px-2.5">Factura</th>
                                                          <th class="py-1.5 px-2.5 text-right">Cant</th>
                                                          <th class="py-1.5 px-2.5 text-right">Total Bs</th>
                                                        </tr>
                                                      </thead>
                                                      <tbody class="divide-y divide-black/[0.02]">
                                                        <tr v-for="(it, itIdx) in (fItem.items || [])" :key="itIdx" class="hover:bg-blue-50/20">
                                                          <td class="py-1.5 px-2.5 font-sans">
                                                            <span class="font-mono font-bold text-[#6E6E73] text-[9px] mr-1">[{{ it.codigo }}]</span>
                                                            <span class="font-medium text-[#1D1D1F]">{{ it.producto }}</span>
                                                          </td>
                                                          <td class="py-1.5 px-2.5 text-[#6E6E73]">{{ it.nro_factura || 'S/F' }}</td>
                                                          <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ it.cantidad }} u</td>
                                                          <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(it.monto_bs, 2) }}</td>
                                                        </tr>
                                                      </tbody>
                                                    </table>
                                                  </div>
                                                </td>
                                              </tr>
                                            </template>
                                          </tbody>
                                          <tfoot v-if="fechasHistorialFiltradas(cli.cliente_id).length > 0" class="bg-[#F8F8FA] border-t-2 border-black/[0.08] text-[10px] font-mono font-bold">
                                            <tr>
                                              <td colspan="3" class="py-2 px-3 font-sans text-[#1D1D1F]">
                                                TOTAL ({{ fechasHistorialFiltradas(cli.cliente_id).length }} fecha(s))
                                              </td>
                                              <td class="py-2 px-3 text-right text-[#1D1D1F]">
                                                {{ totalClienteFechasCant(cli.cliente_id) }} u
                                              </td>
                                              <td class="py-2 px-3 text-right text-emerald-700 bg-emerald-50/30">
                                                Bs {{ formatNum(totalClienteFechasBs(cli.cliente_id), 2) }}
                                              </td>
                                            </tr>
                                          </tfoot>
                                        </table>
                                        <div v-if="fechasHistorialFiltradas(cli.cliente_id).length === 0" class="text-center py-6 text-[11px] text-[#86868B] font-sans">
                                          El cliente no registra compras facturadas en el período seleccionado.
                                        </div>
                                      </div>

                                      <!-- TABLA PRINCIPAL DEL CLIENTE: DETALLE DE PRODUCTOS COMPRADOS -->
                                      <div
                                        v-else
                                        class="overflow-x-auto custom-scroll border border-black/[0.06] rounded-[10px]"
                                      >
                                        <table class="w-full text-left border-collapse text-[10px] font-mono whitespace-nowrap">
                                          <thead class="bg-[#F8F8FA] text-[#86868B] uppercase text-[9px] tracking-wider sticky top-0 z-10 border-b border-black/[0.06]">
                                            <!-- Headers Cobertura Core: Clientes (Sugerido vs Compra MTD) -->
                                            <tr v-if="modoActivo === 'cob_core' && vistaCobCore === 'clientes'">
                                              <!-- Columna 1: Producto + Buscador inline -->
                                              <th class="py-1.5 px-3 text-left font-sans">
                                                <div class="flex items-center gap-2.5">
                                                  <button
                                                    type="button"
                                                    @click="ordenarProductos('producto')"
                                                    class="inline-flex items-center gap-1 cursor-pointer hover:text-[#0071E3] transition-colors uppercase"
                                                  >
                                                    <span class="text-[#1D1D1F] font-bold">Producto</span>
                                                    <span v-if="sortProdCol === 'producto'" class="text-[8px] text-[#0071E3]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                  </button>
                                                  <div class="relative normal-case font-normal" @click.stop>
                                                    <input
                                                      v-model="busquedaHistorialCliente"
                                                      type="text"
                                                      placeholder="Buscar producto..."
                                                      class="apple-control-pill rounded-[7px] pl-6 pr-2 py-0.5 text-[10px] w-48 text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3] font-sans"
                                                    />
                                                    <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                    </svg>
                                                  </div>
                                                </div>
                                              </th>

                                              <!-- Columna 2: Sugerido a Comprar -->
                                              <th class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04]" @click="ordenarProductos('monto_sugerido')" title="Sugerido = ceil(Cant 3M / 3) x Precio Últ. Compra">
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-[#1D1D1F] font-bold">Sugerido a Comprar</span>
                                                  <span v-if="sortProdCol === 'monto_sugerido'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>

                                              <!-- Columna 3: Compra MTD -->
                                              <th class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04]" @click="ordenarProductos('total_bs_mes_actual')" title="Compra acumulada del mes en curso">
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-[#1D1D1F] font-bold">Compra MTD</span>
                                                  <span v-if="sortProdCol === 'total_bs_mes_actual'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>
                                            </tr>
                                            <!-- Headers Cobertura Core: Histórico Clientes (Últimos 3 Meses) -->
                                            <tr v-else-if="modoActivo === 'cob_core' && vistaCobCore === 'historico'">
                                              <th class="py-1.5 px-3 text-left font-sans">
                                                <div class="flex items-center gap-2.5">
                                                  <button
                                                    type="button"
                                                    @click="ordenarProductos('producto')"
                                                    class="inline-flex items-center gap-1 cursor-pointer hover:text-[#0071E3] transition-colors uppercase"
                                                  >
                                                    <span class="text-[#1D1D1F] font-bold">Producto</span>
                                                    <span v-if="sortProdCol === 'producto'" class="text-[8px] text-[#0071E3]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                  </button>
                                                  <div class="relative normal-case font-normal" @click.stop>
                                                    <input
                                                      v-model="busquedaHistorialCliente"
                                                      type="text"
                                                      placeholder="Buscar producto..."
                                                      class="apple-control-pill rounded-[7px] pl-6 pr-2 py-0.5 text-[10px] w-48 text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3] font-sans"
                                                    />
                                                    <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                                    </svg>
                                                  </div>
                                                </div>
                                              </th>
                                              <th
                                                v-for="mesObj in mesesCerradosRuta"
                                                :key="mesObj.ym"
                                                class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04]"
                                                @click="ordenarProductos(`prod_mes_${mesObj.ym}`)"
                                              >
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-[#1D1D1F] font-bold">{{ mesObj.corto }} (Bs)</span>
                                                  <span v-if="sortProdCol === `prod_mes_${mesObj.ym}`" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>
                                              <th class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04]" @click="ordenarProductos('total_bs_3m')">
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-[#1D1D1F] font-bold">Total {{ mesesCerradosRuta.length || 3 }}M</span>
                                                  <span v-if="sortProdCol === 'total_bs_3m'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>
                                              <th class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04]" @click="ordenarProductos('monto_sugerido')">
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-[#1D1D1F] font-bold">Sugerido a Comprar</span>
                                                  <span v-if="sortProdCol === 'monto_sugerido'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>
                                            </tr>
                                            <!-- Headers Cobertura Pura (100% SIN compra sugerida) -->
                                            <tr v-else>
                                              <th class="py-2 px-3 text-left font-sans cursor-pointer hover:bg-black/[0.04]" @click="ordenarProductos('producto')">
                                                <div class="flex items-center gap-1.5">
                                                  <span class="text-[#1D1D1F] font-bold">Producto Comprado</span>
                                                  <span v-if="sortProdCol === 'producto'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                  <span class="text-[8px] text-[#86868B] lowercase font-normal">(clic en fila para ver facturas y fechas)</span>
                                                </div>
                                              </th>
                                              <th class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04]" @click="ordenarProductos('total_cantidad_mes_actual')">
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-[#1D1D1F] font-bold">Cantidad (u)</span>
                                                  <span v-if="sortProdCol === 'total_cantidad_mes_actual'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>
                                              <th class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04]" @click="ordenarProductos('precio_ultima_compra')">
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-[#1D1D1F] font-bold">Precio Unitario</span>
                                                  <span v-if="sortProdCol === 'precio_ultima_compra'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>
                                              <th class="py-2 px-3 text-right font-sans cursor-pointer hover:bg-black/[0.04] bg-emerald-50/40" @click="ordenarProductos('total_bs_mes_actual')">
                                                <div class="flex items-center justify-end gap-1">
                                                  <span class="text-emerald-900 font-bold">Total Facturado (Bs)</span>
                                                  <span v-if="sortProdCol === 'total_bs_mes_actual'" class="text-[8px]">{{ sortProdDir === 'asc' ? '▲' : '▼' }}</span>
                                                </div>
                                              </th>
                                            </tr>
                                          </thead>
                                          <tbody class="divide-y divide-black/[0.03] bg-white">
                                            <template v-for="(prod, pidx) in productosHistorialFiltrados(cli.cliente_id)" :key="prod.producto || prod.codigo || pidx">
                                              <!-- Fila Principal del Producto -->
                                              <tr
                                                @click="toggleProductoExpandido(prod.producto || prod.codigo)"
                                                class="hover:bg-blue-50/30 transition-colors cursor-pointer"
                                                :class="[
                                                  productoExpandidoKey === (prod.producto || prod.codigo) ? 'bg-blue-50/25' : '',
                                                  productoExpandidoKey !== null && productoExpandidoKey !== (prod.producto || prod.codigo) ? 'focus-dimmed' : ''
                                                ]"
                                              >
                                                <!-- 1. Producto -->
                                                <td class="py-2 px-3 font-sans">
                                                  <div v-if="modoActivo === 'cob_core'" class="flex items-center gap-1.5">
                                                    <button
                                                      type="button"
                                                      class="w-4 h-4 inline-flex items-center justify-center rounded hover:bg-black/10 text-[#6E6E73] transition-transform duration-150 shrink-0"
                                                      :class="productoExpandidoKey === (prod.producto || prod.codigo) ? 'rotate-90 text-[#0071E3]' : ''"
                                                      title="Ver histórico de compras que justifica la reposición"
                                                    >
                                                      <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                      </svg>
                                                    </button>
                                                    <span class="font-medium text-[#1D1D1F]">{{ prod.producto }}</span>
                                                  </div>
                                                  <div v-else class="flex items-center gap-2">
                                                    <button
                                                      type="button"
                                                      class="w-4 h-4 inline-flex items-center justify-center rounded hover:bg-black/10 text-[#6E6E73] transition-transform duration-150"
                                                      :class="productoExpandidoKey === (prod.producto || prod.codigo) ? 'rotate-90 text-[#0071E3]' : ''"
                                                      title="Ver fechas de compra"
                                                    >
                                                      <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                      </svg>
                                                    </button>
                                                    <span class="font-bold text-[#6E6E73] font-mono text-[9px]">[{{ prod.codigo }}]</span>
                                                    <span class="font-medium text-[#1D1D1F]">{{ prod.producto }}</span>
                                                    <span v-if="prod.mix_propio > 0" class="text-[8px] font-bold px-1.5 py-0.2 rounded bg-blue-100 text-[#0071E3] border border-blue-200 font-sans shadow-2xs" title="Participación en la canasta habitual del cliente">
                                                      Mix: {{ prod.mix_propio }}%
                                                    </span>
                                                    <span v-if="prod.es_core_pareto" class="text-[8px] font-bold px-1.5 py-0.2 rounded bg-purple-100 text-purple-800 border border-purple-200 font-sans shadow-2xs">
                                                      Core Pareto
                                                    </span>
                                                    <span v-if="prod.categoria" class="text-[8px] text-[#86868B] px-1 py-0.2 rounded bg-black/[0.03]">{{ prod.categoria }}</span>
                                                  </div>
                                                </td>

                                                <template v-if="modoActivo === 'cob_core' && vistaCobCore === 'clientes'">
                                                  <!-- 2. Sugerido a Comprar: monto y (cantidad u) -->
                                                  <td class="py-2 px-3 text-right">
                                                    <template v-if="(prod.monto_sugerido || 0) > 0">
                                                      <span class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(prod.monto_sugerido, 2) }}</span>
                                                      <span v-if="prod.cant_sugerida > 0" class="ml-1 text-[9.5px] font-medium text-[#6E6E73]">({{ prod.cant_sugerida }} u)</span>
                                                    </template>
                                                    <span v-else class="text-[9px] text-[#86868B] italic">-</span>
                                                  </td>

                                                  <!-- 3. Compra MTD: estado (Compró completo / Parcial / Sin compra) y monto (u) -->
                                                  <td class="py-2 px-3 text-right">
                                                    <div class="inline-flex items-center justify-end gap-2">
                                                      <span
                                                        v-if="(prod.cant_sugerida || 0) > 0 && (prod.cumple_sugerido || (prod.total_cantidad_mes_actual || 0) >= (prod.cant_sugerida || 0))"
                                                        class="inline-flex items-center gap-0.5 text-[8.5px] px-1.5 py-0.5 rounded font-sans font-bold bg-[#1D1D1F] text-white"
                                                        title="Cumplió la cantidad sugerida de este producto"
                                                      >
                                                        <svg class="w-2.5 h-2.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                                          <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                        </svg>
                                                        <span>Compró</span>
                                                      </span>
                                                      <span
                                                        v-else-if="(prod.cant_sugerida || 0) > 0 && (prod.total_cantidad_mes_actual || 0) > 0"
                                                        class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-semibold bg-black/[0.06] text-[#1D1D1F] border border-black/[0.08]"
                                                        :title="`Compró ${prod.total_cantidad_mes_actual || 0} de ${prod.cant_sugerida || 0} u sugeridas`"
                                                      >
                                                        Parcial
                                                      </span>
                                                      <span
                                                        v-else-if="(prod.cant_sugerida || 0) <= 0 && (prod.total_cantidad_mes_actual || 0) > 0"
                                                        class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-medium bg-black/[0.04] text-[#6E6E73]"
                                                        title="Producto fuera del pedido sugerido"
                                                      >
                                                        Extra
                                                      </span>
                                                      <span
                                                        v-else
                                                        class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-medium bg-black/[0.03] text-[#86868B]"
                                                      >
                                                        Sin compra
                                                      </span>
                                                      <template v-if="(prod.total_cantidad_mes_actual || 0) > 0">
                                                        <span
                                                          v-if="(prod.monto_sugerido || 0) > 0"
                                                          class="font-bold text-[#1D1D1F]"
                                                        >
                                                          Bs {{ formatNum(prod.monto_match_mtd !== undefined ? prod.monto_match_mtd : Math.min(prod.total_bs_mes_actual || 0, prod.monto_sugerido || 0), 2) }}
                                                          <span class="font-normal text-[9.5px] text-[#6E6E73]">({{ prod.cant_match_mtd !== undefined ? prod.cant_match_mtd : Math.min(prod.total_cantidad_mes_actual || 0, prod.cant_sugerida || 0) }} u)</span>
                                                        </span>
                                                        <span v-else class="text-[9.5px] text-[#86868B]">
                                                          Bs 0.00 ({{ prod.total_cantidad_mes_actual }} u)
                                                        </span>
                                                      </template>
                                                    </div>
                                                  </td>
                                                </template>
                                                <template v-else-if="modoActivo === 'cob_core' && vistaCobCore === 'historico'">
                                                  <td
                                                    v-for="mesObj in mesesCerradosRuta"
                                                    :key="mesObj.ym"
                                                    class="py-2 px-3 text-right font-mono text-[#48484A]"
                                                  >
                                                    {{ (prod.por_mes?.[mesObj.ym] || 0) > 0 ? `Bs ${formatNum(prod.por_mes[mesObj.ym], 2)}` : '-' }}
                                                  </td>
                                                  <td class="py-2 px-3 text-right">
                                                    <template v-if="(prod.total_bs_3m || 0) > 0">
                                                      <span class="font-bold text-[#1D1D1F]">Bs {{ formatNum(prod.total_bs_3m, 2) }}</span>
                                                      <span class="ml-1 text-[9.5px] text-[#6E6E73]">({{ prod.total_cantidad_3m || 0 }} u)</span>
                                                    </template>
                                                    <span v-else class="text-[9px] text-[#86868B]">-</span>
                                                  </td>
                                                  <td class="py-2 px-3 text-right">
                                                    <template v-if="(prod.monto_sugerido || 0) > 0">
                                                      <span class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(prod.monto_sugerido, 2) }}</span>
                                                      <span v-if="prod.cant_sugerida > 0" class="ml-1 text-[9.5px] font-medium text-[#6E6E73]">({{ prod.cant_sugerida }} u)</span>
                                                    </template>
                                                    <span v-else class="text-[9px] text-[#86868B] italic">-</span>
                                                  </td>
                                                </template>
                                                <template v-else>
                                                  <!-- 2. Cantidad Comprada -->
                                                  <td class="py-2 px-3 text-right font-mono font-bold text-[#1D1D1F]">
                                                    {{ (prod.total_cantidad_mes_actual || 0) > 0 ? `${prod.total_cantidad_mes_actual} u` : '0 u' }}
                                                  </td>

                                                  <!-- 3. Precio Unitario -->
                                                  <td class="py-2 px-3 text-right font-mono text-[#6E6E73]">
                                                    {{ (prod.precio_ultima_compra || 0) > 0 ? `Bs ${formatNum(prod.precio_ultima_compra, 2)}` : '-' }}
                                                  </td>

                                                  <!-- 4. Total Facturado (Bs) -->
                                                  <td class="py-2 px-3 text-right font-mono font-bold bg-emerald-50/20" :class="(prod.total_bs_mes_actual || 0) > 0 ? 'text-emerald-700' : 'text-[#86868B]'">
                                                    {{ (prod.total_bs_mes_actual || 0) > 0 ? `Bs ${formatNum(prod.total_bs_mes_actual, 2)}` : '-' }}
                                                  </td>
                                                </template>
                                              </tr>

                                              <!-- Sub-fila de Detalle Histórico / Fechas del Producto -->
                                              <tr v-if="productoExpandidoKey === (prod.producto || prod.codigo)" class="bg-[#F8F8FA]/60">
                                                <td
                                                  :colspan="modoActivo === 'cob_core' ? (vistaCobCore === 'historico' ? (3 + mesesCerradosRuta.length) : 3) : 4"
                                                  class="p-3 border-y border-black/[0.06]"
                                                >
                                                  <div v-if="modoActivo === 'cob_core'" class="space-y-2.5">
                                                    <!-- Justificación de reposición -->
                                                    <div class="px-2.5 py-1.5 rounded-[8px] border border-black/[0.07] bg-[#F5F5F7] text-[#1D1D1F] text-[10px] font-sans flex flex-wrap items-center justify-between gap-2">
                                                      <div class="font-medium text-[#48484A]">
                                                        <template v-if="(prod.total_cantidad_3m || 0) >= (Number(store.cantidadMinima) || 4)">
                                                          <span class="font-bold text-[#1D1D1F]">Reposición por hábito propio (3M):</span>
                                                          compró <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.total_cantidad_3m }} u</span> en <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.meses_distintos_3m || 1 }}</span> mes(es) (Bs <span class="font-mono font-bold text-[#1D1D1F]">{{ formatNum(prod.total_bs_3m, 2) }}</span>).
                                                        </template>
                                                        <template v-else-if="(prod.total_cantidad_3m || 0) > 0">
                                                          <span class="font-bold text-[#1D1D1F]">Reposición por historial propio (3M):</span>
                                                          compró <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.total_cantidad_3m }} u</span> en <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.meses_distintos_3m || 1 }}</span> mes(es) (Bs <span class="font-mono font-bold text-[#1D1D1F]">{{ formatNum(prod.total_bs_3m, 2) }}</span>) para completar cuota.
                                                        </template>
                                                        <template v-else-if="prod.es_core_pareto">
                                                          <span class="font-bold text-[#1D1D1F]">Sugerido por Core Pareto de la ruta:</span>
                                                          sin compras propias en los últimos 3M<template v-if="prod.pareto_ruta_info">; producto top en la ruta (<span class="font-mono font-bold text-[#1D1D1F]">{{ prod.pareto_ruta_info.clientes_count }}</span> clientes, <span class="font-mono font-bold text-[#1D1D1F]">{{ prod.pareto_ruta_info.total_cantidad }} u</span> en 3M)</template>.
                                                        </template>
                                                        <template v-else>
                                                          <span class="font-bold text-[#1D1D1F]">Compra fuera de sugerido:</span>
                                                          producto facturado en MTD sin sugerencia de reposición.
                                                        </template>
                                                      </div>
                                                      <div v-if="(prod.cant_sugerida || 0) > 0" class="font-mono text-[9.5px] font-bold text-[#1D1D1F] whitespace-nowrap">
                                                        Sugerido: {{ prod.cant_sugerida }} u × Bs {{ formatNum(prod.precio_ultima_compra, 2) }} = Bs {{ formatNum(prod.monto_sugerido, 2) }}
                                                      </div>
                                                    </div>

                                                    <!-- TABLA: Histórico de Compras (Últimos 3 Meses Cerrados) -->
                                                    <div class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden shadow-2xs">
                                                      <div class="px-2.5 py-1.5 bg-[#F8F8FA] border-b border-black/[0.06] flex items-center justify-between text-[10px]">
                                                        <div class="flex items-center gap-1.5 font-sans font-bold text-[#1D1D1F]">
                                                          <span class="w-1.5 h-1.5 rounded-full bg-[#6E6E73]"></span>
                                                          <span>Histórico de Compras (Últimos {{ mesesCerradosRuta.length || 3 }} Meses Cerrados)</span>
                                                        </div>
                                                        <span class="text-[9px] text-[#48484A] font-mono font-bold">
                                                          {{ (prod.compras_3m || []).length }} compra(s) · {{ prod.total_cantidad_3m || 0 }} u · Bs {{ formatNum(prod.total_bs_3m, 2) }}
                                                        </span>
                                                      </div>
                                                      <div class="max-h-[190px] overflow-y-auto custom-scroll">
                                                        <table class="w-full text-left text-[9px] font-mono">
                                                          <thead class="bg-[#FAFAFA] text-[#6E6E73] uppercase text-[8px] sticky top-0 border-b border-black/[0.05]">
                                                            <tr>
                                                              <th class="py-1 px-2">Fecha</th>
                                                              <th class="py-1 px-2 text-right">Cant</th>
                                                              <th class="py-1 px-2 text-right">Total Bs</th>
                                                              <th class="py-1 px-2 font-sans">Preventista</th>
                                                            </tr>
                                                          </thead>
                                                          <tbody class="divide-y divide-black/[0.02]">
                                                            <tr v-for="(it, itidx) in (prod.compras_3m || [])" :key="itidx" class="hover:bg-black/[0.02]">
                                                              <td class="py-1 px-2 font-semibold text-[#1D1D1F]">{{ it.fecha }}</td>
                                                              <td class="py-1 px-2 text-right font-semibold text-[#48484A]">{{ it.cantidad }} u</td>
                                                              <td class="py-1 px-2 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(it.monto_bs, 2) }}</td>
                                                              <td class="py-1 px-2 font-sans text-[#6E6E73] truncate max-w-[140px]">{{ it.vendedor }}</td>
                                                            </tr>
                                                            <tr v-if="!(prod.compras_3m && prod.compras_3m.length > 0)">
                                                              <td colspan="4" class="py-3 text-center text-[#86868B] font-sans">
                                                                {{ prod.es_core_pareto ? 'Sin compras propias en los últimos 3 meses cerrados (sugerido por Core Pareto de la ruta).' : 'Sin compras registradas en los últimos 3 meses cerrados.' }}
                                                              </td>
                                                            </tr>
                                                          </tbody>
                                                        </table>
                                                      </div>
                                                    </div>

                                                    <!-- TABLA: Compras Mes Actual (MTD) si existen -->
                                                    <div v-if="prod.compras_mes_actual && prod.compras_mes_actual.length > 0" class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden shadow-2xs">
                                                      <div class="px-2.5 py-1.5 bg-[#F8F8FA] border-b border-black/[0.06] flex items-center justify-between text-[10px]">
                                                        <div class="flex items-center gap-1.5 font-sans font-bold text-[#1D1D1F]">
                                                          <span class="w-1.5 h-1.5 rounded-full bg-[#1D1D1F]"></span>
                                                          <span>Compras Mes Actual (MTD)</span>
                                                        </div>
                                                        <span class="text-[9px] text-[#48484A] font-mono font-bold">
                                                          {{ prod.compras_mes_actual.length }} compra(s) · {{ prod.total_cantidad_mes_actual || 0 }} u · Bs {{ formatNum(prod.total_bs_mes_actual, 2) }}
                                                        </span>
                                                      </div>
                                                      <div class="max-h-[160px] overflow-y-auto custom-scroll">
                                                        <table class="w-full text-left text-[9px] font-mono">
                                                          <thead class="bg-[#FAFAFA] text-[#6E6E73] uppercase text-[8px] sticky top-0 border-b border-black/[0.05]">
                                                            <tr>
                                                              <th class="py-1 px-2">Fecha</th>
                                                              <th class="py-1 px-2 text-right">Cant</th>
                                                              <th class="py-1 px-2 text-right">Total Bs</th>
                                                              <th class="py-1 px-2 font-sans">Preventista</th>
                                                            </tr>
                                                          </thead>
                                                          <tbody class="divide-y divide-black/[0.02]">
                                                            <tr v-for="(it, itidx) in (prod.compras_mes_actual || [])" :key="itidx" class="hover:bg-black/[0.02]">
                                                              <td class="py-1 px-2 font-semibold text-[#1D1D1F]">{{ it.fecha }}</td>
                                                              <td class="py-1 px-2 text-right font-semibold text-[#48484A]">{{ it.cantidad }} u</td>
                                                              <td class="py-1 px-2 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(it.monto_bs, 2) }}</td>
                                                              <td class="py-1 px-2 font-sans text-[#6E6E73] truncate max-w-[140px]">{{ it.vendedor }}</td>
                                                            </tr>
                                                          </tbody>
                                                        </table>
                                                      </div>
                                                    </div>
                                                  </div>

                                                  <div v-else>
                                                    <!-- TABLA: Compras Mes Actual (MTD) -->
                                                    <div class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden shadow-2xs">
                                                      <div class="px-2.5 py-1.5 bg-emerald-50/70 border-b border-emerald-100 flex items-center justify-between text-[10px]">
                                                        <div class="flex items-center gap-1.5 font-sans font-bold text-emerald-900">
                                                          <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                                          <span>Compras Mes Actual (MTD)</span>
                                                        </div>
                                                        <span class="text-[9px] text-emerald-800 font-mono font-bold">{{ (prod.compras_mes_actual || []).length }} compra(s)</span>
                                                      </div>
                                                      <div class="max-h-[180px] overflow-y-auto custom-scroll">
                                                        <table class="w-full text-left text-[9px] font-mono">
                                                          <thead class="bg-emerald-50/30 text-emerald-900 uppercase text-[8px] sticky top-0 border-b border-emerald-100">
                                                            <tr>
                                                              <th class="py-1 px-2">Fecha</th>
                                                              <th class="py-1 px-2">Factura</th>
                                                              <th class="py-1 px-2 text-right">Cant</th>
                                                              <th class="py-1 px-2 text-right">P. Unit</th>
                                                              <th class="py-1 px-2 text-right">Total Bs</th>
                                                              <th class="py-1 px-2 font-sans">Preventista</th>
                                                            </tr>
                                                          </thead>
                                                          <tbody class="divide-y divide-black/[0.02]">
                                                            <tr v-for="(it, itidx) in (prod.compras_mes_actual || [])" :key="itidx" class="hover:bg-emerald-50/20">
                                                              <td class="py-1 px-2 font-bold text-emerald-900">{{ it.fecha }}</td>
                                                              <td class="py-1 px-2 text-[#6E6E73]">{{ it.nro_factura }}</td>
                                                              <td class="py-1 px-2 text-right font-bold text-emerald-700">{{ it.cantidad }} u</td>
                                                              <td class="py-1 px-2 text-right text-[#48484A]">Bs {{ formatNum(it.precio_unitario, 2) }}</td>
                                                              <td class="py-1 px-2 text-right font-bold text-emerald-900">Bs {{ formatNum(it.monto_bs, 2) }}</td>
                                                              <td class="py-1 px-2 font-sans text-[#6E6E73] truncate max-w-[100px]">{{ it.vendedor }}</td>
                                                            </tr>
                                                            <tr v-if="!(prod.compras_mes_actual && prod.compras_mes_actual.length > 0)">
                                                              <td colspan="6" class="py-3 text-center text-[#86868B] font-sans">Sin compras registradas en el mes actual</td>
                                                            </tr>
                                                          </tbody>
                                                        </table>
                                                      </div>
                                                    </div>
                                                  </div>
                                                </td>
                                              </tr>
                                            </template>
                                          </tbody>
                                          <!-- Pie de Tabla: TOTALES DEL CLIENTE -->
                                          <tfoot class="bg-[#F8F8FA] border-t-2 border-black/[0.08] text-[10px] font-mono font-bold">
                                            <tr v-if="modoActivo === 'cob_core' && vistaCobCore === 'clientes'">
                                              <td class="py-2 px-3 font-sans text-[#1D1D1F]">
                                                TOTAL CLIENTE ({{ productosHistorialFiltrados(cli.cliente_id).length }} productos)
                                              </td>
                                              <td class="py-2 px-3 text-right text-[#1D1D1F]">
                                                <div>Bs {{ formatNum(totalClienteSugeridoBs(cli.cliente_id), 2) }}</div>
                                                <div class="text-[9px] text-[#6E6E73] font-normal">{{ totalClienteSugeridoCant(cli.cliente_id) }} u</div>
                                              </td>
                                              <td class="py-2 px-3 text-right">
                                                <div :class="totalClienteMtdBs(cli.cliente_id) > 0 ? 'text-[#1D1D1F]' : 'text-[#86868B]'">
                                                  Bs {{ formatNum(totalClienteMtdBs(cli.cliente_id), 2) }}
                                                </div>
                                                <div class="text-[9px] text-[#6E6E73] font-normal">{{ totalClienteMtdCant(cli.cliente_id) }} u</div>
                                              </td>
                                            </tr>
                                            <tr v-else-if="modoActivo === 'cob_core' && vistaCobCore === 'historico'">
                                              <td class="py-2 px-3 font-sans text-[#1D1D1F]">
                                                TOTAL HISTÓRICO ({{ productosHistorialFiltrados(cli.cliente_id).length }} productos)
                                              </td>
                                              <td
                                                v-for="mesObj in mesesCerradosRuta"
                                                :key="mesObj.ym"
                                                class="py-2 px-3 text-right text-[#48484A]"
                                              >
                                                {{ totalProdMes(cli.cliente_id, mesObj.ym) > 0 ? `Bs ${formatNum(totalProdMes(cli.cliente_id, mesObj.ym), 2)}` : '-' }}
                                              </td>
                                              <td class="py-2 px-3 text-right text-[#1D1D1F]">
                                                <div>Bs {{ formatNum(totalCliente3mBs(cli.cliente_id), 2) }}</div>
                                                <div class="text-[9px] text-[#86868B] font-normal">{{ totalCliente3mCant(cli.cliente_id) }} u</div>
                                              </td>
                                              <td class="py-2 px-3 text-right text-[#1D1D1F]">
                                                <div>Bs {{ formatNum(totalClienteSugeridoBs(cli.cliente_id), 2) }}</div>
                                                <div class="text-[9px] text-[#6E6E73] font-normal">{{ totalClienteSugeridoCant(cli.cliente_id) }} u</div>
                                              </td>
                                            </tr>
                                            <tr v-else>
                                              <td class="py-2 px-3 font-sans text-[#1D1D1F]">
                                                TOTAL COMPRADO ({{ productosHistorialFiltrados(cli.cliente_id).length }} SKUs)
                                              </td>
                                              <td class="py-2 px-3 text-right font-mono font-bold text-[#1D1D1F]">
                                                {{ totalClienteMtdCant(cli.cliente_id) }} u
                                              </td>
                                              <td class="py-2 px-3 text-right font-mono text-[#86868B]">
                                                -
                                              </td>
                                              <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700 bg-emerald-50/30">
                                                Bs {{ formatNum(totalClienteMtdBs(cli.cliente_id), 2) }}
                                              </td>
                                            </tr>
                                          </tfoot>
                                        </table>
                                        <div v-if="productosHistorialFiltrados(cli.cliente_id).length === 0" class="text-center py-6 text-[11px] text-[#86868B] font-sans">
                                          {{ modoActivo === 'cob_core' ? 'No se encontraron productos registrados para este cliente.' : 'El cliente no registra compras facturadas en el período seleccionado.' }}
                                        </div>
                                      </div>
                                    </template>
                                  </div>
                                </td>
                              </tr>
                                </template>
                              </template>
                            </template>
                          </tbody>
                          <tfoot v-if="modoActivo === 'cob_core' && vistaCobCore === 'clientes'" class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-20 font-mono tabular-nums border-t border-black/[0.08]">
                            <tr>
                              <td colspan="5" class="py-1.5 px-2.5 text-left text-[10px] text-[#6E6E73] font-sans">
                                TOTAL RUTA {{ r.ruta }} ({{ carteraClientes.length }} Clientes)
                              </td>
                              <td class="py-1.5 px-2.5 text-right font-mono font-bold text-[#1D1D1F]">
                                Bs {{ formatNum(totales3mRuta.total_sugerido || totalSugeridoCartera, 2) }}
                              </td>
                              <td class="py-1.5 px-2.5 text-right font-mono font-bold text-[#1D1D1F]">
                                Bs {{ formatNum(totalVentaCartera, 2) }}
                              </td>
                              <td class="py-1.5 px-2.5 text-right font-mono font-bold text-[#1D1D1F]">
                                {{ formatNum(pctAvanceTotalRutaSugerido, 2) }}%
                              </td>
                            </tr>
                          </tfoot>
                          <tfoot v-else-if="modoActivo === 'cob_core' && vistaCobCore === 'historico'" class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-20 font-mono tabular-nums border-t border-black/[0.08]">
                            <tr>
                              <td colspan="5" class="py-1.5 px-2.5 text-left text-[10px] text-[#6E6E73] font-sans">
                                TOTAL HISTÓRICO RUTA {{ r.ruta }} ({{ carteraClientes.length }} Clientes)
                              </td>
                              <td
                                v-for="mesObj in mesesCerradosRuta"
                                :key="mesObj.ym"
                                class="py-1.5 px-2.5 text-right font-mono text-[#48484A]"
                              >
                                {{ (totales3mRuta.meses_bs?.[mesObj.ym] || 0) > 0 ? `Bs ${formatNum(totales3mRuta.meses_bs[mesObj.ym], 2)}` : '-' }}
                              </td>
                              <td class="py-1.5 px-2.5 text-right font-mono font-bold text-[#1D1D1F]">
                                Bs {{ formatNum(totales3mRuta.total_3m || 0, 2) }}
                              </td>
                              <td class="py-1.5 px-2.5 text-right font-mono font-bold text-[#48484A]">
                                100.0%
                              </td>
                              <td class="py-1.5 px-2.5 text-right font-mono font-bold text-[#1D1D1F]">
                                Bs {{ formatNum(totales3mRuta.total_sugerido || totalSugeridoCartera, 2) }}
                              </td>
                            </tr>
                          </tfoot>
                          <tfoot v-else-if="esCobertura" class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-20 font-mono tabular-nums border-t border-black/[0.08]">
                            <tr>
                              <td colspan="5" class="py-2 px-2.5 text-left text-[10px] text-[#6E6E73] font-sans">
                                TOTAL CARTERA RUTA {{ r.ruta }} ({{ gruposDiaClientesRuta.length }} días)
                              </td>
                              <td class="py-2 px-2.5 text-center font-mono font-bold text-[#1D1D1F]">
                                {{ totalesCoberturaDia.padron }}
                              </td>
                              <td class="py-2 px-2.5 text-center font-mono font-bold text-emerald-700">
                                {{ totalesCoberturaDia.cubiertos }}
                              </td>
                              <td class="py-2 px-2.5 text-center font-mono font-bold text-amber-700">
                                {{ totalesCoberturaDia.bajo_umbral }}
                              </td>
                              <td class="py-2 px-2.5 text-center font-mono font-bold text-rose-700">
                                {{ totalesCoberturaDia.sin_compra }}
                              </td>
                              <td class="py-2 px-2.5 text-right font-mono font-bold" :class="colorPct(totalesCoberturaDia.pct_avance)">
                                {{ formatPct(totalesCoberturaDia.pct_avance) }}
                              </td>
                            </tr>
                          </tfoot>
                          <tfoot v-else class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-20 font-mono tabular-nums border-t border-black/[0.08]">
                            <tr>
                              <td colspan="5" class="py-2 px-2.5 text-left text-[10px] text-[#6E6E73] font-sans">
                                {{ (esModoVendedorActivo && esVolumenKpi) ? `TOTAL VENDEDOR ${r.vendedor}` : `TOTAL VENTAS RUTA ${r.ruta}` }} ({{ gruposDiaClientesRuta.length }} días · {{ clientesRutaFiltrados.length }} Clientes)
                              </td>
                              <td class="py-2 px-2.5 text-right font-mono font-bold text-emerald-700">
                                Bs {{ formatNum(totalVentaClientesFiltrados, 2) }}
                              </td>
                              <td class="py-2 px-2.5 text-right font-mono font-bold text-[#0071E3]">
                                {{ formatPct(totalPctClientesFiltrados) }}
                              </td>
                            </tr>
                          </tfoot>
                        </table>
                      </div>

                      <!-- Estado vacío para clientes -->
                      <div
                        v-else-if="modoDetalleRuta === 'clientes' && clientesRutaFiltrados.length === 0"
                        class="py-8 text-center text-[11px] text-[#86868B] bg-white rounded-[8px] border border-black/[0.06] font-medium"
                      >
                        No se encontraron clientes para los filtros aplicados.
                      </div>

                      <!-- TABLA C: DESGLOSE POR PRODUCTO (Volumen General) -> Nivel 2: Switch Por Cliente / Por Fecha -> Nivel 3 -->
                      <div
                        v-else-if="modoDetalleRuta === 'productos' && productosVolumenOrdenados.length > 0"
                        class="overflow-y-auto custom-scroll border border-black/[0.06] rounded-[8px] max-h-[450px]"
                      >
                        <table class="w-full text-left border-collapse text-[10px]">
                          <thead class="bg-[#F8F8FA] text-[#6E6E73] font-bold uppercase sticky top-0 z-10 text-[9px] tracking-wider border-b border-black/[0.06]">
                            <tr>
                              <th class="py-1.5 px-2.5 w-12 text-center">#</th>
                              <th
                                class="py-1.5 px-2.5 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortProductosVolCol === 'producto' ? 'text-[#0071E3]' : ''"
                                @click="ordenarProductosVolumen('producto')"
                                title="Ordenar por Producto"
                              >
                                <div class="flex items-center gap-1">
                                  <span>Producto</span>
                                  <span v-if="sortProductosVolCol === 'producto'" class="text-[10px]">{{ sortProductosVolDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-center w-24 cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortProductosVolCol === 'total_clientes' ? 'text-[#0071E3]' : ''"
                                @click="ordenarProductosVolumen('total_clientes')"
                                title="Ordenar por Clientes"
                              >
                                <div class="flex items-center justify-center gap-1">
                                  <span>Clientes</span>
                                  <span v-if="sortProductosVolCol === 'total_clientes'" class="text-[10px]">{{ sortProductosVolDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortProductosVolCol === 'cantidad' ? 'text-[#0071E3]' : ''"
                                @click="ordenarProductosVolumen('cantidad')"
                                title="Ordenar por Cantidad"
                              >
                                <div class="flex items-center justify-end gap-1">
                                  <span>Cant (u)</span>
                                  <span v-if="sortProductosVolCol === 'cantidad'" class="text-[10px]">{{ sortProductosVolDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortProductosVolCol === 'precio_unitario' ? 'text-[#0071E3]' : ''"
                                @click="ordenarProductosVolumen('precio_unitario')"
                                title="Ordenar por Precio Unitario Promedio"
                              >
                                <div class="flex items-center justify-end gap-1">
                                  <span>P. Unit</span>
                                  <span v-if="sortProductosVolCol === 'precio_unitario'" class="text-[10px]">{{ sortProductosVolDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-right w-28 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortProductosVolCol === 'monto_bs' ? 'text-[#0071E3]' : ''"
                                @click="ordenarProductosVolumen('monto_bs')"
                                title="Ordenar por Monto Bs"
                              >
                                <div class="flex items-center justify-end gap-1">
                                  <span>Monto Bs</span>
                                  <span v-if="sortProductosVolCol === 'monto_bs'" class="text-[10px]">{{ sortProductosVolDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                              <th
                                class="py-1.5 px-2.5 text-right w-24 font-mono cursor-pointer hover:bg-black/[0.04] transition-colors"
                                :class="sortProductosVolCol === 'pct_ruta' ? 'text-[#0071E3]' : ''"
                                @click="ordenarProductosVolumen('pct_ruta')"
                                title="Ordenar por % Aporte"
                              >
                                <div class="flex items-center justify-end gap-1">
                                  <span>% Aporte</span>
                                  <span v-if="sortProductosVolCol === 'pct_ruta'" class="text-[10px]">{{ sortProductosVolDir === 'asc' ? '▲' : '▼' }}</span>
                                </div>
                              </th>
                            </tr>
                          </thead>
                          <tbody class="divide-y divide-black/[0.03] bg-white font-mono tabular-nums">
                            <template v-for="(pVol, pvIdx) in productosVolumenOrdenados" :key="pVol.producto_key">
                              <tr
                                @click="toggleProductoVolumenExpandido(pVol.producto_key)"
                                class="hover:bg-blue-50/30 transition-colors cursor-pointer"
                                :class="[
                                  productoVolExpandidoKey === pVol.producto_key ? 'bg-blue-50/25' : '',
                                  productoVolExpandidoKey !== null && productoVolExpandidoKey !== pVol.producto_key ? 'focus-dimmed' : ''
                                ]"
                              >
                                <td class="py-1.5 px-2.5 text-center text-[#86868B] whitespace-nowrap">
                                  <span
                                    class="inline-flex items-center justify-center w-4 h-4 mr-1 rounded text-[#6E6E73] transition-transform duration-200"
                                    :class="productoVolExpandidoKey === pVol.producto_key ? 'rotate-90 text-[#0071E3]' : ''"
                                  >
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                  </span>
                                  <span>{{ pvIdx + 1 }}</span>
                                </td>
                                <td class="py-1.5 px-2.5 font-sans">
                                  <span class="font-mono font-bold text-[#6E6E73] text-[9px] mr-1">[{{ pVol.codigo }}]</span>
                                  <span class="font-medium text-[#1D1D1F]">{{ pVol.producto }}</span>
                                </td>
                                <td class="py-1.5 px-2.5 text-center font-bold text-[#1D1D1F]">{{ pVol.total_clientes }} cli</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F]">{{ pVol.cantidad }} u</td>
                                <td class="py-1.5 px-2.5 text-right text-[#6E6E73]">{{ pVol.precio_unitario > 0 ? `Bs ${formatNum(pVol.precio_unitario, 2)}` : '-' }}</td>
                                <td class="py-1.5 px-2.5 text-right font-bold text-[#1D1D1F]">Bs {{ formatNum(pVol.monto_bs, 2) }}</td>
                                <td class="py-1.5 px-2.5 text-right text-[#6E6E73]">{{ formatPct(pVol.pct_ruta) }}</td>
                              </tr>
                              <!-- Nivel 2 dentro de Producto: Switch Por Cliente / Por Fecha + Nivel 3 -->
                              <tr v-if="productoVolExpandidoKey === pVol.producto_key" class="bg-blue-50/20">
                                <td colspan="7" class="p-2.5 border-y border-black/[0.05]">
                                  <div class="apple-glass-card rounded-[10px] p-2.5 space-y-2 bg-white/95 border border-black/[0.06] shadow-sm">
                                    <!-- Barra Nivel 2: Switch Por Cliente / Por Fecha + Buscador -->
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                      <div class="inline-flex apple-control-pill p-0.5 rounded-[8px] text-[10px] font-sans">
                                        <button
                                          type="button"
                                          @click="modoSubProdVolumen = 'clientes'; subProdExpandidoKey = null"
                                          class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold"
                                          :class="modoSubProdVolumen === 'clientes' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                                        >
                                          Por Cliente
                                        </button>
                                        <button
                                          type="button"
                                          @click="modoSubProdVolumen = 'fechas'; subProdExpandidoKey = null"
                                          class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer font-bold"
                                          :class="modoSubProdVolumen === 'fechas' ? 'glass-active-pill text-[#0071E3] shadow-xs' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                                        >
                                          Por Fecha
                                        </button>
                                      </div>

                                      <div class="relative">
                                        <input
                                          v-model="busquedaSubProdVolumen"
                                          type="text"
                                          :placeholder="modoSubProdVolumen === 'clientes' ? 'Buscar cliente...' : 'Buscar fecha o factura...'"
                                          class="apple-control-pill rounded-[8px] pl-6 pr-2.5 py-1 text-[10px] w-48 text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3] font-sans"
                                        />
                                        <svg class="w-3 h-3 text-[#86868B] absolute left-2 top-1.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                      </div>
                                    </div>

                                    <!-- Nivel 2A: Por Cliente dentro de Producto -> Nivel 3: Fechas -->
                                    <div v-if="modoSubProdVolumen === 'clientes'" class="overflow-x-auto custom-scroll border border-black/[0.06] rounded-[8px] max-h-[300px]">
                                      <table class="w-full text-left border-collapse text-[10px] font-mono">
                                        <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[8.5px] tracking-wider sticky top-0 z-10 border-b border-black/[0.06]">
                                          <tr>
                                            <th class="py-1.5 px-2.5 w-10 text-center">#</th>
                                            <th class="py-1.5 px-2.5 w-20">ID</th>
                                            <th class="py-1.5 px-2.5 font-sans">Cliente</th>
                                            <th class="py-1.5 px-2 text-center w-12">Foto</th>
                                            <th class="py-1.5 px-2.5 font-sans w-24">Día</th>
                                            <th class="py-1.5 px-2.5 text-right w-20">Cant (u)</th>
                                            <th class="py-1.5 px-2.5 text-right w-28">Monto Bs</th>
                                            <th class="py-1.5 px-2.5 text-right w-20">% Prod</th>
                                          </tr>
                                        </thead>
                                        <tbody class="divide-y divide-black/[0.03] bg-white">
                                          <template v-for="(cProd, cpIdx) in clientesPorProductoVolumen(pVol.producto_key)" :key="cProd.cliente_id">
                                            <tr
                                              @click="toggleSubProdExpandido(`c:${cProd.cliente_id}`)"
                                              class="hover:bg-blue-50/30 transition-colors cursor-pointer"
                                              :class="[
                                                subProdExpandidoKey === `c:${cProd.cliente_id}` ? 'bg-blue-50/25' : '',
                                                subProdExpandidoKey !== null && subProdExpandidoKey !== `c:${cProd.cliente_id}` ? 'focus-dimmed' : ''
                                              ]"
                                            >
                                              <td class="py-1.5 px-2.5 text-center text-[#86868B] whitespace-nowrap">
                                                <span
                                                  class="w-3.5 h-3.5 inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 mr-0.5"
                                                  :class="subProdExpandidoKey === `c:${cProd.cliente_id}` ? 'rotate-90 text-[#0071E3]' : ''"
                                                >
                                                  <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                  </svg>
                                                </span>
                                                <span>{{ cpIdx + 1 }}</span>
                                              </td>
                                              <td class="py-1.5 px-2.5 font-bold text-[#6E6E73]">{{ cProd.cliente_id }}</td>
                                              <td class="py-1.5 px-2.5 font-sans font-medium text-[#1D1D1F]">{{ cProd.cliente }}</td>
                                              <td class="py-1 px-2 text-center whitespace-nowrap" @click.stop>
                                                <button
                                                  v-if="cProd.foto_pdv"
                                                  type="button"
                                                  @click.stop="abrirModalFotos(cProd)"
                                                  class="rounded-md overflow-hidden border border-black/10 hover:border-[#0071E3] inline-flex items-center justify-center p-0.5 cursor-pointer bg-slate-100"
                                                  title="Ver fotografía del PDV"
                                                >
                                                  <img :src="cProd.foto_pdv" :alt="'PDV ' + cProd.cliente" class="w-6 h-6 object-cover rounded" loading="lazy" />
                                                </button>
                                                <button
                                                  v-else
                                                  type="button"
                                                  @click.stop="abrirModalFotos(cProd)"
                                                  class="w-6 h-6 rounded-md bg-black/[0.03] border border-black/[0.06] inline-flex items-center justify-center text-[#86868B] hover:text-[#0071E3] cursor-pointer"
                                                  title="Consultar historial de visitas"
                                                >
                                                  <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                                                  </svg>
                                                </button>
                                              </td>
                                              <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ cProd.dia_visita || 'Sin Día' }}</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ cProd.cantidad }} u</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(cProd.monto_bs, 2) }}</td>
                                              <td class="py-1.5 px-2.5 text-right text-[#6E6E73]">{{ formatPct(cProd.pct_producto) }}</td>
                                            </tr>
                                            <!-- Nivel 3: Fechas en que este Cliente compró este Producto -->
                                            <tr v-if="subProdExpandidoKey === `c:${cProd.cliente_id}`" class="bg-[#F8F8FA]/70">
                                              <td colspan="8" class="p-2 border-y border-black/[0.05]">
                                                <div class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden">
                                                  <table class="w-full text-left text-[9.5px] font-mono">
                                                    <thead class="bg-[#FAFAFA] text-[#86868B] uppercase text-[8.5px] border-b border-black/[0.04]">
                                                      <tr>
                                                        <th class="py-1.5 px-2.5">Fecha</th>
                                                        <th class="py-1.5 px-2.5 font-sans">Día Semana</th>
                                                        <th class="py-1.5 px-2.5">Factura</th>
                                                        <th class="py-1.5 px-2.5 text-right">Cant</th>
                                                        <th class="py-1.5 px-2.5 text-right">P. Unit</th>
                                                        <th class="py-1.5 px-2.5 text-right">Total Bs</th>
                                                      </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-black/[0.02]">
                                                      <tr v-for="(fIt, fItIdx) in cProd.fechas" :key="fItIdx" class="hover:bg-blue-50/20">
                                                        <td class="py-1.5 px-2.5 font-bold text-[#1D1D1F]">{{ fIt.fecha }}</td>
                                                        <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ fIt.dia_semana }}</td>
                                                        <td class="py-1.5 px-2.5 text-[#6E6E73]">{{ fIt.nro_factura }}</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ fIt.cantidad }} u</td>
                                                        <td class="py-1.5 px-2.5 text-right text-[#6E6E73]">{{ fIt.precio_unitario > 0 ? `Bs ${formatNum(fIt.precio_unitario, 2)}` : '-' }}</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(fIt.monto_bs, 2) }}</td>
                                                      </tr>
                                                    </tbody>
                                                  </table>
                                                </div>
                                              </td>
                                            </tr>
                                          </template>
                                        </tbody>
                                      </table>
                                    </div>

                                    <!-- Nivel 2B: Por Fecha dentro de Producto -> Nivel 3: Clientes -->
                                    <div v-else class="overflow-x-auto custom-scroll border border-black/[0.06] rounded-[8px] max-h-[300px]">
                                      <table class="w-full text-left border-collapse text-[10px] font-mono">
                                        <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[8.5px] tracking-wider sticky top-0 z-10 border-b border-black/[0.06]">
                                          <tr>
                                            <th class="py-1.5 px-2.5 w-10 text-center">#</th>
                                            <th class="py-1.5 px-2.5 w-28">Fecha</th>
                                            <th class="py-1.5 px-2.5 font-sans w-24">Día Semana</th>
                                            <th class="py-1.5 px-2.5">Factura(s)</th>
                                            <th class="py-1.5 px-2.5 text-center w-20">Clientes</th>
                                            <th class="py-1.5 px-2.5 text-right w-20">Cant (u)</th>
                                            <th class="py-1.5 px-2.5 text-right w-28">Monto Bs</th>
                                          </tr>
                                        </thead>
                                        <tbody class="divide-y divide-black/[0.03] bg-white">
                                          <template v-for="(fProd, fpIdx) in fechasPorProductoVolumen(pVol.producto_key)" :key="fProd.fecha">
                                            <tr
                                              @click="toggleSubProdExpandido(`f:${fProd.fecha}`)"
                                              class="hover:bg-blue-50/30 transition-colors cursor-pointer"
                                              :class="[
                                                subProdExpandidoKey === `f:${fProd.fecha}` ? 'bg-blue-50/25' : '',
                                                subProdExpandidoKey !== null && subProdExpandidoKey !== `f:${fProd.fecha}` ? 'focus-dimmed' : ''
                                              ]"
                                            >
                                              <td class="py-1.5 px-2.5 text-center text-[#86868B] whitespace-nowrap">
                                                <span
                                                  class="w-3.5 h-3.5 inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 mr-0.5"
                                                  :class="subProdExpandidoKey === `f:${fProd.fecha}` ? 'rotate-90 text-[#0071E3]' : ''"
                                                >
                                                  <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                  </svg>
                                                </span>
                                                <span>{{ fpIdx + 1 }}</span>
                                              </td>
                                              <td class="py-1.5 px-2.5 font-bold text-[#1D1D1F]">{{ fProd.fecha }}</td>
                                              <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ fProd.dia_semana }}</td>
                                              <td class="py-1.5 px-2.5 text-[#6E6E73]">{{ fProd.facturas || 'S/F' }}</td>
                                              <td class="py-1.5 px-2.5 text-center font-bold text-[#1D1D1F]">{{ fProd.total_clientes }} cli</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ fProd.cantidad }} u</td>
                                              <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(fProd.monto_bs, 2) }}</td>
                                            </tr>
                                            <!-- Nivel 3: Clientes que compraron este Producto en esta Fecha -->
                                            <tr v-if="subProdExpandidoKey === `f:${fProd.fecha}`" class="bg-[#F8F8FA]/70">
                                              <td colspan="7" class="p-2 border-y border-black/[0.05]">
                                                <div class="bg-white rounded-[8px] border border-black/[0.06] overflow-hidden">
                                                  <table class="w-full text-left text-[9.5px] font-mono">
                                                    <thead class="bg-[#FAFAFA] text-[#86868B] uppercase text-[8.5px] border-b border-black/[0.04]">
                                                      <tr>
                                                        <th class="py-1.5 px-2.5 w-20">ID</th>
                                                        <th class="py-1.5 px-2.5 font-sans">Cliente</th>
                                                        <th class="py-1.5 px-2.5 font-sans w-24">Día</th>
                                                        <th class="py-1.5 px-2.5">Factura</th>
                                                        <th class="py-1.5 px-2.5 text-right">Cant</th>
                                                        <th class="py-1.5 px-2.5 text-right">Total Bs</th>
                                                      </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-black/[0.02]">
                                                      <tr v-for="(cIt, cItIdx) in fProd.clientes" :key="cItIdx" class="hover:bg-blue-50/20">
                                                        <td class="py-1.5 px-2.5 font-bold text-[#6E6E73]">{{ cIt.cliente_id }}</td>
                                                        <td class="py-1.5 px-2.5 font-sans font-medium text-[#1D1D1F]">{{ cIt.cliente }}</td>
                                                        <td class="py-1.5 px-2.5 font-sans text-[#6E6E73]">{{ cIt.dia_visita || 'Sin Día' }}</td>
                                                        <td class="py-1.5 px-2.5 text-[#6E6E73]">{{ cIt.nro_factura }}</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-[#0071E3]">{{ cIt.cantidad }} u</td>
                                                        <td class="py-1.5 px-2.5 text-right font-bold text-emerald-700">Bs {{ formatNum(cIt.monto_bs, 2) }}</td>
                                                      </tr>
                                                    </tbody>
                                                  </table>
                                                </div>
                                              </td>
                                            </tr>
                                          </template>
                                        </tbody>
                                      </table>
                                    </div>
                                  </div>
                                </td>
                              </tr>
                            </template>
                          </tbody>
                          <tfoot class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-20 font-mono tabular-nums border-t border-black/[0.08]">
                            <tr>
                              <td colspan="3" class="py-2 px-2.5 text-left text-[10px] text-[#6E6E73] font-sans">
                                TOTAL ({{ productosVolumenOrdenados.length }} Productos)
                              </td>
                              <td class="py-2 px-2.5 text-right text-[#1D1D1F]">
                                {{ totalCantidadProductosVolumen }} u
                              </td>
                              <td class="py-2 px-2.5 text-right text-[#86868B]">-</td>
                              <td class="py-2 px-2.5 text-right text-emerald-700">
                                Bs {{ formatNum(totalVentaProductosVolumen, 2) }}
                              </td>
                              <td class="py-2 px-2.5 text-right text-[#0071E3]">
                                100.0%
                              </td>
                            </tr>
                          </tfoot>
                        </table>
                      </div>

                      <!-- Estado vacío para productos -->
                      <div
                        v-else-if="modoDetalleRuta === 'productos' && productosVolumenOrdenados.length === 0"
                        class="py-8 text-center text-[11px] text-[#86868B] bg-white rounded-[8px] border border-black/[0.06] font-medium"
                      >
                        No se encontraron productos facturados para los filtros aplicados.
                      </div>
                    </div>
                  </td>
                </tr>
              </template>
            </tbody>

            <!-- Totales Fijos Monográfico -->
            <tfoot v-if="totalesKpi" class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-30 font-mono tabular-nums shadow-[inset_0_1px_0_rgba(0,0,0,0.08)]">
              <tr>
                <td class="py-2.5 px-3 text-center text-[10px] text-[#6E6E73] sticky bottom-0 left-0 z-40 bg-[#F8F8FA] font-sans">TOTAL</td>
                <td class="py-2.5 px-3 text-[10px] text-[#6E6E73] sticky bottom-0 left-[44px] z-40 bg-[#F8F8FA] font-sans shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)]">
                  CONSOLIDADO ({{ itemsMonograficoFiltrados.length }})
                </td>
                <template v-if="modoActivo === 'cob_core'">
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] text-[#48484A] whitespace-nowrap">{{ totalesKpi?.cartera ?? 0 }} Cli</td>
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] whitespace-nowrap">
                    <div class="text-[#1D1D1F] font-bold">{{ totalesKpi?.cobertura_minima ?? 0 }} Cli</div>
                    <div class="text-[9px] font-semibold" :class="colorPct(totalesKpi?.pct_cobertura_minima)">{{ formatPct(totalesKpi?.pct_cobertura_minima) }}</div>
                  </td>
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] whitespace-nowrap">
                    <div class="text-[#1D1D1F] font-bold">Bs {{ formatNum(totalesKpi?.total_sugerido, 2) }}</div>
                  </td>
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] whitespace-nowrap">
                    <div class="text-[#1D1D1F] font-bold">Bs {{ formatNum(totalesKpi?.objetivo_al_corte, 2) }}</div>
                    <div class="text-[9px] text-[#86868B] font-normal">Mes Bs {{ formatNum(totalesKpi?.objetivo_mes, 2) }}</div>
                  </td>
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] text-[#0071E3] font-bold whitespace-nowrap">Bs {{ formatNum(totalesKpi?.venta_acumulada, 2) }}</td>
                  <td
                    class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] font-mono font-bold text-[12px] whitespace-nowrap"
                    :class="(totalesKpi?.objetivo_al_corte || 0) > 0 ? colorPct(totalesKpi?.pct_avance_cob_core) : 'text-[#86868B] font-normal'"
                  >
                    {{ (totalesKpi?.objetivo_al_corte || 0) > 0 ? `${formatNum(totalesKpi?.pct_avance_cob_core, 2)}%` : '-' }}
                  </td>
                </template>
                <template v-else>
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatValorKpi(totalesKpi.meta) }}</td>
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatValorKpi(totalesKpi.logrado) }}</td>
                  <td
                    v-if="!esCobertura"
                    class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] font-bold text-[12px]"
                    :class="colorAvanceKpi(totalesKpi)"
                    :title="tooltipAvanceLineal(totalesKpi)"
                  >
                    {{ formatPct(totalesKpi.pct) }}
                  </td>
                  <td class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatValorKpi(totalesKpi.brecha) }}</td>
                  <td v-if="esCobertura" class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA]">
                    <div class="text-[#1D1D1F]">Bs {{ formatNum(totalesKpi.venta_apertura ?? totalesKpi.venta_cobertura, 1) }}</div>
                    <div class="text-[9px] text-[#6E6E73] font-sans font-normal">{{ formatPct(totalesKpi.pct_apertura) }}</div>
                  </td>
                  <td v-if="esCobertura" class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA]">
                    <div class="text-[#0071E3]">Bs {{ formatNum(totalesKpi.venta_repeticion, 1) }}</div>
                    <div class="text-[9px] text-[#6E6E73] font-sans font-normal">{{ formatPct(totalesKpi.pct_repeticion) }}</div>
                  </td>
                  <td
                    v-if="esCobertura"
                    class="py-2.5 px-3 text-right sticky bottom-0 z-30 bg-[#F8F8FA] font-bold text-[12px]"
                    :class="colorAvanceKpi(totalesKpi)"
                  >
                    {{ formatPct(totalesKpi.pct) }}
                  </td>
                </template>
              </tr>
            </tfoot>
          </table>
        </div>

        <!-- VISTA MÓVIL HÍBRIDA (< md): deshabilitada para mantener la vista web exacta en responsive -->
        <div v-if="false" class="md:hidden p-2 space-y-2.5 bg-[#F8F8FA]/60">
          <!-- Tarjeta Consolidada de Totales -->
          <div v-if="totalesKpi" class="rounded-[12px] bg-[#1D1D1F] text-white p-3 shadow-sm space-y-2">
            <div class="flex items-center justify-between gap-2">
              <div>
                <div class="text-[9.5px] font-bold uppercase tracking-wider text-white/60">Consolidado · {{ itemsMonograficoFiltrados.length }} Rutas</div>
                <div class="text-[12px] font-bold font-mono">{{ totalesKpi?.cartera ?? 0 }} Cli en cartera</div>
              </div>
              <div class="text-right">
                <div class="text-[9px] uppercase tracking-wider text-white/60">% Avance</div>
                <div
                  class="text-[16px] font-extrabold font-mono leading-tight"
                  :class="(totalesKpi?.objetivo_al_corte || 0) > 0 ? (Number(totalesKpi?.pct_avance_cob_core || 0) >= 80 ? 'text-emerald-400' : (Number(totalesKpi?.pct_avance_cob_core || 0) >= 50 ? 'text-amber-300' : 'text-rose-400')) : 'text-white/50'"
                >
                  {{ (totalesKpi?.objetivo_al_corte || 0) > 0 ? `${formatNum(totalesKpi?.pct_avance_cob_core, 2)}%` : '-' }}
                </div>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-2 pt-1.5 border-t border-white/10 font-mono tabular-nums text-[10.5px]">
              <div class="bg-white/5 rounded-[8px] px-2.5 py-1.5">
                <div class="text-[9px] font-sans text-white/60">Cobertura</div>
                <div class="font-bold text-white">{{ totalesKpi?.cobertura_minima ?? 0 }} Cli</div>
                <div
                  class="text-[8.5px] font-semibold"
                  :class="Number(totalesKpi?.pct_cobertura_minima || 0) >= 80 ? 'text-emerald-400' : (Number(totalesKpi?.pct_cobertura_minima || 0) >= 50 ? 'text-amber-300' : 'text-rose-400')"
                >
                  {{ formatPct(totalesKpi?.pct_cobertura_minima) }}
                </div>
              </div>
              <div class="bg-white/5 rounded-[8px] px-2.5 py-1.5">
                <div class="text-[9px] font-sans text-white/60">Compra Sugerida Mes</div>
                <div class="font-bold text-white">Bs {{ formatNum(totalesKpi?.total_sugerido, 2) }}</div>
              </div>
              <div class="bg-white/5 rounded-[8px] px-2.5 py-1.5">
                <div class="text-[9px] font-sans text-white/60">Objetivo al Día</div>
                <div class="font-bold text-white">Bs {{ formatNum(totalesKpi?.objetivo_al_corte, 2) }}</div>
                <div class="text-[8.5px] text-white/50">Mes Bs {{ formatNum(totalesKpi?.objetivo_mes, 2) }}</div>
              </div>
              <div class="bg-white/5 rounded-[8px] px-2.5 py-1.5">
                <div class="text-[9px] font-sans text-white/60">Venta Acumulada</div>
                <div class="font-bold text-sky-300">Bs {{ formatNum(totalesKpi?.venta_acumulada, 2) }}</div>
              </div>
            </div>
          </div>

          <!-- NIVEL 1 MÓVIL: Tarjetas de Ruta -->
          <div
            v-for="(r, idx) in itemsMonograficoFiltrados"
            :key="`mob-r-${r.ruta || idx}`"
            class="rounded-[12px] bg-white border border-black/[0.08] shadow-2xs overflow-hidden transition-all"
            :class="[
              isItemExpandido(r) ? 'ring-1 ring-[#0071E3]/35 border-[#0071E3]/35' : '',
              (rutaExpandida !== null || vendedorExpandido !== null) && !isItemExpandido(r) ? 'opacity-45' : ''
            ]"
          >
            <div
              @click="toggleDetalleItem(r)"
              class="p-3 space-y-2.5 cursor-pointer active:bg-black/[0.02] transition-colors"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                  <span
                    class="w-6 h-6 rounded-[7px] bg-black/[0.04] inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-200 shrink-0"
                    :class="isItemExpandido(r) ? 'rotate-90 bg-[#0071E3]/10 text-[#0071E3]' : ''"
                  >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                  </span>
                  <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                      <span class="text-[10px] font-mono font-bold text-[#86868B]">#{{ idx + 1 }}</span>
                      <span class="text-[13px] font-extrabold text-[#1D1D1F] truncate">{{ r.ruta }}</span>
                      <span class="text-[9.5px] font-mono px-1.5 py-0.5 rounded bg-black/[0.04] text-[#48484A] shrink-0">{{ r.cartera ?? 0 }} Cli</span>
                    </div>
                    <div class="text-[10.5px] text-[#6E6E73] truncate">{{ r.vendedor || 'No Asignado' }}</div>
                  </div>
                </div>
                <div class="text-right shrink-0">
                  <div
                    class="text-[14px] font-extrabold font-mono tabular-nums"
                    :class="(r.objetivo_al_corte || 0) > 0 ? colorPct(r.pct_avance_cob_core) : 'text-[#86868B] font-normal'"
                  >
                    {{ (r.objetivo_al_corte || 0) > 0 ? `${formatNum(r.pct_avance_cob_core, 2)}%` : '-' }}
                  </div>
                  <div class="text-[8.5px] uppercase tracking-wider text-[#86868B] font-semibold">% Avance</div>
                </div>
              </div>

              <div class="grid grid-cols-2 gap-1.5 font-mono tabular-nums text-[10.5px]">
                <div class="rounded-[8px] bg-[#F8F8FA] px-2.5 py-1.5 border border-black/[0.04]">
                  <div class="text-[9px] font-sans text-[#86868B]">Cobertura</div>
                  <div class="font-bold text-[#1D1D1F]">{{ r.cobertura_minima ?? 0 }} Cli</div>
                  <div class="text-[8.5px] font-semibold" :class="colorPct(r.pct_cobertura_minima)">{{ formatPct(r.pct_cobertura_minima) }}</div>
                </div>
                <div class="rounded-[8px] bg-[#F8F8FA] px-2.5 py-1.5 border border-black/[0.04]">
                  <div class="text-[9px] font-sans text-[#86868B]">Compra Sugerida Mes</div>
                  <template v-if="(r.total_sugerido || 0) > 0">
                    <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(r.total_sugerido, 2) }}</div>
                  </template>
                  <div v-else class="text-[#86868B]">-</div>
                </div>
                <div class="rounded-[8px] bg-[#F8F8FA] px-2.5 py-1.5 border border-black/[0.04]">
                  <div class="text-[9px] font-sans text-[#86868B]">Objetivo al Día</div>
                  <template v-if="(r.objetivo_mes || 0) > 0">
                    <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(r.objetivo_al_corte, 2) }}</div>
                    <div class="text-[8.5px] text-[#86868B]">Mes Bs {{ formatNum(r.objetivo_mes, 2) }}</div>
                  </template>
                  <div v-else class="text-[#86868B]">-</div>
                </div>
                <div class="rounded-[8px] bg-[#F8F8FA] px-2.5 py-1.5 border border-black/[0.04]">
                  <div class="text-[9px] font-sans text-[#86868B]">Venta Acumulada</div>
                  <div class="font-bold" :class="(r.venta_acumulada || 0) > 0 ? 'text-[#0071E3]' : 'text-[#86868B] font-normal'">
                    {{ (r.venta_acumulada || 0) > 0 ? `Bs ${formatNum(r.venta_acumulada, 2)}` : '-' }}
                  </div>
                </div>
              </div>
            </div>

            <!-- CONTENIDO EXPANDIDO NIVEL 2: Días de Visita -->
            <div v-if="isItemExpandido(r)" class="border-t border-black/[0.07] bg-[#F5F5F7]/85 p-2 space-y-2">
              <div v-if="cargandoClientes" class="space-y-2 py-2">
                <div v-for="sk in 4" :key="`mob-sk-${sk}`" class="h-14 rounded-[10px] bg-white/80 animate-pulse border border-black/[0.05]"></div>
              </div>

              <div v-else-if="errorCargaClientes" class="p-3 rounded-[10px] bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-medium">
                {{ errorCargaClientes }}
              </div>

              <div v-else-if="gruposDiaCobCore.length === 0" class="py-5 text-center text-[11px] text-[#86868B] bg-white rounded-[10px] border border-black/[0.06]">
                Sin clientes registrados para esta ruta.
              </div>

              <template v-else>
                <div
                  v-for="(g, gidx) in gruposDiaCobCore"
                  :key="`mob-dia-${g.dia}`"
                  class="rounded-[10px] bg-white border border-black/[0.08] overflow-hidden shadow-2xs transition-all"
                  :class="[
                    esDiaCobCoreExpandido(g.dia) ? 'border-l-[3px] border-l-[#0071E3]' : '',
                    hayDiaCobCoreExpandido && !esDiaCobCoreExpandido(g.dia) ? 'opacity-45' : ''
                  ]"
                >
                  <div
                    @click="toggleDiaCobCore(g.dia)"
                    class="p-2.5 space-y-2 cursor-pointer active:bg-black/[0.02]"
                  >
                    <div class="flex items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5 min-w-0">
                        <span
                          class="w-5 h-5 rounded bg-black/[0.04] inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 shrink-0"
                          :class="esDiaCobCoreExpandido(g.dia) ? 'rotate-90 text-[#0071E3] bg-[#0071E3]/10' : ''"
                        >
                          <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                          </svg>
                        </span>
                        <span class="text-[12px] font-bold text-[#1D1D1F] truncate">{{ gidx + 1 }}. {{ g.dia }}</span>
                        <span class="text-[9.5px] font-mono px-1.5 py-0.5 rounded bg-black/[0.04] text-[#48484A] shrink-0">{{ g.total_clientes }} Cli</span>
                        <span v-if="g.jornadas_mes > 0" class="text-[9px] font-mono text-[#86868B] shrink-0">{{ g.jornadas_corte }}/{{ g.jornadas_mes }}</span>
                      </div>
                      <span
                        class="text-[12.5px] font-extrabold font-mono tabular-nums shrink-0"
                        :class="g.total_objetivo_al_corte > 0 ? colorPct(g.pct_avance) : 'text-[#86868B] font-normal'"
                      >
                        {{ g.total_objetivo_al_corte > 0 ? `${formatNum(g.pct_avance, 2)}%` : '-' }}
                      </span>
                    </div>

                    <div class="grid grid-cols-2 gap-1.5 font-mono tabular-nums text-[10px]">
                      <div class="rounded-[7px] bg-[#F8F8FA] px-2 py-1">
                        <div class="text-[8.5px] font-sans text-[#86868B]">Cobertura</div>
                        <div class="font-semibold text-[#1D1D1F]">{{ g.cobertura_minima }} Cli</div>
                        <div class="text-[8px] font-semibold" :class="colorPct(g.pct_cobertura_minima)">{{ formatPct(g.pct_cobertura_minima) }}</div>
                      </div>
                      <div class="rounded-[7px] bg-[#F8F8FA] px-2 py-1">
                        <div class="text-[8.5px] font-sans text-[#86868B]">Sugerido</div>
                        <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(g.total_sugerido, 2) }}</div>
                      </div>
                      <div class="rounded-[7px] bg-[#F8F8FA] px-2 py-1">
                        <div class="text-[8.5px] font-sans text-[#86868B]">Objetivo al Día</div>
                        <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(g.total_objetivo_al_corte, 2) }}</div>
                        <div class="text-[8px] text-[#86868B]">Mes Bs {{ formatNum(g.total_objetivo, 2) }}</div>
                      </div>
                      <div class="rounded-[7px] bg-[#F8F8FA] px-2 py-1">
                        <div class="text-[8.5px] font-sans text-[#86868B]">Venta Acumulada</div>
                        <div class="font-semibold" :class="g.total_venta_acumulada > 0 ? 'text-[#0071E3]' : 'text-[#86868B]'">
                          {{ g.total_venta_acumulada > 0 ? `Bs ${formatNum(g.total_venta_acumulada, 2)}` : '-' }}
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- CONTENIDO EXPANDIDO NIVEL 3: Clientes del Día -->
                  <div v-if="esDiaCobCoreExpandido(g.dia)" class="border-t border-black/[0.07] bg-[#F8F8FA] p-2 space-y-2">
                    <div class="relative" @click.stop>
                      <input
                        v-model="busquedaClienteTexto"
                        type="text"
                        placeholder="Buscar cliente por nombre o ID..."
                        class="w-full apple-control-pill rounded-[8px] pl-7 pr-3 py-1.5 text-[11px] text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3]/40 font-sans"
                      />
                      <svg class="w-3.5 h-3.5 text-[#86868B] absolute left-2.5 top-2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                      </svg>
                    </div>

                    <div v-if="clientesDelDiaFiltrados(g).length === 0" class="py-4 text-center text-[10.5px] text-[#86868B] bg-white rounded-[8px] border border-black/[0.06]">
                      No se encontraron clientes para la búsqueda aplicada en {{ g.dia }}.
                    </div>

                    <div
                      v-for="(cli, cidx) in clientesDelDiaFiltrados(g)"
                      :key="`mob-cli-${cli.cliente_id}`"
                      class="rounded-[9px] bg-white border border-black/[0.07] overflow-hidden transition-all"
                      :class="[
                        clienteExpandidoId === cli.cliente_id ? 'ring-1 ring-[#0071E3]/30 border-[#0071E3]/30' : '',
                        clienteExpandidoId !== null && clienteExpandidoId !== cli.cliente_id ? 'opacity-45' : ''
                      ]"
                    >
                      <div
                        @click="toggleClienteAccordion(cli, r.ruta || cli.ruta || '')"
                        class="p-2.5 space-y-2 cursor-pointer active:bg-black/[0.02]"
                      >
                        <div class="flex items-start justify-between gap-2">
                          <div class="flex items-start gap-2 min-w-0">
                            <span
                              class="mt-0.5 w-4 h-4 rounded bg-black/[0.04] inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 shrink-0"
                              :class="clienteExpandidoId === cli.cliente_id ? 'rotate-90 text-[#0071E3] bg-[#0071E3]/10' : ''"
                            >
                              <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                              </svg>
                            </span>
                            <div class="min-w-0">
                              <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="text-[9.5px] font-mono font-bold text-[#86868B]">#{{ cidx + 1 }}</span>
                                <span class="text-[9.5px] font-mono font-bold text-[#6E6E73]">{{ cli.cliente_id }}</span>
                              </div>
                              <div class="text-[11.5px] font-bold text-[#1D1D1F] leading-snug break-words">{{ cli.cliente }}</div>
                            </div>
                          </div>

                          <div class="flex items-center gap-2 shrink-0">
                            <button
                              type="button"
                              @click.stop="abrirModalFotos(cli)"
                              class="relative rounded-md overflow-hidden border border-black/10 bg-slate-100 inline-flex items-center justify-center p-0.5 cursor-pointer"
                              :class="cli.foto_pdv ? 'w-8 h-8' : 'w-8 h-8 text-[#86868B]'"
                              :title="cli.foto_pdv ? `Ver fotografía del PDV (${cli.total_fotos || 1})` : 'Sin fotografía registrada'"
                            >
                              <img
                                v-if="cli.foto_pdv"
                                :src="cli.foto_pdv"
                                :alt="'PDV ' + cli.cliente"
                                class="w-full h-full object-cover rounded"
                                loading="lazy"
                              />
                              <svg v-else class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                              </svg>
                            </button>
                            <div class="text-right">
                              <div
                                class="text-[12px] font-extrabold font-mono tabular-nums"
                                :class="objetivoAlCorteCliente(cli) > 0 && (cli.venta_acumulada || 0) > 0 ? colorPct(pctAvanceClienteObjetivo(cli)) : 'text-[#86868B] font-normal'"
                              >
                                {{ objetivoAlCorteCliente(cli) > 0 && (cli.venta_acumulada || 0) > 0 ? `${formatNum(pctAvanceClienteObjetivo(cli), 1)}%` : '-' }}
                              </div>
                            </div>
                          </div>
                        </div>

                        <!-- Casillas de Visitas del Mes -->
                        <div
                          v-if="casillasVisitasMesCobCore(g.dia).length > 0"
                          class="flex items-center justify-between gap-2 pt-1 border-t border-black/[0.04]"
                          @click.stop
                        >
                          <span class="text-[9px] font-semibold uppercase tracking-wider text-[#86868B]">Visitas</span>
                          <div class="flex items-center gap-1 flex-wrap justify-end">
                            <div
                              v-for="cas in casillasVisitasMesCobCore(g.dia)"
                              :key="`mob-cas-${cli.cliente_id}-${cas.fecha}`"
                              class="inline-flex flex-col items-center gap-0.5"
                            >
                              <span class="text-[8px] font-mono font-bold" :class="cas.yaPaso ? 'text-[#0071E3]' : 'text-[#86868B]'">{{ cas.diaNum }}</span>
                              <span
                                class="inline-flex items-center justify-center w-5 h-5 rounded-[4px] border text-[9px] font-mono font-extrabold leading-none select-none"
                                :class="estadoCasillaVisitaCobCore(cli, cas).clases"
                                :title="estadoCasillaVisitaCobCore(cli, cas).tooltip"
                              >
                                {{ estadoCasillaVisitaCobCore(cli, cas).letra }}
                              </span>
                            </div>
                          </div>
                        </div>

                        <!-- Métricas del Cliente -->
                        <div class="grid grid-cols-2 gap-1.5 font-mono tabular-nums text-[10px]">
                          <div class="rounded-[6px] bg-[#F8F8FA] px-2 py-1">
                            <div class="text-[8.5px] font-sans text-[#86868B]">Cobertura</div>
                            <div class="mt-0.5 font-sans">
                              <span
                                v-if="cli.cumple_cobertura_minima"
                                class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200/80 text-[8.5px] font-bold"
                              >
                                Cubierto
                              </span>
                              <span
                                v-else-if="(cli.venta_acumulada || 0) > 0"
                                class="inline-flex items-center px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200/80 text-[8.5px] font-semibold"
                              >
                                Bajo Umbral
                              </span>
                              <span v-else class="text-[9px] text-[#86868B]">Sin compra</span>
                            </div>
                          </div>
                          <div class="rounded-[6px] bg-[#F8F8FA] px-2 py-1">
                            <div class="text-[8.5px] font-sans text-[#86868B]">Sugerido</div>
                            <template v-if="(cli.total_sugerido || 0) > 0">
                              <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(cli.total_sugerido, 2) }}</div>
                            </template>
                            <div v-else class="text-[9px] text-[#86868B] font-sans italic">Pendiente</div>
                          </div>
                          <div class="rounded-[6px] bg-[#F8F8FA] px-2 py-1">
                            <div class="text-[8.5px] font-sans text-[#86868B]">Objetivo al Día</div>
                            <template v-if="(cli.cuota_objetivo || 0) > 0">
                              <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(objetivoAlCorteCliente(cli), 2) }}</div>
                              <div class="text-[8px] text-[#86868B]">Mes Bs {{ formatNum(cli.cuota_objetivo, 2) }}</div>
                            </template>
                            <div v-else class="text-[#86868B]">-</div>
                          </div>
                          <div class="rounded-[6px] bg-[#F8F8FA] px-2 py-1">
                            <div class="text-[8.5px] font-sans text-[#86868B]">Venta Acumulada</div>
                            <div class="font-semibold" :class="(cli.venta_acumulada || 0) > 0 ? 'text-[#0071E3]' : 'text-[#86868B]'">
                              {{ (cli.venta_acumulada || 0) > 0 ? `Bs ${formatNum(cli.venta_acumulada, 2)}` : '-' }}
                            </div>
                          </div>
                        </div>
                      </div>

                      <!-- CONTENIDO EXPANDIDO NIVEL 4: Productos del Cliente -->
                      <div v-if="clienteExpandidoId === cli.cliente_id" class="border-t border-black/[0.07] bg-[#F5F5F7] p-2 space-y-2">
                        <div v-if="cargandoAccordionCliente && !detalleClienteFechasMap[cli.cliente_id]" class="space-y-1.5">
                          <div v-for="skp in 3" :key="`mob-skp-${skp}`" class="h-12 rounded-[8px] bg-white/80 animate-pulse border border-black/[0.05]"></div>
                        </div>

                        <template v-else-if="detalleClienteFechasMap[cli.cliente_id]">
                          <div
                            v-if="detalleClienteFechasMap[cli.cliente_id]?.resumen_cobertura?.estado_desarrollo === 'pendiente_desarrollo' || totalClienteSugeridoBs(cli.cliente_id) === 0"
                            class="px-2.5 py-1 rounded-[7px] bg-black/[0.05] text-[#48484A] text-[10px] font-semibold"
                          >
                            Pendiente de desarrollo (Sin hábitos consolidados)
                          </div>

                          <!-- Buscador + Leyenda 3 colores -->
                          <div class="space-y-1.5">
                            <div class="relative" @click.stop>
                              <input
                                v-model="busquedaHistorialCliente"
                                type="text"
                                placeholder="Buscar producto..."
                                class="w-full apple-control-pill rounded-[8px] pl-7 pr-3 py-1.5 text-[10.5px] text-[#1D1D1F] focus:outline-none focus:ring-1 focus:ring-[#0071E3]/40 font-sans"
                              />
                              <svg class="w-3.5 h-3.5 text-[#86868B] absolute left-2.5 top-2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                              </svg>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[9px] font-medium text-[#48484A] px-0.5">
                              <span class="inline-flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                <span class="border-b-[1.5px] border-emerald-500/60">Hábito de compra</span>
                              </span>
                              <span class="inline-flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
                                <span class="border-b-[1.5px] border-orange-500/70">Infaltable (PPA)</span>
                              </span>
                              <span class="inline-flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-[#0071E3]"></span>
                                <span class="border-b-[1.5px] border-[#0071E3]/70">Ampliación</span>
                              </span>
                            </div>
                          </div>

                          <!-- Resumen Total Cliente -->
                          <div class="grid grid-cols-3 gap-1.5 rounded-[8px] bg-white border border-black/[0.06] p-2 font-mono tabular-nums text-[9.5px]">
                            <div>
                              <div class="text-[8px] font-sans text-[#86868B] uppercase">Sugerido</div>
                              <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(totalClienteSugeridoBs(cli.cliente_id), 2) }}</div>
                              <div class="text-[8px] text-[#86868B]">{{ totalClienteSugeridoCant(cli.cliente_id) }} u</div>
                            </div>
                            <div>
                              <div class="text-[8px] font-sans text-[#86868B] uppercase">Venta MTD</div>
                              <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(totalClienteMtdBs(cli.cliente_id), 2) }}</div>
                              <div class="text-[8px] text-[#86868B]">{{ totalClienteMtdCant(cli.cliente_id) }} u</div>
                            </div>
                            <div>
                              <div class="text-[8px] font-sans text-[#86868B] uppercase">Acumulada</div>
                              <div class="font-bold text-[#0071E3]">Bs {{ formatNum(totalClienteVentaAcumuladaBs(cli.cliente_id), 2) }}</div>
                              <div class="text-[8px] text-[#0071E3]/75">{{ totalClienteVentaAcumuladaCant(cli.cliente_id) }} u</div>
                            </div>
                          </div>

                          <div v-if="productosHistorialFiltrados(cli.cliente_id).length === 0" class="py-4 text-center text-[10.5px] text-[#86868B] bg-white rounded-[8px] border border-black/[0.06]">
                            No se encontraron productos registrados para este cliente.
                          </div>

                          <!-- Tarjetas de Producto -->
                          <div
                            v-for="(prod, pidx) in productosHistorialFiltrados(cli.cliente_id)"
                            :key="`mob-prod-${prod.producto || prod.codigo || pidx}`"
                            class="rounded-[8px] bg-white border border-black/[0.07] overflow-hidden transition-all"
                            :class="[
                              tipoProductoCobCore(prod) === 'habito' ? 'border-l-[3px] border-l-emerald-500/85' : '',
                              tipoProductoCobCore(prod) === 'infaltable' ? 'border-l-[3px] border-l-orange-500/85' : '',
                              tipoProductoCobCore(prod) === 'innovacion' ? 'border-l-[3px] border-l-[#0071E3]/85' : '',
                              productoExpandidoKey !== null && productoExpandidoKey !== (prod.producto || prod.codigo) ? 'opacity-45' : ''
                            ]"
                          >
                            <div
                              @click="toggleProductoCobCore(prod)"
                              class="p-2 space-y-1.5"
                              :class="puedeExpandirProductoCobCore(prod) ? 'cursor-pointer active:bg-black/[0.02]' : 'cursor-default'"
                            >
                              <div class="flex items-start justify-between gap-2">
                                <div class="flex items-start gap-1.5 min-w-0">
                                  <span
                                    v-if="puedeExpandirProductoCobCore(prod)"
                                    class="mt-0.5 w-3.5 h-3.5 inline-flex items-center justify-center rounded text-[#6E6E73] transition-transform duration-150 shrink-0"
                                    :class="productoExpandidoKey === (prod.producto || prod.codigo) ? 'rotate-90 text-[#1D1D1F]' : ''"
                                  >
                                    <svg class="w-2.5 h-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                    </svg>
                                  </span>
                                  <span
                                    class="text-[10.5px] font-semibold text-[#1D1D1F] leading-snug break-words"
                                    :class="{
                                      'border-b-[1.5px] border-emerald-500/60 pb-0.2': tipoProductoCobCore(prod) === 'habito',
                                      'border-b-[1.5px] border-orange-500/70 pb-0.2': tipoProductoCobCore(prod) === 'infaltable',
                                      'border-b-[1.5px] border-[#0071E3]/70 pb-0.2': tipoProductoCobCore(prod) === 'innovacion',
                                    }"
                                  >
                                    {{ prod.producto }}
                                  </span>
                                </div>
                                <span
                                  class="text-[11px] font-extrabold font-mono tabular-nums shrink-0"
                                  :class="(prod.monto_sugerido || 0) > 0 && (prod.total_cantidad_mes_actual || 0) > 0 ? colorPct(pctAvanceProductoCobCore(prod)) : 'text-[#86868B] font-normal'"
                                >
                                  {{ (prod.monto_sugerido || 0) > 0 && (prod.total_cantidad_mes_actual || 0) > 0 ? `${formatNum(pctAvanceProductoCobCore(prod), 0)}%` : '-' }}
                                </span>
                              </div>

                              <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div>
                                  <span
                                    v-if="(prod.cant_sugerida || 0) > 0 && (prod.cumple_sugerido || (prod.total_cantidad_mes_actual || 0) >= (prod.cant_sugerida || 0))"
                                    class="inline-flex items-center gap-0.5 text-[8.5px] px-1.5 py-0.5 rounded font-sans font-bold bg-[#1D1D1F] text-white"
                                  >
                                    Compró
                                  </span>
                                  <span
                                    v-else-if="(prod.cant_sugerida || 0) > 0 && (prod.total_cantidad_mes_actual || 0) > 0"
                                    class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-semibold bg-black/[0.06] text-[#1D1D1F] border border-black/[0.08]"
                                  >
                                    Parcial
                                  </span>
                                  <span
                                    v-else-if="(prod.cant_sugerida || 0) <= 0 && (prod.total_cantidad_mes_actual || 0) > 0"
                                    class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-semibold bg-[#0071E3]/10 text-[#0071E3] border border-[#0071E3]/20"
                                  >
                                    Ampliación de Portafolio
                                  </span>
                                  <span
                                    v-else
                                    class="text-[8.5px] px-1.5 py-0.5 rounded font-sans font-medium bg-black/[0.03] text-[#86868B]"
                                  >
                                    Sin compra
                                  </span>
                                </div>
                              </div>

                              <div class="grid grid-cols-3 gap-1 font-mono tabular-nums text-[9.5px] pt-1 border-t border-black/[0.04]">
                                <div>
                                  <div class="text-[8px] font-sans text-[#86868B]">Sugerido</div>
                                  <template v-if="(prod.monto_sugerido || 0) > 0">
                                    <div class="font-semibold text-[#1D1D1F]">Bs {{ formatNum(prod.monto_sugerido, 2) }}</div>
                                    <div v-if="prod.cant_sugerida > 0" class="text-[8px] text-[#6E6E73]">{{ prod.cant_sugerida }} u</div>
                                  </template>
                                  <div v-else class="text-[#86868B]">-</div>
                                </div>
                                <div>
                                  <div class="text-[8px] font-sans text-[#86868B]">Venta MTD</div>
                                  <template v-if="(prod.total_cantidad_mes_actual || 0) > 0 && (prod.monto_sugerido || 0) > 0">
                                    <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(montoMatchProductoCobCore(prod), 2) }}</div>
                                    <div class="text-[8px] text-[#6E6E73]">{{ cantMatchProductoCobCore(prod) }} u</div>
                                  </template>
                                  <div v-else class="text-[#86868B]">-</div>
                                </div>
                                <div>
                                  <div class="text-[8px] font-sans text-[#86868B]">Acumulada</div>
                                  <template v-if="(prod.total_cantidad_mes_actual || 0) > 0">
                                    <div class="font-semibold text-[#0071E3]">Bs {{ formatNum(prod.total_bs_mes_actual, 2) }}</div>
                                    <div class="text-[8px] text-[#0071E3]/75">{{ prod.total_cantidad_mes_actual }} u</div>
                                  </template>
                                  <div v-else class="text-[#86868B]">-</div>
                                </div>
                              </div>
                            </div>

                            <!-- NIVEL 5 MÓVIL: Detalle Producto (Hábito -> Historial directo; Infaltable -> Motivo) -->
                            <div
                              v-if="puedeExpandirProductoCobCore(prod) && productoExpandidoKey === (prod.producto || prod.codigo)"
                              class="border-t border-black/[0.06] bg-[#F8F8FA] p-2 space-y-2 text-[10px]"
                            >
                              <div
                                v-if="tipoProductoCobCore(prod) === 'infaltable'"
                                class="p-2 rounded-[7px] bg-white border border-black/[0.06] border-l-[3px] border-l-orange-500 text-[#48484A] space-y-1"
                              >
                                <div>
                                  <span class="font-bold text-orange-600">
                                    {{ prod.pareto_ruta_info?.origen === 'PARETO_RADIO'
                                      ? `Infaltable (PPA) (Radio ${Math.round((prod.pareto_ruta_info.radio_metros || 1000) / 1000)} km · Todos canales): `
                                      : 'Infaltable (PPA) (Respaldo Ruta): ' }}
                                  </span>
                                  <template v-if="prod.pareto_ruta_info">
                                    <strong v-if="prod.pareto_ruta_info.rank" class="font-mono text-[#1D1D1F]">Top #{{ prod.pareto_ruta_info.rank }}</strong>
                                    ({{ prod.pareto_ruta_info.mes_anterior || 'mes anterior' }}), comprado por
                                    <strong class="font-mono text-[#1D1D1F]">{{ prod.pareto_ruta_info.clientes_count }}</strong>
                                    <template v-if="prod.pareto_ruta_info.origen === 'PARETO_RADIO' && prod.pareto_ruta_info.vecinos_con_compra > 0">
                                      /{{ prod.pareto_ruta_info.vecinos_con_compra }} vecinos ({{ formatPct(prod.pareto_ruta_info.pct_penetracion) }})
                                    </template>
                                    <template v-else>clientes</template>
                                    · <strong class="font-mono text-[#1D1D1F]">{{ prod.pareto_ruta_info.total_cantidad }} u</strong>.
                                  </template>
                                  <template v-else>
                                    producto del Pareto de la zona sin compras propias en el periodo evaluado.
                                  </template>
                                </div>
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                  <div v-if="(prod.cant_sugerida || 0) > 0" class="font-mono text-[9.5px] font-bold text-[#1D1D1F]">
                                    Sugerido: {{ prod.cant_sugerida }} u × Bs {{ formatNum(prod.precio_ultima_compra, 2) }} = Bs {{ formatNum(prod.monto_sugerido, 2) }}
                                  </div>
                                  <a
                                    :href="urlMapaInfaltables(cli, r.ruta || cli.ruta || '')"
                                    @click.stop
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-[6px] bg-orange-50 text-orange-700 border border-orange-200 font-bold text-[9px]"
                                  >
                                    Ver Mapa 1 km
                                  </a>
                                </div>
                              </div>

                              <div v-if="tipoProductoCobCore(prod) !== 'infaltable'" class="rounded-[7px] bg-white border border-black/[0.06] overflow-hidden">
                                <div class="px-2.5 py-1.5 bg-[#F8F8FA] border-b border-black/[0.05] flex items-center justify-between gap-2 text-[9.5px]">
                                  <span class="font-bold text-[#1D1D1F]">Histórico ({{ mesesCerradosRuta.length || 3 }}m)</span>
                                  <span class="font-mono font-bold text-[#48484A]">{{ prod.total_cantidad_3m || 0 }} u · Bs {{ formatNum(prod.total_bs_3m, 2) }}</span>
                                </div>
                                <div class="divide-y divide-black/[0.04] max-h-40 overflow-y-auto">
                                  <div
                                    v-for="(it, itidx) in (prod.compras_3m || [])"
                                    :key="`mob-h3m-${itidx}`"
                                    class="px-2.5 py-1.5 flex items-center justify-between gap-2 text-[9.5px]"
                                  >
                                    <div class="min-w-0">
                                      <div class="font-mono font-semibold text-[#1D1D1F]">{{ it.fecha }}</div>
                                      <div class="text-[8.5px] text-[#6E6E73] truncate">{{ it.vendedor }}</div>
                                    </div>
                                    <div class="text-right font-mono shrink-0">
                                      <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(it.monto_bs, 2) }}</div>
                                      <div class="text-[8.5px] text-[#6E6E73]">{{ it.cantidad }} u</div>
                                    </div>
                                  </div>
                                  <div v-if="!(prod.compras_3m && prod.compras_3m.length > 0)" class="py-2.5 text-center text-[#86868B] text-[9.5px]">
                                    Sin compras en los últimos 3 meses cerrados.
                                  </div>
                                </div>
                              </div>

                              <div v-if="prod.compras_mes_actual && prod.compras_mes_actual.length > 0" class="rounded-[7px] bg-white border border-black/[0.06] overflow-hidden">
                                <div class="px-2.5 py-1.5 bg-[#F8F8FA] border-b border-black/[0.05] flex items-center justify-between gap-2 text-[9.5px]">
                                  <span class="font-bold text-[#1D1D1F]">Compras MTD</span>
                                  <span class="font-mono font-bold text-[#48484A]">{{ prod.total_cantidad_mes_actual || 0 }} u · Bs {{ formatNum(prod.total_bs_mes_actual, 2) }}</span>
                                </div>
                                <div class="divide-y divide-black/[0.04] max-h-36 overflow-y-auto">
                                  <div
                                    v-for="(it, itidx) in (prod.compras_mes_actual || [])"
                                    :key="`mob-hmtd-${itidx}`"
                                    class="px-2.5 py-1.5 flex items-center justify-between gap-2 text-[9.5px]"
                                  >
                                    <div class="min-w-0">
                                      <div class="font-mono font-semibold text-[#1D1D1F]">{{ it.fecha }}</div>
                                      <div class="text-[8.5px] text-[#6E6E73] truncate">{{ it.vendedor }}</div>
                                    </div>
                                    <div class="text-right font-mono shrink-0">
                                      <div class="font-bold text-[#1D1D1F]">Bs {{ formatNum(it.monto_bs, 2) }}</div>
                                      <div class="text-[8.5px] text-[#6E6E73]">{{ it.cantidad }} u</div>
                                    </div>
                                  </div>
                                </div>
                              </div>
                            </div>
                          </div>
                        </template>
                      </div>
                    </div>
                  </div>
                </div>
              </template>
            </div>
          </div>
        </div>
      </section>

      <!-- ── VISTA 3: PIZARRA UNILEVER (ACUMULADO MTD) ── -->
      <section
        v-else-if="modoActivo === 'pizarra_unilever' && rutasFiltradas.length > 0"
        class="flex flex-col rounded-[16px] apple-glass-card overflow-hidden border border-white/80 shadow-[0_12px_36px_-6px_rgba(15,23,42,0.06)]"
        :class="alturaContenedorTabla"
      >
        <!-- Tabla con Scroll (idéntica en Web y Móvil) -->
        <div class="flex-1 min-h-0 overflow-auto custom-scroll relative">
          <table class="w-full text-left border-separate border-spacing-0 text-[11px]">
            <thead class="text-[#1D1D1F] font-bold text-[10px] uppercase tracking-tight">
              <tr>
                <th class="sticky top-0 left-0 z-40 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] w-10 text-center shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)]">#</th>
                <th
                  @click="toggleSortKpi('ruta')"
                  class="sticky top-0 left-10 z-40 bg-[#F8F8FA] py-2.5 px-3 border-b border-black/[0.08] min-w-[170px] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08),inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors group/th"
                  title="Ordenar por Ruta"
                >
                  <div class="flex items-center gap-1.5">
                    <span :class="sortKpiCol === 'ruta' ? 'text-[#0071E3] font-bold' : ''">Ruta / Preventista</span>
                    <svg v-if="sortKpiCol === 'ruta'" class="w-3 h-3 text-[#0071E3] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path v-if="sortKpiDir === 'desc'" stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
                      <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7" />
                    </svg>
                  </div>
                </th>
                <th
                  @click="toggleSortKpi('prom_kpi1_horario')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-2.5 border-b border-black/[0.08] text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  :class="sortKpiCol === 'prom_kpi1_horario' ? 'bg-blue-50/70' : ''"
                  title="1. Horario (10 Pts)"
                >
                  1. Horario (10p)
                </th>
                <th
                  @click="toggleSortKpi('prom_kpi2_visitas')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-2.5 border-b border-black/[0.08] text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  :class="sortKpiCol === 'prom_kpi2_visitas' ? 'bg-blue-50/70' : ''"
                  title="2. Visitas (5 Pts)"
                >
                  2. Visitas (5p)
                </th>
                <th
                  @click="toggleSortKpi('prom_kpi3_objetivo')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-2.5 border-b border-black/[0.08] text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  :class="sortKpiCol === 'prom_kpi3_objetivo' ? 'bg-blue-50/70' : ''"
                  title="3. Facturación / Objetivo (10 Pts)"
                >
                  3. Facturación (10p)
                </th>
                <th
                  @click="toggleSortKpi('prom_kpi4_efectividad')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-2.5 border-b border-black/[0.08] text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  :class="sortKpiCol === 'prom_kpi4_efectividad' ? 'bg-blue-50/70' : ''"
                  title="4. Efectividad (30 Pts)"
                >
                  4. Efectividad (30p)
                </th>
                <th
                  @click="toggleSortKpi('prom_kpi5_compra_minima')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-2.5 border-b border-black/[0.08] text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  :class="sortKpiCol === 'prom_kpi5_compra_minima' ? 'bg-blue-50/70' : ''"
                  title="5. Compra Mínima (5 Pts)"
                >
                  5. Compra Mín (5p)
                </th>
                <th
                  @click="toggleSortKpi('prom_kpi6_reposicion')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-2.5 border-b border-black/[0.08] text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  :class="sortKpiCol === 'prom_kpi6_reposicion' ? 'bg-blue-50/70' : ''"
                  title="6. Reposición (15 Pts)"
                >
                  6. Reposición (15p)
                </th>
                <th
                  class="sticky top-0 z-30 bg-amber-50/50 text-amber-800 py-2.5 px-2.5 border-b border-amber-200/70 text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)]"
                  title="7. Ampliación de Portafolio (Pendiente)"
                >
                  7. Ampliación
                </th>
                <th
                  @click="toggleSortKpi('prom_kpi8_covers')"
                  class="sticky top-0 z-30 bg-[#F8F8FA] py-2.5 px-2.5 border-b border-black/[0.08] text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-black/[0.04] transition-colors"
                  :class="sortKpiCol === 'prom_kpi8_covers' ? 'bg-blue-50/70' : ''"
                  title="8. Covers (5 Pts)"
                >
                  8. Covers (5p)
                </th>
                <th
                  @click="toggleSortKpi('total_pizarra')"
                  class="sticky top-0 z-30 bg-blue-50/70 text-[#0071E3] py-2.5 px-3 border-b border-blue-200 text-center font-mono shadow-[inset_0_-1px_0_rgba(0,0,0,0.08)] cursor-pointer hover:bg-blue-100/70 transition-colors"
                  :class="sortKpiCol === 'total_pizarra' ? 'bg-blue-100 font-bold' : ''"
                  title="Total de puntajes activos (excluye Ampliación en modo pendiente)"
                >
                  Total
                </th>
              </tr>
            </thead>
            <tbody class="divide-y divide-black/[0.04] bg-white/70 font-mono tabular-nums">
              <template v-for="(r, idx) in rutasFiltradas" :key="r.ruta">
                <!-- NIVEL 1: RUTA -->
                <tr
                  @click="toggleDetalleRuta(r.ruta)"
                  class="hover:bg-blue-50/40 transition-colors cursor-pointer group"
                  :class="[
                    rutaExpandida === r.ruta ? 'bg-[#F8F8FA]' : '',
                    rutaExpandida !== null && rutaExpandida !== r.ruta ? 'opacity-45' : ''
                  ]"
                >
                  <td
                    class="py-2 px-3 text-center font-bold text-[#86868B] text-[10px] sticky left-0 z-20 transition-colors"
                    :class="rutaExpandida === r.ruta ? 'bg-[#F8F8FA]' : 'bg-white group-hover:bg-blue-50/40'"
                  >
                    {{ idx + 1 }}
                  </td>
                  <td
                    class="py-2 px-3 font-sans sticky left-10 z-20 shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)] transition-colors"
                    :class="rutaExpandida === r.ruta ? 'bg-[#F8F8FA]' : 'bg-white group-hover:bg-blue-50/40'"
                  >
                    <div class="flex items-center gap-1.5">
                      <span
                        class="w-5 h-5 rounded hover:bg-black/[0.05] inline-flex items-center justify-center text-[#86868B] group-hover:text-[#0071E3] transition-transform shrink-0"
                        :class="rutaExpandida === r.ruta ? 'rotate-90 text-[#0071E3] font-bold' : ''"
                      >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </span>
                      <div class="min-w-0">
                        <div class="font-bold text-[#1D1D1F] group-hover:text-[#0071E3] inline-flex items-center gap-1">
                          <span>{{ r.ruta }}</span>
                          <span class="text-[9px] px-1 py-0.2 rounded bg-slate-100 text-slate-600 font-normal">{{ r.canal || 'SC' }}</span>
                        </div>
                        <div class="text-[10px] text-[#6E6E73] truncate max-w-[140px]">{{ r.vendedor || 'No Asignado' }}</div>
                      </div>
                    </div>
                  </td>
                  <!-- 1. Horario (10p) -->
                  <td class="py-2 px-2.5 text-center font-bold text-[#1D1D1F]" title="1. Horario (máx. 10p)">
                    {{ formatNum(r.prom_kpi1_horario, 1) }}
                  </td>
                  <!-- 2. Visitas (5p) -->
                  <td
                    class="py-2 px-2.5 text-center font-bold text-[#1D1D1F]"
                    :title="`2. Visitas (máx. 5p) · Web: ${formatNum(r.prom_visitados_web, 1)} · App: ${formatNum(r.prom_visitados_app, 1)} · Cobertura: ${formatPct(r.prom_cobertura_visitas_pct)}`"
                  >
                    {{ formatNum(r.prom_kpi2_visitas, 1) }}
                  </td>
                  <!-- 3. Facturación (10p) -->
                  <td
                    class="py-2 px-2.5 text-center font-bold text-[#1D1D1F]"
                    :title="`3. Facturación (máx. 10p) · Alcance: ${formatPct(r.prom_alcance_objetivo_pct)}`"
                  >
                    {{ formatNum(r.prom_kpi3_objetivo, 1) }}
                  </td>
                  <!-- 4. Efectividad (30p) -->
                  <td
                    class="py-2 px-2.5 text-center font-bold text-[#1D1D1F]"
                    :title="`4. Efectividad (máx. 30p) · Tasa: ${formatPct(r.prom_efectividad_pct)}`"
                  >
                    {{ formatNum(r.prom_kpi4_efectividad, 1) }}
                  </td>
                  <!-- 5. Compra Mínima (5p) -->
                  <td class="py-2 px-2.5 text-center font-bold text-[#1D1D1F]" title="5. Compra Mínima (máx. 5p)">
                    {{ formatNum(r.prom_kpi5_compra_minima, 1) }}
                  </td>
                  <!-- 6. Reposición (15p) -->
                  <td
                    class="py-2 px-2.5 text-center font-bold text-[#1D1D1F]"
                    :title="`6. Reposición (máx. 15p) · Tasa: ${formatPct(r.prom_reposicion_tasa_pct)}`"
                  >
                    {{ formatNum(r.prom_kpi6_reposicion, 1) }}
                  </td>
                  <!-- 7. Ampliación de Portafolio (Pendiente) -->
                  <td class="py-2 px-2.5 text-center bg-amber-50/20" title="Ampliación de Portafolio en modo pendiente">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9.5px] font-sans font-semibold bg-amber-50 text-amber-700 border border-amber-200/80">
                      Pendiente
                    </span>
                  </td>
                  <!-- 8. Covers (5p) -->
                  <td
                    class="py-2 px-2.5 text-center font-bold text-[#1D1D1F]"
                    :title="`8. Covers (máx. 5p) · Tasa: ${formatPct(r.prom_covers_tasa_pct)}`"
                  >
                    {{ formatNum(r.prom_kpi8_covers, 1) }}
                  </td>
                  <!-- Total Activo -->
                  <td class="py-2 px-3 text-center font-bold text-[12px] text-[#0071E3] bg-blue-50/25">
                    {{ formatNum(calcularTotalPizarraRuta(r), 1) }}
                  </td>
                </tr>

                <!-- NIVEL 2: DÍAS DEL MES (ALINEADOS DIRECTAMENTE CON LAS COLUMNAS DEL NIVEL 1) -->
                <template v-if="rutaExpandida === r.ruta">
                  <template v-for="(dia, didx) in r.dias" :key="`${r.ruta}-${dia.fecha}`">
                    <tr
                      @click="toggleDiaPizarra(r.ruta, dia.fecha)"
                      class="transition-colors cursor-pointer text-[10.5px] group/dia"
                      :class="[
                        diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}` ? 'bg-blue-50/50' : 'bg-[#F8FAFC] hover:bg-blue-50/35',
                        diaPizarraExpandidoKey !== null && diaPizarraExpandidoKey !== `${r.ruta}::${dia.fecha}` ? 'opacity-65' : ''
                      ]"
                    >
                      <td
                        class="py-2 px-3 text-center text-[9.5px] text-[#86868B] sticky left-0 z-20 border-l-2 border-l-[#0071E3]/60 transition-colors"
                        :class="diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}` ? 'bg-[#EFF6FF]' : 'bg-[#F8FAFC] group-hover/dia:bg-[#F0F7FF]'"
                      >
                        {{ didx + 1 }}
                      </td>
                      <td
                        class="py-2 pl-6 pr-3 font-sans sticky left-10 z-20 shadow-[2px_0_6px_-2px_rgba(0,0,0,0.06)] transition-colors"
                        :class="diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}` ? 'bg-[#EFF6FF]' : 'bg-[#F8FAFC] group-hover/dia:bg-[#F0F7FF]'"
                      >
                        <div class="flex items-center gap-1.5">
                          <span
                            class="w-4 h-4 rounded inline-flex items-center justify-center text-[#86868B] group-hover/dia:text-[#0071E3] transition-transform shrink-0"
                            :class="diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}` ? 'rotate-90 text-[#0071E3]' : ''"
                          >
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                            </svg>
                          </span>
                          <span class="font-mono font-bold text-[#1D1D1F]">{{ dia.fecha }}</span>
                          <span class="px-1.5 py-0.2 rounded bg-black/[0.05] text-[9px] font-semibold text-[#48484A]">{{ dia.dia_semana }}</span>
                        </div>
                      </td>
                      <!-- 1. Horario -->
                      <td
                        class="py-2 px-2.5 text-center font-bold"
                        :class="dia.kpi1_horario?.pts >= 10 ? 'text-emerald-700' : 'text-[#1D1D1F]'"
                      >
                        {{ formatNum(dia.kpi1_horario?.pts ?? 0, 1) }}
                      </td>
                      <!-- 2. Visitas -->
                      <td
                        class="py-2 px-2.5 text-center font-bold"
                        :class="dia.kpi2_visitas?.pts >= 5 ? 'text-emerald-700' : 'text-[#1D1D1F]'"
                      >
                        {{ formatNum(dia.kpi2_visitas?.pts ?? 0, 1) }}
                      </td>
                      <!-- 3. Facturación -->
                      <td
                        class="py-2 px-2.5 text-center font-bold"
                        :class="dia.kpi3_objetivo?.pts >= 10 ? 'text-emerald-700' : 'text-[#1D1D1F]'"
                      >
                        {{ formatNum(dia.kpi3_objetivo?.pts ?? 0, 1) }}
                      </td>
                      <!-- 4. Efectividad -->
                      <td
                        class="py-2 px-2.5 text-center font-bold"
                        :class="dia.kpi4_efectividad?.pts >= 30 ? 'text-emerald-700' : 'text-[#1D1D1F]'"
                      >
                        {{ formatNum(dia.kpi4_efectividad?.pts ?? 0, 1) }}
                      </td>
                      <!-- 5. Compra Mínima -->
                      <td
                        class="py-2 px-2.5 text-center font-bold"
                        :class="dia.kpi5_compra_minima?.pts >= 5 ? 'text-emerald-700' : 'text-[#1D1D1F]'"
                      >
                        {{ formatNum(dia.kpi5_compra_minima?.pts ?? 0, 1) }}
                      </td>
                      <!-- 6. Reposición -->
                      <td
                        class="py-2 px-2.5 text-center font-bold"
                        :class="dia.kpi6_reposicion?.pts >= 15 ? 'text-emerald-700' : 'text-[#1D1D1F]'"
                      >
                        {{ formatNum(dia.kpi6_reposicion?.pts ?? 0, 1) }}
                      </td>
                      <!-- 7. Ampliación (Pendiente) -->
                      <td class="py-2 px-2.5 text-center bg-amber-50/15">
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[9px] font-sans font-semibold bg-amber-50 text-amber-700 border border-amber-200/80">
                          Pendiente
                        </span>
                      </td>
                      <!-- 8. Covers -->
                      <td
                        class="py-2 px-2.5 text-center font-bold"
                        :class="dia.kpi8_covers?.pts >= 5 ? 'text-emerald-700' : 'text-[#1D1D1F]'"
                      >
                        {{ formatNum(dia.kpi8_covers?.pts ?? 0, 1) }}
                      </td>
                      <!-- Total del Día -->
                      <td class="py-2 px-3 text-center bg-blue-50/25 font-bold text-[11px] text-[#0071E3]">
                        {{ formatNum(calcularTotalPizarraDia(dia), 1) }}
                      </td>
                    </tr>

                    <!-- NIVEL 3: DETALLE OPERATIVO DEL DÍA -->
                    <tr v-if="diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}`" class="bg-[#F1F5F9]/75">
                      <td colspan="11" class="py-2.5 pl-8 pr-3 border-y border-black/[0.07] font-sans">
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2 text-[10.5px]">
                          <!-- 1. Horario -->
                          <div class="rounded-[10px] bg-white border border-black/[0.07] p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-[#6E6E73]">1. Horario</span>
                              <span class="font-mono font-bold text-[10.5px]" :class="dia.kpi1_horario?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">
                                {{ formatNum(dia.kpi1_horario?.pts ?? 0, 1) }} / 10p
                              </span>
                            </div>
                            <div class="font-mono text-[10px] text-[#1D1D1F] flex items-center justify-between">
                              <span class="text-[#86868B]">Web / App:</span>
                              <span>{{ dia.kpi1_horario?.hora_web || '—' }} · <span class="text-[#0071E3]">{{ dia.kpi1_horario?.hora_app || '—' }}</span></span>
                            </div>
                            <div class="font-mono text-[9.5px] flex items-center justify-between">
                              <span class="text-[#86868B]">Estado:</span>
                              <span :class="dia.kpi1_horario?.cumple ? 'text-emerald-700 font-bold' : 'text-rose-600 font-bold'">
                                {{ dia.kpi1_horario?.cumple ? 'A tiempo' : (Number(dia.kpi1_horario?.retraso || 0) > 0 ? `+${dia.kpi1_horario.retraso} min retraso` : 'Sin registro') }}
                              </span>
                            </div>
                          </div>

                          <!-- 2. Visitas -->
                          <div class="rounded-[10px] bg-white border border-black/[0.07] p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-[#6E6E73]">2. Visitas</span>
                              <span class="font-mono font-bold text-[10.5px]" :class="dia.kpi2_visitas?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">
                                {{ formatNum(dia.kpi2_visitas?.pts ?? 0, 1) }} / 5p
                              </span>
                            </div>
                            <div class="font-mono text-[10px] text-[#1D1D1F] flex items-center justify-between">
                              <span class="text-[#86868B]">Evaluados:</span>
                              <strong>{{ dia.kpi2_visitas?.visitados ?? 0 }} / {{ dia.kpi2_visitas?.cartera ?? 0 }} ({{ formatPct(dia.kpi2_visitas?.cobertura_pct) }})</strong>
                            </div>
                            <div class="font-mono text-[9.5px] text-[#6E6E73] flex items-center justify-between">
                              <span>Web: <strong>{{ dia.kpi2_visitas?.visitados_web ?? 0 }}</strong></span>
                              <span class="text-[#0071E3]">App: <strong>{{ dia.kpi2_visitas?.visitados_app ?? 0 }}</strong></span>
                            </div>
                          </div>

                          <!-- 3. Facturación -->
                          <div class="rounded-[10px] bg-white border border-black/[0.07] p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-[#6E6E73]">3. Facturación</span>
                              <span class="font-mono font-bold text-[10.5px]" :class="dia.kpi3_objetivo?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">
                                {{ formatNum(dia.kpi3_objetivo?.pts ?? 0, 1) }} / 10p
                              </span>
                            </div>
                            <div class="font-mono text-[10px] text-[#1D1D1F] flex items-center justify-between">
                              <span class="text-[#86868B]">Venta / Cuota:</span>
                              <strong>Bs {{ formatNum(dia.kpi3_objetivo?.venta_hoy, 0) }} / {{ formatNum(dia.kpi3_objetivo?.cuota_diaria, 0) }}</strong>
                            </div>
                            <div class="font-mono text-[9.5px] flex items-center justify-between">
                              <span class="text-[#86868B]">Alcance:</span>
                              <span class="font-bold" :class="colorPct(dia.kpi3_objetivo?.alcance_pct)">{{ formatPct(dia.kpi3_objetivo?.alcance_pct) }}</span>
                            </div>
                          </div>

                          <!-- 4. Efectividad -->
                          <div class="rounded-[10px] bg-white border border-black/[0.07] p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-[#6E6E73]">4. Efectividad</span>
                              <span class="font-mono font-bold text-[10.5px]" :class="dia.kpi4_efectividad?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">
                                {{ formatNum(dia.kpi4_efectividad?.pts ?? 0, 1) }} / 30p
                              </span>
                            </div>
                            <div class="font-mono text-[10px] text-[#1D1D1F] flex items-center justify-between">
                              <span class="text-[#86868B]">Compradores:</span>
                              <strong>{{ dia.kpi4_efectividad?.compradores ?? 0 }} / {{ dia.kpi4_efectividad?.cartera_plan ?? dia.kpi2_visitas?.cartera ?? 0 }} cli</strong>
                            </div>
                            <div class="font-mono text-[9.5px] flex items-center justify-between">
                              <span class="text-[#86868B]">Tasa:</span>
                              <span class="font-bold" :class="dia.kpi4_efectividad?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatPct(dia.kpi4_efectividad?.efectividad_pct) }}</span>
                            </div>
                          </div>

                          <!-- 5. Compra Mínima -->
                          <div class="rounded-[10px] bg-white border border-black/[0.07] p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-[#6E6E73]">5. Compra Mínima</span>
                              <span class="font-mono font-bold text-[10.5px]" :class="dia.kpi5_compra_minima?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">
                                {{ formatNum(dia.kpi5_compra_minima?.pts ?? 0, 1) }} / 5p
                              </span>
                            </div>
                            <div class="font-mono text-[10px] flex items-center justify-between">
                              <span class="text-[#86868B]">Estado:</span>
                              <span class="font-bold" :class="dia.kpi5_compra_minima?.cumple ? 'text-emerald-700' : 'text-rose-600'">
                                {{ dia.kpi5_compra_minima?.cumple ? 'Cumple' : 'No cumple' }}
                              </span>
                            </div>
                            <div class="font-mono text-[9.5px] text-[#6E6E73] flex items-center justify-between">
                              <span>Bajo Bs {{ formatNum(dia.kpi5_compra_minima?.monto_minimo_estandar ?? 70, 0) }}:</span>
                              <strong>{{ dia.kpi5_compra_minima?.compradores_bajo_70 ?? 0 }} / {{ dia.kpi5_compra_minima?.compradores ?? dia.kpi4_efectividad?.compradores ?? 0 }}</strong>
                            </div>
                          </div>

                          <!-- 6. Reposición -->
                          <div class="rounded-[10px] bg-white border border-black/[0.07] p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-[#6E6E73]">6. Reposición</span>
                              <span class="font-mono font-bold text-[10.5px]" :class="dia.kpi6_reposicion?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">
                                {{ formatNum(dia.kpi6_reposicion?.pts ?? 0, 1) }} / 15p
                              </span>
                            </div>
                            <div class="font-mono text-[10px] text-[#1D1D1F] flex items-center justify-between">
                              <span class="text-[#86868B]">Tasa match:</span>
                              <strong>{{ formatPct(dia.kpi6_reposicion?.tasa_pct) }}</strong>
                            </div>
                            <div class="font-mono text-[9.5px] text-[#6E6E73] flex items-center justify-between">
                              <span>SKUs match:</span>
                              <strong>{{ dia.kpi6_reposicion?.skus_match ?? 0 }} / {{ dia.kpi6_reposicion?.skus_esperados ?? 0 }}</strong>
                            </div>
                          </div>

                          <!-- 7. Ampliación de Portafolio (Pendiente) -->
                          <div class="rounded-[10px] bg-amber-50/40 border border-amber-200/70 p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-amber-800">7. Ampliación</span>
                              <span class="inline-flex items-center px-1.5 py-0.2 rounded-full text-[8.5px] font-semibold bg-amber-100 text-amber-800">
                                Pendiente
                              </span>
                            </div>
                            <div class="text-[9.5px] text-amber-800/80 leading-snug">
                              Módulo en modo pendiente. No se incluye en el total activo.
                            </div>
                          </div>

                          <!-- 8. Covers -->
                          <div class="rounded-[10px] bg-white border border-black/[0.07] p-2.5 space-y-1 shadow-2xs">
                            <div class="flex items-center justify-between gap-1">
                              <span class="text-[9.5px] font-bold uppercase tracking-tight text-[#6E6E73]">8. Covers</span>
                              <span class="font-mono font-bold text-[10.5px]" :class="dia.kpi8_covers?.cumple ? 'text-emerald-700' : 'text-[#1D1D1F]'">
                                {{ formatNum(dia.kpi8_covers?.pts ?? 0, 1) }} / 5p
                              </span>
                            </div>
                            <div class="font-mono text-[10px] text-[#1D1D1F] flex items-center justify-between">
                              <span class="text-[#86868B]">Cumplen:</span>
                              <strong>{{ dia.kpi8_covers?.cumplen ?? 0 }} / {{ dia.kpi8_covers?.total_compradores ?? dia.kpi4_efectividad?.compradores ?? 0 }} ({{ formatPct(dia.kpi8_covers?.tasa_pct) }})</strong>
                            </div>
                            <div class="font-mono text-[9.5px] text-[#6E6E73] flex items-center justify-between">
                              <span>C1: <strong>{{ dia.kpi8_covers?.cover1_count ?? 0 }}</strong></span>
                              <span>C2: <strong>{{ dia.kpi8_covers?.cover2_count ?? 0 }}</strong></span>
                            </div>
                          </div>
                        </div>
                      </td>
                    </tr>
                  </template>
                </template>
              </template>
            </tbody>
            <!-- TFOOT CONSOLIDADO -->
            <tfoot class="bg-[#F8F8FA] text-[#1D1D1F] font-bold sticky bottom-0 z-30 font-mono tabular-nums shadow-[inset_0_1px_0_rgba(0,0,0,0.08)]">
              <tr>
                <td class="py-2.5 px-3 text-center text-[10px] text-[#6E6E73] sticky bottom-0 left-0 z-40 bg-[#F8F8FA] font-sans">TOTAL</td>
                <td class="py-2.5 px-3 text-[10px] text-[#6E6E73] sticky bottom-0 left-10 z-40 bg-[#F8F8FA] font-sans shadow-[2px_0_6px_-2px_rgba(0,0,0,0.08)]">
                  CONSOLIDADO ({{ rutasFiltradas.length }} Rutas)
                </td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatNum(totalesKpi?.prom_kpi1_horario, 1) }}</td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatNum(totalesKpi?.prom_kpi2_visitas, 1) }}</td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatNum(totalesKpi?.prom_kpi3_objetivo, 1) }}</td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatNum(totalesKpi?.prom_kpi4_efectividad, 1) }}</td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatNum(totalesKpi?.prom_kpi5_compra_minima, 1) }}</td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatNum(totalesKpi?.prom_kpi6_reposicion, 1) }}</td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[9px] font-sans font-semibold bg-amber-50 text-amber-700 border border-amber-200/80">
                    Pendiente
                  </span>
                </td>
                <td class="py-2.5 px-2.5 text-center sticky bottom-0 z-30 bg-[#F8F8FA]">{{ formatNum(totalesKpi?.prom_kpi8_covers, 1) }}</td>
                <td class="py-2.5 px-3 text-center sticky bottom-0 z-30 bg-blue-50/70 text-[12px] text-[#0071E3]">
                  {{ formatNum(calcularTotalPizarraRuta(totalesKpi), 1) }}
                </td>
              </tr>
            </tfoot>
          </table>
        </div>

        <!-- VISTA MÓVIL HÍBRIDA (< md): deshabilitada para mantener la vista web exacta en responsive -->
        <div v-if="false" class="md:hidden p-2 space-y-2.5 bg-[#F8F8FA]/60">
          <!-- Tarjeta Consolidada Pizarra -->
          <div class="rounded-[12px] bg-[#1D1D1F] text-white p-3 shadow-sm space-y-2">
            <div class="flex items-center justify-between gap-2">
              <div>
                <div class="text-[9.5px] font-bold uppercase tracking-wider text-white/60">Consolidado · {{ rutasFiltradas.length }} Rutas</div>
              </div>
              <div class="text-right">
                <div class="text-[9px] uppercase tracking-wider text-white/60">Total</div>
                <div class="text-[16px] font-extrabold font-mono text-sky-300 leading-tight">
                  {{ formatNum(calcularTotalPizarraRuta(totalesKpi), 1) }}
                </div>
              </div>
            </div>
            <div class="grid grid-cols-4 gap-1.5 pt-1.5 border-t border-white/10 font-mono tabular-nums text-center text-[9.5px]">
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">1. Horario</div>
                <div class="font-bold">{{ formatNum(totalesKpi?.prom_kpi1_horario, 1) }}</div>
              </div>
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">2. Visitas</div>
                <div class="font-bold">{{ formatNum(totalesKpi?.prom_kpi2_visitas, 1) }}</div>
              </div>
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">3. Fact.</div>
                <div class="font-bold">{{ formatNum(totalesKpi?.prom_kpi3_objetivo, 1) }}</div>
              </div>
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">4. Efect.</div>
                <div class="font-bold">{{ formatNum(totalesKpi?.prom_kpi4_efectividad, 1) }}</div>
              </div>
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">5. C. Mín</div>
                <div class="font-bold">{{ formatNum(totalesKpi?.prom_kpi5_compra_minima, 1) }}</div>
              </div>
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">6. Repos.</div>
                <div class="font-bold">{{ formatNum(totalesKpi?.prom_kpi6_reposicion, 1) }}</div>
              </div>
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">7. Ampl.</div>
                <div class="font-sans font-semibold text-[8.5px] text-amber-300">Pendiente</div>
              </div>
              <div class="bg-white/5 rounded-[7px] py-1 px-1">
                <div class="text-[8px] font-sans text-white/55 truncate">8. Covers</div>
                <div class="font-bold">{{ formatNum(totalesKpi?.prom_kpi8_covers, 1) }}</div>
              </div>
            </div>
          </div>

          <!-- Tarjetas por Ruta -->
          <div
            v-for="(r, idx) in rutasFiltradas"
            :key="`mob-piz-${r.ruta}`"
            class="rounded-[12px] bg-white border border-black/[0.08] shadow-2xs overflow-hidden transition-all"
            :class="rutaExpandida === r.ruta ? 'ring-1 ring-[#0071E3]/35 border-[#0071E3]/35' : ''"
          >
            <div
              @click="toggleDetalleRuta(r.ruta)"
              class="p-3 space-y-2.5 cursor-pointer active:bg-black/[0.02]"
            >
              <div class="flex items-start justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                  <span
                    class="w-6 h-6 rounded-[7px] bg-black/[0.04] inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-200 shrink-0"
                    :class="rutaExpandida === r.ruta ? 'rotate-90 bg-[#0071E3]/10 text-[#0071E3]' : ''"
                  >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                    </svg>
                  </span>
                  <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                      <span class="text-[10px] font-mono font-bold text-[#86868B]">#{{ idx + 1 }}</span>
                      <span class="text-[13px] font-extrabold text-[#1D1D1F] truncate">{{ r.ruta }}</span>
                      <span class="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-semibold shrink-0">{{ r.canal || 'SC' }}</span>
                    </div>
                    <div class="text-[10.5px] text-[#6E6E73] truncate">{{ r.vendedor || 'No Asignado' }}</div>
                  </div>
                </div>
                <div class="text-right shrink-0">
                  <div class="text-[8.5px] uppercase tracking-wider text-[#86868B] font-bold">Total</div>
                  <div class="text-[13px] font-extrabold font-mono text-[#0071E3]">
                    {{ formatNum(calcularTotalPizarraRuta(r), 1) }}
                  </div>
                </div>
              </div>

              <!-- Cuadrícula 4x2 de KPIs (solo valor principal) -->
              <div class="grid grid-cols-4 gap-1.5 font-mono tabular-nums text-center text-[10px]">
                <div class="rounded-[7px] bg-[#F8F8FA] p-1.5 border border-black/[0.04]">
                  <div class="text-[8px] font-sans text-[#86868B] truncate">1. Horario</div>
                  <div class="font-bold text-[#1D1D1F]">{{ formatNum(r.prom_kpi1_horario, 1) }}</div>
                </div>
                <div class="rounded-[7px] bg-[#F8F8FA] p-1.5 border border-black/[0.04]">
                  <div class="text-[8px] font-sans text-[#86868B] truncate">2. Visitas</div>
                  <div class="font-bold text-[#1D1D1F]">{{ formatNum(r.prom_kpi2_visitas, 1) }}</div>
                </div>
                <div class="rounded-[7px] bg-[#F8F8FA] p-1.5 border border-black/[0.04]">
                  <div class="text-[8px] font-sans text-[#86868B] truncate">3. Fact.</div>
                  <div class="font-bold text-[#1D1D1F]">{{ formatNum(r.prom_kpi3_objetivo, 1) }}</div>
                </div>
                <div class="rounded-[7px] bg-[#F8F8FA] p-1.5 border border-black/[0.04]">
                  <div class="text-[8px] font-sans text-[#86868B] truncate">4. Efect.</div>
                  <div class="font-bold text-[#1D1D1F]">{{ formatNum(r.prom_kpi4_efectividad, 1) }}</div>
                </div>
                <div class="rounded-[7px] bg-[#F8F8FA] p-1.5 border border-black/[0.04]">
                  <div class="text-[8px] font-sans text-[#86868B] truncate">5. C. Mín</div>
                  <div class="font-bold text-[#1D1D1F]">{{ formatNum(r.prom_kpi5_compra_minima, 1) }}</div>
                </div>
                <div class="rounded-[7px] bg-[#F8F8FA] p-1.5 border border-black/[0.04]">
                  <div class="text-[8px] font-sans text-[#86868B] truncate">6. Repos.</div>
                  <div class="font-bold text-[#1D1D1F]">{{ formatNum(r.prom_kpi6_reposicion, 1) }}</div>
                </div>
                <div class="rounded-[7px] bg-amber-50/50 p-1.5 border border-amber-200/60">
                  <div class="text-[8px] font-sans text-amber-800 truncate">7. Ampl.</div>
                  <div class="font-sans font-semibold text-[8.5px] text-amber-700">Pendiente</div>
                </div>
                <div class="rounded-[7px] bg-[#F8F8FA] p-1.5 border border-black/[0.04]">
                  <div class="text-[8px] font-sans text-[#86868B] truncate">8. Covers</div>
                  <div class="font-bold text-[#1D1D1F]">{{ formatNum(r.prom_kpi8_covers, 1) }}</div>
                </div>
              </div>
            </div>

            <!-- Nivel 2 Móvil: Días del Mes (con Nivel 3 expandible por día) -->
            <div v-if="rutaExpandida === r.ruta" class="border-t border-black/[0.07] bg-[#F5F5F7] p-2 space-y-2">
              <div
                v-for="(dia, didx) in r.dias"
                :key="`mob-piz-dia-${r.ruta}-${dia.fecha}`"
                class="rounded-[9px] bg-white border border-black/[0.07] overflow-hidden"
                :class="diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}` ? 'ring-1 ring-[#0071E3]/30 border-[#0071E3]/30' : ''"
              >
                <div
                  @click="toggleDiaPizarra(r.ruta, dia.fecha)"
                  class="p-2.5 space-y-2 cursor-pointer active:bg-black/[0.02]"
                >
                  <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5">
                      <span
                        class="w-4 h-4 rounded inline-flex items-center justify-center text-[#86868B] transition-transform"
                        :class="diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}` ? 'rotate-90 text-[#0071E3]' : ''"
                      >
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </span>
                      <span class="text-[9.5px] font-mono text-[#86868B]">#{{ didx + 1 }}</span>
                      <span class="text-[11px] font-mono font-bold text-[#1D1D1F]">{{ dia.fecha }}</span>
                      <span class="px-1.5 py-0.5 rounded bg-black/[0.04] text-[9px] font-semibold text-[#48484A]">{{ dia.dia_semana }}</span>
                    </div>
                    <div class="text-[11px] font-mono font-extrabold text-[#0071E3]">
                      Total: {{ formatNum(calcularTotalPizarraDia(dia), 1) }}
                    </div>
                  </div>

                  <div class="grid grid-cols-4 gap-1 font-mono tabular-nums text-center text-[9.5px]">
                    <div class="rounded bg-[#F8F8FA] p-1">
                      <div class="text-[7.5px] font-sans text-[#86868B]">Horario</div>
                      <div class="font-bold" :class="dia.kpi1_horario?.pts >= 10 ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatNum(dia.kpi1_horario?.pts ?? 0, 1) }}</div>
                    </div>
                    <div class="rounded bg-[#F8F8FA] p-1">
                      <div class="text-[7.5px] font-sans text-[#86868B]">Visitas</div>
                      <div class="font-bold" :class="dia.kpi2_visitas?.pts >= 5 ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatNum(dia.kpi2_visitas?.pts ?? 0, 1) }}</div>
                    </div>
                    <div class="rounded bg-[#F8F8FA] p-1">
                      <div class="text-[7.5px] font-sans text-[#86868B]">Fact.</div>
                      <div class="font-bold" :class="dia.kpi3_objetivo?.pts >= 10 ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatNum(dia.kpi3_objetivo?.pts ?? 0, 1) }}</div>
                    </div>
                    <div class="rounded bg-[#F8F8FA] p-1">
                      <div class="text-[7.5px] font-sans text-[#86868B]">Efect.</div>
                      <div class="font-bold" :class="dia.kpi4_efectividad?.pts >= 30 ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatNum(dia.kpi4_efectividad?.pts ?? 0, 1) }}</div>
                    </div>
                    <div class="rounded bg-[#F8F8FA] p-1">
                      <div class="text-[7.5px] font-sans text-[#86868B]">C. Mín</div>
                      <div class="font-bold" :class="dia.kpi5_compra_minima?.pts >= 5 ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatNum(dia.kpi5_compra_minima?.pts ?? 0, 1) }}</div>
                    </div>
                    <div class="rounded bg-[#F8F8FA] p-1">
                      <div class="text-[7.5px] font-sans text-[#86868B]">Repos.</div>
                      <div class="font-bold" :class="dia.kpi6_reposicion?.pts >= 15 ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatNum(dia.kpi6_reposicion?.pts ?? 0, 1) }}</div>
                    </div>
                    <div class="rounded bg-amber-50/60 p-1">
                      <div class="text-[7.5px] font-sans text-amber-800">Ampl.</div>
                      <div class="font-sans font-semibold text-[8px] text-amber-700">Pendiente</div>
                    </div>
                    <div class="rounded bg-[#F8F8FA] p-1">
                      <div class="text-[7.5px] font-sans text-[#86868B]">Covers</div>
                      <div class="font-bold" :class="dia.kpi8_covers?.pts >= 5 ? 'text-emerald-700' : 'text-[#1D1D1F]'">{{ formatNum(dia.kpi8_covers?.pts ?? 0, 1) }}</div>
                    </div>
                  </div>
                </div>

                <!-- Nivel 3 Móvil: Detalle del Día -->
                <div
                  v-if="diaPizarraExpandidoKey === `${r.ruta}::${dia.fecha}`"
                  class="border-t border-black/[0.06] bg-[#F8FAFC] p-2 grid grid-cols-2 gap-1.5 text-[9.5px] font-mono"
                >
                  <div class="rounded bg-white border border-black/[0.05] p-1.5">
                    <div class="text-[8px] font-sans font-bold text-[#6E6E73]">1. Horario</div>
                    <div class="text-[#1D1D1F]">W: {{ dia.kpi1_horario?.hora_web || '—' }} · A: {{ dia.kpi1_horario?.hora_app || '—' }}</div>
                  </div>
                  <div class="rounded bg-white border border-black/[0.05] p-1.5">
                    <div class="text-[8px] font-sans font-bold text-[#6E6E73]">2. Visitas</div>
                    <div class="text-[#1D1D1F]">{{ dia.kpi2_visitas?.visitados ?? 0 }}/{{ dia.kpi2_visitas?.cartera ?? 0 }} ({{ formatPct(dia.kpi2_visitas?.cobertura_pct) }})</div>
                  </div>
                  <div class="rounded bg-white border border-black/[0.05] p-1.5">
                    <div class="text-[8px] font-sans font-bold text-[#6E6E73]">3. Facturación</div>
                    <div class="text-[#1D1D1F]">Bs {{ formatNum(dia.kpi3_objetivo?.venta_hoy, 0) }} ({{ formatPct(dia.kpi3_objetivo?.alcance_pct) }})</div>
                  </div>
                  <div class="rounded bg-white border border-black/[0.05] p-1.5">
                    <div class="text-[8px] font-sans font-bold text-[#6E6E73]">4. Efectividad</div>
                    <div class="text-[#1D1D1F]">{{ dia.kpi4_efectividad?.compradores ?? 0 }} cli ({{ formatPct(dia.kpi4_efectividad?.efectividad_pct) }})</div>
                  </div>
                  <div class="rounded bg-white border border-black/[0.05] p-1.5">
                    <div class="text-[8px] font-sans font-bold text-[#6E6E73]">5. Compra Mín.</div>
                    <div :class="dia.kpi5_compra_minima?.cumple ? 'text-emerald-700 font-bold' : 'text-rose-600 font-bold'">
                      {{ dia.kpi5_compra_minima?.cumple ? 'Cumple' : `Bajo Bs 70: ${dia.kpi5_compra_minima?.compradores_bajo_70 ?? 0}` }}
                    </div>
                  </div>
                  <div class="rounded bg-white border border-black/[0.05] p-1.5">
                    <div class="text-[8px] font-sans font-bold text-[#6E6E73]">6. Reposición</div>
                    <div class="text-[#1D1D1F]">{{ formatPct(dia.kpi6_reposicion?.tasa_pct) }} ({{ dia.kpi6_reposicion?.skus_match ?? 0 }}/{{ dia.kpi6_reposicion?.skus_esperados ?? 0 }})</div>
                  </div>
                  <div class="rounded bg-amber-50/60 border border-amber-200/60 p-1.5">
                    <div class="text-[8px] font-sans font-bold text-amber-800">7. Ampliación</div>
                    <div class="font-sans font-semibold text-amber-700">Pendiente</div>
                  </div>
                  <div class="rounded bg-white border border-black/[0.05] p-1.5">
                    <div class="text-[8px] font-sans font-bold text-[#6E6E73]">8. Covers</div>
                    <div class="text-[#1D1D1F]">{{ dia.kpi8_covers?.cumplen ?? 0 }}/{{ dia.kpi8_covers?.total_compradores ?? dia.kpi4_efectividad?.compradores ?? 0 }} ({{ formatPct(dia.kpi8_covers?.tasa_pct) }})</div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Estado Vacío -->
      <div v-else class="h-64 apple-glass-card rounded-[14px] p-10 flex items-center justify-center text-[#86868B] text-[12px]">
        No se encontraron datos para los filtros especificados.
      </div>

      <!-- MODAL INFO KPI (?) -->
      <div
        v-if="modalInfoKpiVisible"
        class="fixed inset-0 z-[120] flex items-center justify-center p-4 bg-slate-900/30 backdrop-blur-md"
        @click.self="cerrarModalInfoKpi"
      >
        <div class="glass-dropdown rounded-[20px] max-w-md w-full p-5 space-y-3.5 font-sans border border-white/80 shadow-float">
          <div class="flex items-center justify-between pb-2.5 border-b border-black/[0.06]">
            <h3 class="text-[13px] font-bold text-[#1D1D1F]">{{ kpiInfoActivo?.nombre }} ({{ kpiInfoActivo?.unidad }})</h3>
            <button type="button" @click="cerrarModalInfoKpi" class="w-6 h-6 rounded-full hover:bg-black/[0.05] text-[#86868B] flex items-center justify-center cursor-pointer">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
          <div class="space-y-2 text-[11px]">
            <div>
              <span class="font-bold text-[#86868B] uppercase text-[9px] block">Tipo de KPI:</span>
              <span class="font-semibold text-[#1D1D1F]">{{ kpiInfoActivo?.tipo }} (Unidad: {{ kpiInfoActivo?.unidad }})</span>
            </div>
            <div>
              <span class="font-bold text-[#86868B] uppercase text-[9px] block">Objetivo Comercial:</span>
              <p class="text-[#6E6E73]">{{ kpiInfoActivo?.objetivo_comercial || 'Garantizar el cumplimiento del plan estratégico.' }}</p>
            </div>
            <div>
              <span class="font-bold text-[#86868B] uppercase text-[9px] block">Criterio de Inclusión:</span>
              <p class="text-[#6E6E73]">{{ kpiInfoActivo?.criterio_productos || 'Todas las ventas que califiquen para la categoría.' }}</p>
            </div>
            <div>
              <span class="font-bold text-[#86868B] uppercase text-[9px] block">Origen de Meta:</span>
              <span class="font-mono text-[#0071E3] font-bold">{{ kpiInfoActivo?.campo_meta || 'fact_metas / pan_ruteo' }}</span>
            </div>
            <div
              v-if="kpiInfoActivo?.id === 'cob_core' || kpiInfoActivo?.clave === 'cob_core'"
              class="pt-2 border-t border-black/[0.06] space-y-1.5"
            >
              <span class="font-bold text-[#86868B] uppercase text-[9px] block">Parámetros Predefinidos:</span>
              <div class="grid grid-cols-1 gap-1.5 bg-slate-50/90 border border-black/[0.06] rounded-[10px] p-2.5">
                <div
                  v-for="param in parametrosPredefinidosCobCore"
                  :key="param.etiqueta"
                  class="flex items-center justify-between gap-2 text-[11px]"
                >
                  <span class="text-[#6E6E73] font-medium">{{ param.etiqueta }}:</span>
                  <span class="font-mono font-bold text-[#1D1D1F] text-right">{{ param.valor }}</span>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- MODAL EVIDENCIA FOTOGRÁFICA DEL PDV (VISITAS) -->
      <ClienteFotosModal
        :show="modalFotosVisible"
        :cliente="clienteParaFotos"
        :endpoint-url="`${apiBaseNormalized}/fotos`"
        @close="cerrarModalFotos"
      />
    </div>
  </SupervisorLayout>
</template>

<script>
// Caché en memoria a nivel de módulo SPA: sobrevive entre navegaciones Inertia (ej. Matriz <-> Mapa)
// para evitar recargas redundantes mientras no cambien los filtros o se pulse "Consultar".
const cumplimientoMemoriaCache = {
  keyCumplimiento: null,
  desglosePorClave: {},
  detalleClientePorClave: {},
}
</script>

<script setup>
import { ref, reactive, computed, onMounted, onBeforeUnmount, watch, nextTick } from 'vue'
import axios from 'axios'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import AvanceFiltrosBar from './AvanceFiltrosBar.vue'
import ClienteFotosModal from '@/Pages/Supervisor/Preventas/ClienteFotosModal.vue'
import { useAvanceStore } from '@/Stores/avanceStore'

const props = defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  catalogo_vendedores: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  meses: { type: Array, default: () => [] },
  fecha_inicio_default: { type: String, default: '' },
  fecha_corte_default: { type: String, default: '' },
  mes_default: { type: String, default: '' },
  dias_calendario: { type: Object, default: () => ({}) },
  modoFijo: { type: String, default: '' },
  tituloPagina: { type: String, default: 'Avance > Avance KPIs' },
  apiBase: { type: String, default: '/supervisor/avance/cumplimiento' }
})

const store = useAvanceStore()

const esModoFijo = computed(() => Boolean(props.modoFijo))
const apiBaseNormalized = computed(() => String(props.apiBase || '/supervisor/avance/cumplimiento').replace(/\/$/, ''))
const apiDataUrl = computed(() => `${apiBaseNormalized.value}/data`)
const alturaContenedorTabla = computed(() => esModoFijo.value ? 'h-[calc(100dvh-5.75rem)]' : 'h-[calc(100dvh-9.25rem)]')

// KPIs visibles en la vista (se quitan Seda y Clinical de la vista pero se mantiene su lógica intacta)
const kpisVisibleIds = ['vol_general', 'cob_general', 'cob_core', 'pizarra_unilever']

const submodoGuardado = sessionStorage.getItem('avance_cumplimiento_submodo')
const modoInicial = props.modoFijo
  ? props.modoFijo
  : ((submodoGuardado && (kpisVisibleIds.includes(submodoGuardado) || submodoGuardado === 'resumen'))
      ? submodoGuardado
      : 'resumen')
const modoActivo = ref(modoInicial)

const esVolumenKpi = computed(() => {
  return ['vol_general', 'vol_seda', 'vol_clinical'].includes(modoActivo.value)
})

const esModoVendedorActivo = computed(() => {
  return Boolean(store.filtrosAplicados?.evaluarPorVendedor)
})

function setEvaluarPorVendedor(val) {
  const flag = Boolean(val)
  const cambio = Boolean(store.evaluarPorVendedor) !== flag
  store.evaluarPorVendedor = flag
  if (store.filtrosAplicados) {
    store.filtrosAplicados.evaluarPorVendedor = flag
  }
  if (cambio && (modoActivo.value === 'resumen' || esVolumenKpi.value)) {
    store.cargarCumplimiento(apiDataUrl.value)
  }
}

function resumenRutasVendedor(r) {
  const asignadas = Array.isArray(r.rutas) ? r.rutas : []
  const facturadas = Array.isArray(r.rutas_facturadas) ? r.rutas_facturadas : []
  if (asignadas.length > 0) {
    const extras = facturadas.filter(rf => !asignadas.includes(rf))
    const base = asignadas.length > 1 ? `${asignadas.length} rutas (${asignadas.join(', ')})` : `Ruta ${asignadas[0]}`
    return extras.length > 0 ? `${base} + ${extras.join(', ')}` : base
  }
  if (facturadas.length > 0) {
    return `Facturó en: ${facturadas.join(', ')}`
  }
  return 'Sin ruta asignada'
}

// Estado de ordenamiento
const sortResumenCol = ref('vol_general')
const sortResumenDir = ref('desc')

const sortKpiCol = ref('pct')
const sortKpiDir = ref('desc')

function toggleSortResumen(col) {
  if (sortResumenCol.value === col) {
    sortResumenDir.value = sortResumenDir.value === 'desc' ? 'asc' : 'desc'
  } else {
    sortResumenCol.value = col
    sortResumenDir.value = 'desc'
  }
}

function toggleSortKpi(col) {
  if (sortKpiCol.value === col) {
    sortKpiDir.value = sortKpiDir.value === 'desc' ? 'asc' : 'desc'
  } else {
    sortKpiCol.value = col
    sortKpiDir.value = (col === 'ruta' || col === 'vendedor') ? 'asc' : 'desc'
  }
}

const kpisLista = [
  { id: 'vol_general', nombre: '1. Volumen General', corto: 'Vol. General', tipo: 'VOLUMEN', unidad: 'Bs' },
  { id: 'cob_general', nombre: '2. Cobertura 100%', corto: 'Cob. General', tipo: 'COBERTURA', unidad: 'Cli' },
  { id: 'vol_seda', nombre: 'Vol. Toque de Seda', corto: 'Vol. Seda', tipo: 'VOLUMEN', unidad: 'Bs' },
  { id: 'cob_seda', nombre: 'Cob. Toque de Seda', corto: 'Cob. Seda', tipo: 'COBERTURA', unidad: 'Cli' },
  { id: 'vol_clinical', nombre: 'Vol. Clinical', corto: 'Vol. Clinical', tipo: 'VOLUMEN', unidad: 'Bs' },
  { id: 'cob_clinical', nombre: 'Cob. Clinical', corto: 'Cob. Clinical', tipo: 'COBERTURA', unidad: 'Cli' },
  { id: 'cob_core', nombre: '3. Sugerido NEXO', corto: 'Sug. NEXO', tipo: 'COBERTURA', unidad: 'Cli' },
  { id: 'pizarra_unilever', nombre: '4. Pizarra Unilever', corto: 'Pizarra Unilever', tipo: 'SCORE', unidad: 'Pts' }
]

const kpisListaVisible = computed(() => {
  return kpisLista.filter(k => kpisVisibleIds.includes(k.id))
})

const kpiActualMeta = computed(() => {
  return kpisLista.find(k => k.id === modoActivo.value) || null
})

const rutaExpandida = ref(null)
const vendedorExpandido = ref(null)
const cargandoClientes = ref(false)
const errorCargaClientes = ref(null)
const carteraClientes = ref([])
const diasRuta = ref([])
const modoDetalleRuta = ref('clientes') // 'clientes' (agrupado por día de visita) | 'dias' | 'productos'
const diaSeleccionadoInline = ref(null)
const canalRutaActual = ref('')
const reglaCoberturaRuta = ref(null)

const mesesCerradosGlobal = computed(() => {
  return store.datosCumplimiento?.meses_cerrados || []
})
const mesesCerradosRuta = ref([])
const totales3mRuta = ref({})

// Ordenamiento de días
const sortDiasCol = ref('fecha')
const sortDiasDir = ref('asc')

function ordenarDias(col) {
  if (sortDiasCol.value === col) {
    sortDiasDir.value = sortDiasDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortDiasCol.value = col
    sortDiasDir.value = (col === 'fecha' || col === 'dia_semana') ? 'asc' : 'desc'
  }
}

function hayTextoSeleccionado() {
  return Boolean(window.getSelection?.()?.toString()?.trim())
}

function toggleDiaInline(fecha) {
  if (hayTextoSeleccionado()) return
  if (diaSeleccionadoInline.value === fecha) {
    diaSeleccionadoInline.value = null
    subDiaExpandidoKey.value = null
    return
  }
  diaSeleccionadoInline.value = fecha
  modoSubDiaVolumen.value = 'clientes'
  subDiaExpandidoKey.value = null
  busquedaSubDiaVolumen.value = ''
}

// ── Desglose 3-Niveles para Volumen General (Fecha / Cliente / Producto) ──
const itemsVolumenRuta = ref([])
const modoSubDiaVolumen = ref('clientes') // 'clientes' | 'productos'
const subDiaExpandidoKey = ref(null)
const busquedaSubDiaVolumen = ref('')

const busquedaProductoVolumen = ref('')
const sortProductosVolCol = ref('monto_bs')
const sortProductosVolDir = ref('desc')
const productoVolExpandidoKey = ref(null)
const modoSubProdVolumen = ref('clientes') // 'clientes' | 'fechas'
const subProdExpandidoKey = ref(null)
const busquedaSubProdVolumen = ref('')

function toggleSubDiaExpandido(key) {
  if (hayTextoSeleccionado()) return
  subDiaExpandidoKey.value = subDiaExpandidoKey.value === key ? null : key
}

function ordenarProductosVolumen(col) {
  if (sortProductosVolCol.value === col) {
    sortProductosVolDir.value = sortProductosVolDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortProductosVolCol.value = col
    sortProductosVolDir.value = col === 'producto' ? 'asc' : 'desc'
  }
}

function toggleProductoVolumenExpandido(key) {
  if (hayTextoSeleccionado()) return
  if (productoVolExpandidoKey.value === key) {
    productoVolExpandidoKey.value = null
    subProdExpandidoKey.value = null
    return
  }
  productoVolExpandidoKey.value = key
  modoSubProdVolumen.value = 'clientes'
  subProdExpandidoKey.value = null
  busquedaSubProdVolumen.value = ''
}

function toggleSubProdExpandido(key) {
  if (hayTextoSeleccionado()) return
  subProdExpandidoKey.value = subProdExpandidoKey.value === key ? null : key
}

const clientesPorIdMap = computed(() => {
  const map = new Map()
  ;(carteraClientes.value || []).forEach(c => {
    map.set(c.cliente_id, c)
  })
  return map
})

function clientesPorFechaVolumen(fecha) {
  const map = new Map()
  ;(itemsVolumenRuta.value || []).forEach(it => {
    if (it.fecha !== fecha) return
    const cid = it.cliente_id
    if (!map.has(cid)) {
      const cInfo = clientesPorIdMap.value.get(cid) || {}
      map.set(cid, {
        cliente_id: cid,
        cliente: cInfo.cliente || `Cliente #${cid}`,
        foto_pdv: cInfo.foto_pdv || null,
        total_fotos: cInfo.total_fotos || 0,
        dia_visita: cInfo.dia_visita || cInfo.dia || 'Sin Día',
        facturasSet: new Set(),
        cantidad: 0,
        monto_bs: 0,
        productos: []
      })
    }
    const entry = map.get(cid)
    if (it.nro_factura && it.nro_factura !== 'S/F') entry.facturasSet.add(it.nro_factura)
    const cant = Number(it.cantidad || 0)
    const monto = Number(it.monto_bs || 0)
    entry.cantidad += cant
    entry.monto_bs += monto
    entry.productos.push({
      codigo: it.codigo || 'S/C',
      producto: it.producto || 'Sin descripción',
      nro_factura: it.nro_factura || 'S/F',
      cantidad: cant,
      precio_unitario: cant > 0 && monto > 0 ? monto / cant : 0,
      monto_bs: monto
    })
  })
  let list = Array.from(map.values()).map(e => ({
    ...e,
    facturas: Array.from(e.facturasSet).join(', ') || 'S/F',
    productos: e.productos.sort((a, b) => b.monto_bs - a.monto_bs)
  }))
  const q = busquedaSubDiaVolumen.value.trim().toLowerCase()
  if (q) {
    list = list.filter(c =>
      String(c.cliente_id || '').includes(q) ||
      String(c.cliente || '').toLowerCase().includes(q) ||
      String(c.facturas || '').toLowerCase().includes(q) ||
      String(c.dia_visita || '').toLowerCase().includes(q)
    )
  }
  return list.sort((a, b) => b.monto_bs - a.monto_bs)
}

function productosPorFechaVolumen(fecha) {
  const map = new Map()
  ;(itemsVolumenRuta.value || []).forEach(it => {
    if (it.fecha !== fecha) return
    const pKey = it.producto_key || it.producto || it.codigo
    if (!map.has(pKey)) {
      map.set(pKey, {
        producto_key: pKey,
        codigo: it.codigo || 'S/C',
        producto: it.producto || 'Sin descripción',
        clientesSet: new Set(),
        cantidad: 0,
        monto_bs: 0,
        clientes: []
      })
    }
    const entry = map.get(pKey)
    const cid = it.cliente_id
    const cInfo = clientesPorIdMap.value.get(cid) || {}
    entry.clientesSet.add(cid)
    const cant = Number(it.cantidad || 0)
    const monto = Number(it.monto_bs || 0)
    entry.cantidad += cant
    entry.monto_bs += monto
    entry.clientes.push({
      cliente_id: cid,
      cliente: cInfo.cliente || `Cliente #${cid}`,
      dia_visita: cInfo.dia_visita || cInfo.dia || 'Sin Día',
      nro_factura: it.nro_factura || 'S/F',
      cantidad: cant,
      monto_bs: monto
    })
  })
  let list = Array.from(map.values()).map(e => ({
    ...e,
    total_clientes: e.clientesSet.size,
    precio_unitario: e.cantidad > 0 && e.monto_bs > 0 ? e.monto_bs / e.cantidad : 0,
    clientes: e.clientes.sort((a, b) => b.monto_bs - a.monto_bs)
  }))
  const q = busquedaSubDiaVolumen.value.trim().toLowerCase()
  if (q) {
    list = list.filter(p =>
      String(p.producto || '').toLowerCase().includes(q) ||
      String(p.codigo || '').toLowerCase().includes(q)
    )
  }
  return list.sort((a, b) => b.monto_bs - a.monto_bs)
}

const productosVolumenBase = computed(() => {
  const map = new Map()
  let totalBs = 0
  ;(itemsVolumenRuta.value || []).forEach(it => {
    const pKey = it.producto_key || it.producto || it.codigo
    if (!map.has(pKey)) {
      map.set(pKey, {
        producto_key: pKey,
        codigo: it.codigo || 'S/C',
        producto: it.producto || 'Sin descripción',
        categoria: it.categoria || '',
        clientesSet: new Set(),
        cantidad: 0,
        monto_bs: 0
      })
    }
    const entry = map.get(pKey)
    entry.clientesSet.add(it.cliente_id)
    const cant = Number(it.cantidad || 0)
    const monto = Number(it.monto_bs || 0)
    entry.cantidad += cant
    entry.monto_bs += monto
    totalBs += monto
  })
  return Array.from(map.values()).map(e => ({
    producto_key: e.producto_key,
    codigo: e.codigo,
    producto: e.producto,
    categoria: e.categoria,
    total_clientes: e.clientesSet.size,
    cantidad: e.cantidad,
    precio_unitario: e.cantidad > 0 && e.monto_bs > 0 ? e.monto_bs / e.cantidad : 0,
    monto_bs: e.monto_bs,
    pct_ruta: totalBs > 0 ? (e.monto_bs / totalBs) * 100 : 0
  }))
})

const productosVolumenOrdenados = computed(() => {
  let list = productosVolumenBase.value
  const q = busquedaProductoVolumen.value.trim().toLowerCase()
  if (q) {
    list = list.filter(p =>
      String(p.producto || '').toLowerCase().includes(q) ||
      String(p.codigo || '').toLowerCase().includes(q) ||
      String(p.categoria || '').toLowerCase().includes(q)
    )
  }
  const col = sortProductosVolCol.value
  const dir = sortProductosVolDir.value === 'asc' ? 1 : -1
  return [...list].sort((a, b) => {
    if (col === 'producto') {
      return dir * String(a.producto || '').localeCompare(String(b.producto || ''))
    }
    return dir * (Number(a[col] || 0) - Number(b[col] || 0))
  })
})

const totalCantidadProductosVolumen = computed(() => {
  return productosVolumenOrdenados.value.reduce((acc, p) => acc + Number(p.cantidad || 0), 0)
})

const totalVentaProductosVolumen = computed(() => {
  return productosVolumenOrdenados.value.reduce((acc, p) => acc + Number(p.monto_bs || 0), 0)
})

function clientesPorProductoVolumen(productoKey) {
  const map = new Map()
  let totalProdBs = 0
  ;(itemsVolumenRuta.value || []).forEach(it => {
    const pKey = it.producto_key || it.producto || it.codigo
    if (pKey !== productoKey) return
    const cid = it.cliente_id
    if (!map.has(cid)) {
      const cInfo = clientesPorIdMap.value.get(cid) || {}
      map.set(cid, {
        cliente_id: cid,
        cliente: cInfo.cliente || `Cliente #${cid}`,
        foto_pdv: cInfo.foto_pdv || null,
        total_fotos: cInfo.total_fotos || 0,
        dia_visita: cInfo.dia_visita || cInfo.dia || 'Sin Día',
        cantidad: 0,
        monto_bs: 0,
        fechas: []
      })
    }
    const entry = map.get(cid)
    const cant = Number(it.cantidad || 0)
    const monto = Number(it.monto_bs || 0)
    entry.cantidad += cant
    entry.monto_bs += monto
    totalProdBs += monto
    entry.fechas.push({
      fecha: it.fecha,
      dia_semana: it.dia_semana || '',
      nro_factura: it.nro_factura || 'S/F',
      cantidad: cant,
      precio_unitario: cant > 0 && monto > 0 ? monto / cant : 0,
      monto_bs: monto
    })
  })
  let list = Array.from(map.values()).map(e => ({
    ...e,
    pct_producto: totalProdBs > 0 ? (e.monto_bs / totalProdBs) * 100 : 0,
    fechas: e.fechas.sort((a, b) => String(b.fecha || '').localeCompare(String(a.fecha || '')))
  }))
  const q = busquedaSubProdVolumen.value.trim().toLowerCase()
  if (q) {
    list = list.filter(c =>
      String(c.cliente_id || '').includes(q) ||
      String(c.cliente || '').toLowerCase().includes(q) ||
      String(c.dia_visita || '').toLowerCase().includes(q)
    )
  }
  return list.sort((a, b) => b.monto_bs - a.monto_bs)
}

function fechasPorProductoVolumen(productoKey) {
  const map = new Map()
  ;(itemsVolumenRuta.value || []).forEach(it => {
    const pKey = it.producto_key || it.producto || it.codigo
    if (pKey !== productoKey) return
    const f = it.fecha
    if (!map.has(f)) {
      map.set(f, {
        fecha: f,
        dia_semana: it.dia_semana || '',
        facturasSet: new Set(),
        clientesSet: new Set(),
        cantidad: 0,
        monto_bs: 0,
        clientes: []
      })
    }
    const entry = map.get(f)
    const cid = it.cliente_id
    const cInfo = clientesPorIdMap.value.get(cid) || {}
    if (it.nro_factura && it.nro_factura !== 'S/F') entry.facturasSet.add(it.nro_factura)
    entry.clientesSet.add(cid)
    const cant = Number(it.cantidad || 0)
    const monto = Number(it.monto_bs || 0)
    entry.cantidad += cant
    entry.monto_bs += monto
    entry.clientes.push({
      cliente_id: cid,
      cliente: cInfo.cliente || `Cliente #${cid}`,
      dia_visita: cInfo.dia_visita || cInfo.dia || 'Sin Día',
      nro_factura: it.nro_factura || 'S/F',
      cantidad: cant,
      monto_bs: monto
    })
  })
  let list = Array.from(map.values()).map(e => ({
    ...e,
    facturas: Array.from(e.facturasSet).join(', ') || 'S/F',
    total_clientes: e.clientesSet.size,
    clientes: e.clientes.sort((a, b) => b.monto_bs - a.monto_bs)
  }))
  const q = busquedaSubProdVolumen.value.trim().toLowerCase()
  if (q) {
    list = list.filter(f =>
      String(f.fecha || '').includes(q) ||
      String(f.dia_semana || '').toLowerCase().includes(q) ||
      String(f.facturas || '').toLowerCase().includes(q)
    )
  }
  return list.sort((a, b) => String(a.fecha || '').localeCompare(String(b.fecha || '')))
}

function construirDetalleClienteDesdeVolumen(clienteId) {
  const prodMap = new Map()
  const fechaMap = new Map()
  ;(itemsVolumenRuta.value || []).forEach(it => {
    if (it.cliente_id !== clienteId) return
    const pKey = it.producto_key || it.producto || it.codigo
    const cant = Number(it.cantidad || 0)
    const monto = Number(it.monto_bs || 0)
    const pUnit = cant > 0 && monto > 0 ? monto / cant : 0

    if (!prodMap.has(pKey)) {
      prodMap.set(pKey, {
        codigo: it.codigo || 'S/C',
        producto: it.producto || 'Sin descripción',
        categoria: it.categoria || '',
        total_cantidad_mes_actual: 0,
        total_bs_mes_actual: 0,
        precio_ultima_compra: pUnit,
        compras_3m: [],
        compras_mes_actual: []
      })
    }
    const pEntry = prodMap.get(pKey)
    pEntry.total_cantidad_mes_actual += cant
    pEntry.total_bs_mes_actual += monto
    if (pUnit > 0) pEntry.precio_ultima_compra = pUnit
    pEntry.compras_mes_actual.push({
      fecha: it.fecha,
      nro_factura: it.nro_factura || 'S/F',
      cantidad: cant,
      precio_unitario: pUnit,
      monto_bs: monto,
      vendedor: ''
    })

    if (!fechaMap.has(it.fecha)) {
      fechaMap.set(it.fecha, {
        fecha: it.fecha,
        es_mes_actual: true,
        facturasSet: new Set(),
        total_cantidad: 0,
        total_bs: 0,
        items: []
      })
    }
    const fEntry = fechaMap.get(it.fecha)
    if (it.nro_factura && it.nro_factura !== 'S/F') fEntry.facturasSet.add(it.nro_factura)
    fEntry.total_cantidad += cant
    fEntry.total_bs += monto
    fEntry.items.push({
      codigo: it.codigo || 'S/C',
      producto: it.producto || 'Sin descripción',
      categoria: it.categoria || '',
      nro_factura: it.nro_factura || 'S/F',
      cantidad: cant,
      monto_bs: monto
    })
  })

  const productos = Array.from(prodMap.values()).map(p => ({
    ...p,
    precio_ultima_compra: p.total_cantidad_mes_actual > 0 && p.total_bs_mes_actual > 0
      ? p.total_bs_mes_actual / p.total_cantidad_mes_actual
      : p.precio_ultima_compra,
    compras_mes_actual: p.compras_mes_actual.sort((a, b) => String(b.fecha || '').localeCompare(String(a.fecha || '')))
  }))

  const fechas = Array.from(fechaMap.values())
    .map(f => ({
      ...f,
      facturas: Array.from(f.facturasSet).join(', ') || 'S/F',
      items: f.items.sort((a, b) => b.monto_bs - a.monto_bs)
    }))
    .sort((a, b) => String(b.fecha || '').localeCompare(String(a.fecha || '')))

  return { productos, fechas }
}

const ORDEN_DIAS_SEMANA = {
  LUNES: 1,
  LUN: 1,
  MARTES: 2,
  MAR: 2,
  MIERCOLES: 3,
  MIE: 3,
  JUEVES: 4,
  JUE: 4,
  VIERNES: 5,
  VIE: 5,
  SABADO: 6,
  SAB: 6,
  DOMINGO: 7,
  DOM: 7,
}

function obtenerClaveOrdenDias(valor) {
  const texto = String(valor || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toUpperCase()
    .trim()
  if (!texto || texto === 'SIN DIA') return [99]
  const partes = texto.split(/[,/;•]+/).map(p => p.trim()).filter(Boolean)
  const nums = partes
    .map(p => ORDEN_DIAS_SEMANA[p] ?? 98)
    .sort((x, y) => x - y)
  return nums.length > 0 ? nums : [99]
}

function compararDiasSemana(diaA, diaB) {
  const arrA = obtenerClaveOrdenDias(diaA)
  const arrB = obtenerClaveOrdenDias(diaB)
  const maxLen = Math.max(arrA.length, arrB.length)
  for (let i = 0; i < maxLen; i++) {
    const vA = arrA[i] ?? 0
    const vB = arrB[i] ?? 0
    if (vA !== vB) return vA - vB
  }
  return String(diaA || '').localeCompare(String(diaB || ''))
}

const diasRutaOrdenados = computed(() => {
  const col = sortDiasCol.value
  const dir = sortDiasDir.value === 'asc' ? 1 : -1
  return [...diasRuta.value].sort((a, b) => {
    if (col === 'fecha') {
      return dir * String(a.fecha || '').localeCompare(String(b.fecha || ''))
    }
    if (col === 'dia_semana') {
      const cmp = compararDiasSemana(a.dia_semana, b.dia_semana)
      if (cmp !== 0) return dir * cmp
      return String(a.fecha || '').localeCompare(String(b.fecha || ''))
    }
    if (col === 'total_clientes') {
      return dir * (Number(a.total_clientes || 0) - Number(b.total_clientes || 0))
    }
    if (col === 'venta_total') {
      return dir * (Number(a.venta_total || 0) - Number(b.venta_total || 0))
    }
    if (col === 'venta_acumulada') {
      return dir * (Number(a.venta_acumulada || 0) - Number(b.venta_acumulada || 0))
    }
    return 0
  })
})

const totalVentaDiasRuta = computed(() => {
  return diasRuta.value.reduce((acc, d) => acc + Number(d.venta_total || 0), 0)
})

const totalVentaCartera = computed(() => {
  return carteraClientes.value.reduce((acc, c) => acc + Number(c.monto_bs || 0), 0)
})

const totalVentaAcumuladaCartera = computed(() => {
  if (totales3mRuta.value?.venta_acumulada !== undefined && totales3mRuta.value?.venta_acumulada !== null) {
    return Number(totales3mRuta.value.venta_acumulada) || 0
  }
  return carteraClientes.value.reduce((acc, c) => acc + Number(c.venta_acumulada ?? c.monto_bs ?? 0), 0)
})

const totalCoberturaMinimaRuta = computed(() => {
  if (totales3mRuta.value?.cobertura_minima_clientes !== undefined && totales3mRuta.value?.cobertura_minima_clientes !== null) {
    return Number(totales3mRuta.value.cobertura_minima_clientes) || 0
  }
  return carteraClientes.value.filter(c => Boolean(c.cumple_cobertura_minima)).length
})

const pctCoberturaMinimaRuta = computed(() => {
  if (totales3mRuta.value?.pct_cobertura_minima !== undefined && totales3mRuta.value?.pct_cobertura_minima !== null) {
    return Number(totales3mRuta.value.pct_cobertura_minima) || 0
  }
  const total = carteraClientes.value.length
  return total > 0 ? Math.round((totalCoberturaMinimaRuta.value / total) * 1000) / 10 : 0
})

const totalObjetivoClientes = computed(() => {
  return carteraClientes.value.reduce((acc, c) => acc + Number(c.cuota_objetivo || 0), 0)
})

const totalObjetivoAlCorteRuta = computed(() => {
  if (totales3mRuta.value?.objetivo_al_corte !== undefined && totales3mRuta.value?.objetivo_al_corte !== null) {
    return Number(totales3mRuta.value.objetivo_al_corte) || 0
  }
  return carteraClientes.value.reduce((acc, c) => acc + objetivoAlCorteCliente(c), 0)
})

const totalSugeridoCartera = computed(() => {
  return carteraClientes.value.reduce((acc, c) => acc + Number(c.total_sugerido || 0), 0)
})

const totalSugeridoAlCorteRuta = computed(() => {
  if (totales3mRuta.value?.total_sugerido_al_corte !== undefined && totales3mRuta.value?.total_sugerido_al_corte !== null) {
    return Number(totales3mRuta.value.total_sugerido_al_corte) || 0
  }
  return carteraClientes.value.reduce((acc, c) => acc + sugeridoAlCorteCliente(c), 0)
})

const nombreMesActualCorto = computed(() => {
  const fc = store.filtrosAplicados?.fechaCorte || store.fechaCorte
  if (!fc) return 'Mes Actual'
  try {
    const d = new Date(fc + 'T00:00:00')
    const meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic']
    const m = meses[d.getMonth()] || ''
    const yy = String(d.getFullYear()).slice(-2)
    return `${m} ${yy}`
  } catch (e) {
    return 'Mes Actual'
  }
})

const filtroClientesTab = ref('compradores')
const vistaCobCore = ref('clientes') // 'clientes' | 'historico'
const agruparCobCorePorDia = ref(true)
const diasCobCoreExpandidos = ref({})
const busquedaClienteTexto = ref('')

const ORDEN_DIAS_VISITA = {
  'Lunes': 1,
  'Martes': 2,
  'Miércoles': 3,
  'Jueves': 4,
  'Viernes': 5,
  'Sábado': 6,
  'Domingo': 7,
  'Sin Día': 8,
}

function obtenerPrimerDiaVisita(diaStr) {
  if (!diaStr) return 'Sin Día'
  const primerToken = String(diaStr).split(/[,;/|]+/)[0].trim()
  if (!primerToken) return 'Sin Día'
  const norm = primerToken
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toUpperCase()
  if (norm.startsWith('LUN')) return 'Lunes'
  if (norm.startsWith('MAR')) return 'Martes'
  if (norm.startsWith('MIE')) return 'Miércoles'
  if (norm.startsWith('JUE')) return 'Jueves'
  if (norm.startsWith('VIE')) return 'Viernes'
  if (norm.startsWith('SAB')) return 'Sábado'
  if (norm.startsWith('DOM')) return 'Domingo'
  return 'Sin Día'
}

function toggleDiaCobCore(dia) {
  if (hayTextoSeleccionado()) return
  const estabaAbierto = Boolean(diasCobCoreExpandidos.value[dia])
  diasCobCoreExpandidos.value = estabaAbierto ? {} : { [dia]: true }
  clienteExpandidoId.value = null
  productoExpandidoKey.value = null
}

const hayDiaCobCoreExpandido = computed(() => {
  return Object.values(diasCobCoreExpandidos.value || {}).some(Boolean)
})

function esDiaCobCoreExpandido(dia) {
  return Boolean(diasCobCoreExpandidos.value[dia])
}

watch(rutaExpandida, () => {
  diasCobCoreExpandidos.value = {}
})

function cambiarVistaCobCore(vista) {
  if (vistaCobCore.value === vista) return
  vistaCobCore.value = vista
  productoExpandidoKey.value = null
  if (vista === 'clientes') {
    sortClientesCol.value = 'cuota_objetivo'
    sortClientesDir.value = 'desc'
    sortProdCol.value = 'monto_sugerido'
    sortProdDir.value = 'desc'
  } else {
    sortClientesCol.value = 'peso_3m'
    sortClientesDir.value = 'desc'
    sortProdCol.value = 'total_bs_3m'
    sortProdDir.value = 'desc'
  }
}

// Ordenamiento de clientes
const sortClientesCol = ref('monto_bs')
const sortClientesDir = ref('desc')

function ordenarClientes(col) {
  if (sortClientesCol.value === col) {
    sortClientesDir.value = sortClientesDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortClientesCol.value = col
    sortClientesDir.value = (col === 'cliente' || col === 'dia_visita' || col === 'orden_visita') ? 'asc' : 'desc'
  }
}

// Acordeón de clientes
const clienteExpandidoId = ref(null)
const cargandoAccordionCliente = ref(false)
const productoExpandidoKey = ref(null)

function toggleProductoExpandido(key) {
  if (hayTextoSeleccionado()) return
  productoExpandidoKey.value = productoExpandidoKey.value === key ? null : key
}

function puedeExpandirProductoCobCore(prod) {
  return tipoProductoCobCore(prod) !== 'innovacion'
}

function toggleProductoCobCore(prod) {
  if (!puedeExpandirProductoCobCore(prod)) return
  toggleProductoExpandido(prod.producto || prod.codigo)
}

function totalCliente3mCant(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p.total_cantidad_3m) || 0), 0)
}

function totalCliente3mBs(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p.total_bs_3m) || 0), 0)
}

function totalClienteSugeridoCant(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p.cant_sugerida) || 0), 0)
}

function totalClienteSugeridoBs(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p.monto_sugerido) || 0), 0)
}

function totalClienteMtdCant(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  if (modoActivo.value === 'cob_core') {
    return lista.reduce((sum, p) => sum + (Number(p.cant_match_mtd !== undefined ? p.cant_match_mtd : Math.min(p.total_cantidad_mes_actual || 0, p.cant_sugerida || 0)) || 0), 0)
  }
  return lista.reduce((sum, p) => sum + (Number(p.total_cantidad_mes_actual) || 0), 0)
}

function totalClienteMtdBs(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  if (modoActivo.value === 'cob_core') {
    return lista.reduce((sum, p) => sum + (Number(p.monto_match_mtd !== undefined ? p.monto_match_mtd : Math.min(p.total_bs_mes_actual || 0, p.monto_sugerido || 0)) || 0), 0)
  }
  return lista.reduce((sum, p) => sum + (Number(p.total_bs_mes_actual) || 0), 0)
}

function totalClienteVentaAcumuladaBs(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p.total_bs_mes_actual) || 0), 0)
}

function totalClienteVentaAcumuladaCant(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p.total_cantidad_mes_actual) || 0), 0)
}
const detalleClienteFechasMap = reactive({})
const modoHistorialCliente = ref('productos') // 'productos' | 'fechas'
const fechaClienteExpandida = ref(null)
const busquedaHistorialCliente = ref('')

function toggleFechaClienteExpandida(fecha) {
  if (hayTextoSeleccionado()) return
  fechaClienteExpandida.value = fechaClienteExpandida.value === fecha ? null : fecha
}

function fechasHistorialFiltradas(clienteId) {
  let datos = detalleClienteFechasMap[clienteId]?.fechas || []
  if (modoActivo.value !== 'cob_core') {
    datos = datos.filter(d => d.es_mes_actual)
  }
  if (!busquedaHistorialCliente.value.trim()) {
    return datos
  }
  const q = busquedaHistorialCliente.value.toLowerCase().trim()
  return datos.filter(d => {
    if (d.fecha.includes(q) || (d.facturas || '').toLowerCase().includes(q) || (d.vendedor || '').toLowerCase().includes(q)) {
      return true
    }
    return (d.items || []).some(item =>
      (item.producto || '').toLowerCase().includes(q) ||
      (item.codigo || '').toLowerCase().includes(q) ||
      (item.categoria || '').toLowerCase().includes(q)
    )
  })
}

function totalClienteFechasCant(clienteId) {
  return fechasHistorialFiltradas(clienteId).reduce((sum, f) => sum + (Number(f.total_cantidad) || 0), 0)
}

function totalClienteFechasBs(clienteId) {
  return fechasHistorialFiltradas(clienteId).reduce((sum, f) => sum + (Number(f.total_bs) || 0), 0)
}

const sortProdCol = ref('monto_sugerido')
const sortProdDir = ref('desc')

function ordenarProductos(col) {
  if (sortProdCol.value === col) {
    sortProdDir.value = sortProdDir.value === 'asc' ? 'desc' : 'asc'
  } else {
    sortProdCol.value = col
    sortProdDir.value = (col === 'codigo' || col === 'producto' || col === 'categoria' || col === 'ultima_fecha') ? 'asc' : 'desc'
  }
}

function productosHistorialFiltrados(clienteId) {
  const datos = detalleClienteFechasMap[clienteId]?.productos || []
  let lista = datos

  // Filtros reactivos exclusivos de Cobertura Core (idénticos a la regla de backend y API)
  if (modoActivo.value === 'cob_core') {
    const minCant = Number(store.cantidadMinima) || 1
    const minFrec = Number(store.frecuenciaMinima) || 1
    lista = lista.filter(p => {
      if (p.es_core_pareto) return true
      if ((Number(p.cant_sugerida) || 0) > 0) return true
      if ((Number(p.total_cantidad_mes_actual) || 0) > 0) return true
      const cHist = Number(p.total_cantidad_3m) || 0
      const frec = Number(p.meses_distintos_3m ?? p.frecuencia_compra) || 0
      return (cHist >= minCant && frec >= minFrec)
    })
  } else {
    // Volumen General y Cobertura 100%: solo productos efectivamente facturados en el período
    lista = lista.filter(p => (Number(p.total_cantidad_mes_actual) || 0) > 0 || (Number(p.total_bs_mes_actual) || 0) > 0)
  }

  if (busquedaHistorialCliente.value.trim()) {
    const q = busquedaHistorialCliente.value.toLowerCase().trim()
    lista = lista.filter(p =>
      (p.producto || '').toLowerCase().includes(q) ||
      (p.codigo || '').toLowerCase().includes(q) ||
      (p.categoria || '').toLowerCase().includes(q) ||
      (p.facturas || '').toLowerCase().includes(q)
    )
  }
  const col = sortProdCol.value
  const dir = sortProdDir.value === 'asc' ? 1 : -1
  const ordenGrupoCobCore = { habito: 1, infaltable: 2, innovacion: 3, otro: 4 }
  return [...lista].sort((a, b) => {
    if (modoActivo.value === 'cob_core') {
      const gA = ordenGrupoCobCore[tipoProductoCobCore(a)] ?? 9
      const gB = ordenGrupoCobCore[tipoProductoCobCore(b)] ?? 9
      if (gA !== gB) {
        return gA - gB
      }
    }
    if (col === 'producto' || col === 'codigo' || col === 'categoria' || col === 'ultima_fecha') {
      return dir * String(a[col] || '').localeCompare(String(b[col] || ''))
    }
    if (col.startsWith('prod_mes_')) {
      const ym = col.slice(9)
      return dir * (Number(a.por_mes?.[ym] || 0) - Number(b.por_mes?.[ym] || 0))
    }
    if (col === 'estado_cobertura') {
      const rank = p => (p.cumple_sugerido ? 3 : (p.compro_mes_actual ? 2 : 1))
      return dir * (rank(a) - rank(b))
    }
    if (col === 'monto_match_mtd') {
      return dir * (montoMatchProductoCobCore(a) - montoMatchProductoCobCore(b))
    }
    return dir * (Number(a[col] || 0) - Number(b[col] || 0))
  })
}

function totalProdCol(clienteId, col) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p[col]) || 0), 0)
}

function totalProdMes(clienteId, ym) {
  if (!ym) return 0
  const lista = productosHistorialFiltrados(clienteId)
  return lista.reduce((sum, p) => sum + (Number(p.por_mes?.[ym]) || 0), 0)
}

function totalSkusCubiertosFiltrados(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.filter(p => (p.cant_sugerida || 0) > 0 && p.compro_mes_actual).length
}

function totalSkusSugeridosFiltrados(clienteId) {
  const lista = productosHistorialFiltrados(clienteId)
  return lista.filter(p => (p.cant_sugerida || 0) > 0).length
}

async function toggleClienteAccordion(cliente, ruta) {
  if (hayTextoSeleccionado()) return
  if (clienteExpandidoId.value === cliente.cliente_id) {
    clienteExpandidoId.value = null
    return
  }

  clienteExpandidoId.value = cliente.cliente_id
  busquedaHistorialCliente.value = ''
  modoHistorialCliente.value = 'productos'
  fechaClienteExpandida.value = null
  productoExpandidoKey.value = null
  if (modoActivo.value !== 'cob_core') {
    sortProdCol.value = 'total_bs_mes_actual'
    sortProdDir.value = 'desc'
  }

  const kpiCliCache = modoActivo.value !== 'resumen' ? modoActivo.value : (store.kpiActivo || 'vol_general')
  const fCorteCliCache = store.filtrosAplicados?.fechaCorte || store.fechaCorte || ''
  const claveDetalleCli = `${kpiCliCache}|${ruta || ''}|${cliente.cliente_id}|${fCorteCliCache}`

  if (detalleClienteFechasMap[cliente.cliente_id]) {
    return
  }
  if (cumplimientoMemoriaCache.detalleClientePorClave[claveDetalleCli]) {
    detalleClienteFechasMap[cliente.cliente_id] = cumplimientoMemoriaCache.detalleClientePorClave[claveDetalleCli]
    return
  }

  // En Volumen General, usar directamente las transacciones del desglose (instantáneo y 100% consistente con la Ruta/Vendedor)
  if (esVolumenKpi.value && itemsVolumenRuta.value.length > 0) {
    detalleClienteFechasMap[cliente.cliente_id] = construirDetalleClienteDesdeVolumen(cliente.cliente_id)
    return
  }

  cargandoAccordionCliente.value = true
  try {
    const kpiParaDetalle = modoActivo.value !== 'resumen' ? modoActivo.value : (store.kpiActivo || 'vol_general')
    const res = await axios.post(`${apiBaseNormalized.value}/cliente-detalle-fechas`, {
      cliente_id: cliente.cliente_id,
      ruta,
      fecha_inicio: store.filtrosAplicados?.fechaInicio || store.fechaInicio,
      fecha_corte: store.filtrosAplicados?.fechaCorte || store.fechaCorte,
      kpi: kpiParaDetalle,
      omitir_unitarios_3m: Boolean(store.omitirUnitarios3m),
      meses_historico: Number(store.mesesHistorico) || 3,
      frecuencia_minima: Number(store.frecuenciaMinima) || 1,
      cantidad_minima: Number(store.cantidadMinima) || 1,
      cuota_objetivo: Number(cliente.cuota_objetivo) || 0,
      dia_visita: cliente.dia_visita || cliente.dia || ''
    })
    detalleClienteFechasMap[cliente.cliente_id] = res.data
    cumplimientoMemoriaCache.detalleClientePorClave[claveDetalleCli] = res.data
  } catch (err) {
    console.error('Error al cargar detalle fechas cliente:', err)
  } finally {
    cargandoAccordionCliente.value = false
  }
}

const clientesCubiertos = computed(() => {
  return carteraClientes.value.filter(c => c.tiene_logro)
})

const clientesBajoUmbral = computed(() => {
  return carteraClientes.value.filter(c => !c.tiene_logro && ((c.monto_bs || 0) > 0 || (c.cantidad || 0) > 0))
})

const clientesConCompra = computed(() => {
  return carteraClientes.value.filter(c => c.tiene_logro || (c.cantidad || 0) > 0 || (c.monto_bs || 0) > 0)
})

const clientesSinCompra = computed(() => {
  return carteraClientes.value.filter(c => !c.tiene_logro && (c.monto_bs || 0) <= 0 && (c.cantidad || 0) <= 0)
})

const clientesSinCobertura = computed(() => {
  return carteraClientes.value.filter(c => !c.tiene_logro)
})

const totalCantidadCartera = computed(() => {
  return carteraClientes.value.reduce((acc, c) => acc + Number(c.cantidad || 0), 0)
})

const clientesConHistorico = computed(() => {
  return carteraClientes.value.filter(c => (c.total_monto_3m || 0) > 0)
})

const clientesRutaFiltrados = computed(() => {
  let lista = carteraClientes.value
  if (filtroClientesTab.value === 'compradores') {
    lista = esCobertura.value ? clientesCubiertos.value : clientesConCompra.value
  } else if (filtroClientesTab.value === 'bajo_umbral') {
    lista = clientesBajoUmbral.value
  } else if (filtroClientesTab.value === 'sin_compra') {
    lista = clientesSinCompra.value
  } else if (filtroClientesTab.value === 'con_historico') {
    lista = clientesConHistorico.value
  }
  if (busquedaClienteTexto.value.trim()) {
    const q = busquedaClienteTexto.value.toLowerCase().trim()
    lista = lista.filter(c =>
      String(c.cliente_id || '').includes(q) ||
      String(c.cliente || '').toLowerCase().includes(q) ||
      String(c.vendedor || '').toLowerCase().includes(q) ||
      String(c.dia || c.dia_visita || '').toLowerCase().includes(q)
    )
  }

  const copia = [...lista]
  const col = sortClientesCol.value
  const dir = sortClientesDir.value === 'asc' ? 1 : -1

  copia.sort((a, b) => {
    if (col === 'cliente_id') {
      return dir * (Number(a.cliente_id || 0) - Number(b.cliente_id || 0))
    }
    if (col === 'cliente') {
      return dir * String(a.cliente || '').localeCompare(String(b.cliente || ''))
    }
    if (col === 'dia_visita') {
      const cmp = compararDiasSemana(a.dia_visita || a.dia, b.dia_visita || b.dia)
      if (cmp !== 0) return dir * cmp
      return Number(b.monto_bs || 0) - Number(a.monto_bs || 0)
    }
    if (col === 'tiene_logro') {
      const rankEstado = c => (c.tiene_logro ? 2 : (((c.monto_bs || 0) > 0 || (c.cantidad || 0) > 0) ? 1 : 0))
      const logroA = rankEstado(a)
      const logroB = rankEstado(b)
      if (logroA !== logroB) {
        return dir * (logroA - logroB)
      }
      return Number(b.monto_bs || 0) - Number(a.monto_bs || 0)
    }
    if (col === 'monto_bs') {
      return dir * (Number(a.monto_bs || 0) - Number(b.monto_bs || 0))
    }
    if (col === 'venta_acumulada') {
      return dir * (Number(a.venta_acumulada ?? a.monto_bs ?? 0) - Number(b.venta_acumulada ?? b.monto_bs ?? 0))
    }
    if (col === 'cantidad') {
      return dir * (Number(a.cantidad || 0) - Number(b.cantidad || 0))
    }
    if (col === 'pct_ruta') {
      return dir * (Number(a.pct_ruta || 0) - Number(b.pct_ruta || 0))
    }
    if (col.startsWith('mes_')) {
      const ym = col.slice(4)
      const valA = Number(a.meses_bs?.[ym] ?? a[col] ?? 0)
      const valB = Number(b.meses_bs?.[ym] ?? b[col] ?? 0)
      if (valA !== valB) return dir * (valA - valB)
    }
    if (col === 'monto_mes_1') {
      return dir * (Number(a.monto_mes_1 || 0) - Number(b.monto_mes_1 || 0))
    }
    if (col === 'monto_mes_2') {
      return dir * (Number(a.monto_mes_2 || 0) - Number(b.monto_mes_2 || 0))
    }
    if (col === 'monto_mes_3') {
      return dir * (Number(a.monto_mes_3 || 0) - Number(b.monto_mes_3 || 0))
    }
    if (col === 'total_monto_3m') {
      return dir * (Number(a.total_monto_3m || 0) - Number(b.total_monto_3m || 0))
    }
    if (col === 'peso_3m') {
      return dir * (Number(a.peso_3m || 0) - Number(b.peso_3m || 0))
    }
    if (col === 'cumple_cobertura_minima') {
      const rankCob = c => (c.cumple_cobertura_minima ? 2 : ((Number(c.venta_acumulada ?? c.monto_bs ?? 0) > 0) ? 1 : 0))
      const rA = rankCob(a)
      const rB = rankCob(b)
      if (rA !== rB) return dir * (rA - rB)
      return dir * (Number(a.venta_acumulada ?? a.monto_bs ?? 0) - Number(b.venta_acumulada ?? b.monto_bs ?? 0))
    }
    if (col === 'total_sugerido') {
      return dir * (Number(a.total_sugerido || 0) - Number(b.total_sugerido || 0))
    }
    if (col === 'cuota_objetivo') {
      return dir * (Number(a.cuota_objetivo || 0) - Number(b.cuota_objetivo || 0))
    }
    if (col === 'brecha') {
      const bA = a.brecha !== undefined ? Number(a.brecha) : (Number(a.cuota_objetivo || 0) - Number(a.total_sugerido || 0))
      const bB = b.brecha !== undefined ? Number(b.brecha) : (Number(b.cuota_objetivo || 0) - Number(b.total_sugerido || 0))
      return dir * (bA - bB)
    }
    if (col === 'pct_avance_sugerido') {
      return dir * (pctAvanceClienteSugerido(a) - pctAvanceClienteSugerido(b))
    }
    if (col === 'pct_aporte_sugerido_ruta') {
      return dir * (pctAporteSugeridoRuta(a) - pctAporteSugeridoRuta(b))
    }
    return 0
  })

  return copia
})

function sugeridoAlCorteCliente(cli) {
  if (cli?.total_sugerido_al_corte !== undefined && cli?.total_sugerido_al_corte !== null) {
    return Number(cli.total_sugerido_al_corte) || 0
  }
  const sugMes = Number(cli?.total_sugerido) || 0
  if (sugMes <= 0) return 0
  const dia = obtenerPrimerDiaVisita(cli?.dia_visita || cli?.dia)
  const casillas = casillasVisitasMesCobCore(dia)
  if (casillas.length === 0) return sugMes
  const pasadas = casillas.filter(c => c.yaPaso).length
  return Math.round(((sugMes / casillas.length) * pasadas) * 100) / 100
}

function objetivoAlCorteCliente(cli) {
  if (cli?.cuota_objetivo_al_corte !== undefined && cli?.cuota_objetivo_al_corte !== null) {
    return Number(cli.cuota_objetivo_al_corte) || 0
  }
  const objMes = Number(cli?.cuota_objetivo) || 0
  if (objMes <= 0) return 0
  const dia = obtenerPrimerDiaVisita(cli?.dia_visita || cli?.dia)
  const casillas = casillasVisitasMesCobCore(dia)
  if (casillas.length === 0) return objMes
  const pasadas = casillas.filter(c => c.yaPaso).length
  return Math.round(((objMes / casillas.length) * pasadas) * 100) / 100
}

function pctAvanceClienteObjetivo(cli) {
  const objCorte = objetivoAlCorteCliente(cli)
  const ventaAcum = Number(cli?.venta_acumulada ?? cli?.monto_bs) || 0
  return objCorte > 0 ? Math.round((ventaAcum / objCorte) * 1000) / 10 : 0
}

const gruposDiaCobCore = computed(() => {
  if (modoActivo.value !== 'cob_core') return []
  const mapDias = new Map()

  carteraClientes.value.forEach(cli => {
    const dia = obtenerPrimerDiaVisita(cli.dia_visita || cli.dia)
    if (!mapDias.has(dia)) {
      const casillas = casillasVisitasMesCobCore(dia)
      const jornadasMes = cli?.jornadas_mes_dia !== undefined ? Number(cli.jornadas_mes_dia) : casillas.length
      const jornadasCorte = cli?.jornadas_corte_dia !== undefined ? Number(cli.jornadas_corte_dia) : casillas.filter(c => c.yaPaso).length
      mapDias.set(dia, {
        dia,
        orden: ORDEN_DIAS_VISITA[dia] ?? 99,
        clientes: [],
        total_clientes: 0,
        cobertura_minima: 0,
        pct_cobertura_minima: 0,
        total_sugerido: 0,
        total_sugerido_al_corte: 0,
        sugerido_por_jornada: 0,
        total_objetivo: 0,
        total_objetivo_al_corte: 0,
        jornadas_mes: jornadasMes,
        jornadas_corte: jornadasCorte,
        objetivo_por_jornada: 0,
        total_mtd: 0,
        total_venta_acumulada: 0,
        pct_avance: 0,
      })
    }
    const g = mapDias.get(dia)
    g.clientes.push(cli)
    g.total_clientes++
    if (cli.cumple_cobertura_minima) {
      g.cobertura_minima++
    }
    g.total_sugerido += Number(cli.total_sugerido || 0)
    g.total_sugerido_al_corte += sugeridoAlCorteCliente(cli)
    g.total_objetivo += Number(cli.cuota_objetivo || 0)
    g.total_objetivo_al_corte += objetivoAlCorteCliente(cli)
    g.total_mtd += Number(cli.monto_bs || 0)
    g.total_venta_acumulada += Number(cli.venta_acumulada ?? cli.monto_bs ?? 0)
  })

  return Array.from(mapDias.values())
    .map(g => {
      const sugCorte = Math.round(g.total_sugerido_al_corte * 100) / 100
      const sugPorJornada = g.jornadas_mes > 0 ? Math.round((g.total_sugerido / g.jornadas_mes) * 100) / 100 : 0
      const objCorte = Math.round(g.total_objetivo_al_corte * 100) / 100
      const objPorJornada = g.jornadas_mes > 0 ? Math.round((g.total_objetivo / g.jornadas_mes) * 100) / 100 : 0
      const pctCobMin = g.total_clientes > 0 ? Math.round((g.cobertura_minima / g.total_clientes) * 1000) / 10 : 0
      return {
        ...g,
        pct_cobertura_minima: pctCobMin,
        total_sugerido_al_corte: sugCorte,
        sugerido_por_jornada: sugPorJornada,
        total_objetivo_al_corte: objCorte,
        objetivo_por_jornada: objPorJornada,
        pct_avance: objCorte > 0 ? Number(((g.total_venta_acumulada / objCorte) * 100).toFixed(2)) : 0,
      }
    })
    .sort((a, b) => a.orden - b.orden)
})

const MAPA_DIA_A_JS_DOW = {
  DOMINGO: 0,
  LUNES: 1,
  MARTES: 2,
  MIERCOLES: 3,
  JUEVES: 4,
  VIERNES: 5,
  SABADO: 6,
}

function casillasVisitasMesCobCore(diaLabel) {
  const diaKey = String(diaLabel || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toUpperCase()
    .trim()
  const targetDow = MAPA_DIA_A_JS_DOW[diaKey]
  if (targetDow === undefined) return []

  const fechaRefRaw = store.filtrosAplicados?.fechaCorte || store.fechaCorte || props.fecha_corte_default || ''
  let fechaRef = String(fechaRefRaw).slice(0, 10)
  if (!/^\d{4}-\d{2}-\d{2}$/.test(fechaRef)) {
    const now = new Date()
    const y = now.getFullYear()
    const m = String(now.getMonth() + 1).padStart(2, '0')
    const d = String(now.getDate()).padStart(2, '0')
    fechaRef = `${y}-${m}-${d}`
  }

  const [yearStr, monthStr] = fechaRef.split('-')
  const year = Number(yearStr)
  const month = Number(monthStr)
  if (!year || !month) return []

  const ultimoDia = new Date(year, month, 0).getDate()
  const casillas = []
  for (let d = 1; d <= ultimoDia; d++) {
    const dt = new Date(year, month - 1, d)
    if (dt.getDay() === targetDow) {
      const dd = String(d).padStart(2, '0')
      const fechaIso = `${yearStr}-${monthStr}-${dd}`
      casillas.push({
        fecha: fechaIso,
        diaNum: dd,
        fechaFmt: `${dd}/${monthStr}/${yearStr}`,
        yaPaso: fechaIso <= fechaRef,
      })
    }
  }
  return casillas
}

const ESTADOS_VISITA_COBCORE = {
  PREVENTA: {
    letra: 'P',
    etiqueta: 'Preventa',
    clases: 'bg-emerald-500 text-white border-emerald-600 shadow-2xs',
  },
  SIN_DINERO: {
    letra: 'D',
    etiqueta: 'Sin Dinero',
    clases: 'bg-rose-500 text-white border-rose-600 shadow-2xs',
  },
  TIENDA_CERRADA: {
    letra: 'C',
    etiqueta: 'Tienda Cerrada',
    clases: 'bg-rose-500 text-white border-rose-600 shadow-2xs',
  },
  AUSENTE: {
    letra: 'A',
    etiqueta: 'Ausente',
    clases: 'bg-rose-500 text-white border-rose-600 shadow-2xs',
  },
  CON_STOCK: {
    letra: 'S',
    etiqueta: 'Con Stock',
    clases: 'bg-rose-500 text-white border-rose-600 shadow-2xs',
  },
}

function estadoCasillaVisitaCobCore(cli, cas) {
  const reg = cli?.visitas_mes?.[cas.fecha] || null

  // Si existe registro de visita (incluso hoy), mostrar su estado real
  if (reg && ESTADOS_VISITA_COBCORE[reg.estado]) {
    const meta = ESTADOS_VISITA_COBCORE[reg.estado]
    const partes = [`${cas.fechaFmt} · ${meta.etiqueta}`]
    if (reg.estado === 'PREVENTA' && Number(reg.monto || 0) > 0) {
      partes.push(`Bs ${formatNum(reg.monto, 2)}`)
    }
    if (reg.hora) {
      partes.push(reg.hora)
    }
    if (reg.fuente) {
      partes.push(`[${reg.fuente}]`)
    }
    return {
      letra: meta.letra,
      clases: meta.clases,
      tooltip: partes.join(' · '),
    }
  }

  // Día aún no transcurrido → casilla blanca vacía
  if (!cas.yaPaso) {
    return {
      letra: '',
      clases: 'bg-white text-transparent border-black/[0.18]',
      tooltip: `${cas.fechaFmt} · Pendiente`,
    }
  }

  // Día ya pasó y no hubo registro ni en fact_visitas ni en visitas
  return {
    letra: '×',
    clases: 'bg-rose-500 text-white border-rose-600 shadow-2xs',
    tooltip: `${cas.fechaFmt} · No visitado`,
  }
}

function clientesDelDiaFiltrados(grupo) {
  let lista = grupo?.clientes || []
  if (busquedaClienteTexto.value.trim()) {
    const q = busquedaClienteTexto.value.toLowerCase().trim()
    lista = lista.filter(c =>
      String(c.cliente_id || '').includes(q) ||
      String(c.cliente || '').toLowerCase().includes(q) ||
      String(c.vendedor || '').toLowerCase().includes(q)
    )
  }

  const copia = [...lista]
  const col = sortClientesCol.value
  const dir = sortClientesDir.value === 'asc' ? 1 : -1

  copia.sort((a, b) => {
    if (col === 'orden_visita') {
      const ordA = a.orden_visita !== null && Number(a.orden_visita) > 0 ? Number(a.orden_visita) : null
      const ordB = b.orden_visita !== null && Number(b.orden_visita) > 0 ? Number(b.orden_visita) : null
      if (ordA !== null && ordB !== null && ordA !== ordB) {
        return dir * (ordA - ordB)
      }
      if (ordA !== null && ordB === null) return -1
      if (ordA === null && ordB !== null) return 1
      return Number(b.total_sugerido || 0) - Number(a.total_sugerido || 0)
    }
    if (col === 'cliente_id') {
      return dir * (Number(a.cliente_id || 0) - Number(b.cliente_id || 0))
    }
    if (col === 'cliente') {
      return dir * String(a.cliente || '').localeCompare(String(b.cliente || ''))
    }
    if (col === 'cumple_cobertura_minima') {
      const rankCob = c => (c.cumple_cobertura_minima ? 2 : ((Number(c.venta_acumulada ?? c.monto_bs ?? 0) > 0) ? 1 : 0))
      const rA = rankCob(a)
      const rB = rankCob(b)
      if (rA !== rB) return dir * (rA - rB)
      return dir * (Number(a.venta_acumulada ?? a.monto_bs ?? 0) - Number(b.venta_acumulada ?? b.monto_bs ?? 0))
    }
    if (col === 'total_sugerido') {
      return dir * (Number(a.total_sugerido || 0) - Number(b.total_sugerido || 0))
    }
    if (col === 'cuota_objetivo') {
      return dir * (objetivoAlCorteCliente(a) - objetivoAlCorteCliente(b))
    }
    if (col === 'monto_bs') {
      return dir * (Number(a.monto_bs || 0) - Number(b.monto_bs || 0))
    }
    if (col === 'venta_acumulada') {
      return dir * (Number(a.venta_acumulada ?? a.monto_bs ?? 0) - Number(b.venta_acumulada ?? b.monto_bs ?? 0))
    }
    if (col === 'pct_avance_sugerido') {
      return dir * (pctAvanceClienteObjetivo(a) - pctAvanceClienteObjetivo(b))
    }
    const ordA = a.orden_visita !== null && Number(a.orden_visita) > 0 ? Number(a.orden_visita) : 999999
    const ordB = b.orden_visita !== null && Number(b.orden_visita) > 0 ? Number(b.orden_visita) : 999999
    if (ordA !== ordB) return ordA - ordB
    return Number(b.total_sugerido || 0) - Number(a.total_sugerido || 0)
  })

  return copia
}

function montoMatchProductoCobCore(prod) {
  const sug = Number(prod?.monto_sugerido) || 0
  if (sug <= 0) return 0
  return prod?.monto_match_mtd !== undefined
    ? Number(prod.monto_match_mtd) || 0
    : Math.min(Number(prod?.total_bs_mes_actual) || 0, sug)
}

function cantMatchProductoCobCore(prod) {
  const cantSug = Number(prod?.cant_sugerida) || 0
  if (cantSug <= 0) return 0
  return prod?.cant_match_mtd !== undefined
    ? Number(prod.cant_match_mtd) || 0
    : Math.min(Number(prod?.total_cantidad_mes_actual) || 0, cantSug)
}

function tipoProductoCobCore(prod) {
  if ((Number(prod?.cant_sugerida) || 0) > 0) {
    return prod?.es_core_pareto ? 'infaltable' : 'habito'
  }
  if ((Number(prod?.total_cantidad_mes_actual) || 0) > 0) {
    return 'innovacion'
  }
  return 'otro'
}

function pctAvanceProductoCobCore(prod) {
  const sug = Number(prod?.monto_sugerido) || 0
  if (sug <= 0) return 0
  return Math.round((montoMatchProductoCobCore(prod) / sug) * 1000) / 10
}

const diasVisitaAvanceExpandidos = ref({})

function toggleDiaVisitaAvance(dia) {
  if (hayTextoSeleccionado()) return
  const estabaAbierto = Boolean(diasVisitaAvanceExpandidos.value[dia])
  diasVisitaAvanceExpandidos.value = estabaAbierto ? {} : { [dia]: true }
  clienteExpandidoId.value = null
}

const hayDiaVisitaAvanceExpandido = computed(() => {
  if (busquedaClienteTexto.value.trim()) return false
  return Object.values(diasVisitaAvanceExpandidos.value || {}).some(Boolean)
})

function esDiaVisitaAvanceExpandido(dia) {
  if (busquedaClienteTexto.value.trim()) return true
  return Boolean(diasVisitaAvanceExpandidos.value[dia])
}

watch([rutaExpandida, vendedorExpandido], () => {
  diasVisitaAvanceExpandidos.value = {}
})

const gruposDiaClientesRuta = computed(() => {
  const listaFiltrada = clientesRutaFiltrados.value || []
  const totalVentaGlobal = Number(totalVentaCartera.value || 0)

  const conteosDiaBase = new Map()
  if (esCobertura.value) {
    let baseLista = carteraClientes.value || []
    const q = busquedaClienteTexto.value.toLowerCase().trim()
    if (q) {
      baseLista = baseLista.filter(c =>
        String(c.cliente_id || '').includes(q) ||
        String(c.cliente || '').toLowerCase().includes(q) ||
        String(c.vendedor || '').toLowerCase().includes(q) ||
        String(c.dia || c.dia_visita || '').toLowerCase().includes(q)
      )
    }
    baseLista.forEach(cli => {
      const dia = obtenerPrimerDiaVisita(cli.dia_visita || cli.dia)
      if (!conteosDiaBase.has(dia)) {
        conteosDiaBase.set(dia, { padron: 0, cubiertos: 0, bajo_umbral: 0, sin_compra: 0 })
      }
      const st = conteosDiaBase.get(dia)
      st.padron++
      const monto = Number(cli.monto_bs || 0)
      const cant = Number(cli.cantidad || 0)
      if (cli.tiene_logro) {
        st.cubiertos++
      } else if (monto > 0 || cant > 0) {
        st.bajo_umbral++
      } else {
        st.sin_compra++
      }
    })
  }

  const mapDias = new Map()
  listaFiltrada.forEach(cli => {
    const dia = obtenerPrimerDiaVisita(cli.dia_visita || cli.dia)
    if (!mapDias.has(dia)) {
      const base = conteosDiaBase.get(dia)
      mapDias.set(dia, {
        dia,
        orden: ORDEN_DIAS_VISITA[dia] ?? 99,
        clientes: [],
        total_clientes: 0,
        padron: base ? base.padron : 0,
        cubiertos: base ? base.cubiertos : 0,
        bajo_umbral: base ? base.bajo_umbral : 0,
        sin_compra: base ? base.sin_compra : 0,
        total_monto_bs: 0,
        total_cantidad: 0,
      })
    }
    const g = mapDias.get(dia)
    g.clientes.push(cli)
    g.total_clientes++
    const monto = Number(cli.monto_bs || 0)
    const cant = Number(cli.cantidad || 0)
    g.total_monto_bs += monto
    g.total_cantidad += cant

    if (!esCobertura.value) {
      g.padron++
      if (cli.tiene_logro) {
        g.cubiertos++
      } else if (monto > 0 || cant > 0) {
        g.bajo_umbral++
      } else {
        g.sin_compra++
      }
    }
  })

  return Array.from(mapDias.values())
    .map(g => {
      const monto = Math.round(g.total_monto_bs * 100) / 100
      return {
        ...g,
        total_monto_bs: monto,
        pct_cobertura: g.padron > 0 ? Math.round((g.cubiertos / g.padron) * 1000) / 10 : 0,
        pct_ruta: totalVentaGlobal > 0 ? Math.round((monto / totalVentaGlobal) * 1000) / 10 : 0,
      }
    })
    .sort((a, b) => a.orden - b.orden)
})

const totalesCoberturaDia = computed(() => {
  const grupos = gruposDiaClientesRuta.value || []
  const padron = grupos.reduce((acc, g) => acc + Number(g.padron || 0), 0)
  const cubiertos = grupos.reduce((acc, g) => acc + Number(g.cubiertos || 0), 0)
  const bajo_umbral = grupos.reduce((acc, g) => acc + Number(g.bajo_umbral || 0), 0)
  const sin_compra = grupos.reduce((acc, g) => acc + Number(g.sin_compra || 0), 0)
  const pct_avance = padron > 0 ? Math.round((cubiertos / padron) * 1000) / 10 : 0
  return { padron, cubiertos, bajo_umbral, sin_compra, pct_avance }
})

const totalVentaClientesFiltrados = computed(() => {
  return clientesRutaFiltrados.value.reduce((acc, c) => acc + Number(c.monto_bs || 0), 0)
})

const totalCantidadClientesFiltrados = computed(() => {
  return clientesRutaFiltrados.value.reduce((acc, c) => acc + Number(c.cantidad || 0), 0)
})

const totalPctClientesFiltrados = computed(() => {
  const tot = Number(totalVentaCartera.value || 0)
  if (tot <= 0) return 0
  return Math.round((totalVentaClientesFiltrados.value / tot) * 1000) / 10
})

const filasTablaClientes = computed(() => {
  const filas = []
  gruposDiaClientesRuta.value.forEach(grupo => {
    filas.push({
      tipo: 'dia',
      key: `dia_${grupo.dia}`,
      grupo,
    })
    if (esDiaVisitaAvanceExpandido(grupo.dia)) {
      grupo.clientes.forEach((cli, idx) => {
        filas.push({
          tipo: 'cliente',
          key: `cli_${grupo.dia}_${cli.cliente_id}`,
          cli,
          cidx: idx,
        })
      })
    }
  })
  return filas
})

function pctAvanceClienteSugerido(cli) {
  if (cli?.pct_avance_sugerido !== undefined && cli?.pct_avance_sugerido !== null) {
    return Number(cli.pct_avance_sugerido) || 0
  }
  const sug = Number(cli?.total_sugerido) || 0
  const mtd = Number(cli?.monto_bs) || 0
  return sug > 0 ? Math.round((mtd / sug) * 1000) / 10 : 0
}

function pctAporteSugeridoRuta(cli) {
  if (cli?.pct_aporte_sugerido_ruta !== undefined && cli?.pct_aporte_sugerido_ruta !== null) {
    return Number(cli.pct_aporte_sugerido_ruta) || 0
  }
  const totSug = Number(totales3mRuta.value?.total_sugerido || totalSugeridoCartera.value) || 0
  const mtd = Number(cli?.monto_bs) || 0
  return totSug > 0 ? Math.round((mtd / totSug) * 10000) / 100 : 0
}

const pctAvanceTotalRutaSugerido = computed(() => {
  const totSug = Number(totales3mRuta.value?.total_sugerido || totalSugeridoCartera.value) || 0
  const totMtd = Number(totalVentaCartera.value) || 0
  return totSug > 0 ? Math.round((totMtd / totSug) * 10000) / 100 : 0
})

const pctAvanceTotalRutaObjetivo = computed(() => {
  const totObjCorte = Number(totalObjetivoAlCorteRuta.value) || 0
  const totVentaAcum = Number(totalVentaAcumuladaCartera.value) || 0
  return totObjCorte > 0 ? Math.round((totVentaAcum / totObjCorte) * 10000) / 100 : 0
})

const modalInfoKpiVisible = ref(false)
const kpiInfoActivo = ref(null)

const modalFotosVisible = ref(false)
const clienteParaFotos = ref(null)

function abrirModalFotos(cli) {
  clienteParaFotos.value = cli
  modalFotosVisible.value = true
}

function urlMapaInfaltables(cli, ruta) {
  const params = new URLSearchParams()
  if (cli?.cliente_id) params.set('cliente_id', String(cli.cliente_id))
  const r = ruta || cli?.ruta || ''
  if (r) params.set('ruta', String(r))
  const fc = store.filtrosAplicados?.fechaCorte || store.fechaCorte || ''
  if (fc) params.set('fecha_corte', String(fc))
  params.set('radio', '1000')
  return `/supervisor/nexo/mapa-infaltables?${params.toString()}`
}

function cerrarModalFotos() {
  modalFotosVisible.value = false
  clienteParaFotos.value = null
}

const kpiActualObj = computed(() => {
  return kpisLista.find(k => k.id === modoActivo.value) || kpisLista[0]
})

async function descargarPdfSinCompraRuta(itemRuta) {
  const rutaNombre = rutaExpandida.value || itemRuta?.ruta || 'Sin Ruta'
  const vendedor = itemRuta?.vendedor || 'No Asignado'
  const canal = canalRutaActual.value || itemRuta?.canal || 'SC'
  const fechaCorte = store.filtrosAplicados?.fechaCorte || store.fechaCorte || ''
  const kpiNombre = kpiActualObj.value?.nombre || 'Cobertura'
  const reglaMin = reglaCoberturaRuta.value?.min || 0

  let listaParaExportar = clientesSinCobertura.value

  if (busquedaClienteTexto.value.trim()) {
    const q = busquedaClienteTexto.value.toLowerCase().trim()
    listaParaExportar = listaParaExportar.filter(c =>
      String(c.cliente_id || '').includes(q) ||
      String(c.cliente || '').toLowerCase().includes(q) ||
      String(c.vendedor || '').toLowerCase().includes(q) ||
      String(c.dia || c.dia_visita || '').toLowerCase().includes(q)
    )
  }

  const { exportarPdfClientesSinCompra } = await import('@/Utils/exportPdfSinCompra')
  exportarPdfClientesSinCompra({
    ruta: rutaNombre,
    vendedor,
    canal,
    fechaCorte,
    kpiNombre,
    reglaMin,
    clientes: listaParaExportar
  })
}

const esCobertura = computed(() => {
  return kpiActualObj.value?.tipo === 'COBERTURA'
})

const rutasFiltradas = computed(() => {
  let lista = store.datosCumplimiento?.rutas || []
  const q = String(store.filtrosAplicados?.busqueda || '').toLowerCase().trim()

  if (q) {
    lista = lista.filter(r =>
      String(r.ruta || '').toLowerCase().includes(q) ||
      String(r.vendedor || '').toLowerCase().includes(q) ||
      String(r.canal || '').toLowerCase().includes(q)
    )
  }

  const copia = [...lista]

  if (modoActivo.value === 'resumen') {
    const col = sortResumenCol.value || 'vol_general'
    const dir = sortResumenDir.value === 'asc' ? 1 : -1

    copia.sort((a, b) => {
      if (col === 'ruta') {
        if (esModoVendedorActivo.value) {
          return dir * String(a.vendedor || '').localeCompare(String(b.vendedor || ''), undefined, { numeric: true })
        }
        return dir * String(a.ruta || '').localeCompare(String(b.ruta || ''), undefined, { numeric: true })
      }
      if (col === 'score_promedio') {
        return dir * (Number(a.score_promedio || 0) - Number(b.score_promedio || 0))
      }
      const pctA = Number(a.kpis?.[col]?.pct ?? 0)
      const pctB = Number(b.kpis?.[col]?.pct ?? 0)
      if (pctA !== pctB) {
        return dir * (pctA - pctB)
      }
      const logA = Number(a.kpis?.[col]?.logrado ?? 0)
      const logB = Number(b.kpis?.[col]?.logrado ?? 0)
      if (logA !== logB) {
        return dir * (logA - logB)
      }
      return String(a.ruta || '').localeCompare(String(b.ruta || ''), undefined, { numeric: true })
    })
  } else {
    const col = sortKpiCol.value || 'pct'
    const dir = sortKpiDir.value === 'asc' ? 1 : -1

    copia.sort((a, b) => {
      if (col === 'ruta') {
        if (esModoVendedorActivo.value) {
          return dir * String(a.vendedor || '').localeCompare(String(b.vendedor || ''), undefined, { numeric: true })
        }
        return dir * String(a.ruta || '').localeCompare(String(b.ruta || ''), undefined, { numeric: true })
      }
      if (col === 'total_pizarra') {
        const valA = calcularTotalPizarraRuta(a)
        const valB = calcularTotalPizarraRuta(b)
        if (valA !== valB) return dir * (valA - valB)
        return String(a.ruta || '').localeCompare(String(b.ruta || ''), undefined, { numeric: true })
      }
      if (col.startsWith('mes_')) {
        const ym = col.slice(4)
        const valA = Number(a.meses_bs?.[ym] ?? a[col] ?? 0)
        const valB = Number(b.meses_bs?.[ym] ?? b[col] ?? 0)
        if (valA !== valB) return dir * (valA - valB)
        return String(a.ruta || '').localeCompare(String(b.ruta || ''), undefined, { numeric: true })
      }
      let valA = Number(a[col] ?? 0)
      let valB = Number(b[col] ?? 0)
      if (valA !== valB) {
        return dir * (valA - valB)
      }
      return String(a.ruta || '').localeCompare(String(b.ruta || ''), undefined, { numeric: true })
    })
  }

  return copia
})

const vendedoresFiltrados = computed(() => {
  const listaBackend = store.datosCumplimiento?.vendedores
  if (Array.isArray(listaBackend) && listaBackend.length > 0) {
    const q = String(store.filtrosAplicados?.busqueda || '').toLowerCase().trim()
    let arr = [...listaBackend]

    if (q) {
      arr = arr.filter(v =>
        String(v.vendedor || '').toLowerCase().includes(q) ||
        String(v.ruta || '').toLowerCase().includes(q) ||
        (Array.isArray(v.rutas_facturadas) ? v.rutas_facturadas.join(' ').toLowerCase().includes(q) : false) ||
        String(v.canal || '').toLowerCase().includes(q)
      )
    }

    const col = sortKpiCol.value || 'pct'
    const dir = sortKpiDir.value === 'asc' ? 1 : -1

    arr.sort((a, b) => {
      if (col === 'vendedor' || col === 'ruta') {
        return dir * String(a.vendedor || '').localeCompare(String(b.vendedor || ''), undefined, { numeric: true })
      }
      let valA = Number(a[col] ?? 0)
      let valB = Number(b[col] ?? 0)
      if (valA !== valB) {
        return dir * (valA - valB)
      }
      return String(a.vendedor || '').localeCompare(String(b.vendedor || ''), undefined, { numeric: true })
    })

    return arr
  }

  // Fallback si no viniera la lista consolidada del backend
  const lista = rutasFiltradas.value || []
  const mapa = {}

  for (const r of lista) {
    const vNombre = String(r.vendedor || 'No Asignado').trim() || 'No Asignado'
    if (!mapa[vNombre]) {
      mapa[vNombre] = {
        clave_id: vNombre,
        vendedor: vNombre,
        rutas: [],
        canales: new Set(),
        meta: 0,
        meta_dia: 0,
        meta_mes: 0,
        logrado: 0,
        logrado_mtd: 0,
        logrado_dia: 0,
        brecha: 0,
        brecha_mes: 0,
        cuota_dia: 0,
        cuota_diaria_req: 0,
        proyeccion_cierre: 0,
        rutas_detalle: []
      }
    }
    const entry = mapa[vNombre]
    if (r.ruta && !entry.rutas.includes(r.ruta)) {
      entry.rutas.push(r.ruta)
    }
    if (r.canal) {
      entry.canales.add(r.canal)
    }
    entry.meta += Number(r.meta || 0)
    entry.meta_dia += Number(r.meta_dia || 0)
    entry.meta_mes += Number(r.meta_mes || 0)
    entry.logrado += Number(r.logrado || 0)
    entry.logrado_mtd += Number(r.logrado_mtd || 0)
    entry.logrado_dia += Number(r.logrado_dia || 0)
    entry.brecha += Number(r.brecha || 0)
    entry.brecha_mes += Number(r.brecha_mes || 0)
    entry.cuota_dia += Number(r.cuota_dia || r.cuota_diaria_req || 0)
    entry.cuota_diaria_req += Number(r.cuota_diaria_req || r.cuota_dia || 0)
    entry.proyeccion_cierre += Number(r.proyeccion_cierre || 0)
    entry.rutas_detalle.push(r)
  }

  const arr = Object.values(mapa).map(item => {
    const canalStr = Array.from(item.canales).join(', ') || 'SC'
    const pct = item.meta > 0 ? (item.logrado / item.meta) * 100 : 0
    const pctProy = item.meta > 0 ? (item.proyeccion_cierre / item.meta) * 100 : 0
    return {
      ...item,
      ruta: item.rutas.join(', '),
      canal: canalStr,
      pct: Number(pct.toFixed(1)),
      pct_avance_mtd: Number(pct.toFixed(1)),
      pct_proyeccion: Number(pctProy.toFixed(1)),
      pct_ritmo: Number(pctProy.toFixed(1))
    }
  })

  const col = sortKpiCol.value || 'pct'
  const dir = sortKpiDir.value === 'asc' ? 1 : -1

  arr.sort((a, b) => {
    if (col === 'vendedor' || col === 'ruta') {
      return dir * a.vendedor.localeCompare(b.vendedor, undefined, { numeric: true })
    }
    let valA = Number(a[col] ?? 0)
    let valB = Number(b[col] ?? 0)
    if (valA !== valB) {
      return dir * (valA - valB)
    }
    return a.vendedor.localeCompare(b.vendedor, undefined, { numeric: true })
  })

  return arr
})

const itemsMonograficoFiltrados = computed(() => {
  if (esVolumenKpi.value && esModoVendedorActivo.value) {
    return vendedoresFiltrados.value
  }
  return rutasFiltradas.value
})

const hayItemExpandido = computed(() => {
  if (esModoVendedorActivo.value && esVolumenKpi.value) {
    return Boolean(vendedorExpandido.value)
  }
  return Boolean(rutaExpandida.value)
})

function isItemExpandido(r) {
  if (esModoVendedorActivo.value && esVolumenKpi.value) {
    return vendedorExpandido.value === r.vendedor
  }
  return rutaExpandida.value === r.ruta
}

function toggleDetalleItem(r) {
  if (esModoVendedorActivo.value && esVolumenKpi.value) {
    toggleDetalleVendedor(r.vendedor)
  } else {
    toggleDetalleRuta(r.ruta)
  }
}

function reintentarDetalleItem(r) {
  if (esModoVendedorActivo.value && esVolumenKpi.value) {
    vendedorExpandido.value = null
    toggleDetalleVendedor(r.vendedor)
  } else {
    rutaExpandida.value = null
    toggleDetalleRuta(r.ruta)
  }
}

async function cambiarSubRutaVendedor(subR) {
  if (rutaExpandida.value === subR) return
  await toggleDetalleRuta(subR)
}

watch(esModoVendedorActivo, () => {
  vendedorExpandido.value = null
  rutaExpandida.value = null
  diaSeleccionadoInline.value = null
  clienteExpandidoId.value = null
})

const totalesResumen = computed(() => {
  return store.datosCumplimiento?.totales_columnas || {}
})

const promedioGlobalScore = computed(() => {
  const rutas = rutasFiltradas.value
  if (rutas.length === 0) return 0.0
  const suma = rutas.reduce((acc, r) => acc + Number(r.score_promedio || 0), 0)
  return suma / rutas.length
})

const totalesKpi = computed(() => {
  if (esModoVendedorActivo.value && esVolumenKpi.value) {
    const q = String(store.filtrosAplicados?.busqueda || '').trim()
    if (!q && store.datosCumplimiento?.totales_vendedores) {
      return store.datosCumplimiento.totales_vendedores
    }
    const lista = vendedoresFiltrados.value || []
    const meta = lista.reduce((acc, v) => acc + Number(v.meta || 0), 0)
    const logrado = lista.reduce((acc, v) => acc + Number(v.logrado || 0), 0)
    const brecha = lista.reduce((acc, v) => acc + Number(v.brecha || 0), 0)
    const cuotaDia = lista.reduce((acc, v) => acc + Number(v.cuota_dia || 0), 0)
    const proy = lista.reduce((acc, v) => acc + Number(v.proyeccion_cierre || 0), 0)
    const pct = meta > 0 ? Number(((logrado / meta) * 100).toFixed(1)) : 0
    const pctProy = meta > 0 ? Number(((proy / meta) * 100).toFixed(1)) : 0
    return {
      meta: Number(meta.toFixed(2)),
      logrado: Number(logrado.toFixed(2)),
      brecha: Number(brecha.toFixed(2)),
      cuota_dia: Number(cuotaDia.toFixed(2)),
      cuota_diaria_req: Number(cuotaDia.toFixed(2)),
      proyeccion_cierre: Number(proy.toFixed(2)),
      pct,
      pct_avance_mtd: pct,
      pct_ritmo: pctProy,
      pct_proyeccion: pctProy
    }
  }
  return store.datosCumplimiento?.totales || {}
})

const COB_CORE_CANALES_BACKUP_KEY = 'avance_canales_antes_cob_core'

const parametrosPredefinidosCobCore = computed(() => {
  if (Array.isArray(kpiInfoActivo.value?.parametros_predefinidos) && kpiInfoActivo.value.parametros_predefinidos.length > 0) {
    return kpiInfoActivo.value.parametros_predefinidos
  }
  return [
    { etiqueta: 'Cantidad mínima', valor: `≥ ${Number(store.cantidadMinima) || 4} unidades acumuladas en la ventana histórica` },
    { etiqueta: 'Ventana histórica', valor: `${Number(store.mesesHistorico) || 3} meses cerrados (L2M, L1M, LM)` },
    { etiqueta: 'Frecuencia mínima', valor: `≥ ${Number(store.frecuenciaMinima) || 1} mes distinto con compras` },
    { etiqueta: 'Canal por defecto', valor: 'TDB' },
  ]
})

function obtenerCanalTdb() {
  const disponibles = store.canalesDisponibles || []
  const encontrado = disponibles.find(c => String(c || '').trim().toUpperCase() === 'TDB')
  return encontrado || 'TDB'
}

function aplicarCanalTdbParaCobCore() {
  try {
    if (typeof window !== 'undefined' && !sessionStorage.getItem(COB_CORE_CANALES_BACKUP_KEY)) {
      const backup = {
        canalesSeleccionados: Array.isArray(store.canalesSeleccionados) ? [...store.canalesSeleccionados] : [],
        rutasSeleccionadas: Array.isArray(store.rutasSeleccionadas) ? [...store.rutasSeleccionadas] : [],
      }
      sessionStorage.setItem(COB_CORE_CANALES_BACKUP_KEY, JSON.stringify(backup))
    }
  } catch (e) {}

  store.canalesSeleccionados = [obtenerCanalTdb()]
  store.rutasSeleccionadas = []
  store.aplicarFiltros()
}

function restaurarCanalesAntesDeCobCore() {
  try {
    if (typeof window === 'undefined') return
    const raw = sessionStorage.getItem(COB_CORE_CANALES_BACKUP_KEY)
    if (!raw) return
    sessionStorage.removeItem(COB_CORE_CANALES_BACKUP_KEY)
    const backup = JSON.parse(raw)
    store.canalesSeleccionados = Array.isArray(backup.canalesSeleccionados) ? backup.canalesSeleccionados : []
    store.rutasSeleccionadas = Array.isArray(backup.rutasSeleccionadas) ? backup.rutasSeleccionadas : []
    store.aplicarFiltros()
  } catch (e) {}
}

function cambiarModo(modo) {
  if (esModoFijo.value) return
  if (modoActivo.value === modo) return
  const modoAnterior = modoActivo.value
  modoActivo.value = modo
  sessionStorage.setItem('avance_cumplimiento_submodo', modo)
  rutaExpandida.value = null
  diaSeleccionadoInline.value = null
  clienteExpandidoId.value = null

  if (modo === 'cob_core') {
    aplicarCanalTdbParaCobCore()
  } else if (modoAnterior === 'cob_core') {
    restaurarCanalesAntesDeCobCore()
  }

  if (modo !== 'resumen') {
    if (modo === 'pizarra_unilever') {
      sortKpiCol.value = 'total_pizarra'
    } else if (modo === 'cob_core') {
      sortKpiCol.value = 'total_sugerido'
    } else {
      sortKpiCol.value = 'pct'
    }
    sortKpiDir.value = 'desc'
  }

  if (modo === 'cob_general' || modo === 'cob_core') {
    modoDetalleRuta.value = 'clientes'
    sortProdCol.value = modo === 'cob_core' ? 'monto_sugerido' : 'total_bs_mes_actual'
  }

  if (modo === 'resumen') {
    store.vistaCumplimiento = 'resumen'
  } else {
    store.vistaCumplimiento = 'kpi'
    store.kpiActivo = modo
  }
  return store.cargarCumplimiento(apiDataUrl.value)
}

async function ejecutarConsulta() {
  store.aplicarFiltros()
  // Limpiar caché en memoria porque el usuario solicitó una consulta fresca explícita
  cumplimientoMemoriaCache.keyCumplimiento = null
  cumplimientoMemoriaCache.desglosePorClave = {}
  cumplimientoMemoriaCache.detalleClientePorClave = {}

  if (modoActivo.value === 'resumen') {
    store.vistaCumplimiento = 'resumen'
  } else {
    store.vistaCumplimiento = 'kpi'
    store.kpiActivo = modoActivo.value
  }
  await store.cargarCumplimiento(apiDataUrl.value)
  cumplimientoMemoriaCache.keyCumplimiento = `${modoActivo.value}|${store.fechaCorte || ''}|${(store.canalesSeleccionados || []).join(',')}|${(store.rutasSeleccionadas || []).join(',')}`

  // Si hay una ruta o vendedor expandido, recargar su desglose con las nuevas fechas/filtros aplicados
  if (rutaExpandida.value) {
    await cargarDesgloseClientes({ ruta: rutaExpandida.value, modo_agrupacion: 'ruta' }, true)
  } else if (vendedorExpandido.value) {
    await cargarDesgloseClientes({ vendedor: vendedorExpandido.value, modo_agrupacion: 'vendedor' }, true)
  }
}

function labelMesHistorico(idx, total) {
  const k = total - 1 - idx
  if (k === 0) return 'LM'
  return `L${k}M`
}

async function cargarDesgloseClientes(paramsExtra = {}, forceReload = false) {
  const kpiParaDetalle = modoActivo.value !== 'resumen' ? modoActivo.value : (store.kpiActivo || 'vol_general')
  const fCorte = store.filtrosAplicados?.fechaCorte || store.fechaCorte
  let fInicio = store.filtrosAplicados?.fechaInicio || store.fechaInicio
  if (fCorte && (!fInicio || fInicio.slice(0, 7) !== fCorte.slice(0, 7))) {
    fInicio = `${fCorte.slice(0, 7)}-01`
  }
  const claveDesglose = `${kpiParaDetalle}|${paramsExtra.modo_agrupacion || 'ruta'}|${paramsExtra.ruta || paramsExtra.vendedor || ''}|${fCorte || ''}|${store.omitirUnitarios3m ? 1 : 0}|${Number(store.mesesHistorico) || 3}|${Number(store.frecuenciaMinima) || 1}|${Number(store.cantidadMinima) || 1}`
  const datosCacheados = !forceReload ? cumplimientoMemoriaCache.desglosePorClave[claveDesglose] : null

  subDiaExpandidoKey.value = null
  productoVolExpandidoKey.value = null
  subProdExpandidoKey.value = null
  busquedaProductoVolumen.value = ''
  busquedaSubDiaVolumen.value = ''
  busquedaSubProdVolumen.value = ''
  for (const k in detalleClienteFechasMap) delete detalleClienteFechasMap[k]

  if (!datosCacheados) {
    cargandoClientes.value = true
    carteraClientes.value = []
    diasRuta.value = []
    itemsVolumenRuta.value = []
  }

  try {
    let dataRes = datosCacheados
    if (!dataRes) {
      const res = await axios.post(`${apiBaseNormalized.value}/clientes-ruta`, {
        ruta: paramsExtra.ruta || '',
        vendedor: paramsExtra.vendedor || null,
        modo_agrupacion: paramsExtra.modo_agrupacion || 'ruta',
        kpi: kpiParaDetalle,
        fecha_inicio: fInicio,
        fecha_corte: fCorte,
        omitir_unitarios_3m: Boolean(store.omitirUnitarios3m),
        meses_historico: Number(store.mesesHistorico) || 3,
        frecuencia_minima: Number(store.frecuenciaMinima) || 1,
        cantidad_minima: Number(store.cantidadMinima) || 1
      })
      dataRes = res.data || {}
      cumplimientoMemoriaCache.desglosePorClave[claveDesglose] = dataRes
    }
    carteraClientes.value = dataRes?.clientes || []
    canalRutaActual.value = dataRes?.canal || ''
    reglaCoberturaRuta.value = dataRes?.regla_cobertura || null
    diasRuta.value = dataRes?.por_dia || []
    itemsVolumenRuta.value = dataRes?.items_volumen || []
    mesesCerradosRuta.value = dataRes?.meses_cerrados || mesesCerradosGlobal.value || []
    totales3mRuta.value = dataRes?.totales_3m_ruta || {}
    diaSeleccionadoInline.value = null
    clienteExpandidoId.value = null

    if (modoActivo.value === 'cob_core') {
      modoDetalleRuta.value = 'clientes'
      filtroClientesTab.value = 'todos'
      vistaCobCore.value = 'clientes'
      sortClientesCol.value = 'orden_visita'
      sortClientesDir.value = 'asc'
      sortProdCol.value = 'monto_sugerido'
      sortProdDir.value = 'desc'
    } else if (esCobertura.value) {
      modoDetalleRuta.value = 'clientes'
      filtroClientesTab.value = 'todos'
      diasVisitaAvanceExpandidos.value = {}
      sortClientesCol.value = 'tiene_logro'
      sortClientesDir.value = 'desc'
      sortProdCol.value = 'total_bs_mes_actual'
    } else {
      modoDetalleRuta.value = 'clientes'
      filtroClientesTab.value = 'todos'
      diasVisitaAvanceExpandidos.value = {}
      sortClientesCol.value = 'monto_bs'
      sortClientesDir.value = 'desc'
    }
  } catch (err) {
    console.error('Error al cargar desglose:', err)
    errorCargaClientes.value = err?.response?.data?.message || err?.message || 'Error al conectar con el servidor'
  } finally {
    cargandoClientes.value = false
  }
}

async function toggleDetalleVendedor(vendedor) {
  if (vendedorExpandido.value === vendedor) {
    vendedorExpandido.value = null
    rutaExpandida.value = null
    diaSeleccionadoInline.value = null
    clienteExpandidoId.value = null
    errorCargaClientes.value = null
    canalRutaActual.value = ''
    reglaCoberturaRuta.value = null
    return
  }
  vendedorExpandido.value = vendedor
  rutaExpandida.value = null
  diaSeleccionadoInline.value = null
  clienteExpandidoId.value = null
  errorCargaClientes.value = null
  canalRutaActual.value = ''
  reglaCoberturaRuta.value = null

  await cargarDesgloseClientes({
    ruta: '',
    vendedor,
    modo_agrupacion: 'vendedor'
  })
}

async function toggleDetalleRuta(ruta) {
  diaPizarraExpandidoKey.value = null
  if (rutaExpandida.value === ruta) {
    rutaExpandida.value = null
    diaSeleccionadoInline.value = null
    clienteExpandidoId.value = null
    errorCargaClientes.value = null
    canalRutaActual.value = ''
    reglaCoberturaRuta.value = null
    return
  }
  vendedorExpandido.value = null
  rutaExpandida.value = ruta
  diaSeleccionadoInline.value = null
  clienteExpandidoId.value = null
  errorCargaClientes.value = null
  canalRutaActual.value = ''
  reglaCoberturaRuta.value = null

  if (modoActivo.value === 'pizarra_unilever') {
    // Para la pizarra Unilever, el desglose cronológico día a día ya reside en la propiedad dias de la fila
    return
  }

  await cargarDesgloseClientes({
    ruta,
    vendedor: null,
    modo_agrupacion: 'ruta'
  })
}

function abrirModalInfoKpi(kpi) {
  const metas = store.datosCumplimiento?.metadata_kpis || []
  const encontrado = metas.find(m => m.clave === kpi.id || m.id === kpi.id)
  kpiInfoActivo.value = encontrado || kpi
  modalInfoKpiVisible.value = true
}

function cerrarModalInfoKpi() {
  modalInfoKpiVisible.value = false
  kpiInfoActivo.value = null
}

function formatNum(val, decimals = 1) {
  if (val === null || val === undefined) return '0'
  return Number(val).toLocaleString('es-BO', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals
  })
}

function formatValorKpi(val) {
  if (val === null || val === undefined) return '0'
  if (esCobertura.value) {
    return `${Number(val).toLocaleString('es-BO', { maximumFractionDigits: 0 })} Cli`
  }
  return `Bs ${Number(val).toLocaleString('es-BO', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}`
}

function formatLogroResumen(val, tipo) {
  if (val === null || val === undefined) return '0'
  if (tipo === 'COBERTURA') {
    return `${Number(val).toFixed(0)}c`
  }
  return `Bs ${Number(val).toLocaleString('es-BO', { maximumFractionDigits: 0 })}`
}

function formatPct(val) {
  if (val === null || val === undefined) return '0.0%'
  return `${Number(val).toFixed(1)}%`
}

function colorPct(pct) {
  const n = Number(pct || 0)
  if (n >= 100) return 'text-emerald-600'
  if (n >= 85) return 'text-amber-600'
  return 'text-red-600'
}

function colorKpiResumen(kpiId, kpiObj) {
  if (!kpiObj || Number(kpiObj.meta || 0) <= 0) return 'text-[#86868B]'
  const esVolumen = ['vol_general', 'vol_seda', 'vol_clinical'].includes(kpiId)
  // El color se evalúa según el ritmo/predicción (pct_ritmo o pct_proyeccion) o porcentaje según sea el caso
  const evalPct = Number(kpiObj.pct_ritmo !== undefined ? kpiObj.pct_ritmo : (kpiObj.pct_proyeccion !== undefined ? kpiObj.pct_proyeccion : (kpiObj.pct ?? 0)))

  if (esVolumen) {
    if (evalPct >= 100) return 'text-emerald-600'
    if (evalPct >= 85) return 'text-amber-600'
    return 'text-red-600'
  } else {
    if (evalPct >= 85) return 'text-emerald-600'
    if (evalPct >= 70) return 'text-amber-600'
    return 'text-red-600'
  }
}

function colorAvanceKpi(r) {
  if (!r) return 'text-[#86868B]'
  return colorKpiResumen(modoActivo.value, r)
}

const diasCalendarioActivo = computed(() => {
  return store.datosCumplimiento?.dias_calendario || store.diasCalendario || props.dias_calendario || null
})

const pctLinealEsperado = computed(() => {
  const d = diasCalendarioActivo.value
  if (!d) return 0
  if (d.pct_lineal !== undefined && d.pct_lineal !== null) return Number(d.pct_lineal)
  const tot = Number(d.totales || 0)
  const trans = Number(d.transcurridos || 0)
  return tot > 0 ? Number(((trans / tot) * 100).toFixed(1)) : 0
})

function tooltipAvanceLineal(obj) {
  if (!obj) return undefined
  const lineal = pctLinealEsperado.value
  const d = diasCalendarioActivo.value
  const ritmo = obj.pct_ritmo !== undefined ? obj.pct_ritmo : obj.pct_proyeccion
  const partes = []
  if (lineal > 0) {
    const diasTxt = d?.totales ? ` (${d.transcurridos ?? 0}/${d.totales} días)` : ''
    partes.push(`Lineal esperado: ${formatPct(lineal)}${diasTxt}`)
  }
  if (ritmo !== undefined && ritmo !== null) {
    partes.push(`Ritmo vs lineal: ${formatPct(ritmo)}`)
  }
  return partes.length > 0 ? partes.join(' · ') : undefined
}

function badgeRitmo(pctRitmo) {
  const n = Number(pctRitmo || 0)
  if (n >= 100) return 'bg-emerald-50 text-emerald-700 border border-emerald-200'
  if (n >= 90) return 'bg-amber-50 text-amber-700 border border-amber-200'
  return 'bg-rose-50 text-rose-700 border border-rose-200'
}

function badgeScore(score) {
  const s = Number(score || 0)
  if (s >= 80) return 'bg-emerald-50 text-emerald-700 border border-emerald-200'
  if (s >= 60) return 'bg-amber-50 text-amber-700 border border-amber-200'
  return 'bg-rose-50 text-rose-700 border border-rose-200'
}

const diaPizarraExpandidoKey = ref(null)

watch(rutaExpandida, () => {
  diaPizarraExpandidoKey.value = null
})

function toggleDiaPizarra(ruta, fecha) {
  const key = `${ruta}::${fecha}`
  diaPizarraExpandidoKey.value = diaPizarraExpandidoKey.value === key ? null : key
}

function calcularTotalPizarraRuta(r) {
  if (!r) return 0
  const suma =
    Number(r.prom_kpi1_horario || 0) +
    Number(r.prom_kpi2_visitas || 0) +
    Number(r.prom_kpi3_objetivo || 0) +
    Number(r.prom_kpi4_efectividad || 0) +
    Number(r.prom_kpi5_compra_minima || 0) +
    Number(r.prom_kpi6_reposicion || 0) +
    Number(r.prom_kpi8_covers || 0)
  return Math.round(suma * 10) / 10
}

function calcularTotalPizarraDia(dia) {
  if (!dia) return 0
  const suma =
    Number(dia.kpi1_horario?.pts || 0) +
    Number(dia.kpi2_visitas?.pts || 0) +
    Number(dia.kpi3_objetivo?.pts || 0) +
    Number(dia.kpi4_efectividad?.pts || 0) +
    Number(dia.kpi5_compra_minima?.pts || 0) +
    Number(dia.kpi6_reposicion?.pts || 0) +
    Number(dia.kpi8_covers?.pts || 0)
  return Math.round(suma * 10) / 10
}

function colorScore(score) {
  const s = Number(score || 0)
  if (s >= 80) return 'text-emerald-600'
  if (s >= 60) return 'text-amber-600'
  return 'text-rose-600'
}

const NEXO_MATRIZ_STATE_KEY = 'nexo_matriz_ui_state_v1'

function guardarEstadoMatrizNexo() {
  if (modoActivo.value !== 'cob_core' || typeof sessionStorage === 'undefined') return
  try {
    sessionStorage.setItem(NEXO_MATRIZ_STATE_KEY, JSON.stringify({
      ruta: rutaExpandida.value || null,
      diasCobCore: diasCobCoreExpandidos.value || {},
      clienteId: clienteExpandidoId.value || null,
      vistaCobCore: vistaCobCore.value || 'clientes',
      fechaCorte: store.filtrosAplicados?.fechaCorte || store.fechaCorte || null,
    }))
  } catch {
    // Ignorar errores de cuota de storage
  }
}

watch([rutaExpandida, diasCobCoreExpandidos, clienteExpandidoId, vistaCobCore], () => {
  guardarEstadoMatrizNexo()
}, { deep: true })

onMounted(async () => {
  store.inicializarDesdeStorage(props)
  const urlParams = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null
  let rutaParam = urlParams?.get('ruta') ? String(urlParams.get('ruta')).trim() : ''
  let clienteIdParam = urlParams?.get('cliente_id') ? Number(urlParams.get('cliente_id')) : 0
  let fechaCorteParam = urlParams?.get('fecha_corte') ? String(urlParams.get('fecha_corte')).trim() : ''
  let savedState = null

  if (modoActivo.value === 'cob_core' && typeof sessionStorage !== 'undefined') {
    try {
      const raw = sessionStorage.getItem(NEXO_MATRIZ_STATE_KEY)
      if (raw) savedState = JSON.parse(raw)
    } catch {
      savedState = null
    }
    if (!rutaParam && savedState?.ruta) {
      rutaParam = String(savedState.ruta).trim()
    }
    if (!clienteIdParam && savedState?.clienteId) {
      clienteIdParam = Number(savedState.clienteId) || 0
    }
    if (!fechaCorteParam && savedState?.fechaCorte) {
      fechaCorteParam = String(savedState.fechaCorte).trim()
    }
  }

  if (fechaCorteParam) {
    store.fechaCorte = fechaCorteParam
    if (store.filtrosAplicados) {
      store.filtrosAplicados.fechaCorte = fechaCorteParam
    }
  }

  if (modoActivo.value === 'cob_core') {
    aplicarCanalTdbParaCobCore()
    sortKpiCol.value = 'total_sugerido'
    sortKpiDir.value = 'desc'
    if (savedState?.vistaCobCore) {
      vistaCobCore.value = savedState.vistaCobCore
    }
  } else if (modoActivo.value === 'pizarra_unilever') {
    sortKpiCol.value = 'total_pizarra'
    sortKpiDir.value = 'desc'
  }
  if (esCobertura.value) {
    modoDetalleRuta.value = 'clientes'
  }
  if (modoActivo.value === 'resumen') {
    store.vistaCumplimiento = 'resumen'
  } else {
    store.vistaCumplimiento = 'kpi'
    store.kpiActivo = modoActivo.value
  }
  const keyCumplimientoActual = `${modoActivo.value}|${store.fechaCorte || ''}|${(store.canalesSeleccionados || []).join(',')}|${(store.rutasSeleccionadas || []).join(',')}`
  const yaCargadoEnMemoria = Boolean(
    store.datosCumplimiento &&
    cumplimientoMemoriaCache.keyCumplimiento === keyCumplimientoActual
  )
  if (!yaCargadoEnMemoria) {
    await store.cargarCumplimiento(apiDataUrl.value)
    cumplimientoMemoriaCache.keyCumplimiento = keyCumplimientoActual
    cumplimientoMemoriaCache.desglosePorClave = {}
    cumplimientoMemoriaCache.detalleClientePorClave = {}
  }

  // Restaurar Nivel 1 (Ruta) -> Nivel 2 (Día de Visita) -> Nivel 3 (Cliente desglosado)
  if (rutaParam) {
    const rutaNorm = rutaParam.toUpperCase()
    const filas = store.datosCumplimiento?.filas || store.datosCumplimiento?.rutas || []
    const filaMatch = filas.find(f => String(f.ruta || '').trim().toUpperCase() === rutaNorm)
    const rutaFinal = filaMatch?.ruta || rutaParam
    await toggleDetalleRuta(rutaFinal)
    await nextTick()

    let diaAbrir = null
    if (clienteIdParam > 0 && Array.isArray(gruposDiaCobCore.value)) {
      const grp = gruposDiaCobCore.value.find(g =>
        Array.isArray(g.clientes) && g.clientes.some(c => Number(c.cliente_id) === clienteIdParam)
      )
      if (grp?.dia) diaAbrir = grp.dia
    }
    if (!diaAbrir && savedState?.diasCobCore) {
      const diaGuardado = Object.keys(savedState.diasCobCore).find(k => savedState.diasCobCore[k])
      if (diaGuardado) diaAbrir = diaGuardado
    }
    if (diaAbrir) {
      diasCobCoreExpandidos.value = { [diaAbrir]: true }
      diasVisitaAvanceExpandidos.value = { [diaAbrir]: true }
      await nextTick()
    }

    if (clienteIdParam > 0 && Array.isArray(carteraClientes.value) && carteraClientes.value.length > 0) {
      const cliMatch = carteraClientes.value.find(c => Number(c.cliente_id) === clienteIdParam)
      if (cliMatch) {
        await toggleClienteAccordion(cliMatch, rutaFinal)
        await nextTick()
        const el = typeof document !== 'undefined'
          ? document.querySelector(`[data-nexo-cliente-id="${clienteIdParam}"]`)
          : null
        if (el && typeof el.scrollIntoView === 'function') {
          el.scrollIntoView({ behavior: 'smooth', block: 'center' })
        }
      }
    }
  }
})

onBeforeUnmount(() => {
  if (modoActivo.value === 'cob_core') {
    restaurarCanalesAntesDeCobCore()
  }
})
</script>

