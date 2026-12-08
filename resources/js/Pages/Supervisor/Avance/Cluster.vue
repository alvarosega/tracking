<template>
  <SupervisorLayout title="Avance > Cluster vs LY">
    <div class="space-y-3 font-sans">
      <!-- ── BARRA SUPERIOR DE FILTROS (Inicio y Corte) ── -->
      <section class="apple-glass-card rounded-[14px] p-2.5 sm:p-3 border border-black/[0.06] shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
          <div class="flex flex-wrap items-center gap-2">
            <!-- Filtro Inicio -->
            <div class="flex items-center gap-1.5 apple-control-pill rounded-[9px] px-2.5 py-1.5 text-[11px]">
              <label for="cluster-fecha-inicio" class="text-[9.5px] font-bold text-[#86868B] uppercase tracking-wider">Inicio:</label>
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

            <!-- Filtro Corte -->
            <div class="flex items-center gap-1.5 apple-control-pill rounded-[9px] px-2.5 py-1.5 text-[11px]">
              <label for="cluster-fecha-corte" class="text-[9.5px] font-bold text-[#86868B] uppercase tracking-wider">Corte:</label>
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

          <!-- Botón Consultar -->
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

      <!-- ── ESTADO DE CARGA ── -->
      <div
        v-if="cargando"
        class="apple-glass-card rounded-[16px] p-12 text-center border border-black/[0.06] flex flex-col items-center justify-center gap-3 shadow-xs"
      >
        <div class="w-7 h-7 border-2 border-[#0071E3] border-t-transparent rounded-full animate-spin"></div>
        <p class="text-xs font-bold text-[#1D1D1F]">Cargando Sell Out mensual...</p>
      </div>

      <!-- ── MENSAJE DE ERROR ── -->
      <div
        v-else-if="errorMensaje"
        class="bg-red-50/80 backdrop-blur-xl border border-red-200 text-red-700 p-4 rounded-[14px] text-xs flex items-center justify-between"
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
          class="px-2.5 py-1 bg-red-600 text-white font-bold rounded-[6px] text-[10px] hover:bg-red-700 cursor-pointer"
        >
          Reintentar
        </button>
      </div>

      <!-- ── CONTENIDO PRINCIPAL ── -->
      <template v-else-if="meses.length > 0 && sellOut">
        <!-- ── GRÁFICO DE TENDENCIA MENSUAL (ARRIBA) ── -->
        <section class="apple-glass-card rounded-[16px] p-4 border border-black/[0.06] shadow-xs">
          <div class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3 border-b border-black/[0.06]">
            <div class="flex items-center gap-2">
              <span class="w-2 h-2 rounded-full bg-[#0071E3]"></span>
              <h3 class="text-xs font-bold text-[#1D1D1F] uppercase tracking-tight">
                Tendencia Sell Out TY vs LY
              </h3>
              <span class="text-[9.5px] font-mono font-semibold text-[#0071E3] bg-blue-50 px-1.5 py-0.5 rounded border border-blue-200/80">
                {{ etiquetaSerieActiva }}
              </span>
              <button
                v-if="seleccionGrafico"
                type="button"
                @click="seleccionGrafico = null"
                class="text-[10px] font-semibold text-[#6E6E73] hover:text-[#1D1D1F] underline cursor-pointer"
              >
                Ver Total
              </button>
            </div>

            <div class="flex items-center gap-4 text-[10.5px] font-semibold">
              <div class="flex items-center gap-1.5">
                <span class="w-3.5 h-1 rounded-full bg-[#0071E3]"></span>
                <span class="text-[#1D1D1F]">Sell Out TY</span>
              </div>
              <div class="flex items-center gap-1.5">
                <span class="w-3.5 h-0.5 border-t-2 border-dashed border-[#86868B]"></span>
                <span class="text-[#6E6E73]">Sell Out LY</span>
              </div>
            </div>
          </div>

          <!-- Lienzo SVG -->
          <div
            ref="svgContainerRef"
            class="relative w-full h-[240px]"
            @mousemove="onSvgMouseMove"
            @mouseleave="hoverMesIdx = null"
          >
            <svg viewBox="0 0 1000 240" class="w-full h-full overflow-visible" preserveAspectRatio="none">
              <defs>
                <linearGradient id="gradSellOutTY" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stop-color="#0071E3" stop-opacity="0.18" />
                  <stop offset="100%" stop-color="#0071E3" stop-opacity="0.0" />
                </linearGradient>
              </defs>

              <!-- Cuadrícula Y -->
              <g>
                <template v-for="tick in puntosGrafico.yTicks" :key="tick.label">
                  <line
                    :x1="plotArea.x0"
                    :y1="tick.y"
                    :x2="plotArea.x0 + plotArea.w"
                    :y2="tick.y"
                    stroke="rgba(0,0,0,0.06)"
                    stroke-dasharray="3 3"
                    stroke-width="1"
                  />
                  <text
                    :x="plotArea.x0 - 10"
                    :y="tick.y + 3.5"
                    text-anchor="end"
                    class="font-mono text-[9.5px] font-semibold fill-[#86868B]"
                  >
                    {{ tick.label }}
                  </text>
                </template>
              </g>

              <!-- Guía vertical al hacer hover -->
              <line
                v-if="hoverMesIdx !== null && puntosGrafico.tyPts[hoverMesIdx]"
                :x1="puntosGrafico.tyPts[hoverMesIdx].x"
                :y1="plotArea.yTop"
                :x2="puntosGrafico.tyPts[hoverMesIdx].x"
                :y2="plotArea.yBottom"
                stroke="rgba(0,113,227,0.28)"
                stroke-width="1.5"
                stroke-dasharray="3 3"
              />

              <!-- Eje X (Meses) -->
              <g>
                <template v-for="(m, idx) in meses" :key="'x-' + m.key">
                  <text
                    :x="obtenerXMes(idx)"
                    :y="plotArea.yBottom + 20"
                    text-anchor="middle"
                    class="font-mono text-[10px] font-bold"
                    :class="hoverMesIdx === idx ? 'fill-[#0071E3]' : 'fill-[#6E6E73]'"
                  >
                    {{ m.nombre }} {{ String(m.anio).slice(2) }}
                  </text>
                </template>
              </g>

              <!-- Área bajo curva TY -->
              <path v-if="areaTY" :d="areaTY" fill="url(#gradSellOutTY)" />

              <!-- Línea LY -->
              <path
                v-if="pathLY"
                :d="pathLY"
                fill="none"
                stroke="#86868B"
                stroke-width="2"
                stroke-dasharray="4 4"
                stroke-linecap="round"
                stroke-linejoin="round"
              />

              <!-- Línea TY -->
              <path
                v-if="pathTY"
                :d="pathTY"
                fill="none"
                stroke="#0071E3"
                stroke-width="2.5"
                stroke-linecap="round"
                stroke-linejoin="round"
              />

              <!-- Puntos LY -->
              <g>
                <circle
                  v-for="(p, idx) in puntosGrafico.lyPts"
                  :key="'pt-ly-' + idx"
                  :cx="p.x"
                  :cy="p.y"
                  :r="hoverMesIdx === idx ? 5 : 3"
                  fill="#ffffff"
                  stroke="#86868B"
                  stroke-width="2"
                />
              </g>

              <!-- Puntos TY -->
              <g>
                <circle
                  v-for="(p, idx) in puntosGrafico.tyPts"
                  :key="'pt-ty-' + idx"
                  :cx="p.x"
                  :cy="p.y"
                  :r="hoverMesIdx === idx ? 5.5 : 3.5"
                  :fill="hoverMesIdx === idx ? '#0071E3' : '#ffffff'"
                  stroke="#0071E3"
                  stroke-width="2"
                />
              </g>
            </svg>

            <!-- Tooltip Flotante -->
            <div
              v-if="hoverMesIdx !== null && mesHoverActual"
              class="pointer-events-none absolute top-2 z-30 bg-white/95 backdrop-blur-xl border border-black/[0.08] rounded-[12px] shadow-lg px-3 py-2 text-[11px] min-w-[195px] transition-all duration-75"
              :style="estiloTooltip"
            >
              <div class="font-bold text-[#1D1D1F] pb-1 mb-1 border-b border-black/[0.06] flex items-center justify-between gap-2">
                <span>{{ mesHoverActual.etiqueta }}</span>
                <span class="font-mono text-[10px]" :class="colorVariacion(valorMesHover.crec_pct)">
                  {{ formatPct(valorMesHover.crec_pct) }}
                </span>
              </div>
              <div class="space-y-0.5 font-mono tabular-nums text-[10.5px]">
                <div class="flex items-center justify-between gap-3">
                  <span class="font-sans text-[#6E6E73]">Sell Out TY</span>
                  <span class="font-bold text-[#1D1D1F]">{{ unidad }} {{ formatNum(valorMesHover.ty) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3">
                  <span class="font-sans text-[#6E6E73]">Sell Out LY</span>
                  <span class="text-[#6E6E73]">{{ unidad }} {{ formatNum(valorMesHover.ly) }}</span>
                </div>
                <div class="flex items-center justify-between gap-3 pt-0.5 border-t border-black/[0.05]">
                  <span class="font-sans text-[#6E6E73]">Diferencia</span>
                  <span class="font-semibold" :class="colorVariacion(valorMesHover.dif)">
                    {{ formatDif(valorMesHover.dif) }}
                  </span>
                </div>
              </div>
            </div>
          </div>
        </section>

        <!-- ── MATRIZ SELL OUT (Filas: Sell Out + Subnivel Clusters | Columnas: Meses) ── -->
        <section class="apple-glass-card rounded-[16px] border border-black/[0.06] shadow-xs overflow-hidden">
          <div class="px-4 py-3 border-b border-black/[0.06] flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span class="w-2 h-2 rounded-full bg-[#0071E3]"></span>
              <h2 class="text-xs font-bold text-[#1D1D1F] uppercase tracking-tight">
                Sell Out Mensual vs LY
              </h2>
              <span class="text-[9.5px] font-mono font-semibold text-[#0071E3] bg-blue-50 px-1.5 py-0.5 rounded border border-blue-200/80">
                {{ unidad }}
              </span>
            </div>
            <span class="text-[10.5px] font-mono text-[#86868B]">
              {{ fechaInicioAplicada }} al {{ fechaCorteAplicada }}
            </span>
          </div>

          <div class="overflow-x-auto custom-scroll">
            <table class="w-full text-left border-separate border-spacing-0 text-[11.5px]">
              <thead>
                <tr class="bg-[#F8F8FA] text-[#1D1D1F] text-[10px] font-bold uppercase tracking-wider">
                  <th class="sticky left-0 z-20 bg-[#F8F8FA] py-2.5 px-4 border-b border-r border-black/[0.06] min-w-[200px] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.06)]">
                    Sell Out
                  </th>
                  <th
                    v-for="(m, idx) in meses"
                    :key="m.key"
                    @mouseenter="hoverMesIdx = idx"
                    @mouseleave="hoverMesIdx = null"
                    class="py-2.5 px-3 text-right border-b border-black/[0.06] whitespace-nowrap font-mono transition-colors"
                    :class="hoverMesIdx === idx ? 'bg-blue-50/60 text-[#0071E3]' : ''"
                    :title="`${m.etiqueta} vs ${m.etiqueta_ly}`"
                  >
                    <div>{{ m.nombre }} {{ String(m.anio).slice(2) }}</div>
                    <div v-if="!m.es_cerrado" class="text-[8.5px] font-sans font-semibold text-[#0071E3] normal-case tracking-normal">
                      al {{ m.ty_fin.slice(8, 10) }}
                    </div>
                  </th>
                  <th class="py-2.5 px-4 text-right border-b border-l border-black/[0.08] bg-[#F2F2F5] whitespace-nowrap font-mono">
                    Total
                  </th>
                </tr>
              </thead>

              <tbody class="divide-y divide-black/[0.05] bg-white/80 font-mono tabular-nums">
                <!-- ── FILA 1: SELL OUT TY (Desplegable por Cluster -> Rutas) ── -->
                <tr
                  @click="seleccionGrafico = null"
                  class="hover:bg-blue-50/25 transition-colors cursor-pointer"
                  :class="seleccionGrafico === null ? 'bg-blue-50/20' : ''"
                >
                  <td
                    class="sticky left-0 z-10 py-2.5 px-3 font-sans font-bold text-[#1D1D1F] border-r border-black/[0.06] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.05)] whitespace-nowrap"
                    :class="seleccionGrafico === null ? 'bg-[#F5F9FF]' : 'bg-white'"
                  >
                    <div class="flex items-center gap-1.5">
                      <button
                        v-if="clusters.length > 0"
                        type="button"
                        @click.stop="tyExpandido = !tyExpandido"
                        class="w-5 h-5 rounded hover:bg-black/[0.06] inline-flex items-center justify-center text-[#6E6E73] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                        :title="tyExpandido ? 'Colapsar clusters de Sell Out TY' : 'Desplegar clusters de Sell Out TY'"
                      >
                        <svg
                          class="w-3.5 h-3.5 transition-transform duration-150"
                          :class="tyExpandido ? 'rotate-90 text-[#0071E3]' : ''"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </button>
                      <span>Sell Out TY</span>
                      <span
                        v-if="clusters.length > 0"
                        class="text-[9px] font-mono font-semibold text-[#86868B] bg-black/[0.04] px-1.5 py-0.2 rounded"
                      >
                        {{ clusters.length }}
                      </span>
                    </div>
                  </td>
                  <td
                    v-for="(m, idx) in meses"
                    :key="'ty-' + m.key"
                    @mouseenter="hoverMesIdx = idx"
                    @mouseleave="hoverMesIdx = null"
                    class="py-2.5 px-3 text-right whitespace-nowrap transition-colors"
                    :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                    :title="tooltipCeldaTotal(m)"
                  >
                    <div class="inline-flex items-baseline justify-end gap-1.5">
                      <span class="font-bold text-[#1D1D1F]">{{ formatNum(valorMesDe(sellOut, m.key).ty) }}</span>
                      <span class="text-[9.5px] font-bold" :class="colorVariacion(valorMesDe(sellOut, m.key).crec_pct)">
                        {{ formatPct(valorMesDe(sellOut, m.key).crec_pct) }}
                      </span>
                    </div>
                  </td>
                  <td class="py-2.5 px-4 text-right bg-[#F8F8FA] border-l border-black/[0.08] whitespace-nowrap">
                    <div class="inline-flex items-baseline justify-end gap-1.5">
                      <span class="font-bold text-[#1D1D1F]">{{ formatNum(sellOut.total_ty) }}</span>
                      <span class="text-[10px] font-bold" :class="colorVariacion(sellOut.crec_total_pct)">
                        {{ formatPct(sellOut.crec_total_pct) }}
                      </span>
                    </div>
                  </td>
                </tr>

                <!-- Subnivel Clusters -> Rutas dentro de Sell Out TY -->
                <template v-if="tyExpandido && clusters.length > 0">
                  <template v-for="cl in clusters" :key="'ty-cl-' + cl.cluster">
                    <tr
                      @click="seleccionarClusterGrafico(cl.cluster)"
                      class="bg-[#FAFAFC]/70 hover:bg-blue-50/35 transition-colors cursor-pointer"
                      :class="esClusterSeleccionado(cl.cluster) ? 'bg-blue-50/55' : ''"
                    >
                      <td
                        class="sticky left-0 z-10 py-1.5 pl-7 pr-3 font-sans border-r border-black/[0.06] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.04)] whitespace-nowrap"
                        :class="esClusterSeleccionado(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC]'"
                      >
                        <div class="flex items-center justify-between gap-2">
                          <div class="flex items-center gap-1">
                            <button
                              v-if="cl.rutas && cl.rutas.length > 0"
                              type="button"
                              @click.stop="toggleClusterRutas('ty', cl.cluster)"
                              class="w-4 h-4 rounded hover:bg-black/[0.06] inline-flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                              :title="estaClusterExpandido('ty', cl.cluster) ? 'Ocultar rutas' : 'Ver rutas'"
                            >
                              <svg
                                class="w-3 h-3 transition-transform duration-150"
                                :class="estaClusterExpandido('ty', cl.cluster) ? 'rotate-90 text-[#0071E3]' : ''"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                              >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                              </svg>
                            </button>
                            <span v-else class="w-4 h-4 shrink-0"></span>
                            <span
                              class="text-[11px]"
                              :class="esClusterSeleccionado(cl.cluster) ? 'text-[#0071E3] font-bold' : 'text-[#3A3A3C] font-semibold'"
                            >
                              {{ cl.cluster }}
                            </span>
                            <span
                              v-if="cl.rutas && cl.rutas.length > 0"
                              class="text-[8.5px] font-mono text-[#86868B]"
                            >
                              ({{ cl.rutas.length }})
                            </span>
                          </div>
                          <span class="text-[9px] font-mono text-[#86868B]">
                            {{ Number(cl.share_pct || 0).toFixed(1) }}%
                          </span>
                        </div>
                      </td>
                      <td
                        v-for="(m, idx) in meses"
                        :key="'ty-' + cl.cluster + '-' + m.key"
                        @mouseenter="hoverMesIdx = idx"
                        @mouseleave="hoverMesIdx = null"
                        class="py-1.5 px-3 text-right whitespace-nowrap transition-colors"
                        :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                        :title="tooltipCeldaCluster(cl, m)"
                      >
                        <div class="inline-flex items-baseline justify-end gap-1.5">
                          <span class="text-[#1D1D1F] font-semibold">{{ formatNum(valorMesDe(cl, m.key).ty) }}</span>
                          <span class="text-[9.5px] font-semibold" :class="colorVariacion(valorMesDe(cl, m.key).crec_pct)">
                            {{ formatPct(valorMesDe(cl, m.key).crec_pct) }}
                          </span>
                        </div>
                      </td>
                      <td
                        class="py-1.5 px-4 text-right bg-[#F5F5F7]/70 border-l border-black/[0.08] whitespace-nowrap"
                        :title="`TY: ${unidad} ${formatNum(cl.total_ty)} | LY: ${unidad} ${formatNum(cl.total_ly)}`"
                      >
                        <div class="inline-flex items-baseline justify-end gap-1.5">
                          <span class="font-semibold text-[#1D1D1F]">{{ formatNum(cl.total_ty) }}</span>
                          <span class="text-[9.5px] font-bold" :class="colorVariacion(cl.crec_total_pct)">
                            {{ formatPct(cl.crec_total_pct) }}
                          </span>
                        </div>
                      </td>
                    </tr>

                    <!-- Subnivel Rutas dentro del Cluster (TY) -->
                    <template v-if="estaClusterExpandido('ty', cl.cluster) && cl.rutas && cl.rutas.length > 0">
                      <tr
                        v-for="rt in cl.rutas"
                        :key="'ty-rt-' + cl.cluster + '-' + rt.ruta"
                        @click="seleccionarRutaGrafico(cl.cluster, rt.ruta)"
                        class="bg-white/60 hover:bg-blue-50/30 transition-colors cursor-pointer"
                        :class="esRutaSeleccionada(cl.cluster, rt.ruta) ? 'bg-blue-50/50' : ''"
                      >
                        <td
                          class="sticky left-0 z-10 py-1.5 pl-14 pr-3 font-sans border-r border-black/[0.06] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.03)] whitespace-nowrap"
                          :class="esRutaSeleccionada(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-white'"
                        >
                          <div class="flex items-center justify-between gap-2">
                            <span
                              class="text-[10.5px]"
                              :class="esRutaSeleccionada(cl.cluster, rt.ruta) ? 'text-[#0071E3] font-bold' : 'text-[#6E6E73] font-medium'"
                            >
                              {{ rt.ruta }}
                            </span>
                            <span class="text-[8.5px] font-mono text-[#AEAEB2]">
                              {{ Number(rt.share_pct || 0).toFixed(1) }}%
                            </span>
                          </div>
                        </td>
                        <td
                          v-for="(m, idx) in meses"
                          :key="'ty-' + cl.cluster + '-' + rt.ruta + '-' + m.key"
                          @mouseenter="hoverMesIdx = idx"
                          @mouseleave="hoverMesIdx = null"
                          class="py-1.5 px-3 text-right text-[11px] whitespace-nowrap transition-colors"
                          :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                          :title="tooltipCeldaRuta(cl.cluster, rt, m)"
                        >
                          <div class="inline-flex items-baseline justify-end gap-1.5">
                            <span class="text-[#3A3A3C]">{{ formatNum(valorMesDe(rt, m.key).ty) }}</span>
                            <span class="text-[9px] font-semibold" :class="colorVariacion(valorMesDe(rt, m.key).crec_pct)">
                              {{ formatPct(valorMesDe(rt, m.key).crec_pct) }}
                            </span>
                          </div>
                        </td>
                        <td
                          class="py-1.5 px-4 text-right text-[11px] bg-[#F8F8FA]/70 border-l border-black/[0.08] whitespace-nowrap"
                          :title="`TY: ${unidad} ${formatNum(rt.total_ty)} | LY: ${unidad} ${formatNum(rt.total_ly)}`"
                        >
                          <div class="inline-flex items-baseline justify-end gap-1.5">
                            <span class="font-medium text-[#1D1D1F]">{{ formatNum(rt.total_ty) }}</span>
                            <span class="text-[9px] font-bold" :class="colorVariacion(rt.crec_total_pct)">
                              {{ formatPct(rt.crec_total_pct) }}
                            </span>
                          </div>
                        </td>
                      </tr>
                    </template>
                  </template>
                </template>

                <!-- ── FILA 2: SELL OUT LY (Desplegable por Cluster -> Rutas) ── -->
                <tr
                  @click="seleccionGrafico = null"
                  class="hover:bg-blue-50/25 transition-colors cursor-pointer"
                >
                  <td class="sticky left-0 z-10 bg-white py-2.5 px-3 font-sans font-bold text-[#6E6E73] border-r border-black/[0.06] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.05)] whitespace-nowrap">
                    <div class="flex items-center gap-1.5">
                      <button
                        v-if="clusters.length > 0"
                        type="button"
                        @click.stop="lyExpandido = !lyExpandido"
                        class="w-5 h-5 rounded hover:bg-black/[0.06] inline-flex items-center justify-center text-[#6E6E73] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                        :title="lyExpandido ? 'Colapsar clusters de Sell Out LY' : 'Desplegar clusters de Sell Out LY'"
                      >
                        <svg
                          class="w-3.5 h-3.5 transition-transform duration-150"
                          :class="lyExpandido ? 'rotate-90 text-[#0071E3]' : ''"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </button>
                      <span>Sell Out LY</span>
                      <span
                        v-if="clusters.length > 0"
                        class="text-[9px] font-mono font-semibold text-[#86868B] bg-black/[0.04] px-1.5 py-0.2 rounded"
                      >
                        {{ clusters.length }}
                      </span>
                    </div>
                  </td>
                  <td
                    v-for="(m, idx) in meses"
                    :key="'ly-' + m.key"
                    @mouseenter="hoverMesIdx = idx"
                    @mouseleave="hoverMesIdx = null"
                    class="py-2.5 px-3 text-right font-semibold text-[#6E6E73] whitespace-nowrap transition-colors"
                    :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                    :title="tooltipCeldaTotal(m)"
                  >
                    {{ formatNum(valorMesDe(sellOut, m.key).ly) }}
                  </td>
                  <td class="py-2.5 px-4 text-right font-bold text-[#6E6E73] bg-[#F8F8FA] border-l border-black/[0.08] whitespace-nowrap">
                    {{ formatNum(sellOut.total_ly) }}
                  </td>
                </tr>

                <!-- Subnivel Clusters -> Rutas dentro de Sell Out LY -->
                <template v-if="lyExpandido && clusters.length > 0">
                  <template v-for="cl in clusters" :key="'ly-cl-' + cl.cluster">
                    <tr
                      @click="seleccionarClusterGrafico(cl.cluster)"
                      class="bg-[#FAFAFC]/70 hover:bg-blue-50/35 transition-colors cursor-pointer"
                      :class="esClusterSeleccionado(cl.cluster) ? 'bg-blue-50/55' : ''"
                    >
                      <td
                        class="sticky left-0 z-10 py-1.5 pl-7 pr-3 font-sans border-r border-black/[0.06] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.04)] whitespace-nowrap"
                        :class="esClusterSeleccionado(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC]'"
                      >
                        <div class="flex items-center justify-between gap-2">
                          <div class="flex items-center gap-1">
                            <button
                              v-if="cl.rutas && cl.rutas.length > 0"
                              type="button"
                              @click.stop="toggleClusterRutas('ly', cl.cluster)"
                              class="w-4 h-4 rounded hover:bg-black/[0.06] inline-flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                              :title="estaClusterExpandido('ly', cl.cluster) ? 'Ocultar rutas' : 'Ver rutas'"
                            >
                              <svg
                                class="w-3 h-3 transition-transform duration-150"
                                :class="estaClusterExpandido('ly', cl.cluster) ? 'rotate-90 text-[#0071E3]' : ''"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                              >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                              </svg>
                            </button>
                            <span v-else class="w-4 h-4 shrink-0"></span>
                            <span
                              class="text-[11px]"
                              :class="esClusterSeleccionado(cl.cluster) ? 'text-[#0071E3] font-bold' : 'text-[#6E6E73] font-semibold'"
                            >
                              {{ cl.cluster }}
                            </span>
                            <span
                              v-if="cl.rutas && cl.rutas.length > 0"
                              class="text-[8.5px] font-mono text-[#86868B]"
                            >
                              ({{ cl.rutas.length }})
                            </span>
                          </div>
                          <span class="text-[9px] font-mono text-[#86868B]">
                            {{ shareClusterLy(cl).toFixed(1) }}%
                          </span>
                        </div>
                      </td>
                      <td
                        v-for="(m, idx) in meses"
                        :key="'ly-' + cl.cluster + '-' + m.key"
                        @mouseenter="hoverMesIdx = idx"
                        @mouseleave="hoverMesIdx = null"
                        class="py-1.5 px-3 text-right text-[#6E6E73] whitespace-nowrap transition-colors"
                        :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                        :title="tooltipCeldaCluster(cl, m)"
                      >
                        {{ formatNum(valorMesDe(cl, m.key).ly) }}
                      </td>
                      <td
                        class="py-1.5 px-4 text-right font-semibold text-[#6E6E73] bg-[#F5F5F7]/70 border-l border-black/[0.08] whitespace-nowrap"
                        :title="`TY: ${unidad} ${formatNum(cl.total_ty)} | LY: ${unidad} ${formatNum(cl.total_ly)}`"
                      >
                        {{ formatNum(cl.total_ly) }}
                      </td>
                    </tr>

                    <!-- Subnivel Rutas dentro del Cluster (LY) -->
                    <template v-if="estaClusterExpandido('ly', cl.cluster) && cl.rutas && cl.rutas.length > 0">
                      <tr
                        v-for="rt in cl.rutas"
                        :key="'ly-rt-' + cl.cluster + '-' + rt.ruta"
                        @click="seleccionarRutaGrafico(cl.cluster, rt.ruta)"
                        class="bg-white/60 hover:bg-blue-50/30 transition-colors cursor-pointer"
                        :class="esRutaSeleccionada(cl.cluster, rt.ruta) ? 'bg-blue-50/50' : ''"
                      >
                        <td
                          class="sticky left-0 z-10 py-1.5 pl-14 pr-3 font-sans border-r border-black/[0.06] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.03)] whitespace-nowrap"
                          :class="esRutaSeleccionada(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-white'"
                        >
                          <div class="flex items-center justify-between gap-2">
                            <span
                              class="text-[10.5px]"
                              :class="esRutaSeleccionada(cl.cluster, rt.ruta) ? 'text-[#0071E3] font-bold' : 'text-[#86868B] font-medium'"
                            >
                              {{ rt.ruta }}
                            </span>
                            <span class="text-[8.5px] font-mono text-[#AEAEB2]">
                              {{ shareRutaLy(cl, rt).toFixed(1) }}%
                            </span>
                          </div>
                        </td>
                        <td
                          v-for="(m, idx) in meses"
                          :key="'ly-' + cl.cluster + '-' + rt.ruta + '-' + m.key"
                          @mouseenter="hoverMesIdx = idx"
                          @mouseleave="hoverMesIdx = null"
                          class="py-1.5 px-3 text-right text-[11px] text-[#86868B] whitespace-nowrap transition-colors"
                          :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                          :title="tooltipCeldaRuta(cl.cluster, rt, m)"
                        >
                          {{ formatNum(valorMesDe(rt, m.key).ly) }}
                        </td>
                        <td
                          class="py-1.5 px-4 text-right text-[11px] font-medium text-[#6E6E73] bg-[#F8F8FA]/70 border-l border-black/[0.08] whitespace-nowrap"
                          :title="`TY: ${unidad} ${formatNum(rt.total_ty)} | LY: ${unidad} ${formatNum(rt.total_ly)}`"
                        >
                          {{ formatNum(rt.total_ly) }}
                        </td>
                      </tr>
                    </template>
                  </template>
                </template>
              </tbody>
            </table>
          </div>
        </section>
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
const unidad = ref('Bs')

const tyExpandido = ref(true)
const lyExpandido = ref(false)
const clustersExpandidosRutas = ref({})
const seleccionGrafico = ref(null) // null | { cluster: string, ruta?: string }

const svgContainerRef = ref(null)
const hoverMesIdx = ref(null)

const plotArea = {
  x0: 72,
  w: 900,
  yTop: 18,
  yBottom: 204,
}

async function ejecutarConsulta() {
  cargando.value = true
  errorMensaje.value = ''
  hoverMesIdx.value = null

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
      } else if (seleccionGrafico.value.ruta && !(clFound.rutas || []).some((r) => r.ruta === seleccionGrafico.value.ruta)) {
        seleccionGrafico.value = { cluster: clFound.cluster }
      }
    }
  } catch (err) {
    errorMensaje.value = err?.response?.data?.message || 'Error al consultar los datos de Sell Out.'
  } finally {
    cargando.value = false
  }
}

