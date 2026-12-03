<template>
  <SupervisorLayout full-bleed title="NEXO > Mapa Infaltable (PPA)">
    <div class="flex-1 flex flex-col min-h-0 overflow-hidden p-2 sm:p-3 gap-2 sm:gap-2.5 font-sans">
      <!-- Barra Superior de Control -->
      <div class="relative z-[900] apple-glass-card rounded-[14px] p-2 sm:p-2.5 shrink-0">
        <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
          <!-- Selector de Ruta (filtro rápido para ubicar al cliente) -->
          <div class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px]">
            <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider shrink-0">Ruta:</span>
            <select
              v-model="filtroRuta"
              @change="buscarClientesCatalogo"
              class="bg-transparent text-[11px] font-bold text-[#1D1D1F] focus:outline-none cursor-pointer max-w-[120px]"
            >
              <option value="">Todas</option>
              <option v-for="r in rutasDisponibles" :key="r.ruta" :value="r.ruta">
                {{ r.ruta }} {{ r.canal ? `(${r.canal})` : '' }}
              </option>
            </select>
          </div>

          <!-- Buscador y Selector de Cliente -->
          <div class="relative flex-1 min-w-[230px] max-w-[420px]" ref="clienteDropdownRef">
            <div class="relative">
              <input
                v-model="textoBusquedaCliente"
                type="text"
                @focus="abrirSelectorClientes"
                @input="onInputBusquedaCliente"
                placeholder="Buscar cliente por ID, nombre o ruta..."
                class="w-full apple-control-pill rounded-[10px] pl-7 pr-8 py-1.5 text-[11px] font-medium text-[#1D1D1F] focus:outline-none focus:ring-2 focus:ring-[#0071E3]/30"
              />
              <svg class="w-3.5 h-3.5 text-[#86868B] absolute left-2.5 top-2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
              <button
                v-if="textoBusquedaCliente"
                type="button"
                @click="limpiarBusquedaCliente"
                class="absolute right-2 top-1.5 text-[11px] font-bold text-[#86868B] hover:text-[#1D1D1F] px-1 cursor-pointer"
                title="Limpiar búsqueda"
              >
                ×
              </button>
            </div>

            <!-- Dropdown de Clientes -->
            <div
              v-if="dropdownClientesAbierto"
              class="absolute top-full left-0 right-0 mt-1.5 glass-dropdown rounded-[12px] z-[920] shadow-float overflow-hidden border border-black/[0.08]"
            >
              <div class="px-2.5 py-1.5 bg-[#F8F8FA] border-b border-black/[0.06] flex items-center justify-between text-[9.5px] text-[#6E6E73]">
                <span v-if="cargandoListaClientes">Buscando clientes...</span>
                <span v-else>{{ listaClientes.length }} mostrados de {{ totalClientesMatch }} coincidencias</span>
                <button type="button" @click="dropdownClientesAbierto = false" class="font-bold text-[#1D1D1F] hover:text-[#0071E3] cursor-pointer">Cerrar</button>
              </div>
              <div class="max-h-64 overflow-y-auto custom-scroll divide-y divide-black/[0.04] bg-white">
                <div v-if="!cargandoListaClientes && listaClientes.length === 0" class="py-4 px-3 text-center text-[11px] text-[#86868B]">
                  No se encontraron clientes con ese criterio.
                </div>
                <button
                  v-for="cli in listaClientes"
                  :key="cli.cliente_id"
                  type="button"
                  @click="seleccionarCliente(cli)"
                  class="w-full text-left px-2.5 py-2 hover:bg-blue-50/70 transition-colors flex items-center justify-between gap-2 cursor-pointer"
                  :class="clienteIdActivo === cli.cliente_id ? 'bg-blue-50/90' : ''"
                >
                  <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                      <span class="font-mono font-bold text-[10.5px] text-[#0071E3]">{{ cli.cliente_id }}</span>
                      <span class="text-[11px] font-semibold text-[#1D1D1F] truncate">{{ cli.cliente }}</span>
                    </div>
                    <div class="text-[9.5px] text-[#6E6E73] truncate">
                      {{ cli.ruta }} · {{ cli.canal }} · {{ cli.dia_visita }} · {{ cli.vendedor }}
                    </div>
                  </div>
                  <span
                    class="text-[8.5px] font-bold px-1.5 py-0.5 rounded shrink-0"
                    :class="cli.geo_valido ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200'"
                  >
                    {{ cli.geo_valido ? 'GPS OK' : 'Sin GPS' }}
                  </span>
                </button>
              </div>
            </div>
          </div>

          <!-- Radio en metros -->
          <div class="flex items-center gap-1 apple-control-pill rounded-[10px] p-0.5 text-[10.5px]">
            <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider px-1.5">Radio:</span>
            <button
              v-for="op in opcionesRadio"
              :key="op.metros"
              type="button"
              @click="cambiarRadio(op.metros)"
              class="px-2 py-0.5 rounded-[7px] font-mono font-bold transition-all cursor-pointer"
              :class="radioMetros === op.metros ? 'bg-[#1D1D1F] text-white shadow-2xs' : 'text-[#48484A] hover:bg-black/[0.05]'"
            >
              {{ op.label }}
            </button>
          </div>

          <!-- Fecha de Corte -->
          <div class="flex items-center gap-1.5 apple-control-pill rounded-[10px] px-2.5 py-1 text-[11px]">
            <span class="text-[9px] font-bold text-[#86868B] uppercase tracking-wider">Corte:</span>
            <input
              v-model="fechaCorte"
              type="date"
              @change="recargarSiHayCliente"
              class="bg-transparent font-mono font-bold text-[11px] text-[#1D1D1F] focus:outline-none cursor-pointer"
            />
          </div>

          <!-- Etiqueta Mes Base del Pareto -->
          <div
            v-if="datos?.mes_anterior?.etiqueta"
            class="hidden xl:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[10px] bg-orange-50 border border-orange-200/80 text-[10px] font-semibold text-orange-800"
            title="Histórico de compras del mes anterior cerrado usado para el Pareto de Infaltable (PPA)"
          >
            <span class="w-1.5 h-1.5 rounded-full bg-orange-500"></span>
            <span>Pareto Base: <strong>{{ datos.mes_anterior.etiqueta }}</strong></span>
          </div>

          <!-- Botón Consultar / Actualizar -->
          <button
            type="button"
            @click="analizarClienteActual"
            :disabled="!clienteIdActivo || cargandoAnalisis"
            class="ml-auto flex items-center gap-1.5 px-3 py-1.5 rounded-[10px] text-[11px] font-semibold text-white bg-[#0071E3] hover:bg-[#0077ED] active:scale-[0.98] transition-all shadow-[0_2px_8px_rgba(0,113,227,0.3)] cursor-pointer disabled:opacity-50"
          >
            <svg v-if="cargandoAnalisis" class="w-3.5 h-3.5 animate-spin text-white" fill="none" viewBox="0 0 24 24">
              <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
              <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
            <span>{{ cargandoAnalisis ? 'Analizando...' : 'Analizar' }}</span>
          </button>
        </div>
      </div>

      <!-- Cuerpo Principal: Mapa (Izquierda) + Justificativo Pareto (Derecha) -->
      <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 gap-2.5 overflow-hidden">
        <!-- COLUMNA IZQUIERDA: MAPA GEOGRÁFICO (7/12) -->
        <div class="lg:col-span-7 flex flex-col min-h-[340px] lg:min-h-0 apple-glass-card rounded-[14px] overflow-hidden relative">
          <!-- Controles flotantes del mapa (Arriba-Derecha) -->
          <div class="absolute top-2.5 right-2.5 z-[500] flex items-center gap-1.5 flex-wrap justify-end">
            <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[9px] bg-white/95 backdrop-blur border border-black/[0.08] shadow-xs text-[10px] font-semibold text-[#1D1D1F] cursor-pointer">
              <input v-model="soloVecinosCompradores" type="checkbox" class="rounded border-[#D2D2D7] text-[#0071E3] focus:ring-0 cursor-pointer" />
              <span>Solo compradores ({{ datos?.resumen?.vecinos_con_compra ?? 0 }})</span>
            </label>
            <div class="inline-flex rounded-[9px] bg-white/95 backdrop-blur border border-black/[0.08] shadow-xs p-0.5 text-[10px] font-bold">
              <button
                v-for="capa in capasDisponibles"
                :key="capa.id"
                type="button"
                @click="cambiarCapaMapa(capa.id)"
                class="px-2 py-0.5 rounded-[7px] transition-colors cursor-pointer"
                :class="capaActual === capa.id ? 'bg-[#1D1D1F] text-white' : 'text-[#48484A] hover:bg-black/[0.05]'"
              >
                {{ capa.label }}
              </button>
            </div>
          </div>

          <!-- Banner de Producto Resaltado (Cross-Highlight) -->
          <div
            v-if="productoResaltadoObj"
            class="absolute top-2.5 left-12 z-[500] max-w-[calc(100%-14rem)] px-3 py-1.5 rounded-[10px] bg-[#1D1D1F]/95 text-white shadow-md flex items-center gap-2 text-[10.5px]"
          >
            <span class="w-2 h-2 rounded-full bg-orange-400 shrink-0"></span>
            <div class="min-w-0 truncate">
              <span class="font-bold text-orange-300">#{{ productoResaltadoObj.rank }}</span>
              <span class="mx-1 font-semibold">{{ productoResaltadoObj.producto }}</span>
              <span class="text-white/70 font-mono">({{ productoResaltadoObj.clientes_count }} vecinos · {{ formatPct(productoResaltadoObj.pct_penetracion) }})</span>
            </div>
            <button
              type="button"
              @click="productoResaltadoKey = null"
              class="px-1.5 py-0.5 rounded bg-white/15 hover:bg-white/25 text-[9.5px] font-bold shrink-0 cursor-pointer"
            >
              Quitar
            </button>
          </div>

          <!-- Banner de Respaldo si el cliente no tiene GPS o vecinos -->
          <div
            v-if="datos && datos.origen !== 'PARETO_RADIO'"
            class="absolute bottom-3 left-3 right-3 z-[500] px-3 py-2 rounded-[10px] bg-amber-50/95 border border-amber-300 text-amber-900 text-[10.5px] font-medium shadow-sm"
          >
            <strong class="font-bold">Respaldo automático aplicado:</strong>
            <span v-if="datos.origen === 'PARETO_RUTA_SIN_GPS'">
              Este cliente no tiene coordenadas GPS válidas en pan_ruteo. Su Infaltable (PPA) se calcula con el Pareto de <strong>{{ datos.mes_anterior?.etiqueta }}</strong> de toda la ruta <strong>{{ datos.cliente?.ruta }}</strong>.
            </span>
            <span v-else>
              No se encontraron vecinos con compras en <strong>{{ datos.mes_anterior?.etiqueta }}</strong> dentro del radio de {{ radioEtiqueta }}. Se aplicó el Pareto de respaldo de toda la ruta <strong>{{ datos.cliente?.ruta }}</strong>.
            </span>
          </div>

          <!-- Leyenda de Canales dentro del Radio (Abajo-Izquierda) -->
          <div
            v-if="datos && datos.origen === 'PARETO_RADIO' && (datos.canales_resumen?.length || 0) > 0"
            class="absolute bottom-2.5 left-2.5 z-[500] max-w-[270px] rounded-[11px] bg-white/95 backdrop-blur border border-black/[0.08] shadow-sm p-2 text-[10px]"
          >
            <div class="flex items-center justify-between gap-2 pb-1 mb-1 border-b border-black/[0.06]">
              <span class="font-bold text-[#1D1D1F] uppercase text-[9px] tracking-wider">Vecinos por Canal ({{ radioEtiqueta }})</span>
              <span class="font-mono font-bold text-[#0071E3]">{{ datos.resumen.vecinos_con_compra }}/{{ datos.resumen.vecinos_total }}</span>
            </div>
            <div class="space-y-1 max-h-28 overflow-y-auto custom-scroll">
              <div
                v-for="ch in datos.canales_resumen"
                :key="ch.canal"
                class="flex items-center justify-between gap-2"
              >
                <div class="flex items-center gap-1.5 min-w-0">
                  <span class="w-2.5 h-2.5 rounded-full shrink-0 border border-white shadow-2xs" :style="{ backgroundColor: colorCanal(ch.canal) }"></span>
                  <span class="font-bold text-[#1D1D1F] truncate">{{ ch.canal }}</span>
                </div>
                <div class="font-mono text-[9.5px] text-[#48484A] whitespace-nowrap">
                  <strong>{{ ch.con_compra }}</strong>/{{ ch.total }} · Bs {{ formatNum(ch.monto_bs, 0) }}
                </div>
              </div>
            </div>
          </div>

          <!-- Estado Vacío Inicial sobre el mapa -->
          <div
            v-if="!clienteIdActivo && !cargandoAnalisis"
            class="absolute inset-0 z-[450] bg-white/70 backdrop-blur-[2px] flex items-center justify-center p-6 pointer-events-none"
          >
            <div class="max-w-sm text-center bg-white rounded-[16px] border border-black/[0.08] shadow-md p-5 space-y-2 pointer-events-auto">
              <div class="w-10 h-10 rounded-full bg-[#0071E3]/10 text-[#0071E3] mx-auto flex items-center justify-center">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                </svg>
              </div>
              <div class="text-[13px] font-extrabold text-[#1D1D1F]">Selecciona un cliente para auditar su Infaltable (PPA)</div>
              <p class="text-[11px] text-[#6E6E73] leading-relaxed">
                Verás el radio de 1 km alrededor del cliente, todos los clientes vecinos de todos los canales y el ranking Pareto del mes anterior que justifica cada producto Infaltable (PPA).
              </p>
            </div>
          </div>

          <!-- Contenedor Leaflet -->
          <div ref="mapContainer" class="w-full h-full min-h-[340px]"></div>
        </div>

        <!-- COLUMNA DERECHA: PANEL JUSTIFICATIVO PARETO & VECINOS (5/12) -->
        <div class="lg:col-span-5 flex flex-col min-h-0 apple-glass-card rounded-[14px] overflow-hidden">
          <!-- Cabecera de Cliente Seleccionado + KPIs -->
          <div v-if="datos" class="p-2.5 border-b border-black/[0.07] bg-white/80 space-y-2 shrink-0">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span class="font-mono text-[10px] font-extrabold px-1.5 py-0.5 rounded bg-[#0071E3]/10 text-[#0071E3]">
                    ID {{ datos.cliente?.cliente_id }}
                  </span>
                  <span class="text-[12px] font-extrabold text-[#1D1D1F] truncate">
                    {{ datos.cliente?.cliente || 'Cliente' }}
                  </span>
                </div>
                <div class="text-[10px] text-[#6E6E73] mt-0.5 truncate">
                  {{ datos.cliente?.ruta }} · {{ datos.cliente?.canal }} · {{ datos.cliente?.dia_visita }} · {{ datos.cliente?.vendedor }}
                </div>
              </div>
              <span
                class="text-[9px] font-bold px-2 py-0.5 rounded-full shrink-0 border"
                :class="datos.origen === 'PARETO_RADIO'
                  ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                  : 'bg-amber-50 text-amber-700 border-amber-200'"
              >
                {{ datos.origen === 'PARETO_RADIO' ? `Radio ${radioEtiqueta}` : 'Respaldo Ruta' }}
              </span>
            </div>

            <!-- 4 Tarjetas Resumen -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 font-mono tabular-nums">
              <div class="rounded-[9px] bg-[#F8F8FA] border border-black/[0.05] px-2 py-1.5">
                <div class="text-[8.5px] font-sans text-[#86868B] uppercase">Vecinos ({{ radioEtiqueta }})</div>
                <div class="text-[12px] font-extrabold text-[#1D1D1F]">
                  {{ datos.resumen.vecinos_con_compra }}<span class="text-[9.5px] font-normal text-[#86868B]">/{{ datos.resumen.vecinos_total }}</span>
                </div>
                <div class="text-[8px] font-sans text-[#6E6E73]">Con compra {{ datos.mes_anterior?.etiqueta }}</div>
              </div>
              <div class="rounded-[9px] bg-[#F8F8FA] border border-black/[0.05] px-2 py-1.5">
                <div class="text-[8.5px] font-sans text-[#86868B] uppercase">Cuota Mes</div>
                <div class="text-[12px] font-extrabold text-[#1D1D1F]">Bs {{ formatNum(datos.resumen.cuota_objetivo, 0) }}</div>
                <div class="text-[8px] font-sans text-[#6E6E73]">Brecha: Bs {{ formatNum(datos.resumen.brecha_antes_infaltables, 0) }}</div>
              </div>
              <div class="rounded-[9px] bg-emerald-50/70 border border-emerald-200/70 px-2 py-1.5">
                <div class="text-[8.5px] font-sans text-emerald-700 uppercase">Hábito Propio</div>
                <div class="text-[12px] font-extrabold text-emerald-800">Bs {{ formatNum(datos.resumen.habito_bs, 0) }}</div>
                <div class="text-[8px] font-sans text-emerald-700/80">{{ datos.resumen.habito_skus }} SKUs</div>
              </div>
              <div class="rounded-[9px] bg-orange-50/80 border border-orange-200/80 px-2 py-1.5">
                <div class="text-[8.5px] font-sans text-orange-700 uppercase">Infaltable (PPA)</div>
                <div class="text-[12px] font-extrabold text-orange-700">{{ datos.resumen.infaltables_skus }} SKUs</div>
                <div class="text-[8px] font-sans text-orange-700/80">Bs {{ formatNum(datos.resumen.infaltables_bs, 0) }} (4 u c/u)</div>
              </div>
            </div>

            <!-- Selector de Vista Derecha (Pareto Productos vs Vecinos en Radio) -->
            <div class="flex items-center justify-between gap-2 pt-0.5">
              <div class="inline-flex rounded-[8px] bg-black/[0.04] p-0.5 text-[10px] font-bold">
                <button
                  type="button"
                  @click="tabDerecha = 'pareto'"
                  class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer"
                  :class="tabDerecha === 'pareto' ? 'bg-white text-[#1D1D1F] shadow-2xs' : 'text-[#6E6E73]'"
                >
                  Pareto Justificativo ({{ datos.pareto.length }})
                </button>
                <button
                  type="button"
                  @click="tabDerecha = 'vecinos'"
                  class="px-2.5 py-1 rounded-[6px] transition-all cursor-pointer"
                  :class="tabDerecha === 'vecinos' ? 'bg-white text-[#1D1D1F] shadow-2xs' : 'text-[#6E6E73]'"
                >
                  Vecinos en Radio ({{ datos.vecinos.length }})
                </button>
              </div>
            </div>
          </div>

          <!-- Estado sin datos o cargando -->
          <div v-if="cargandoAnalisis" class="flex-1 flex items-center justify-center p-6 text-[11.5px] text-[#6E6E73]">
            Calculando Pareto geográfico del radio...
          </div>
          <div v-else-if="errorAnalisis" class="p-4 m-3 rounded-[10px] bg-rose-50 border border-rose-200 text-rose-700 text-[11px]">
            {{ errorAnalisis }}
          </div>
          <div v-else-if="!datos" class="flex-1 flex items-center justify-center p-6 text-center text-[11px] text-[#86868B]">
            El ranking justificativo de Infaltable (PPA) y el listado de clientes vecinos aparecerán aquí al seleccionar un cliente.
          </div>

          <!-- TAB 1: TABLA PARETO JUSTIFICATIVO -->
          <template v-else-if="tabDerecha === 'pareto'">
            <div class="px-2.5 py-2 border-b border-black/[0.06] bg-[#F8F8FA] flex flex-wrap items-center gap-1.5 shrink-0">
              <div class="inline-flex rounded-[7px] bg-black/[0.05] p-0.5 text-[9.5px] font-bold">
                <button
                  v-for="f in filtrosEstadoPareto"
                  :key="f.id"
                  type="button"
                  @click="filtroEstadoPareto = f.id"
                  class="px-2 py-0.5 rounded-[5px] transition-colors cursor-pointer"
                  :class="filtroEstadoPareto === f.id ? 'bg-white text-[#1D1D1F] shadow-2xs' : 'text-[#6E6E73]'"
                >
                  {{ f.label }} ({{ f.count }})
                </button>
              </div>
              <input
                v-model="busquedaPareto"
                type="text"
                placeholder="Filtrar SKU..."
                class="flex-1 min-w-[110px] apple-control-pill rounded-[7px] px-2.5 py-1 text-[10px] text-[#1D1D1F] focus:outline-none"
              />
            </div>

            <div class="px-2.5 py-1 bg-blue-50/50 border-b border-blue-100 text-[9.5px] text-[#48484A] shrink-0">
              Haz clic en un producto para resaltar en el mapa a los vecinos que lo compraron en <strong>{{ datos.mes_anterior?.etiqueta }}</strong>.
            </div>

            <div class="flex-1 min-h-0 overflow-y-auto custom-scroll">
              <table class="w-full text-left border-collapse text-[10px]">
                <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[9px] font-bold sticky top-0 z-10 border-b border-black/[0.06]">
                  <tr>
                    <th class="py-1.5 px-2 w-8 text-center">#</th>
                    <th class="py-1.5 px-2">Producto / Canales</th>
                    <th class="py-1.5 px-2 text-right whitespace-nowrap">Vecinos</th>
                    <th class="py-1.5 px-2 text-right whitespace-nowrap">Vol. Mes Ant.</th>
                    <th class="py-1.5 px-2 text-right whitespace-nowrap">Estado</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04] bg-white">
                  <tr v-if="paretoFiltrado.length === 0">
                    <td colspan="5" class="py-8 text-center text-[#86868B]">
                      No hay productos en este filtro.
                    </td>
                  </tr>
                  <tr
                    v-for="item in paretoFiltrado"
                    :key="item.pKey"
                    @click="toggleResaltarProducto(item.pKey)"
                    class="transition-colors cursor-pointer"
                    :class="[
                      productoResaltadoKey === item.pKey ? 'bg-orange-50/90 ring-1 ring-inset ring-orange-300' : 'hover:bg-black/[0.025]',
                      item.estado_en_pedido === 'INFALTABLE' ? 'border-l-[3px] border-l-orange-500' : (item.estado_en_pedido === 'HABITO' ? 'border-l-[3px] border-l-emerald-500' : 'border-l-[3px] border-l-transparent')
                    ]"
                  >
                    <td class="py-2 px-2 text-center font-mono font-bold text-[#86868B] align-top">
                      {{ item.rank }}
                    </td>
                    <td class="py-2 px-2 align-top">
                      <div class="font-semibold text-[#1D1D1F] leading-snug break-words">{{ item.producto }}</div>
                      <div class="flex items-center gap-1 flex-wrap mt-0.5">
                        <span v-if="item.codigo" class="font-mono text-[8.5px] text-[#86868B]">{{ item.codigo }}</span>
                        <span
                          v-for="c in (item.canales || []).slice(0, 4)"
                          :key="c.canal"
                          class="inline-flex items-center gap-0.5 px-1 py-0.2 rounded text-[8px] font-bold text-white"
                          :style="{ backgroundColor: colorCanal(c.canal) }"
                        >
                          {{ c.canal }}:{{ c.clientes }}
                        </span>
                      </div>
                    </td>
                    <td class="py-2 px-2 text-right font-mono tabular-nums align-top whitespace-nowrap">
                      <div class="font-extrabold text-[#1D1D1F]">{{ item.clientes_count }} cli</div>
                      <div class="text-[8.5px] font-semibold text-[#0071E3]">{{ formatPct(item.pct_penetracion) }}</div>
                    </td>
                    <td class="py-2 px-2 text-right font-mono tabular-nums align-top whitespace-nowrap">
                      <div class="font-bold text-[#1D1D1F]">{{ item.total_cantidad }} u</div>
                      <div class="text-[8.5px] text-[#6E6E73]">Bs {{ formatNum(item.total_monto, 0) }}</div>
                    </td>
                    <td class="py-2 px-2 text-right align-top whitespace-nowrap">
                      <template v-if="item.estado_en_pedido === 'INFALTABLE'">
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[8.5px] font-bold bg-orange-100 text-orange-800 border border-orange-300">
                          Infaltable (PPA)
                        </span>
                        <div class="font-mono text-[8.5px] font-bold text-orange-700 mt-0.5">
                          {{ item.cant_sugerida }} u · Bs {{ formatNum(item.monto_sugerido, 0) }}
                        </div>
                      </template>
                      <template v-else-if="item.estado_en_pedido === 'HABITO'">
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[8.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                          Hábito
                        </span>
                        <div class="font-mono text-[8.5px] text-emerald-700 mt-0.5">
                          {{ item.cant_sugerida }} u
                        </div>
                      </template>
                      <template v-else>
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded-full text-[8.5px] font-semibold bg-black/[0.04] text-[#6E6E73]">
                          Cuota OK
                        </span>
                        <div class="font-mono text-[8px] text-[#86868B] mt-0.5">
                          P.U. Bs {{ formatNum(item.precio, 2) }}
                        </div>
                      </template>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>

          <!-- TAB 2: TABLA DE VECINOS EN EL RADIO -->
          <template v-else>
            <div class="px-2.5 py-2 border-b border-black/[0.06] bg-[#F8F8FA] flex items-center gap-1.5 shrink-0">
              <input
                v-model="busquedaVecino"
                type="text"
                placeholder="Buscar vecino por ID, nombre, canal o ruta..."
                class="w-full apple-control-pill rounded-[7px] px-2.5 py-1 text-[10px] text-[#1D1D1F] focus:outline-none"
              />
            </div>

            <div class="flex-1 min-h-0 overflow-y-auto custom-scroll">
              <table class="w-full text-left border-collapse text-[10px]">
                <thead class="bg-[#F8F8FA] text-[#6E6E73] uppercase text-[9px] font-bold sticky top-0 z-10 border-b border-black/[0.06]">
                  <tr>
                    <th class="py-1.5 px-2">Vecino</th>
                    <th class="py-1.5 px-2 whitespace-nowrap">Canal / Ruta</th>
                    <th class="py-1.5 px-2 text-right whitespace-nowrap">Dist.</th>
                    <th class="py-1.5 px-2 text-right whitespace-nowrap">Mes Ant.</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04] bg-white">
                  <tr v-if="vecinosFiltrados.length === 0">
                    <td colspan="4" class="py-8 text-center text-[#86868B]">
                      No hay clientes vecinos para mostrar.
                    </td>
                  </tr>
                  <tr
                    v-for="v in vecinosFiltrados"
                    :key="v.cliente_id"
                    @click="enfocarVecinoEnMapa(v)"
                    class="hover:bg-blue-50/40 transition-colors cursor-pointer"
                  >
                    <td class="py-1.5 px-2">
                      <div class="font-semibold text-[#1D1D1F] leading-snug">{{ v.cliente }}</div>
                      <div class="font-mono text-[8.5px] text-[#86868B]">ID {{ v.cliente_id }} · {{ v.dia_visita }}</div>
                    </td>
                    <td class="py-1.5 px-2 whitespace-nowrap">
                      <span
                        class="inline-block px-1.5 py-0.5 rounded text-[8.5px] font-bold text-white"
                        :style="{ backgroundColor: colorCanal(v.canal) }"
                      >
                        {{ v.canal }}
                      </span>
                      <div class="text-[8.5px] font-mono text-[#6E6E73] mt-0.5">{{ v.ruta }}</div>
                    </td>
                    <td class="py-1.5 px-2 text-right font-mono font-bold text-[#48484A] whitespace-nowrap">
                      {{ Math.round(v.distancia_m) }} m
                    </td>
                    <td class="py-1.5 px-2 text-right font-mono tabular-nums whitespace-nowrap">
                      <template v-if="v.compro_mes_anterior">
                        <div class="font-bold text-[#0071E3]">Bs {{ formatNum(v.monto_mes_anterior, 0) }}</div>
                        <div class="text-[8.5px] text-[#6E6E73]">{{ v.skus_mes_anterior }} SKUs · {{ v.cantidad_mes_anterior }} u</div>
                      </template>
                      <span v-else class="text-[#AEAEB2]">Sin compra</span>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </template>
        </div>
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import axios from 'axios'
import L from 'leaflet'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import { mapsConfig } from '@/Config/maps'

const props = defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  fecha_corte_default: { type: String, default: '' },
  cliente_id_inicial: { type: Number, default: null },
  ruta_inicial: { type: String, default: null },
  radio_inicial: { type: Number, default: 1000 },
})

