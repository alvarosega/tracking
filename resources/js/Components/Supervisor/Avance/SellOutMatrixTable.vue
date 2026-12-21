<template>
  <section class="apple-glass-card rounded-[16px] border border-black/[0.06] shadow-xs overflow-hidden">
    <!-- Cabecera de la Matriz -->
    <div class="px-4 py-3 border-b border-black/[0.06] flex flex-wrap items-center justify-between gap-2 bg-white/60">
      <div class="flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-[#0071E3]"></span>
        <h2 class="text-xs font-bold text-[#1D1D1F] uppercase tracking-tight">
          Matriz Sell Out (TY vs LY)
        </h2>
        <span class="text-[9.5px] font-mono font-semibold text-[#6E6E73] bg-black/[0.04] px-1.5 py-0.5 rounded">
          {{ unidad }} · Δ {{ unidad }} · %
        </span>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <!-- Filtros rápidos de tendencia -->
        <div class="inline-flex items-center bg-black/[0.035] p-0.5 rounded-[9px] border border-black/[0.06] text-[10px]">
          <button
            v-for="f in FILTROS_TENDENCIA"
            :key="f.id"
            type="button"
            @click="onSelectFiltroTendencia(f.id)"
            class="px-2 py-0.5 rounded-[7px] font-semibold transition-all cursor-pointer"
            :class="filtroTendencia === f.id ? f.activeClass : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
            :title="f.title"
          >
            {{ f.label }}
          </button>
        </div>

        <!-- Selector de ordenamiento -->
        <select
          v-model="ordenMatriz"
          class="h-7 px-2 rounded-[9px] bg-white border border-black/[0.08] text-[10.5px] font-semibold text-[#1D1D1F] focus:outline-none focus:border-[#0071E3] cursor-pointer"
          title="Ordenar filas de la matriz"
        >
          <option value="ty_desc">Orden: Sell Out TY</option>
          <option value="caida_asc">Orden: Mayor caída (Δ {{ unidad }})</option>
          <option value="crec_desc">Orden: Mayor crecimiento (Δ {{ unidad }})</option>
          <option value="pct_asc">Orden: Menor % Crec.</option>
          <option value="pct_desc">Orden: Mayor % Crec.</option>
        </select>

        <!-- Selector de Niveles (Cluster activo por defecto; Ruta y Cliente desactivados) -->
        <div class="inline-flex items-center gap-1 bg-black/[0.035] p-0.5 rounded-[9px] border border-black/[0.06] text-[10.5px]">
          <span class="text-[9px] font-bold uppercase tracking-wider text-[#86868B] px-1.5">Niveles</span>
          <button
            type="button"
            @click="toggleNivel('cluster')"
            class="px-2 py-0.5 rounded-[7px] font-semibold transition-all cursor-pointer"
            :class="nivelesActivos.cluster ? 'bg-white text-[#1D1D1F] shadow-2xs font-bold' : 'text-[#86868B] hover:text-[#1D1D1F]'"
          >
            Cluster
          </button>
          <button
            type="button"
            @click="toggleNivel('ruta')"
            class="px-2 py-0.5 rounded-[7px] font-semibold transition-all cursor-pointer"
            :class="nivelesActivos.ruta ? 'bg-white text-[#1D1D1F] shadow-2xs font-bold' : 'text-[#86868B] hover:text-[#1D1D1F]'"
          >
            Ruta
          </button>
          <button
            type="button"
            @click="toggleNivel('cliente')"
            class="px-2 py-0.5 rounded-[7px] font-semibold transition-all cursor-pointer"
            :class="nivelesActivos.cliente ? 'bg-white text-[#1D1D1F] shadow-2xs font-bold' : 'text-[#86868B] hover:text-[#1D1D1F]'"
          >
            Cliente
          </button>
        </div>

        <button
          v-if="clusters.length > 0 && nivelesActivos.cluster"
          type="button"
          @click="toggleExpandirTodo"
          class="text-[10.5px] font-semibold text-[#0071E3] hover:text-[#0077ED] transition-colors cursor-pointer"
        >
          {{ todoExpandido ? 'Colapsar todo' : 'Expandir todo' }}
        </button>

        <!-- Exportar Excel -->
        <button
          type="button"
          @click="exportarExcel"
          class="inline-flex items-center gap-1 h-7 px-2.5 rounded-[9px] bg-emerald-600 hover:bg-emerald-700 text-white text-[10.5px] font-semibold transition-colors cursor-pointer shadow-2xs"
          title="Descargar matriz Sell Out en Excel (.xlsx)"
        >
          <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
          </svg>
          <span>Excel</span>
        </button>
      </div>
    </div>

    <!-- Tabla Financiera Unificada (TY + % Crec arriba, LY abajo en cada celda) -->
    <div class="overflow-x-auto custom-scroll">
      <table class="w-full text-left border-separate border-spacing-0 text-[11.5px]">
        <thead>
          <tr class="bg-[#F8F8FA] text-[#6E6E73] text-[10px] font-bold uppercase tracking-wider">
            <th class="sticky left-0 z-30 bg-[#F8F8FA] py-2.5 px-4 border-b border-r border-black/[0.08] min-w-[300px] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.06)] text-[#1D1D1F]">
              {{ tituloColumnaNiveles }}
            </th>
            <th
              v-for="(m, idx) in meses"
              :key="m.key"
              @mouseenter="$emit('update:hoverMesIdx', idx)"
              @mouseleave="$emit('update:hoverMesIdx', null)"
              class="py-2.5 px-3 text-right border-b border-black/[0.08] whitespace-nowrap font-mono transition-colors"
              :class="hoverMesIdx === idx ? 'bg-blue-50/70 text-[#0071E3]' : ''"
              :title="`${m.etiqueta} vs ${m.etiqueta_ly}`"
            >
              <div class="text-[#1D1D1F]" :class="hoverMesIdx === idx ? '!text-[#0071E3]' : ''">
                {{ m.nombre }} {{ String(m.anio).slice(2) }}
              </div>
              <div v-if="!m.es_cerrado" class="text-[8.5px] font-sans font-semibold text-[#0071E3] normal-case tracking-normal">
                al {{ m.ty_fin.slice(8, 10) }}
              </div>
            </th>
            <th class="sticky right-0 z-30 bg-[#F2F2F5] py-2.5 px-4 text-right border-b border-l border-black/[0.08] whitespace-nowrap font-mono text-[#1D1D1F] shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.06)]" title="Monto acumulado, Drop Size y Clientes únicos del periodo">
              Total
            </th>
          </tr>
        </thead>

        <tbody class="divide-y divide-black/[0.05] bg-white font-mono tabular-nums">
          <!-- ══════════════════════════════════════════════════════════════════ -->
          <!-- NIVEL 0: SELL OUT UNIFICADO (TY vs LY juntos en cada columna)      -->
          <!-- ══════════════════════════════════════════════════════════════════ -->
          <tr
            @click="$emit('seleccionar', null)"
            class="transition-colors cursor-pointer group"
            :class="!seleccion ? 'bg-blue-50/30' : 'hover:bg-blue-50/20'"
          >
            <td
              class="sticky left-0 z-20 py-2.5 pl-3 pr-3.5 font-sans border-r border-black/[0.08] border-l-[3px] border-l-[#0071E3] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.06)] whitespace-nowrap transition-colors"
              :class="!seleccion ? 'bg-[#F3F8FF]' : 'bg-white group-hover:bg-[#F9FBFF]'"
            >
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                  <button
                    v-if="nivelesActivos.cluster && clusters.length > 0"
                    type="button"
                    @click.stop="sellOutExpandido = !sellOutExpandido"
                    class="w-5 h-5 rounded-[6px] hover:bg-black/[0.07] inline-flex items-center justify-center text-[#6E6E73] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                    :title="sellOutExpandido ? 'Colapsar clusters' : 'Desplegar clusters'"
                  >
                    <svg
                      class="w-3.5 h-3.5 transition-transform duration-150"
                      :class="sellOutExpandido ? 'rotate-90 text-[#0071E3]' : ''"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                    </svg>
                  </button>
                  <div>
                    <div class="font-bold text-[12px] text-[#1D1D1F] leading-tight">ONE</div>
                    <div class="text-[9.5px] font-medium text-[#86868B] leading-tight">Monto · Drop · Clientes</div>
                  </div>
                </div>
                <span
                  v-if="clusters.length > 0"
                  class="text-[9.5px] font-mono font-semibold text-[#6E6E73] bg-black/[0.045] px-1.5 py-0.5 rounded-[5px]"
                >
                  {{ clusters.length }}
                </span>
              </div>
            </td>

            <td
              v-for="(m, idx) in meses"
              :key="'so-' + m.key"
              @mouseenter="$emit('update:hoverMesIdx', idx)"
              @mouseleave="$emit('update:hoverMesIdx', null)"
              class="py-2 px-3 text-right whitespace-nowrap transition-colors"
              :class="hoverMesIdx === idx ? 'bg-blue-50/50' : ''"
              :title="tooltipNodo(sellOut, 'ONE Total', m)"
            >
              <div class="inline-flex flex-col items-end">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <span class="font-bold text-[#1D1D1F]">{{ formatNum(valorMesDe(sellOut, m.key).ty) }}</span>
                  <span
                    class="min-w-[44px] text-right text-[9.5px] font-bold px-1 py-0.5 rounded-[4px] bg-blue-50/80 text-[#0071E3]"
                    title="Drop Size"
                  >
                    {{ formatDecimal(valorMesDe(sellOut, m.key).drop_size_ty) }}
                  </span>
                </div>
                <div class="inline-flex items-center justify-end gap-1.5 text-[10px] text-[#86868B] mt-0.5">
                  <span>{{ formatNum(valorMesDe(sellOut, m.key).clientes_ty) }} cli.</span>
                  <span class="min-w-[44px]"></span>
                </div>
              </div>
            </td>

            <!-- Total Consolidado del Periodo (TY, % Crec y Δ Bs) -->
            <td
              class="sticky right-0 z-20 py-2 px-4 text-right border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.06)]"
              :class="!seleccion ? 'bg-[#EDF5FF]' : 'bg-[#F8F8FA]'"
              :title="`TY: ${unidad} ${formatNum(sellOut.total_ty)} | LY: ${unidad} ${formatNum(sellOut.total_ly)} | Δ: ${formatDelta(sellOut.dif_total)} | Drop: ${unidad} ${formatDecimal(sellOut.drop_size_ty)} | Cli: ${formatNum(sellOut.clientes_ty)}`"
            >
              <div class="inline-flex flex-col items-end">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <span class="font-bold text-[#1D1D1F]">{{ formatNum(sellOut.total_ty) }}</span>
                  <span
                    class="min-w-[46px] text-right text-[10px] font-bold px-1.5 py-0.5 rounded-[5px]"
                    :class="pillCrecimiento(sellOut.crec_total_pct)"
                  >
                    {{ formatPct(sellOut.crec_total_pct) }}
                  </span>
                </div>
                <div class="inline-flex items-center justify-end gap-1.5 text-[9.5px] mt-0.5">
                  <span class="font-semibold" :class="colorVariacion(sellOut.dif_total)">
                    {{ formatDelta(sellOut.dif_total) }}
                  </span>
                  <span class="text-[#86868B]">· {{ formatNum(sellOut.clientes_ty) }} cli.</span>
                </div>
              </div>
            </td>
          </tr>

          <!-- ══════════════════════════════════════════════════════════════════ -->
          <!-- NIVEL 1: CLUSTERS                                                  -->
          <!-- ══════════════════════════════════════════════════════════════════ -->
          <template v-if="nivelesActivos.cluster && sellOutExpandido && clustersVisibles.length > 0">
            <template v-for="cl in clustersVisibles" :key="'cl-' + cl.cluster">
              <tr
                @click="onClickCluster(cl.cluster)"
                class="transition-colors cursor-pointer group"
                :class="esClusterActivo(cl.cluster) ? 'bg-blue-50/45' : 'bg-[#FAFAFC]/70 hover:bg-blue-50/25'"
              >
                <td
                  class="sticky left-0 z-20 py-2 pl-6 pr-3.5 font-sans border-r border-black/[0.07] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.04)] whitespace-nowrap transition-colors"
                  :class="esClusterActivo(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC] group-hover:bg-[#F3F8FF]'"
                >
                  <div class="flex items-center justify-between gap-2 pl-2 border-l-2 border-black/[0.09]">
                    <div class="flex items-center gap-1 min-w-0">
                      <button
                        v-if="nivelesActivos.ruta && cl.rutas?.length"
                        type="button"
                        @click.stop="toggleCluster(cl.cluster)"
                        class="w-4 h-4 rounded hover:bg-black/[0.07] inline-flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                        :title="estaClusterExpandido(cl.cluster) ? 'Ocultar rutas' : 'Desplegar rutas'"
                      >
                        <svg
                          class="w-3 h-3 transition-transform duration-150"
                          :class="estaClusterExpandido(cl.cluster) ? 'rotate-90 text-[#0071E3]' : ''"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </button>
                      <span v-else class="w-4 h-4 shrink-0"></span>
                      <span
                        class="text-[11.5px] truncate"
                        :class="esClusterActivo(cl.cluster) ? 'text-[#0071E3] font-bold' : 'text-[#1D1D1F] font-semibold'"
                      >
                        {{ cl.cluster }}
                      </span>
                      <span v-if="nivelesActivos.ruta && cl.rutas?.length" class="text-[9px] font-mono text-[#86868B]">
                        ({{ cl.rutas.length }})
                      </span>
                    </div>
                    <span class="text-[9.5px] font-mono text-[#86868B] shrink-0" title="Participación sobre Sell Out TY">
                      {{ Number(cl.share_pct || 0).toFixed(1) }}%
                    </span>
                  </div>
                </td>

                <td
                  v-for="(m, idx) in meses"
                  :key="'cl-' + cl.cluster + '-' + m.key"
                  @mouseenter="$emit('update:hoverMesIdx', idx)"
                  @mouseleave="$emit('update:hoverMesIdx', null)"
                  class="py-1.5 px-3 text-right whitespace-nowrap transition-colors"
                  :class="hoverMesIdx === idx ? 'bg-blue-50/45' : ''"
                  :title="tooltipNodo(cl, cl.cluster, m)"
                >
                  <div class="inline-flex flex-col items-end">
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <span class="font-semibold text-[#1D1D1F]">{{ formatNum(valorMesDe(cl, m.key).ty) }}</span>
                      <span
                        class="min-w-[44px] text-right text-[9.5px] font-semibold text-[#0071E3]"
                        title="Drop Size"
                      >
                        {{ formatDecimal(valorMesDe(cl, m.key).drop_size_ty) }}
                      </span>
                    </div>
                    <div class="inline-flex items-center justify-end gap-1.5 text-[9.5px] text-[#86868B]">
                      <span>{{ formatNum(valorMesDe(cl, m.key).clientes_ty) }} cli.</span>
                      <span class="min-w-[44px]"></span>
                    </div>
                  </div>
                </td>

                <!-- Total Cluster -->
                <td
                  class="sticky right-0 z-20 py-1.5 px-4 text-right border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.05)]"
                  :class="esClusterActivo(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#F5F5F7]'"
                  :title="`TY: ${unidad} ${formatNum(cl.total_ty)} | LY: ${unidad} ${formatNum(cl.total_ly)} | Δ: ${formatDelta(cl.dif_total)} | Drop: ${unidad} ${formatDecimal(cl.drop_size_ty)} | Cli: ${formatNum(cl.clientes_ty)}`"
                >
                  <div class="inline-flex flex-col items-end">
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <span class="font-semibold text-[#1D1D1F]">{{ formatNum(cl.total_ty) }}</span>
                      <span
                        class="min-w-[46px] text-right text-[9.5px] font-bold"
                        :class="colorVariacion(cl.crec_total_pct)"
                      >
                        {{ formatPct(cl.crec_total_pct) }}
                      </span>
                    </div>
                    <div class="inline-flex items-center justify-end gap-1.5 text-[9px]">
                      <span class="font-semibold" :class="colorVariacion(cl.dif_total)">
                        {{ formatDelta(cl.dif_total) }}
                      </span>
                      <span class="text-[#86868B]">· {{ formatNum(cl.clientes_ty) }} cli.</span>
                    </div>
                  </div>
                </td>
              </tr>

              <!-- ══════════════════════════════════════════════════════════════ -->
              <!-- NIVEL 2: RUTAS DENTRO DEL CLUSTER                              -->
              <!-- ══════════════════════════════════════════════════════════════ -->
              <template v-if="nivelesActivos.ruta && estaClusterExpandido(cl.cluster) && rutasDeCluster(cl).length">
                <template v-for="rt in rutasDeCluster(cl)" :key="'rt-' + cl.cluster + '-' + rt.ruta">
                  <tr
                    @click="onClickRuta(cl.cluster, rt.ruta)"
                    class="transition-colors cursor-pointer group"
                    :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-blue-50/45' : 'bg-white hover:bg-blue-50/20'"
                  >
                    <td
                      class="sticky left-0 z-20 py-1.5 pl-10 pr-3.5 font-sans border-r border-black/[0.07] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.03)] whitespace-nowrap transition-colors"
                      :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-white group-hover:bg-[#F9FBFF]'"
                    >
                      <div class="flex items-center justify-between gap-2 pl-2 border-l border-black/[0.1]">
                        <div class="flex items-center gap-1 min-w-0">
                          <button
                            v-if="nivelesActivos.cliente"
                            type="button"
                            @click.stop="onToggleRuta(cl.cluster, rt.ruta)"
                            class="w-4 h-4 rounded hover:bg-black/[0.07] inline-flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                            :title="estaRutaExpandida(cl.cluster, rt.ruta) ? 'Ocultar clientes' : 'Desplegar clientes'"
                          >
                            <svg
                              v-if="estaCargandoRuta(cl.cluster, rt.ruta)"
                              class="w-3 h-3 animate-spin text-[#0071E3]"
                              fill="none"
                              viewBox="0 0 24 24"
                            >
                              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                            </svg>
                            <svg
                              v-else
                              class="w-3 h-3 transition-transform duration-150"
                              :class="estaRutaExpandida(cl.cluster, rt.ruta) ? 'rotate-90 text-[#0071E3]' : ''"
                              fill="none"
                              stroke="currentColor"
                              viewBox="0 0 24 24"
                            >
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                            </svg>
                          </button>
                          <span
                            class="text-[11px] truncate"
                            :class="esRutaActiva(cl.cluster, rt.ruta) ? 'text-[#0071E3] font-bold' : 'text-[#3A3A3C] font-medium'"
                          >
                            {{ rt.ruta }}
                          </span>
                          <span
                            v-if="clientesDeRuta(cl.cluster, rt.ruta).length > 0"
                            class="text-[8.5px] font-mono text-[#AEAEB2]"
                          >
                            ({{ clientesDeRuta(cl.cluster, rt.ruta).length }})
                          </span>
                          <button
                            type="button"
                            @click.stop="copiarClientesRuta(cl.cluster, rt.ruta)"
                            class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded text-[9px] font-medium transition-colors cursor-pointer shrink-0"
                            :class="copiadoKey === `ruta-${claveRuta(cl.cluster, rt.ruta)}`
                              ? 'bg-emerald-50 text-emerald-700 font-bold'
                              : 'text-[#86868B] hover:text-[#0071E3] hover:bg-black/[0.05]'"
                            :title="copiadoKey === `ruta-${claveRuta(cl.cluster, rt.ruta)}` ? 'Clientes copiados' : `Copiar todos los clientes de ${rt.ruta}`"
                          >
                            <svg v-if="copiadoKey === `ruta-${claveRuta(cl.cluster, rt.ruta)}`" class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                            </svg>
                            <svg v-else class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            <span v-if="copiadoKey === `ruta-${claveRuta(cl.cluster, rt.ruta)}`">Copiado</span>
                          </button>
                        </div>
                        <span class="text-[9px] font-mono text-[#AEAEB2] shrink-0" title="Participación dentro del cluster">
                          {{ Number(rt.share_pct || 0).toFixed(1) }}%
                        </span>
                      </div>
                    </td>

                    <td
                      v-for="(m, idx) in meses"
                      :key="'rt-' + cl.cluster + '-' + rt.ruta + '-' + m.key"
                      @mouseenter="$emit('update:hoverMesIdx', idx)"
                      @mouseleave="$emit('update:hoverMesIdx', null)"
                      class="py-1.5 px-3 text-right text-[11px] whitespace-nowrap transition-colors"
                      :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                      :title="tooltipNodo(rt, `${cl.cluster} · ${rt.ruta}`, m)"
                    >
                      <div class="inline-flex flex-col items-end">
                        <div class="inline-flex items-center justify-end gap-1.5">
                          <span class="text-[#1D1D1F] font-medium">{{ formatNum(valorMesDe(rt, m.key).ty) }}</span>
                          <span
                            class="min-w-[44px] text-right text-[9px] font-semibold text-[#0071E3]"
                            title="Drop Size"
                          >
                            {{ formatDecimal(valorMesDe(rt, m.key).drop_size_ty) }}
                          </span>
                        </div>
                        <div class="inline-flex items-center justify-end gap-1.5 text-[9.5px] text-[#AEAEB2]">
                          <span>{{ formatNum(valorMesDe(rt, m.key).clientes_ty) }} cli.</span>
                          <span class="min-w-[44px]"></span>
                        </div>
                      </div>
                    </td>

                    <!-- Total Ruta -->
                    <td
                      class="sticky right-0 z-20 py-1.5 px-4 text-right text-[11px] border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.04)]"
                      :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC]'"
                      :title="`TY: ${unidad} ${formatNum(rt.total_ty)} | LY: ${unidad} ${formatNum(rt.total_ly)} | Δ: ${formatDelta(rt.dif_total)} | Drop: ${unidad} ${formatDecimal(rt.drop_size_ty)} | Cli: ${formatNum(rt.clientes_ty)}`"
                    >
                      <div class="inline-flex flex-col items-end">
                        <div class="inline-flex items-center justify-end gap-1.5">
                          <span class="font-medium text-[#1D1D1F]">{{ formatNum(rt.total_ty) }}</span>
                          <span
                            class="min-w-[46px] text-right text-[9px] font-bold"
                            :class="colorVariacion(rt.crec_total_pct)"
                          >
                            {{ formatPct(rt.crec_total_pct) }}
                          </span>
                        </div>
                        <div class="inline-flex items-center justify-end gap-1.5 text-[9px]">
                          <span class="font-semibold" :class="colorVariacion(rt.dif_total)">
                            {{ formatDelta(rt.dif_total) }}
                          </span>
                          <span class="text-[#AEAEB2]">· {{ formatNum(rt.clientes_ty) }} cli.</span>
                        </div>
                      </div>
                    </td>
                  </tr>

                  <!-- ══════════════════════════════════════════════════════════ -->
                  <!-- NIVEL 3: CLIENTES DENTRO DE LA RUTA (Carga bajo demanda)   -->
                  <!-- ══════════════════════════════════════════════════════════ -->
                  <template v-if="nivelesActivos.cliente && estaRutaExpandida(cl.cluster, rt.ruta)">
                    <!-- Cargando clientes -->
                    <tr v-if="estaCargandoRuta(cl.cluster, rt.ruta)" class="bg-[#FCFDFE]">
                      <td
                        :colspan="meses.length + 2"
                        class="sticky left-0 z-20 py-2.5 pl-16 pr-4 font-sans text-[10.5px] text-[#86868B]"
                      >
                        <div class="inline-flex items-center gap-2">
                          <span class="w-3 h-3 border-2 border-[#0071E3] border-t-transparent rounded-full animate-spin"></span>
                          <span>Cargando clientes de {{ rt.ruta }}...</span>
                        </div>
                      </td>
                    </tr>

                    <!-- Buscador rápido inline cuando la ruta tiene más de 10 clientes -->
                    <tr
                      v-else-if="clientesDeRuta(cl.cluster, rt.ruta).length > 10"
                      class="bg-[#F8F9FB]"
                    >
                      <td
                        class="sticky left-0 z-20 bg-[#F8F9FB] py-1.5 pl-16 pr-3.5 font-sans border-r border-black/[0.07]"
                      >
                        <input
                          :value="filtroClienteRuta(cl.cluster, rt.ruta)"
                          @input="setFiltroClienteRuta(cl.cluster, rt.ruta, $event.target.value)"
                          @click.stop
                          type="text"
                          placeholder="Filtrar cliente..."
                          class="w-full px-2 py-1 text-[10.5px] bg-white border border-black/[0.08] rounded-[6px] focus:outline-none focus:border-[#0071E3] text-[#1D1D1F] placeholder-[#AEAEB2]"
                        />
                      </td>
                      <td :colspan="meses.length + 1" class="bg-[#F8F9FB] px-3 py-1.5 font-sans text-[10px] text-[#86868B]">
                        {{ clientesFiltradosDeRuta(cl.cluster, rt.ruta).length }} de {{ clientesDeRuta(cl.cluster, rt.ruta).length }} clientes
                      </td>
                    </tr>

                    <!-- Filas de clientes -->
                    <template v-if="!estaCargandoRuta(cl.cluster, rt.ruta)">
                      <tr
                        v-for="cli in clientesFiltradosDeRuta(cl.cluster, rt.ruta)"
                        :key="'cli-' + cl.cluster + '-' + rt.ruta + '-' + cli.cliente_key"
                        @click="onClickCliente(cl.cluster, rt.ruta, cli)"
                        class="transition-colors cursor-pointer group"
                        :class="esClienteActivo(cl.cluster, rt.ruta, cli.cliente_key) ? 'bg-blue-50/45' : 'bg-[#FCFDFE] hover:bg-blue-50/20'"
                      >
                        <td
                          class="sticky left-0 z-20 py-1.5 pl-16 pr-3.5 font-sans border-r border-black/[0.07] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.02)] whitespace-nowrap transition-colors"
                          :class="esClienteActivo(cl.cluster, rt.ruta, cli.cliente_key) ? 'bg-[#EDF5FF]' : 'bg-[#FCFDFE] group-hover:bg-[#F9FBFF]'"
                        >
                          <div class="flex items-center justify-between gap-2 pl-2.5 border-l border-dashed border-black/[0.12]">
                            <div class="flex items-center gap-1 min-w-0">
                              <span
                                class="text-[10.5px] truncate max-w-[165px]"
                                :class="esClienteActivo(cl.cluster, rt.ruta, cli.cliente_key) ? 'text-[#0071E3] font-bold' : 'text-[#6E6E73]'"
                                :title="cli.cliente_id > 0 ? `${cli.cliente} (${cli.cliente_id})` : cli.cliente"
                              >
                                {{ cli.cliente }}
                              </span>
                              <button
                                v-if="cli.cliente_id > 0"
                                type="button"
                                @click.stop="copiarCodigoCliente(cli)"
                                class="inline-flex items-center gap-0.5 px-1 py-0.5 rounded font-mono text-[9.5px] transition-colors cursor-pointer shrink-0"
                                :class="copiadoKey === `cli-${cli.cliente_key}`
                                  ? 'bg-emerald-50 text-emerald-700 font-bold'
                                  : 'text-[#86868B] hover:text-[#0071E3] hover:bg-blue-50/70'"
                                :title="copiadoKey === `cli-${cli.cliente_key}` ? 'Código copiado' : `Copiar código ${cli.cliente_id}`"
                              >
                                <span>({{ cli.cliente_id }})</span>
                                <svg v-if="copiadoKey === `cli-${cli.cliente_key}`" class="w-2.5 h-2.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                </svg>
                                <svg v-else class="w-2.5 h-2.5 opacity-60 group-hover:opacity-100" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                </svg>
                              </button>
                              <span
                                v-if="cli.estado"
                                class="px-1.5 py-0.2 rounded text-[8.5px] font-bold uppercase tracking-tight shrink-0 border"
                                :class="claseEstadoCliente(cli.estado)"
                                :title="`Estado en padrón: ${cli.estado}`"
                              >
                                {{ cli.estado }}
                              </span>
                            </div>
                            <span class="text-[8.5px] font-mono text-[#AEAEB2] shrink-0" title="Participación dentro de la ruta">
                              {{ Number(cli.share_pct || 0).toFixed(1) }}%
                            </span>
                          </div>
                        </td>

                        <td
                          v-for="(m, idx) in meses"
                          :key="'cli-' + cli.cliente_key + '-' + m.key"
                          @mouseenter="$emit('update:hoverMesIdx', idx)"
                          @mouseleave="$emit('update:hoverMesIdx', null)"
                          class="py-1.5 px-3 text-right text-[10.5px] whitespace-nowrap transition-colors"
                          :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                          :title="tooltipNodo(cli, `${cl.cluster} · ${rt.ruta} · ${cli.cliente}`, m, true)"
                        >
                          <div class="inline-flex flex-col items-end">
                            <div class="inline-flex items-center justify-end gap-1.5">
                              <span class="text-[#3A3A3C]">{{ formatNum(valorMesDe(cli, m.key).ty) }}</span>
                              <span
                                class="min-w-[44px] text-right text-[9px] font-semibold text-[#0071E3]"
                                title="Drop Size"
                              >
                                {{ formatDecimal(valorMesDe(cli, m.key).drop_size_ty) }}
                              </span>
                            </div>
                            <div class="inline-flex items-center justify-end gap-1.5 text-[9px] text-[#AEAEB2]">
                              <span>{{ formatNum(valorMesDe(cli, m.key).facturas_ty) }} fac.</span>
                              <span class="min-w-[44px]"></span>
                            </div>
                          </div>
                        </td>

                        <!-- Total Cliente -->
                        <td
                          class="sticky right-0 z-20 py-1.5 px-4 text-right text-[10.5px] border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.03)]"
                          :class="esClienteActivo(cl.cluster, rt.ruta, cli.cliente_key) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC]'"
                          :title="`TY: ${unidad} ${formatNum(cli.total_ty)} | LY: ${unidad} ${formatNum(cli.total_ly)} | Δ: ${formatDelta(cli.dif_total)} | Drop: ${unidad} ${formatDecimal(cli.drop_size_ty)} | Fac: ${formatNum(cli.facturas_ty)}`"
                        >
                          <div class="inline-flex flex-col items-end">
                            <div class="inline-flex items-center justify-end gap-1.5">
                              <span
                                v-if="cli.total_ly > 0 && cli.total_ty <= 0"
                                class="px-1 py-0.2 rounded text-[8px] font-bold uppercase bg-rose-50 text-rose-700 border border-rose-200"
                              >
                                Fuga
                              </span>
                              <span class="font-medium text-[#3A3A3C]">{{ formatNum(cli.total_ty) }}</span>
                              <span
                                class="min-w-[46px] text-right text-[9px] font-bold"
                                :class="colorVariacion(cli.crec_total_pct)"
                              >
                                {{ formatPct(cli.crec_total_pct) }}
                              </span>
                            </div>
                            <div class="inline-flex items-center justify-end gap-1.5 text-[9px]">
                              <span class="font-semibold" :class="colorVariacion(cli.dif_total)">
                                {{ formatDelta(cli.dif_total) }}
                              </span>
                              <span class="text-[#AEAEB2]">· {{ formatNum(cli.facturas_ty) }} fac.</span>
                            </div>
                          </div>
                        </td>
                      </tr>

                      <tr v-if="clientesFiltradosDeRuta(cl.cluster, rt.ruta).length === 0" class="bg-[#FCFDFE]">
                        <td :colspan="meses.length + 2" class="py-2 pl-16 pr-4 font-sans text-[10.5px] text-[#86868B]">
                          Sin clientes coincidentes en esta ruta.
                        </td>
                      </tr>
                    </template>
                  </template>
                </template>
              </template>
            </template>
          </template>
        </tbody>
      </table>
    </div>
  </section>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import * as XLSX from 'xlsx'

