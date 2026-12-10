<template>
  <FormDrawer
    :model-value="modelValue"
    :titulo="modo === 'crear' ? 'Nuevo usuario' : 'Editar usuario'"
    :subtitulo="modo === 'crear' ? 'Usuario interno del sistema PROINPA.' : nombreCompleto"
    :guardando="guardando"
    :texto-guardar="modo === 'crear' ? 'Crear usuario' : 'Guardar cambios'"
    @update:model-value="(v) => emit('update:modelValue', v)"
    @guardar="enviar"
  >
    <FormSection titulo="Datos personales" :columnas="2">
      <BaseInput v-model="form.name" etiqueta="Nombres" obligatorio :maxlength="80" placeholder="Ej. Juan Carlos" :error="err('name')" :mostrar-errores="intento" @update:model-value="form.name = soloLetras(form.name)" @blur="validarCampo('name')" />
      <BaseInput v-model="form.paterno" etiqueta="Apellido paterno" obligatorio :maxlength="80" placeholder="Ej. Pérez" :error="err('paterno')" :mostrar-errores="intento" @update:model-value="form.paterno = soloLetras(form.paterno)" @blur="validarCampo('paterno')" />
      <BaseInput v-model="form.materno" etiqueta="Apellido materno" :maxlength="80" placeholder="Opcional" :error="err('materno')" :mostrar-errores="intento" @update:model-value="form.materno = soloLetras(form.materno)" @blur="validarCampo('materno')" />
      <BaseSelect v-model="form.sexo" etiqueta="Sexo" obligatorio :opciones="SEXOS" placeholder="Selecciona" :error="err('sexo')" :mostrar-errores="intento" @cambio="validarCampo('sexo')" />
      <BaseInput v-model="form.ci" etiqueta="Carnet de identidad" obligatorio inputmode="numeric" :maxlength="10" placeholder="Ej. 12345678" ayuda="Entre 5 y 10 dígitos." :error="err('ci')" :mostrar-errores="intento" @update:model-value="form.ci = soloNumeros(form.ci, 10)" @blur="validarCampo('ci')" />
      <BaseSelect v-model="form.ci_extension" etiqueta="Extensión del CI" obligatorio :opciones="EXTENSIONES" placeholder="Selecciona" :error="err('ci_extension')" :mostrar-errores="intento" @cambio="validarCampo('ci_extension')" />
    </FormSection>

    <FormSection titulo="Contacto" :columnas="2">
      <BaseInput v-model="form.email" etiqueta="Correo electrónico" obligatorio type="email" :maxlength="120" placeholder="correo@proinpa.org" :error="err('email')" :mostrar-errores="intento" @blur="form.email = form.email.trim(); validarCampo('email')" />
      <BaseInput v-model="form.celular" etiqueta="Celular" obligatorio inputmode="numeric" :maxlength="8" placeholder="Ej. 71234567" ayuda="8 dígitos; empieza con 6 o 7." :error="err('celular')" :mostrar-errores="intento" @update:model-value="form.celular = soloNumeros(form.celular, 8)" @blur="validarCampo('celular')" />
    </FormSection>

    <FormSection titulo="Datos institucionales" :columnas="2">
      <BaseInput v-model="form.cargo" etiqueta="Cargo" obligatorio :maxlength="100" placeholder="Ej. Técnico de campo" :error="err('cargo')" :mostrar-errores="intento" @blur="validarCampo('cargo')" />
      <BaseInput v-model="form.area" etiqueta="Área o unidad" obligatorio :maxlength="100" placeholder="Ej. Producción agrícola" :error="err('area')" :mostrar-errores="intento" @blur="validarCampo('area')" />
      <BaseInput v-model="form.oficina_regional" etiqueta="Oficina regional" :maxlength="100" placeholder="Ej. La Paz" :error="err('oficina_regional')" :mostrar-errores="intento" />
    </FormSection>

    <FormSection titulo="Acceso" :columnas="2">
      <BaseSelect
        v-model="form.id_rol"
        etiqueta="Rol"
        obligatorio
        placeholder="Selecciona un rol"
        :opciones="roles.map((r) => ({ valor: r.id, etiqueta: r.nombre, detalle: r.descripcion || '' }))"
        :disabled="modo === 'editar' && esPropio"
        motivo-deshabilitado="No puedes cambiar tu propio rol."
        :error="err('id_rol')"
        :mostrar-errores="intento"
        @cambio="validarCampo('id_rol')"
      />
      <BaseSelect
        v-if="modo === 'editar'"
        v-model="form.activo"
        etiqueta="Estado"
        :opciones="[{ valor: true, etiqueta: 'Activo' }, { valor: false, etiqueta: 'Inactivo' }]"
        :disabled="esPropio"
        motivo-deshabilitado="No puedes desactivar tu propia cuenta."
      />
      <div class="uf__ancho">
        <BaseInput
          v-model="form.password"
          :etiqueta="modo === 'crear' ? 'Contraseña' : 'Nueva contraseña (opcional)'"
          :obligatorio="modo === 'crear'"
          type="password"
          autocomplete="new-password"
          :maxlength="72"
          :placeholder="modo === 'crear' ? '' : 'Déjala vacía para no cambiarla'"
          :error="err('password')"
          :mostrar-errores="intento"
          @blur="validarCampo('password')"
        />
        <RequisitosContrasena v-if="modo === 'crear' || form.password" :valor="form.password" class="uf__req" />
      </div>
    </FormSection>

    <p v-if="errorGeneral" class="uf__error" role="alert">{{ errorGeneral }}</p>
  </FormDrawer>
