    </div><!-- /container -->
</div><!-- /content-wrapper -->
</div><!-- /main-wrapper -->
<script>
(function () {
    // Auto-close mobile/tablet sidebar drawer when navigating
    document.querySelectorAll('.sidebar nav a').forEach(function (link) {
        link.addEventListener('click', function () {
            if (window.innerWidth <= 991) {
                var sidebar = document.querySelector('.sidebar');
                var overlay = document.querySelector('.sidebar-overlay');
                if (sidebar) sidebar.classList.remove('active');
                if (overlay) overlay.classList.remove('active');
            }
        });
    });

    function refreshTableScrollHints() {
        var isCompact = window.innerWidth <= 991;
        document.querySelectorAll('.table-responsive').forEach(function (wrap) {
            if (!wrap.parentElement) return;
            var table = wrap.querySelector('table');
            if (!table || table.classList.contains('mobile-card-table') || table.classList.contains('no-min-width')) return;

            var prev = wrap.previousElementSibling;
            var hint = (prev && prev.classList && prev.classList.contains('tanzeem-scroll-hint')) ? prev : null;
            var overflows = isCompact && wrap.offsetParent !== null && (wrap.scrollWidth > wrap.clientWidth + 4);

            if (overflows) {
                if (!hint) {
                    hint = document.createElement('div');
                    hint.className = 'tanzeem-scroll-hint no-print';
                    hint.innerHTML = '<i class="fas fa-arrows-alt-h"></i> <span>مکمل جدول دیکھنے کے لیے دائیں بائیں سکرول کریں (Swipe left/right to view full table)</span>';
                    wrap.parentNode.insertBefore(hint, wrap);
                }
                hint.classList.add('is-visible');
            } else if (hint) {
                hint.classList.remove('is-visible');
            }
        });
    }

    var hintTimer = null;
    function scheduleHintRefresh() {
        clearTimeout(hintTimer);
        hintTimer = setTimeout(refreshTableScrollHints, 120);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', refreshTableScrollHints);
    } else {
        refreshTableScrollHints();
    }
    window.addEventListener('load', refreshTableScrollHints);
    window.addEventListener('resize', scheduleHintRefresh);
    document.addEventListener('shown.bs.modal', scheduleHintRefresh);
    document.addEventListener('shown.bs.tab', scheduleHintRefresh);
})();
</script>
</body>
</html>
