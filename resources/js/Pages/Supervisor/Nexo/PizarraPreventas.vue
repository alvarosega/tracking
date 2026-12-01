<template>
  <Cumplimiento
    :catalogo_rutas="catalogo_rutas"
    :canales="canales"
    :meses="meses"
    :fecha_inicio_default="fecha_inicio_default"
    :fecha_corte_default="fecha_corte_default"
    :mes_default="mes_default"
    :dias_calendario="dias_calendario"
    modo-fijo="pizarra_unilever"
    titulo-pagina="NEXO > Pizarra de Preventas"
    api-base="/supervisor/nexo"
  />
</template>

<script setup>
import Cumplimiento from '@/Pages/Supervisor/Avance/Cumplimiento.vue'

defineProps({
  catalogo_rutas: { type: Array, default: () => [] },
  canales: { type: Array, default: () => [] },
  meses: { type: Array, default: () => [] },
  fecha_inicio_default: { type: String, default: '' },
  fecha_corte_default: { type: String, default: '' },
  mes_default: { type: String, default: '' },
  dias_calendario: { type: Object, default: () => ({}) }
})
</script>
