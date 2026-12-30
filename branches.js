(() => {
    const init = () => {
        const root = document.getElementById('lca-branches');
        if (!root) return;
        const selector = 'input[type=checkbox]';
        const boxes = Array.from(root.querySelectorAll(selector));
        const parent = box => box.closest('summary')?.parentElement;
        const descendants = box => Array.from(parent(box)?.querySelectorAll(selector) || []).slice(1);
        const apply = box => {
            for (const child of descendants(box)) {
                child.checked = box.checked;
                child.indeterminate = false;
            }
        };
        const sync = () => {
            for (const box of boxes) {
                box.disabled = false;
                const children = descendants(box);
                box.indeterminate = !box.checked && children.some(child => child.checked);
            }
        };
        for (const box of boxes) {
            if (box.checked) apply(box);
            box.addEventListener('change', () => {
                apply(box);
                for (const other of boxes) {
                    if (other !== box && parent(other)?.contains(box)) other.checked = false;
                }
                sync();
            });
        }
        sync();
        // Only send selected roots. Moodle expands and authorises the descendants.
        root.closest('form').addEventListener('formdata', event => {
            event.formData.delete('branches[]');
            if (event.formData.has('all')) return;
            for (const box of boxes) {
                if (box.checked && !boxes.some(p => p !== box && p.checked && parent(p)?.contains(box))) {
                    event.formData.append('branches[]', box.value);
                }
            }
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
