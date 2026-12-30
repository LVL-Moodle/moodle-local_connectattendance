(() => {
    const tip = document.createElement('div');
    tip.id = 'lca-online-tip';
    tip.dir = 'rtl';
    tip.setAttribute('role', 'tooltip');
    tip.setAttribute('aria-live', 'polite');
    tip.hidden = true;
    tip.style.cssText = 'position:fixed;pointer-events:none;z-index:10000;max-width:min(300px,90vw);' +
        'padding:9px 14px;border:1px solid #94a3b866;border-radius:10px;background:#172435;color:#fff;' +
        'box-shadow:0 5px 20px #0003;font-size:14px;line-height:1.85;text-align:right;overflow-wrap:anywhere';
    let active, timer, request;
    function hide() {
        clearTimeout(timer);
        request?.abort();
        active?.removeAttribute('aria-describedby');
        active = null;
        tip.hidden = true;
    }
    function show(link, event) {
        hide();
        active = link;
        const rect = link.getBoundingClientRect();
        const x = event.type === 'focus' ? rect.left + rect.width / 2 : event.clientX;
        function draw(sections) {
            if (active !== link) return;
            tip.replaceChildren();
            for (const [title, names] of sections) {
                const label = document.createElement('strong');
                label.style.color = '#a7f3d0';
                label.textContent = title;
                tip.append(label);
                for (const name of names) {
                    const line = document.createElement('div');
                    line.textContent = name;
                    tip.append(line);
                }
            }
            tip.hidden = false;
            link.setAttribute('aria-describedby', tip.id);
            const left = Math.min(x - tip.offsetWidth / 2, innerWidth - tip.offsetWidth - 8);
            tip.style.left = Math.max(8, left) + 'px';
            const top = rect.top - tip.offsetHeight - 8;
            tip.style.top = (top < 6 ? rect.bottom + 8 : top) + 'px';
        }
        async function load() {
            const controller = new AbortController();
            request = controller;
            const params = new URL(link.href).searchParams;
            const body = new URLSearchParams({id: params.get('id'), session: params.get('session'),
                sco: link.dataset.lcaHosts, sesskey: M.cfg.sesskey});
            try {
                const res = await fetch(M.cfg.wwwroot + '/local/connectattendance/hosts.php',
                    {method: 'POST', body, signal: controller.signal, cache: 'no-store'});
                const data = await res.json();
                if (controller.signal.aborted) return;
                if (res.ok && data.ended) {
                    if (!link.closest('[data-live-group]')) return draw([['جلسه دیگر فعال نیست', []]]);
                    hide();
                    for (const item of document.querySelectorAll('[data-live-group] a[data-lca-hosts]')) {
                        if (item.dataset.lcaHosts !== link.dataset.lcaHosts) continue;
                        const group = item.closest('[data-live-group]');
                        item.closest('tr')?.remove();
                        if (!group.querySelector('a[data-lca-hosts]')) group.remove();
                    }
                    const empty = document.querySelector('[data-live-empty]');
                    if (empty && !document.querySelector('[data-live-group]')) empty.hidden = false;
                    return;
                }
                if (!res.ok || !Array.isArray(data.teachers)) throw new Error();
                const sections = [['هاست‌های آنلاین', data.hosts === null ? ['مجوز میزبان قابل بررسی نیست'] :
                    data.hosts.length ? data.hosts : ['هاست متصلی شناسایی نشد']]];
                if (data.teachers.length) sections.push(['معلمان آنلاین', data.teachers]);
                draw(sections);
            } catch {
                if (!controller.signal.aborted) draw([['دریافت اطلاعات ممکن نشد', []]]);
            }
            if (!controller.signal.aborted && active === link) timer = setTimeout(load, 15000);
        }
        timer = setTimeout(() => {
            draw([['در حال بررسی افراد آنلاین…', []]]);
            load();
        }, 350);
    }
    function init() {
        document.body.append(tip);
        for (const link of document.querySelectorAll('a[data-lca-hosts]')) {
            for (const name of ['mouseenter', 'focus']) link.addEventListener(name, event => show(link, event));
            for (const name of ['mouseleave', 'blur', 'click']) link.addEventListener(name, hide);
        }
        window.addEventListener('scroll', hide, true);
        window.addEventListener('resize', hide);
        document.addEventListener('keydown', event => { if (event.key === 'Escape') hide(); });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
