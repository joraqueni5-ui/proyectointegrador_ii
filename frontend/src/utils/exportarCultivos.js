// Exportación de cultivos (PDF y Excel) con formato boliviano. Las librerías se cargan solo al exportar.
import { fecha, hectareas, numero, toneladas } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { diaDeCultivo, etapaDe } from '@/utils/cultivo';

function filas(lista) {
  return lista.map((c) => {
    const dia = c.estado === 'Activo' ? diaDeCultivo(c) : null;

    return {
      Variedad: c.variedad_papa || '—',
      Parcela: c.parcela?.nombre_visible || c.parcela?.codigo_parcela || '—',
      Código: c.parcela?.codigo_parcela || '—',
      Productor: c.parcela?.productor?.nombre_completo || '—',
      Comunidad: c.parcela?.productor?.comunidad?.nombre_comunidad || '—',
      Superficie: c.parcela?.superficie_ha ? hectareas(c.parcela.superficie_ha) : '—',
      Siembra: fecha(c.fecha_siembra),
      'Cosecha estimada': c.fecha_estimada_cosecha ? fecha(c.fecha_estimada_cosecha) : '—',
      Día: dia ? numero(dia, { decimales: 0 }) : '—',
      Etapa: etapaDe(c)?.nombre || '—',
      Semilla: c.cantidad_semilla_kg ? `${numero(c.cantidad_semilla_kg)} kg` : '—',
      Producción: Number(c.cosechas_count) > 0 ? toneladas(c.produccion_toneladas) : '—',
      Estado: c.estado || '—',
    };
  });
}

function metadatos(lista, usuario, filtros) {
  const contar = (estado) => lista.filter((c) => c.estado === estado).length;

  return {
    sistema: 'Sistema PROINPA - Gestión Agrícola Inteligente',
    titulo: 'Reporte de Cultivos',
    generadoPor: [usuario?.name, usuario?.paterno, usuario?.materno].filter(Boolean).join(' ') || 'Usuario no identificado',
    rol: usuario?.rol?.nombre || usuario?.rol || '—',
    fecha: new Date().toLocaleString('es-BO'),
    resumen: `Cultivos: ${numero(lista.length, { decimales: 0 })}   Activos: ${contar('Activo')}   Cosechados: ${contar('Cosechado')}   Perdidos: ${contar('Perdido')}   Abandonados: ${contar('Abandonado')}`,
    filtros: filtros || 'Sin filtros',
  };
}

export async function exportarCultivosPdf(lista, usuario, filtros) {
  const [{ default: jsPDF }, { default: autoTable }] = await Promise.all([import('jspdf'), import('jspdf-autotable')]);
  const m = metadatos(lista, usuario, filtros);
  const datos = filas(lista);
  const doc = new jsPDF('landscape');

  doc.setFillColor(13, 61, 43);
  doc.rect(0, 0, 297, 28, 'F');
  doc.setTextColor(255, 255, 255);
  doc.setFontSize(16);
  doc.setFont('helvetica', 'bold');
  doc.text(m.sistema, 14, 10);
  doc.setFontSize(12);
  doc.setFont('helvetica', 'normal');
  doc.text(m.titulo, 14, 19);

  doc.setTextColor(15, 23, 42);
  doc.setFontSize(10);
  doc.text(`Generado por: ${m.generadoPor} (${m.rol})`, 14, 38);
  doc.text(`Fecha y hora: ${m.fecha}`, 14, 44);
  doc.text(m.resumen, 14, 50);
  doc.text(`Filtros: ${m.filtros}`, 14, 56);

  autoTable(doc, {
    startY: 62,
    head: [Object.keys(datos[0] || { Variedad: '' })],
    body: datos.map((f) => Object.values(f)),
    styles: { fontSize: 7, cellPadding: 1.8 },
    headStyles: { fillColor: [26, 92, 62], textColor: 255, fontStyle: 'bold' },
    alternateRowStyles: { fillColor: [248, 250, 252] },
    didDrawPage: () => {
      const alto = doc.internal.pageSize.getHeight();

      doc.setFontSize(8);
      doc.setTextColor(100, 116, 139);
      doc.text('Documento generado automáticamente por el Sistema PROINPA', 14, alto - 10);
    },
  });

  doc.save(`reporte_cultivos_${hoyIso()}.pdf`);
}

export async function exportarCultivosExcel(lista, usuario, filtros) {
  const [XLSX, { saveAs }] = await Promise.all([import('xlsx'), import('file-saver')]);
  const m = metadatos(lista, usuario, filtros);
  const cabecera = [
    ['Sistema', m.sistema],
    ['Reporte', m.titulo],
    ['Generado por', `${m.generadoPor} (${m.rol})`],
    ['Fecha y hora', m.fecha],
    ['Resumen', m.resumen],
    ['Filtros', m.filtros],
    [],
  ];
  const hoja = XLSX.utils.aoa_to_sheet(cabecera);

  XLSX.utils.sheet_add_json(hoja, filas(lista), { origin: `A${cabecera.length + 1}` });
  hoja['!cols'] = [{ wch: 20 }, { wch: 24 }, { wch: 12 }, { wch: 28 }, { wch: 20 }, { wch: 11 }, { wch: 13 }, { wch: 16 }, { wch: 6 }, { wch: 24 }, { wch: 12 }, { wch: 11 }, { wch: 11 }];

  const libro = XLSX.utils.book_new();

  XLSX.utils.book_append_sheet(libro, hoja, 'Cultivos');
  saveAs(
    new Blob([XLSX.write(libro, { bookType: 'xlsx', type: 'array' })], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
    `reporte_cultivos_${hoyIso()}.xlsx`
  );
}