function toggleClusterRutas(bloque, cluster) {
  const key = `${bloque}::${cluster}`
  clustersExpandidosRutas.value = {
    ...clustersExpandidosRutas.value,
    [key]: !clustersExpandidosRutas.value[key],
  }
}

function estaClusterExpandido(bloque, cluster) {
  return Boolean(clustersExpandidosRutas.value[`${bloque}::${cluster}`])
}

function seleccionarClusterGrafico(cluster) {
  if (seleccionGrafico.value && seleccionGrafico.value.cluster === cluster && !seleccionGrafico.value.ruta) {
    seleccionGrafico.value = null
  } else {
    seleccionGrafico.value = { cluster }
  }
}

function seleccionarRutaGrafico(cluster, ruta) {
  if (seleccionGrafico.value && seleccionGrafico.value.cluster === cluster && seleccionGrafico.value.ruta === ruta) {
    seleccionGrafico.value = null
  } else {
    seleccionGrafico.value = { cluster, ruta }
  }
}

function esClusterSeleccionado(cluster) {
  return Boolean(seleccionGrafico.value && seleccionGrafico.value.cluster === cluster && !seleccionGrafico.value.ruta)
}

function esRutaSeleccionada(cluster, ruta) {
  return Boolean(seleccionGrafico.value && seleccionGrafico.value.cluster === cluster && seleccionGrafico.value.ruta === ruta)
}