const opcionesRadio = [
  { metros: 500, label: '500 m' },
  { metros: 1000, label: '1 km' },
  { metros: 1500, label: '1.5 km' },
  { metros: 2000, label: '2 km' },
]

const capasDisponibles = [
  { id: 'osm', label: 'Calle' },
  { id: 'cartoLight', label: 'Claro' },
  { id: 'satellite', label: 'Satélite' },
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

const filtroRuta = ref(props.ruta_inicial || '')
const textoBusquedaCliente = ref('')
const dropdownClientesAbierto = ref(false)
const clienteDropdownRef = ref(null)
const listaClientes = ref([])
const totalClientesMatch = ref(0)
const cargandoListaClientes = ref(false)

const clienteIdActivo = ref(props.cliente_id_inicial || null)
const rutaClienteActivo = ref(props.ruta_inicial || '')
const fechaCorte = ref(props.fecha_corte_default || new Date().toISOString().slice(0, 10))
const radioMetros = ref(props.radio_inicial || 1000)

const datos = ref(null)
const cargandoAnalisis = ref(false)
const errorAnalisis = ref('')

const soloVecinosCompradores = ref(true)
const capaActual = ref('cartoLight')
const tabDerecha = ref('pareto')
const filtroEstadoPareto = ref('todos')
const busquedaPareto = ref('')
const busquedaVecino = ref('')
const productoResaltadoKey = ref(null)

const mapContainer = ref(null)
let map = null
let currentTileLayer = null
let radioLayerGroup = null
let vecinosLayerGroup = null
let clienteTargetLayerGroup = null
let canvasRenderer = null
let debounceTimer = null

const rutasDisponibles = computed(() => {
  const seen = new Set()
  const arr = []
  ;(props.catalogo_rutas || []).forEach(item => {
    const r = String(item?.ruta || '').toUpperCase().trim()
    if (!r || seen.has(r)) return
    seen.add(r)
    arr.push({ ruta: r, canal: item?.canal || '' })
  })
  return arr.sort((a, b) => a.ruta.localeCompare(b.ruta, undefined, { numeric: true }))
})

const radioEtiqueta = computed(() => {
  return radioMetros.value >= 1000
    ? `${(radioMetros.value / 1000).toFixed(radioMetros.value % 1000 === 0 ? 0 : 1)} km`
    : `${radioMetros.value} m`
})

const productoResaltadoObj = computed(() => {
  if (!productoResaltadoKey.value || !datos.value?.pareto) return null
  return datos.value.pareto.find(p => p.pKey === productoResaltadoKey.value) || null
})

const filtrosEstadoPareto = computed(() => {
  const list = datos.value?.pareto || []
  return [
    { id: 'todos', label: 'Todos', count: list.length },
    { id: 'INFALTABLE', label: 'Infaltable (PPA)', count: list.filter(x => x.estado_en_pedido === 'INFALTABLE').length },
    { id: 'HABITO', label: 'Hábito', count: list.filter(x => x.estado_en_pedido === 'HABITO').length },
  ]
})

const paretoFiltrado = computed(() => {
  let list = datos.value?.pareto || []
  if (filtroEstadoPareto.value !== 'todos') {
    list = list.filter(x => x.estado_en_pedido === filtroEstadoPareto.value)
  }
  const q = busquedaPareto.value.trim().toLowerCase()
  if (q) {
    list = list.filter(x =>
      String(x.producto || '').toLowerCase().includes(q) ||
      String(x.codigo || '').toLowerCase().includes(q)
    )
  }
  return list
})

const vecinosFiltrados = computed(() => {
  let list = datos.value?.vecinos || []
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

async function buscarClientesCatalogo() {
  cargandoListaClientes.value = true
  try {
    const res = await axios.post('/supervisor/nexo/mapa-infaltables/clientes', {
      rutas: filtroRuta.value ? [filtroRuta.value] : [],
      busqueda: textoBusquedaCliente.value,
      cliente_id: clienteIdActivo.value,
    })
    listaClientes.value = res.data?.clientes || []
    totalClientesMatch.value = Number(res.data?.total_match || listaClientes.value.length)
  } catch (err) {
    console.error('[MapaInfaltables] Error listando clientes:', err)
  } finally {
    cargandoListaClientes.value = false
  }
}

function abrirSelectorClientes() {
  dropdownClientesAbierto.value = true
  if (listaClientes.value.length === 0) {
    buscarClientesCatalogo()
  }
}

function onInputBusquedaCliente() {
  dropdownClientesAbierto.value = true
  clearTimeout(debounceTimer)
  debounceTimer = setTimeout(() => {
    buscarClientesCatalogo()
  }, 220)
}

function limpiarBusquedaCliente() {
  textoBusquedaCliente.value = ''
  buscarClientesCatalogo()
}

function seleccionarCliente(cli) {
  clienteIdActivo.value = Number(cli.cliente_id)
  rutaClienteActivo.value = String(cli.ruta || '')
  textoBusquedaCliente.value = `${cli.cliente_id} · ${cli.cliente}`
  dropdownClientesAbierto.value = false
  productoResaltadoKey.value = null
  analizarClienteActual()
}

function cambiarRadio(metros) {
  radioMetros.value = metros
  if (clienteIdActivo.value) {
    analizarClienteActual()
  }
}

function recargarSiHayCliente() {
  if (clienteIdActivo.value) {
    analizarClienteActual()
  }
}

function toggleResaltarProducto(pKey) {
  productoResaltadoKey.value = productoResaltadoKey.value === pKey ? null : pKey
}

async function analizarClienteActual() {
  if (!clienteIdActivo.value) return
  cargandoAnalisis.value = true
  errorAnalisis.value = ''
  productoResaltadoKey.value = null

  try {
    const res = await axios.post('/supervisor/nexo/mapa-infaltables/data', {
      cliente_id: clienteIdActivo.value,
      fecha_corte: fechaCorte.value,
      radio_metros: radioMetros.value,
      ruta: rutaClienteActivo.value || undefined,
    })
    datos.value = res.data
    if (res.data?.cliente) {
      textoBusquedaCliente.value = `${res.data.cliente.cliente_id} · ${res.data.cliente.cliente}`
      rutaClienteActivo.value = res.data.cliente.ruta || rutaClienteActivo.value
    }
    renderMapa(true)
  } catch (err) {
    console.error('[MapaInfaltables] Error analizando cliente:', err)
    errorAnalisis.value = err?.response?.data?.message || 'No se pudo cargar el Pareto geográfico del cliente.'
  } finally {
    cargandoAnalisis.value = false
  }
}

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
  radioLayerGroup = L.layerGroup().addTo(map)
  vecinosLayerGroup = L.layerGroup().addTo(map)
  clienteTargetLayerGroup = L.layerGroup().addTo(map)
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

function renderMapa(ajustarVista = false) {
  if (!map || !radioLayerGroup || !vecinosLayerGroup || !clienteTargetLayerGroup) return
  radioLayerGroup.clearLayers()
  vecinosLayerGroup.clearLayers()
  clienteTargetLayerGroup.clearLayers()

  const cli = datos.value?.cliente
  if (!cli || !cli.geo_valido) return

  const lat0 = Number(cli.latitud)
  const lng0 = Number(cli.longitud)

  // 1. Círculo del radio
  const circulo = L.circle([lat0, lng0], {
    radius: Number(datos.value?.radio_metros || radioMetros.value),
    color: '#0071E3',
    weight: 2,
    dashArray: '6 4',
    fillColor: '#0071E3',
    fillOpacity: 0.08,
  }).addTo(radioLayerGroup)

  // 2. Vecinos dentro del radio
  const pKeyFiltro = productoResaltadoKey.value
  const vecinos = datos.value?.vecinos || []

  vecinos.forEach(v => {
    if (soloVecinosCompradores.value && !v.compro_mes_anterior) return
    const comproSku = pKeyFiltro ? (Array.isArray(v.productos_keys) && v.productos_keys.includes(pKeyFiltro)) : false

    const baseColor = v.compro_mes_anterior ? colorCanal(v.canal) : '#94A3B8'
    let fillColor = baseColor
    let radius = v.compro_mes_anterior ? 6 : 4
    let fillOpacity = v.compro_mes_anterior ? 0.88 : 0.45
    let strokeColor = '#FFFFFF'
    let weight = 1.5

    if (pKeyFiltro) {
      if (comproSku) {
        fillColor = '#EA580C'
        radius = 8.5
        fillOpacity = 0.96
        strokeColor = '#FFFFFF'
        weight = 2.2
      } else {
        fillOpacity = 0.14
        radius = 4
        weight = 0.6
      }
    }

    const marker = L.circleMarker([Number(v.latitud), Number(v.longitud)], {
      renderer: canvasRenderer,
      radius,
      fillColor,
      color: strokeColor,
      weight,
      opacity: pKeyFiltro && !comproSku ? 0.25 : 1,
      fillOpacity,
    })

    const html = `
      <div style="font-size:11px;line-height:1.35;min-width:170px;">
        <div style="font-weight:800;color:#1D1D1F;">${v.cliente_id} · ${v.cliente}</div>
        <div style="color:#6E6E73;font-size:10px;margin-top:2px;">
          <span style="display:inline-block;padding:1px 5px;border-radius:4px;background:${colorCanal(v.canal)};color:#fff;font-weight:700;margin-right:4px;">${v.canal}</span>
          <strong>${v.ruta}</strong> · ${v.dia_visita}
        </div>
        <div style="margin-top:4px;font-family:monospace;font-size:10px;color:#1D1D1F;">
          Distancia: <strong>${Math.round(v.distancia_m)} m</strong><br/>
          Mes ant.: <strong>${v.compro_mes_anterior ? `Bs ${formatNum(v.monto_mes_anterior, 2)} (${v.skus_mes_anterior} SKUs)` : 'Sin compra'}</strong>
        </div>
        ${comproSku ? '<div style="margin-top:4px;color:#C2410C;font-weight:800;font-size:10px;">Compró el SKU resaltado</div>' : ''}
      </div>
    `
    marker.bindTooltip(html, { direction: 'top', offset: [0, -6] })
    marker.bindPopup(html)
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
  targetMarker.addTo(clienteTargetLayerGroup)

  if (ajustarVista) {
    map.fitBounds(circulo.getBounds(), { padding: [32, 32], maxZoom: 16 })
  }
}

function enfocarVecinoEnMapa(v) {
  if (!map || !v?.latitud || !v?.longitud) return
  map.flyTo([Number(v.latitud), Number(v.longitud)], 17, { duration: 0.45 })
}

function onClickOutside(e) {
  if (clienteDropdownRef.value && !clienteDropdownRef.value.contains(e.target)) {
    dropdownClientesAbierto.value = false
  }
}

watch([soloVecinosCompradores, productoResaltadoKey], () => {
  renderMapa(false)
})

onMounted(() => {
  initMap()
  document.addEventListener('click', onClickOutside)
  buscarClientesCatalogo()
  if (clienteIdActivo.value) {
    analizarClienteActual()
  }
})

onBeforeUnmount(() => {
  document.removeEventListener('click', onClickOutside)
  clearTimeout(debounceTimer)
  if (map) {
    map.remove()
    map = null
  }
})
</script>
