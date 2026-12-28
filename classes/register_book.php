<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

final class register_book {
    private const PROBLEMS = ['late'=>'تأخیر','early'=>'تعجیل','gap'=>'حضور ناپیوسته','absence'=>'غیبت'];
    private const COLORS = [['A9D08E','C6E0B4'],['FFD966','FFE699'],['F4B183','F8CBAD']];
    private const LEVELS = ['کامل','قابل قبول','ناقص','ناکافی','غیبت'];

    public static function stats(array $events): array {
        $n = count($events);
        $quality = array_fill(0,5,0);
        foreach ($events as $event) {
            $quality[$event['status']]++;
        }
        $problems = [];
        foreach (['late','early','gap'] as $key) {
            $times = array_column($events,$key);
            $count = count(array_filter($times));
            array_push($problems,$count,$n ? $count/$n : null,array_sum($times)/60);
        }
        return [$problems,array_merge($quality,array_map(fn($v)=>$n ? $v/$n : null,$quality))];
    }

    private static function row($sheet,int $n,array $cells): void {
        foreach ($cells as $i=>$value) {
            if ($value!==null) {
                $sheet->setCellValueExplicit([$i+1,$n],$value,is_string($value)?'s':'n');
            }
        }
    }

    private static function base($sheet,$title,$period,$last,$height) {
        $sheet->setRightToLeft(true);
        $sheet->mergeCells("A1:".$last."1")->mergeCells("A2:".$last."2");
        self::row($sheet,1,[$title]);
        self::row($sheet,2,[$period]);
        $sheet->getDefaultRowDimension()->setRowHeight(23);
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getStyle("A1:$last$height")->applyFromArray([
            'alignment'=>['horizontal'=>'center','vertical'=>'center','wrapText'=>true],
            'font'=>['name'=>'IRANSans(FaNum)','size'=>11,'color'=>['rgb'=>'172132']],
        ]);
        $sheet->getStyle("A1:".$last."1")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("A1:".$last."1")->getFill()->setFillType('solid')->getStartColor()->setRGB('E2EFDA');
        $sheet->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getSheetView()->setZoomScale(85);
    }