const serieActivaGrafico = computed(() => {
  if (seleccionGrafico.value) {
    const clFound = clusters.value.find((c) => c.cluster === seleccionGrafico.value.cluster)
    if (clFound) {
      if (seleccionGrafico.value.ruta) {
        const rtFound = (clFound.rutas || []).find((r) => r.ruta === seleccionGrafico.value.ruta)
        if (rtFound) return rtFound
      }
      return clFound
    }
  }
  return sellOut.value
})

const etiquetaSerieActiva = computed(() => {
  if (!seleccionGrafico.value) return 'Total Sell Out'
  if (seleccionGrafico.value.ruta) {
    return `${seleccionGrafico.value.cluster} · ${seleccionGrafico.value.ruta}`
  }
  return `Cluster: ${seleccionGrafico.value.cluster}`
})

function valorMesDe(nodo, key) {
  return nodo?.valores_mes?.[key] || { ty: 0, ly: 0, dif: 0, crec_pct: 0 }
}

function tooltipCeldaTotal(m) {
  const v = valorMesDe(sellOut.value, m.key)
  return `${m.etiqueta} | TY: ${unidad.value} ${formatNum(v.ty)} | LY: ${unidad.value} ${formatNum(v.ly)} | Crec: ${formatPct(v.crec_pct)}`
}

