<template>
  <SupervisorLayout title="Avance > Acumulado Covers">
    <div class="space-y-3 font-sans">
      <!-- Barra Superior de Filtros Transversales -->
      <AvanceFiltrosBar @consultar="consultarCovers" />

      <!-- Error -->
      <div
        v-if="errorMsg"
        class="p-3.5 rounded-[12px] bg-rose-50 text-rose-700 border border-rose-200 text-xs font-semibold text-center"
      >
        {{ errorMsg }}
      </div>

      <!-- Skeleton Loader -->
      <div v-else-if="cargando" class="space-y-3 animate-pulse">
        <div class="apple-glass-card rounded-[16px] p-4 h-[250px] bg-white/60"></div>
        <div class="apple-glass-card rounded-[16px] p-5 space-y-2.5">
          <div class="h-6 bg-black/[0.05] rounded-md w-1/4"></div>
          <div class="h-9 bg-black/[0.04] rounded-md"></div>
          <div class="h-9 bg-black/[0.04] rounded-md"></div>
          <div class="h-9 bg-black/[0.04] rounded-md"></div>
        </div>
      </div>

      <template v-else>
        <!-- 1. Evolución Diaria de Covers (sincronizada con la selección de la tabla) -->
        <CoversTrendChart
          :fechas="fechas"
          :serie="serieActiva"
          :seleccion="seleccion"
          @seleccionar="seleccion = $event"
        />

        <!-- 2. Matriz Completa: Código > Cluster > Ruta > Clientes -->
        <section class="apple-glass-card rounded-[16px] overflow-hidden shadow-xs border border-black/[0.06]">
          <!-- Cabecera de la Matriz -->
          <div class="px-3.5 py-2.5 border-b border-black/[0.06] flex flex-wrap items-center justify-between gap-2 bg-white/60">
            <div class="flex flex-wrap items-center gap-2">
              <span class="w-2 h-2 rounded-full bg-[#0071E3]"></span>
              <h2 class="text-[11.5px] font-bold text-[#1D1D1F] uppercase tracking-tight">
                Reporte de Covers
              </h2>
              <span class="text-[9.5px] font-mono text-[#6E6E73] bg-black/[0.04] px-1.5 py-0.5 rounded">
                {{ codigosFiltrados.length }} códigos
              </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <div class="relative w-52 sm:w-64">
                <input
                  v-model="filtroTexto"
                  type="text"
                  placeholder="Buscar código, cluster, ruta o cliente..."
                  class="w-full pl-7 pr-2.5 py-1 text-[11px] rounded-[8px] bg-black/[0.04] border-0 text-[#1D1D1F] placeholder-[#86868B] focus:ring-1 focus:ring-[#0071E3] focus:bg-white transition-all font-medium"
                />
                <svg class="w-3.5 h-3.5 text-[#86868B] absolute left-2 top-1.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
              </div>

              <button
                v-if="codigosFiltrados.length > 0"
                type="button"
                @click="toggleExpandirTodo"
                class="px-2 py-1 text-[10.5px] font-semibold rounded-[7px] text-[#0071E3] hover:bg-blue-50/70 transition-colors cursor-pointer whitespace-nowrap"
              >
                {{ todoExpandido ? 'Colapsar todo' : 'Expandir todo' }}
              </button>
            </div>
          </div>

          <div class="overflow-x-auto custom-scroll">
            <table class="w-full text-left border-collapse text-xs">
              <thead>
                <tr class="bg-[#F8F8FA] border-b border-black/[0.07] text-[10px] font-bold text-[#6E6E73] uppercase tracking-wider">
                  <th class="py-2.5 px-3 whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('codigo')">
                    <div class="flex items-center gap-1">
                      <span>Código / Cluster / Ruta / Cliente</span>
                      <span v-if="columnaOrden === 'codigo'" class="text-[#0071E3]">{{ ordenAsc ? '▲' : '▼' }}</span>
                    </div>
                  </th>
                  <th class="py-2.5 px-2.5 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('clientes')">
                    <span>Clientes</span>
                    <span v-if="columnaOrden === 'clientes'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </th>
                  <th class="py-2.5 px-2.5 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('unidades')">
                    <span>Unidades</span>
                    <span v-if="columnaOrden === 'unidades'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </th>
                  <th class="py-2.5 px-2.5 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('venta_bs')">
                    <span>Venta (Bs)</span>
                    <span v-if="columnaOrden === 'venta_bs'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </th>
                  <th class="py-2.5 px-2.5 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('descuento_bs')">
                    <span>Promo (Bs)</span>
                    <span v-if="columnaOrden === 'descuento_bs'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </th>
                  <th class="py-2.5 px-2.5 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('desc_pct')" title="Porcentaje de descuento promocional sobre venta bruta">
                    <span>% Desc.</span>
                    <span v-if="columnaOrden === 'desc_pct'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </th>
                  <th class="py-2.5 px-2.5 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F]" @click="ordenarPor('drop_cliente')" title="Venta promedio por cliente">
                    <span>Drop / Cli</span>
                    <span v-if="columnaOrden === 'drop_cliente'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </th>
                  <th class="py-2.5 px-3 text-right whitespace-nowrap cursor-pointer hover:text-[#1D1D1F] w-32" @click="ordenarPor('share_pct')">
                    <span>% Part.</span>
                    <span v-if="columnaOrden === 'share_pct'" class="text-[#0071E3] ml-1">{{ ordenAsc ? '▲' : '▼' }}</span>
                  </th>
                </tr>
              </thead>

              <tbody class="divide-y divide-black/[0.045] bg-white">
                <tr v-if="codigosFiltrados.length === 0">
                  <td colspan="8" class="py-10 px-4 text-center text-xs text-[#86868B]">
                    No se encontraron códigos de escala_producto en el rango y filtros seleccionados.
                  </td>
                </tr>

                <template v-for="cod in codigosFiltrados" :key="cod.codigo">
                  <!-- Nivel 1: Código escala_producto -->
                  <tr
                    @click="onClickCodigo(cod.codigo)"
                    class="transition-colors cursor-pointer group"
                    :class="esCodigoActivo(cod.codigo) ? 'bg-blue-50/50' : (estaExpandido(cod.codigo) ? 'bg-blue-50/20' : 'hover:bg-black/[0.02]')"
                  >
                    <td class="py-2 px-3 whitespace-nowrap">
                      <div class="flex items-center gap-1.5">
                        <button
                          type="button"
                          @click.stop="toggleExpandir(cod.codigo)"
                          class="w-4 h-4 rounded hover:bg-black/[0.07] inline-flex items-center justify-center text-[#6E6E73] transition-transform duration-150 shrink-0 cursor-pointer"
                          :class="estaExpandido(cod.codigo) ? 'rotate-90 text-[#0071E3]' : ''"
                        >
                          <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                          </svg>
                        </button>
                        <span
                          class="font-mono font-bold text-[11.5px]"
                          :class="esCodigoActivo(cod.codigo) ? 'text-[#0071E3]' : 'text-[#1D1D1F]'"
                        >
                          {{ cod.codigo }}
                        </span>
                        <span class="text-[9px] font-mono font-semibold text-[#6E6E73] bg-black/[0.045] px-1.5 py-0.5 rounded">
                          {{ cod.clusters_count }} {{ cod.clusters_count === 1 ? 'cluster' : 'clusters' }}
                        </span>
                      </div>
                    </td>
                    <td class="py-2 px-2.5 text-right font-mono tabular-nums font-bold text-[#0071E3]">
                      {{ fmt(cod.clientes) }}
                    </td>
                    <td class="py-2 px-2.5 text-right font-mono tabular-nums font-semibold text-[#1D1D1F]">
                      {{ fmt(cod.unidades) }}
                    </td>
                    <td class="py-2 px-2.5 text-right font-mono tabular-nums font-bold text-[#1D1D1F]">
                      {{ fmtBs(cod.venta_bs) }}
                    </td>
                    <td class="py-2 px-2.5 text-right font-mono tabular-nums font-semibold text-amber-700">
                      {{ fmtBs(cod.descuento_bs) }}
                    </td>
                    <td class="py-2 px-2.5 text-right font-mono tabular-nums text-[11px] font-semibold text-amber-700/90">
                      {{ fmtPct(cod.desc_pct) }}
                    </td>
                    <td class="py-2 px-2.5 text-right font-mono tabular-nums text-[11px] text-[#3A3A3C]">
                      {{ fmtDec(cod.drop_cliente) }}
                    </td>
                    <td class="py-2 px-3 text-right font-mono tabular-nums">
                      <div class="flex items-center justify-end gap-1.5">
                        <div class="w-12 h-1.5 rounded-full bg-black/[0.06] overflow-hidden hidden sm:block">
                          <div class="h-full rounded-full bg-[#0071E3]" :style="{ width: `${Math.min(100, Number(cod.share_pct || 0))}%` }"></div>
                        </div>
                        <span class="font-bold text-[#1D1D1F] w-10 text-right">{{ fmtPct(cod.share_pct) }}</span>
                      </div>
                    </td>
                  </tr>

                  <!-- Nivel 2: Clusters (fact_ventas.cluster_t) -->
                  <template v-if="estaExpandido(cod.codigo)">
                    <template v-for="cl in cod.clusters" :key="`${cod.codigo}::${cl.cluster}`">
                      <tr
                        @click="onClickCluster(cod.codigo, cl.cluster)"
                        class="transition-colors cursor-pointer"
                        :class="esClusterActivo(cod.codigo, cl.cluster) ? 'bg-blue-50/45' : 'bg-[#FAFAFC] hover:bg-blue-50/20'"
                      >
                        <td class="py-1.5 pl-7 pr-3 whitespace-nowrap">
                          <div class="flex items-center gap-1.5 pl-2 border-l-2 border-[#0071E3]/30">
                            <button
                              type="button"
                              @click.stop="toggleExpandirCluster(cod.codigo, cl.cluster)"
                              class="w-4 h-4 rounded hover:bg-black/[0.07] inline-flex items-center justify-center text-[#86868B] transition-transform duration-150 shrink-0 cursor-pointer"
                              :class="estaClusterExpandido(cod.codigo, cl.cluster) ? 'rotate-90 text-[#0071E3]' : ''"
                            >
                              <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                              </svg>
                            </button>
                            <span
                              class="text-[11px] font-semibold"
                              :class="esClusterActivo(cod.codigo, cl.cluster) ? 'text-[#0071E3] font-bold' : 'text-[#3A3A3C]'"
                            >
                              {{ cl.cluster }}
                            </span>
                            <span class="text-[9px] font-mono text-[#86868B] bg-black/[0.04] px-1.5 py-0.2 rounded">
                              {{ cl.rutas_count || (cl.rutas ? cl.rutas.length : 0) }} {{ (cl.rutas_count || (cl.rutas ? cl.rutas.length : 0)) === 1 ? 'ruta' : 'rutas' }}
                            </span>
                          </div>
                        </td>
                        <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[11px] text-[#0071E3] font-medium">
                          {{ fmt(cl.clientes) }}
                        </td>
                        <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[11px] text-[#3A3A3C]">
                          {{ fmt(cl.unidades) }}
                        </td>
                        <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[11px] font-medium text-[#1D1D1F]">
                          {{ fmtBs(cl.venta_bs) }}
                        </td>
                        <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[11px] text-amber-700/90">
                          {{ fmtBs(cl.descuento_bs) }}
                        </td>
                        <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10.5px] text-amber-700/80">
                          {{ fmtPct(cl.desc_pct) }}
                        </td>
                        <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10.5px] text-[#6E6E73]">
                          {{ fmtDec(cl.drop_cliente) }}
                        </td>
                        <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10.5px] text-[#6E6E73]">
                          <div class="flex items-center justify-end gap-1.5">
                            <div class="w-12 h-1 rounded-full bg-black/[0.06] overflow-hidden hidden sm:block">
                              <div class="h-full rounded-full bg-[#0071E3]/55" :style="{ width: `${Math.min(100, Number(cl.share_pct || 0))}%` }"></div>
                            </div>
                            <span class="w-10 text-right">{{ fmtPct(cl.share_pct) }}</span>
                          </div>
                        </td>
                      </tr>

                      <!-- Nivel 3: Rutas (fact_ventas.ruta) -->
                      <template v-if="estaClusterExpandido(cod.codigo, cl.cluster)">
                        <template v-for="rt in cl.rutas || []" :key="`${cod.codigo}::${cl.cluster}::${rt.ruta}`">
                          <tr
                            @click="onClickRuta(cod.codigo, cl.cluster, rt.ruta)"
                            class="transition-colors cursor-pointer"
                            :class="esRutaActiva(cod.codigo, cl.cluster, rt.ruta) ? 'bg-blue-50/40' : 'bg-white hover:bg-blue-50/15'"
                          >
                            <td class="py-1.5 pl-12 pr-3 whitespace-nowrap">
                              <div class="flex items-center gap-1.5 pl-2 border-l border-dashed border-black/[0.14]">
                                <button
                                  v-if="rt.clientes_detalle && rt.clientes_detalle.length > 0"
                                  type="button"
                                  @click.stop="toggleExpandirRuta(cod.codigo, cl.cluster, rt.ruta)"
                                  class="w-3.5 h-3.5 rounded hover:bg-black/[0.07] inline-flex items-center justify-center text-[#86868B] transition-transform duration-150 shrink-0 cursor-pointer"
                                  :class="estaRutaExpandida(cod.codigo, cl.cluster, rt.ruta) ? 'rotate-90 text-[#0071E3]' : ''"
                                >
                                  <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
                                  </svg>
                                </button>
                                <span
                                  class="font-mono text-[10.5px] font-semibold"
                                  :class="esRutaActiva(cod.codigo, cl.cluster, rt.ruta) ? 'text-[#0071E3]' : 'text-[#3A3A3C]'"
                                >
                                  {{ rt.ruta }}
                                </span>
                              </div>
                            </td>
                            <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10.5px] text-[#0071E3]/90">
                              {{ fmt(rt.clientes) }}
                            </td>
                            <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10.5px] text-[#6E6E73]">
                              {{ fmt(rt.unidades) }}
                            </td>
                            <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10.5px] text-[#3A3A3C]">
                              {{ fmtBs(rt.venta_bs) }}
                            </td>
                            <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10.5px] text-amber-700/80">
                              {{ fmtBs(rt.descuento_bs) }}
                            </td>
                            <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10px] text-amber-700/75">
                              {{ fmtPct(rt.desc_pct) }}
                            </td>
                            <td class="py-1.5 px-2.5 text-right font-mono tabular-nums text-[10px] text-[#86868B]">
                              {{ fmtDec(rt.drop_cliente) }}
                            </td>
                            <td class="py-1.5 px-3 text-right font-mono tabular-nums text-[10px] text-[#86868B]">
                              <div class="flex items-center justify-end gap-1.5">
                                <div class="w-12 h-1 rounded-full bg-black/[0.05] overflow-hidden hidden sm:block">
                                  <div class="h-full rounded-full bg-[#0071E3]/35" :style="{ width: `${Math.min(100, Number(rt.share_pct || 0))}%` }"></div>
                                </div>
                                <span class="w-10 text-right">{{ fmtPct(rt.share_pct) }}</span>
                              </div>
                            </td>
                          </tr>

                          <!-- Nivel 4: Clientes dentro de la Ruta -->
                          <template v-if="estaRutaExpandida(cod.codigo, cl.cluster, rt.ruta)">
                            <tr
                              v-for="cli in rt.clientes_detalle || []"
                              :key="`${cod.codigo}::${cl.cluster}::${rt.ruta}::${cli.cliente_id}-${cli.cliente}`"
                              class="bg-[#FCFDFE] hover:bg-blue-50/15 transition-colors"
                            >
                              <td class="py-1 pl-16 pr-3 whitespace-nowrap">
                                <div class="flex items-center gap-1.5 pl-2 border-l border-black/[0.08]">
                                  <span class="text-[10px] text-[#3A3A3C] truncate max-w-[220px]" :title="cli.productos_resumen || cli.cliente">
                                    {{ cli.cliente }}
                                  </span>
                                  <button
                                    v-if="cli.cliente_id > 0"
                                    type="button"
                                    @click.stop="copiarIdCliente(cli.cliente_id)"
                                    class="font-mono text-[9px] px-1 rounded transition-colors cursor-pointer"
                                    :class="copiadoId === cli.cliente_id ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-[#86868B] hover:text-[#0071E3] hover:bg-blue-50'"
                                    :title="copiadoId === cli.cliente_id ? 'Copiado' : `Copiar código ${cli.cliente_id}`"
                                  >
                                    ({{ cli.cliente_id }})
                                  </button>
                                  <span v-if="cli.productos_count > 0" class="text-[8.5px] font-mono text-[#AEAEB2]" :title="cli.productos_resumen">
                                    · {{ cli.productos_count }} sku
                                  </span>
                                </div>
                              </td>
                              <td class="py-1 px-2.5 text-right font-mono text-[10px] text-[#AEAEB2]">1</td>
                              <td class="py-1 px-2.5 text-right font-mono tabular-nums text-[10px] text-[#6E6E73]">
                                {{ fmt(cli.unidades) }}
                              </td>
                              <td class="py-1 px-2.5 text-right font-mono tabular-nums text-[10px] text-[#3A3A3C]">
                                {{ fmtBs(cli.venta_bs) }}
                              </td>
                              <td class="py-1 px-2.5 text-right font-mono tabular-nums text-[10px] text-amber-700/75">
                                {{ fmtBs(cli.descuento_bs) }}
                              </td>
                              <td class="py-1 px-2.5 text-right font-mono tabular-nums text-[9.5px] text-amber-700/70">
                                {{ fmtPct(cli.desc_pct) }}
                              </td>
                              <td class="py-1 px-2.5 text-right font-mono text-[9.5px] text-[#AEAEB2]">-</td>
                              <td class="py-1 px-3 text-right font-mono text-[9.5px] text-[#AEAEB2]">-</td>
                            </tr>
                          </template>
                        </template>
                      </template>
                    </template>
                  </template>
                </template>
              </tbody>

              <tfoot v-if="codigosFiltrados.length > 0">
                <tr class="bg-[#F5F5F7] border-t border-black/[0.08] font-bold text-[#1D1D1F]">
                  <td class="py-2.5 px-3 uppercase text-[10px] tracking-wider">
                    Total Consolidado ({{ codigosFiltrados.length }} códigos)
                  </td>
                  <td class="py-2.5 px-2.5 text-right font-mono tabular-nums text-[#0071E3]">
                    {{ fmt(totales.clientes_total) }}
                  </td>
                  <td class="py-2.5 px-2.5 text-right font-mono tabular-nums">
                    {{ fmt(totales.unidades_total) }}
                  </td>
                  <td class="py-2.5 px-2.5 text-right font-mono tabular-nums">
                    {{ fmtBs(totales.venta_total) }}
                  </td>
                  <td class="py-2.5 px-2.5 text-right font-mono tabular-nums text-amber-800">
                    {{ fmtBs(totales.descuento_total) }}
                  </td>
                  <td class="py-2.5 px-2.5 text-right font-mono tabular-nums text-amber-800">
                    {{ fmtPct(totales.desc_pct) }}
                  </td>
                  <td class="py-2.5 px-2.5 text-right font-mono tabular-nums">
                    {{ fmtDec(totales.drop_cliente) }}
                  </td>
                  <td class="py-2.5 px-3 text-right font-mono tabular-nums">
                    100.0%
                  </td>
                </tr>
              </tfoot>
            </table>
          </div>
        </section>

        <!-- 3. Distribución Global por Cluster (fact_ventas.cluster_t) -->
        <section
          v-if="resumenClusters.length > 0"
          class="apple-glass-card rounded-[16px] p-3.5 border border-black/[0.06] shadow-xs"
        >
          <div class="flex items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-black/[0.06]">
            <div class="flex items-center gap-2">
              <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
              <h3 class="text-[11px] font-bold uppercase tracking-wider text-[#1D1D1F]">
                Distribución por Cluster (cluster_t)
              </h3>
            </div>
            <span class="text-[10px] font-mono text-[#86868B]">
              Clic en un cluster para filtrar la tabla
            </span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-2">
            <button
              v-for="cl in resumenClusters"
              :key="'res-cl-' + cl.cluster"
              type="button"
              @click="filtrarPorClusterResumen(cl.cluster)"
              class="text-left p-2.5 rounded-[11px] border transition-all cursor-pointer"
              :class="filtroTexto.trim().toLowerCase() === cl.cluster.toLowerCase()
                ? 'bg-blue-50/70 border-[#0071E3]/40 shadow-2xs'
                : 'bg-white/75 border-black/[0.06] hover:border-[#0071E3]/30 hover:bg-white'"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="text-[11px] font-bold text-[#1D1D1F] truncate">{{ cl.cluster }}</span>
                <span class="font-mono text-[10.5px] font-bold text-[#0071E3] shrink-0">{{ fmtPct(cl.share_pct) }}</span>
              </div>
              <div class="w-full h-1.5 rounded-full bg-black/[0.06] overflow-hidden my-1.5">
                <div class="h-full rounded-full bg-[#0071E3]" :style="{ width: `${Math.min(100, Number(cl.share_pct || 0))}%` }"></div>
              </div>
              <div class="flex items-center justify-between text-[10px] font-mono tabular-nums text-[#6E6E73]">
                <span>Bs {{ fmt(cl.venta_bs) }}</span>
                <span class="text-amber-700 font-semibold">Promo {{ fmtPct(cl.desc_pct) }}</span>
              </div>
              <div class="flex items-center justify-between text-[9.5px] font-mono tabular-nums text-[#86868B] mt-0.5">
                <span>{{ fmt(cl.clientes) }} cli · {{ fmt(cl.unidades) }} u.</span>
                <span>{{ cl.codigos_count }} cód · {{ cl.rutas_count }} r.</span>
              </div>
            </button>
          </div>
        </section>
      </template>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import axios from 'axios'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import AvanceFiltrosBar from '@/Pages/Supervisor/Avance/AvanceFiltrosBar.vue'
import CoversTrendChart from '@/Components/Supervisor/Avance/CoversTrendChart.vue'
import { useAvanceStore } from '@/Stores/avanceStore'

const props = defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  meses: { type: Array, default: () => [] },
  fecha_inicio_default: { type: String, default: '' },
  fecha_corte_default: { type: String, default: '' },
  mes_default: { type: String, default: '' },
  dias_calendario: { type: Object, default: () => ({}) },
})