</template>

<script setup>
import { computed, reactive, ref, watch } from 'vue';
import FormDrawer from '@/components/ui/FormDrawer.vue';
import FormSection from '@/components/ui/FormSection.vue';
import BaseInput from '@/components/ui/BaseInput.vue';
import BaseSelect from '@/components/ui/BaseSelect.vue';
import RequisitosContrasena from '@/components/usuarios/RequisitosContrasena.vue';
import usuarioService from '@/services/modules/usuarioService';
import { obtenerMensajeError } from '@/services/errorService';
import { usuarioGuardado } from '@/utils/permisos';
import {
  celularBoliviano, ciDigitos, contrasenaSegura, correo, cuando, longitud, requerido, soloLetras as reglaSoloLetras, unoDe, useValidacion,
} from '@/utils/validaciones';

const EXT = ['LP', 'CB', 'SC', 'OR', 'PT', 'CH', 'TJ', 'BE', 'PD'];
const EXTENSIONES = EXT.map((e) => ({ valor: e, etiqueta: e }));
const SEXOS = ['Masculino', 'Femenino', 'Otro', 'Prefiero no decir'].map((s) => ({ valor: s, etiqueta: s }));

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  usuario: { type: Object, default: null },
  roles: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue', 'guardado']);

const modo = computed(() => (props.usuario?.id ? 'editar' : 'crear'));
const esPropio = computed(() => Number(props.usuario?.id) === Number(usuarioGuardado()?.id));
const nombreCompleto = computed(() => [props.usuario?.name, props.usuario?.paterno, props.usuario?.materno].filter(Boolean).join(' '));

const vacio = () => ({ name: '', paterno: '', materno: '', ci: '', ci_extension: '', sexo: '', email: '', celular: '', cargo: '', area: '', oficina_regional: '', id_rol: '', activo: true, password: '' });
const form = reactive(vacio());
const intento = ref(false);
const guardando = ref(false);
const errorGeneral = ref('');
const servidor = reactive({});