const props = defineProps({
  meses: { type: Array, default: () => [] },
  sellOut: { type: Object, required: true },
  clusters: { type: Array, default: () => [] },
  clientesPorRuta: { type: Object, default: () => ({}) },
  cargandoClientesRuta: { type: Object, default: () => ({}) },
  unidad: { type: String, default: 'Bs' },
  fechaInicio: { type: String, default: '' },
  fechaCorte: { type: String, default: '' },
  seleccion: { type: Object, default: null },
  hoverMesIdx: { type: Number, default: null },
})

const emit = defineEmits(['seleccionar', 'update:hoverMesIdx', 'cargar-clientes'])

const FILTROS_TENDENCIA = [
  { id: 'todos', label: 'Todos', title: 'Mostrar todos los registros', activeClass: 'bg-white text-[#1D1D1F] shadow-2xs font-bold' },
  { id: 'caida', label: 'Caídas', title: 'Mostrar solo caídas (Δ < 0)', activeClass: 'bg-rose-600 text-white shadow-2xs font-bold' },
  { id: 'crecimiento', label: 'Crec.', title: 'Mostrar solo crecimientos (Δ > 0)', activeClass: 'bg-emerald-600 text-white shadow-2xs font-bold' },
  { id: 'fuga', label: 'Fuga', title: 'Clientes con venta LY > 0 y venta TY = 0', activeClass: 'bg-amber-600 text-white shadow-2xs font-bold' },
]

