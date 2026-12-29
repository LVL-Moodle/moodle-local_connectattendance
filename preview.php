<?php
defined('MOODLE_INTERNAL') || die();

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// These workbooks only merge cells horizontally. Read their formatted values without evaluating user text.
echo '<section id="lca-preview"><h3>پیش‌نمایش</h3>';
foreach ($book->getWorksheetIterator() as $sheetindex=>$sheet) {
    $title = s($sheet->getTitle());
    echo '<details class="lca-sheet"'.(!$personal || !$sheetindex ? ' open' : '').'><summary>'.$title.'</summary>';
    echo '<div class="lca-zoom" role="group" aria-label="بزرگ‌نمایی جدول">'.
        '<button type="button" aria-label="بزرگ‌تر" data-step="10">+</button>'.
        '<button type="button" aria-label="اندازه اصلی" data-step="0">۱۰۰٪</button>'.
        '<button type="button" aria-label="کوچک‌تر" data-step="-10">−</button></div>';
    echo '<div class="lca-scroll" tabindex="0"><table aria-label="'.$title.'"><thead>';
    $spans = [];
    foreach ($sheet->getMergeCells() as $range) {
        [[$left,$top],[$right]] = Coordinate::rangeBoundaries($range);
        $spans[$top][$left] = $right-$left+1;
    }
    $cols = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
    $lastrow = $sheet->getHighestDataRow();
    $header = $personal ? 5 : 4;
    for ($row=1;$row<=$lastrow;$row++) {
        if ($row===$header+1) {
            echo '</thead><tbody>';
        }
        echo '<tr>';
        $tag = $row <= $header ? 'th' : 'td';
        for ($col=1;$col<=$cols;$col+=$span) {
            $span = $spans[$row][$col] ?? 1;
            $cell = $sheet->getCell([$col,$row]);
            if ($col===1 && $cell->isFormula()) {
                echo '<td>'.($row-$header).'</td>';
                continue;
            }
            $value = $cell->getValue();
            $style = '';
            if ($row <= $header) {
                $color = $cell->getStyle()->getFill()->getStartColor()->getRGB();
                $style = ' style="background-color:#'.s($color).'"';
            } else if ($personal && $col===3) {
                $style = ' style="font-weight:bold;color:#'.s($cell->getStyle()->getFont()->getColor()->getRGB()).'"';
            }
            $text = is_numeric($value) && !is_string($value) ? $cell->getFormattedValue() : (string)$value;
            echo '<'.$tag.' colspan="'.$span.'"'.$style.'>'.s($text).'</'.$tag.'>';
        }
        echo '</tr>';
    }
    echo ($lastrow>$header ? '</tbody>' : '</thead>').'</table></div></details>';
}
echo '</section>';
$book->disconnectWorksheets();