// Mismas reglas que StoreUserRequest / UpdateUserRequest (etapa 8).
const { errores, validarCampo, validarTodo, limpiar } = useValidacion(form, {
  name: [requerido('El nombre es obligatorio.'), reglaSoloLetras('El nombre'), longitud(3, 80, 'El nombre')],
  paterno: [requerido('El apellido paterno es obligatorio.'), reglaSoloLetras('El apellido paterno'), longitud(3, 80, 'El apellido paterno')],
  materno: [reglaSoloLetras('El apellido materno'), longitud(3, 80, 'El apellido materno')],
  ci: [requerido('El carnet de identidad es obligatorio.'), ciDigitos()],
  ci_extension: [requerido('Selecciona la extensión del carnet (por ejemplo LP).'), unoDe(EXT, 'La extensión del CI no es válida.')],
  sexo: [requerido('Selecciona el sexo.')],
  email: [requerido('El correo electrónico es obligatorio.'), correo()],
  celular: [requerido('El celular es obligatorio.'), celularBoliviano()],
  cargo: [requerido('El cargo es obligatorio.'), longitud(0, 100, 'El cargo')],
  area: [requerido('El área o unidad es obligatoria.'), longitud(0, 100, 'El área o unidad')],
  id_rol: [requerido('Selecciona un rol.')],
  password: [cuando(() => modo.value === 'crear', requerido('La contraseña es obligatoria para crear un usuario.')), contrasenaSegura()],
});

const err = (campo) => servidor[campo] || errores[campo] || '';

function soloLetras(v) {
  return String(v || '').replace(/[^A-Za-zÁÉÍÓÚáéíóúÑñÜü\s]/g, '').replace(/\s{2,}/g, ' ').trimStart();
}

function soloNumeros(v, max) {
  return String(v || '').replace(/\D/g, '').slice(0, max);
}

watch(
  () => [props.modelValue, props.usuario],
  ([abierto]) => {
    if (!abierto) return;

    Object.assign(form, vacio());

    const u = props.usuario;

    if (u?.id) {
      Object.assign(form, {
        name: soloLetras(u.name), paterno: soloLetras(u.paterno), materno: soloLetras(u.materno), ci: soloNumeros(u.ci, 10), ci_extension: u.ci_extension || '',
        sexo: u.sexo || '', email: u.email || '', celular: soloNumeros(u.celular, 8), cargo: u.cargo || '', area: u.area || '',
        oficina_regional: u.oficina_regional || '', id_rol: u.id_rol || u.rol?.id || '', activo: Boolean(u.activo), password: '',
      });
    }

    intento.value = false;
    errorGeneral.value = '';
    for (const k of Object.keys(servidor)) delete servidor[k];
    limpiar();
  },
  { immediate: true },
);

watch(form, () => {
  for (const k of Object.keys(servidor)) delete servidor[k];
});

async function enviar() {
  if (guardando.value) return;

  intento.value = true;
  errorGeneral.value = '';
  form.name = soloLetras(form.name).trim();
  form.paterno = soloLetras(form.paterno).trim();
  form.materno = soloLetras(form.materno).trim();
  form.email = form.email.trim();
  form.cargo = form.cargo.trim();
  form.area = form.area.trim();
  form.oficina_regional = form.oficina_regional.trim();

  if (!validarTodo()) {
    errorGeneral.value = 'Revisa los campos marcados antes de guardar.';

    return;
  }

  const datos = { ...form, materno: form.materno || null, oficina_regional: form.oficina_regional || null };

  if (!datos.password) delete datos.password;
  if (modo.value === 'crear') delete datos.activo;

  guardando.value = true;

  try {
    const { data } = modo.value === 'crear' ? await usuarioService.crear(datos) : await usuarioService.actualizar(props.usuario.id, datos);

    emit('guardado', { usuario: data, modo: modo.value });
    emit('update:modelValue', false);
  } catch (e) {
    const lista = e?.response?.data?.errors || {};

    for (const [campo, msgs] of Object.entries(lista)) servidor[campo] = Array.isArray(msgs) ? msgs[0] : String(msgs);

    errorGeneral.value = Object.keys(lista).length ? 'El servidor rechazó algunos datos: revisa los campos marcados.' : obtenerMensajeError(e, 'No se pudo guardar el usuario.');
  } finally {
    guardando.value = false;
  }
}
</script>

<style scoped>
.uf__ancho { grid-column: 1 / -1; display: grid; gap: 8px; }
.uf__error { margin: 0; padding: 10px 12px; border-radius: 12px; background: var(--f-fef2f2); color: var(--t-b91c1c); font-size: 13px; }
</style>