const filtroTendencia = ref('todos')
const ordenMatriz = ref('ty_desc')

function onSelectFiltroTendencia(id) {
  filtroTendencia.value = id
  if (id === 'fuga') {
    nivelesActivos.value = { cluster: true, ruta: true, cliente: true }
    sellOutExpandido.value = true
    ordenMatriz.value = 'caida_asc'
  }
}

function compararNodos(a, b) {
  switch (ordenMatriz.value) {
    case 'caida_asc':
      return (Number(a.dif_total || 0) - Number(b.dif_total || 0)) || (Number(b.total_ly || 0) - Number(a.total_ly || 0))
    case 'crec_desc':
      return (Number(b.dif_total || 0) - Number(a.dif_total || 0)) || (Number(b.total_ty || 0) - Number(a.total_ty || 0))
    case 'pct_asc':
      return (Number(a.crec_total_pct || 0) - Number(b.crec_total_pct || 0)) || (Number(a.dif_total || 0) - Number(b.dif_total || 0))
    case 'pct_desc':
      return (Number(b.crec_total_pct || 0) - Number(a.crec_total_pct || 0)) || (Number(b.dif_total || 0) - Number(a.dif_total || 0))
    default:
      return (Number(b.total_ty || 0) - Number(a.total_ty || 0)) || (Number(b.total_ly || 0) - Number(a.total_ly || 0))
  }
}

