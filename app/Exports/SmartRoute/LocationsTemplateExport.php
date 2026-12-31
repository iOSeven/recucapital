<?php

namespace App\Exports\SmartRoute;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class LocationsTemplateExport extends StringValueBinder implements FromArray, WithColumnFormatting, WithCustomValueBinder, WithHeadings
{
    public function array(): array
    {
        return [
            ['Cliente Ejemplo', '18.895000', '-96.935000', 'Centro', '+5215512345678', 'alta', 'Visitar por la mañana'],
        ];
    }

    public function headings(): array
    {
        return ['nombre', 'latitud', 'longitud', 'direccion', 'telefono', 'prioridad', 'observaciones'];
    }

    public function columnFormats(): array
    {
        return array_fill_keys(range('A', 'G'), NumberFormat::FORMAT_TEXT);
    }
}
