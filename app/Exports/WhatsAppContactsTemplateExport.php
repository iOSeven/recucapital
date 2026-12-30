<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class WhatsAppContactsTemplateExport extends StringValueBinder implements FromArray, WithColumnFormatting, WithCustomValueBinder, WithHeadings
{
    public function array(): array
    {
        return [
            ['María Ejemplo', '+5215512345678', '1500.00', '120.00', '60%'],
        ];
    }

    public function headings(): array
    {
        return ['nombre', 'telefono', 'monto', 'pago_unico', 'descuento'];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => NumberFormat::FORMAT_TEXT,
            'C' => NumberFormat::FORMAT_TEXT,
            'D' => NumberFormat::FORMAT_TEXT,
            'E' => NumberFormat::FORMAT_TEXT,
        ];
    }
}