function tooltipCeldaCluster(cl, m) {
  const v = valorMesDe(cl, m.key)
  return `${cl.cluster} · ${m.etiqueta} | TY: ${unidad.value} ${formatNum(v.ty)} | LY: ${unidad.value} ${formatNum(v.ly)} | Crec: ${formatPct(v.crec_pct)}`
}

function tooltipCeldaRuta(clusterNombre, rt, m) {
  const v = valorMesDe(rt, m.key)
  return `${clusterNombre} · ${rt.ruta} · ${m.etiqueta} | TY: ${unidad.value} ${formatNum(v.ty)} | LY: ${unidad.value} ${formatNum(v.ly)} | Crec: ${formatPct(v.crec_pct)}`
}

function shareClusterLy(cl) {
  const totLy = Number(sellOut.value?.total_ly || 0)
  if (totLy <= 0) return 0
  return (Number(cl?.total_ly || 0) / totLy) * 100
}

function shareRutaLy(cl, rt) {
  const totClLy = Number(cl?.total_ly || 0)
  if (totClLy <= 0) return 0
  return (Number(rt?.total_ly || 0) / totClLy) * 100
}

function obtenerXMes(idx) {
  const n = meses.value.length
  if (n <= 1) return plotArea.x0 + plotArea.w / 2
  return plotArea.x0 + idx * (plotArea.w / (n - 1))
}

