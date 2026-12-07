// Exportación del historial fitosanitario (PDF y Excel). Las librerías se cargan solo al exportar.
import { fecha } from '@/utils/formato';
import { hoyIso } from '@/utils/fechas';
import { ESTILOS_EVENTO } from '@/utils/eventosSanidad';

const TIPO = { siembra: 'Siembra', inspeccion: 'Visita', diagnostico: 'Diagnóstico', alerta: 'Alerta', cosecha: 'Cosecha' };

function filas(datos) {
  return datos.eventos.map((e) => ({
    Fecha: fecha(e.fecha),
    Tipo: TIPO[e.tipo] || e.tipo,
    ...(datos.nombreParcela ? { Parcela: datos.nombreParcela(e.id_parcela) } : {}),
    Evento: e.titulo,
    Detalle: [e.detalle, e.recomendacion ? `Recomendación: ${e.recomendacion}` : ''].filter(Boolean).join(' · ') || '—',
    Estado: e.estado || '—',
  }));
}

const autor = (u) => `${[u?.name, u?.paterno, u?.materno].filter(Boolean).join(' ') || 'Usuario no identificado'} (${u?.rol?.nombre || u?.rol || '—'})`;
const nombreArchivo = (ext) => `historial_fitosanitario_${hoyIso()}.${ext}`;

export async function exportarHistorialPdf(datos, usuario) {
  const [{ default: jsPDF }, { default: autoTable }] = await Promise.all([import('jspdf'), import('jspdf-autotable')]);
  const doc = new jsPDF('landscape');
  const cuerpo = filas(datos);

  doc.setFillColor(13, 61, 43);
  doc.rect(0, 0, 297, 28, 'F');
  doc.setTextColor(255, 255, 255);
  doc.setFontSize(16);
  doc.setFont('helvetica', 'bold');
  doc.text('Sistema PROINPA - Historial fitosanitario', 14, 11);
  doc.setFontSize(11);
  doc.setFont('helvetica', 'normal');
  doc.text(`${datos.titulo} · ${datos.periodo}`, 14, 20);

  doc.setTextColor(15, 23, 42);
  doc.setFontSize(9.5);
  doc.text(`Generado por: ${autor(usuario)} · ${new Date().toLocaleString('es-BO')}`, 14, 36);
  doc.text(datos.resumen.map(([k, v]) => `${k}: ${v}`).join('   '), 14, 42, { maxWidth: 270 });
  if (datos.filtros) doc.text(`Filtros: ${datos.filtros}`, 14, 50);

  autoTable(doc, {
    startY: datos.filtros ? 55 : 49,
    head: [Object.keys(cuerpo[0] || { Fecha: '' })],
    body: cuerpo.map((f) => Object.values(f)),
    styles: { fontSize: 7.5, cellPadding: 1.8, valign: 'top' },
    headStyles: { fillColor: [26, 92, 62], textColor: 255, fontStyle: 'bold' },
    alternateRowStyles: { fillColor: [248, 250, 252] },
    didParseCell: (d) => {
      if (d.section === 'body' && d.column.index === 1) {
        const tipo = Object.keys(TIPO).find((t) => TIPO[t] === d.cell.raw);
        const hex = ESTILOS_EVENTO[tipo]?.color;

        if (hex) d.cell.styles.textColor = [parseInt(hex.slice(1, 3), 16), parseInt(hex.slice(3, 5), 16), parseInt(hex.slice(5, 7), 16)];
        d.cell.styles.fontStyle = 'bold';
      }
    },
    didDrawPage: () => {
      const alto = doc.internal.pageSize.getHeight();

      doc.setFontSize(8);
      doc.setTextColor(100, 116, 139);
      doc.text('Documento generado automáticamente por el Sistema PROINPA', 14, alto - 10);
    },
  });

  doc.save(nombreArchivo('pdf'));
}

export async function exportarHistorialExcel(datos, usuario) {
  const [XLSX, { saveAs }] = await Promise.all([import('xlsx'), import('file-saver')]);
  const cabecera = [
    ['Sistema', 'Sistema PROINPA - Historial fitosanitario'],
    ['Historial de', datos.titulo],
    ['Periodo', datos.periodo],
    ['Generado por', autor(usuario)],
    ['Fecha y hora', new Date().toLocaleString('es-BO')],
    ...datos.resumen,
    ['Filtros', datos.filtros || 'Sin filtros'],
    [],
  ];
  const hoja = XLSX.utils.aoa_to_sheet(cabecera);

  XLSX.utils.sheet_add_json(hoja, filas(datos), { origin: `A${cabecera.length + 1}` });
  hoja['!cols'] = datos.nombreParcela
    ? [{ wch: 13 }, { wch: 12 }, { wch: 28 }, { wch: 36 }, { wch: 60 }, { wch: 14 }]
    : [{ wch: 13 }, { wch: 12 }, { wch: 36 }, { wch: 60 }, { wch: 14 }];

  const libro = XLSX.utils.book_new();

  XLSX.utils.book_append_sheet(libro, hoja, 'Historial');
  saveAs(
    new Blob([XLSX.write(libro, { bookType: 'xlsx', type: 'array' })], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
    nombreArchivo('xlsx')
  );
}
