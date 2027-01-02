<?php

namespace App\Exports;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Axis;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\ChartColor;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\GridLines;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** The sales report as an Excel file: summary, days, invoices and products, each ready to print on A4. */
class SalesReport
{
    private const INK = '0B0B0C';

    private const SOFT = '5A5A61';

    private const LINE = 'DFDFE3';

    private const MIST = 'F4F4F6';

    private const WARN = '825300';

    private const METHODS = ['cash' => 'សាច់ប្រាក់', 'aba' => 'KHQR ABA', 'acleda' => 'KHQR AC', 'cod' => 'បង់ពេលទទួលទំនិញ', 'other' => 'ផ្សេងៗ'];

    private const CHANNELS = ['shop' => 'នៅហាង', 'facebook' => 'Facebook', 'telegram' => 'Telegram', 'tiktok' => 'TikTok', 'phone' => 'ទូរស័ព្ទ', 'website' => 'Website'];

    // Zero is a dash, so the days and columns with money stand out.
    private const FORMATS = [
        'usd' => '"$"#,##0.00;[Red]-"$"#,##0.00;"–"',
        'int' => '#,##0;-#,##0;"–"',
        'pct' => '0%',
        'date' => 'dd/mm/yyyy',
        'datetime' => 'dd/mm/yyyy hh:mm',
        'text' => '@',
        'no' => '0',
    ];

    private Spreadsheet $book;

    private string $shop;

    /**
     * @param  array  $report  what the report page shows, with every product
     * @param  Collection  $sales  the invoices behind it, oldest first
     */
    public function __construct(
        private array $report,
        private Collection $sales,
        private Carbon $from,
        private Carbon $to,
        private bool $seesCost,
        private string $by,
    ) {
        $this->shop = Setting::values()['shop_name'];
    }

    public function save(string $file): void
    {
        $this->book = new Spreadsheet;
        // Comes with Windows and has Khmer letters, so the file looks the same on other computers.
        $this->book->getDefaultStyle()->getFont()->setName('Leelawadee UI')->setSize(11)->getColor()->setRGB(self::INK);
        $this->book->getDefaultStyle()->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $this->book->getProperties()->setCreator($this->shop)->setTitle('របាយការណ៍លក់ '.$this->period());

        $summary = $this->book->getActiveSheet()->setTitle('សង្ខេប');
        $days = $this->days();
        $this->invoices();
        $this->products();
        $this->categories();
        if ($this->spent()) {
            $this->expenses();
        }
        $this->summary($summary, $days);
        $this->book->setActiveSheetIndex(0);

        $writer = new Xlsx($this->book);
        $writer->setIncludeCharts(true);
        $writer->save($file);
        $this->book->disconnectWorksheets();
    }

