/* StatusMapper: hides duplicated entries in status drop-downs after the status mapping. */
(function () {
    function dedupe() {
        document.querySelectorAll('select[name*=status]').forEach(function (s) {
            var seen = {};
            s.querySelectorAll('option').forEach(function (o) {
                var t = o.textContent.trim();
                if (!t) { return; }
                if (seen[t]) { o.style.display = 'none'; o.disabled = true; } else { seen[t] = true; }
            });
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', dedupe); } else { dedupe(); }
})();