const clustersVisibles = computed(() => {
  let list = [...(props.clusters || [])]
  if (filtroTendencia.value === 'caida') {
    list = list.filter((c) => Number(c.dif_total || 0) < 0 || (c.rutas || []).some((r) => Number(r.dif_total || 0) < 0))
  } else if (filtroTendencia.value === 'crecimiento') {
    list = list.filter((c) => Number(c.dif_total || 0) > 0 || (c.rutas || []).some((r) => Number(r.dif_total || 0) > 0))
  }
  if (ordenMatriz.value !== 'ty_desc') {
    list.sort(compararNodos)
  }
  return list
})

function rutasDeCluster(cl) {
  let list = [...(cl?.rutas || [])]
  if (filtroTendencia.value === 'caida') {
    list = list.filter((r) => Number(r.dif_total || 0) < 0)
  } else if (filtroTendencia.value === 'crecimiento') {
    list = list.filter((r) => Number(r.dif_total || 0) > 0)
  }
  list.sort(compararNodos)
  return list
}

function exportarExcel() {
  const filas = []
  const agregarFila = (nivel, cluster, ruta, codigo, cliente, estado, nodo) => {
    const row = {
      Nivel: nivel,
      Cluster: cluster,
      Ruta: ruta,
      Codigo: codigo,
      Cliente: cliente,
      Estado: estado,
      [`Sell Out TY (${props.unidad})`]: Number(nodo.total_ty || 0),
      [`Sell Out LY (${props.unidad})`]: Number(nodo.total_ly || 0),
      [`Variacion (${props.unidad})`]: Number(nodo.dif_total || 0),
      'Crecimiento (%)': Number(nodo.crec_total_pct || 0),
      [`Drop Size TY (${props.unidad})`]: Number(nodo.drop_size_ty || 0),
      'Clientes / Facturas': nivel === 'Cliente' ? Number(nodo.facturas_ty || 0) : Number(nodo.clientes_ty || 0),
    }
    for (const m of props.meses) {
      row[`${m.nombre} ${String(m.anio).slice(2)} TY`] = Number(valorMesDe(nodo, m.key).ty || 0)
    }
    filas.push(row)
  }

  if (props.sellOut) {
    agregarFila('Total', 'TOTAL', '', '', '', '', props.sellOut)
  }

  for (const cl of clustersVisibles.value) {
    agregarFila('Cluster', cl.cluster, '', '', '', '', cl)
    for (const rt of rutasDeCluster(cl)) {
      agregarFila('Ruta', cl.cluster, rt.ruta, '', '', '', rt)
      const clientes = clientesFiltradosDeRuta(cl.cluster, rt.ruta)
      for (const cli of clientes) {
        agregarFila('Cliente', cl.cluster, rt.ruta, cli.cliente_id || '', cli.cliente || '', cli.estado || '', cli)
      }
    }
  }

  const ws = XLSX.utils.json_to_sheet(filas)
  const wb = XLSX.utils.book_new()
  XLSX.utils.book_append_sheet(wb, ws, 'Sell Out')
  const nombre = `SellOut_${props.fechaInicio || 'inicio'}_a_${props.fechaCorte || 'corte'}.xlsx`
  XLSX.writeFile(wb, nombre)
}