    private function summary(Worksheet $sheet, array $days): void
    {
        $totals = $this->report['totals'];
        $orders = $totals['orders'];
        foreach (['A' => 2, 'B' => 27, 'C' => 20, 'D' => 20, 'E' => 20, 'F' => 20] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        $this->heading($sheet, 'B', 'របាយការណ៍លក់', true);

        $cards = array_filter([
            ['ចំណូល', $totals['revenue'], 'usd'],
            $this->seesCost ? ['ចំណេញ', $totals['profit'], 'usd'] : null,
            ['វិក្កយបត្រ', $orders, 'int'],
            ['មធ្យមក្នុង 1 វិក្កយបត្រ', $orders ? round($totals['revenue'] / $orders, 2) : 0, 'usd'],
            ['បានបញ្ចុះតម្លៃ', $totals['discount'], 'usd'],
        ]);
        foreach (array_values($cards) as $i => [$label, $value, $format]) {
            $column = chr(ord('B') + $i);
            $sheet->setCellValue("{$column}6", $label)->setCellValue("{$column}7", $value);
            $sheet->getStyle("{$column}6")->getFont()->setSize(10)->getColor()->setRGB(self::SOFT);
            $sheet->getStyle("{$column}7")->getFont()->setSize(18)->setBold(true);
            $sheet->getStyle("{$column}7")->getNumberFormat()->setFormatCode(str_replace('"–"', $format === 'usd' ? '"$"0.00' : '0', self::FORMATS[$format]));
            $card = $sheet->getStyle("{$column}6:{$column}7");
            $card->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
            $card->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::MIST);
            $card->getBorders()->getRight()->setBorderStyle(Border::BORDER_THICK)->getColor()->setRGB('FFFFFF');
        }
        $sheet->getRowDimension(6)->setRowHeight(26);
        $sheet->getRowDimension(7)->setRowHeight(34);

        $row = 9;
        if ($this->seesCost && $this->report['without_cost'] > 0) {
            $sheet->setCellValue("B{$row}", "ចំណាំ៖ ទំនិញលក់ចេញ {$this->report['without_cost']} មុខ មិនទាន់មានថ្លៃដើម ដូច្នេះចំណេញពិតទាបជាងនេះ។");
            $sheet->getStyle("B{$row}")->getFont()->setSize(10)->getColor()->setRGB(self::WARN);
            $row += 2;
        }

        // Money by where it went
        $payments = $this->report['payments'];
        $this->section($sheet, $row, 'ប្រាក់តាមវិធីបង់');
        $first = $row + 2;
        $this->head($sheet, $row + 1, ['វិធីបង់ប្រាក់', 'វិក្កយបត្រ', 'ទឹកប្រាក់', 'ភាគរយ'], ['text', 'int', 'usd', 'pct']);
        $rows = array_filter(['cash', 'aba', 'acleda', 'other'], fn ($key) => $key !== 'other' || $payments[$key]['orders']);
        $row = $first;
        foreach ($rows as $key) {
            $this->line($sheet, $row++, [self::METHODS[$key], $payments[$key]['orders'], $payments[$key]['revenue']]);
        }
        $received = $row++;
        $last = $received - 1;
        $this->line($sheet, $received, ['ប្រាក់ទទួលបាន', "=SUM(C{$first}:C{$last})", "=SUM(D{$first}:D{$last})"], bold: true);
        $this->line($sheet, $row++, ['នៅជំពាក់', $payments['unpaid']['orders'], $payments['unpaid']['revenue']]);
        if ($payments['unpaid']['revenue'] > 0) {
            $sheet->getStyle('B'.($row - 1).':E'.($row - 1))->getFont()->getColor()->setRGB(self::WARN);
        }
        $all = $row;
        $this->line($sheet, $all, ['ចំណូលសរុប', "=C{$received}+C".($all - 1), "=D{$received}+D".($all - 1)]);
        $this->total($sheet, "B{$all}:E{$all}");
        $this->shares($sheet, $first, $all, $all);
        if ($this->spent()) {
            $this->line($sheet, ++$row, ['ចំណាយ', null, $totals['expenses']]);
            $this->line($sheet, ++$row, ['នៅសល់ (ចំណូល ដក ចំណាយ)', null, "=D{$all}-D".($row - 1)], bold: true);
        }

        // Where the customers came from
        $row += 2;
        $this->section($sheet, $row, 'លក់តាម');
        $this->head($sheet, $row + 1, ['កន្លែងលក់', 'វិក្កយបត្រ', 'ទឹកប្រាក់', 'ភាគរយ'], ['text', 'int', 'usd', 'pct']);
        $first = $row += 2;
        foreach ($this->report['channels'] as $channel) {
            $this->line($sheet, $row++, [self::CHANNELS[$channel->name] ?? $channel->name, (int) $channel->orders, (float) $channel->revenue]);
        }
        if ($row > $first) {
            $this->line($sheet, $row, ['សរុប', "=SUM(C{$first}:C".($row - 1).')', "=SUM(D{$first}:D".($row - 1).')']);
            $this->total($sheet, "B{$row}:E{$row}");
            $this->shares($sheet, $first, $row, $row);
        }

        [$firstDay, $lastDay, $totalColumn] = $days;
        if ($lastDay > $firstDay) {
            $this->chart($sheet, $row + 2, $firstDay, $lastDay, $totalColumn);
            $row += 17;
        }
        $this->page($sheet, "A1:F{$row}", PageSetup::ORIENTATION_PORTRAIT);
        $sheet->getPageSetup()->setFitToHeight(1);
    }

