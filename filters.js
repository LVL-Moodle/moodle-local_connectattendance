(() => {
    const init = () => {
        const branch = document.querySelector('#lca-branch select');
        if (branch) branch.addEventListener('change', () => branch.form.requestSubmit());
        const form = document.getElementById('lca-filter') || document.getElementById('lca-branch');
        if (!form) return;
        const root = form.closest('.lca');
        function theme() {
            const rgb = getComputedStyle(root).color.match(/\d+/g);
            const dark = rgb && (+rgb[0] + +rgb[1] + +rgb[2]) > 415;
            root.classList.toggle('lca-dark', Boolean(dark));
        }
        theme();
        // Themes can swap an entire stylesheet or animate the inherited foreground color.
        let frame;
        const updateTheme = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(theme);
        };
        const observer = new MutationObserver(updateTheme);
        for (let el = root.parentElement; el; el = el.parentElement) {
            observer.observe(el,{attributes:true});
        }
        observer.observe(document.head,{childList:true,attributes:true,subtree:true});
        document.addEventListener('transitionend',updateTheme);
        document.addEventListener('load',event => {
            if (event.target.tagName === 'LINK') updateTheme();
        },true);
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change',updateTheme);
        if (root.querySelector('#lca-preview')) {
            window.setInterval(() => {
                if (!document.hidden && root.isConnected) theme();
            },400);
        }
        for (const sheet of root.querySelectorAll('.lca-sheet')) {
            const box = sheet.querySelector('.lca-scroll');
            const table = box.querySelector('table');
            const buttons = sheet.querySelectorAll('[data-step]');
            let scale = 100;
            const zoom = step => {
                scale = step ? Math.min(200,Math.max(50,scale+step)) : 100;
                table.style.zoom = scale/100;
                buttons[1].textContent = scale.toLocaleString('fa-IR')+'٪';
                buttons[0].disabled = scale===200;
                buttons[2].disabled = scale===50;
            };
            buttons.forEach(button => button.addEventListener('click',() => {
                zoom(Number(button.dataset.step));
                box.focus({preventScroll:true});
            }));
            box.addEventListener('click',() => box.focus({preventScroll:true}));
            box.addEventListener('wheel',event => {
                if (!event.ctrlKey || document.activeElement!==box || !event.deltaY) return;
                event.preventDefault();
                zoom(event.deltaY<0 ? 10 : -10);
            },{passive:false});
        }
        for (const opener of root.querySelectorAll('[data-hours]')) {
            const dialog = document.getElementById(opener.dataset.hours);
            opener.onclick = () => dialog.showModal();
            dialog.querySelector('[data-close]').onclick = () => dialog.close();
        }
        for (const editor of root.querySelectorAll('.lca-hours')) {
            const breaks = editor.querySelector('.lca-pauses');
            const template = breaks.firstElementChild.cloneNode(true);
            const digits = value => value.replace(/[۰-۹٠-٩]/g,d=>d.charCodeAt(0)%16);
            const segments = () => [...editor.querySelectorAll('.lca-clock input')];
            const clock = raw => {
                const required = raw.required;
                const label = raw.parentNode.textContent.trim();
                const box = document.createElement('span');
                box.dir = 'ltr';
                box.className = 'lca-clock';
                raw.required = false;
                raw.type = 'hidden';
                raw.after(box);
                const pair = ['ساعت','دقیقه'].map((unit,index) => {
                    const part = document.createElement('input');
                    part.type = 'text';
                    part.inputMode = 'numeric';
                    part.autocomplete = 'off';
                    part.placeholder = 'ــ';
                    part.required = required;
                    part.setAttribute('aria-label',unit+' '+label);
                    if (index) box.append(':');
                    box.append(part);
                    part.addEventListener('focus',()=>part.select());
                    part.addEventListener('click',()=>part.select());
                    part.addEventListener('keydown',event => {
                        if (event.key==='Backspace' && !part.value) {
                            event.preventDefault();
                            const all = segments();
                            all[all.indexOf(part)-1]?.focus();
                        }
                    });
                    part.addEventListener('beforeinput',event => {
                        if (event.data && !/^\d+$/.test(digits(event.data))) event.preventDefault();
                    });
                    part.addEventListener('input',()=>{
                        const value = digits(part.value).replace(/[^0-9]/g,'').slice(0,2);
                        part.value = value;
                        const valid = +value <= (index ? 59 : 23);
                        part.setCustomValidity(valid ? '' : index ? 'دقیقه بین ۰۰ و ۵۹ است.' : 'ساعت بین ۰۰ و ۲۳ است.');
                        for (const el of pair) el.required = required || pair.some(x=>x.value!=='');
                        raw.value = pair.every(x=>x.value) ? pair.map(x=>x.value.padStart(2,'0')).join(':') : '';
                        if (!valid || value.length===2) {
                            const all = segments();
                            const next = all[all.indexOf(part)+1];
                            if (!valid || !next) part.select();
                            else next.focus();
                        }
                    });
                    part.addEventListener('blur',()=>{
                        if (part.value.length===1) part.value = part.value.padStart(2,'0');
                    });
                    return part;
                });
                raw.setClock = value => {
                    raw.value = value;
                    const values = value.split(':');
                    pair.forEach((el,i)=>{
                        el.value = values[i] || '';
                        el.required = required || !!value;
                        el.setCustomValidity('');
                    });
                };
                raw.setClock(raw.value);
                return pair[0];
            };
            editor.querySelectorAll('.lca-hour').forEach(clock);
            const add = (a='', b='') => {
                const item = template.cloneNode(true);
                const inputs = item.querySelectorAll('input');
                inputs[0].value = a;
                inputs[1].value = b;
                breaks.append(item);
                const first = clock(inputs[0]);
                clock(inputs[1]);
                return first;
            };
            editor.querySelector('.lca-add').onclick = () => add().focus();
            breaks.onclick = event => {
                if (event.target.matches('button')) {
                    event.target.closest('.lca-break').remove();
                    editor.dispatchEvent(new Event('input',{bubbles:true}));
                }
            };
            const prior = editor.querySelector('[data-prior]');
            if (prior) prior.onclick = () => {
                const times = JSON.parse(prior.dataset.prior);
                editor.elements.start.setClock(times[0]);
                editor.elements.end.setClock(times[1]);
                breaks.replaceChildren();
                for (let i=2;i<times.length;i+=2) add(times[i],times[i+1]);
                editor.dispatchEvent(new Event('input',{bubbles:true}));
            };
            editor.addEventListener('submit',async event => {
                const error = editor.querySelector('.lca-hours-error');
                for (const input of editor.querySelectorAll('.lca-hour')) {
                    input.value = input.value.trim().replace(/[۰-۹٠-٩]/g,d=>d.charCodeAt(0)%16);
                    if (input.value && !/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/.test(input.value)) {
                        event.preventDefault();
                        error.textContent = 'ساعت را به شکل ۱۴:۳۰ وارد کنید.';
                        input.focus();
                        return;
                    }
                }
                if (!editor.elements.inline) return;
                event.preventDefault();
                const button = editor.querySelector('[type=submit]');
                button.disabled = true;
                try {
                    const response = await fetch(editor.action,{method:'POST',body:new FormData(editor)});
                    const result = await response.json();
                    if (!result.ok) {
                        error.textContent = result.error;
                        return;
                    }
                    editor.closest('dialog').close();
                    form.action = location.pathname+'#lca-result';
                    form.requestSubmit(form.querySelector('[name=run]'));
                } catch {
                    error.textContent = 'ثبت ساعت تأیید نشد. اتصال و دسترسی را بررسی کنید.';
                } finally {
                    button.disabled = false;
                }
            });
        }
        const search = document.getElementById('lca-search');
        if (search) {
            const grid = document.getElementById('lca-pupils');
            const normalize = text => text.toLowerCase().replace(/ي/g,'ی').replace(/ك/g,'ک').replace(/[،\s\u200c]/g,'');
            search.addEventListener('input',() => {
                const query = normalize(search.value);
                for (const card of grid.querySelectorAll('label')) card.hidden = !normalize(card.title).includes(query);
            });
            search.addEventListener('keydown',event => {
                if (event.key==='Enter') event.preventDefault();
            });
            const classes = [...grid.querySelectorAll('[data-class]')];
            const filters = [...root.querySelectorAll('[data-group]')];
            filters.forEach(button => button.addEventListener('click', () => {
                button.setAttribute('aria-pressed',button.getAttribute('aria-pressed')!=='true');
                const active = filters.filter(el => el.getAttribute('aria-pressed')==='true').map(el=>el.dataset.group);
                classes.forEach(el => el.hidden = active.length>0 && !active.includes(el.dataset.class));
            }));
            for (const section of classes) {
                section.querySelector('[data-bulk]').onclick = () => {
                    const checked = !!section.querySelector('input:not(:checked)');
                    section.querySelectorAll('input').forEach(el => el.checked=checked);
                    grid.dispatchEvent(new Event('change',{bubbles:true}));
                };
            }
            const count = () => {
                for (const section of classes) {
                    const total = section.querySelectorAll('input').length;
                    const selected = section.querySelectorAll('input:checked').length;
                    section.querySelector('[data-bulk]').textContent = (total===selected?'لغو انتخاب کلاس':'انتخاب همه کلاس')+' · '+selected+' / '+total;
                }
                const n = grid.querySelectorAll('input:checked').length;
                document.getElementById('lca-count').textContent = n.toLocaleString('fa-IR')+' نفر انتخاب شده';
            };
            grid.addEventListener('change',count);
            count();
        }
        const submit = () => {
            if (form.id === 'lca-filter' && !form.dataset.panel) form.requestSubmit();
        };
        document.addEventListener('change', event => {
            if (event.target.form === form && event.target.matches('select,input[name=q]')) submit();
        });
        const warning = document.getElementById('lca-date-alert');
        if (warning) {
            form.addEventListener('submit', event => {
                if (event.submitter?.name === 'reload') return;
                if (!+form.elements.fromyear.value || !+form.elements.toyear.value) {
                    event.preventDefault();
                    warning.hidden = false;
                    warning.scrollIntoView({block:'nearest'});
                }
            });
            form.addEventListener('change', () => {
                warning.hidden = true;
                const result = document.getElementById('lca-result');
                if (result) result.hidden = true;
            });
        }
        const fmt = new Intl.DateTimeFormat('en-US-u-ca-persian-nu-latn',{
            timeZone:'Asia/Tehran',year:'numeric',month:'numeric',day:'numeric'
        });
        const parts = time => Object.fromEntries(fmt.formatToParts(time).map(x=>[x.type,Number(x.value)]));
        const today = parts(Date.now());
        const fa = n => n.toLocaleString('fa-IR',{useGrouping:false});
        const dayms = 86400000;
        for (const field of form.querySelectorAll('.lca-date')) {
            const [day,month,year] = field.querySelectorAll('select');
            const months = Array.from(month.options, o=>o.text);
            const trigger = document.createElement('button');
            trigger.type = 'button';
            trigger.className = 'lca-trigger';
            trigger.setAttribute('aria-haspopup','dialog');
            trigger.textContent = '▦  ' + (+year.value ?
                [+day.value && fa(+day.value),months[+month.value],fa(+year.value)].filter(Boolean).join(' ') : 'انتخاب تاریخ');
            field.querySelector('div').hidden = true;
            trigger.setAttribute('aria-label', field.querySelector('legend').textContent+' · '+trigger.textContent);
            field.append(trigger);
            const popup = document.createElement('dialog');
            popup.className = 'lca-calendar';
            popup.setAttribute('aria-label',field.querySelector('legend').textContent);
            popup.innerHTML = '<header><button type="button" aria-label="ماه قبل">‹</button><select aria-label="ماه"></select><select aria-label="سال"></select><button type="button" aria-label="ماه بعد">›</button></header><div class="lca-grid"></div><footer><button type="button">امروز</button><button type="button">کل ماه</button><button type="button">پاک کردن</button><button type="button">بستن</button></footer>';
            root.append(popup);
            const [prev,next,now,whole,clear,close] = popup.querySelectorAll('button');
            const [m,y] = popup.querySelectorAll('select');
            for (const [input,source] of [[m,month],[y,year]]) {
                for (const option of [...source.options].slice(1)) input.add(option.cloneNode(true));
            }
            const grid = popup.querySelector('.lca-grid');
            function choose(d,mo=+m.value,yr=+y.value) {
                day.value=d; month.value=mo; year.value=yr;
                if (form.dataset.panel) {
                    trigger.textContent='▦  '+(yr ? [d && fa(d),months[mo],fa(yr)].filter(Boolean).join(' ') : 'انتخاب تاریخ');
                    trigger.setAttribute('aria-label',field.querySelector('legend').textContent+' · '+trigger.textContent);
                }
                if (warning) year.dispatchEvent(new Event("change", {bubbles:true}));
                popup.close();
                submit();
            }
            function render() {
                const yr=+y.value, mo=+m.value;
                let t=Date.UTC(yr+621,2,21,8)+(mo-1)*31*dayms;
                // Locate the first of this Persian month using Tehran's calendar.
                for(let i=0;i<12;i++) {
                    const p=parts(t);
                    if(p.year===yr && p.month===mo) { t-=(p.day-1)*dayms; break; }
                    t+=p.year<yr || (p.year===yr && p.month<mo) ? dayms : -dayms;
                }
                grid.replaceChildren();
                for(const label of ['ش','ی','د','س','چ','پ','ج']) {
                    const el=document.createElement('span'); el.textContent=label; grid.append(el);
                }
                for(let d=1;d<=31;d++) {
                    if(parts(t+(d-1)*dayms).month!==mo) break;
                    const b=document.createElement('button');
                    b.type='button'; b.textContent=fa(d);
                    b.setAttribute('aria-label',fa(d)+' '+months[mo]+' '+fa(yr));
                    if(d===1) b.style.gridColumnStart=(new Date(t).getUTCDay()+1)%7+1;
                    if(d===today.day && mo===today.month && yr===today.year) b.setAttribute('aria-current','date');
                    b.setAttribute('aria-pressed',String(d===+day.value && mo===+month.value && yr===+year.value));
                    b.onclick=()=>choose(d);
                    grid.append(b);
                }
                prev.disabled=mo===1 && y.selectedIndex===y.options.length-1;
                next.disabled=mo===12 && y.selectedIndex===0;
            }
            function shift(delta) {
                const v=+m.value-1+delta;
                y.value=+y.value+Math.floor(v/12);
                m.value=(v+12)%12+1;
                render();
            }
            prev.onclick=()=>shift(-1); next.onclick=()=>shift(1);
            m.onchange=y.onchange=render;
            now.onclick=()=>choose(today.day,today.month,today.year);
            whole.onclick=()=>choose(0);
            clear.onclick=()=>choose(0,0,0);
            close.onclick=()=>popup.close();
            trigger.onclick=()=>{
                m.value=+month.value||today.month;
                y.value=+year.value||today.year;
                render();
                popup.showModal();
            };
        }
    };
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',init);
    else init();
})();
