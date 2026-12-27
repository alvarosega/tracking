<template>
  <Head title="Innovaciones" />
  <SupervisorLayout>
    <div class="space-y-4 sm:space-y-5">

      <!-- Encabezado -->
      <div class="apple-glass-card rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 class="text-lg sm:text-xl font-semibold tracking-tight text-[#1D1D1F]">Innovaciones</h1>
          <p class="text-xs text-[#6E6E73] mt-0.5">
            Lanzamientos y productos foco del mes con fotografía y/o modelo 3D interactivo (.glb) para la fuerza de ventas.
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
            placeholder="Buscar por título, marca o categoría..."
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

      <!-- Estado de carga -->
      <div v-if="loading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div v-for="n in 3" :key="n" class="apple-glass-card rounded-2xl p-4 animate-pulse space-y-3">
          <div class="h-44 rounded-xl bg-slate-200/70"></div>
          <div class="h-4 bg-slate-200/70 rounded w-2/3"></div>
          <div class="h-3 bg-slate-200/70 rounded w-1/2"></div>
        </div>
      </div>

      <!-- Estado vacío -->
      <div v-else-if="items.length === 0" class="apple-glass-card rounded-2xl p-10 text-center">
        <p class="text-sm font-medium text-[#1D1D1F]">No hay innovaciones registradas para este filtro.</p>
        <p class="text-xs text-[#6E6E73] mt-1">Crea una nueva innovación con fotografía y/o modelo 3D (.glb) para publicarla en Android.</p>
      </div>

      <!-- Grilla de innovaciones -->
      <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div
          v-for="item in items"
          :key="item.id"
          class="apple-glass-card rounded-2xl overflow-hidden flex flex-col transition-all"
          :class="!item.is_active ? 'opacity-65' : ''"
        >
          <!-- Media superior -->
          <div class="relative h-48 bg-gradient-to-br from-slate-100/90 to-blue-50/70 flex items-center justify-center overflow-hidden">
            <img
              v-if="item.imagen_url"
              :src="item.imagen_url"
              :alt="item.titulo"
              class="w-full h-full object-contain p-2"
            />
            <div v-else class="flex flex-col items-center justify-center text-[#6E6E73] gap-1.5">
              <svg class="w-10 h-10 text-[#0071E3]/70" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
              </svg>
              <span class="text-[11px] font-medium">Solo Modelo 3D</span>
            </div>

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
              <span
                v-if="item.tiene_modelo_3d"
                class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#0071E3] text-white shadow-xs"
              >
                3D {{ formatBytes(item.modelo_3d_size_bytes) }}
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

            <!-- Botón flotante Ver 3D -->
            <button
              v-if="item.tiene_modelo_3d"
              @click="open3dPreview(item)"
              class="absolute bottom-2.5 right-2.5 h-8 px-3 rounded-xl bg-white/90 hover:bg-white text-[#0071E3] text-[11px] font-semibold shadow-sm border border-white inline-flex items-center gap-1.5 cursor-pointer"
            >
              <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 7.5l-9-5.25L3 7.5m18 0l-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9" />
              </svg>
              Ver en 3D
            </button>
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

            <!-- Precios y Vigencia -->
            <div class="space-y-2">
              <div v-if="item.precio_lista !== null || item.precio_marcaje !== null" class="grid grid-cols-2 gap-2">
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

      <!-- MODAL VISOR 3D INTERACTIVO -->
      <div
        v-if="preview3dItem"
        class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4"
        @click.self="preview3dItem = null"
      >
        <div class="bg-white rounded-3xl border border-slate-200 max-w-2xl w-full overflow-hidden shadow-2xl">
          <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <div>
              <h3 class="text-sm font-semibold text-[#1D1D1F]">{{ preview3dItem.titulo }}</h3>
              <p class="text-[11px] text-[#6E6E73]">Arrastra para rotar 360° • Rueda / pellizco para zoom</p>
            </div>
            <button @click="preview3dItem = null" class="p-1.5 rounded-lg text-[#6E6E73] hover:text-[#1D1D1F] cursor-pointer">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
          <div class="h-[420px] bg-gradient-to-b from-slate-50 to-blue-50/70 relative">
            <component
              :is="'model-viewer'"
              :src="preview3dItem.modelo_3d_url"
              :poster="preview3dItem.imagen_url || undefined"
              :alt="preview3dItem.titulo"
              camera-controls
              auto-rotate
              shadow-intensity="1"
              style="width: 100%; height: 100%;"
            />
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
              <p class="text-[11px] text-[#6E6E73]">Puedes subir solo fotografía, solo modelo 3D (.glb) o ambos.</p>
            </div>
            <button @click="closeFormModal" class="p-1.5 text-[#6E6E73] hover:text-[#1D1D1F] cursor-pointer">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>

          <form @submit.prevent="submitForm" class="p-5 space-y-4 overflow-y-auto flex-1">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Título del producto / innovación *</label>
                <input
                  v-model="form.titulo"
                  type="text"
                  required
                  maxlength="180"
                  placeholder="Ej. Rexona Clinical Aerosol 150ml Nueva Fórmula"
                  class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>

              <div>
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Marca</label>
                <input
                  v-model="form.marca"
                  type="text"
                  maxlength="100"
                  placeholder="Ej. Rexona, Dove, Sedal..."
                  class="w-full h-9 px-3 text-xs border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>

              <div>
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Categoría</label>
                <input
                  v-model="form.categoria"
                  type="text"
                  maxlength="120"
                  placeholder="Ej. Deodorants, Hair, Oral..."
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
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Precio Lista (Bs)</label>
                <input
                  v-model="form.precio_lista"
                  type="number"
                  step="0.01"
                  min="0"
                  placeholder="0.00"
                  class="w-full h-9 px-3 text-xs font-num border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
              </div>

              <div>
                <label class="block text-[11px] font-medium text-[#6E6E73] mb-1">Precio Marcaje (Bs)</label>
                <input
                  v-model="form.precio_marcaje"
                  type="number"
                  step="0.01"
                  min="0"
                  placeholder="0.00"
                  class="w-full h-9 px-3 text-xs font-num border border-slate-200 rounded-xl focus:outline-none focus:border-[#0071E3]"
                />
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

            <!-- Archivos: Fotografía y/o Modelo 3D -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 pt-2 border-t border-slate-100">
              <div class="rounded-xl border border-slate-200 p-3 space-y-2">
                <div class="flex items-center justify-between">
                  <span class="text-[11px] font-semibold text-[#1D1D1F]">Fotografía / Portada</span>
                  <button
                    v-if="existingImagenUrl && !form.remove_imagen"
                    type="button"
                    @click="form.remove_imagen = true; imagenFile = null; localImagenPreview = null"
                    class="text-[10px] text-[#C9342C] hover:underline cursor-pointer"
                  >
                    Quitar actual
                  </button>
                </div>
                <input
                  type="file"
                  accept="image/*"
                  @change="onImagenSelected"
                  class="block w-full text-[11px] text-[#6E6E73] file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-slate-100 file:text-[#1D1D1F] hover:file:bg-slate-200"
                />
                <div v-if="localImagenPreview || (existingImagenUrl && !form.remove_imagen)" class="h-28 rounded-lg bg-slate-50 flex items-center justify-center overflow-hidden">
                  <img :src="localImagenPreview || existingImagenUrl" class="max-h-full max-w-full object-contain" />
                </div>
              </div>

              <div class="rounded-xl border border-slate-200 p-3 space-y-2">
                <div class="flex items-center justify-between">
                  <span class="text-[11px] font-semibold text-[#1D1D1F]">Modelo 3D (.glb)</span>
                  <button
                    v-if="existingModeloUrl && !form.remove_modelo_3d"
                    type="button"
                    @click="form.remove_modelo_3d = true; modeloFile = null; localModeloPreview = null"
                    class="text-[10px] text-[#C9342C] hover:underline cursor-pointer"
                  >
                    Quitar actual
                  </button>
                </div>
                <input
                  type="file"
                  accept=".glb,.gltf"
                  @change="onModeloSelected"
                  class="block w-full text-[11px] text-[#6E6E73] file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-medium file:bg-[#0071E3]/10 file:text-[#0071E3] hover:file:bg-[#0071E3]/20"
                />
                <div v-if="localModeloPreview || (existingModeloUrl && !form.remove_modelo_3d)" class="h-28 rounded-lg bg-gradient-to-b from-slate-50 to-blue-50/70 overflow-hidden">
                  <component
                    :is="'model-viewer'"
                    :src="localModeloPreview || existingModeloUrl"
                    camera-controls
                    auto-rotate
                    style="width: 100%; height: 100%;"
                  />
                </div>
                <p class="text-[10px] text-[#86868B]">Recomendado: .glb optimizado menor a 3 MB.</p>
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
const loading = ref(false);
const saving = ref(false);
const searchQuery = ref('');
const mesFilter = ref('TODOS');
const soloActivas = ref(false);

const preview3dItem = ref(null);
const showFormModal = ref(false);
const editingId = ref(null);
const existingImagenUrl = ref(null);
const existingModeloUrl = ref(null);
const imagenFile = ref(null);
const modeloFile = ref(null);
const localImagenPreview = ref(null);
const localModeloPreview = ref(null);

const form = ref({
  titulo: '',
  marca: '',
  categoria: '',
  descripcion: '',
  precio_lista: '',
  precio_marcaje: '',
  mes_campana: props.mesDefault,
  fecha_inicio: '',
  fecha_fin: '',
  destacado: false,
  orden: 0,
  is_active: true,
  remove_imagen: false,
  remove_modelo_3d: false,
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

const formatMoney = (val) => {
  const n = Number(val);
  if (Number.isNaN(n)) return '0.00';
  const [intPart, decPart] = n.toFixed(2).split('.');
  return `${intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ' ')}.${decPart}`;
};

const formatBytes = (bytes) => {
  if (!bytes || bytes <= 0) return '';
  if (bytes < 1024 * 1024) {
    return `${Math.round(bytes / 1024)} KB`;
  }
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
};

const loadModelViewerScript = () => {
  if (typeof window === 'undefined') return;
  if (window.customElements?.get('model-viewer')) return;
  if (document.getElementById('google-model-viewer-script')) return;

  const script = document.createElement('script');
  script.id = 'google-model-viewer-script';
  script.type = 'module';
  script.src = 'https://ajax.googleapis.com/ajax/libs/model-viewer/3.5.0/model-viewer.min.js';
  document.head.appendChild(script);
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

const resetForm = () => {
  editingId.value = null;
  existingImagenUrl.value = null;
  existingModeloUrl.value = null;
  imagenFile.value = null;
  modeloFile.value = null;
  if (localImagenPreview.value) URL.revokeObjectURL(localImagenPreview.value);
  if (localModeloPreview.value) URL.revokeObjectURL(localModeloPreview.value);
  localImagenPreview.value = null;
  localModeloPreview.value = null;
  form.value = {
    titulo: '',
    marca: '',
    categoria: '',
    descripcion: '',
    precio_lista: '',
    precio_marcaje: '',
    mes_campana: props.mesDefault,
    fecha_inicio: '',
    fecha_fin: '',
    destacado: false,
    orden: 0,
    is_active: true,
    remove_imagen: false,
    remove_modelo_3d: false,
  };
};

const openCreateModal = () => {
  resetForm();
  showFormModal.value = true;
};

const openEditModal = (item) => {
  resetForm();
  editingId.value = item.id;
  existingImagenUrl.value = item.imagen_url;
  existingModeloUrl.value = item.modelo_3d_url;
  form.value = {
    titulo: item.titulo || '',
    marca: item.marca || '',
    categoria: item.categoria || '',
    descripcion: item.descripcion || '',
    precio_lista: item.precio_lista !== null ? String(item.precio_lista) : '',
    precio_marcaje: item.precio_marcaje !== null ? String(item.precio_marcaje) : '',
    mes_campana: item.mes_campana || props.mesDefault,
    fecha_inicio: item.fecha_inicio || '',
    fecha_fin: item.fecha_fin || '',
    destacado: Boolean(item.destacado),
    orden: Number(item.orden || 0),
    is_active: Boolean(item.is_active),
    remove_imagen: false,
    remove_modelo_3d: false,
  };
  showFormModal.value = true;
};

const closeFormModal = () => {
  showFormModal.value = false;
  resetForm();
};

const onImagenSelected = (event) => {
  const file = event.target?.files?.[0] || null;
  imagenFile.value = file;
  form.value.remove_imagen = false;
  if (localImagenPreview.value) URL.revokeObjectURL(localImagenPreview.value);
  localImagenPreview.value = file ? URL.createObjectURL(file) : null;
};

const onModeloSelected = (event) => {
  const file = event.target?.files?.[0] || null;
  modeloFile.value = file;
  form.value.remove_modelo_3d = false;
  if (localModeloPreview.value) URL.revokeObjectURL(localModeloPreview.value);
  localModeloPreview.value = file ? URL.createObjectURL(file) : null;
};

const open3dPreview = (item) => {
  preview3dItem.value = item;
};

const submitForm = async () => {
  saving.value = true;
  try {
    const fd = new FormData();
    fd.append('titulo', form.value.titulo);
    if (form.value.marca) fd.append('marca', form.value.marca);
    if (form.value.categoria) fd.append('categoria', form.value.categoria);
    if (form.value.descripcion) fd.append('descripcion', form.value.descripcion);
    if (form.value.precio_lista !== '') fd.append('precio_lista', String(form.value.precio_lista));
    if (form.value.precio_marcaje !== '') fd.append('precio_marcaje', String(form.value.precio_marcaje));
    fd.append('mes_campana', form.value.mes_campana);
    if (form.value.fecha_inicio) fd.append('fecha_inicio', form.value.fecha_inicio);
    if (form.value.fecha_fin) fd.append('fecha_fin', form.value.fecha_fin);
    fd.append('destacado', form.value.destacado ? '1' : '0');
    fd.append('orden', String(form.value.orden || 0));
    fd.append('is_active', form.value.is_active ? '1' : '0');

    if (imagenFile.value) fd.append('imagen', imagenFile.value);
    if (modeloFile.value) fd.append('modelo_3d', modeloFile.value);
    if (editingId.value) {
      fd.append('remove_imagen', form.value.remove_imagen ? '1' : '0');
      fd.append('remove_modelo_3d', form.value.remove_modelo_3d ? '1' : '0');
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
  if (!confirm(`¿Eliminar la innovación "${item.titulo}"? Se borrarán también sus archivos.`)) {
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
  loadModelViewerScript();
  fetchData();
});
</script>