watch(
  () => props.seleccion,
  (sel) => {
    if (sel?.cluster && sel?.ruta) {
      if (!nivelesActivos.value.cluster || !nivelesActivos.value.ruta) {
        nivelesActivos.value = { ...nivelesActivos.value, cluster: true, ruta: true }
      }
      sellOutExpandido.value = true
      clustersExpandidos.value = { ...clustersExpandidos.value, [sel.cluster]: true }
    }
  }
)

const nivelesActivos = ref({
  cluster: true,
  ruta: false,
  cliente: false,
})

const tituloColumnaNiveles = computed(() => {
  const partes = ['ONE']
  if (nivelesActivos.value.cluster) partes.push('Cluster')
  if (nivelesActivos.value.ruta) partes.push('Ruta')
  if (nivelesActivos.value.cliente) partes.push('Cliente')
  return partes.join(' / ')
})

function toggleNivel(nivel) {
  const cur = { ...nivelesActivos.value }
  if (nivel === 'cluster') {
    cur.cluster = !cur.cluster
    if (!cur.cluster) {
      cur.ruta = false
      cur.cliente = false
      sellOutExpandido.value = false
      clustersExpandidos.value = {}
      rutasExpandidas.value = {}
    } else {
      sellOutExpandido.value = true
    }
  } else if (nivel === 'ruta') {
    cur.ruta = !cur.ruta
    if (cur.ruta) {
      cur.cluster = true
      sellOutExpandido.value = true
    } else {
      cur.cliente = false
      clustersExpandidos.value = {}
      rutasExpandidas.value = {}
    }
  } else if (nivel === 'cliente') {
    cur.cliente = !cur.cliente
    if (cur.cliente) {
      cur.cluster = true
      cur.ruta = true
      sellOutExpandido.value = true
    } else {
      rutasExpandidas.value = {}
    }
  }
  nivelesActivos.value = cur
}

