/* StatusMapper configuration page: preview updates on change, delete confirmation (no inline scripts: CSP). */
(function () {
    // Modals (no dependency on bootstrap's plugin).
    function modal(id, openerClass, onOpen) {
        var el = document.getElementById(id);
        if (!el) { return; }
        var backdrop = null;
        function open() {
            if (el.classList.contains('in')) { return; }
            backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade in';
            document.body.appendChild(backdrop);
            el.style.display = 'block';
            el.classList.add('in');
            document.body.classList.add('modal-open');
            if (onOpen) { onOpen(); }
        }
        function close() {
            el.classList.remove('in');
            el.style.display = 'none';
            document.body.classList.remove('modal-open');
            if (backdrop && backdrop.parentNode) { backdrop.parentNode.removeChild(backdrop); }
            backdrop = null;
            if (el.getAttribute('data-reload') === '1') { window.location.href = el.getAttribute('data-base'); }
        }
        var openers = document.querySelectorAll('.' + openerClass);
        for (var i = 0; i < openers.length; i++) { openers[i].addEventListener('click', open); }
        var closers = el.querySelectorAll('.sm-close-modal');
        for (var c = 0; c < closers.length; c++) { closers[c].addEventListener('click', close); }
        el.addEventListener('mousedown', function (e) { if (e.target === el) { close(); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && el.classList.contains('in')) { close(); } });
        if (el.getAttribute('data-open') === '1') { open(); }
    }
    function statuses() {
        var d = document.getElementById('sm-data');
        return d ? JSON.parse(d.getAttribute('data-statuses')) : {};
    }
    function pill(st) {
        var s = document.createElement('span');
        s.className = 'sm-pill';
        s.textContent = st ? st.l : '';
        if (st) { s.style.background = st.bg; s.style.color = st.fg; }
        return s;
    }
    function put(box, st) { box.textContent = ''; box.appendChild(pill(st)); }
    // "Example: A → B" under the two status drop-downs.
    function example() {
        var from = document.querySelector('.sm-from'), to = document.querySelector('.sm-to');
        if (!from || !to) { return; }
        var st = statuses();
        var fb = document.querySelector('.sm-ex-from'), tb = document.querySelector('.sm-ex-to');
        var upd = function () { put(fb, st[from.value]); put(tb, st[to.value]); };
        from.addEventListener('change', upd);
        to.addEventListener('change', upd);
        upd();
    }
    // Preview: same rule as the server (the project's row wins over "all projects").
    function preview() {
        var m = document.getElementById('sm-preview-modal');
        if (!m) { return; }
        var rows = JSON.parse(m.getAttribute('data-rows')), st = statuses();
        var level = m.querySelector('.sm-prev-level'), project = m.querySelector('.sm-prev-project'), body = m.querySelector('.sm-prev-body');
        var draw = function () {
            var map = {}, lv = parseInt(level.value, 10), pj = parseInt(project.value, 10);
            [pj, 0].forEach(function (pid) {
                rows.forEach(function (r) {
                    if (r.p === pid && !(r.i in map)) { map[r.i] = lv <= r.t ? r.e : null; }
                });
            });
            body.textContent = '';
            Object.keys(st).forEach(function (v) {
                var tr = document.createElement('tr'), a = document.createElement('td'), b = document.createElement('td');
                a.appendChild(pill(st[v]));
                if (map[v] !== undefined && map[v] !== null) {
                    tr.className = 'sm-mapped';
                    b.appendChild(document.createTextNode('→ ')); b.appendChild(pill(st[map[v]]));
                } else {
                    var same = document.createElement('span'); same.className = 'sm-muted'; same.textContent = body.getAttribute('data-same'); b.appendChild(same);
                }
                tr.appendChild(a); tr.appendChild(b); body.appendChild(tr);
            });
        };
        level.addEventListener('change', draw);
        project.addEventListener('change', draw);
        modal('sm-preview-modal', 'sm-open-preview', draw);
    }
    function init() {
        modal('sm-modal', 'sm-open-modal');
        example();
        preview();
        var auto = document.querySelectorAll('select.sm-autosubmit');
        for (var i = 0; i < auto.length; i++) {
            auto[i].addEventListener('change', function () { this.form.submit(); });
        }
        var forms = document.querySelectorAll('form.sm-confirm');
        for (var k = 0; k < forms.length; k++) {
            forms[k].addEventListener('submit', function (e) {
                if (!window.confirm(this.getAttribute('data-confirm'))) { e.preventDefault(); }
            });
        }
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
