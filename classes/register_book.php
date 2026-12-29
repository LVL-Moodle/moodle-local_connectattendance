<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

final class register_book {
    // Excel column widths from the two school register templates.
    private const IDENTITY_WIDTHS = [10.77734375,14.33203125,17.77734375,11.109375,12.5546875];
    private const ISSUE_WIDTHS = [11,11,11.21875];
    private const QUALITY_WIDTHS = [10.21875,14.109375,11.109375,11.6640625,11];

    private const PROBLEMS = ['late'=>'تأخیر','early'=>'تعجیل','gap'=>'حضور ناپیوسته','absence'=>'غیبت'];
    private const COLORS = [['A9D08E','C6E0B4'],['FFD966','FFE699'],['F4B183','F8CBAD'],['FF6565','FF9797']];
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
        $sheet->getDefaultRowDimension()->setRowHeight(20.4);
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getStyle("A1:$last$height")->applyFromArray([
            'alignment'=>['horizontal'=>'center','vertical'=>'center','wrapText'=>true],
            'font'=>['name'=>'IRANSans(FaNum)','size'=>11,'color'=>['rgb'=>'172132']],
        ]);
        $sheet->getStyle("A1:".$last."1")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("A1:".$last."1")->getFill()->setFillType('solid')->getStartColor()->setRGB('E2EFDA');
        $sheet->getStyle('A2:'.$last.'2')->getAlignment()->setReadOrder(2);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToPage(true)
            ->setFitToWidth(1)->setFitToHeight(1)->setHorizontalCentered(true)
            ->setPrintArea('A1:'.$last.$height);
        $sheet->getPageMargins()->setLeft(0.25)->setRight(0.25)->setTop(0.4)->setBottom(0.4);
        $sheet->getSheetView()->setZoomScale(85);
    }

    private static function table($sheet,$name,$headers,$start,$data,$widths,$numbered=true) {
        $last = Coordinate::stringFromColumnIndex(count($headers));
        $end = $start+max(1,count($data));
        self::row($sheet,$start,$headers);
        $sheet->getRowDimension($start)->setRowHeight(43);
        foreach ($widths as $i=>$width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($i+1))->setWidth($width);
        }
        // Count visible rows through the current worksheet position, independent of sorting.
        $anchor = '$B$'.($start+1);
        $formula = '=SUBTOTAL(103,'.$anchor.':INDEX('.$anchor.':$B$'.$end.',ROW()-'.$start.'))';
        foreach ($data as $i=>$row) {
            $n = $start+1+$i;
            self::row($sheet,$n,$row);
            if ($numbered) {
                $sheet->setCellValue('A'.$n,$formula);
            }
        }
        $table = new Table("A$start:$last$end",$name);
        $table->getStyle()->setTheme('TableStyleLight14')->setShowRowStripes(true);
        $sheet->addTable($table);
        // Stripe by visible sequence so filters and sorting preserve alternating colors.
        // Static fills also work in viewers without conditional formatting.
        $colors = ['E2EFDA','FFFFFF'];
        for ($n=$start+1;$n<=$end;$n++) {
            $sheet->getStyle("A$n:$last$n")->getFill()->setFillType('solid')
                ->getStartColor()->setRGB($colors[($n-$start)%2]);
        }
        $rules = [];
        foreach ($colors as $parity=>$color) {
            $stripe = new Conditional();
            $stripe->setConditionType(Conditional::CONDITION_EXPRESSION);
            $sequence = $numbered ? '$A'.($start+1) : 'SUBTOTAL(103,$A$'.($start+1).':$A'.($start+1).')';
            $stripe->addCondition('MOD('.$sequence.',2)='.$parity);
            $fill = $stripe->getStyle()->getFill();
            $fill->setFillType('solid');
            $fill->getStartColor()->setRGB($color);
            $fill->getEndColor()->setRGB($color);
            $rules[] = $stripe;
        }
        $sheet->getStyle('A'.($start+1).':'.$last.$end)->setConditionalStyles($rules);
        $sheet->freezePane('B'.($start+1));
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1,$start);
        $sheet->getStyle("A$start:$last$end")->getBorders()->getOutline()->setBorderStyle('thin');
    }

    public static function course(array $tables, string $caption): Spreadsheet {
        $book = new Spreadsheet();
        $widths = [[32,24,14,18,15,19,14,14,21,13,15,15,12,12,11,13,11,19],[32,21,16,16,15],[45,57]];
        $inks = ['166534','28843D','996500','E46C0A','FF0000'];
        foreach ($tables as $i=>[$title,$headers,$rows]) {
            $sheet = $i ? $book->createSheet() : $book->getActiveSheet();
            $sheet->setTitle($title);
            $last = Coordinate::stringFromColumnIndex(count($headers));
            $end = 3 + max(1,count($rows));
            self::base($sheet,'گزارش حضور و غیاب · '.$title,$caption,$last,$end);
            $sheet->getRowDimension(2)->setRowHeight(35);
            $percent = array_search('درصد',$headers,true);
            if ($percent!==false) {
                foreach ($rows as $j=>$row) {
                    $rows[$j][$percent] = $row[$percent]/100;
                }
                $col = Coordinate::stringFromColumnIndex($percent+1);
                $sheet->getStyle($col.'4:'.$col.$end)->getNumberFormat()->setFormatCode('0%');
            }
            self::table($sheet,'CourseAttendance'.($i+1),$headers,3,$rows,$widths[$i],false);
            $sheet->getStyle('A3:'.$last.'3')->getFont()->setBold(true);
            foreach ($headers as $j=>$label) {
                $group = match($label) {
                    'شروع محاسبه','پایان محاسبه','زنگ تفریح','مدت مبنا','ورود','خروج','مدت خام'=>'FFE699',
                    'تأخیر','تعجیل','تعداد قطعی','اولین ورود مؤثر','آخرین خروج مؤثر'=>'F8CBAD',
                    'وضعیت پذیرش','درصد','حضور مفید'=>'A9D08E',
                    default=>'C6E0B4',
                };
                $sheet->getStyle([$j+1,3])->getFill()->setFillType('solid')->getStartColor()->setRGB($group);
            }
            foreach ($rows as $j=>$row) {
                $n = 4+$j;
                $sheet->getRowDimension($n)->setRowHeight($i===2 ? 44 : 35);
                if ($i===1) {
                    continue;
                }
                $value = $i===0 ? end($row) : $row[0];
                foreach (calculator::LABELS as $level=>$label) {
                    if (($i===0 && str_starts_with($value,$label)) || ($i===2 && str_ends_with($value,' · '.$label))) {
                        $sheet->getStyle(($i===0?$last:'A').$n)->getFont()->setBold(true)->getColor()->setRGB($inks[$level]);
                        break;
                    }
                }
            }
        }
        $book->setActiveSheetIndex(0);
        return $book;
    }

    public static function build(array $students,array $records,string $period,bool $individual,callable $date): Spreadsheet {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        if ($individual) {
            $used = [];
            foreach ($students as $id=>[$first,$last,$class]) {
                $name = trim($last.' '.$first);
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
                $classlabel = $class === '—' || preg_match('/^کلاس(?:\s|$)/u',$class) ? $class : 'کلاس '.$class;
                $sheet->mergeCells('A3:C3')->mergeCells('D3:E3');
                self::row($sheet,3,['نام دانش آموز: '.$name,null,null,$classlabel]);
                $sheet->getRowDimension(3)->setRowHeight(18);
                $sheet->getRowDimension(4)->setRowHeight(12);
                foreach (['A1:E1','A3:C3','D3:E3'] as $block) {
                    $style = $sheet->getStyle($block);
                    $style->getFill()->setFillType('solid')->getStartColor()->setRGB('DAF2D0');
                    $style->getAlignment()->setWrapText(false)->setShrinkToFit(true);
                }
                $sheet->getStyle('A5:E5')->getFill()->setFillType('solid')->getStartColor()->setRGB('A9D08E');
                self::table($sheet,'Issues_'.$id,['ردیف','تاریخ','نوع مشکل','نام درس','مدت زمان (دقیقه)'],5,$data,[6.44140625,30,15,27.88671875,22.109375]);
                $sheet->getStyle("E6:E$end")->getNumberFormat()->setFormatCode('0');
                foreach ($data as $index=>$row) {
                    $font = $sheet->getStyle('C'.($index+6))->getFont()->setBold(true);
                    $font->getColor()->setRGB(match ($row[2]) {
                        'غیبت'=>'FF0000', 'تأخیر','تعجیل'=>'E46C0A', default=>'172132',
                    });
                }
                if ($data) {
                    continue;
                }
                $n=$end+1;
                $sheet->mergeCells("A$n:E$n");
                self::row($sheet,$n,[$list ? 'در جلسات معتبر مشکلی ثبت نشده است.':'جلسهٔ معتبری در این بازه یافت نشد.']);
            }
        } else {
            $rows = [[],[]];
            foreach ($students as $id=>[$first,$last,$class]) {
                $list = $records[$id]??[];
                $common = [count($rows[0])+1,$first,$last,$class,count($list)];
                [$problems,$quality] = self::stats($list);
                $rows[0][] = array_merge($common,[$quality[calculator::ABSENT]],$problems);
                $rows[1][] = array_merge($common,$quality);
            }
            foreach (['حضور مشکل‌دار','کیفیت حضور'] as $i=>$label) {
                $sheet = $book->createSheet()->setTitle($label);
                $end = max(5,4+count($students));
                self::base($sheet,'گزارش سیاههٔ '.$label.' دانش‌آموزان در کلاس‌های غیر حضوری',$period,'O',$end);
                $groups = $i ? [[1,4,'مشخصات',0],[5,5,'تعداد کل جلسات',0],[6,10,'کیفیت حضور (تعداد)',2],[11,15,'کیفیت حضور (درصد)',1]]
                    : [[1,4,'مشخصات',0],[5,5,'تعداد کل جلسات',0],[6,6,'غیبت',3],[7,9,'تأخیر',1],[10,12,'تعجیل',1],[13,15,'حضور ناپیوسته',2]];
                $headers = ['ردیف','نام','نام خانوادگی','کلاس','جلسات'];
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
                    if (!$i && $a===6) {
                        $headers[] = 'تعداد';
                        $sheet->getStyle('F4')->getFont()->setBold(true);
                    } else if ($a>5) {
                        if ($i) {
                            foreach (self::LEVELS as $level) {
                                $headers[] = $level.($a===6?'':"\u{200B}");
                            }
                        } else {
                            // Excel tables require distinct column names even under grouped headings.
                            $suffix = str_repeat("\u{200B}",1+intdiv($a-7,3));
                            array_push($headers,'تعداد'.$suffix,'درصد'.$suffix,'دقیقه'.$suffix);
                        }
                    }
                }
                $sheet->getRowDimension(3)->setRowHeight(34);
                $sheet->getRowDimension(2)->setRowHeight($i ? 20.4 : 18);
                $widths = $i ? array_merge(self::IDENTITY_WIDTHS,self::QUALITY_WIDTHS,self::QUALITY_WIDTHS)
                    : array_merge(self::IDENTITY_WIDTHS,[12.5546875],self::ISSUE_WIDTHS,self::ISSUE_WIDTHS,self::ISSUE_WIDTHS);
                self::table($sheet,'Register_'.($i+1),$headers,4,$rows[$i],$widths);
                foreach ($i ? ['K','L','M','N','O'] : ['H','K','N'] as $col) {
                    $sheet->getStyle($col.'5:'.$col.$end)->getNumberFormat()->setFormatCode('0%');
                }
                foreach ($i ? [] : ['I','L','O'] as $col) {
                    $sheet->getStyle($col.'5:'.$col.$end)->getNumberFormat()->setFormatCode('0');
                }
            }
        }
        $book->setActiveSheetIndex(0);
        return $book;
    }
}
