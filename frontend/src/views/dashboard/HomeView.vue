<template>
  <DashboardComercial v-if="tipo === 'comercial'" />
  <InicioAgronomico v-else />
</template>

<script setup>
import { defineAsyncComponent } from 'vue';
import InicioAgronomico from '@/components/inicio/InicioAgronomico.vue';
import { obtenerRolNombre, usuarioGuardado } from '@/utils/permisos';

// Inicio según el rol (B2). Cada bloque dentro de cada inicio respeta además los permisos.
const DashboardComercial = defineAsyncComponent(() => import('@/components/dashboard/DashboardComercial.vue'));

const rol = obtenerRolNombre(usuarioGuardado());
const tipo = rol === 'Comercial' ? 'comercial' : 'agronomico';
</script>
