<template>
  <Teleport to="body">
    <div
      v-if="visible"
      class="fixed inset-0 z-[99999] bg-slate-900/45 backdrop-blur-sm flex items-center justify-center p-3 sm:p-5 animate-fadeIn font-sans"
      @click="$emit('close')"
    >
      <div
        class="bg-white/95 backdrop-blur-2xl rounded-[18px] overflow-hidden max-w-2xl w-full shadow-[0_24px_64px_-12px_rgba(15,23,42,0.28)] border border-white/80 flex flex-col max-h-[90vh]"
        @click.stop
      >
        <!-- Encabezado Modal (Apple Glass Claro) -->
        <div class="px-5 py-3.5 bg-[#F8F8FA]/90 border-b border-black/[0.08] flex items-center justify-between shrink-0">
          <div class="min-w-0 pr-3">
            <div class="flex items-center gap-2">
              <span class="text-[10.5px] font-mono font-bold bg-[#0071E3]/10 text-[#0071E3] border border-[#0071E3]/20 px-2 py-0.5 rounded-[7px] shrink-0">
                ID {{ clienteId }}
              </span>
              <h3 class="text-sm font-bold truncate text-[#1D1D1F]">{{ clienteNombre || 'Cliente' }}</h3>
            </div>
            <p v-if="ruta" class="text-[11px] text-[#6E6E73] font-mono mt-0.5 truncate">
              Ruta: <span class="font-semibold text-[#1D1D1F]">{{ ruta }}</span>
            </p>
          </div>
          <button
            type="button"
            @click="$emit('close')"
            class="w-7 h-7 rounded-[9px] apple-control-pill text-[#6E6E73] hover:text-[#1D1D1F] flex items-center justify-center transition-colors cursor-pointer shrink-0 font-bold text-xs"
            aria-label="Cerrar modal"
          >
            ✕
          </button>
        </div>

        <!-- Cuerpo del Modal -->
        <div class="p-4 sm:p-5 overflow-y-auto custom-scroll flex-1 min-h-[220px] bg-[#F5F5F7]/60">
          <!-- Estado de Carga -->
          <div v-if="cargando" class="flex flex-col items-center justify-center py-12 text-[#6E6E73]">
            <span class="w-7 h-7 border-3 border-[#0071E3] border-t-transparent rounded-full animate-spin mb-3"></span>
            <p class="text-xs font-medium">Cargando evidencias fotográficas...</p>
          </div>

          <!-- Sin Fotos -->
          <div v-else-if="fotos.length === 0" class="flex flex-col items-center justify-center py-12 text-center">
            <div class="w-12 h-12 rounded-[14px] bg-white border border-black/[0.06] shadow-2xs flex items-center justify-center text-[#86868B] mb-2.5">
              <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316zM16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0z" />
              </svg>
            </div>
            <p class="text-xs font-bold text-[#1D1D1F]">No hay fotografías registradas</p>
            <p class="text-[11px] text-[#6E6E73] mt-0.5 max-w-xs">El preventista no capturó evidencia fotográfica en las visitas de este cliente.</p>
          </div>

          <!-- Galería Fotográfica -->
          <div v-else class="space-y-3.5">
            <div
              v-for="foto in fotos"
              :key="foto.id"
              class="border border-black/[0.08] rounded-[14px] overflow-hidden bg-white shadow-2xs"
            >
              <div class="px-3 py-2 flex flex-wrap items-center justify-between gap-1.5 bg-[#F8F8FA] border-b border-black/[0.06] text-[11px]">
                <div class="flex items-center gap-2 font-mono">
                  <span class="font-bold text-[#1D1D1F]">
                    {{ foto.fecha && foto.fecha !== '-' ? `${foto.fecha} ${foto.hora || ''}`.trim() : (foto.visited_at || 'Fecha N/D') }}
                  </span>
                  <span v-if="foto.vendedor && foto.vendedor !== 'Sin asignar'" class="text-[10px] font-sans text-[#6E6E73]">
                    · {{ foto.vendedor }}
                  </span>
                </div>
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span
                    v-if="foto.activity_type"
                    class="px-2 py-0.5 rounded-[6px] font-mono font-bold text-[10px] border"
                    :class="foto.activity_type === 'HISTORICO'
                      ? 'bg-[#EFEFF4] text-[#6E6E73] border-black/[0.08]'
                      : 'bg-[#0071E3]/10 text-[#0071E3] border-[#0071E3]/20'"
                  >
                    {{ foto.activity_type }}
                  </span>
                  <span
                    class="px-2 py-0.5 rounded-[6px] font-mono font-bold text-[10px] border"
                    :class="foto.status === 'PREVENTA'
                      ? 'bg-[#EBF9EF] text-[#248A3D] border-[#248A3D]/20'
                      : 'bg-[#FFF5E5] text-[#B25E00] border-[#B25E00]/20'"
                  >
                    {{ foto.status || 'VISITADO' }}
                  </span>
                </div>
              </div>
              <div class="relative bg-[#1D1D1F] flex items-center justify-center min-h-[200px] max-h-[420px] overflow-hidden">
                <img
                  :src="foto.photo_url || foto.url"
                  :alt="clienteNombre || 'Foto visita'"
                  class="w-full h-auto max-h-[420px] object-contain hover:scale-[1.02] transition-transform duration-200"
                  loading="lazy"
                />
              </div>
              <div v-if="foto.comments && foto.comments !== 'Sin comentarios'" class="px-3 py-2 bg-white text-xs text-[#6E6E73] border-t border-black/[0.06]">
                <span class="font-bold text-[#1D1D1F]">Comentario:</span> {{ foto.comments }}
              </div>
            </div>
          </div>
        </div>

        <!-- Footer -->
        <div class="px-5 py-3 bg-[#F8F8FA] border-t border-black/[0.08] flex items-center justify-between shrink-0">
          <span class="text-[11px] font-mono text-[#6E6E73]">
            {{ fotos.length }} {{ fotos.length === 1 ? 'evidencia' : 'evidencias' }}
          </span>
          <button
            type="button"
            @click="$emit('close')"
            class="px-3.5 py-1.5 rounded-[10px] apple-control-pill text-[#1D1D1F] hover:text-[#0071E3] text-xs font-semibold transition-colors cursor-pointer"
          >
            Cerrar
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, watch } from 'vue'
import axios from 'axios'

const props = defineProps({
  visible: {
    type: Boolean,
    default: false,
  },
  clienteId: {
    type: [Number, String],
    default: null,
  },
  clienteNombre: {
    type: String,
    default: '',
  },
  ruta: {
    type: String,
    default: '',
  },
})

defineEmits(['close'])

const cargando = ref(false)
const fotos = ref([])

watch(
  () => [props.visible, props.clienteId],
  async ([isVisible, cId]) => {
    if (isVisible && cId) {
      cargando.value = true
      fotos.value = []
      try {
        const { data } = await axios.get(route('supervisor.saneamiento.clientes.fotos'), {
          params: { cliente_id: cId }
        })
        fotos.value = data?.fotos || []
      } catch (err) {
        console.error('Error al cargar fotos del cliente:', err)
        fotos.value = []
      } finally {
        cargando.value = false
      }
    }
  },
  { immediate: true }
)
</script>