const sellOutExpandido = ref(true)
const clustersExpandidos = ref({})
const rutasExpandidas = ref({})
const filtrosClientePorRuta = ref({})
const copiadoKey = ref('')
const rutaPendienteCopia = ref(null)
let copiadoTimer = null

async function escribirPortapapeles(texto, feedbackKey) {
  if (!texto) return
  let ok = false
  try {
    if (navigator?.clipboard?.writeText) {
      await navigator.clipboard.writeText(texto)
      ok = true
    }
  } catch {
    ok = false
  }
  if (!ok) {
    try {
      const ta = document.createElement('textarea')
      ta.value = texto
      ta.setAttribute('readonly', '')
      ta.style.position = 'fixed'
      ta.style.opacity = '0'
      document.body.appendChild(ta)
      ta.select()
      ok = document.execCommand('copy')
      document.body.removeChild(ta)
    } catch {
      ok = false
    }
  }
  if (ok) {
    copiadoKey.value = feedbackKey
    if (copiadoTimer) clearTimeout(copiadoTimer)
    copiadoTimer = setTimeout(() => {
      if (copiadoKey.value === feedbackKey) copiadoKey.value = ''
    }, 1600)
  }
}

function copiarCodigoCliente(cli) {
  if (!cli?.cliente_id) return
  escribirPortapapeles(String(cli.cliente_id), `cli-${cli.cliente_key}`)
}