    private static function table($sheet,$name,$headers,$start,$data,$widths) {
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $end = $start+max(1,count($data));
        self::row($sheet,$start,$headers);
        $sheet->getRowDimension($start)->setRowHeight(43);
        foreach ($widths as $i=>$width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i+1))->setWidth($width);
        }
        foreach ($data as $i=>$row) {
            $n = $start+1+$i;
            self::row($sheet,$n,$row);
        }
        $table = new Table("A$start:$last$end",$name);
        $table->getStyle()->setTheme('TableStyleLight14')->setShowRowStripes(true);
        $sheet->addTable($table);
        $sheet->freezePane('B'.($start+1));
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1,$start);
        $sheet->getStyle("A$start:$last$end")->getBorders()->getOutline()->setBorderStyle('thin');
    }

    public static function build(array $students,array $records,string $period,bool $individual,callable $date): Spreadsheet {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        if ($individual) {
            $used = [];
            foreach ($students as $id=>[$name,$class]) {
                $clean = trim(str_replace(['\\','/',':','?','*','[',']',"'"],' ',$name)) ?: 'دانش‌آموز';
                $tab = mb_substr($clean,0,31);
                for ($j=2;isset($used[mb_strtolower($tab)]);$j++) {
                    $tab = mb_substr($clean,0,30-strlen((string)$j)).'-'.$j;
                }
                $used[mb_strtolower($tab)] = true;
                $sheet = $book->createSheet()->setTitle($tab);
                $data = [];
                $list = $records[$id]??[];
                usort($list,fn($a,$b)=>$a['stamp']<=>$b['stamp']);
                foreach ($list as $event) {
                    foreach (self::PROBLEMS as $field=>$label) {
                        if ($event[$field]>0) {
                            $data[] = [count($data)+1,$date($event['stamp']),$label,$event['course'],$event[$field]/60];
                        }
                    }
                }
                $end = max(6,5+count($data));
                self::base($sheet,'گزارش جزئیات حضور مشکل‌دار در کلاس‌های غیر حضوری',$period,'E',$end+2);
                $sheet->mergeCells('A3:B3');
                self::row($sheet,3,['نام خانوادگی و نام',null,$name,'کلاس',$class]);
                $sheet->getRowDimension(3)->setRowHeight(38);
                $sheet->getStyle('A3:E3')->getFill()->setFillType('solid')->getStartColor()->setRGB('C6E0B4');
                $sheet->getStyle('A5:E5')->getFill()->setFillType('solid')->getStartColor()->setRGB('A9D08E');
                self::table($sheet,'Issues_'.$id,['ردیف','تاریخ مشکل','نوع مشکل','نام درس','مدت زمان (دقیقه)'],5,$data,[10,30,33,38,25]);
                $sheet->getStyle("E6:E$end")->getNumberFormat()->setFormatCode('0.00');
                $n=$end+1;
                $sheet->mergeCells("A$n:E$n");
                self::row($sheet,$n,[$list ? ($data?'وقفه‌های هر جلسه تجمیع شده‌اند. مدت غیبت با سایر مشکلات جمع نشود.':'در جلسات معتبر مشکلی ثبت نشده است.'):'جلسهٔ معتبری در این بازه یافت نشد.']);
            }
        } else {
            $rows = [[],[]];
            foreach ($students as $id=>[$name,$class]) {
                $list = $records[$id]??[];
                $common = [count($rows[0])+1,$name,$class,count($list)];
                foreach (self::stats($list) as $i=>$values) {
                    $rows[$i][] = array_merge($common,$values);
                }
            }
            foreach (['حضور مشکل‌دار','کیفیت حضور'] as $i=>$label) {
                $sheet = $book->createSheet()->setTitle($label);
                $end = max(5,4+count($students));
                self::base($sheet,'گزارش سیاههٔ '.$label.' دانش‌آموزان در کلاس‌های غیر حضوری',$period,$i?'N':'M',$end);
                $groups = $i ? [[1,3,'مشخصات',0],[4,4,'تعداد کل جلسات',0],[5,9,'کیفیت حضور (تعداد)',2],[10,14,'کیفیت حضور (درصد)',1]]
                    : [[1,3,'مشخصات',0],[4,4,'تعداد کل جلسات',0],[5,7,'تأخیر',1],[8,10,'تعجیل',1],[11,13,'حضور ناپیوسته',2]];
                $headers = ['ردیف','نام خانوادگی و نام','کلاس','جلسات'];
                foreach ($groups as [$a,$b,$title,$color]) {
                    $left = Coordinate::stringFromColumnIndex($a);
                    $right = Coordinate::stringFromColumnIndex($b);
                    if ($a!==$b) {
                        $sheet->mergeCells($left.'3:'.$right.'3');
                    }
                    $sheet->setCellValue($left.'3',$title);
                    foreach (self::COLORS[$color] as $k=>$rgb) {
                        $n=3+$k;
                        $sheet->getStyle("$left$n:$right$n")->getFill()->setFillType('solid')->getStartColor()->setRGB($rgb);
                    }
                    $sheet->getStyle($left.'3:'.$right.$end)->getBorders()->getOutline()->setBorderStyle('thin');
                    if ($a>4) {
                        if ($i) {
                            foreach (self::LEVELS as $level) {
                                $headers[] = $level.($a===5?'':"\u{200B}");
                            }
                        } else {
                            // Excel tables require distinct column names even under grouped headings.
                            $suffix = str_repeat("\u{200B}",intdiv($a-5,3));
                            array_push($headers,'تعداد'.$suffix,'درصد'.$suffix,'دقیقه'.$suffix);
                        }
                    }
                }
                $sheet->getRowDimension(3)->setRowHeight(34);
                self::table($sheet,'Register_'.($i+1),$headers,4,$rows[$i],array_merge([9,32,22,14],array_fill(0,$i?10:9,17)));
                foreach ($i ? ['J','K','L','M','N'] : ['F','I','L'] as $col) {
                    $sheet->getStyle($col.'5:'.$col.$end)->getNumberFormat()->setFormatCode('0.00%');
                }
                foreach ($i ? [] : ['G','J','M'] as $col) {
                    $sheet->getStyle($col.'5:'.$col.$end)->getNumberFormat()->setFormatCode('0.00');
                }
            }
        }
        $book->setActiveSheetIndex(0);
        return $book;
    }
}
