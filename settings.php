<?php
defined('MOODLE_INTERNAL') || die();
if ($hassiteconfig || has_capability('local/connectattendance:settings',context_system::instance())) {
    $p = 'local_connectattendance';
    $settings = new \local_connectattendance\settings_page($p, get_string('pluginname', $p),'local/connectattendance:settings');
    $ADMIN->add('localplugins', $settings);
    $ADMIN->add('localplugins', new admin_externalpage('local_connectattendance_panel',
        'گزارش تجمیعی حضور و غیاب',new moodle_url('/local/connectattendance/panel.php')));
    foreach (['register'=>'سیاهه و کیفیت حضور دانش‌آموزان','student'=>'جزئیات مشکلات حضور دانش‌آموزان'] as $path=>$title) {
        $ADMIN->add('localplugins',new admin_externalpage($p.'_'.$path,$title,new moodle_url('/local/connectattendance/'.$path.'.php')));
    }
    $ADMIN->add('localplugins',new admin_externalpage($p.'_cache','پاک‌سازی کش حضور',
        new moodle_url('/local/connectattendance/cache.php'),'local/connectattendance:settings',true));
    $reviewurl = new moodle_url('/local/connectattendance/review.php');
    $ADMIN->add('localplugins',new admin_externalpage('local_connectattendance_review','بازبینی تمام ساعت‌های رسمی',
        $reviewurl,'local/connectattendance:settings'));
    if (is_siteadmin()) {
        $updateurl = new moodle_url('/local/connectattendance/updates.php');
        $ADMIN->add('localplugins', new admin_externalpage('local_connectattendance_updates',
            'به‌روزرسانی گزارش حضور و غیاب', $updateurl));
    }
    if ($ADMIN->fulltree) {
        $settings->add(new admin_setting_heading($p.'/displayoptions','کلاس و نمایش جلسات',''));
        $settings->add(new admin_setting_configselect($p.'/positionfield','فیلد کلاس دانش‌آموز',
            'در حالت خودکار ابتدا موقعیت استاندارد مودل (department) و در صورت خالی بودن، فیلد سفارشی موقعیت فرد یا موقعیت خوانده می‌شود.',0,
            [0=>'تشخیص خودکار',-1=>'موقعیت استاندارد مودل (department)']+$DB->get_records_menu('user_info_field',[],'name','id,name')));
        $settings->add(new admin_setting_configtext($p.'/participantlimit',
            'حد نصاب شرکت‌کنندگان جلسات پایان‌یافته',
            'فقط جلسات پایان‌یافته با تعداد بیشتر از این عدد نمایش داده می‌شوند. مثلاً با عدد ۵، جلسات ۶ نفره و بیشتر دیده می‌شوند. صفر محدودیت را برمی‌دارد. جلسات زنده همیشه از این شرط معاف‌اند.',
            5, PARAM_INT, 6));
        $settings->add(new admin_setting_configselect($p.'/missingpct','حد مجاز اعضای بدون سابقهٔ ورود و خروج',
            'اگر سهم اعضای بدون سابقهٔ قابل تطبیق از این حد بیشتر باشد، جلسهٔ پایان‌یافته از گزارش‌ها حذف می‌شود. مبنا همهٔ معلمان و دانش‌آموزان همان کلاس است. حضور کوتاه حتی با وضعیت غیبت، سابقه محسوب می‌شود. جلسهٔ کاملاً بدون داده همیشه کنار گذاشته می‌شود.',
            -1,[-1=>'یک‌سوم (۳۳٫۳۳…٪)'] + array_map(fn($i)=>$i.'٪', range(0,100))));
        $state = \local_connectattendance\schedule::enabled() ? 'روشن' : 'خاموش';
        $settings->add(new admin_setting_heading($p.'/officialoptions','تنظیمات ساعت رسمی',
            'وضعیت ذخیره‌شدهٔ تعیین ساعت توسط سیستم · '.$state));
        $settings->add(new \local_connectattendance\autohours_setting($p.'/autohours','تعیین ساعت رسمی توسط سیستم',
            'برای هر جلسه پایان‌یافته بدون ساعت رسمی، سیستم همه هفته‌های قبل و بعد در همان روز هفته، فعالیت و اتاق را بررسی می‌کند. '.
            'شروع و پایان واقعی باید هر دو با یک برنامه در محدوده مجاز باشند. ساعت رسمی و زنگ‌های تفریح نزدیک‌ترین برنامه کپی می‌شوند. '.
            'ذخیره دستی، جلسه‌های قبلی را هم بررسی می‌کند. خاموش کردن و ذخیره، فقط ساعت‌ها و زنگ‌های تفریح سیستمی تأییدنشده را حذف می‌کند.',1));
        $settings->add(new admin_setting_configtext($p.'/hourmargin','اختلاف مجاز شروع و پایان (± دقیقه)',
            'برای نمونه با ۲۰ دقیقه، شروع رسمی ۰۹:۱۵ از ۰۸:۵۵ تا ۰۹:۳۵ پذیرفته می‌شود. همین حد برای پایان نیز جداگانه اعمال می‌شود. '.
            'صفر یعنی تطابق دقیق. گرد کردن به ربع ساعت فقط برای پیشنهاد دستی است.',15,'/^[0-9]{1,4}$/',5));
        $settings->add(new admin_setting_configcheckbox($p.'/includepending','احتساب ساعت‌های سیستمی تأییدنشده در گزارش‌ها',
            'پیش‌فرض خاموش است و تأیید یک نفر لازم است. در حالت روشن، پیشنهادهای سیستم در همهٔ گزارش‌ها و اکسل محاسبه می‌شوند. '.
            'این گزینه تأیید انسانی ثبت نمی‌کند و بازبینی همچنان می‌تواند پیشنهاد را تغییر دهد یا حذف کند.',0));
        $settings->add(new admin_setting_heading($p.'/review','',
                '<div id="lca-review"><h4>بازبینی ساعت‌های رسمی</h4>'.
                'ابتدا تغییرات صفحه را ذخیره کنید، سپس بازبینی را بزنید. بازبینی فقط جلسات بدون ساعت و پیشنهادهای تأییدنشده را بررسی و پیشنهادهای نامنطبق را حذف می‌کند.<br>'.
                html_writer::link($reviewurl,'بازبینی تمام ساعت‌های رسمی',['class'=>'btn btn-outline-primary']).'</div>'));
        $settings->add(new admin_setting_heading($p.'/graceoptions','ارفاق تأخیر و تعجیل',''));
        foreach (['lategrace'=>'تأخیر','earlygrace'=>'تعجیل'] as $key=>$label) {
            $settings->add(new admin_setting_configselect("$p/$key", "نادیده گرفتن $label تا (دقیقه)",
                "تا این حد، $label در گزارش معلمان و دانش‌آموزان صفر و زمان آن جزو حضور محسوب می‌شود. بالاتر از حد، کل زمان ثبت می‌شود. صفر یعنی بدون ارفاق.",
                0, range(0,180)));
        }
        $settings->add(new admin_setting_heading($p.'/qualityoptions','حد نصاب‌های وضعیت حضور',''));
        foreach (['completepct'=>['حداقل درصد حضور کامل',90], 'acceptablepct'=>['حداقل درصد حضور قابل قبول',75],
                  'partialpct'=>['حداقل درصد حضور ناقص',50], 'insufficientpct'=>['حداقل درصد حضور ناکافی',30],
                  'days'=>['مدت نگهداری سوابق حضور به روز',60],
                  'minutes'=>['اعتبار فهرست جلسات به دقیقه',15]] as $key => [$title,$default]) {
            if ($key==='days') {
                $settings->add(new admin_setting_heading($p.'/cacheoptions','تنظیمات کش',''));
            }
            $max = ['days'=>730,'minutes'=>1440][$key] ?? 100;
            $settings->add(new admin_setting_configselect("$p/$key", $title,
                $max===100 ? 'چهار حد نصاب را به ترتیب نزولی و متفاوت انتخاب کنید. کمتر از حد حضور ناکافی، غیبت است.' :
                ($key==='days' ? 'از پایان جلسه محاسبه می‌شود. کرون هر ساعت سوابق قدیمی‌تر را حذف و جلسات پایان‌یافته را به‌تدریج با اولویت فعالیت‌های اخیر دریافت می‌کند. صفر همهٔ سوابق کش را در اجرای بعدی حذف می‌کند.' : 'صفر یعنی کش فهرست غیرفعال.'),
                $default, array_combine(range($max===100?1:0,$max),range($max===100?1:0,$max))));
        }
        $settings->add(new admin_setting_heading($p.'/roles', 'دسترسی‌ها',
            'تیک‌ها مستقیماً مجوز نقش‌های مودل را تغییر می‌دهند. محدودیت‌های شاخه، درس و گروه باقی می‌مانند. مدیر اصلی سایت همیشه دسترسی دارد. '.
            'برای سه مجوز اول، داشتن نقش مجاز یا تطبیق کامل موقعیت کافی است. هر موقعیت را در یک خط بنویسید. '.
            'اگر کاربر امکان ویرایش پروفایل خودش را دارد، ورود از طریق موقعیت فقط با قفل بودن فیلد department در روش احراز هویت او فعال است.'));
        $rolelabels = [];
        foreach (role_get_names(context_system::instance(),ROLENAME_BOTH) as $role) {
            $rolelabels[$role->id] = s($role->localname);
        }
        foreach ([
            'view'=>'دکمهٔ سبز، مشاهدهٔ جلسه و گزارش فردی همان درس، تعیین موقت ساعت برای جلسهٔ بدون ساعت و دانلود اکسل.',
            'edit'=>'همهٔ امکانات گزارش درس، به‌علاوهٔ ثبت، ویرایش و تأیید دائمی ساعت و بازخوانی از ادوبی.',
            'panel'=>'پنل تجمیعی و هر دو سیاههٔ جمعی و فردی همراه دانلود اکسل، در محدودهٔ دسترسی به درس‌ها.',
            'settings'=>'مدیریت پارامترها، بازبینی ساعت‌ها و دسترسی‌های افزونه در سطح سایت. این نقش می‌تواند مجوزهای افزونه را به دیگران هم بدهد.',
        ] as $permission=>$help) {
            $label = get_string('connectattendance:'.$permission,$p);
            $settings->add(new \local_connectattendance\role_setting($permission,$label,$help,$rolelabels));
            if ($permission!=='settings') {
                $settings->add(new admin_setting_configtextarea($p.'/departments'.$permission,'موقعیت‌های مجاز برای «'.$label.'»',
                    'مطابقت با فیلد استاندارد موقعیت (department). برای حذف این مسیر دسترسی، فهرست را خالی کنید.','',PARAM_TEXT,42,3));
            }
        }
    }
    if (is_siteadmin()) {
        if ($ADMIN->fulltree) {
            $releaseinfo = json_decode((string)get_config($p,'latest'),true);
            $installed = core_plugin_manager::instance()->get_plugin_info($p);
            $available = $releaseinfo && $installed && version_compare($releaseinfo['version'],$installed->release,'>');
            $settings->add(new admin_setting_heading($p.'/updates',
                $available ? 'نسخه جدید موجود است · '.s($releaseinfo['version']) : 'به‌روزرسانی افزونه',
                html_writer::link($updateurl,'بررسی نسخه و مدیریت نصب',['class'=>'btn btn-primary'])));
            $settings->add(new admin_setting_configcheckbox($p.'/autocheck','بررسی روزانه GitHub',
                'با اجرای کرون مودل، نسخه‌های رسمی و آزمایشی بررسی می‌شوند. نصب همیشه به تأیید مدیر نیاز دارد.',1));
        }
    }
}
