<template>
  <SupervisorLayout title="Panel General">
    <div class="space-y-4 max-w-7xl mx-auto pb-12 font-sans">
      <!-- Fila Superior Bento: Bienvenida + Contexto Temporal -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5 sm:gap-4">
        <div class="lg:col-span-8 apple-glass-card rounded-[22px] p-5 sm:p-6 relative overflow-hidden flex flex-col justify-between">
          <div class="pointer-events-none absolute -top-16 -right-12 w-56 h-56 rounded-full bg-sky-300/25 blur-3xl"></div>
          <div class="relative z-10">
            <div class="flex flex-wrap items-center gap-2 mb-2.5">
              <span class="inline-flex items-center gap-1.5 text-[10px] font-mono font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-[#0071E3]/10 text-[#0071E3] border border-[#0071E3]/20">
                <span class="w-1.5 h-1.5 rounded-full bg-[#0071E3]"></span>
                Sistema Central
              </span>
              <span class="text-[10.5px] font-mono text-[#6E6E73] px-2.5 py-0.5 rounded-full bg-white/60 border border-white/80">
                {{ operationModules.length }} módulos · {{ totalSubmodules }} accesos
              </span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-[#1D1D1F]">
              Panel de Control & Supervisión
            </h1>
            <p class="text-xs sm:text-[13px] text-[#6E6E73] mt-1 leading-relaxed">
              Sesión activa: <span class="font-semibold text-[#1D1D1F]">{{ $page.props.auth?.user?.username || 'Supervisor' }}</span> · Operación comercial y monitoreo territorial en tiempo real.
            </p>
          </div>
        </div>

        <div class="lg:col-span-4 apple-glass-card rounded-[22px] p-5 sm:p-6 relative overflow-hidden flex flex-col justify-between">
          <div class="pointer-events-none absolute -bottom-12 -right-10 w-40 h-40 rounded-full bg-blue-300/25 blur-2xl"></div>
          <div class="relative z-10 flex items-center justify-between">
            <span class="text-[10px] font-mono font-bold uppercase tracking-wider text-[#6E6E73]">
              Jornada Actual
            </span>
            <span class="inline-flex items-center gap-1.5 text-[10px] font-mono font-semibold text-emerald-700 bg-emerald-500/10 border border-emerald-500/20 px-2 py-0.5 rounded-full">
              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
              En línea
            </span>
          </div>
          <div class="relative z-10 mt-3">
            <div class="text-2xl sm:text-3xl font-bold tracking-tight text-[#1D1D1F] font-num">
              {{ contexto.hora }}
            </div>
            <div class="text-xs font-medium text-[#6E6E73] mt-0.5 capitalize">
              {{ contexto.dia_semana }}, {{ contexto.fecha }}
            </div>
          </div>
        </div>
      </div>

      <!-- Bento Grid de Módulos y Accesos Directos a Submódulos -->
      <div class="grid grid-cols-1 md:grid-cols-6 lg:grid-cols-12 gap-3.5 sm:gap-4">
        <div
          v-for="(module, idx) in operationModules"
          :key="module.id"
          :class="getBentoSpanClass(module, idx)"
          class="group apple-glass-card hover:border-[#0071E3]/45 rounded-[22px] p-4 sm:p-5 transition-all duration-200 hover:-translate-y-0.5 flex flex-col justify-between relative overflow-hidden"
        >
          <!-- Destello sutil superior derecho dentro de la tarjeta Bento -->
          <div
            class="pointer-events-none absolute -top-12 -right-12 w-36 h-36 rounded-full blur-2xl transition-opacity duration-300 opacity-50 group-hover:opacity-90"
            :class="isFeaturedModule(module) ? 'bg-sky-300/30' : 'bg-blue-200/25'"
          ></div>

          <div class="relative z-10">
            <!-- Cabecera clickeable al módulo principal -->
            <Link :href="getRoute(module)" class="block">
              <div class="flex items-start justify-between gap-3 mb-3">
                <div class="flex items-center gap-3 min-w-0">
                  <div
                    class="rounded-[14px] bg-[#0071E3]/10 text-[#0071E3] flex items-center justify-center shrink-0 group-hover:bg-[#0071E3] group-hover:text-white transition-all shadow-2xs"
                    :class="isFeaturedModule(module) ? 'w-11 h-11' : 'w-9.5 h-9.5'"
                  >
                    <!-- Auditoría / Saneamiento / Ruteo -->
                    <svg v-if="module.id === 'auditoria' || module.id === 'saneamiento' || module.id === 'ruteo'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z" />
                    </svg>
                    <!-- Avance -->
                    <svg v-else-if="module.id === 'avance'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18L9 11.25l4.306 4.307a11.95 11.95 0 015.814-5.519l2.74-1.22m0 0l-5.94-2.28m5.94 2.28l-2.28 5.941" />
                    </svg>
                    <!-- NEXO -->
                    <svg v-else-if="module.id === 'nexo'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
                    </svg>
                    <!-- Preventas -->
                    <svg v-else-if="module.id === 'preventas'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 002.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 00-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 00.75-.75 2.25 2.25 0 00-.1-.664m-5.8 0A2.251 2.251 0 0113.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25z" />
                    </svg>
                    <!-- Tracking / Visitas -->
                    <svg v-else-if="module.id === 'tracking' || module.id === 'visitas'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0zM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
                    </svg>
                    <!-- Altas & Ediciones -->
                    <svg v-else-if="module.id === 'altas-ediciones'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M19 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 11-6.75 0 3.375 3.375 0 016.75 0zM4 19.235v-.11a6.375 6.375 0 0112.75 0v.109A12.318 12.318 0 0110.374 21c-2.331 0-4.512-.645-6.374-1.765z" />
                    </svg>
                    <!-- Jornadas / Horarios / Módulos -->
                    <svg v-else-if="module.id === 'jornadas' || module.id === 'horarios' || module.id === 'modulos'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <!-- Ingesta -->
                    <svg v-else-if="module.id === 'ingesta'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                    </svg>
                    <!-- Permisos / Admin -->
                    <svg v-else-if="module.id === 'admin-permisos'" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
                    </svg>
                    <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                    </svg>
                  </div>

                  <div class="min-w-0">
                    <h3
                      class="font-bold text-[#1D1D1F] tracking-tight group-hover:text-[#0071E3] transition-colors truncate"
                      :class="isFeaturedModule(module) ? 'text-[15px]' : 'text-sm'"
                    >
                      {{ module.name }}
                    </h3>
                    <p class="text-[11.5px] text-[#6E6E73] mt-0.5 leading-snug line-clamp-2">
                      {{ module.description }}
                    </p>
                  </div>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                  <span
                    v-if="module.badge"
                    class="text-[9.5px] font-mono font-bold px-2 py-0.5 rounded-full bg-white/70 text-[#1D1D1F] border border-white/90 group-hover:bg-[#0071E3]/10 group-hover:text-[#0071E3] group-hover:border-[#0071E3]/25 transition-colors"
                  >
                    {{ module.badge }}
                  </span>
                  <span class="w-7 h-7 rounded-full bg-white/60 border border-white/85 flex items-center justify-center text-[#6E6E73] group-hover:bg-[#0071E3] group-hover:text-white group-hover:border-[#0071E3] transition-all text-xs font-bold">
                    &rarr;
                  </span>
                </div>
              </div>
            </Link>

            <!-- Accesos directos a Submódulos dentro de la celda Bento -->
            <div
              v-if="getVisibleSubmodules(module).length > 0"
              class="mt-3 pt-3 border-t border-black/[0.05] flex flex-wrap gap-1.5"
            >
              <Link
                v-for="sub in getVisibleSubmodules(module)"
                :key="sub.id || sub.route"
                :href="getSubRoute(sub)"
                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[10px] text-[11px] font-medium text-[#1D1D1F] bg-white/55 hover:bg-[#0071E3] hover:text-white border border-white/85 hover:border-[#0071E3] transition-all shadow-2xs"
              >
                <span class="w-1 h-1 rounded-full bg-[#0071E3] opacity-70"></span>
                <span>{{ sub.name }}</span>
              </Link>
            </div>
          </div>

          <!-- Pie compacto Bento -->
          <div class="relative z-10 mt-3.5 pt-2.5 border-t border-black/[0.04] flex items-center justify-between text-[11px]">
            <Link
              :href="getRoute(module)"
              class="font-semibold text-[#0071E3] hover:underline inline-flex items-center gap-1"
            >
              <span>Abrir módulo</span>
            </Link>
            <span class="font-mono text-[10px] text-[#86868B]">
              {{ getVisibleSubmodules(module).length > 0 ? `${getVisibleSubmodules(module).length} submódulos` : 'Acceso directo' }}
            </span>
          </div>
        </div>
      </div>
    </div>
  </SupervisorLayout>
</template>

<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import SupervisorLayout from '@/Layouts/SupervisorLayout.vue';
import { navigationConfig } from '@/Config/navigation';

defineProps({
  contexto: {
    type: Object,
    required: true,
  },
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user);
const isSuperAdmin = computed(() => !!authUser.value?.is_superadmin);
const perms = computed(() => authUser.value?.permissions);

function isSubmoduleAllowed(module, sub) {
  if (isSuperAdmin.value) return true;
  if (!perms.value) return false;
  if (perms.value.is_all_allowed) return true;
  const parentMod = sub.module || module.id;
  return perms.value.modules?.[parentMod] === true && perms.value.submodules?.[`${parentMod}.${sub.id}`] === true;
}

function getVisibleSubmodules(module) {
  if (!module.submodules || module.submodules.length === 0) return [];
  return module.submodules.filter(sub => isSubmoduleAllowed(module, sub));
}

function isModuleAllowed(item) {
  if (item.superAdminOnly) {
    return isSuperAdmin.value;
  }
  if (isSuperAdmin.value) return true;
  if (!perms.value) return false;
  if (perms.value.is_all_allowed) return true;

  const requiredModules = item.permissionModules || [item.id];
  const hasAnyMod = requiredModules.some(m => perms.value.modules && perms.value.modules[m] === true);
  if (!hasAnyMod) return false;

  if (item.submodules && item.submodules.length > 0) {
    return getVisibleSubmodules(item).length > 0;
  }
  return true;
}

const operationModules = computed(() => {
  return navigationConfig.mainMenu.filter(m => m.id !== 'inicio' && isModuleAllowed(m));
});

const totalSubmodules = computed(() => {
  return operationModules.value.reduce((acc, mod) => {
    const subs = getVisibleSubmodules(mod).length;
    return acc + (subs > 0 ? subs : 1);
  }, 0);
});

function isFeaturedModule(module) {
  return getVisibleSubmodules(module).length >= 5;
}

function getBentoSpanClass(module) {
  const subsCount = getVisibleSubmodules(module).length;
  if (subsCount >= 5) {
    return 'md:col-span-6 lg:col-span-6';
  }
  return 'md:col-span-3 lg:col-span-4';
}

const getSubRoute = (sub) => {
  try {
    return route(sub.route);
  } catch {
    return `/${sub.route.replace(/\./g, '/')}`;
  }
};

const getRoute = (module) => {
  const visibleSubs = getVisibleSubmodules(module);
  if (visibleSubs.length > 0) {
    return getSubRoute(visibleSubs[0]);
  }
  try {
    return route(module.route);
  } catch {
    return `/${module.route.replace(/\./g, '/')}`;
  }
};
</script>
