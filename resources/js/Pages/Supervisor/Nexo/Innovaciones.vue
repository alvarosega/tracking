<template>
  <Head title="Innovaciones" />
  <SupervisorLayout>
    <div class="space-y-4 sm:space-y-5">

      <!-- Encabezado -->
      <div class="apple-glass-card rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 class="text-lg sm:text-xl font-semibold tracking-tight text-[#1D1D1F]">Innovaciones</h1>
          <p class="text-xs text-[#6E6E73] mt-0.5">
            Lanzamientos y productos foco del mes vinculados a tu catálogo de productos y precios, con galería de múltiples fotografías.
          </p>
        </div>

        <button
          @click="openCreateModal"
          class="h-9 px-4 bg-[#0071E3] hover:bg-[#0062C4] text-white text-xs font-medium rounded-xl inline-flex items-center justify-center gap-1.5 transition-all shadow-sm shrink-0 cursor-pointer"
        >
          <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
          </svg>
          Nueva Innovación
        </button>
      </div>

      <!-- Toast -->
      <div
        v-if="toast.show"
        class="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl shadow-md text-xs font-medium border transition-all"
        :class="toast.isError ? 'bg-[#FDF0EF] text-[#C9342C] border-[#F5C2C0]' : 'bg-[#EBF9EF] text-[#248A3D] border-[#BDE8C7]'"
      >
        {{ toast.message }}
      </div>

      <!-- Barra de filtros -->
      <div class="apple-glass-card rounded-2xl p-3.5 sm:p-4 flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
        <div class="relative flex-1 min-w-0">
          <svg class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-[#86868B]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
          </svg>
          <input
            v-model="searchQuery"
            @input="debouncedFetch"
            type="text"
            placeholder="Buscar por producto o descripción..."
            class="w-full h-9 pl-9 pr-3 text-xs bg-white/80 border border-slate-200/80 rounded-xl text-[#1D1D1F] focus:outline-none focus:border-[#0071E3]"
          />
        </div>

        <select
          v-model="mesFilter"
          @change="fetchData"
          class="h-9 px-3 text-xs bg-white/80 border border-slate-200/80 rounded-xl text-[#1D1D1F] focus:outline-none focus:border-[#0071E3]"
        >
          <option value="TODOS">Todos los meses</option>
          <option v-for="m in mesesOptions" :key="m" :value="m">{{ m }}</option>
        </select>

        <label class="inline-flex items-center gap-2 text-xs text-[#1D1D1F] cursor-pointer px-2 select-none">
          <input
            type="checkbox"
            v-model="soloActivas"
            @change="fetchData"
            class="rounded border-slate-300 text-[#0071E3] focus:ring-0"
          />
          <span>Solo activas</span>
        </label>

        <button
          @click="fetchData"
          :disabled="loading"
          class="h-9 px-3 bg-white/80 hover:bg-white border border-slate-200/80 text-xs font-medium rounded-xl text-[#1D1D1F] inline-flex items-center justify-center gap-1.5 transition-colors shrink-0 cursor-pointer"
        >
          <svg class="w-3.5 h-3.5 text-[#6E6E73]" :class="{ 'animate-spin': loading }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
          </svg>
          Recargar
        </button>
      </div>

      <!-- Carga -->
      <div v-if="loading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div v-for="n in 3" :key="n" class="apple-glass-card rounded-2xl p-4 animate-pulse space-y-3">
          <div class="h-44 rounded-xl bg-slate-200/70"></div>
          <div class="h-4 bg-slate-200/70 rounded w-2/3"></div>
          <div class="h-3 bg-slate-200/70 rounded w-1/2"></div>
        </div>
      </div>

      <!-- Vacío -->
      <div v-else-if="items.length === 0" class="apple-glass-card rounded-2xl p-10 text-center">
        <p class="text-sm font-medium text-[#1D1D1F]">No hay innovaciones registradas para este filtro.</p>
        <p class="text-xs text-[#6E6E73] mt-1">Selecciona un producto del catálogo y sube una o varias fotografías para publicarlo en Android.</p>
      </div>

      <!-- Grilla -->
      <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div
          v-for="item in items"
          :key="item.id"
          class="apple-glass-card rounded-2xl overflow-hidden flex flex-col transition-all"
          :class="!item.is_active ? 'opacity-65' : ''"
        >
          <!-- Portada + acceso a carrusel -->
          <div
            @click="openGallery(item, 0)"
            class="relative h-48 bg-gradient-to-br from-slate-100/90 to-blue-50/70 flex items-center justify-center overflow-hidden cursor-pointer group"
          >
            <img
              v-if="item.fotos && item.fotos.length > 0"
              :src="item.fotos[0].photo_url"
              :alt="item.titulo"
              class="w-full h-full object-contain p-2 transition-transform duration-200 group-hover:scale-[1.02]"
            />
            <div v-else class="text-xs text-[#86868B]">Sin fotografías</div>

            <!-- Badges superiores -->
            <div class="absolute top-2.5 left-2.5 flex flex-wrap items-center gap-1.5">
              <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-white/90 text-[#1D1D1F] border border-white shadow-xs">
                {{ item.mes_campana }}
              </span>
              <span
                v-if="item.destacado"
                class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-100/95 text-amber-800 border border-amber-200"
              >
                Destacado
              </span>
            </div>

            <div class="absolute top-2.5 right-2.5">
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                :class="item.is_active ? 'bg-[#EBF9EF] text-[#248A3D] border-[#BDE8C7]' : 'bg-slate-100 text-slate-500 border-slate-200'"
              >
                {{ item.is_active ? 'Activa' : 'Inactiva' }}
              </span>
            </div>

            <!-- Contador de fotos -->
            <div
              v-if="item.fotos && item.fotos.length > 0"
              class="absolute bottom-2.5 right-2.5 px-2.5 py-1 rounded-xl bg-white/90 text-[#1D1D1F] text-[11px] font-semibold shadow-xs border border-white inline-flex items-center gap-1"
            >
              <svg class="w-3.5 h-3.5 text-[#0071E3]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 19.5h16.5a1.5 1.5 0 001.5-1.5V6a1.5 1.5 0 00-1.5-1.5H3.75A1.5 1.5 0 002.25 6v12a1.5 1.5 0 001.5 1.5z" />
              </svg>
              {{ item.fotos.length }} {{ item.fotos.length === 1 ? 'foto' : 'fotos' }}
            </div>
          </div>

          <!-- Contenido -->
          <div class="p-4 flex-1 flex flex-col justify-between gap-3">
            <div>
              <div class="flex items-center gap-1.5 text-[10px] uppercase tracking-wider text-[#6E6E73] font-semibold">
                <span v-if="item.marca">{{ item.marca }}</span>
                <span v-if="item.marca && item.categoria">•</span>
                <span v-if="item.categoria">{{ item.categoria }}</span>
              </div>
              <h2 class="text-sm font-semibold text-[#1D1D1F] mt-0.5 leading-snug">{{ item.titulo }}</h2>
              <p v-if="item.descripcion" class="text-xs text-[#6E6E73] mt-1 line-clamp-2">
                {{ item.descripcion }}
              </p>
            </div>

            <!-- Precios vivos desde dim_productos_precios -->
            <div class="space-y-2">
              <div class="grid grid-cols-2 gap-2">
                <div class="rounded-xl bg-white/70 border border-white px-2.5 py-1.5">
                  <div class="text-[10px] text-[#6E6E73]">Precio Lista</div>
                  <div class="text-xs font-semibold font-num text-[#1D1D1F]">
                    {{ item.precio_lista !== null ? `Bs ${formatMoney(item.precio_lista)}` : '—' }}
                  </div>
                </div>
                <div class="rounded-xl bg-white/70 border border-white px-2.5 py-1.5">
                  <div class="text-[10px] text-[#6E6E73]">Precio Marcaje</div>
                  <div class="text-xs font-semibold font-num text-[#0071E3]">
                    {{ item.precio_marcaje !== null ? `Bs ${formatMoney(item.precio_marcaje)}` : '—' }}
                  </div>
                </div>
              </div>

              <div v-if="item.fecha_inicio || item.fecha_fin" class="text-[11px] text-[#6E6E73]">
                Vigencia: {{ item.fecha_inicio || 'Inicio abierto' }} al {{ item.fecha_fin || 'Sin fin' }}
              </div>

              <!-- Acciones -->
              <div class="pt-2 border-t border-slate-200/60 flex items-center justify-between gap-2">
                <button
                  @click="toggleActive(item)"
                  class="text-[11px] font-medium px-2.5 py-1 rounded-lg bg-white/80 hover:bg-white border border-slate-200/80 text-[#1D1D1F] cursor-pointer"
                >
                  {{ item.is_active ? 'Desactivar' : 'Activar' }}
                </button>
                <div class="flex items-center gap-1.5">
                  <button
                    @click="openEditModal(item)"
                    class="text-[11px] font-medium px-2.5 py-1 rounded-lg bg-[#0071E3]/10 hover:bg-[#0071E3]/20 text-[#0071E3] cursor-pointer"
                  >
                    Editar
                  </button>
                  <button
                    @click="deleteItem(item)"
                    class="text-[11px] font-medium px-2.5 py-1 rounded-lg bg-[#FDF0EF] hover:bg-[#FCE3E1] text-[#C9342C] cursor-pointer"
                  >
                    Eliminar
                  </button>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- MODAL CARRUSEL DE FOTOGRAFÍAS -->
      <div
        v-if="galleryItem"
        class="fixed inset-0 z-50 bg-slate-950/75 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="galleryItem = null"
      >
        <div class="bg-white rounded-3xl border border-slate-200 max-w-3xl w-full overflow-hidden shadow-2xl">
          <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <div>
              <h3 class="text-sm font-semibold text-[#1D1D1F]">{{ galleryItem.titulo }}</h3>
              <p class="text-[11px] text-[#6E6E73]">
                Foto {{ galleryIndex + 1 }} de {{ galleryItem.fotos.length }}
                <span v-if="galleryItem.fotos[galleryIndex]?.caption">
                  — {{ galleryItem.fotos[galleryIndex].caption }}
                </span>
              </p>
            </div>
            <button @click="galleryItem = null" class="p-1.5 rounded-lg text-[#6E6E73] hover:text-[#1D1D1F] cursor-pointer">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>

          <div class="relative h-[420px] bg-slate-50 flex items-center justify-center p-4">
            <img
              v-if="galleryItem.fotos[galleryIndex]"
              :src="galleryItem.fotos[galleryIndex].photo_url"
              :alt="galleryItem.titulo"
              class="max-h-full max-w-full object-contain rounded-xl"
            />

            <button
              v-if="galleryItem.fotos.length > 1"
              @click="prevPhoto"
              class="absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-white/90 hover:bg-white shadow-md flex items-center justify-center text-[#1D1D1F] cursor-pointer"
            >
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
              </svg>
            </button>
            <button
              v-if="galleryItem.fotos.length > 1"
              @click="nextPhoto"
              class="absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-white/90 hover:bg-white shadow-md flex items-center justify-center text-[#1D1D1F] cursor-pointer"
            >
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
              </svg>
            </button>
          </div>

          <!-- Miniaturas -->
          <div v-if="galleryItem.fotos.length > 1" class="px-5 py-3 border-t border-slate-200 flex items-center gap-2 overflow-x-auto">
            <button
              v-for="(f, idx) in galleryItem.fotos"
              :key="f.id"
              @click="galleryIndex = idx"
              class="w-14 h-14 rounded-lg overflow-hidden border-2 shrink-0 cursor-pointer"
              :class="idx === galleryIndex ? 'border-[#0071E3]' : 'border-transparent opacity-60 hover:opacity-100'"
            >
              <img :src="f.photo_url" class="w-full h-full object-cover" />
            </button>
          </div>
        </div>
      </div>

      <!-- MODAL CREAR / EDITAR INNOVACIÓN -->
      <div
        v-if="showFormModal"
        class="fixed inset-0 z-50 bg-slate-950/45 backdrop-blur-xs flex items-center justify-center p-4"
        @click.self="closeFormModal"
      >
        <div class="bg-white rounded-2xl border border-slate-200 max-w-2xl w-full max-h-[90vh] overflow-hidden shadow-2xl flex flex-col">
          <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between shrink-0">
            <div>
              <h2 class="text-sm font-semibold text-[#1D1D1F]">
                {{ editingId ? 'Editar Innovación' : 'Nueva Innovación' }}
              </h2>
              <p class="text-[11px] text-[#6E6E73]">
                Vincula un producto de tu catálogo (precios y datos se actualizan en vivo) y sube una o varias fotografías.
              </p>
            </div>
            <button @click="closeFormModal" class="p-1.5 text-[#6E6E73] hover:text-[#1D1D1F] cursor-pointer">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>

          <form @submit.prevent="submitForm" class="p-5 space-y-4 overflow-y-auto flex-1">
            <!-- Buscador / selector del producto en dim_productos -->
            <div class="space-y-2">
              <label class="block text-[11px] font-medium text-[#6E6E73]">
                Producto del catálogo (dim_productos / precios) *
              </label>
              <input
                v-model="productoSearch"
                type="text"
                placeholder="Escribe para filtrar productos del catálogo..."
                class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
              />
              <select
                v-model="form.producto_norm"
                @change="onProductoCatalogoSelected"
                class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl bg-white focus:outline-none focus:border-[#0071E3]"
              >
                <option value="">-- Seleccionar producto del catálogo (o escribir título manual abajo) --</option>
                <option
                  v-for="p in filteredCatalogo"
                  :key="p.producto_norm"
                  :value="p.producto_norm"
                >
                  {{ p.producto }}
                  {{ p.precio_lista !== null ? ` (Lista: Bs ${formatMoney(p.precio_lista)})` : '' }}
                  {{ p.precio_marcaje !== null ? ` [Marcaje: Bs ${formatMoney(p.precio_marcaje)}]` : '' }}
                </option>
              </select>

              <!-- Tarjeta resumen en vivo del producto vinculado -->
              <div
                v-if="selectedCatalogoInfo"
                class="rounded-xl bg-blue-50/70 border border-blue-200/70 px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-[11px]"
              >
                <div>
                  <span class="font-semibold text-[#1D1D1F]">{{ selectedCatalogoInfo.producto }}</span>
                  <span v-if="selectedCatalogoInfo.categoria" class="text-[#6E6E73]"> • {{ selectedCatalogoInfo.categoria }}</span>
                </div>
                <div class="flex items-center gap-3 font-num">
                  <span>Lista: <strong>{{ selectedCatalogoInfo.precio_lista !== null ? `Bs ${formatMoney(selectedCatalogoInfo.precio_lista)}` : '—' }}</strong></span>
                  <span class="text-[#0071E3]">Marcaje: <strong>{{ selectedCatalogoInfo.precio_marcaje !== null ? `Bs ${formatMoney(selectedCatalogoInfo.precio_marcaje)}` : '—' }}</strong></span>
                </div>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Título visible *</label>
                <input
                  v-model="form.titulo"
                  type="text"
                  required
                  maxlength="255"
                  placeholder="Nombre del producto de innovación"
                  class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>

              <div class="sm:col-span-2">
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Descripción / Argumentos de venta</label>
                <textarea
                  v-model="form.descripcion"
                  rows="2"
                  maxlength="2000"
                  placeholder="Beneficios clave, formato de caja o promoción para el punto de venta..."
                  class="w-full px-3 py-2 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                ></textarea>
              </div>

              <div>
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Mes de campaña (YYYY-MM) *</label>
                <input
                  v-model="form.mes_campana"
                  type="month"
                  required
                  class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>

              <div>
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Orden de visualización</label>
                <input
                  v-model.number="form.orden"
                  type="number"
                  min="0"
                  max="9999"
                  class="w-full h-9 px-3 text-xs font-num border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>

              <div>
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Vigente desde (opcional)</label>
                <input
                  v-model="form.fecha_inicio"
                  type="date"
                  class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>

              <div>
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Vigente hasta (opcional)</label>
                <input
                  v-model="form.fecha_fin"
                  type="date"
                  class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>
            </div>

            <!-- Galería de múltiples fotografías -->
            <div class="rounded-xl border border-slate-200 p-3.5 space-y-3">
              <div class="flex items-center justify-between gap-2">
                <div>
                  <span class="text-xs font-semibold text-[#1D1D1F]">Fotografías del producto *</span>
                  <p class="text-[10px] text-[#6E6E73]">Puedes seleccionar varias imágenes a la vez (se comprimen automáticamente).</p>
                </div>
                <label class="h-8 px-3 rounded-lg bg-[#0071E3]/10 hover:bg-[#0071E3]/20 text-[#0071E3] text-[11px] font-semibold inline-flex items-center cursor-pointer shrink-0">
                  + Agregar fotos
                  <input
                    type="file"
                    accept="image/*"
                    multiple
                    @change="onFotosSelected"
                    class="hidden"
                  />
                </label>
              </div>

              <!-- Fotos ya guardadas (en modo edición) -->
              <div v-if="existingFotos.length > 0" class="space-y-1.5">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-[#6E6E73]">Fotos actuales</div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                  <div
                    v-for="f in existingFotos"
                    :key="f.id"
                    class="relative rounded-xl border p-1.5 transition-opacity"
                    :class="removedFotoIds.includes(f.id) ? 'opacity-35 border-[#C9342C]' : 'border-slate-200 bg-slate-50'"
                  >
                    <img :src="f.photo_url" class="w-full h-24 object-contain rounded-lg bg-white" />
                    <div v-if="f.caption" class="text-[10px] text-[#6E6E73] truncate mt-1 px-1">{{ f.caption }}</div>
                    <button
                      type="button"
                      @click="toggleRemoveExistingFoto(f.id)"
                      class="mt-1 w-full text-[10px] font-medium py-0.5 rounded bg-white border border-slate-200 hover:bg-[#FDF0EF] hover:text-[#C9342C] cursor-pointer"
                    >
                      {{ removedFotoIds.includes(f.id) ? 'Restaurar' : 'Quitar' }}
                    </button>
                  </div>
                </div>
              </div>

              <!-- Nuevas fotos seleccionadas pendientes de subir -->
              <div v-if="newFotos.length > 0" class="space-y-1.5">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-[#0071E3]">Nuevas fotos por subir</div>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                  <div
                    v-for="(nf, idx) in newFotos"
                    :key="nf.key"
                    class="rounded-xl border border-blue-200 bg-blue-50/40 p-1.5 space-y-1.5"
                  >
                    <img :src="nf.preview" class="w-full h-24 object-contain rounded-lg bg-white" />
                    <input
                      v-model="nf.caption"
                      type="text"
                      maxlength="150"
                      placeholder="Etiqueta (opcional)"
                      class="w-full h-7 px-2 text-[10px] bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-[#0071E3]"
                    />
                    <button
                      type="button"
                      @click="removeNewFoto(idx)"
                      class="w-full text-[10px] font-medium py-0.5 rounded bg-white border border-slate-200 hover:bg-[#FDF0EF] hover:text-[#C9342C] cursor-pointer"
                    >
                      Quitar
                    </button>
                  </div>
                </div>
              </div>
            </div>

            <!-- Checks -->
            <div class="flex flex-wrap items-center gap-5 pt-1">
              <label class="inline-flex items-center gap-2 text-xs text-[#1D1D1F] cursor-pointer">
                <input type="checkbox" v-model="form.destacado" class="rounded border-slate-300 text-[#0071E3] focus:ring-0" />
                <span>Marcar como destacado</span>
              </label>
              <label class="inline-flex items-center gap-2 text-xs text-[#1D1D1F] cursor-pointer">
                <input type="checkbox" v-model="form.is_active" class="rounded border-slate-300 text-[#0071E3] focus:ring-0" />
                <span>Activa y visible en Android</span>
              </label>
            </div>

            <div class="pt-3 border-t border-slate-200 flex items-center justify-end gap-2">
              <button
                type="button"
                @click="closeFormModal"
                class="h-9 px-4 text-xs font-medium text-[#6E6E73] hover:text-[#1D1D1F] cursor-pointer"
              >
                Cancelar
              </button>
              <button
                type="submit"
                :disabled="saving"
                class="h-9 px-5 bg-[#0071E3] hover:bg-[#0062C4] text-white text-xs font-medium rounded-xl inline-flex items-center gap-2 disabled:opacity-50 cursor-pointer"
              >
                <svg v-if="saving" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                  <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                  <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z" />
                </svg>
                <span>{{ editingId ? 'Guardar Cambios' : 'Publicar Innovación' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

    </div>
  </SupervisorLayout>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue';
import axios from 'axios';

const props = defineProps({
  mesDefault: {
    type: String,
    default: () => new Date().toISOString().slice(0, 7),
  },
});

const items = ref([]);
const meses = ref([]);
const productosCatalogo = ref([]);
const loading = ref(false);
const saving = ref(false);
const searchQuery = ref('');
const mesFilter = ref('TODOS');
const soloActivas = ref(false);

const galleryItem = ref(null);
const galleryIndex = ref(0);

const showFormModal = ref(false);
const editingId = ref(null);
const productoSearch = ref('');
const existingFotos = ref([]);
const removedFotoIds = ref([]);
const newFotos = ref([]);

const form = ref({
  producto_norm: '',
  titulo: '',
  descripcion: '',
  mes_campana: props.mesDefault,
  fecha_inicio: '',
  fecha_fin: '',
  destacado: false,
  orden: 0,
  is_active: true,
});

const toast = ref({ show: false, message: '', isError: false });
const showToast = (message, isError = false) => {
  toast.value = { show: true, message, isError };
  setTimeout(() => {
    toast.value.show = false;
  }, 3500);
};

const mesesOptions = computed(() => {
  const set = new Set([props.mesDefault, ...meses.value]);
  return Array.from(set).sort().reverse();
});

const filteredCatalogo = computed(() => {
  const q = productoSearch.value.trim().toLowerCase();
  if (!q) return productosCatalogo.value.slice(0, 200);
  return productosCatalogo.value
    .filter((p) =>
      p.producto.toLowerCase().includes(q)
      || (p.categoria && p.categoria.toLowerCase().includes(q))
      || (p.marca && p.marca.toLowerCase().includes(q))
      || (p.codigo_barra && p.codigo_barra.includes(q))
    )
    .slice(0, 200);
});

const selectedCatalogoInfo = computed(() => {
  if (!form.value.producto_norm) return null;
  return productosCatalogo.value.find((p) => p.producto_norm === form.value.producto_norm) || null;
});

const onProductoCatalogoSelected = () => {
  if (selectedCatalogoInfo.value) {
    form.value.titulo = selectedCatalogoInfo.value.producto;
  }
};

const formatMoney = (val) => {
  const n = Number(val);
  if (Number.isNaN(n)) return '0.00';
  const [intPart, decPart] = n.toFixed(2).split('.');
  return `${intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}.${decPart}`;
};

const fetchData = async () => {
  loading.value = true;
  try {
    const res = await axios.post('/supervisor/nexo/innovaciones/data', {
      mes: mesFilter.value,
      search: searchQuery.value,
      solo_activas: soloActivas.value,
    });
    items.value = res.data?.data || [];
    meses.value = res.data?.meses || [];
    if (Array.isArray(res.data?.productos_catalogo)) {
      productosCatalogo.value = res.data.productos_catalogo;
    }
  } catch (e) {
    showToast('Error al cargar innovaciones.', true);
  } finally {
    loading.value = false;
  }
};

let searchTimer = null;
const debouncedFetch = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(fetchData, 300);
};

const openGallery = (item, idx = 0) => {
  if (!item.fotos || item.fotos.length === 0) return;
  galleryItem.value = item;
  galleryIndex.value = idx;
};

const prevPhoto = () => {
  if (!galleryItem.value) return;
  const total = galleryItem.value.fotos.length;
  galleryIndex.value = (galleryIndex.value - 1 + total) % total;
};

const nextPhoto = () => {
  if (!galleryItem.value) return;
  const total = galleryItem.value.fotos.length;
  galleryIndex.value = (galleryIndex.value + 1) % total;
};

const resetForm = () => {
  editingId.value = null;
  productoSearch.value = '';
  existingFotos.value = [];
  removedFotoIds.value = [];
  newFotos.value.forEach((nf) => URL.revokeObjectURL(nf.preview));
  newFotos.value = [];
  form.value = {
    producto_norm: '',
    titulo: '',
    descripcion: '',
    mes_campana: props.mesDefault,
    fecha_inicio: '',
    fecha_fin: '',
    destacado: false,
    orden: 0,
    is_active: true,
  };
};

const openCreateModal = () => {
  resetForm();
  showFormModal.value = true;
};

const openEditModal = (item) => {
  resetForm();
  editingId.value = item.id;
  existingFotos.value = Array.isArray(item.fotos) ? [...item.fotos] : [];
  form.value = {
    producto_norm: item.producto_norm || '',
    titulo: item.titulo || '',
    descripcion: item.descripcion || '',
    mes_campana: item.mes_campana || props.mesDefault,
    fecha_inicio: item.fecha_inicio || '',
    fecha_fin: item.fecha_fin || '',
    destacado: Boolean(item.destacado),
    orden: Number(item.orden || 0),
    is_active: Boolean(item.is_active),
  };
  showFormModal.value = true;
};

const closeFormModal = () => {
  showFormModal.value = false;
  resetForm();
};

const onFotosSelected = (event) => {
  const files = Array.from(event.target?.files || []);
  files.forEach((file) => {
    newFotos.value.push({
      key: `${Date.now()}_${Math.random()}`,
      file,
      preview: URL.createObjectURL(file),
      caption: '',
    });
  });
  event.target.value = '';
};

const removeNewFoto = (idx) => {
  const [removed] = newFotos.value.splice(idx, 1);
  if (removed?.preview) URL.revokeObjectURL(removed.preview);
};

const toggleRemoveExistingFoto = (fotoId) => {
  const idx = removedFotoIds.value.indexOf(fotoId);
  if (idx >= 0) {
    removedFotoIds.value.splice(idx, 1);
  } else {
    removedFotoIds.value.push(fotoId);
  }
};

const submitForm = async () => {
  saving.value = true;
  try {
    const fd = new FormData();
    if (form.value.producto_norm) fd.append('producto_norm', form.value.producto_norm);
    fd.append('titulo', form.value.titulo);
    if (form.value.descripcion) fd.append('descripcion', form.value.descripcion);
    fd.append('mes_campana', form.value.mes_campana);
    if (form.value.fecha_inicio) fd.append('fecha_inicio', form.value.fecha_inicio);
    if (form.value.fecha_fin) fd.append('fecha_fin', form.value.fecha_fin);
    fd.append('destacado', form.value.destacado ? '1' : '0');
    fd.append('orden', String(form.value.orden || 0));
    fd.append('is_active', form.value.is_active ? '1' : '0');

    newFotos.value.forEach((nf, idx) => {
      fd.append(`fotos[${idx}]`, nf.file);
      fd.append(`captions[${idx}]`, nf.caption || '');
    });

    if (editingId.value) {
      removedFotoIds.value.forEach((fid, idx) => {
        fd.append(`remove_foto_ids[${idx}]`, String(fid));
      });
    }

    const url = editingId.value
      ? `/supervisor/nexo/innovaciones/${editingId.value}/update`
      : '/supervisor/nexo/innovaciones/store';

    const res = await axios.post(url, fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    showToast(res.data?.message || 'Guardado correctamente.');
    closeFormModal();
    await fetchData();
  } catch (e) {
    const msg = e?.response?.data?.message || 'Error al guardar la innovación.';
    showToast(msg, true);
  } finally {
    saving.value = false;
  }
};

const toggleActive = async (item) => {
  try {
    const res = await axios.post(`/supervisor/nexo/innovaciones/${item.id}/toggle`);
    item.is_active = res.data?.data?.is_active ?? !item.is_active;
    showToast(res.data?.message || 'Estado actualizado.');
  } catch (e) {
    showToast('No se pudo actualizar el estado.', true);
  }
};

const deleteItem = async (item) => {
  if (!confirm(`¿Eliminar la innovación "${item.titulo}" y todas sus fotografías?`)) {
    return;
  }
  try {
    await axios.delete(`/supervisor/nexo/innovaciones/${item.id}`);
    showToast('Innovación eliminada.');
    await fetchData();
  } catch (e) {
    showToast('No se pudo eliminar la innovación.', true);
  }
};

onMounted(() => {
  fetchData();
});
</script>
