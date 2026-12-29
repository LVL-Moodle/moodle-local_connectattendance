<?php
defined('MOODLE_INTERNAL') || die();
echo '<form class="lca-fields" method="get" id="lca-branch"><label>شاخه یا سال تحصیلی'.
    html_writer::select([0=>'انتخاب شاخه']+$branches,'category',$category,false).
    '</label><noscript><button type="submit">ادامه</button></noscript></form>';
