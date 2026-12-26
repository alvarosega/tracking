<template>
  <SupervisorLayout>
    <div class="space-y-4 sm:space-y-6">
      <!-- Navegación Unificada: Horarios / Días / Módulos -->
      <div class="flex items-center justify-between">
        <SubNavTabs :tabs="jornadasHorariosModulosTabs" currentTab="horarios" />
      </div>

      <!-- Header Superior -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-xl font-semibold tracking-tight text-[#1D1D1F]">Matriz de Horarios</h1>
          <p class="text-xs text-[#6E6E73] mt-0.5">Configuración automática de días laborables y rangos horarios por ruta.</p>
        </div>
      </div>

      <!-- Toast Feedback -->
      <div
        v-if="toast.show"
        class="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-[8px] shadow-sm text-xs font-medium flex items-center gap-2 border transition-all"
        :class="toast.isError ? 'bg-[#FDF0EF] text-[#C9342C] border-[#F5C2C0]' : 'bg-[#EBF9EF] text-[#248A3D] border-[#BDE8C7]'"
      >
        <span>{{ toast.message }}</span>
      </div>

      <!-- MATRIZ DE HORARIOS -->
      <div class="space-y-4">
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
          <div class="relative w-full sm:w-64">
            <svg class="w-4 h-4 absolute left-2.5 top-1/2 -translate-y-1/2 text-[#86868B]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
              <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
            </svg>
            <input
              v-model="searchQuery"
              type="text"
              placeholder="Filtrar por ruta..."
              class="w-full h-8 pl-8 pr-3 text-xs bg-white border border-[#E5E5EA] rounded-[6px] text-[#1D1D1F] focus:outline-none focus:border-[#1D1D1F]"
            />
          </div>

          <button
            @click="fetchData"
            :disabled="loading"
            class="h-8 px-3 bg-white border border-[#E5E5EA] hover:bg-[#F2F2F7] text-xs font-medium rounded-[6px] text-[#1D1D1F] inline-flex items-center justify-center transition-colors shrink-0"
          >
            <svg class="w-3.5 h-3.5 mr-1.5 text-[#6E6E73]" :class="{ 'animate-spin': loading }" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
              <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
            </svg>
            Recargar
          </button>
        </div>

        <div class="bg-white border border-[#E5E5EA] rounded-[10px] overflow-hidden shadow-xs">
          <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-[#FBFBFD] border-b border-[#E5E5EA] text-[11px] font-semibold text-[#6E6E73] uppercase tracking-wider">
                  <th class="py-2.5 px-4 w-32">Ruta</th>
                  <th v-for="d in diasSemana" :key="d.id" class="py-2.5 px-3 text-center">
                    {{ d.name }}
                  </th>
                  <th class="py-2.5 px-4 text-right w-24">Acción</th>
                </tr>
              </thead>
              <tbody v-if="loading" class="divide-y divide-[#E5E5EA]">
                <tr v-for="n in 5" :key="n" class="animate-pulse">
                  <td class="py-3 px-4"><div class="h-4 bg-[#EFEFF4] rounded w-20"></div></td>
                  <td v-for="i in 7" :key="i" class="py-3 px-3 text-center"><div class="h-6 bg-[#EFEFF4] rounded w-20 mx-auto"></div></td>
                  <td class="py-3 px-4 text-right"><div class="h-4 bg-[#EFEFF4] rounded w-12 ml-auto"></div></td>
                </tr>
              </tbody>
              <tbody v-else class="divide-y divide-[#E5E5EA] text-xs">
                <tr v-for="item in filteredRoutes" :key="item.route" class="hover:bg-[#F9F9FB] transition-colors">
                  <td class="py-2.5 px-4 whitespace-nowrap">
                    <div class="font-semibold text-[#1D1D1F] font-mono tracking-tight">{{ item.route }}</div>
                    <div v-if="item.vendedor" class="text-[10px] text-[#6E6E73] font-sans font-normal truncate max-w-[150px]" :title="item.vendedor">
                      {{ item.vendedor }}
                    </div>
                  </td>
                  <td v-for="d in diasSemana" :key="d.id" class="py-2 px-2 text-center">
                    <div
                      v-if="item.days[d.id]"
                      class="inline-flex flex-col items-center justify-center p-1.5 rounded-[6px] border text-[11px] font-mono tabular-nums leading-none"
                      :class="item.days[d.id].is_working_day ? 'bg-white border-[#E5E5EA]' : 'bg-[#F2F2F7]/50 border-transparent text-[#86868B]'"
                    >
                      <template v-if="item.days[d.id].is_working_day">
                        <span>{{ item.days[d.id].start_time }}-{{ item.days[d.id].end_time }}</span>
                      </template>
                      <template v-else>
                        <span class="text-[10px] uppercase font-sans text-[#86868B]">Descanso</span>
                      </template>
                    </div>
                  </td>
                  <td class="py-3 px-4 text-right">
                    <button
                      @click="openEditModal(item)"
                      class="px-2.5 py-1 text-[11px] font-medium bg-[#F2F2F7] hover:bg-[#E5E5EA] text-[#1D1D1F] rounded-[5px] transition-colors"
                    >
                      Ajustar
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- MODAL DE EDICIÓN DE HORARIOS -->
      <div v-if="editingRoute" class="fixed inset-0 z-50 bg-black/30 backdrop-blur-xs flex items-center justify-center p-4">
        <div class="bg-white rounded-[10px] border border-[#E5E5EA] max-w-xl w-full overflow-hidden shadow-lg animate-in fade-in zoom-in-95 duration-150">
          <div class="px-5 py-4 border-b border-[#E5E5EA] flex items-center justify-between">
            <div>
              <h2 class="text-sm font-semibold text-[#1D1D1F]">Ajustar Horario: {{ editingRoute.route }}</h2>
              <p class="text-[11px] text-[#6E6E73]">Modifica turnos y días laborables.</p>
            </div>
            <button @click="editingRoute = null" class="text-[#86868B] hover:text-[#1D1D1F]">
              <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>

          <div class="p-5 space-y-2.5 max-h-[70vh] overflow-y-auto">
            <div
              v-for="d in diasSemana"
              :key="d.id"
              class="p-2.5 rounded-[8px] border border-[#E5E5EA] flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs"
              :class="modalDays[d.id].is_working_day ? 'bg-white' : 'bg-[#F9F9FB]'"
            >
              <div class="flex items-center gap-3 w-full sm:w-28">
                <input
                  type="checkbox"
                  v-model="modalDays[d.id].is_working_day"
                  :id="'d-' + d.id"
                  class="rounded border-[#C7C7CC] text-[#1D1D1F] focus:ring-0 w-3.5 h-3.5"
                />
                <label :for="'d-' + d.id" class="font-medium text-[#1D1D1F] cursor-pointer">{{ d.name }}</label>
              </div>

              <div class="flex items-center gap-2 flex-wrap">
                <div class="flex items-center gap-1.5">
                  <span class="text-[10px] text-[#86868B] uppercase">Ingreso</span>
                  <input
                    type="time"
                    v-model="modalDays[d.id].start_time"
                    :disabled="!modalDays[d.id].is_working_day"
                    class="h-7 px-2 border border-[#E5E5EA] rounded-[4px] text-xs font-mono tabular-nums disabled:bg-[#EFEFF4]"
                  />
                </div>
                <div class="flex items-center gap-1.5">
                  <span class="text-[10px] text-[#86868B] uppercase">Salida</span>
                  <input
                    type="time"
                    v-model="modalDays[d.id].end_time"
                    :disabled="!modalDays[d.id].is_working_day"
                    class="h-7 px-2 border border-[#E5E5EA] rounded-[4px] text-xs font-mono tabular-nums disabled:bg-[#EFEFF4]"
                  />
                </div>
              </div>
            </div>
          </div>

          <div class="px-5 py-3 border-t border-[#E5E5EA] bg-[#FBFBFD] flex items-center justify-end gap-2">
            <button @click="editingRoute = null" class="h-8 px-3.5 text-xs font-medium text-[#6E6E73] hover:text-[#1D1D1F]">Cancelar</button>
            <button
              @click="saveScheduleChanges"
              :disabled="saving"
              class="h-8 px-4 bg-[#1D1D1F] hover:bg-[#2C2C2E] text-white text-xs font-medium rounded-[6px] inline-flex items-center"
            >
              <svg v-if="saving" class="w-3 h-3 mr-1.5 animate-spin" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992" />
              </svg>
              Guardar Cambios
            </button>
          </div>
        </div>
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue';
import SubNavTabs from '@/Components/UI/SubNavTabs.vue';
import { jornadasHorariosModulosTabs } from '@/Config/navigation';
import axios from 'axios';

const diasSemana = [
  { id: 1, name: 'Lunes' },
  { id: 2, name: 'Martes' },
  { id: 3, name: 'Miércoles' },
  { id: 4, name: 'Jueves' },
  { id: 5, name: 'Viernes' },
  { id: 6, name: 'Sábado' },
  { id: 7, name: 'Domingo' },
];

const routes = ref([]);
const loading = ref(false);
const saving = ref(false);
const searchQuery = ref('');
const editingRoute = ref(null);
const modalDays = ref({});

const toast = ref({ show: false, message: '', isError: false });
const showToast = (message, isError = false) => {
  toast.value = { show: true, message, isError };
  setTimeout(() => (toast.value.show = false), 3500);
};

const fetchData = async () => {
  loading.value = true;
  try {
    const res = await axios.post('/supervisor/horarios/data');
    routes.value = res.data;
  } catch (e) {
    showToast('Error al cargar la matriz de horarios.', true);
  } finally {
    loading.value = false;
  }
};

const filteredRoutes = computed(() => {
  if (!searchQuery.value) return routes.value;
  const q = searchQuery.value.toLowerCase().trim();
  return routes.value.filter((r) =>
    r.route.toLowerCase().includes(q) ||
    (r.vendedor && r.vendedor.toLowerCase().includes(q)) ||
    (r.canal && r.canal.toLowerCase().includes(q))
  );
});

const openEditModal = (routeItem) => {
  editingRoute.value = routeItem;
  const cloned = {};
  for (let i = 1; i <= 7; i++) {
    cloned[i] = {
      day_of_week: i,
      is_working_day: routeItem.days[i].is_working_day,
      start_time: routeItem.days[i].start_time,
      end_time: routeItem.days[i].end_time,
    };
  }
  modalDays.value = cloned;
};

const saveScheduleChanges = async () => {
  saving.value = true;
  try {
    for (let day = 1; day <= 7; day++) {
      const isWorking = Boolean(modalDays.value[day].is_working_day);
      const rawStart = modalDays.value[day].start_time;
      const rawEnd = modalDays.value[day].end_time;

      const payload = {
        route: editingRoute.value.route,
        day_of_week: day,
        start_time: rawStart ? String(rawStart).slice(0, 5) : (isWorking ? '07:20' : '00:00'),
        end_time: rawEnd ? String(rawEnd).slice(0, 5) : (isWorking ? (day === 6 ? '15:00' : '19:00') : '00:00'),
        is_working_day: isWorking,
      };
      await axios.post('/supervisor/horarios/update', payload);
    }
    editingRoute.value.days = JSON.parse(JSON.stringify(modalDays.value));
    showToast(`Horarios actualizados para ${editingRoute.value.route}`);
    editingRoute.value = null;
  } catch (e) {
    console.error('Error al actualizar horarios:', e);
    const msg = e?.response?.data?.message || 'Error al actualizar los horarios.';
    showToast(msg, true);
  } finally {
    saving.value = false;
  }
};

onMounted(() => {
  fetchData();
});
</script>
