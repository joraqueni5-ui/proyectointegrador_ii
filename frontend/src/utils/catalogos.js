// Una vista que carga las listas de sus formularios y filtros lo avisa con
// `provide(CATALOGOS_CARGANDO, ref)`: mientras sea verdadero, los BaseSelect sin opciones muestran
// el esqueleto de carga en lugar de «No hay opciones disponibles».
export const CATALOGOS_CARGANDO = Symbol('catalogosCargando');
