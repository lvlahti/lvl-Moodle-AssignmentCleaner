(function() {
    const form = document.getElementById('ac-filter');
    const ext = document.getElementById('ac-ext');
    const button = document.getElementById('ac-preview');
    const results = document.getElementById('ac-results');
    const courses = Array.from(form.querySelectorAll('[data-course]'));
    const branches = Array.from(form.querySelectorAll('[data-branch]'));
    const excluded = new Set(JSON.parse(form.elements.exclude.value));
    let timer;
    let revision = 0;
    function refresh() {
        const current = ++revision;
        clearTimeout(timer);
        button.disabled = true;
        for (const box of branches) {
            const children = Array.from(box.closest('details').querySelectorAll('[data-course]'));
            const count = children.filter(child => child.checked).length;
            box.disabled = !children.length;
            box.checked = count > 0 && count === children.length;
            box.indeterminate = count > 0 && count < children.length;
        }
        const ids = courses.filter(box => box.checked).map(box => box.value);
        document.getElementById('ac-count').textContent = ids.length;
        form.elements.courses.value = ids.join(',');
        if (!ids.length || !form.querySelector('input[name="types[]"]:checked')) {
            ext.textContent = ext.dataset.empty;
            return;
        }
        ext.textContent = ext.dataset.loading;
        timer = setTimeout(async function() {
            const data = new FormData(form);
            data.set('action', 'extensions');
            try {
                const response = await fetch(form.getAttribute('action'), {method: 'POST', body: data});
                const counts = await response.json();
                if (counts.error) {
                    if (revision === current) {
                        ext.textContent = counts.error;
                    }
                    return;
                }
                if (!response.ok || !counts.extensions) {
                    throw new Error('Invalid extension response');
                }
                if (revision !== current) {
                    return;
                }
                ext.replaceChildren();
                const names = Object.keys(counts.extensions);
                for (const name of names) {
                    const label = document.createElement('label');
                    label.className = 'mx-2';
                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.checked = excluded.has(name);
                    checkbox.dataset.suffix = name;
                    label.append(checkbox, ' ' + (name || ext.dataset.none) + ' (' + counts.extensions[name] + ')');
                    ext.append(label);
                }
                if (!names.length) {
                    ext.textContent = ext.dataset.empty;
                }
                form.elements.exclude.value = JSON.stringify(names.filter(name => excluded.has(name)));
                button.disabled = false;
            } catch (error) {
                if (current === revision) {
                    ext.textContent = ext.dataset.failed + ' ';
                    const retry = document.createElement('button');
                    retry.type = 'button';
                    retry.className = 'btn btn-secondary btn-sm';
                    retry.textContent = ext.dataset.retry;
                    retry.addEventListener('click', refresh);
                    ext.append(retry);
                }
            }
        }, 350);
    }
    form.addEventListener('input', function(event) {
        if (results) {
            results.hidden = true;
        }
        const box = event.target;
        if (box.matches('[data-suffix]')) {
            const key = box.dataset.suffix;
            if (box.checked) {
                excluded.add(key);
            } else {
                excluded.delete(key);
            }
            form.elements.exclude.value = JSON.stringify(Array.from(
                ext.querySelectorAll('input:checked'), item => item.dataset.suffix));
            return;
        }
        if (box.matches('[data-branch]')) {
            for (const child of box.closest('details').querySelectorAll('[data-course]')) {
                child.checked = box.checked;
            }
        }
        refresh();
    });
    form.addEventListener('submit', function(event) {
        if (button.disabled) {
            event.preventDefault();
        }
    });
    refresh();
    if (results) {
        results.scrollIntoView();
    }
})();
