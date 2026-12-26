<template>
  <Head title="Login" />
  <div class="min-h-screen flex flex-col items-center justify-center px-4 py-8 text-[#1D1D1F] font-sans antialiased selection:bg-[#0071E3]/15 selection:text-[#0071E3]">
    <div class="w-full max-w-[340px] apple-glass-card rounded-3xl p-7 sm:p-8">

      <!-- Identificador limpio -->
      <div class="flex flex-col items-center text-center mb-6">
        <div class="w-12 h-12 rounded-2xl bg-white/80 border border-white shadow-[0_6px_18px_-4px_rgba(0,113,227,0.18)] flex items-center justify-center text-[#0071E3] mb-3.5">
          <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z" />
          </svg>
        </div>
        <h1 class="text-lg font-semibold tracking-tight text-[#1D1D1F]">Iniciar sesión</h1>
        <p class="text-xs text-[#6E6E73] mt-0.5">Ingresa tus credenciales de acceso</p>
      </div>

      <!-- Mensaje flash (ej. cuenta inactiva o sesión cerrada) -->
      <div
        v-if="flashError"
        class="mb-4 rounded-xl bg-[#FDF0EF]/90 border border-[#C9342C]/20 px-3.5 py-2.5 text-xs text-[#C9342C] text-center"
      >
        {{ flashError }}
      </div>

      <!-- Formulario -->
      <form @submit.prevent="submit" class="space-y-3.5">

        <!-- Usuario -->
        <div>
          <label for="username" class="block text-[11px] font-medium text-[#6E6E73] mb-1.5 pl-0.5">
            Usuario
          </label>
          <input
            id="username"
            v-model="form.username"
            type="text"
            required
            autocomplete="username"
            autofocus
            placeholder="Ingresa tu usuario"
            :disabled="form.processing"
            class="w-full h-11 px-3.5 bg-white/75 hover:bg-white/90 focus:bg-white border border-slate-200/80 focus:border-[#0071E3] focus:ring-2 focus:ring-[#0071E3]/15 rounded-xl text-sm text-[#1D1D1F] placeholder:text-[#86868B] transition-all outline-none"
          />
        </div>

        <!-- Contraseña -->
        <div>
          <label for="password" class="block text-[11px] font-medium text-[#6E6E73] mb-1.5 pl-0.5">
            Contraseña
          </label>
          <div class="relative">
            <input
              id="password"
              v-model="form.password"
              :type="showPassword ? 'text' : 'password'"
              required
              autocomplete="current-password"
              placeholder="••••••••"
              :disabled="form.processing"
              class="w-full h-11 pl-3.5 pr-10 bg-white/75 hover:bg-white/90 focus:bg-white border border-slate-200/80 focus:border-[#0071E3] focus:ring-2 focus:ring-[#0071E3]/15 rounded-xl text-sm text-[#1D1D1F] placeholder:text-[#86868B] transition-all outline-none"
            />
            <button
              type="button"
              @click="showPassword = !showPassword"
              class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#86868B] hover:text-[#1D1D1F] transition-colors p-1.5 rounded-lg"
              tabindex="-1"
              aria-label="Mostrar contraseña"
            >
              <svg v-if="!showPassword" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
              </svg>
              <svg v-else class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88" />
              </svg>
            </button>
          </div>
        </div>

        <!-- Errores de validación o límite de intentos -->
        <div
          v-if="errorMessage"
          class="rounded-xl bg-[#FDF0EF]/90 border border-[#C9342C]/20 px-3 py-2 text-[#C9342C] text-xs text-center"
        >
          {{ errorMessage }}
        </div>

        <!-- Botón de Envío -->
        <button
          type="submit"
          :disabled="form.processing"
          aria-label="Entrar"
          class="w-full h-11 mt-2 bg-[#0071E3] hover:bg-[#0062C4] active:scale-[0.99] text-white text-sm font-medium rounded-xl transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer shadow-[0_8px_20px_-6px_rgba(0,113,227,0.45)]"
        >
          <svg
            v-if="form.processing"
            class="animate-spin h-4 w-4 text-white"
            fill="none"
            viewBox="0 0 24 24"
          >
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
          </svg>
          <span v-else>Ingresar</span>
        </button>
      </form>

    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';

const page = usePage();
const showPassword = ref(false);
const rateLimitError = ref('');

const form = useForm({
  username: '',
  password: '',
});

const flashError = computed(() => page.props.flash?.error || '');

const errorMessage = computed(() => {
  return rateLimitError.value || form.errors.username || form.errors.password || '';
});

const submit = () => {
  rateLimitError.value = '';
  form.post('/login', {
    onFinish: () => form.reset('password'),
    onError: () => {
      rateLimitError.value = '';
    },
  });
};

let removeInvalidListener = null;

onMounted(() => {
  removeInvalidListener = router.on('invalid', (event) => {
    const status = event.detail?.response?.status;
    if (status === 429) {
      event.preventDefault();
      rateLimitError.value = 'Demasiados intentos fallidos. Espera un minuto antes de volver a intentarlo.';
    }
  });
});

onUnmounted(() => {
  if (typeof removeInvalidListener === 'function') {
    removeInvalidListener();
  }
});
</script>
