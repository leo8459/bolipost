<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class PendingDeliveryExport implements WithMultipleSheets
{
    public function __construct(private readonly array $data) {}

    public function sheets(): array
    {
        $subtitle = $this->data['departmentLabel'].' · '.$this->data['period'];
        $sheets = [new PendingDeliverySummarySheet($this->data['sections'], $subtitle)];

        foreach ($this->data['sections'] as $key => $section) {
            $sheets[] = new PendingDeliverySheet($key, $section, $subtitle);
        }

        return $sheets;
    }
}
