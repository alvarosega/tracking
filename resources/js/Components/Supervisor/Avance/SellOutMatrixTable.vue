<template>
  <section class="apple-glass-card rounded-[16px] border border-black/[0.06] shadow-xs overflow-hidden">
    <!-- Cabecera de la Matriz -->
    <div class="px-4 py-3 border-b border-black/[0.06] flex flex-wrap items-center justify-between gap-2 bg-white/60">
      <div class="flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-[#0071E3]"></span>
        <h2 class="text-xs font-bold text-[#1D1D1F] uppercase tracking-tight">
          Matriz Sell Out Mensual
        </h2>
        <span class="text-[9.5px] font-mono font-semibold text-[#6E6E73] bg-black/[0.04] px-1.5 py-0.5 rounded">
          {{ unidad }}
        </span>
      </div>

      <div class="flex items-center gap-3">
        <span class="hidden sm:inline text-[10.5px] font-mono text-[#86868B]">
          {{ fechaInicio }} al {{ fechaCorte }}
        </span>
        <button
          v-if="clusters.length > 0"
          type="button"
          @click="toggleExpandirTodo"
          class="text-[10.5px] font-semibold text-[#0071E3] hover:text-[#0077ED] transition-colors cursor-pointer"
        >
          {{ todoExpandido ? 'Colapsar todo' : 'Expandir todo' }}
        </button>
      </div>
    </div>

    <!-- Tabla Financiera con Columna Izquierda y Total Fijos -->
    <div class="overflow-x-auto custom-scroll">
      <table class="w-full text-left border-separate border-spacing-0 text-[11.5px]">
        <thead>
          <tr class="bg-[#F8F8FA] text-[#6E6E73] text-[10px] font-bold uppercase tracking-wider">
            <th class="sticky left-0 z-30 bg-[#F8F8FA] py-2.5 px-4 border-b border-r border-black/[0.08] min-w-[235px] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.06)] text-[#1D1D1F]">
              Sell Out / Cluster / Ruta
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
            <th class="sticky right-0 z-30 bg-[#F2F2F5] py-2.5 px-4 text-right border-b border-l border-black/[0.08] whitespace-nowrap font-mono text-[#1D1D1F] shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.06)]">
              Total
            </th>
          </tr>
        </thead>

        <tbody class="divide-y divide-black/[0.05] bg-white font-mono tabular-nums">
          <!-- ═══════════════════════════════════════════════════ -->
          <!-- BLOQUE 1: SELL OUT TY (Nivel 0 -> Cluster -> Ruta)  -->
          <!-- ═══════════════════════════════════════════════════ -->
          <tr
            @click="$emit('seleccionar', null)"
            class="transition-colors cursor-pointer group"
            :class="!seleccion ? 'bg-blue-50/35' : 'hover:bg-blue-50/20'"
          >
            <td
              class="sticky left-0 z-20 py-2.5 pl-3 pr-3.5 font-sans border-r border-black/[0.07] border-l-[3px] border-l-[#0071E3] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.06)] whitespace-nowrap transition-colors"
              :class="!seleccion ? 'bg-[#F3F8FF]' : 'bg-white group-hover:bg-[#F9FBFF]'"
            >
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                  <button
                    v-if="clusters.length > 0"
                    type="button"
                    @click.stop="tyExpandido = !tyExpandido"
                    class="w-5 h-5 rounded-[6px] hover:bg-black/[0.07] inline-flex items-center justify-center text-[#6E6E73] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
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
                  <span class="font-bold text-[12px] text-[#1D1D1F]">Sell Out TY</span>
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
              :key="'ty-' + m.key"
              @mouseenter="$emit('update:hoverMesIdx', idx)"
              @mouseleave="$emit('update:hoverMesIdx', null)"
              class="py-2.5 px-3 text-right whitespace-nowrap transition-colors"
              :class="hoverMesIdx === idx ? 'bg-blue-50/50' : ''"
              :title="tooltipNodo(sellOut, 'Sell Out Total', m)"
            >
              <div class="inline-flex items-center justify-end gap-1.5">
                <span class="font-bold text-[#1D1D1F]">{{ formatNum(valorMesDe(sellOut, m.key).ty) }}</span>
                <span
                  class="min-w-[44px] text-right text-[9.5px] font-bold px-1 py-0.5 rounded-[4px]"
                  :class="pillCrecimiento(valorMesDe(sellOut, m.key).crec_pct)"
                >
                  {{ formatPct(valorMesDe(sellOut, m.key).crec_pct) }}
                </span>
              </div>
            </td>

            <td
              class="sticky right-0 z-20 py-2.5 px-4 text-right border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.06)]"
              :class="!seleccion ? 'bg-[#EDF5FF]' : 'bg-[#F8F8FA]'"
            >
              <div class="inline-flex items-center justify-end gap-1.5">
                <span class="font-bold text-[#1D1D1F]">{{ formatNum(sellOut.total_ty) }}</span>
                <span
                  class="min-w-[46px] text-right text-[10px] font-bold px-1.5 py-0.5 rounded-[5px]"
                  :class="pillCrecimiento(sellOut.crec_total_pct)"
                >
                  {{ formatPct(sellOut.crec_total_pct) }}
                </span>
              </div>
            </td>
          </tr>

          <!-- Nivel 1 (Clusters) y Nivel 2 (Rutas) dentro de Sell Out TY -->
          <template v-if="tyExpandido && clusters.length > 0">
            <template v-for="cl in clusters" :key="'ty-cl-' + cl.cluster">
              <tr
                @click="onClickCluster(cl.cluster)"
                class="transition-colors cursor-pointer group"
                :class="esClusterActivo(cl.cluster) ? 'bg-blue-50/45' : 'bg-[#FAFAFC]/60 hover:bg-blue-50/25'"
              >
                <td
                  class="sticky left-0 z-20 py-2 pl-7 pr-3.5 font-sans border-r border-black/[0.07] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.04)] whitespace-nowrap transition-colors"
                  :class="esClusterActivo(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC] group-hover:bg-[#F3F8FF]'"
                >
                  <div class="flex items-center justify-between gap-2 pl-2 border-l-2 border-black/[0.08]">
                    <div class="flex items-center gap-1 min-w-0">
                      <button
                        v-if="cl.rutas?.length"
                        type="button"
                        @click.stop="toggleCluster('ty', cl.cluster)"
                        class="w-4 h-4 rounded hover:bg-black/[0.07] inline-flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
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
                        class="text-[11px] truncate"
                        :class="esClusterActivo(cl.cluster) ? 'text-[#0071E3] font-bold' : 'text-[#1D1D1F] font-semibold'"
                      >
                        {{ cl.cluster }}
                      </span>
                      <span v-if="cl.rutas?.length" class="text-[9px] font-mono text-[#86868B]">
                        ({{ cl.rutas.length }})
                      </span>
                    </div>
                    <span class="text-[9.5px] font-mono text-[#86868B] shrink-0">
                      {{ Number(cl.share_pct || 0).toFixed(1) }}%
                    </span>
                  </div>
                </td>

                <td
                  v-for="(m, idx) in meses"
                  :key="'ty-' + cl.cluster + '-' + m.key"
                  @mouseenter="$emit('update:hoverMesIdx', idx)"
                  @mouseleave="$emit('update:hoverMesIdx', null)"
                  class="py-2 px-3 text-right whitespace-nowrap transition-colors"
                  :class="hoverMesIdx === idx ? 'bg-blue-50/45' : ''"
                  :title="tooltipNodo(cl, cl.cluster, m)"
                >
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <span class="font-semibold text-[#1D1D1F]">{{ formatNum(valorMesDe(cl, m.key).ty) }}</span>
                    <span
                      class="min-w-[44px] text-right text-[9.5px] font-semibold"
                      :class="colorVariacion(valorMesDe(cl, m.key).crec_pct)"
                    >
                      {{ formatPct(valorMesDe(cl, m.key).crec_pct) }}
                    </span>
                  </div>
                </td>

                <td
                  class="sticky right-0 z-20 py-2 px-4 text-right border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.05)]"
                  :class="esClusterActivo(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#F5F5F7]'"
                  :title="`TY: ${unidad} ${formatNum(cl.total_ty)} | LY: ${unidad} ${formatNum(cl.total_ly)}`"
                >
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <span class="font-semibold text-[#1D1D1F]">{{ formatNum(cl.total_ty) }}</span>
                    <span
                      class="min-w-[46px] text-right text-[9.5px] font-bold"
                      :class="colorVariacion(cl.crec_total_pct)"
                    >
                      {{ formatPct(cl.crec_total_pct) }}
                    </span>
                  </div>
                </td>
              </tr>

              <!-- Nivel 2: Rutas dentro del Cluster (TY) -->
              <template v-if="estaClusterExpandido('ty', cl.cluster) && cl.rutas?.length">
                <tr
                  v-for="rt in cl.rutas"
                  :key="'ty-rt-' + cl.cluster + '-' + rt.ruta"
                  @click="onClickRuta(cl.cluster, rt.ruta)"
                  class="transition-colors cursor-pointer group"
                  :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-blue-50/45' : 'bg-white hover:bg-blue-50/20'"
                >
                  <td
                    class="sticky left-0 z-20 py-1.5 pl-12 pr-3.5 font-sans border-r border-black/[0.07] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.03)] whitespace-nowrap transition-colors"
                    :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-white group-hover:bg-[#F9FBFF]'"
                  >
                    <div class="flex items-center justify-between gap-2 pl-2.5 border-l border-black/[0.1]">
                      <span
                        class="text-[10.5px] truncate"
                        :class="esRutaActiva(cl.cluster, rt.ruta) ? 'text-[#0071E3] font-bold' : 'text-[#6E6E73] font-medium'"
                      >
                        {{ rt.ruta }}
                      </span>
                      <span class="text-[9px] font-mono text-[#AEAEB2] shrink-0">
                        {{ Number(rt.share_pct || 0).toFixed(1) }}%
                      </span>
                    </div>
                  </td>

                  <td
                    v-for="(m, idx) in meses"
                    :key="'ty-' + cl.cluster + '-' + rt.ruta + '-' + m.key"
                    @mouseenter="$emit('update:hoverMesIdx', idx)"
                    @mouseleave="$emit('update:hoverMesIdx', null)"
                    class="py-1.5 px-3 text-right text-[11px] whitespace-nowrap transition-colors"
                    :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                    :title="tooltipNodo(rt, `${cl.cluster} · ${rt.ruta}`, m)"
                  >
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <span class="text-[#3A3A3C]">{{ formatNum(valorMesDe(rt, m.key).ty) }}</span>
                      <span
                        class="min-w-[44px] text-right text-[9px] font-semibold"
                        :class="colorVariacion(valorMesDe(rt, m.key).crec_pct)"
                      >
                        {{ formatPct(valorMesDe(rt, m.key).crec_pct) }}
                      </span>
                    </div>
                  </td>

                  <td
                    class="sticky right-0 z-20 py-1.5 px-4 text-right text-[11px] border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.04)]"
                    :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC]'"
                    :title="`TY: ${unidad} ${formatNum(rt.total_ty)} | LY: ${unidad} ${formatNum(rt.total_ly)}`"
                  >
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <span class="font-medium text-[#1D1D1F]">{{ formatNum(rt.total_ty) }}</span>
                      <span
                        class="min-w-[46px] text-right text-[9px] font-bold"
                        :class="colorVariacion(rt.crec_total_pct)"
                      >
                        {{ formatPct(rt.crec_total_pct) }}
                      </span>
                    </div>
                  </td>
                </tr>
              </template>
            </template>
          </template>

          <!-- ═══════════════════════════════════════════════════ -->
          <!-- BLOQUE 2: SELL OUT LY (Nivel 0 -> Cluster -> Ruta)  -->
          <!-- ═══════════════════════════════════════════════════ -->
          <tr
            @click="$emit('seleccionar', null)"
            class="transition-colors cursor-pointer group border-t-2 border-black/[0.08]"
            :class="'hover:bg-blue-50/20'"
          >
            <td class="sticky left-0 z-20 bg-white group-hover:bg-[#F9FBFF] py-2.5 pl-3 pr-3.5 font-sans border-r border-black/[0.07] border-l-[3px] border-l-[#98989D] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.06)] whitespace-nowrap transition-colors">
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-1.5">
                  <button
                    v-if="clusters.length > 0"
                    type="button"
                    @click.stop="lyExpandido = !lyExpandido"
                    class="w-5 h-5 rounded-[6px] hover:bg-black/[0.07] inline-flex items-center justify-center text-[#6E6E73] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                    :title="lyExpandido ? 'Colapsar clusters de Sell Out LY' : 'Desplegar clusters de Sell Out LY'"
                  >
                    <svg
                      class="w-3.5 h-3.5 transition-transform duration-150"
                      :class="lyExpandido ? 'rotate-90 text-[#1D1D1F]' : ''"
                      fill="none"
                      stroke="currentColor"
                      viewBox="0 0 24 24"
                    >
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                    </svg>
                  </button>
                  <span class="font-bold text-[12px] text-[#6E6E73]">Sell Out LY</span>
                </div>
                <span
                  v-if="clusters.length > 0"
                  class="text-[9.5px] font-mono font-semibold text-[#86868B] bg-black/[0.045] px-1.5 py-0.5 rounded-[5px]"
                >
                  {{ clusters.length }}
                </span>
              </div>
            </td>

            <td
              v-for="(m, idx) in meses"
              :key="'ly-' + m.key"
              @mouseenter="$emit('update:hoverMesIdx', idx)"
              @mouseleave="$emit('update:hoverMesIdx', null)"
              class="py-2.5 px-3 text-right font-semibold text-[#6E6E73] whitespace-nowrap transition-colors"
              :class="hoverMesIdx === idx ? 'bg-blue-50/50' : ''"
              :title="tooltipNodo(sellOut, 'Sell Out Total', m)"
            >
              <div class="inline-flex items-center justify-end gap-1.5">
                <span>{{ formatNum(valorMesDe(sellOut, m.key).ly) }}</span>
                <span class="min-w-[44px]"></span>
              </div>
            </td>

            <td class="sticky right-0 z-20 bg-[#F8F8FA] py-2.5 px-4 text-right font-bold text-[#6E6E73] border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.06)]">
              <div class="inline-flex items-center justify-end gap-1.5">
                <span>{{ formatNum(sellOut.total_ly) }}</span>
                <span class="min-w-[46px]"></span>
              </div>
            </td>
          </tr>

          <!-- Nivel 1 (Clusters) y Nivel 2 (Rutas) dentro de Sell Out LY -->
          <template v-if="lyExpandido && clusters.length > 0">
            <template v-for="cl in clusters" :key="'ly-cl-' + cl.cluster">
              <tr
                @click="onClickCluster(cl.cluster)"
                class="transition-colors cursor-pointer group"
                :class="esClusterActivo(cl.cluster) ? 'bg-blue-50/45' : 'bg-[#FAFAFC]/60 hover:bg-blue-50/25'"
              >
                <td
                  class="sticky left-0 z-20 py-2 pl-7 pr-3.5 font-sans border-r border-black/[0.07] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.04)] whitespace-nowrap transition-colors"
                  :class="esClusterActivo(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC] group-hover:bg-[#F3F8FF]'"
                >
                  <div class="flex items-center justify-between gap-2 pl-2 border-l-2 border-black/[0.08]">
                    <div class="flex items-center gap-1 min-w-0">
                      <button
                        v-if="cl.rutas?.length"
                        type="button"
                        @click.stop="toggleCluster('ly', cl.cluster)"
                        class="w-4 h-4 rounded hover:bg-black/[0.07] inline-flex items-center justify-center text-[#86868B] hover:text-[#1D1D1F] transition-colors cursor-pointer shrink-0"
                        :title="estaClusterExpandido('ly', cl.cluster) ? 'Ocultar rutas' : 'Ver rutas'"
                      >
                        <svg
                          class="w-3 h-3 transition-transform duration-150"
                          :class="estaClusterExpandido('ly', cl.cluster) ? 'rotate-90 text-[#1D1D1F]' : ''"
                          fill="none"
                          stroke="currentColor"
                          viewBox="0 0 24 24"
                        >
                          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                        </svg>
                      </button>
                      <span v-else class="w-4 h-4 shrink-0"></span>
                      <span
                        class="text-[11px] truncate"
                        :class="esClusterActivo(cl.cluster) ? 'text-[#0071E3] font-bold' : 'text-[#6E6E73] font-semibold'"
                      >
                        {{ cl.cluster }}
                      </span>
                      <span v-if="cl.rutas?.length" class="text-[9px] font-mono text-[#86868B]">
                        ({{ cl.rutas.length }})
                      </span>
                    </div>
                    <span class="text-[9.5px] font-mono text-[#86868B] shrink-0">
                      {{ Number(cl.share_ly_pct ?? 0).toFixed(1) }}%
                    </span>
                  </div>
                </td>

                <td
                  v-for="(m, idx) in meses"
                  :key="'ly-' + cl.cluster + '-' + m.key"
                  @mouseenter="$emit('update:hoverMesIdx', idx)"
                  @mouseleave="$emit('update:hoverMesIdx', null)"
                  class="py-2 px-3 text-right text-[#6E6E73] whitespace-nowrap transition-colors"
                  :class="hoverMesIdx === idx ? 'bg-blue-50/45' : ''"
                  :title="tooltipNodo(cl, cl.cluster, m)"
                >
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <span>{{ formatNum(valorMesDe(cl, m.key).ly) }}</span>
                    <span class="min-w-[44px]"></span>
                  </div>
                </td>

                <td
                  class="sticky right-0 z-20 py-2 px-4 text-right font-semibold text-[#6E6E73] border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.05)]"
                  :class="esClusterActivo(cl.cluster) ? 'bg-[#EDF5FF]' : 'bg-[#F5F5F7]'"
                  :title="`TY: ${unidad} ${formatNum(cl.total_ty)} | LY: ${unidad} ${formatNum(cl.total_ly)}`"
                >
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <span>{{ formatNum(cl.total_ly) }}</span>
                    <span class="min-w-[46px]"></span>
                  </div>
                </td>
              </tr>

              <!-- Nivel 2: Rutas dentro del Cluster (LY) -->
              <template v-if="estaClusterExpandido('ly', cl.cluster) && cl.rutas?.length">
                <tr
                  v-for="rt in cl.rutas"
                  :key="'ly-rt-' + cl.cluster + '-' + rt.ruta"
                  @click="onClickRuta(cl.cluster, rt.ruta)"
                  class="transition-colors cursor-pointer group"
                  :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-blue-50/45' : 'bg-white hover:bg-blue-50/20'"
                >
                  <td
                    class="sticky left-0 z-20 py-1.5 pl-12 pr-3.5 font-sans border-r border-black/[0.07] shadow-[2px_0_6px_-2px_rgba(0,0,0,0.03)] whitespace-nowrap transition-colors"
                    :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-white group-hover:bg-[#F9FBFF]'"
                  >
                    <div class="flex items-center justify-between gap-2 pl-2.5 border-l border-black/[0.1]">
                      <span
                        class="text-[10.5px] truncate"
                        :class="esRutaActiva(cl.cluster, rt.ruta) ? 'text-[#0071E3] font-bold' : 'text-[#86868B] font-medium'"
                      >
                        {{ rt.ruta }}
                      </span>
                      <span class="text-[9px] font-mono text-[#AEAEB2] shrink-0">
                        {{ Number(rt.share_ly_pct ?? 0).toFixed(1) }}%
                      </span>
                    </div>
                  </td>

                  <td
                    v-for="(m, idx) in meses"
                    :key="'ly-' + cl.cluster + '-' + rt.ruta + '-' + m.key"
                    @mouseenter="$emit('update:hoverMesIdx', idx)"
                    @mouseleave="$emit('update:hoverMesIdx', null)"
                    class="py-1.5 px-3 text-right text-[11px] text-[#86868B] whitespace-nowrap transition-colors"
                    :class="hoverMesIdx === idx ? 'bg-blue-50/40' : ''"
                    :title="tooltipNodo(rt, `${cl.cluster} · ${rt.ruta}`, m)"
                  >
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <span>{{ formatNum(valorMesDe(rt, m.key).ly) }}</span>
                      <span class="min-w-[44px]"></span>
                    </div>
                  </td>

                  <td
                    class="sticky right-0 z-20 py-1.5 px-4 text-right text-[11px] font-medium text-[#6E6E73] border-l border-black/[0.08] whitespace-nowrap shadow-[-2px_0_6px_-2px_rgba(0,0,0,0.04)]"
                    :class="esRutaActiva(cl.cluster, rt.ruta) ? 'bg-[#EDF5FF]' : 'bg-[#FAFAFC]'"
                    :title="`TY: ${unidad} ${formatNum(rt.total_ty)} | LY: ${unidad} ${formatNum(rt.total_ly)}`"
                  >
                    <div class="inline-flex items-center justify-end gap-1.5">
                      <span>{{ formatNum(rt.total_ly) }}</span>
                      <span class="min-w-[46px]"></span>
                    </div>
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

<script setup>
import { ref, computed } from 'vue'

const props = defineProps({
  meses: { type: Array, default: () => [] },
  sellOut: { type: Object, required: true },
  clusters: { type: Array, default: () => [] },
  unidad: { type: String, default: 'Bs' },
  fechaInicio: { type: String, default: '' },
  fechaCorte: { type: String, default: '' },
  seleccion: { type: Object, default: null },
  hoverMesIdx: { type: Number, default: null },
})

const emit = defineEmits(['seleccionar', 'update:hoverMesIdx'])

const tyExpandido = ref(true)
const lyExpandido = ref(false)
const clustersExpandidos = ref({})

const todoExpandido = computed(() => {
  return tyExpandido.value && lyExpandido.value
})

function toggleExpandirTodo() {
  if (todoExpandido.value) {
    tyExpandido.value = false
    lyExpandido.value = false
    clustersExpandidos.value = {}
  } else {
    tyExpandido.value = true
    lyExpandido.value = true
  }
}

function toggleCluster(bloque, cluster) {
  const key = `${bloque}::${cluster}`
  clustersExpandidos.value = {
    ...clustersExpandidos.value,
    [key]: !clustersExpandidos.value[key],
  }
}

function estaClusterExpandido(bloque, cluster) {
  return Boolean(clustersExpandidos.value[`${bloque}::${cluster}`])
}

function onClickCluster(cluster) {
  if (props.seleccion?.cluster === cluster && !props.seleccion?.ruta) {
    emit('seleccionar', null)
  } else {
    emit('seleccionar', { cluster })
  }
}

function onClickRuta(cluster, ruta) {
  if (props.seleccion?.cluster === cluster && props.seleccion?.ruta === ruta) {
    emit('seleccionar', null)
  } else {
    emit('seleccionar', { cluster, ruta })
  }
}

function esClusterActivo(cluster) {
  return Boolean(props.seleccion?.cluster === cluster && !props.seleccion?.ruta)
}

function esRutaActiva(cluster, ruta) {
  return Boolean(props.seleccion?.cluster === cluster && props.seleccion?.ruta === ruta)
}

function valorMesDe(nodo, key) {
  return nodo?.valores_mes?.[key] || { ty: 0, ly: 0, crec_pct: 0 }
}

function tooltipNodo(nodo, titulo, m) {
  const v = valorMesDe(nodo, m.key)
  return `${titulo} · ${m.etiqueta} | TY: ${props.unidad} ${formatNum(v.ty)} | LY: ${props.unidad} ${formatNum(v.ly)} | Crec: ${formatPct(v.crec_pct)}`
}

function formatNum(val) {
  return Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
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