const puntosGrafico = computed(() => {
  const lista = meses.value
  const serie = serieActivaGrafico.value
  if (!lista.length || !serie) {
    return { tyPts: [], lyPts: [], yTicks: [] }
  }

  let maxVal = 0
  for (const m of lista) {
    const v = valorMesDe(serie, m.key)
    maxVal = Math.max(maxVal, Number(v.ty || 0), Number(v.ly || 0))
  }

  const techo = maxVal > 0 ? maxVal * 1.12 : 100
  const alto = plotArea.yBottom - plotArea.yTop

  const toY = (val) => plotArea.yBottom - (Math.max(0, Number(val || 0)) / techo) * alto

  const tyPts = lista.map((m, idx) => ({
    x: obtenerXMes(idx),
    y: toY(valorMesDe(serie, m.key).ty),
  }))

  const lyPts = lista.map((m, idx) => ({
    x: obtenerXMes(idx),
    y: toY(valorMesDe(serie, m.key).ly),
  }))

  const yTicks = [0, 0.25, 0.5, 0.75, 1].map((frac) => {
    const val = techo * frac
    return {
      y: plotArea.yBottom - frac * alto,
      label: formatCompacto(val),
    }
  })

  return { tyPts, lyPts, yTicks }
})

const pathTY = computed(() => {
  const pts = puntosGrafico.value.tyPts
  if (!pts.length) return ''
  return pts.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
})

