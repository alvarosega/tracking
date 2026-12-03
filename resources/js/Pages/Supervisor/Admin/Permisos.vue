<template>
  <SupervisorLayout title="Gestión de Permisos de Supervisores">
    <div class="space-y-4 max-w-7xl mx-auto pb-20 font-sans">
      <!-- Navegación de Submódulos Admin (Permisos & Usuarios) -->
      <AdminSubTabs active-tab="permisos" />

      <!-- Encabezado Principal -->
      <div class="apple-glass-card rounded-[20px] p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-sm border border-black/[0.05] bg-white/85">
        <div class="flex items-start gap-3">
          <div class="w-10 h-10 rounded-[13px] bg-gradient-to-br from-[#0071E3] to-indigo-600 text-white flex items-center justify-center shadow-[0_4px_12px_rgba(0,113,227,0.3)] shrink-0">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
            </svg>
          </div>
          <div>
            <div class="flex items-center gap-2 flex-wrap">
              <h1 class="text-[18px] font-bold text-[#1D1D1F] tracking-tight leading-tight">
                Permisos de Supervisores
              </h1>
              <span class="text-[9.5px] font-mono font-bold px-2 py-0.5 rounded-full bg-purple-50 text-purple-700 border border-purple-200/80">
                SUPERADMIN
              </span>
            </div>
            <p class="text-[11.5px] text-[#6E6E73] mt-0.5">
              Administra de forma granular qué módulos y submódulos puede ver y operar cada supervisor.
            </p>
          </div>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <button
            type="button"
            @click="recargar"
            :disabled="guardando"
            class="px-3 py-1.5 text-[11px] font-semibold rounded-[10px] bg-white text-[#1D1D1F] border border-black/[0.1] hover:bg-black/[0.03] active:scale-[0.98] transition-all cursor-pointer flex items-center gap-1.5 shadow-2xs disabled:opacity-50"
          >
            <svg class="w-3.5 h-3.5 text-[#6E6E73]" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
            </svg>
            <span>Actualizar</span>
          </button>
        </div>
      </div>

      <!-- Toast Flotante de Éxito / Error -->
      <transition
        enter-active-class="transition ease-out duration-200"
        enter-from-class="opacity-0 translate-y-2"
        enter-to-class="opacity-100 translate-y-0"
        leave-active-class="transition ease-in duration-150"
        leave-from-class="opacity-100 translate-y-0"
        leave-to-class="opacity-0 translate-y-2"
      >
        <div
          v-if="mensajeExito || mensajeError"
          class="fixed top-4 right-4 z-[90] max-w-md px-4 py-3 rounded-[14px] shadow-xl border backdrop-blur-md flex items-center gap-2.5 text-[12px] font-semibold"
          :class="mensajeError
            ? 'bg-red-50/95 text-red-800 border-red-200'
            : 'bg-emerald-50/95 text-emerald-900 border-emerald-200'"
        >
          <span
            class="w-6 h-6 rounded-full flex items-center justify-center shrink-0 text-white text-xs font-bold"
            :class="mensajeError ? 'bg-red-500' : 'bg-emerald-500'"
          >
            {{ mensajeError ? '!' : '✓' }}
          </span>
          <span class="flex-1">{{ mensajeError || mensajeExito }}</span>
          <button
            type="button"
            @click="mensajeExito = null; mensajeError = null"
            class="opacity-60 hover:opacity-100 p-0.5 cursor-pointer"
          >
            ✕
          </button>
        </div>
      </transition>

      <!-- Layout Maestro: Sidebar Usuarios (4 cols) + Matriz de Módulos (8 cols) -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <!-- COLUMNA IZQUIERDA: Lista de Supervisores -->
        <aside
          class="lg:col-span-4 lg:sticky lg:top-4"
          :class="supervisorSeleccionado ? 'hidden lg:block' : 'block'"
        >
          <div class="apple-glass-card rounded-[20px] p-3.5 shadow-sm border border-black/[0.05] bg-white/85 space-y-3">
            <div class="flex items-center justify-between px-1">
              <div>
                <h2 class="text-[13px] font-bold text-[#1D1D1F]">Usuarios Operativos</h2>
                <p class="text-[10px] text-[#86868B]">Selecciona uno para configurar</p>
              </div>
              <span class="text-[10px] font-mono font-bold text-[#0071E3] bg-[#0071E3]/10 px-2 py-0.5 rounded-full">
                {{ supervisoresFiltrados.length }}
              </span>
            </div>

            <!-- Buscador de Usuarios -->
            <div class="relative">
              <input
                v-model="busquedaSupervisor"
                type="text"
                placeholder="Buscar usuario, rol o ruta..."
                class="w-full h-9 pl-9 pr-8 text-[11.5px] rounded-[11px] border border-black/[0.1] bg-[#F5F5F7]/70 focus:bg-white focus:outline-none focus:border-[#0071E3] focus:ring-2 focus:ring-[#0071E3]/15 transition-all"
              />
              <svg class="w-4 h-4 text-[#86868B] absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
              </svg>
              <button
                v-if="busquedaSupervisor"
                type="button"
                @click="busquedaSupervisor = ''"
                class="absolute right-2.5 top-2.5 text-[#86868B] hover:text-[#1D1D1F] text-xs cursor-pointer"
              >
                ✕
              </button>
            </div>

            <!-- Lista de Supervisores -->
            <div class="space-y-1.5 max-h-[calc(100vh-280px)] overflow-y-auto custom-scroll pr-0.5">
              <div
                v-if="supervisoresFiltrados.length === 0"
                class="py-10 text-center text-[#86868B] text-[11.5px]"
              >
                No se encontraron usuarios con ese criterio.
              </div>

              <button
                v-for="sup in supervisoresFiltrados"
                :key="sup.id"
                type="button"
                @click="seleccionarSupervisor(sup)"
                class="w-full text-left p-2.5 rounded-[14px] transition-all cursor-pointer border select-none flex items-center gap-3 group"
                :class="supervisorSeleccionado?.id === sup.id
                  ? 'bg-[#0071E3] text-white border-[#0071E3] shadow-[0_4px_14px_rgba(0,113,227,0.32)]'
                  : 'bg-white/90 hover:bg-white border-black/[0.05] hover:border-black/[0.12] text-[#1D1D1F] hover:shadow-2xs'"
              >
                <!-- Avatar con Iniciales -->
                <div
                  class="w-9 h-9 rounded-[11px] flex items-center justify-center font-bold text-[12px] shrink-0 transition-colors relative"
                  :class="supervisorSeleccionado?.id === sup.id
                    ? 'bg-white/20 text-white'
                    : (sup.permissions_map?.is_all_allowed
                      ? 'bg-purple-100 text-purple-700'
                      : 'bg-slate-100 text-slate-700 group-hover:bg-[#0071E3]/10 group-hover:text-[#0071E3]')"
                >
                  {{ obtenerIniciales(sup.username) }}
                  <span
                    class="w-2.5 h-2.5 rounded-full border-2 absolute -bottom-0.5 -right-0.5"
                    :class="[
                      supervisorSeleccionado?.id === sup.id ? 'border-[#0071E3]' : 'border-white',
                      sup.is_active ? 'bg-emerald-500' : 'bg-rose-500'
                    ]"
                    :title="sup.is_active ? 'Usuario Activo' : 'Usuario Inactivo'"
                  ></span>
                </div>

                <!-- Datos del Usuario -->
                <div class="flex-1 min-w-0">
                  <div class="flex items-center justify-between gap-1.5">
                    <span class="font-bold text-[12.5px] truncate">{{ sup.username }}</span>
                    <span
                      v-if="sup.permissions_map?.is_all_allowed"
                      class="text-[8.5px] font-mono font-bold px-1.5 py-0.5 rounded-md shrink-0"
                      :class="supervisorSeleccionado?.id === sup.id ? 'bg-white/20 text-white' : 'bg-purple-50 text-purple-700 border border-purple-200/80'"
                    >
                      GLOBAL
                    </span>
                    <span
                      v-else
                      class="text-[9.5px] font-mono font-bold px-1.5 py-0.5 rounded-md shrink-0"
                      :class="supervisorSeleccionado?.id === sup.id
                        ? 'bg-white/20 text-white'
                        : (contarModulosSupervisor(sup) > 0
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/70'
                          : 'bg-amber-50 text-amber-700 border border-amber-200/70')"
                    >
                      {{ contarModulosSupervisor(sup) }}/{{ catalog.length }} mód
                    </span>
                  </div>

                  <div class="flex items-center justify-between gap-2 mt-0.5 text-[10px]" :class="supervisorSeleccionado?.id === sup.id ? 'text-white/80' : 'text-[#86868B]'">
                    <span class="truncate">{{ sup.ruta ? `Ruta ${sup.ruta}` : (sup.role || 'supervisor') }}</span>
                    <span v-if="!sup.is_active" class="font-semibold text-rose-300">Inactivo</span>
                  </div>

                  <!-- Mini barra de cobertura -->
                  <div
                    v-if="!sup.permissions_map?.is_all_allowed"
                    class="w-full h-1 rounded-full mt-1.5 overflow-hidden"
                    :class="supervisorSeleccionado?.id === sup.id ? 'bg-white/25' : 'bg-black/[0.06]'"
                  >
                    <div
                      class="h-full rounded-full transition-all duration-300"
                      :class="supervisorSeleccionado?.id === sup.id ? 'bg-white' : 'bg-[#0071E3]'"
                      :style="{ width: `${Math.round((contarModulosSupervisor(sup) / Math.max(catalog.length, 1)) * 100)}%` }"
                    ></div>
                  </div>
                </div>
              </button>
            </div>
          </div>
        </aside>

        <!-- COLUMNA DERECHA: Matriz de Módulos -->
        <section
          class="lg:col-span-8 space-y-3"
          :class="!supervisorSeleccionado ? 'hidden lg:block' : 'block'"
        >
          <!-- Botón Móvil: Volver a la Lista -->
          <div v-if="supervisorSeleccionado" class="lg:hidden flex items-center justify-between p-3 rounded-[14px] bg-white border border-black/[0.08] shadow-2xs">
            <button
              type="button"
              @click="supervisorSeleccionado = null"
              class="text-[11.5px] font-bold text-[#0071E3] flex items-center gap-1.5 active:scale-95 cursor-pointer"
            >
              <span>←</span>
              <span>Usuarios</span>
            </button>
            <span class="text-[11px] font-bold text-[#1D1D1F] truncate">{{ supervisorSeleccionado.username }}</span>
          </div>

          <!-- Estado Vacío -->
          <div v-if="!supervisorSeleccionado" class="apple-glass-card rounded-[20px] p-14 text-center text-[#86868B] shadow-sm border border-black/[0.05] bg-white/80">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-[#0071E3]/10 text-[#0071E3] flex items-center justify-center mb-3">
              <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
              </svg>
            </div>
            <div class="text-[14px] font-bold text-[#1D1D1F]">Selecciona un supervisor</div>
            <div class="text-[11.5px] text-[#6E6E73] mt-1 max-w-xs mx-auto">
              Elige un usuario del panel izquierdo para revisar y editar sus accesos por módulo y submódulo.
            </div>
          </div>

          <!-- Panel de Edición del Supervisor Seleccionado -->
          <template v-else>
            <!-- Cabecera del Usuario + Barra de Acciones -->
            <div class="apple-glass-card rounded-[20px] p-4 shadow-sm border border-black/[0.05] bg-white/90 space-y-3.5">
              <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                  <div class="w-11 h-11 rounded-[14px] bg-gradient-to-br from-slate-800 to-slate-900 text-white flex items-center justify-center font-bold text-[14px] shadow-sm shrink-0">
                    {{ obtenerIniciales(supervisorSeleccionado.username) }}
                  </div>
                  <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                      <h2 class="text-[15px] font-bold text-[#1D1D1F] truncate">
                        {{ supervisorSeleccionado.username }}
                      </h2>
                      <span class="text-[9.5px] font-mono font-semibold px-2 py-0.5 rounded-full bg-black/[0.05] text-[#48484A] uppercase">
                        {{ supervisorSeleccionado.role || 'supervisor' }}
                      </span>
                      <span
                        v-if="hayCambiosSinGuardar"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                      >
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                        Sin guardar
                      </span>
                    </div>
                    <div class="flex items-center gap-2 text-[11px] text-[#6E6E73] mt-0.5 font-mono">
                      <span><strong class="text-[#1D1D1F]">{{ resumenSeleccionado.modulosActivos }}</strong>/{{ resumenSeleccionado.totalModulos }} módulos</span>
                      <span class="text-black/20">·</span>
                      <span><strong class="text-[#0071E3]">{{ resumenSeleccionado.submodulosActivos }}</strong>/{{ resumenSeleccionado.totalSubmodulos }} submódulos activos</span>
                    </div>
                  </div>
                </div>

                <!-- Acciones Principales -->
                <div class="flex items-center gap-1.5 flex-wrap">
                  <button
                    type="button"
                    @click="aplicarPreset('enable_all')"
                    :disabled="guardando"
                    class="px-2.5 py-1.5 text-[10.5px] font-semibold rounded-[9px] bg-emerald-50 text-emerald-700 border border-emerald-200/80 hover:bg-emerald-100 transition-all cursor-pointer disabled:opacity-40"
                    title="Habilitar todos los módulos y submódulos"
                  >
                    ✓ Todo
                  </button>
                  <button
                    type="button"
                    @click="aplicarPreset('disable_all')"
                    :disabled="guardando"
                    class="px-2.5 py-1.5 text-[10.5px] font-semibold rounded-[9px] bg-rose-50 text-rose-700 border border-rose-200/80 hover:bg-rose-100 transition-all cursor-pointer disabled:opacity-40"
                    title="Bloquear todos los módulos"
                  >
                    ✕ Ninguno
                  </button>
                  <button
                    type="button"
                    @click="abrirModalClonar"
                    :disabled="guardando"
                    class="px-2.5 py-1.5 text-[10.5px] font-semibold rounded-[9px] bg-purple-50 text-purple-700 border border-purple-200/80 hover:bg-purple-100 transition-all cursor-pointer disabled:opacity-40"
                    title="Copiar configuración desde otro supervisor"
                  >
                    Clonar
                  </button>
                  <button
                    type="button"
                    @click="guardarMatrizCompleta"
                    :disabled="guardando"
                    class="px-4 py-1.5 text-[11.5px] font-bold rounded-[10px] bg-[#0071E3] text-white hover:bg-[#0077ED] active:scale-[0.98] transition-all shadow-[0_2px_10px_rgba(0,113,227,0.32)] cursor-pointer flex items-center gap-1.5 disabled:opacity-50"
                    :class="hayCambiosSinGuardar ? 'ring-2 ring-[#0071E3]/35' : ''"
                  >
                    <span v-if="guardando" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                    <span>{{ guardando ? 'Guardando...' : 'Guardar Permisos' }}</span>
                  </button>
                </div>
              </div>

              <!-- Barra de Búsqueda y Filtros de Módulos -->
              <div class="pt-3 border-t border-black/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="relative flex-1 max-w-sm">
                  <input
                    v-model="busquedaModulo"
                    type="text"
                    placeholder="Buscar módulo o submódulo (ej. NEXO, Cronológico, Ingesta)..."
                    class="w-full h-8 pl-8 pr-7 text-[11px] rounded-[9px] border border-black/[0.1] bg-[#F5F5F7]/70 focus:bg-white focus:outline-none focus:border-[#0071E3] transition-all"
                  />
                  <svg class="w-3.5 h-3.5 text-[#86868B] absolute left-2.5 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                  </svg>
                  <button
                    v-if="busquedaModulo"
                    type="button"
                    @click="busquedaModulo = ''"
                    class="absolute right-2 top-2 text-[#86868B] hover:text-[#1D1D1F] text-[10px] cursor-pointer"
                  >
                    ✕
                  </button>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                  <!-- Filtro Estado -->
                  <div class="inline-flex p-0.5 rounded-[9px] bg-black/[0.05] text-[10px] font-semibold">
                    <button
                      v-for="opt in filtrosEstadoModulo"
                      :key="opt.id"
                      type="button"
                      @click="filtroEstadoModulo = opt.id"
                      class="px-2.5 py-1 rounded-[7px] transition-all cursor-pointer"
                      :class="filtroEstadoModulo === opt.id ? 'bg-white text-[#1D1D1F] shadow-2xs font-bold' : 'text-[#6E6E73] hover:text-[#1D1D1F]'"
                    >
                      {{ opt.label }}
                    </button>
                  </div>

                  <!-- Expandir / Contraer Todos -->
                  <button
                    type="button"
                    @click="toggleExpandirTodos"
                    class="px-2.5 py-1 text-[10px] font-semibold rounded-[8px] text-[#0071E3] hover:bg-[#0071E3]/10 transition-colors cursor-pointer"
                  >
                    {{ todosExpandidos ? 'Contraer todo' : 'Expandir todo' }}
                  </button>
                </div>
              </div>
            </div>

            <!-- Listado de Tarjetas de Módulos -->
            <div v-if="catalogoFiltrado.length === 0" class="apple-glass-card rounded-[18px] p-10 text-center text-[#86868B] text-[12px] bg-white/80">
              No hay módulos que coincidan con el filtro actual.
            </div>

            <div v-else class="space-y-2.5">
              <div
                v-for="modulo in catalogoFiltrado"
                :key="modulo.id"
                class="rounded-[18px] border transition-all overflow-hidden"
                :class="esModuloHabilitado(modulo.id)
                  ? 'bg-white/95 border-black/[0.08] shadow-[0_2px_10px_rgba(15,23,42,0.04)]'
                  : 'bg-[#F8F8FA]/80 border-black/[0.05]'"
              >
                <!-- Cabecera del Módulo (clicable para expandir/contraer) -->
                <div
                  @click="modulo.submodules?.length ? toggleExpandir(modulo.id) : null"
                  class="p-3.5 sm:px-4 flex items-center justify-between gap-3 transition-colors"
                  :class="modulo.submodules?.length ? 'cursor-pointer hover:bg-black/[0.015]' : ''"
                >
                  <div class="flex items-center gap-3 flex-1 min-w-0">
                    <!-- Ícono Temático SVG del Módulo -->
                    <div
                      class="w-9 h-9 rounded-[11px] flex items-center justify-center shrink-0 border transition-all"
                      :class="esModuloHabilitado(modulo.id)
                        ? getEstiloModulo(modulo.id).activo
                        : 'bg-black/[0.04] text-[#86868B] border-transparent'"
                    >
                      <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="1.9">
                        <path stroke-linecap="round" stroke-linejoin="round" :d="getEstiloModulo(modulo.id).path" />
                      </svg>
                    </div>

                    <!-- Nombre y Descripción -->
                    <div class="min-w-0 flex-1">
                      <div class="flex items-center gap-2 flex-wrap">
                        <span
                          class="text-[13px] font-bold tracking-tight"
                          :class="esModuloHabilitado(modulo.id) ? 'text-[#1D1D1F]' : 'text-[#6E6E73]'"
                        >
                          {{ modulo.name }}
                        </span>

                        <!-- Badge de progreso de submódulos -->
                        <span
                          v-if="modulo.submodules && modulo.submodules.length > 0"
                          class="text-[10px] font-mono font-bold px-2 py-0.5 rounded-full"
                          :class="esModuloHabilitado(modulo.id)
                            ? (contarSubmodulosActivos(modulo) === modulo.submodules.length
                              ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/80'
                              : 'bg-sky-50 text-sky-700 border border-sky-200/80')
                            : 'bg-black/[0.05] text-[#86868B]'"
                        >
                          {{ contarSubmodulosActivos(modulo) }} / {{ modulo.submodules.length }}
                        </span>
                        <span
                          v-else
                          class="text-[9.5px] font-semibold px-2 py-0.5 rounded-full"
                          :class="esModuloHabilitado(modulo.id) ? 'bg-emerald-50 text-emerald-700' : 'bg-black/[0.05] text-[#86868B]'"
                        >
                          {{ esModuloHabilitado(modulo.id) ? 'Habilitado' : 'Bloqueado' }}
                        </span>
                      </div>
                      <p class="text-[11px] text-[#86868B] truncate mt-0.5">{{ modulo.description }}</p>
                    </div>
                  </div>

                  <!-- Controles Derecha: Switch Maestro + Chevron -->
                  <div class="flex items-center gap-3 shrink-0" @click.stop>
                    <label
                      class="relative inline-flex items-center cursor-pointer"
                      :title="esModuloHabilitado(modulo.id) ? 'Desactivar módulo completo' : 'Activar módulo completo'"
                    >
                      <input
                        type="checkbox"
                        :checked="esModuloHabilitado(modulo.id)"
                        @change="toggleModuloPrincipal(modulo.id, $event.target.checked)"
                        class="sr-only peer"
                      />
                      <div class="w-10 h-5.5 bg-slate-200/90 rounded-full peer peer-checked:bg-[#0071E3] transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-4.5 after:w-4.5 after:shadow-sm after:transition-transform peer-checked:after:translate-x-[18px]"></div>
                    </label>

                    <button
                      v-if="modulo.submodules && modulo.submodules.length > 0"
                      type="button"
                      @click="toggleExpandir(modulo.id)"
                      class="w-7 h-7 rounded-[8px] flex items-center justify-center text-[#6E6E73] hover:text-[#1D1D1F] hover:bg-black/[0.05] transition-all cursor-pointer"
                      :title="modulosExpandidos[modulo.id] ? 'Ocultar submódulos' : 'Mostrar submódulos'"
                    >
                      <svg
                        class="w-4 h-4 transition-transform duration-200"
                        :class="modulosExpandidos[modulo.id] ? 'rotate-180' : ''"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                        stroke-width="2.2"
                      >
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                      </svg>
                    </button>
                  </div>
                </div>

                <!-- Cuerpo Desplegable de Submódulos -->
                <div
                  v-if="modulo.submodules && modulo.submodules.length > 0 && modulosExpandidos[modulo.id]"
                  class="px-4 pb-4 pt-3 border-t border-black/[0.05] bg-[#FBFBFD]/80 space-y-3"
                >
                  <div class="flex items-center justify-between">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-[#86868B]">
                      Submódulos de {{ modulo.name }}
                    </span>
                    <div class="flex items-center gap-2 text-[10.5px] font-semibold">
                      <button
                        type="button"
                        @click="setTodosSubmodulos(modulo, true)"
                        class="text-[#0071E3] hover:underline cursor-pointer"
                      >
                        Marcar todos
                      </button>
                      <span class="text-black/20">·</span>
                      <button
                        type="button"
                        @click="setTodosSubmodulos(modulo, false)"
                        class="text-[#6E6E73] hover:text-[#1D1D1F] hover:underline cursor-pointer"
                      >
                        Desmarcar todos
                      </button>
                    </div>
                  </div>

                  <!-- CASO A: Módulo con Grupos -->
                  <div v-if="moduloTieneGrupos(modulo)" class="space-y-3">
                    <div
                      v-for="grupo in obtenerGruposModulo(modulo)"
                      :key="grupo.nombre"
                      class="p-3 rounded-[14px] bg-white border border-black/[0.06] space-y-2.5"
                    >
                      <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                          <span class="w-2 h-2 rounded-full bg-[#0071E3]"></span>
                          <span class="text-[11.5px] font-bold text-[#1D1D1F]">{{ grupo.nombre }}</span>
                          <span class="text-[9.5px] font-mono font-bold text-[#6E6E73] bg-black/[0.04] px-1.5 py-0.2 rounded-full">
                            {{ contarSubmodulosGrupoActivos(modulo, grupo.submodules) }}/{{ grupo.submodules.length }}
                          </span>
                        </div>
                        <div class="flex items-center gap-2 text-[10px] font-semibold">
                          <button
                            type="button"
                            @click="setGrupoSubmodulos(modulo, grupo.submodules, true)"
                            class="text-[#0071E3] hover:underline cursor-pointer"
                          >
                            Activar grupo
                          </button>
                          <span class="text-black/15">·</span>
                          <button
                            type="button"
                            @click="setGrupoSubmodulos(modulo, grupo.submodules, false)"
                            class="text-[#86868B] hover:text-[#1D1D1F] hover:underline cursor-pointer"
                          >
                            Quitar
                          </button>
                        </div>
                      </div>

                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label
                          v-for="sub in grupo.submodules"
                          :key="getSubKey(modulo, sub)"
                          class="p-2.5 rounded-[11px] border flex items-center justify-between gap-2.5 transition-all cursor-pointer select-none"
                          :class="esSubmoduloHabilitado(modulo, sub) && esModuloHabilitado(modulo.id)
                            ? 'bg-[#0071E3]/[0.04] border-[#0071E3]/25 hover:border-[#0071E3]/45'
                            : 'bg-[#F5F5F7]/60 border-transparent hover:bg-[#F5F5F7] opacity-75'"
                          :title="`Clave: ${getSubKey(modulo, sub)}`"
                        >
                          <div class="min-w-0">
                            <span
                              class="text-[11.5px] font-semibold truncate block"
                              :class="esSubmoduloHabilitado(modulo, sub) && esModuloHabilitado(modulo.id) ? 'text-[#1D1D1F]' : 'text-[#6E6E73]'"
                            >
                              {{ sub.name }}
                            </span>
                          </div>

                          <div class="relative inline-flex items-center shrink-0">
                            <input
                              type="checkbox"
                              :checked="esSubmoduloHabilitado(modulo, sub) && esModuloHabilitado(modulo.id)"
                              @change="toggleSubmodulo(modulo, sub, $event.target.checked)"
                              class="sr-only peer"
                            />
                            <div class="w-8 h-4.5 bg-slate-300/80 rounded-full peer peer-checked:bg-[#0071E3] transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3.5 after:w-3.5 after:shadow-xs after:transition-transform peer-checked:after:translate-x-[14px]"></div>
                          </div>
                        </label>
                      </div>
                    </div>
                  </div>

                  <!-- CASO B: Módulo Estándar (sin grupos) -->
                  <div v-else class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <label
                      v-for="sub in modulo.submodules"
                      :key="getSubKey(modulo, sub)"
                      class="p-2.5 rounded-[11px] border flex items-center justify-between gap-2.5 transition-all cursor-pointer select-none"
                      :class="esSubmoduloHabilitado(modulo, sub) && esModuloHabilitado(modulo.id)
                        ? 'bg-white border-[#0071E3]/25 shadow-2xs hover:border-[#0071E3]/45'
                        : 'bg-[#F5F5F7]/70 border-transparent hover:bg-[#F5F5F7] opacity-75'"
                      :title="`Clave: ${getSubKey(modulo, sub)}`"
                    >
                      <div class="min-w-0">
                        <span
                          class="text-[11.5px] font-semibold truncate block"
                          :class="esSubmoduloHabilitado(modulo, sub) && esModuloHabilitado(modulo.id) ? 'text-[#1D1D1F]' : 'text-[#6E6E73]'"
                        >
                          {{ sub.name }}
                        </span>
                      </div>

                      <div class="relative inline-flex items-center shrink-0">
                        <input
                          type="checkbox"
                          :checked="esSubmoduloHabilitado(modulo, sub) && esModuloHabilitado(modulo.id)"
                          @change="toggleSubmodulo(modulo, sub, $event.target.checked)"
                          class="sr-only peer"
                        />
                        <div class="w-8 h-4.5 bg-slate-300/80 rounded-full peer peer-checked:bg-[#0071E3] transition-colors after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-3.5 after:w-3.5 after:shadow-xs after:transition-transform peer-checked:after:translate-x-[14px]"></div>
                      </div>
                    </label>
                  </div>
                </div>
              </div>
            </div>
          </template>
        </section>
      </div>

      <!-- Barra Flotante Inferior de Cambios Sin Guardar -->
      <transition
        enter-active-class="transition ease-out duration-200"
        enter-from-class="opacity-0 translate-y-4"
        enter-to-class="opacity-100 translate-y-0"
        leave-active-class="transition ease-in duration-150"
        leave-from-class="opacity-100 translate-y-0"
        leave-to-class="opacity-0 translate-y-4"
      >
        <div
          v-if="supervisorSeleccionado && hayCambiosSinGuardar"
          class="fixed bottom-4 left-1/2 -translate-x-1/2 z-[80] w-[calc(100%-2rem)] max-w-xl px-4 py-3 rounded-[16px] bg-[#1D1D1F]/95 text-white backdrop-blur-md shadow-2xl border border-white/10 flex items-center justify-between gap-3"
        >
          <div class="flex items-center gap-2.5 min-w-0">
            <span class="w-2.5 h-2.5 rounded-full bg-amber-400 animate-pulse shrink-0"></span>
            <span class="text-[12px] font-medium truncate">
              Cambios pendientes para <strong class="font-bold">{{ supervisorSeleccionado.username }}</strong>
            </span>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <button
              type="button"
              @click="descartarCambios"
              :disabled="guardando"
              class="px-3 py-1.5 text-[11px] font-semibold rounded-[9px] bg-white/10 hover:bg-white/20 text-white transition-colors cursor-pointer"
            >
              Descartar
            </button>
            <button
              type="button"
              @click="guardarMatrizCompleta"
              :disabled="guardando"
              class="px-4 py-1.5 text-[11.5px] font-bold rounded-[9px] bg-[#0071E3] hover:bg-[#0077ED] text-white transition-colors shadow-sm cursor-pointer flex items-center gap-1.5"
            >
              <span v-if="guardando" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
              <span>Guardar Cambios</span>
            </button>
          </div>
        </div>
      </transition>

      <!-- Modal de Clonación de Permisos -->
      <div
        v-if="mostrarModalClonar"
        class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-black/45 backdrop-blur-xs"
        @click.self="mostrarModalClonar = false"
      >
        <div class="w-full max-w-md rounded-[20px] p-5 bg-white shadow-2xl border border-black/[0.08] space-y-4">
          <div class="flex items-start justify-between gap-3">
            <div>
              <h3 class="text-[15px] font-bold text-[#1D1D1F]">Clonar Permisos</h3>
              <p class="text-[11px] text-[#6E6E73] mt-0.5">
                Se copiará la configuración exacta hacia <strong class="text-[#1D1D1F]">{{ supervisorSeleccionado?.username }}</strong>.
              </p>
            </div>
            <button
              type="button"
              @click="mostrarModalClonar = false"
              class="w-7 h-7 rounded-full text-[#86868B] hover:text-[#1D1D1F] hover:bg-black/[0.05] flex items-center justify-center cursor-pointer"
            >
              ✕
            </button>
          </div>

          <div>
            <label class="text-[11.5px] font-bold text-[#1D1D1F] block mb-1.5">
              Supervisor de Origen (Plantilla)
            </label>
            <select
              v-model="supervisorOrigenId"
              class="w-full h-10 px-3 text-[12px] rounded-[11px] border border-black/[0.12] bg-[#F5F5F7]/60 focus:bg-white focus:outline-none focus:border-[#0071E3]"
            >
              <option :value="null" disabled>Selecciona un supervisor...</option>
              <option
                v-for="sup in otrosSupervisores"
                :key="sup.id"
                :value="sup.id"
              >
                {{ sup.username }} ({{ sup.ruta ? `Ruta ${sup.ruta}` : (sup.role || 'supervisor') }}) — {{ contarModulosSupervisor(sup) }}/{{ catalog.length }} módulos
              </option>
            </select>
          </div>

          <div class="flex items-center justify-end gap-2 pt-2 border-t border-black/[0.06]">
            <button
              type="button"
              @click="mostrarModalClonar = false"
              class="px-3.5 py-2 text-[11.5px] font-semibold rounded-[10px] bg-black/[0.04] text-[#48484A] hover:bg-black/[0.08] cursor-pointer"
            >
              Cancelar
            </button>
            <button
              type="button"
              @click="ejecutarClonacion"
              :disabled="!supervisorOrigenId || guardando"
              class="px-4 py-2 text-[11.5px] font-bold rounded-[10px] bg-purple-600 text-white hover:bg-purple-700 transition-all shadow-sm cursor-pointer disabled:opacity-50"
            >
              Confirmar Clonación
            </button>
          </div>
        </div>
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, computed, reactive } from 'vue'
import { router } from '@inertiajs/vue3'
import axios from 'axios'
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue'
import AdminSubTabs from './Components/AdminSubTabs.vue'

const props = defineProps({
  supervisores: {
    type: Array,
    default: () => [],
  },
  catalog: {
    type: Array,
    default: () => [],
  },
  submoduloActivo: {
    type: String,
    default: 'permisos',
  },
})

const supervisoresList = ref([...props.supervisores])
const supervisorSeleccionado = ref(null)
const busquedaSupervisor = ref('')
const busquedaModulo = ref('')
const filtroEstadoModulo = ref('todos') // 'todos' | 'activos' | 'inactivos'
const modulosExpandidos = reactive({})
const hayCambiosSinGuardar = ref(false)
const guardando = ref(false)
const mensajeExito = ref(null)
const mensajeError = ref(null)

const filtrosEstadoModulo = [
  { id: 'todos', label: 'Todos' },
  { id: 'activos', label: 'Activos' },
  { id: 'inactivos', label: 'Bloqueados' },
]

// Estado local de permisos para el supervisor seleccionado
const localPermisos = reactive({
  modules: {},
  submodules: {},
  can_write: {},
  expires_at: {},
})

// Modal clonar
const mostrarModalClonar = ref(false)
const supervisorOrigenId = ref(null)

const ESTILOS_MODULO = {
  inicio: {
    path: 'M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75',
    activo: 'bg-sky-50 text-sky-600 border-sky-200/80',
  },
  auditoria: {
    path: 'M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z',
    activo: 'bg-amber-50 text-amber-600 border-amber-200/80',
  },
  avance: {
    path: 'M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941',
    activo: 'bg-indigo-50 text-indigo-600 border-indigo-200/80',
  },
  nexo: {
    path: 'M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z',
    activo: 'bg-[#0071E3]/10 text-[#0071E3] border-[#0071E3]/25',
  },
  preventas: {
    path: 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 013 19.875v-6.75zM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V8.625zM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 01-1.125-1.125V4.125z',
    activo: 'bg-emerald-50 text-emerald-600 border-emerald-200/80',
  },
  tracking: {
    path: 'M15 10.5a3 3 0 11-6 0 3 3 0 016 0z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z',
    activo: 'bg-teal-50 text-teal-600 border-teal-200/80',
  },
  'altas-ediciones': {
    path: 'M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.766z',
    activo: 'bg-violet-50 text-violet-600 border-violet-200/80',
  },
  jornadas: {
    path: 'M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z',
    activo: 'bg-orange-50 text-orange-600 border-orange-200/80',
  },
  ingesta: {
    path: 'M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375m16.5 0v3.75m-16.5-3.75v3.75m16.5 0v3.75C20.25 16.153 16.556 18 12 18s-8.25-1.847-8.25-4.125v-3.75m16.5 0c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125',
    activo: 'bg-slate-100 text-slate-700 border-slate-300/80',
  },
}

function getEstiloModulo(modId) {
  return ESTILOS_MODULO[modId] || {
    path: 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.324.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 011.37.49l1.296 2.247a1.125 1.125 0 01-.26 1.431l-1.003.827c-.293.24-.438.613-.431.992a6.759 6.759 0 010 .255c-.007.378.138.75.43.99l1.005.828c.424.35.534.954.26 1.43l-1.298 2.247a1.125 1.125 0 01-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.57 6.57 0 01-.22.128c-.331.183-.581.495-.644.869l-.213 1.28c-.09.543-.56.941-1.11.941h-2.594c-.55 0-1.02-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 01-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 01-1.369-.49l-1.297-2.247a1.125 1.125 0 01.26-1.431l1.004-.827c.292-.24.437-.613.43-.992a6.932 6.932 0 010-.255c.007-.378-.138-.75-.43-.99l-1.004-.828a1.125 1.125 0 01-.26-1.43l1.297-2.247a1.125 1.125 0 011.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.087.22-.128.332-.183.582-.495.644-.869l.214-1.281z',
    activo: 'bg-slate-100 text-slate-700 border-slate-200',
  }
}

function obtenerIniciales(nombre) {
  const limpio = String(nombre || '').trim()
  if (!limpio) return '?'
  const partes = limpio.split(/[\s._-]+/).filter(Boolean)
  if (partes.length >= 2) {
    return (partes[0][0] + partes[1][0]).toUpperCase()
  }
  return limpio.slice(0, 2).toUpperCase()
}

function contarModulosSupervisor(sup) {
  const map = sup?.permissions_map || {}
  if (map.is_all_allowed) return props.catalog.length
  let activos = 0
  props.catalog.forEach(mod => {
    const pKeys = mod.permission_modules || [mod.id]
    const modOn = pKeys.some(k => map.modules && map.modules[k] === true)
    const subOn = (mod.submodules || []).some(sub => map.submodules && map.submodules[getSubKey(mod, sub)] === true)
    if (modOn || subOn) activos++
  })
  return activos
}

const otrosSupervisores = computed(() => {
  if (!supervisorSeleccionado.value) return []
  return supervisoresList.value.filter(s => s.id !== supervisorSeleccionado.value.id)
})

const supervisoresFiltrados = computed(() => {
  const query = busquedaSupervisor.value.toLowerCase().trim()
  if (!query) return supervisoresList.value
  return supervisoresList.value.filter(s =>
    s.username.toLowerCase().includes(query)
    || (s.ruta && s.ruta.toLowerCase().includes(query))
    || (s.role && s.role.toLowerCase().includes(query))
  )
})

const resumenSeleccionado = computed(() => {
  let modulosActivos = 0
  let totalSubmodulos = 0
  let submodulosActivos = 0

  props.catalog.forEach(mod => {
    const habilitado = esModuloHabilitado(mod.id)
    if (habilitado) modulosActivos++
    if (mod.submodules && mod.submodules.length > 0) {
      totalSubmodulos += mod.submodules.length
      if (habilitado) {
        submodulosActivos += contarSubmodulosActivos(mod)
      }
    }
  })

  return {
    modulosActivos,
    totalModulos: props.catalog.length,
    submodulosActivos,
    totalSubmodulos,
  }
})

const catalogoFiltrado = computed(() => {
  const q = busquedaModulo.value.toLowerCase().trim()
  return props.catalog.filter(mod => {
    const activo = esModuloHabilitado(mod.id)
    if (filtroEstadoModulo.value === 'activos' && !activo) return false
    if (filtroEstadoModulo.value === 'inactivos' && activo) return false
    if (!q) return true
    if (mod.name.toLowerCase().includes(q) || (mod.description || '').toLowerCase().includes(q) || mod.id.toLowerCase().includes(q)) {
      return true
    }
    return (mod.submodules || []).some(s =>
      s.name.toLowerCase().includes(q)
      || s.id.toLowerCase().includes(q)
      || (s.group || '').toLowerCase().includes(q)
    )
  })
})

const todosExpandidos = computed(() => {
  const conSubs = props.catalog.filter(m => m.submodules && m.submodules.length > 0)
  return conSubs.length > 0 && conSubs.every(m => modulosExpandidos[m.id])
})

function toggleExpandirTodos() {
  const nuevoEstado = !todosExpandidos.value
  props.catalog.forEach(m => {
    if (m.submodules && m.submodules.length > 0) {
      modulosExpandidos[m.id] = nuevoEstado
    }
  })
}

function mostrarNotificacion(tipo, texto) {
  if (tipo === 'error') {
    mensajeError.value = texto
    mensajeExito.value = null
  } else {
    mensajeExito.value = texto
    mensajeError.value = null
  }
  setTimeout(() => {
    if (tipo === 'error' && mensajeError.value === texto) mensajeError.value = null
    if (tipo === 'exito' && mensajeExito.value === texto) mensajeExito.value = null
  }, 4500)
}

function seleccionarSupervisor(sup) {
  if (hayCambiosSinGuardar.value) {
    const conf = confirm('Tienes cambios sin guardar para este supervisor. ¿Deseas descartarlos y cambiar?')
    if (!conf) return
  }

  supervisorSeleccionado.value = sup
  hayCambiosSinGuardar.value = false
  mensajeExito.value = null
  mensajeError.value = null

  cargarEstadoPermisos(sup)
}

function descartarCambios() {
  if (!supervisorSeleccionado.value) return
  cargarEstadoPermisos(supervisorSeleccionado.value)
  hayCambiosSinGuardar.value = false
}

function getSubKey(modulo, sub) {
  const modKey = sub.module_key || modulo.id
  return `${modKey}.${sub.id}`
}

function moduloTieneGrupos(modulo) {
  return Array.isArray(modulo.submodules) && modulo.submodules.some(s => !!s.group)
}

function obtenerGruposModulo(modulo) {
  if (!modulo.submodules) return []
  const grupos = []
  const mapa = new Map()

  modulo.submodules.forEach(sub => {
    const nombreGrupo = sub.group || 'General'
    if (!mapa.has(nombreGrupo)) {
      const g = { nombre: nombreGrupo, submodules: [] }
      mapa.set(nombreGrupo, g)
      grupos.push(g)
    }
    mapa.get(nombreGrupo).submodules.push(sub)
  })

  return grupos
}

function contarSubmodulosGrupoActivos(modulo, submodules) {
  if (!esModuloHabilitado(modulo.id)) return 0
  return submodules.filter(sub => esSubmoduloHabilitado(modulo, sub)).length
}

function setGrupoSubmodulos(modulo, submodules, estado) {
  submodules.forEach(sub => {
    const subKey = getSubKey(modulo, sub)
    localPermisos.submodules[subKey] = estado
  })
  if (estado) {
    localPermisos.modules[modulo.id] = true
  } else {
    const anyActive = modulo.submodules?.some(s => localPermisos.submodules[getSubKey(modulo, s)])
    if (!anyActive) {
      localPermisos.modules[modulo.id] = false
    }
  }
  hayCambiosSinGuardar.value = true
}

function cargarEstadoPermisos(sup) {
  const map = sup.permissions_map || {}
  const isAll = !!map.is_all_allowed

  for (const k in localPermisos.modules) delete localPermisos.modules[k]
  for (const k in localPermisos.submodules) delete localPermisos.submodules[k]
  for (const k in localPermisos.can_write) delete localPermisos.can_write[k]
  for (const k in localPermisos.expires_at) delete localPermisos.expires_at[k]

  props.catalog.forEach(mod => {
    const pKeys = mod.permission_modules || [mod.id]

    if (isAll) {
      localPermisos.modules[mod.id] = true
      pKeys.forEach(k => {
        localPermisos.modules[k] = true
        localPermisos.can_write[k] = true
        localPermisos.expires_at[k] = null
      })
    } else {
      const anyKeyActive = pKeys.some(k => map.modules && map.modules[k] === true)
      localPermisos.modules[mod.id] = anyKeyActive
      pKeys.forEach(k => {
        localPermisos.modules[k] = map.modules ? (map.modules[k] === true) : false
        localPermisos.can_write[k] = map.can_write ? (map.can_write[k] !== false) : true
        localPermisos.expires_at[k] = map.expires_at ? map.expires_at[k] : null
      })
    }

    if (mod.submodules && mod.submodules.length > 0) {
      let anySubActive = false
      mod.submodules.forEach(sub => {
        const subKey = getSubKey(mod, sub)
        if (isAll) {
          localPermisos.submodules[subKey] = true
          localPermisos.can_write[subKey] = true
          localPermisos.expires_at[subKey] = null
          anySubActive = true
        } else {
          const isSubActive = map.submodules ? (map.submodules[subKey] === true) : false
          localPermisos.submodules[subKey] = isSubActive
          localPermisos.can_write[subKey] = map.can_write ? (map.can_write[subKey] !== false) : true
          localPermisos.expires_at[subKey] = map.expires_at ? map.expires_at[subKey] : null
          if (isSubActive) anySubActive = true
        }
      })

      if (anySubActive) {
        localPermisos.modules[mod.id] = true
      }
    }
  })
}

function esModuloHabilitado(modId) {
  return localPermisos.modules[modId] === true
}

function esSubmoduloHabilitado(moduloOrId, subOrId) {
  if (typeof moduloOrId === 'string' && typeof subOrId === 'string') {
    if (localPermisos.submodules[`${moduloOrId}.${subOrId}`] !== undefined) {
      return localPermisos.submodules[`${moduloOrId}.${subOrId}`] === true
    }
    const mod = props.catalog.find(m => m.id === moduloOrId)
    const sub = mod?.submodules?.find(s => s.id === subOrId)
    if (mod && sub) {
      return localPermisos.submodules[getSubKey(mod, sub)] === true
    }
    return localPermisos.submodules[`${moduloOrId}.${subOrId}`] === true
  }
  const modulo = typeof moduloOrId === 'object' ? moduloOrId : props.catalog.find(m => m.id === moduloOrId)
  const sub = typeof subOrId === 'object' ? subOrId : modulo?.submodules?.find(s => s.id === subOrId)
  if (!modulo || !sub) return false
  return localPermisos.submodules[getSubKey(modulo, sub)] === true
}

function contarSubmodulosActivos(modulo) {
  if (!modulo.submodules || !esModuloHabilitado(modulo.id)) return 0
  return modulo.submodules.filter(sub => esSubmoduloHabilitado(modulo, sub)).length
}

function toggleExpandir(modId) {
  modulosExpandidos[modId] = !modulosExpandidos[modId]
}

function toggleModuloPrincipal(modId, checked) {
  localPermisos.modules[modId] = checked
  hayCambiosSinGuardar.value = true

  const mod = props.catalog.find(m => m.id === modId)
  if (!mod || !mod.submodules) return

  mod.submodules.forEach(sub => {
    localPermisos.submodules[getSubKey(mod, sub)] = checked
  })
}

function toggleSubmodulo(moduloOrId, subOrId, checked) {
  const modulo = typeof moduloOrId === 'object' ? moduloOrId : props.catalog.find(m => m.id === moduloOrId)
  const sub = typeof subOrId === 'object' ? subOrId : modulo?.submodules?.find(s => s.id === subOrId)
  if (!modulo || !sub) return

  const subKey = getSubKey(modulo, sub)
  localPermisos.submodules[subKey] = checked
  hayCambiosSinGuardar.value = true

  if (checked) {
    localPermisos.modules[modulo.id] = true
  } else {
    const anyActive = modulo.submodules?.some(s => localPermisos.submodules[getSubKey(modulo, s)])
    if (!anyActive) {
      localPermisos.modules[modulo.id] = false
    }
  }
}

function setTodosSubmodulos(modulo, estado) {
  modulo.submodules.forEach(sub => {
    localPermisos.submodules[getSubKey(modulo, sub)] = estado
  })
  localPermisos.modules[modulo.id] = estado
  hayCambiosSinGuardar.value = true
}

async function guardarMatrizCompleta() {
  if (!supervisorSeleccionado.value) return
  guardando.value = true

  try {
    const permissionsPayload = []

    props.catalog.forEach(mod => {
      const modAllowed = esModuloHabilitado(mod.id)
      const pKeys = mod.permission_modules || [mod.id]

      if (!modAllowed) {
        pKeys.forEach(k => {
          permissionsPayload.push({
            module_key: k,
            submodule_key: '',
            is_allowed: false,
            can_write: false,
            expires_at: null,
          })
        })

        if (mod.submodules && mod.submodules.length > 0) {
          mod.submodules.forEach(sub => {
            const mKey = sub.module_key || mod.id
            const subKey = getSubKey(mod, sub)
            permissionsPayload.push({
              module_key: mKey,
              submodule_key: sub.id,
              is_allowed: false,
              can_write: localPermisos.can_write[subKey] !== false,
              expires_at: localPermisos.expires_at[subKey] || null,
            })
          })
        }
      } else {
        if (mod.submodules && mod.submodules.length > 0) {
          mod.submodules.forEach(sub => {
            const mKey = sub.module_key || mod.id
            const subKey = getSubKey(mod, sub)
            const isSubAllowed = esSubmoduloHabilitado(mod, sub)
            permissionsPayload.push({
              module_key: mKey,
              submodule_key: sub.id,
              is_allowed: isSubAllowed,
              can_write: localPermisos.can_write[subKey] !== false,
              expires_at: localPermisos.expires_at[subKey] || null,
            })
          })
        }

        pKeys.forEach(k => {
          const submodulesInK = mod.submodules ? mod.submodules.filter(s => (s.module_key || mod.id) === k) : []
          const isKAllowed = submodulesInK.length > 0
            ? submodulesInK.some(s => esSubmoduloHabilitado(mod, s))
            : true

          permissionsPayload.push({
            module_key: k,
            submodule_key: '',
            is_allowed: isKAllowed,
            can_write: localPermisos.can_write[k] !== false,
            expires_at: localPermisos.expires_at[k] || null,
          })
        })
      }
    })

    const url = route('supervisor.admin.permisos.batch', { userId: supervisorSeleccionado.value.id })
    const { data } = await axios.post(url, { permissions: permissionsPayload })

    hayCambiosSinGuardar.value = false
    supervisorSeleccionado.value.permissions_map = data.permissions_map
    supervisorSeleccionado.value.total_custom_rules = permissionsPayload.length
    cargarEstadoPermisos(supervisorSeleccionado.value)
    mostrarNotificacion('exito', `Permisos guardados correctamente para ${supervisorSeleccionado.value.username}.`)
  } catch (err) {
    mostrarNotificacion('error', err.response?.data?.message || err.message || 'Error al guardar la matriz de permisos.')
  } finally {
    guardando.value = false
  }
}

async function aplicarPreset(preset) {
  if (!supervisorSeleccionado.value) return
  const nombres = {
    enable_all: 'Habilitar todos los módulos',
    disable_all: 'Deshabilitar todos los módulos',
    reset_default: 'Restablecer a valores por defecto',
  }

  const conf = confirm(`¿Aplicar "${nombres[preset]}" para ${supervisorSeleccionado.value.username}?`)
  if (!conf) return

  guardando.value = true
  try {
    const url = route('supervisor.admin.permisos.preset', { userId: supervisorSeleccionado.value.id })
    const { data } = await axios.post(url, { preset })

    supervisorSeleccionado.value.permissions_map = data.permissions_map
    cargarEstadoPermisos(supervisorSeleccionado.value)
    hayCambiosSinGuardar.value = false
    mostrarNotificacion('exito', `Ajuste "${nombres[preset]}" aplicado con éxito.`)
  } catch (err) {
    mostrarNotificacion('error', err.response?.data?.message || err.message || 'Error al aplicar acción rápida.')
  } finally {
    guardando.value = false
  }
}

function abrirModalClonar() {
  supervisorOrigenId.value = null
  mostrarModalClonar.value = true
}

async function ejecutarClonacion() {
  if (!supervisorSeleccionado.value || !supervisorOrigenId.value) return
  guardando.value = true

  try {
    const url = route('supervisor.admin.permisos.clone')
    const { data } = await axios.post(url, {
      source_user_id: supervisorOrigenId.value,
      target_user_id: supervisorSeleccionado.value.id,
    })

    supervisorSeleccionado.value.permissions_map = data.permissions_map
    cargarEstadoPermisos(supervisorSeleccionado.value)
    hayCambiosSinGuardar.value = false
    mostrarModalClonar.value = false
    mostrarNotificacion('exito', data.message || 'Permisos clonados exitosamente.')
  } catch (err) {
    mostrarNotificacion('error', err.response?.data?.message || err.message || 'Error al clonar permisos.')
  } finally {
    guardando.value = false
  }
}

function recargar() {
  router.reload({ only: ['supervisores'] })
}

// Auto-seleccionar primer supervisor si existe
if (supervisoresList.value.length > 0) {
  seleccionarSupervisor(supervisoresList.value[0])
}
</script>
