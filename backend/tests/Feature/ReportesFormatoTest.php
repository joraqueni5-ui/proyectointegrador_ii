<?php

namespace Tests\Feature;

use App\Exports\Comercial\ReporteExport;
use App\Support\FormatoReporte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreaEscenarioAgricola;
use Tests\TestCase;

/** B10: PDF y Excel con formato boliviano, filtros con nombres y nombre legible de la parcela. */
class ReportesFormatoTest extends TestCase
{
    use CreaEscenarioAgricola;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->crearEscenarioAgricola();
    }

    public function test_valores_con_formato_boliviano(): void
    {
        $this->assertSame('1.234,50', FormatoReporte::valor(1234.5));
        $this->assertSame('12.345', FormatoReporte::valor(12345));
        $this->assertSame('—', FormatoReporte::valor(null));
        $this->assertSame('Tizón tardío', FormatoReporte::valor('Tizón tardío'));
        $this->assertSame('Del 01/12/2026 al 08/12/2026', FormatoReporte::periodo(['fecha_inicio' => '2026-12-01', 'fecha_fin' => '2026-12-08']));
        $this->assertSame('Todo el periodo', FormatoReporte::periodo([]));
        $this->assertMatchesRegularExpression('/^reporte-de-ventas_\d{2}-\d{2}-\d{4}_\d{6}\.pdf$/', FormatoReporte::archivo('Reporte de ventas', 'pdf'));
    }

    public function test_los_filtros_muestran_nombres_y_no_identificadores(): void
    {
        $f = FormatoReporte::filtros(['id_productor' => $this->idProductor, 'fecha_inicio' => '2026-12-01', 'metodo_pago' => 'Efectivo', 'busqueda' => '']);

        $this->assertSame('01/12/2026', $f['Desde']);
        $this->assertNotSame((string) $this->idProductor, $f['Productor']);
        $this->assertStringNotContainsString('#', $f['Productor']);
        $this->assertSame('Efectivo', $f['Método de pago']);
        $this->assertArrayNotHasKey('Búsqueda', $f);
        $this->assertSame('Parcela de prueba', FormatoReporte::filtros(['id_parcela' => $this->idParcela])['Parcela']);
    }

    public function test_pdf_y_excel_de_ventas_se_generan(): void
    {
        DB::table('facturas')->insert([
            'nro_factura' => 'F-1', 'id_productor' => $this->idProductor, 'id_usuario' => $this->usuarios['Comercial']->id, 'tipo' => 'Venta',
            'fecha_emision' => '2026-12-05', 'subtotal' => 1234.5, 'descuento' => 0, 'monto_total' => 1234.5, 'metodo_pago' => 'Efectivo',
            'estado' => 'Pagada', 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->usuarios['Comercial']);
        $q = 'tipo=ventas&fecha_inicio=2026-12-01&fecha_fin=2026-12-31&id_productor='.$this->idProductor;

        $pdf = $this->get('/api/reportes/pdf?'.$q)->assertOk();
        $this->assertStringContainsString('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringContainsString('reporte-de-ventas_', $pdf->headers->get('content-disposition'));

        $xls = $this->get('/api/reportes/excel?'.$q)->assertOk();
        $this->assertStringContainsString('spreadsheetml', $xls->headers->get('content-type'));

        // El HTML del PDF usa coma decimal y el nombre del productor en los filtros.
        $html = view('reportes.comercial_pdf', [
            'reporte' => app(\App\Services\Comercial\ReporteService::class)->generar('ventas', ['id_productor' => $this->idProductor]),
            'filtros' => ['id_productor' => $this->idProductor, 'fecha_inicio' => '2026-12-01'],
            'fechaGeneracion' => FormatoReporte::generado(),
        ])->render();
        $this->assertStringContainsString('1.234,50', $html);
        $this->assertStringNotContainsString('1234.5', $html);
        $this->assertStringContainsString('Desde el 01/12/2026', $html);
    }

    public function test_excel_filas_y_filtros_legibles(): void
    {
        $export = new ReporteExport(
            ['titulo' => 'Reporte de ventas', 'resumen' => ['total_vendido' => 10.5], 'columnas' => ['A', 'B'], 'filas' => [['a' => 'x', 'b' => null]]],
            ['id_productor' => $this->idProductor, 'fecha_inicio' => '2026-12-01']
        );
        $filas = $export->array();

        $this->assertSame('Fundación PROINPA · Desde el 01/12/2026', $filas[1][0]);
        $this->assertContains(['Total vendido (Bs)', 10.5], $filas);
        $this->assertContains(['x', '—'], $filas);
    }

    public function test_reporte_por_parcela_usa_el_nombre_legible(): void
    {
        Sanctum::actingAs($this->usuarios['Agrónomo']);
        $r = $this->getJson('/api/reportes-fitosanitarios?tipo_reporte=por_parcela')->assertOk()->json();

        $this->assertSame('Parcela de prueba', $r['filas'][0]['parcela']);
    }
}
