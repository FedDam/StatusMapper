/* StatusMapper configuration page: preview updates on change, delete confirmation (no inline scripts: CSP). */
(function () {
    // The new / edit form lives in a modal (no dependency on bootstrap's plugin).
    function modals() {
        var modal = document.getElementById('sm-modal');
        if (!modal) { return; }
        var backdrop = null;
        function open() {
            if (modal.classList.contains('in')) { return; }
            backdrop = document.createElement('div');
            backdrop.className = 'modal-backdrop fade in';
            document.body.appendChild(backdrop);
            modal.style.display = 'block';
            modal.classList.add('in');
            document.body.classList.add('modal-open');
        }
        function close() {
            modal.classList.remove('in');
            modal.style.display = 'none';
            document.body.classList.remove('modal-open');
            if (backdrop && backdrop.parentNode) { backdrop.parentNode.removeChild(backdrop); }
            backdrop = null;
            if (modal.getAttribute('data-reload') === '1') { window.location.href = modal.getAttribute('data-base'); }
        }
        var openers = document.querySelectorAll('.sm-open-modal');
        for (var i = 0; i < openers.length; i++) { openers[i].addEventListener('click', open); }
        var closers = modal.querySelectorAll('.sm-close-modal');
        for (var c = 0; c < closers.length; c++) { closers[c].addEventListener('click', close); }
        modal.addEventListener('mousedown', function (e) { if (e.target === modal) { close(); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && modal.classList.contains('in')) { close(); } });
        if (modal.getAttribute('data-open') === '1') { open(); }
    }
    function init() {
        modals();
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
