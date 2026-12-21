(function() {
    const form = document.getElementById('ac-filter');
    const ext = document.getElementById('ac-ext');
    const button = document.getElementById('ac-preview');
    const results = document.getElementById('ac-results');
    const courses = Array.from(form.querySelectorAll('[data-course]'));
    const branches = Array.from(form.querySelectorAll('[data-branch]'));
    const excluded = new Set(JSON.parse(form.elements.exclude.value));
    const dialog = document.getElementById('ac-calendar');
    const {today, years} = JSON.parse(dialog.dataset.calendar);
    const year = document.getElementById('ac-year');
    const month = document.getElementById('ac-month');
    const grid = document.getElementById('ac-days');
    const opener = document.getElementById('ac-open');
    const clear = document.getElementById('ac-clear');
    const date = form.elements.before;
    const digits = s => String(s).replace(/[0-9]/g, n => '۰۱۲۳۴۵۶۷۸۹'[n]);
    const iso = (y, m, d) => [y, m, d].map(n => String(n).padStart(2, '0')).join('/');
    const prev = document.getElementById('ac-prev');
    const next = document.getElementById('ac-next');
    const months = 'فروردین اردیبهشت خرداد تیر مرداد شهریور مهر آبان آذر دی بهمن اسفند'.split(' ');
    months.forEach((name, i) => month.add(new Option(name, i + 1)));
    Object.keys(years).reverse().forEach(y => year.add(new Option(digits(y), y)));
    function displayDate() {
        opener.querySelector('bdi').textContent = date.value ? digits(date.value) : opener.dataset.empty;
        clear.disabled = !date.value;
    }
    function choose(value) {
        date.value = value;
        displayDate();
        dialog.close();
        opener.focus();
        date.dispatchEvent(new Event('input', {bubbles: true}));
    }
    function render() {
        const y = Number(year.value);
        const m = Number(month.value);
        const [first, length] = years[y];
        const offset = m <= 7 ? (m - 1) * 31 : 186 + (m - 7) * 30;
        const days = m < 7 ? 31 : m < 12 ? 30 : length - 336;
        prev.disabled = m === 1 && !years[y - 1];
        next.disabled = m === 12 && !years[y + 1];
        grid.replaceChildren();
        for (const name of ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج']) {
            const header = document.createElement('small');
            header.textContent = name;
            grid.append(header);
        }
        for (let i = 0; i < (first + offset) % 7; i++) {
            grid.append(document.createElement('span'));
        }
        for (let d = 1; d <= days; d++) {
            const day = document.createElement('button');
            const value = iso(y, m, d);
            day.type = 'button';
            day.dataset.date = value;
            day.textContent = digits(d);
            day.setAttribute('aria-label', digits(d) + ' ' + months[m - 1] + ' ' + digits(y));
            day.setAttribute('aria-pressed', String(value === date.value));
            day.className = 'btn px-0 ' + (value === date.value ? 'btn-primary' :
                value === iso(...today) ? 'btn-outline-primary' : 'btn-light');
            day.addEventListener('click', () => choose(value));
            grid.append(day);
        }
    }
    function move(delta) {
        const m = Number(month.value) + delta;
        year.value = Number(year.value) + (m === 0 ? -1 : m === 13 ? 1 : 0);
        month.value = m === 0 ? 12 : m === 13 ? 1 : m;
        render();
    }
    opener.addEventListener('click', () => {
        const selected = date.value ? date.value.split('/').map(Number) : today;
        year.value = selected[0];
        month.value = selected[1];
        render();
        dialog.showModal();
    });
    month.addEventListener('change', render);
    year.addEventListener('change', render);
    prev.addEventListener('click', () => move(-1));
    next.addEventListener('click', () => move(1));
    document.getElementById('ac-cancel').addEventListener('click', () => dialog.close());
    document.getElementById('ac-today').addEventListener('click', () => choose(iso(...today)));
    clear.addEventListener('click', () => choose(''));
    displayDate();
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
