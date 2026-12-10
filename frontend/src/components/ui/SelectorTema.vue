<template>
  <div class="ui-tema" role="radiogroup" aria-label="Tema de la interfaz">
    <button
      v-for="o in OPCIONES_TEMA"
      :key="o.valor"
      type="button"
      role="radio"
      :aria-checked="preferencia === o.valor"
      :class="{ 'is-activa': preferencia === o.valor }"
      @click="elegir(o.valor)"
    >
      <i :class="['ti', o.icono]" aria-hidden="true"></i>{{ o.etiqueta }}
    </button>
  </div>
</template>

<script setup>
import { OPCIONES_TEMA, useTema } from '@/composables/useTema';

const { preferencia, elegir } = useTema();
</script>

<style scoped>
.ui-tema { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 3px; padding: 3px; border-radius: 12px; background: var(--gris-100); }
.ui-tema button { display: flex; align-items: center; justify-content: center; gap: 5px; min-height: 38px; padding: 0 8px; border: 0; border-radius: 9px; background: transparent; font-family: inherit; font-size: 12px; font-weight: 700; color: var(--texto-secundario); cursor: pointer; }
.ui-tema button.is-activa { background: var(--verde-900); color: #fff; }
.ui-tema button:focus-visible { outline: 3px solid var(--verde-foco); }
</style>
