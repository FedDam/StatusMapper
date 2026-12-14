/* StatusMapper configuration page: preview updates on change, delete confirmation (no inline scripts: CSP). */
(function () {
    function init() {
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