const pathLY = computed(() => {
  const pts = puntosGrafico.value.lyPts
  if (!pts.length) return ''
  return pts.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
})

const areaTY = computed(() => {
  const pts = puntosGrafico.value.tyPts
  if (pts.length < 2) return ''
  const linea = pts.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ')
  const last = pts[pts.length - 1]
  const first = pts[0]
  return `${linea} L ${last.x.toFixed(1)} ${plotArea.yBottom} L ${first.x.toFixed(1)} ${plotArea.yBottom} Z`
})

const mesHoverActual = computed(() => {
  if (hoverMesIdx.value === null) return null
  return meses.value[hoverMesIdx.value] || null
})

const valorMesHover = computed(() => {
  if (!mesHoverActual.value || !serieActivaGrafico.value) {
    return { ty: 0, ly: 0, dif: 0, crec_pct: 0 }
  }
  return valorMesDe(serieActivaGrafico.value, mesHoverActual.value.key)
})

const estiloTooltip = computed(() => {
  if (hoverMesIdx.value === null || !meses.value.length) return {}
  const ratio = meses.value.length > 1 ? hoverMesIdx.value / (meses.value.length - 1) : 0.5
  if (ratio > 0.65) {
    return { right: '16px' }
  }
  return { left: `${Math.min(Math.max(ratio * 100, 6), 60)}%` }
})