const store = useAvanceStore()

const cargando = ref(false)
const errorMsg = ref('')
const fechas = ref([])
const codigos = ref([])
const resumenClusters = ref([])
const totales = ref({})
const seleccion = ref(null)

const filtroTexto = ref('')
const columnaOrden = ref('venta_bs')
const ordenAsc = ref(false)
const copiadoId = ref(null)

const codigosExpandidos = reactive(new Set())
const clustersExpandidos = reactive(new Set())
const rutasExpandidas = reactive(new Set())

const fmt = (v) => (Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 0, maximumFractionDigits: 0 })
const fmtDec = (v) => (Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 1, maximumFractionDigits: 1 })
const fmtBs = (v) => `Bs ${(Number(v) || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
const fmtPct = (v) => `${(Number(v) || 0).toFixed(1)}%`

const serieActiva = computed(() => {
  const sel = seleccion.value
  if (!sel) return totales.value
  const codObj = (codigos.value || []).find(c => c.codigo === sel.codigo)
  if (!codObj) return totales.value
  if (!sel.cluster) return codObj
  const clObj = (codObj.clusters || []).find(cl => cl.cluster === sel.cluster)
  if (!clObj) return codObj
  if (!sel.ruta) return clObj
  const rtObj = (clObj.rutas || []).find(rt => rt.ruta === sel.ruta)
  return rtObj || clObj
})

function esCodigoActivo(codigo) {
  return Boolean(seleccion.value?.codigo === codigo && !seleccion.value?.cluster)
}
function esClusterActivo(codigo, cluster) {
  return Boolean(seleccion.value?.codigo === codigo && seleccion.value?.cluster === cluster && !seleccion.value?.ruta)
}
function esRutaActiva(codigo, cluster, ruta) {
  return Boolean(seleccion.value?.codigo === codigo && seleccion.value?.cluster === cluster && seleccion.value?.ruta === ruta)
}

function onClickCodigo(codigo) {
  seleccion.value = esCodigoActivo(codigo) ? null : { codigo }
  toggleExpandir(codigo)
}

function onClickCluster(codigo, cluster) {
  seleccion.value = esClusterActivo(codigo, cluster) ? { codigo } : { codigo, cluster }
  toggleExpandirCluster(codigo, cluster)
}

function onClickRuta(codigo, cluster, ruta) {
  seleccion.value = esRutaActiva(codigo, cluster, ruta) ? { codigo, cluster } : { codigo, cluster, ruta }
  toggleExpandirRuta(codigo, cluster, ruta)
}

function estaExpandido(codigo) {
  return codigosExpandidos.has(codigo)
}

function toggleExpandir(codigo) {
  if (codigosExpandidos.has(codigo)) codigosExpandidos.delete(codigo)
  else codigosExpandidos.add(codigo)
}

function claveCluster(codigo, cluster) {
  return `${codigo}::${cluster}`
}

function estaClusterExpandido(codigo, cluster) {
  return clustersExpandidos.has(claveCluster(codigo, cluster))
}

function toggleExpandirCluster(codigo, cluster) {
  const key = claveCluster(codigo, cluster)
  if (clustersExpandidos.has(key)) clustersExpandidos.delete(key)
  else clustersExpandidos.add(key)
}

function claveRuta(codigo, cluster, ruta) {
  return `${codigo}::${cluster}::${ruta}`
}

function estaRutaExpandida(codigo, cluster, ruta) {
  return rutasExpandidas.has(claveRuta(codigo, cluster, ruta))
}

function toggleExpandirRuta(codigo, cluster, ruta) {
  const key = claveRuta(codigo, cluster, ruta)
  if (rutasExpandidas.has(key)) rutasExpandidas.delete(key)
  else rutasExpandidas.add(key)
}

const todoExpandido = computed(() => {
  if (codigosFiltrados.value.length === 0) return false
  return codigosFiltrados.value.every(c => codigosExpandidos.has(c.codigo))
})

function toggleExpandirTodo() {
  if (todoExpandido.value) {
    codigosExpandidos.clear()
    clustersExpandidos.clear()
    rutasExpandidas.clear()
  } else {
    codigosFiltrados.value.forEach(c => {
      codigosExpandidos.add(c.codigo)
      ;(c.clusters || []).forEach(cl => {
        clustersExpandidos.add(claveCluster(c.codigo, cl.cluster))
      })
    })
  }
}

function filtrarPorClusterResumen(cluster) {
  if (filtroTexto.value.trim().toLowerCase() === cluster.toLowerCase()) {
    filtroTexto.value = ''
  } else {
    filtroTexto.value = cluster
    codigosFiltrados.value.forEach(c => codigosExpandidos.add(c.codigo))
  }
}

async function copiarIdCliente(id) {
  try {
    await navigator.clipboard.writeText(String(id))
    copiadoId.value = id
    setTimeout(() => {
      if (copiadoId.value === id) copiadoId.value = null
    }, 1500)
  } catch {
    // ignore
  }
}

function ordenarPor(col) {
  if (columnaOrden.value === col) {
    ordenAsc.value = !ordenAsc.value
  } else {
    columnaOrden.value = col
    ordenAsc.value = col === 'codigo'
  }
}

const codigosFiltrados = computed(() => {
  let list = codigos.value || []
  const q = filtroTexto.value.trim().toLowerCase()

  if (q) {
    list = list
      .map(c => {
        if (String(c.codigo || '').toLowerCase().includes(q)) return c

        const clustersMatch = (c.clusters || [])
          .map(cl => {
            if (String(cl.cluster || '').toLowerCase().includes(q)) return cl
            const rutasMatch = (cl.rutas || [])
              .map(rt => {
                if (String(rt.ruta || '').toLowerCase().includes(q)) return rt
                const cliMatch = (rt.clientes_detalle || []).filter(cli =>
                  String(cli.cliente || '').toLowerCase().includes(q) ||
                  String(cli.cliente_id || '').includes(q)
                )
                if (cliMatch.length > 0) return { ...rt, clientes_detalle: cliMatch }
                return null
              })
              .filter(Boolean)
            if (rutasMatch.length > 0) return { ...cl, rutas: rutasMatch }
            return null
          })
          .filter(Boolean)

        if (clustersMatch.length > 0) return { ...c, clusters: clustersMatch }
        return null
      })
      .filter(Boolean)
  }

  const col = columnaOrden.value
  const asc = ordenAsc.value ? 1 : -1

  return [...list].sort((a, b) => {
    const va = a[col]
    const vb = b[col]
    if (typeof va === 'string') return asc * va.localeCompare(vb)
    return asc * ((Number(va) || 0) - (Number(vb) || 0))
  })
})

async function consultarCovers() {
  cargando.value = true
  errorMsg.value = ''
  seleccion.value = null
  codigosExpandidos.clear()
  clustersExpandidos.clear()
  rutasExpandidas.clear()

  try {
    const payload = {
      fecha_inicio: store.fechaInicio,
      fecha_corte: store.fechaCorte,
      canales: store.canalesSeleccionados,
      rutas: store.rutasSeleccionadas,
    }

    const res = await axios.post(route('supervisor.avance.covers.data'), payload)
    fechas.value = res.data.fechas || []
    codigos.value = res.data.codigos || []
    resumenClusters.value = res.data.resumen_clusters || []
    totales.value = res.data.totales || {}
  } catch (e) {
    console.error('Error al consultar reporte de covers:', e)
    errorMsg.value = e?.response?.data?.message || e?.message || 'Error al consultar reporte de covers'
    fechas.value = []
    codigos.value = []
    resumenClusters.value = []
    totales.value = {}
  } finally {
    cargando.value = false
  }
}

onMounted(() => {
  store.init(props)
  consultarCovers()
})
</script>
