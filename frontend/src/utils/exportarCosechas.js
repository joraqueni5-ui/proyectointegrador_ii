// Exportación de cosechas a Excel con formato boliviano. Las librerías se cargan solo al exportar.
import { bolivianos, fecha, hectareas, numero, toneladas } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { etiquetaCampana } from '@/utils/campana';

function filas(lista) {
  return lista.map((k) => ({
    Fecha: fecha(k.fecha_cosecha),
    Campaña: etiquetaCampana(k.fecha_cosecha),
    Variedad: k.cultivo?.variedad_papa || '—',
    Parcela: k.parcela?.nombre_visible || k.parcela?.codigo_parcela || '—',
    Código: k.parcela?.codigo_parcela || '—',
    Productor: k.parcela?.productor?.nombre_completo || '—',
    Comunidad: k.parcela?.productor?.comunidad?.nombre_comunidad || '—',
    Superficie: k.parcela?.superficie_ha ? hectareas(k.parcela.superficie_ha) : '—',
    Cantidad: toneladas(k.cantidad_toneladas, 3),
    Rendimiento: k.rendimiento_t_ha ? `${numero(k.rendimiento_t_ha)} t/ha` : '—',
    Calidad: k.calidad || '—',
    Destino: k.destino || '—',
    'Precio por qq': k.precio_unitario_bs ? bolivianos(k.precio_unitario_bs) : '—',
    'Ingreso estimado': k.ingreso_estimado_bs ? bolivianos(k.ingreso_estimado_bs) : '—',
  }));
}

export async function exportarCosechasExcel(lista, usuario, filtros) {
  const [XLSX, { saveAs }] = await Promise.all([import('xlsx'), import('file-saver')]);
  const total = lista.reduce((s, k) => s + Number(k.cantidad_toneladas || 0), 0);
  const ingreso = lista.reduce((s, k) => s + Number(k.ingreso_estimado_bs || 0), 0);
  const cabecera = [
    ['Sistema', 'Sistema PROINPA - Gestión Agrícola Inteligente'],
    ['Reporte', 'Reporte de Cosechas'],
    ['Generado por', `${[usuario?.name, usuario?.paterno, usuario?.materno].filter(Boolean).join(' ') || 'Usuario no identificado'} (${usuario?.rol?.nombre || usuario?.rol || '—'})`],
    ['Fecha y hora', new Date().toLocaleString('es-BO')],
    ['Cosechas', numero(lista.length, { decimales: 0 })],
    ['Producción', toneladas(total, 3)],
    ['Ingreso estimado', bolivianos(ingreso)],
    ['Filtros', filtros || 'Sin filtros'],
    [],
  ];
  const hoja = XLSX.utils.aoa_to_sheet(cabecera);

  XLSX.utils.sheet_add_json(hoja, filas(lista), { origin: `A${cabecera.length + 1}` });
  hoja['!cols'] = [{ wch: 13 }, { wch: 11 }, { wch: 18 }, { wch: 22 }, { wch: 12 }, { wch: 26 }, { wch: 20 }, { wch: 11 }, { wch: 12 }, { wch: 12 }, { wch: 10 }, { wch: 12 }, { wch: 14 }, { wch: 16 }];

  const libro = XLSX.utils.book_new();

  XLSX.utils.book_append_sheet(libro, hoja, 'Cosechas');
  saveAs(
    new Blob([XLSX.write(libro, { bookType: 'xlsx', type: 'array' })], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
    `reporte_cosechas_${hoyIso()}.xlsx`
  );
}