function copiarListaClientes(cluster, ruta) {
  const key = claveRuta(cluster, ruta)
  const lista = clientesFiltradosDeRuta(cluster, ruta)
  if (!lista.length) return
  const texto = lista
    .map((c) => {
      const est = c.estado ? `\t${c.estado}` : ''
      return c.cliente_id > 0 ? `${c.cliente_id}\t${c.cliente}${est}` : `${String(c.cliente || '')}${est}`
    })
    .join('\n')
  escribirPortapapeles(texto, `ruta-${key}`)
}

function claseEstadoCliente(estado) {
  const e = String(estado || '').trim().toUpperCase()
  if (e === 'ACTIVO' || e === 'ACTIVA' || e === 'VIGENTE') {
    return 'bg-emerald-50 text-emerald-700 border-emerald-200/80'
  }
  if (e === 'INACTIVO' || e === 'INACTIVA' || e === 'BAJA' || e === 'ANULADO') {
    return 'bg-rose-50 text-rose-700 border-rose-200/80'
  }
  return 'bg-amber-50 text-amber-700 border-amber-200/80'
}

function copiarClientesRuta(cluster, ruta) {
  const key = claveRuta(cluster, ruta)
  if (Array.isArray(props.clientesPorRuta[key])) {
    copiarListaClientes(cluster, ruta)
    return
  }
  rutaPendienteCopia.value = { cluster, ruta, key }
  if (!props.cargandoClientesRuta[key]) {
    emit('cargar-clientes', { cluster, ruta })
  }
}

watch(
  () => props.clientesPorRuta,
  (nuevo) => {
    const pend = rutaPendienteCopia.value
    if (pend && Array.isArray(nuevo?.[pend.key])) {
      rutaPendienteCopia.value = null
      copiarListaClientes(pend.cluster, pend.ruta)
    }
  },
  { deep: false }
)

const todoExpandido = computed(() => {
  if (!sellOutExpandido.value) return false
  if (!nivelesActivos.value.ruta) return true
  return props.clusters.every((cl) => Boolean(clustersExpandidos.value[cl.cluster]))
})

