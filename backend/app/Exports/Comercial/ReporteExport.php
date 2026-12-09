<?php

namespace App\Exports\Comercial;

use App\Support\FormatoReporte;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel de los reportes comerciales y fitosanitarios. Los montos quedan como números (para poder
 * sumarlos en Excel) con formato de miles y 2 decimales; filtros con nombres y fechas dd/mm/aaaa.
 */
class ReporteExport implements FromArray, ShouldAutoSize, WithStyles
{
    private int $filaCabecera = 0;

    private int $filaResumen = 0;

    public function __construct(
        private readonly array $reporte,
        private readonly array $filtros = []
    ) {}

    public function array(): array
    {
        $data = [];

        $data[] = [$this->reporte['titulo'] ?? 'Reporte'];
        $data[] = ['Fundación PROINPA · '.FormatoReporte::periodo($this->filtros)];
        $data[] = ['Generado:', FormatoReporte::generado()];

        $legibles = FormatoReporte::filtros(array_diff_key($this->filtros, array_flip(['fecha_inicio', 'fecha_fin'])));

        if ($legibles) {
            $data[] = [];
            $data[] = ['Filtros aplicados'];

            foreach ($legibles as $etiqueta => $valor) {
                $data[] = [$etiqueta, $valor];
            }
        }

        $data[] = [];
        $data[] = ['Resumen'];
        $this->filaResumen = count($data);

        foreach (($this->reporte['resumen'] ?? []) as $key => $value) {
            $data[] = [FormatoReporte::etiqueta((string) $key), $value];
        }

        $data[] = [];
        $data[] = $this->reporte['columnas'] ?? [];
        $this->filaCabecera = count($data);

        foreach (($this->reporte['filas'] ?? []) as $fila) {
            $data[] = array_map(fn ($v) => $v === null || $v === '' ? '—' : $v, array_values($fila));
        }

        return $data;
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->getStyle('A2')->getFont()->getColor()->setRGB('1A5C3E');

        $ultima = $sheet->getHighestRow();
        $ultimaColumna = $sheet->getHighestColumn();

        for ($row = 1; $row <= $ultima; $row++) {
            $valor = $sheet->getCell("A{$row}")->getValue();

            if (in_array($valor, ['Filtros aplicados', 'Resumen'], true)) {
                $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(13);
            }
        }

        if ($this->filaCabecera > 0) {
            $sheet->getStyle("A{$this->filaCabecera}:{$ultimaColumna}{$this->filaCabecera}")->getFont()->setBold(true);
        }

        // Montos y decimales con 2 cifras y separador de miles; enteros sin decimales.
        foreach ($sheet->getRowIterator($this->filaResumen ?: 1) as $fila) {
            foreach ($fila->getCellIterator() as $celda) {
                $v = $celda->getValue();

                if (is_float($v) && floor($v) != $v) {
                    $celda->getStyle()->getNumberFormat()->setFormatCode('#,##0.00');
                } elseif (is_float($v) || is_int($v)) {
                    $celda->getStyle()->getNumberFormat()->setFormatCode(is_float($v) ? '#,##0.00' : '#,##0');
                }
            }
        }

        return [];
    }
}
