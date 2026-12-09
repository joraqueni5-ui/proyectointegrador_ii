// Exportación de usuarios (PDF y Excel). Las librerías se cargan solo al exportar.
import { ahoraIsoLaPaz, hoyIso } from '@/utils/fechas';
import { fechaHora, numero } from '@/utils/formato';

const nombre = (u) => [u?.name, u?.paterno, u?.materno].filter(Boolean).join(' ');

function filas(lista) {
  return lista.map((u) => ({
    Nombre: nombre(u) || '—',
    Correo: u.email || '—',
    CI: `${u.ci ?? ''} ${u.ci_extension ?? ''}`.trim() || '—',
    Celular: u.celular || '—',
    Rol: u.rol?.nombre || '—',
    Cargo: u.cargo || '—',
    'Oficina regional': u.oficina_regional || '—',
    Rostro: u.tiene_rostro ? 'Registrado' : 'Sin registrar',
    Estado: u.activo ? 'Activo' : 'Inactivo',
  }));
}

function metadatos(lista, usuario, filtros) {
  return {
    titulo: 'Usuarios del sistema',
    generadoPor: nombre(usuario) || 'Usuario no identificado',
    fecha: fechaHora(ahoraIsoLaPaz()),
    total: numero(lista.length, { decimales: 0 }),
    filtros: filtros || 'Sin filtros',
  };
}

export async function exportarUsuariosPdf(lista, usuario, filtros) {
  const [{ default: jsPDF }, { default: autoTable }] = await Promise.all([import('jspdf'), import('jspdf-autotable')]);
  const m = metadatos(lista, usuario, filtros);
  const datos = filas(lista);
  const doc = new jsPDF('landscape');

  doc.setFillColor(13, 61, 43);
  doc.rect(0, 0, 297, 24, 'F');
  doc.setTextColor(255, 255, 255);
  doc.setFontSize(15);
  doc.setFont('helvetica', 'bold');
  doc.text(m.titulo, 14, 11);
  doc.setFontSize(10);
  doc.setFont('helvetica', 'normal');
  doc.text('Fundación PROINPA', 14, 18);
  doc.setTextColor(15, 23, 42);
  doc.text(`Generado por: ${m.generadoPor} · ${m.fecha}`, 14, 32);
  doc.text(`Usuarios: ${m.total} · Filtros: ${m.filtros}`, 14, 38);

  autoTable(doc, {
    startY: 44,
    head: [Object.keys(datos[0] || { Nombre: '' })],
    body: datos.map((f) => Object.values(f)),
    styles: { fontSize: 8, cellPadding: 2 },
    headStyles: { fillColor: [26, 92, 62], textColor: 255, fontStyle: 'bold' },
    alternateRowStyles: { fillColor: [248, 250, 252] },
  });

  doc.save(`usuarios_${hoyIso().split('-').reverse().join('-')}.pdf`);
}

export async function exportarUsuariosExcel(lista, usuario, filtros) {
  const [XLSX, { saveAs }] = await Promise.all([import('xlsx'), import('file-saver')]);
  const m = metadatos(lista, usuario, filtros);
  const cabecera = [['Reporte', m.titulo], ['Generado por', m.generadoPor], ['Fecha y hora', m.fecha], ['Usuarios', m.total], ['Filtros', m.filtros], []];
  const hoja = XLSX.utils.aoa_to_sheet(cabecera);

  XLSX.utils.sheet_add_json(hoja, filas(lista), { origin: `A${cabecera.length + 1}` });
  hoja['!cols'] = [{ wch: 30 }, { wch: 30 }, { wch: 14 }, { wch: 12 }, { wch: 20 }, { wch: 24 }, { wch: 18 }, { wch: 14 }, { wch: 10 }];

  const libro = XLSX.utils.book_new();

  XLSX.utils.book_append_sheet(libro, hoja, 'Usuarios');
  saveAs(
    new Blob([XLSX.write(libro, { bookType: 'xlsx', type: 'array' })], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }),
    `usuarios_${hoyIso().split('-').reverse().join('-')}.xlsx`,
  );
}
