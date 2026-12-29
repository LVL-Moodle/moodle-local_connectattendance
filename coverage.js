(() => {
    function init() {
        const entries = [...document.querySelectorAll('.lca [data-lca-check]')];
        if (!entries.length) return;
        const id = document.querySelector('#lca-filter [name=id]').value;
        const endpoint = M.cfg.wwwroot + '/local/connectattendance/index.php';
        const queue = [];
        let active = false;
        function flag(row, text, label) {
            const action = document.createElement('a');
            action.className = 'btn btn-outline-danger lca-session-action lca-insufficient';
            action.href = endpoint + '?' + new URLSearchParams({id, session:row.dataset.lcaCheck});
            action.textContent = label;
            action.title = text;
            action.setAttribute('aria-label',label + ' · ' + text);
            const view = row.querySelector('.lca-view');
            if (view) view.replaceWith(action);
            else {
                const container = row.querySelector('.lca-hour-actions') || row;
                container.classList.add('lca-hour-actions');
                container.prepend(action);
            }
        }
        async function load() {
            if (active) return;
            active = true;
            while (queue.length) {
                const batch = queue.splice(0,12);
                const body = new URLSearchParams({id, checkcoverage:1, sesskey:M.cfg.sesskey});
                batch.forEach(row => body.append('keys[]',row.dataset.lcaCheck));
                let result;
                try {
                    const response = await fetch(endpoint,{method:'POST',body});
                    if (!response.ok) throw new Error();
                    result = await response.json();
                } catch {
                    result = {};
                }
                for (const row of batch) {
                    const warning = result?.[row.dataset.lcaCheck];
                    if (warning === '') continue;
                    flag(row,warning || 'برای بررسی دوباره، جلسه را باز کنید.',
                        warning?.startsWith('دادهٔ ناکافی') ? 'دادهٔ ناکافی' : 'نیازمند بررسی');
                }
            }
            active = false;
        }
        const observer = new IntersectionObserver(items => {
            for (const item of items) {
                if (!item.isIntersecting) continue;
                observer.unobserve(item.target);
                queue.push(item.target);
            }
            load();
        }, {root:entries[0].closest('.table-responsive'),rootMargin:'300px'});
        entries.forEach(row=>observer.observe(row));
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
