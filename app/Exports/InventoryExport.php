<?php

namespace App\Exports;

use App\Models\Product;
use App\Support\InventoryColumns;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Every product as an Excel file that InventoryImport can read again. */
class InventoryExport
{
    private const WIDTHS = ['sku' => 18, 'name' => 36, 'variant' => 28, 'category' => 18, 'price' => 14, 'sale_price' => 16, 'cost' => 14, 'stock' => 10, 'low_stock' => 15, 'is_visible' => 20];

    private const FORMATS = ['price' => '"$"#,##0.00', 'sale_price' => '"$"#,##0.00', 'cost' => '"$"#,##0.00', 'stock' => '#,##0;[Red]-#,##0', 'low_stock' => '#,##0'];

    public function __construct(private bool $seesCost) {}

    public function save(string $file): void
    {
        $titles = $this->seesCost ? InventoryColumns::TITLES : array_diff_key(InventoryColumns::TITLES, ['cost' => 0]);
        $products = Product::query()->join('categories', 'categories.id', '=', 'products.category_id')
            ->orderBy('categories.sort_order')->orderBy('categories.id')->orderBy('products.name')->orderBy('products.id')
            ->get(['products.*', 'categories.name as category_name']);

        $book = new Spreadsheet;
        // The same letters as in the sales report.
        $book->getDefaultStyle()->getFont()->setName('Leelawadee UI')->setSize(11);
        $sheet = $book->getActiveSheet()->setTitle('ទំនិញ');
        $sheet->fromArray(array_values($titles));
        $last = $products->count() + 1;

        foreach ($products as $i => $product) {
            foreach (array_keys($titles) as $c => $column) {
                $value = match ($column) {
                    'name' => $product->title(),
                    'category' => $product->category_name,
                    'is_visible' => $product->is_visible ? 'បាទ' : 'ទេ',
                    default => $product->$column,
                };
                // As text, or Excel would turn 000504 into 504 and run a name that starts with «=».
                $sheet->getCell([$c + 1, $i + 2])->setValueExplicit($value, match (true) {
                    $value === null => DataType::TYPE_NULL,
                    is_string($value) => DataType::TYPE_STRING,
                    default => DataType::TYPE_NUMERIC,
                });
            }
        }

        foreach (array_keys($titles) as $c => $column) {
            $letter = Coordinate::stringFromColumnIndex($c + 1);
            $sheet->getColumnDimension($letter)->setWidth(self::WIDTHS[$column]);
            $sheet->getStyle("{$letter}1:{$letter}{$last}")->getNumberFormat()->setFormatCode(self::FORMATS[$column] ?? '@');
        }
        $end = Coordinate::stringFromColumnIndex(count($titles));
        $head = $sheet->getStyle("A1:{$end}1");
        $head->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $head->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0B0B0C');
        $head->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->freezePane('C2');
        $sheet->setAutoFilter("A1:{$end}{$last}");
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(1, 1);

        (new Xlsx($book))->save($file);
        $book->disconnectWorksheets();
    }
}