    /** @return array{int, int, string} first and last row of the days, and the column with their total */
    private function days(): array
    {
        $days = collect($this->report['daily']);
        $sold = $days->keys()->filter(fn ($i) => $days[$i]['orders'] > 0 || $days[$i]['expenses'] > 0);
        // Leave out the empty days at both ends.
        $days = $sold->isEmpty() ? collect() : $days->slice($sold->first(), $sold->last() - $sold->first() + 1)->values();
        $other = fn ($d) => round($d['revenue'] - $d['cash'] - $d['aba'] - $d['acleda'] - $d['unpaid'], 2);
        $hasOther = $days->contains(fn ($d) => $other($d) > 0);

        $columns = array_values(array_filter([
            ['ថ្ងៃ', 14, 'date'], ['វិក្កយបត្រ', 13, 'int'], ['សាច់ប្រាក់', 16, 'usd'], ['KHQR ABA', 16, 'usd'], ['KHQR AC', 16, 'usd'],
            $hasOther ? ['ផ្សេងៗ', 16, 'usd'] : null, ['នៅជំពាក់', 16, 'usd'], ['សរុប', 17, 'usd'],
        ]));
        $total = Coordinate::stringFromColumnIndex(count($columns));
        if ($this->spent()) {
            array_push($columns, ['ចំណាយ', 16, 'usd'], ['នៅសល់', 17, 'usd']);
        }
        $rows = $days->map(fn ($d) => [
            Date::PHPToExcel(Carbon::parse($d['date'])), $d['orders'], $d['cash'], $d['aba'], $d['acleda'], ...($hasOther ? [$other($d)] : []), $d['unpaid'], $d['revenue'],
            ...($this->spent() ? [$d['expenses'], round($d['revenue'] - $d['expenses'], 2)] : []),
        ]);
        [$first, $last] = $this->table('ប្រចាំថ្ងៃ', 'ប្រាក់ប្រចាំថ្ងៃ', $columns, $rows);

        return [$first, $last, $total];
    }

    private function invoices(): void
    {
        $columns = [
            ['លេខវិក្កយបត្រ', 16, 'text'], ['ថ្ងៃម៉ោង', 18, 'datetime'], ['អតិថិជន', 24, 'text'], ['ទូរស័ព្ទ', 16, 'text'], ['អ្នកលក់', 18, 'text'], ['លក់តាម', 12, 'text'],
            ['បង់តាម', 20, 'text'], ['ស្ថានភាព', 15, 'text'], ['ចំនួន', 12, 'int'], ['តម្លៃទំនិញ', 14, 'usd'], ['បញ្ចុះតម្លៃ', 14, 'usd'], ['សរុប', 14, 'usd'],
            ...($this->seesCost ? [['ថ្លៃដើម', 14, 'usd'], ['ចំណេញ', 14, 'usd']] : []),
        ];
        $rows = $this->sales->map(fn ($sale) => [
            $sale->invoice_no, Date::PHPToExcel($sale->sold_at), $sale->customer?->name ?? 'អតិថិជនទូទៅ', $sale->customer?->phone, $sale->user?->name,
            self::CHANNELS[$sale->channel] ?? $sale->channel,
            $sale->status === 'unpaid' && $sale->payment_method !== 'cod' ? '–' : (self::METHODS[$sale->payment_method] ?? 'KHQR'),
            $sale->status === 'paid' ? 'បង់រួច' : 'មិនទាន់បង់', (int) $sale->items_count, $sale->subtotal, $sale->discount, $sale->total,
            ...($this->seesCost ? [$sale->cost_total, round($sale->total - $sale->cost_total, 2)] : []),
        ]);
        [$first, , $sheet] = $this->table('វិក្កយបត្រ', 'វិក្កយបត្រទាំងអស់', $columns, $rows, filter: true);
        foreach ($this->sales->values() as $i => $sale) {
            if ($sale->status === 'unpaid') {
                $sheet->getStyle('H'.($first + $i))->getFont()->setBold(true)->getColor()->setRGB(self::WARN);
            }
        }
    }

