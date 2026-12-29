(() => {
    function init() {
        const toggle = document.querySelector('input[type="checkbox"][name="s_local_connectattendance_autohours"]');
        if (!toggle || !toggle.form || toggle.dataset.lcaBound) return;
        toggle.dataset.lcaBound = '1';
        const form = toggle.form;
        const confirmed = document.createElement('input');
        confirmed.type = 'hidden';
        confirmed.name = 'lca_confirm_disable';
        confirmed.value = '0';
        form.append(confirmed);
        const prefix = toggle.name.slice(0, -'autohours'.length);
        const rows = ['hourmargin', 'includepending'].map(name =>
            form.querySelector('[name="' + prefix + name + '"]')?.closest('.form-item'));
        rows.push(document.getElementById('lca-review'));
        function render() {
            for (const row of rows) {
                if (row) {
                    row.hidden = !toggle.checked;
                    row.classList.toggle('d-none', !toggle.checked);
                }
            }
        }
        toggle.addEventListener('change', () => {
            confirmed.value = '0';
            if (!toggle.checked) {
                if (window.confirm('با ذخیرهٔ تغییرات، تمام ساعت‌های رسمی و زنگ‌های تفریح ثبت‌شده توسط سیستم که هنوز کسی تأیید نکرده، از همهٔ کلاس‌ها حذف می‌شوند. ساعت‌های دستی و تأییدشده باقی می‌مانند. آیا ادامه می‌دهید؟')) {
                    confirmed.value = '1';
                } else {
                    toggle.checked = true;
                }
            }
            render();
        });
        form.addEventListener('reset', () => {
            confirmed.value = '0';
            setTimeout(render, 0);
        });
        render();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
