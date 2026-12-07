<template>
  <InicioComercial v-if="tipo === 'comercial'" />
  <InicioTecnico v-else-if="tipo === 'tecnico'" />
  <InicioAgronomico v-else />
</template>

<script setup>
import { defineAsyncComponent } from 'vue';
import InicioAgronomico from '@/components/inicio/InicioAgronomico.vue';
import { obtenerRolNombre, usuarioGuardado } from '@/utils/permisos';

// Inicio según el rol (B2). Cada bloque dentro de cada inicio respeta además los permisos.
const InicioComercial = defineAsyncComponent(() => import('@/components/inicio/InicioComercial.vue'));
const InicioTecnico = defineAsyncComponent(() => import('@/components/inicio/InicioTecnico.vue'));

const rol = obtenerRolNombre(usuarioGuardado());
const tipo = ['Comercial', 'Encargado de almacén'].includes(rol) ? 'comercial' : rol === 'Técnico' ? 'tecnico' : 'agronomico';
</script>
