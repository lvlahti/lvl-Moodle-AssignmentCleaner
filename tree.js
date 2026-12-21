(function() {
    const form = document.getElementById('ac-filter');
    const feedback = document.getElementById('ac-feedback');
    const pdfToggle = document.getElementById('ac-pdf-toggle');
    const pdfPanel = document.getElementById('ac-pdf-options');
    const marks = Array.from(pdfPanel.querySelectorAll('input'));
    pdfToggle.addEventListener('click', () => {
        pdfPanel.hidden = !pdfPanel.hidden;
        pdfToggle.setAttribute('aria-expanded', String(!pdfPanel.hidden));
        pdfToggle.querySelector('span').textContent = pdfPanel.hidden ? '▾' : '▴';
    });
    const syncFeedback = () => {
        const selected = marks.filter(mark => mark.checked).length;
        feedback.checked = selected === marks.length;
        feedback.indeterminate = selected > 0 && selected < marks.length;
        document.getElementById('ac-pdf-count').textContent = selected + ' / ' + marks.length;
    };
    syncFeedback();
    form.addEventListener('input', event => {
        if (event.target === feedback) {
            marks.forEach(mark => {mark.checked = feedback.checked;});
        }
        syncFeedback();
    });
    const ext = document.getElementById('ac-ext');
    const button = document.getElementById('ac-preview');
    let results = document.getElementById('ac-results');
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
    const live = document.getElementById('ac-live');
    const stats = document.getElementById('ac-stats');
    const ranks = document.getElementById('ac-ranks');
    const ranking = document.getElementById('ac-ranking');
    const focus = document.getElementById('ac-focus');
    let groups = {};
    function setFocus(group, entry) {
        form.elements.group.value = group;
        form.elements.keys.value = JSON.stringify(entry ? [entry.key] : []);
        form.elements.focusname.value = entry ? entry.label : '';
        if (results) {
            results.hidden = true;
        }
        refresh();
    }
    focus.querySelector('button').onclick = () => setFocus('', null);
    const limit = document.getElementById('ac-limit');
    let complete = false;
    let renderId = 0;
    document.getElementById('ac-rankexport').onclick = () => {
        const post = document.createElement('form');
        post.method = 'post';
        post.action = form.getAttribute('action');
        const data = new FormData(form);
        data.set('action', 'rankexport');
        for (const [name, value] of data) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            post.append(input);
        }
        document.body.append(post);
        post.submit();
        post.remove();
    };
    limit.onchange = () => {
        if (limit.value === '0' && !complete) {
            refresh(true);
        } else {
            renderRanks();
        }
    };
    function renderRanks() {
        ranks.replaceChildren();
        const group = ranking.value;
        const entries = groups[group] || [];
        const count = Math.min(Number(limit.value) || entries.length, entries.length);
        const id = ++renderId;
        let offset = 0;
        function append(entry) {
            const tr = ranks.insertRow();
            for (const value of [entry.label, entry.files, entry.size]) {
                tr.insertCell().textContent = value;
            }
            const pick = document.createElement('button');
            pick.type = 'button';
            pick.className = 'btn btn-sm btn-outline-primary';
            pick.textContent = ranks.dataset.select;
            pick.onclick = () => setFocus(group, entry);
            pick.disabled = Boolean(form.elements.group.value);
            tr.insertCell().append(pick);
        }
        function batch() {
            if (id !== renderId) return;
            const end = Math.min(count, offset + 250);
            while (offset < end) append(entries[offset++]);
            if (offset < count) requestAnimationFrame(batch);
        }
        batch();
        if (!count) {
            const cell = ranks.insertRow().insertCell();
            cell.colSpan = 4;
            cell.textContent = ext.dataset.empty;
        }
    }
    ranking.onchange = renderRanks;
    function renderStats(data) {
        stats.replaceChildren();
        for (const [name, value] of Object.entries(data.stats)) {
            const line = document.createElement('div');
            line.className = 'flex-fill border rounded p-2 m-1';
            const number = document.createElement('strong');
            number.className = 'd-block h5 mt-1';
            number.textContent = value;
            line.append(name, number);
            stats.append(line);
        }
        const list = document.getElementById('ac-dups');
        list.replaceChildren();
        for (const row of data.duplicates) {
            const item = document.createElement('details');
            const summary = document.createElement('summary');
            summary.textContent = row.size + ' · ' + row.uses + ' / ' + row.total + ' · ' + row.places.split('\n')[0];
            const body = document.createElement('div');
            body.style.whiteSpace = 'pre-line';
            body.textContent = row.places;
            item.className = 'border-bottom py-2';
            item.append(summary, body);
            list.append(item);
        }
        if (!list.childElementCount) list.textContent = list.dataset.empty;
        groups = data.groups;
        focus.hidden = !form.elements.group.value;
        focus.querySelector('strong').textContent = form.elements.focusname.value;
        renderRanks();
        live.hidden = false;
    }
    const job = document.getElementById('ac-job');
    if (job) {
        const pause = document.getElementById('ac-pause');
        const resume = document.getElementById('ac-resume');
        let poll;
        let busy = false;
        async function track(action) {
            if (busy) {
                return;
            }
            busy = true;
            clearTimeout(poll);
            const data = new FormData();
            data.set('action', action);
            data.set('job', job.dataset.job);
            data.set('sesskey', form.elements.sesskey.value);
            const status = document.getElementById('ac-status');
            try {
                const response = await fetch(form.getAttribute('action'), {method:'POST', body:data});
                const state = await response.json();
                const done = state.done + (state.inprogress || 0);
                const percent = state.status === 'finished' ? 100 : Math.min(99, Math.floor(100 * done / state.total));
                job.querySelector('progress').value = percent;
                status.textContent = [state.label, percent + '%', state.current].filter(Boolean).join(' · ');
                const numbers = {
                    coursecount: state.courses + ' / ' + state.totalcourses,
                    filecount: (state.files + (state.partialfiles || 0)) + ' / ' + state.totalfiles,
                    totalvolume: state.volume, items: done + ' / ' + state.total, errors: state.errors
                };
                for (const [key, value] of Object.entries(numbers)) {
                    document.getElementById('ac-' + key).textContent = value;
                }
                const working = ['waiting','checking','running'].includes(state.status);
                pause.hidden = !working || state.pause;
                resume.hidden = state.status !== 'paused';
                if (working) {
                    poll = setTimeout(() => track('track'), 2500);
                }
            } catch (error) {
                status.textContent = status.dataset.error;
                poll = setTimeout(() => track('track'), 10000);
            } finally {
                busy = false;
            }
        }
        pause.onclick = () => track('pause');
        resume.onclick = () => track('resume');
        track('track');
    }
    let timer;
    let revision = 0;
    const meter = document.getElementById('ac-meter');
    const labels = JSON.parse(meter.dataset.labels);
    const bar = meter.querySelector('progress');
    let controller;
    async function request(data) {
        const local = controller = new AbortController();
        const title = labels[data.get('action') === 'preview' ? 'preview' : 'livestats'];
        const start = performance.now();
        let phaseStart = start, phase = 'scanning', done = 0, total = 0;
        const time = seconds => Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0');
        function draw() {
            if (local.signal.aborted) return;
            const now = performance.now();
            let line = title + ' · ' + labels[phase] + ' · ' + labels.elapsed + ' ' + time(Math.floor((now - start) / 1000));
            if (total) {
                bar.value = Math.floor(100 * done / total);
                line += ' · ' + done + '/' + total + ' (' + bar.value + '%)';
                if (done > 0 && done < total) {
                    line += ' · ' + labels.eta + ' ' + time(Math.ceil((now - phaseStart) * (total - done) / done / 1000));
                }
            } else {
                bar.removeAttribute('value');
            }
            meter.firstElementChild.textContent = line;
        }
        meter.hidden = false;
        draw();
        const clock = setInterval(draw, 1000);
        try {
            data.set('stream', '1');
            const response = await fetch(form.getAttribute('action'),
                {method:'POST', body:data, signal:local.signal});
            if (!response.ok) throw new Error('Request failed');
            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            while (true) {
                const part = await reader.read();
                if (part.done) break;
                buffer += decoder.decode(part.value, {stream:true});
                let newline;
                while ((newline = buffer.indexOf('\n')) >= 0) {
                    const line = buffer.slice(0, newline).trim();
                    buffer = buffer.slice(newline + 1);
                    if (!line) continue;
                    const info = JSON.parse(line);
                    if (!info.phase) return info;
                    if (phase !== info.phase) phaseStart = performance.now();
                    ({phase, done, total} = info);
                    draw();
                }
            }
            return JSON.parse(buffer + decoder.decode());
        } finally {
            clearInterval(clock);
            if (local === controller) meter.hidden = true;
        }
    }
    function refresh(keepExtensions = false) {
        renderId++;
        controller?.abort();
        meter.hidden = true;
        const current = ++revision;
        clearTimeout(timer);
        live.hidden = true;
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
        if (keepExtensions !== true) {
            ext.textContent = ext.dataset.loading;
        }
        timer = setTimeout(async function() {
            const data = new FormData(form);
            data.set('action', 'extensions');
            data.set('allranks', limit.value === '0' ? '1' : '0');
            data.set('exclude', JSON.stringify(Array.from(excluded)));
            try {
                const counts = await request(data);
                if (counts.error) {
                    if (revision === current) {
                        ext.textContent = counts.error;
                    }
                    return;
                }
                if (!counts.extensions) {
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
                complete = data.get('allranks') === '1';
                renderStats(counts);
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
        if (event.target === ranking || event.target === limit) {
            return;
        }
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
            refresh(true);
            return;
        }
        if (box.matches('[data-branch]')) {
            for (const child of box.closest('details').querySelectorAll('[data-course]')) {
                child.checked = box.checked;
            }
        }
        refresh();
    });
    form.addEventListener('submit', async function(event) {
        event.preventDefault();
        if (button.disabled) return;
        const current = ++revision;
        const data = new FormData(form);
        data.set('action', 'preview');
        button.disabled = true;
        results?.remove();
        try {
            const result = await request(data);
            if (current !== revision) return;
            if (!result.html) throw new Error('Missing preview');
            form.insertAdjacentHTML('afterend', result.html);
            results = document.getElementById('ac-results');
            results.scrollIntoView();
        } catch (error) {
            if (current === revision) window.alert(meter.dataset.failed);
        } finally {
            if (current === revision) button.disabled = false;
        }
    });
    refresh();
    if (results) {
        results.scrollIntoView();
    }
})();
