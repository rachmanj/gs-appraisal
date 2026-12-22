(function () {
    'use strict';

    var dialog = document.getElementById('cell-modal');
    var body = document.getElementById('cell-modal-body');
    var titleEl = document.getElementById('cell-modal-title');
    var errorsEl = document.getElementById('cell-modal-errors');

    var currentUrl = null;
    var lastTrigger = null;

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function clearErrors() {
        if (errorsEl) { errorsEl.style.display = 'none'; errorsEl.innerHTML = ''; }
    }

    function renderErrors(errors) {
        if (!errorsEl) return;
        var html = '<div class="alert alert-error"><ul style="margin:0;">';
        Object.keys(errors || {}).forEach(function (key) {
            (errors[key] || []).forEach(function (msg) {
                html += '<li>' + escapeHtml(msg) + '</li>';
            });
        });
        html += '</ul></div>';
        errorsEl.innerHTML = html;
        errorsEl.style.display = 'block';
    }

    function initTabs(scope) {
        var roots = (scope || document).querySelectorAll('[data-tabs]');
        roots.forEach(function (root) {
            if (root.getAttribute('data-tabs-init')) return;
            root.setAttribute('data-tabs-init', '1');

            var tabs = Array.prototype.slice.call(root.querySelectorAll('[role="tab"]'));
            var panels = root.querySelectorAll('[role="tabpanel"]');

            function setActive(activeTab, focus) {
                tabs.forEach(function (tab) {
                    var isActive = tab === activeTab;
                    tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    tab.setAttribute('tabindex', isActive ? '0' : '-1');
                });
                panels.forEach(function (panel) {
                    panel.hidden = panel.getAttribute('aria-labelledby') !== activeTab.id;
                });
                if (focus) activeTab.focus();
            }

            tabs.forEach(function (tab) {
                tab.addEventListener('click', function () { setActive(tab, true); });

                tab.addEventListener('keydown', function (e) {
                    var idx = tabs.indexOf(tab);
                    var target = null;
                    if (e.key === 'ArrowRight') { target = tabs[(idx + 1) % tabs.length]; }
                    else if (e.key === 'ArrowLeft') { target = tabs[(idx - 1 + tabs.length) % tabs.length]; }
                    else if (e.key === 'Home') { target = tabs[0]; }
                    else if (e.key === 'End') { target = tabs[tabs.length - 1]; }
                    if (target) {
                        e.preventDefault();
                        setActive(target, true);
                    }
                });
            });

            var initial = tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || tabs[0];
            setActive(initial, false);
        });
    }

    function fetchModal(url) {
        return fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then(function (html) {
                if (body) {
                    body.innerHTML = html;
                    initTabs(body);
                }
                var titleSrc = body ? body.querySelector('[data-modal-title]') : null;
                if (titleSrc) { titleEl.textContent = titleSrc.textContent.trim(); titleSrc.remove(); }
                clearErrors();
            });
    }

    function openModal(url, trigger) {
        if (!dialog) return;
        lastTrigger = trigger || document.activeElement;
        currentUrl = url;
        clearErrors();
        if (body) body.innerHTML = '';
        titleEl.textContent = 'Isian KPI';
        fetchModal(url)
            .then(function () {
                if (!dialog.open) dialog.showModal();
                document.body.style.overflow = 'hidden';
                var first = dialog.querySelector('input, select, textarea');
                if (first) first.focus();
            })
            .catch(function () {
                renderErrors({ _: ['Gagal memuat isian.'] });
                if (!dialog.open) dialog.showModal();
            });
    }

    function closeModal() {
        if (dialog && dialog.open) dialog.close();
    }

    if (dialog) {
        dialog.addEventListener('close', function () {
            document.body.style.overflow = '';
            if (lastTrigger) lastTrigger.focus();
        });

        dialog.addEventListener('click', function (e) {
            if (e.target.closest('[data-modal-close]')) { closeModal(); return; }
            var rect = dialog.getBoundingClientRect();
            var inside = e.clientX >= rect.left && e.clientX <= rect.right &&
                e.clientY >= rect.top && e.clientY <= rect.bottom;
            if (!inside) closeModal();
        });

        dialog.addEventListener('submit', function (e) {
            var form = e.target;
            if (form.matches('[data-cell-form]')) {
                e.preventDefault();
                submitCellForm(form);
            } else if (form.matches('[data-evidence-form]')) {
                e.preventDefault();
                submitEvidenceForm(form);
            } else if (form.matches('[data-evidence-delete]')) {
                e.preventDefault();
                submitEvidenceDelete(form);
            }
        });
    }

    function parseResponse(r) {
        return r.json()
            .then(function (data) { return { ok: r.ok, status: r.status, data: data }; })
            .catch(function () { return { ok: r.ok, status: r.status, data: null }; });
    }

    function submitCellForm(form) {
        var fd = new FormData(form);
        fetch(form.action, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(parseResponse).then(function (res) {
            if (res.ok) { location.reload(); }
            else if (res.status === 422 && res.data && res.data.errors) { renderErrors(res.data.errors); }
            else { renderErrors({ _: ['Penyimpanan gagal.'] }); }
        });
    }

    function submitEvidenceForm(form) {
        var fd = new FormData(form);
        fetch(form.action, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(parseResponse).then(function (res) {
            if (res.ok) { if (currentUrl) fetchModal(currentUrl); }
            else if (res.status === 422 && res.data && res.data.errors) { renderErrors(res.data.errors); }
            else { renderErrors({ _: ['Unggah gagal.'] }); }
        });
    }

    function submitEvidenceDelete(form) {
        if (!window.confirm('Hapus bukti ini?')) return;
        var fd = new FormData(form);
        fetch(form.action, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        }).then(function (r) {
            if (r.ok) { if (currentUrl) fetchModal(currentUrl); }
            else { renderErrors({ _: ['Hapus gagal.'] }); }
        });
    }

    document.addEventListener('click', function (e) {
        var link = e.target.closest('[data-cell-modal]');
        if (link) {
            e.preventDefault();
            var href = link.getAttribute('href');
            var url = href + (href.indexOf('?') === -1 ? '?modal=1' : '&modal=1');
            openModal(url, link);
        }
    });

    var themeBtn = document.getElementById('theme-toggle');

    function updateThemeButton(theme) {
        if (!themeBtn) return;
        var dark = theme === 'dark';
        themeBtn.setAttribute('aria-label', dark ? 'Ganti ke mode terang' : 'Ganti ke mode gelap');
        themeBtn.setAttribute('aria-pressed', String(dark));
        themeBtn.textContent = dark ? '☀' : '🌙';
    }

    if (themeBtn) {
        themeBtn.addEventListener('click', function () {
            var html = document.documentElement;
            var current = html.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            var next = current === 'dark' ? 'light' : 'dark';
            html.setAttribute('data-theme', next);
            try { localStorage.setItem('gs-theme', next); } catch (e) { /* ignore */ }
            updateThemeButton(next);
        });
        updateThemeButton(document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');
    }

    var menuToggle = document.getElementById('menu-toggle');
    var mobileMenu = document.getElementById('mobile-menu');

    if (menuToggle && mobileMenu) {
        menuToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var open = mobileMenu.classList.toggle('open');
            menuToggle.setAttribute('aria-expanded', String(open));
        });
        document.addEventListener('click', function (e) {
            if (!mobileMenu.contains(e.target) && e.target !== menuToggle) {
                mobileMenu.classList.remove('open');
                menuToggle.setAttribute('aria-expanded', 'false');
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                mobileMenu.classList.remove('open');
                menuToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    initTabs();
})();
