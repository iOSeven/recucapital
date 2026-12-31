<?php

namespace App\Imports\SmartRoute;

use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Row;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

class LocationRowsImport extends StringValueBinder implements OnEachRow, WithCustomValueBinder, WithHeadingRow
{
    public array $rows = [];

    public function onRow(Row $row): void
    {
        $this->rows[$row->getIndex()] = $row->toArray();
    }
}