function onSvgMouseMove(e) {
  if (!svgContainerRef.value || !meses.value.length) return
  const rect = svgContainerRef.value.getBoundingClientRect()
  const relX = ((e.clientX - rect.left) / rect.width) * 1000

  let mejorIdx = 0
  let menorDist = Infinity
  meses.value.forEach((_, idx) => {
    const dist = Math.abs(obtenerXMes(idx) - relX)
    if (dist < menorDist) {
      menorDist = dist
      mejorIdx = idx
    }
  })
  hoverMesIdx.value = mejorIdx
}

function formatNum(val) {
  const n = Number(val || 0)
  return n.toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
}

function formatDif(val) {
  const n = Number(val || 0)
  const signo = n > 0 ? '+' : ''
  return `${signo}${formatNum(n)}`
}

function formatPct(val) {
  const n = Number(val || 0)
  const signo = n > 0 ? '+' : ''
  return `${signo}${n.toFixed(1)}%`
}

function formatCompacto(val) {
  const n = Number(val || 0)
  if (n >= 1_000_000) return `${(n / 1_000_000).toFixed(1)}M`
  if (n >= 1_000) return `${(n / 1_000).toFixed(0)}K`
  return n.toFixed(0)
}

function colorVariacion(val) {
  const n = Number(val || 0)
  if (n > 0) return 'text-emerald-600'
  if (n < 0) return 'text-rose-600'
  return 'text-[#6E6E73]'
}

onMounted(() => {
  ejecutarConsulta()
})
</script>