    private function products(): void
    {
        $columns = [
            ['ល.រ', 8, 'no'], ['ទំនិញ', 52, 'text'], ['ចំនួនលក់', 14, 'int'], ['ចំណូល', 17, 'usd'],
            ...($this->seesCost ? [['ថ្លៃដើម', 17, 'usd'], ['ចំណេញ', 17, 'usd']] : []),
        ];
        $rows = collect($this->report['products'])->values()->map(fn ($p, $i) => [
            $i + 1, $p->name, (int) $p->qty, (float) $p->revenue,
            ...($this->seesCost ? [round($p->revenue - $p->profit, 2), (float) $p->profit] : []),
        ]);
        $this->table('ទំនិញលក់ដាច់', 'ទំនិញលក់ដាច់ (មុនដកបញ្ចុះតម្លៃលើវិក្កយបត្រ)', $columns, $rows);
    }

    private function categories(): void
    {
        $columns = [
            ['ល.រ', 8, 'no'], ['ប្រភេទ', 36, 'text'], ['ចំនួនលក់', 14, 'int'], ['ចំណូល', 17, 'usd'],
            ...($this->seesCost ? [['ថ្លៃដើម', 17, 'usd'], ['ចំណេញ', 17, 'usd']] : []),
        ];
        $rows = collect($this->report['categories'])->values()->map(fn ($c, $i) => [
            $i + 1, $c->name, (int) $c->qty, (float) $c->revenue,
            ...($this->seesCost ? [round($c->revenue - $c->profit, 2), (float) $c->profit] : []),
        ]);
        $this->table('ប្រភេទលក់ដាច់', 'ប្រភេទលក់ដាច់ (មុនដកបញ្ចុះតម្លៃលើវិក្កយបត្រ)', $columns, $rows);
    }

    private function spent(): bool
    {
        return $this->report['totals']['expenses_count'] > 0;
    }

    private function expenses(): void
    {
        $columns = [['ថ្ងៃ', 14, 'date'], ['Note', 60, 'text'], ['បង់ជារៀល', 17, 'int'], ['ចំណាយ', 17, 'usd'], ['អ្នកកត់', 20, 'text']];
        $rows = collect($this->report['expenses'])->reverse()->values()->map(fn ($e) => [
            Date::PHPToExcel(Carbon::parse($e->spent_on)), $e->note, $e->riel, $e->amount, $e->user?->name,
        ]);
        $this->table('ចំណាយ', 'ចំណាយ', $columns, $rows);
    }