function toggleExpandirTodo() {
  if (todoExpandido.value) {
    sellOutExpandido.value = false
    clustersExpandidos.value = {}
    rutasExpandidas.value = {}
  } else {
    sellOutExpandido.value = true
    if (nivelesActivos.value.ruta) {
      const nextCl = {}
      for (const cl of props.clusters) {
        nextCl[cl.cluster] = true
      }
      clustersExpandidos.value = nextCl
    }
  }
}

function toggleCluster(cluster) {
  clustersExpandidos.value = {
    ...clustersExpandidos.value,
    [cluster]: !clustersExpandidos.value[cluster],
  }
}

function estaClusterExpandido(cluster) {
  return Boolean(clustersExpandidos.value[cluster])
}

function claveRuta(cluster, ruta) {
  return `${cluster}::${ruta}`
}

function onToggleRuta(cluster, ruta) {
  const key = claveRuta(cluster, ruta)
  const abrir = !rutasExpandidas.value[key]
  rutasExpandidas.value = {
    ...rutasExpandidas.value,
    [key]: abrir,
  }
  if (abrir && !props.clientesPorRuta[key] && !props.cargandoClientesRuta[key]) {
    emit('cargar-clientes', { cluster, ruta })
  }
}

function estaRutaExpandida(cluster, ruta) {
  return Boolean(rutasExpandidas.value[claveRuta(cluster, ruta)])
}

function estaCargandoRuta(cluster, ruta) {
  return Boolean(props.cargandoClientesRuta[claveRuta(cluster, ruta)])
}

function clientesDeRuta(cluster, ruta) {
  return props.clientesPorRuta[claveRuta(cluster, ruta)] || []
}

function filtroClienteRuta(cluster, ruta) {
  return filtrosClientePorRuta.value[claveRuta(cluster, ruta)] || ''
}

function setFiltroClienteRuta(cluster, ruta, val) {
  filtrosClientePorRuta.value = {
    ...filtrosClientePorRuta.value,
    [claveRuta(cluster, ruta)]: val,
  }
}

function clientesFiltradosDeRuta(cluster, ruta) {
  let lista = [...clientesDeRuta(cluster, ruta)]
  if (filtroTendencia.value === 'caida') {
    lista = lista.filter((c) => Number(c.dif_total || 0) < 0)
  } else if (filtroTendencia.value === 'crecimiento') {
    lista = lista.filter((c) => Number(c.dif_total || 0) > 0)
  } else if (filtroTendencia.value === 'fuga') {
    lista = lista.filter((c) => Number(c.total_ly || 0) > 0 && Number(c.total_ty || 0) <= 0)
  }
  const q = filtroClienteRuta(cluster, ruta).trim().toLowerCase()
  if (q) {
    lista = lista.filter((c) => {
      const nombre = String(c.cliente || '').toLowerCase()
      const idStr = String(c.cliente_id || '')
      return nombre.includes(q) || idStr.includes(q)
    })
  }
  lista.sort(compararNodos)
  return lista
}

function onClickCluster(cluster) {
  if (esClusterActivo(cluster)) {
    emit('seleccionar', null)
  } else {
    emit('seleccionar', { cluster })
  }
}

function onClickRuta(cluster, ruta) {
  if (esRutaActiva(cluster, ruta)) {
    emit('seleccionar', { cluster })
  } else {
    emit('seleccionar', { cluster, ruta })
  }
}

function onClickCliente(cluster, ruta, cli) {
  if (esClienteActivo(cluster, ruta, cli.cliente_key)) {
    emit('seleccionar', { cluster, ruta })
  } else {
    emit('seleccionar', {
      cluster,
      ruta,
      clienteKey: cli.cliente_key,
      clienteLabel: cli.cliente,
    })
  }
}

function esClusterActivo(cluster) {
  return Boolean(props.seleccion?.cluster === cluster && !props.seleccion?.ruta)
}

function esRutaActiva(cluster, ruta) {
  return Boolean(props.seleccion?.cluster === cluster && props.seleccion?.ruta === ruta && !props.seleccion?.clienteKey)
}

function esClienteActivo(cluster, ruta, clienteKey) {
  return Boolean(
    props.seleccion?.cluster === cluster &&
    props.seleccion?.ruta === ruta &&
    props.seleccion?.clienteKey === clienteKey
  )
}

function valorMesDe(nodo, key) {
  return nodo?.valores_mes?.[key] || {
    ty: 0,
    ly: 0,
    crec_pct: 0,
    drop_size_ty: 0,
    drop_size_ly: 0,
    crec_drop_size_pct: 0,
    facturas_ty: 0,
    facturas_ly: 0,
    clientes_ty: 0,
  }
}

function tooltipNodo(nodo, titulo, m, esCliente = false) {
  const v = valorMesDe(nodo, m.key)
  const extra = esCliente
    ? `Facturas: ${formatNum(v.facturas_ty)}`
    : `Clientes: ${formatNum(v.clientes_ty)} (${formatNum(v.facturas_ty)} fac.)`
  return `${titulo} · ${m.etiqueta} | Monto: ${props.unidad} ${formatNum(v.ty)} | Drop Size: ${props.unidad} ${formatDecimal(v.drop_size_ty)} | ${extra}`
}

function formatNum(val) {
  return Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function formatDecimal(val) {
  return Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
}

function formatDelta(val) {
  const n = Number(val || 0)
  const sign = n > 0 ? '+' : (n < 0 ? '-' : '')
  return `${sign}${props.unidad} ${formatNum(Math.abs(n))}`
}

function formatPct(val) {
  const n = Number(val || 0)
  return `${n > 0 ? '+' : ''}${n.toFixed(1)}%`
}

function colorVariacion(val) {
  const n = Number(val || 0)
  if (n > 0) return 'text-emerald-600'
  if (n < 0) return 'text-rose-600'
  return 'text-[#86868B]'
}

function pillCrecimiento(val) {
  const n = Number(val || 0)
  if (n > 0) return 'bg-emerald-50 text-emerald-700'
  if (n < 0) return 'bg-rose-50 text-rose-700'
  return 'bg-black/[0.04] text-[#6E6E73]'
}
</script>
