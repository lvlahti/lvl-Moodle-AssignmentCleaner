<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_assignmentcleaner;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Options\PageMargin;
use OpenSpout\Writer\XLSX\Options\PageOrientation;
use OpenSpout\Writer\XLSX\Options\PageSetup;
use OpenSpout\Writer\XLSX\Options\PaperSize;
use OpenSpout\Writer\XLSX\Writer;

defined('MOODLE_INTERNAL') || die();

final class rankbook {
    public static function download(array $groups): void {
        global $CFG;
        require_once($CFG->libdir . '/filelib.php');
        $path = make_request_directory() . '/rankings.xlsx';
        self::write($groups, $path);
        send_temp_file($path, 'assignment-usage-' . date('Y-m-d') . '.xlsx');
    }

    public static function write(array $groups, string $path): void {
        $t = fn($key) => get_string($key, 'local_assignmentcleaner');
        $options = new Options();
        $options->setTempFolder(make_request_directory());
        $base = (new Style())->setFontName('Vazirmatn')->setFontSize(10)->setFontColor('233B50')
            ->setCellVerticalAlignment('center');
        $options->DEFAULT_ROW_STYLE = clone $base;
        $options->setPageSetup(new PageSetup(PageOrientation::LANDSCAPE, PaperSize::A4, 0, 1));
        $options->setPageMargin(new PageMargin(.25, .25, .25, .25));
        $title = (clone $base)->setFontSize(14)->setFontBold();
        $subtitle = (clone $base)->setFontBold()->setFontColor('336B87');
        $header = (clone $base)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('233B50')
            ->setCellAlignment('center');
        $styles = [];
        foreach (['FFFFFF', 'EBF3F7'] as $colour) {
            $line = (clone $base)->setBackgroundColor($colour);
            $styles[] = [(clone $line)->setCellAlignment('center'),
                (clone $line)->setShouldWrapText()->setCellAlignment(right_to_left() ? 'right' : 'left'),
                (clone $line)->setFormat('#,##0')->setCellAlignment('right'),
                (clone $line)->setFormat('#,##0.0000')->setCellAlignment('right')];
        }
        $writer = new Writer($options);
        $writer->openToFile($path);
        $first = true;
        foreach ($groups as $key => $entries) {
            $offset = 0;
            do {
                $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
                $first = false;
                $page = $offset ? '_' . (1 + intdiv($offset, 1048571)) : '';
                $name = $t(match ($key) {
                    'byfile' => 'rankfiles',
                    'bystudent' => 'rankstudents',
                    default => $key,
                }) . $page;
                $sheet->setName($name);
                $sheet->setSheetView((new SheetView())->setRightToLeft(right_to_left())->setShowGridLines(false)
                    ->setFreezeRow(6));
                $n = min(count($entries) - $offset, 1048571);
                $sheet->setAutoFilter(new AutoFilter(1, 5, 5, 5 + $n));
                $sheet->setPrintTitleRows('$1:$5');
                foreach ([2, 12, 68, 19, 24, 24] as $i => $width) {
                    $sheet->setColumnWidth($width, $i + 1);
                }
                $writer->addRow(Row::fromValues([null]));
                $writer->addRow(Row::fromValues([null, null, $t('ranktitle')], $title)->setHeight(30));
                $writer->addRow(Row::fromValues([null, null, $name], $subtitle)->setHeight(21));
                $writer->addRow(Row::fromValues([null])->setHeight(6));
                $writer->addRow(Row::fromValues([null, $t('rankno'), $t('rankname'), $t('filecount'),
                    $t('rankbytes'), $t('rankmb')], $header)->setHeight(26));
                for ($i = 0; $i < $n; $i++) {
                    $entry = $entries[$offset + $i];
                    [$rank, $text, $integer, $decimal] = $styles[$i % 2];
                    $cells = [Cell::fromValue(null), Cell::fromValue($offset + $i + 1, $rank),
                        new StringCell($entry['label'], $text), Cell::fromValue($entry['files'], $integer),
                        Cell::fromValue($entry['bytes'], $integer), Cell::fromValue($entry['bytes'] / 1048576, $decimal)];
                    $writer->addRow((new Row($cells))->setHeight(21 * ceil(max(1, \core_text::strlen($entry['label'])) / 56)));
                }
                $offset += $n;
            } while ($offset < count($entries));
        }
        $writer->close();
    }
}