    /**
     * One sheet with a heading, a table and a total line under it.
     *
     * @return array{int, int, Worksheet} first row, last row, sheet
     */
    private function table(string $tab, string $title, array $columns, Collection $rows, bool $filter = false): array
    {
        $sheet = $this->book->createSheet()->setTitle($tab);
        $this->heading($sheet, 'A', $title);
        foreach ($columns as $i => [, $width]) {
            $sheet->getColumnDimensionByColumn($i + 1)->setWidth($width);
        }
        $this->head($sheet, 5, array_column($columns, 0), array_column($columns, 2), 'A');
        $end = Coordinate::stringFromColumnIndex(count($columns));
        [$first, $last] = [6, 5 + max(1, $rows->count())];

        if ($rows->isEmpty()) {
            $sheet->setCellValue('A6', 'គ្មានការលក់ក្នុងរយៈពេលនេះទេ');
            $this->page($sheet, "A1:{$end}6", PageSetup::ORIENTATION_LANDSCAPE);

            return [$first, $last, $sheet];
        }

        $row = $first;
        foreach ($rows as $values) {
            foreach ($values as $i => $value) {
                $this->put($sheet, $i + 1, $row, $value, $columns[$i][2]);
            }
            $row++;
        }
        foreach ($columns as $i => [, , $format]) {
            $column = Coordinate::stringFromColumnIndex($i + 1);
            $style = $sheet->getStyle("{$column}{$first}:{$column}{$row}");
            $style->getNumberFormat()->setFormatCode(self::FORMATS[$format]);
            $style->getAlignment()->setHorizontal($this->side($format))->setIndent(1);
            if (in_array($format, ['usd', 'int'], true)) {
                // 109 adds up only the rows that are showing, so the total follows the filter.
                $sheet->setCellValue("{$column}{$row}", ($filter ? '=SUBTOTAL(109,' : '=SUM(')."{$column}{$first}:{$column}{$last})");
            }
        }
        $sheet->getStyle("A{$first}:{$end}{$last}")->getBorders()->getHorizontal()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::LINE);
        $sheet->setCellValue('A'.$row, 'សរុប');
        $sheet->getStyle('A'.$row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        $this->total($sheet, "A{$row}:{$end}{$row}");
        if ($filter) {
            $sheet->setAutoFilter("A5:{$end}{$last}");
            // Room for the filter arrow at the right of each label.
            foreach ($columns as $i => [, , $format]) {
                $sheet->getStyle([$i + 1, 5])->getAlignment()->setIndent($this->side($format) === Alignment::HORIZONTAL_RIGHT ? 2 : 1);
            }
        }
        $sheet->freezePane('A6');
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(5, 5);
        $this->page($sheet, "A1:{$end}{$row}", count($columns) > 8 ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);

        return [$first, $last, $sheet];
    }

    private function heading(Worksheet $sheet, string $column, string $title, bool $logo = false): void
    {
        $sheet->setShowGridlines(false);
        $sheet->getDefaultRowDimension()->setRowHeight(21);
        if ($logo) {
            $picture = new Drawing;
            $picture->setName($this->shop)->setPath(public_path('images/logo-full.png'))->setHeight(74)
                ->setCoordinates('F1')->setOffsetX(12)->setOffsetY(6)->setWorksheet($sheet);
        }
        $sheet->setCellValueExplicit("{$column}1", $title, DataType::TYPE_STRING);
        $sheet->getStyle("{$column}1")->getFont()->setSize(18)->setBold(true);
        $sheet->getRowDimension(1)->setRowHeight(34);
        $sheet->setCellValueExplicit("{$column}2", "{$this->shop} · {$this->period()}", DataType::TYPE_STRING);
        $sheet->setCellValueExplicit("{$column}3", 'ទាញយក '.now()->format('d/m/Y H:i')." ដោយ {$this->by}", DataType::TYPE_STRING);
        $sheet->getStyle("{$column}3")->getFont()->setSize(10)->getColor()->setRGB(self::SOFT);
    }

    private function section(Worksheet $sheet, int $row, string $title): void
    {
        $sheet->setCellValue("B{$row}", $title);
        $sheet->getStyle("B{$row}")->getFont()->setSize(13)->setBold(true);
        $sheet->getRowDimension($row)->setRowHeight(27);
    }

