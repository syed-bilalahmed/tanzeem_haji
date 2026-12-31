/**
 * Shared client-side helpers for Tanzeem Software:
 * 1. Zero-reload, in-page printing via hidden offscreen iframe (keeps current page, filters, tabs, and scroll untouched).
 * 2. Smart Back navigation with safe fallback URL (works across browsers and PHPDesktop).
 * 3. Safe standalone print trigger (avoids autoprint loops when loaded inside the hidden print iframe).
 */
(function (window, document) {
    'use strict';

    function removePrintToast() {
        var existing = document.getElementById('tanzeem-print-toast');
        if (existing && existing.parentNode) {
            existing.parentNode.removeChild(existing);
        }
    }

    function showPrintToast(message) {
        removePrintToast();
        var toast = document.createElement('div');
        toast.id = 'tanzeem-print-toast';
        toast.className = 'no-print';
        toast.setAttribute('role', 'status');
        toast.style.cssText = [
            'position:fixed',
            'bottom:20px',
            'left:50%',
            'transform:translateX(-50%)',
            'background:#1e293b',
            'color:#ffffff',
            'padding:10px 18px',
            'border-radius:999px',
            'font-size:14px',
            'font-weight:600',
            'box-shadow:0 8px 24px rgba(0,0,0,0.22)',
            'z-index:99999',
            'display:flex',
            'align-items:center',
            'gap:8px',
            'font-family:sans-serif',
            'direction:rtl'
        ].join(';');
        toast.innerHTML = '<span style="display:inline-block;width:14px;height:14px;border:2px solid rgba(255,255,255,0.35);border-top-color:#fff;border-radius:50%;animation:tanzeemSpin 0.8s linear infinite;"></span><span>' + message + '</span>';

        if (!document.getElementById('tanzeem-print-style')) {
            var style = document.createElement('style');
            style.id = 'tanzeem-print-style';
            style.textContent = '@keyframes tanzeemSpin{to{transform:rotate(360deg)}}';
            document.head.appendChild(style);
        }

        document.body.appendChild(toast);
    }

    function waitForAssets(win, callback) {
        var doc = win.document;
        var done = false;
        function finish() {
            if (done) return;
            done = true;
            setTimeout(callback, 120);
        }

        var fontPromise = (doc.fonts && doc.fonts.ready) ? doc.fonts.ready.catch(function () {}) : Promise.resolve();
        var imgs = Array.prototype.slice.call(doc.images || []);
        var imgPromises = imgs.map(function (img) {
            if (img.complete) return Promise.resolve();
            return new Promise(function (resolve) {
                img.addEventListener('load', resolve, { once: true });
                img.addEventListener('error', resolve, { once: true });
            });
        });

        // Cap wait at 2.5s so slow CDN fonts never block printing indefinitely
        var maxWait = setTimeout(finish, 2500);
        Promise.all([fontPromise].concat(imgPromises)).then(function () {
            clearTimeout(maxWait);
            finish();
        });
    }

    window.tanzeemIsEmbeddedPrint = function () {
        try {
            return window.self !== window.top || window.location.search.indexOf('_inline_print=1') !== -1;
        } catch (e) {
            return false;
        }
    };

    window.tanzeemAutoPrintIfRequested = function () {
        if (window.tanzeemIsEmbeddedPrint()) {
            return;
        }
        window.addEventListener('load', function () {
            waitForAssets(window, function () {
                window.print();
            });
        });
    };

    window.tanzeemPrintCurrentPage = function () {
        waitForAssets(window, function () {
            window.print();
        });
    };

    window.tanzeemPrintUrl = function (url, triggerEl, event) {
        if (event && typeof event.preventDefault === 'function') {
            event.preventDefault();
        }
        if (!url) return false;

        var sep = url.indexOf('?') === -1 ? '?' : '&';
        var targetUrl = url + sep + '_inline_print=1';

        var origHtml = null;
        var origDisabled = false;
        if (triggerEl) {
            origHtml = triggerEl.innerHTML;
            origDisabled = !!triggerEl.disabled;
            triggerEl.disabled = true;
            triggerEl.setAttribute('aria-busy', 'true');
            triggerEl.style.opacity = '0.75';
            triggerEl.style.pointerEvents = 'none';
        }

        function restoreTrigger() {
            removePrintToast();
            if (triggerEl) {
                if (origHtml !== null) triggerEl.innerHTML = origHtml;
                triggerEl.disabled = origDisabled;
                triggerEl.removeAttribute('aria-busy');
                triggerEl.style.opacity = '';
                triggerEl.style.pointerEvents = '';
            }
        }

        showPrintToast('پرنٹ تیار ہو رہا ہے... (Preparing Print)');

        var oldFrame = document.getElementById('tanzeem-hidden-print-frame');
        if (oldFrame && oldFrame.parentNode) {
            oldFrame.parentNode.removeChild(oldFrame);
        }

        var iframe = document.createElement('iframe');
        iframe.id = 'tanzeem-hidden-print-frame';
        iframe.className = 'no-print';
        iframe.setAttribute('aria-hidden', 'true');
        iframe.style.cssText = 'position:fixed;left:-12000px;top:0;width:210mm;height:297mm;border:0;opacity:0;pointer-events:none;visibility:hidden;';

        var cleanupDone = false;
        var fallbackTriggerTimer = null;
        var fallbackRemoveTimer = null;

        function removeFrameNode() {
            if (cleanupDone) return;
            cleanupDone = true;
            if (fallbackTriggerTimer) clearTimeout(fallbackTriggerTimer);
            if (fallbackRemoveTimer) clearTimeout(fallbackRemoveTimer);
            restoreTrigger();
            setTimeout(function () {
                if (iframe && iframe.parentNode) {
                    iframe.parentNode.removeChild(iframe);
                }
            }, 600);
        }

        iframe.onload = function () {
            try {
                var cw = iframe.contentWindow;
                if (!cw) {
                    restoreTrigger();
                    window.location.href = url;
                    return;
                }

                // Wait until fonts & logo/images are ready before opening system print dialog
                waitForAssets(cw, function () {
                    removePrintToast();
                    try {
                        if ('onafterprint' in cw) {
                            cw.onafterprint = removeFrameNode;
                        }
                        cw.focus();
                        cw.print();
                    } catch (err) {
                        removeFrameNode();
                        window.print();
                        return;
                    }
                    // Unlock button shortly, but keep hidden iframe alive so slow Print Preview never blanks out
                    fallbackTriggerTimer = setTimeout(restoreTrigger, 2000);
                    fallbackRemoveTimer = setTimeout(removeFrameNode, 120000);
                });
            } catch (e) {
                removeFrameNode();
                window.location.href = url;
            }
        };

        iframe.onerror = function () {
            removeFrameNode();
        };

        document.body.appendChild(iframe);
        iframe.src = targetUrl;
        return false;
    };

    window.tanzeemGoBack = function (fallbackUrl, event) {
        if (event && typeof event.preventDefault === 'function') {
            event.preventDefault();
        }
        var targetFallback = fallbackUrl || 'dashboard.php';
        var ref = document.referrer || '';

        if (ref) {
            try {
                var refUrl = new URL(ref);
                var sameOrigin = refUrl.origin === window.location.origin;
                var samePage = refUrl.pathname === window.location.pathname && refUrl.search === window.location.search;
                var isPostRedirector = /save_|update_|delete_/i.test(refUrl.pathname);

                if (sameOrigin && !samePage && !isPostRedirector && window.history.length > 1) {
                    window.history.back();
                    return false;
                }
            } catch (e) {
                // Fall back below
            }
        }

        window.location.href = targetFallback;
        return false;
    };
})(window, document);
