<?php

namespace Tests\Feature;

use App\Http\Controllers\MisVentasController;
use ReflectionMethod;
use Tests\TestCase;

class KardexSalesTotalsTest extends TestCase
{
    private function invokeKardex(string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod(MisVentasController::class, $method))
            ->invoke(new MisVentasController(), ...$arguments);
    }

    private function rows(): \Illuminate\Support\Collection
    {
        $base = [
            'estado_venta' => 'emitido',
            'estado_pago' => 'pagado',
            'estado_emision' => 'FACTURADA',
            'estado_sufe' => 'PROCESADA',
            'metodo_pago' => 'efectivo',
            'canal_emision' => 'factura_electronica',
            'contabiliza_en_caja' => true,
            'es_anulada' => false,
            'operacion_grupo' => 'ADMISIONES',
            'tipo_correspondencia' => 'EMS',
        ];

        return collect([
            ['venta_group_key' => 'a', 'importe' => 10],
            ['venta_group_key' => 'b', 'importe' => 8, 'estado_emision' => 'PENDIENTE', 'estado_sufe' => 'CONTINGENCIA_CREADA', 'numero_factura' => '123', 'cuf' => 'CUF123'],
            ['venta_group_key' => 'b', 'importe' => 12, 'estado_emision' => 'PENDIENTE', 'estado_sufe' => 'CONTINGENCIA_CREADA', 'numero_factura' => '123', 'cuf' => 'CUF123'],
            ['venta_group_key' => 'c', 'importe' => 30, 'metodo_pago' => 'qr'],
            ['venta_group_key' => 'd', 'importe' => 40, 'metodo_pago' => 'tarjeta', 'qhantuy_payment_method' => 'T2P'],
            ['venta_group_key' => 'e', 'importe' => 50, 'es_anulada' => true, 'estado_emision' => 'ANULADA'],
            ['venta_group_key' => 'f', 'importe' => 60, 'metodo_pago' => 'qr', 'estado_pago' => 'pendiente'],
            ['venta_group_key' => 'g', 'importe' => 70, 'es_cuenta_por_cobrar' => true],
            ['venta_group_key' => 'h', 'importe' => 80, 'canal_emision' => 'oficial'],
            ['venta_group_key' => 'i', 'importe' => 90, 'es_entrega_manual' => true],
            ['venta_group_key' => 'j', 'importe' => 100, 'estado_emision' => 'PENDIENTE', 'estado_sufe' => 'CONTINGENCIA_CREADA', 'numero_factura' => '124', 'cuf' => ''],
        ])->map(fn (array $row): array => array_merge($base, $row));
    }

    public function test_totals_count_each_sale_once_and_include_documented_contingencies(): void
    {
        $metrics = $this->invokeKardex('summarizeKardexPaymentMetrics', $this->rows());

        $this->assertSame(4, $metrics['ventasCobradas']);
        $this->assertSame(100.0, $metrics['montoVentasCobradas']);
        $this->assertSame(2, $metrics['ventasEfectivo']);
        $this->assertSame(30.0, $metrics['montoEfectivo']);
        $this->assertSame(30.0, $metrics['montoQr']);
        $this->assertSame(40.0, $metrics['montoTarjeta']);
        $this->assertSame(1, $metrics['ventasContingencia']);
        $this->assertSame(20.0, $metrics['montoContingencia']);
        $this->assertSame(1, $metrics['ventasAnuladas']);
    }

    public function test_fiscal_and_collection_fields_survive_normalization(): void
    {
        $rows = collect([[
            'id' => 1, 'estado' => 'emitido', 'estado_pago' => 'pagado',
            'estado_sufe' => 'CONTINGENCIA_CREADA', 'numeroFactura' => '123',
            'cuf' => '', 'respuesta_emision' => ['factura' => ['cuf' => 'CUF123']],
            'total' => 20, 'metodo_pago' => 'efectivo',
        ], [
            'id' => 2, 'estado' => 'emitido', 'estado_pago' => 'pagado',
            'estado_sufe' => 'PROCESADA', 'numeroFactura' => '124', 'cuf' => 'CUF124',
            'total' => 50, 'metodo_pago' => 'efectivo', 'es_cuenta_por_cobrar' => true,
        ]]);
        $normalized = $this->invokeKardex('normalizeKardexRows', $rows);
        $pdfRows = $this->invokeKardex('buildPdfRows', $normalized);
        $viewRows = $pdfRows->map(fn (array $row): array => $this->invokeKardex('formatKardexViewRow', $row, [], [], []));
        $metrics = $this->invokeKardex('summarizeKardexPaymentMetrics', $viewRows);

        $this->assertSame('CUF123', $pdfRows->first()['cuf']);
        $this->assertSame(1, $metrics['ventasCobradas']);
        $this->assertSame(20.0, $metrics['montoVentasCobradas']);
    }

    public function test_excel_totals_use_the_same_categories_for_personal_and_branch_sheets(): void
    {
        $rows = $this->rows();
        foreach ([false, true] as $regional) {
            $report = [
                'visibleRows' => $rows,
                'filters' => ['to' => '2026-12-21'],
                'isRegionalKardex' => $regional,
                'cashierSections' => collect([['sheet_name' => 'Cajero', 'rows' => $rows]]),
            ];
            $book = $this->invokeKardex('buildKardexSpreadsheet', $report);
            $this->assertCount($regional ? 2 : 1, $book->getAllSheets());

            foreach ($book->getAllSheets() as $sheet) {
                $totalRow = null;
                foreach ($sheet->getColumnIterator('A', 'A') as $column) {
                    foreach ($column->getCellIterator() as $cell) {
                        if (str_contains((string) $cell->getValue(), 'TOTAL VENTAS COBRADAS')) {
                            $totalRow = $cell->getRow();
                            break 2;
                        }
                    }
                }
                $this->assertNotNull($totalRow);
                $this->assertEquals(100, $sheet->getCell('L' . $totalRow)->getCalculatedValue());
                $this->assertStringContainsString('4 ventas', (string) $sheet->getCell('A' . $totalRow)->getCalculatedValue());
            }
        }
    }
}