    private function head(Worksheet $sheet, int $row, array $labels, array $formats, string $from = 'B'): void
    {
        $start = Coordinate::columnIndexFromString($from);
        foreach ($labels as $i => $label) {
            $sheet->setCellValue([$start + $i, $row], $label);
            $sheet->getStyle([$start + $i, $row])->getAlignment()->setHorizontal($this->side($formats[$i]))->setIndent(1);
        }
        $style = $sheet->getStyle([$start, $row, $start + count($labels) - 1, $row]);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::INK);
        $sheet->getRowDimension($row)->setRowHeight(27);
    }

    /** One line of a summary table: name, invoices, money. */
    private function line(Worksheet $sheet, int $row, array $values, bool $bold = false): void
    {
        foreach (['text', 'int', 'usd'] as $i => $format) {
            $this->put($sheet, $i + 2, $row, $values[$i], $format);
            $style = $sheet->getStyle([$i + 2, $row]);
            $style->getNumberFormat()->setFormatCode(self::FORMATS[$format]);
            $style->getAlignment()->setHorizontal($this->side($format))->setIndent(1);
        }
        $style = $sheet->getStyle("B{$row}:E{$row}");
        $style->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::LINE);
        $style->getFont()->setBold($bold);
    }

    private function shares(Worksheet $sheet, int $first, int $last, int $total): void
    {
        for ($row = $first; $row <= $last; $row++) {
            $sheet->setCellValue("E{$row}", "=IF(D\${$total}=0,0,D{$row}/D\${$total})");
        }
        $style = $sheet->getStyle("E{$first}:E{$last}");
        $style->getNumberFormat()->setFormatCode(self::FORMATS['pct']);
        $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setIndent(1);
    }

    private function total(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::MIST);
        $style->getBorders()->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setRGB(self::INK);
        $sheet->getRowDimension($sheet->getCell(strtok($range, ':'))->getRow())->setRowHeight(25);
    }

    /** Names and phone numbers go in as plain text: never as a formula, and without losing the first zero. */
    private function put(Worksheet $sheet, int $column, int $row, mixed $value, string $format): void
    {
        if ($value === null) {
            return;
        }
        $format === 'text'
            ? $sheet->setCellValueExplicit([$column, $row], (string) $value, DataType::TYPE_STRING)
            : $sheet->setCellValue([$column, $row], $value);
    }

    private function side(string $format): string
    {
        return in_array($format, ['usd', 'int', 'pct'], true) ? Alignment::HORIZONTAL_RIGHT : Alignment::HORIZONTAL_LEFT;
    }

    private function chart(Worksheet $sheet, int $row, int $firstDay, int $lastDay, string $column): void
    {
        $this->section($sheet, $row, 'ចំណូលតាមថ្ងៃ');
        $count = $lastDay - $firstDay + 1;
        $values = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'ប្រចាំថ្ងៃ'!\${$column}\${$firstDay}:\${$column}\${$lastDay}", '"$"#,##0', $count);
        $values->setFillColor(self::INK);
        $series = new DataSeries(
            DataSeries::TYPE_BARCHART, DataSeries::GROUPING_CLUSTERED, [0],
            [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, "'ប្រចាំថ្ងៃ'!\${$column}\$5", null, 1)],
            [new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, "'ប្រចាំថ្ងៃ'!\$A\${$firstDay}:\$A\${$lastDay}", 'dd/mm', $count)],
            [$values],
        );
        $series->setPlotDirection(DataSeries::DIRECTION_COL);

        $days = new Axis;
        $days->setAxisNumberProperties('dd/mm'); // not "numeric": that would count 0, 5, 10… instead of showing the days
        $money = new Axis;
        $money->setAxisNumberProperties('"$"#,##0', true);
        $grid = new GridLines;
        $grid->setLineColorProperties(self::LINE, null, ChartColor::EXCEL_COLOR_TYPE_RGB);
        $money->setMajorGridlines($grid);
        $chart = new Chart('daily', null, null, new PlotArea(null, [$series]), true, DataSeries::EMPTY_AS_GAP, null, null, $days, $money);
        $chart->setAutoTitleDeleted(true);
        $chart->setNoBorder(true);
        $chart->setTopLeftPosition('B'.($row + 1));
        $chart->setBottomRightPosition('G'.($row + 14));
        $sheet->addChart($chart);
    }

    private function page(Worksheet $sheet, string $area, string $orientation): void
    {
        $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation($orientation)
            ->setFitToWidth(1)->setFitToHeight(0)->setHorizontalCentered(true)->setPrintArea($area);
        $sheet->getPageMargins()->setTop(0.5)->setBottom(0.6)->setLeft(0.4)->setRight(0.4);
        $sheet->getHeaderFooter()->setOddFooter('&L'.str_replace('&', '&&', $this->shop).' · '.$this->period().'&Rទំព័រ &P / &N');
        $sheet->setSelectedCell('A1');
    }

    private function period(): string
    {
        return $this->from->isSameDay($this->to) ? $this->from->format('d/m/Y') : "{$this->from->format('d/m/Y')} – {$this->to->format('d/m/Y')}";
    }
}
