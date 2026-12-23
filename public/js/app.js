(function () {
    'use strict';

    var dialog = document.getElementById('cell-modal');
    var body = document.getElementById('cell-modal-body');
    var titleEl = document.getElementById('cell-modal-title');
    function errorsEl() {
        return document.getElementById('cell-modal-errors');
    }

    var currentUrl = null;
    var lastTrigger = null;
    var lastPointerAt = 0;
    var restoreFocus = false;
    var MATRIX_TAB_KEY = 'gs-matrix-tab';

    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function clearErrors() {
        var el = errorsEl();
        if (el) { el.style.display = 'none'; el.innerHTML = ''; }
    }

    function renderErrors(errors) {
        var el = errorsEl();
        if (!el) return;
        var html = '<div class="alert alert-error"><ul style="margin:0;">';
        Object.keys(errors || {}).forEach(function (key) {
            (errors[key] || []).forEach(function (msg) {
                html += '<li>' + escapeHtml(msg) + '</li>';
            });
        });
        html += '</ul></div>';
        el.innerHTML = html;
        el.style.display = 'block';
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
                if (activeTab.id && activeTab.id.indexOf('mtab-') === 0) {
                    try { sessionStorage.setItem(MATRIX_TAB_KEY, activeTab.id); } catch (e) { /* ignore */ }
                }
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

            var initial = null;
            try {
                var saved = sessionStorage.getItem(MATRIX_TAB_KEY);
                if (saved) {
                    initial = tabs.filter(function (t) { return t.id === saved; })[0] || null;
                }
            } catch (e) { initial = null; }
            if (!initial) {
                initial = tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0] || tabs[0];
            }
            setActive(initial, false);
        });
    }

    var PASTE_ALLOWED_MIME = {
        'image/jpeg': 'jpg',
        'image/png': 'png',
        'application/pdf': 'pdf',
        'application/vnd.ms-excel': 'xls',
        'application/msexcel': 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx'
    };
    var PASTE_MAX_BYTES = 10 * 1024 * 1024;

    function formatBytes(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function initEvidencePaste(scope) {
        var panels = (scope || document).querySelectorAll('[data-tab-panel="bukti"]');
        panels.forEach(function (panel) {
            if (panel.getAttribute('data-evidence-paste-init')) return;
            panel.setAttribute('data-evidence-paste-init', '1');

            var form = panel.querySelector('[data-evidence-form]');
            var input = form ? form.querySelector('input[type="file"][name="bukti[]"]') : null;
            if (!form || !input) return;

            var list = form.querySelector('[data-evidence-paste-list]');
            var listItems = list ? list.querySelector('.paste-list-items') : null;
            var messageEl = form.querySelector('[data-evidence-paste-message]');
            var files = [];
            var usedNames = {};

            function setMessage(text) {
                if (messageEl) messageEl.textContent = text || '';
            }

            function extFor(type) {
                return PASTE_ALLOWED_MIME[(type || '').toLowerCase()] || null;
            }

            function pad(n) { return (n < 10 ? '0' : '') + n; }

            function makePasteName(type) {
                var now = new Date();
                var ext = extFor(type) || 'png';
                var base = 'tempel-' + now.getFullYear() + pad(now.getMonth() + 1) + pad(now.getDate()) +
                    '-' + pad(now.getHours()) + pad(now.getMinutes()) + pad(now.getSeconds());
                var name = base + '.' + ext;
                if (!usedNames[name]) { usedNames[name] = true; return name; }
                var i = 2;
                while (usedNames[base + '-' + i + '.' + ext]) i++;
                usedNames[base + '-' + i + '.' + ext] = true;
                return base + '-' + i + '.' + ext;
            }

            function syncInput() {
                var dt = new DataTransfer();
                files.forEach(function (f) { dt.items.add(f); });
                input.files = dt.files;
                renderList();
            }

            function renderList() {
                if (!list || !listItems) return;
                listItems.innerHTML = '';
                if (files.length === 0) {
                    list.hidden = true;
                    return;
                }
                list.hidden = false;
                files.forEach(function (f, idx) {
                    var li = document.createElement('li');
                    li.className = 'paste-item';

                    var name = document.createElement('span');
                    name.className = 'paste-name';
                    name.textContent = f.name;

                    var size = document.createElement('span');
                    size.className = 'paste-size';
                    size.textContent = formatBytes(f.size);

                    var remove = document.createElement('button');
                    remove.type = 'button';
                    remove.className = 'btn paste-remove';
                    remove.textContent = 'Hapus';
                    remove.addEventListener('click', function () {
                        files.splice(idx, 1);
                        syncInput();
                    });

                    li.appendChild(name);
                    li.appendChild(size);
                    li.appendChild(remove);
                    listItems.appendChild(li);
                });
            }

            input.addEventListener('change', function () {
                files = files.concat(Array.prototype.slice.call(input.files));
                syncInput();
            });

            panel.addEventListener('paste', function (e) {
                if (panel.hidden) return;

                var cd = e.clipboardData;
                if (!cd) return;

                var pasted = [];
                if (cd.items) {
                    for (var i = 0; i < cd.items.length; i++) {
                        var item = cd.items[i];
                        if (item.kind === 'file') {
                            var f = item.getAsFile();
                            if (f) pasted.push(f);
                        }
                    }
                }
                if (pasted.length === 0 && cd.files) {
                    for (var j = 0; j < cd.files.length; j++) pasted.push(cd.files[j]);
                }

                if (pasted.length === 0) {
                    setMessage('Tempel gambar atau screenshot bukti (Ctrl+V), bukan teks.');
                    return;
                }

                e.preventDefault();

                var added = false;
                pasted.forEach(function (f) {
                    var ext = extFor(f.type);
                    if (!ext) {
                        setMessage('Berkas "' + (f.name || 'tanpa nama') + '" ditolak: jenis file tidak diizinkan.');
                        return;
                    }
                    if (f.size > PASTE_MAX_BYTES) {
                        setMessage('Berkas "' + (f.name || 'tanpa nama') + '" ditolak: melebihi 10 MB.');
                        return;
                    }
                    var name = f.name;
                    if (!name) name = makePasteName(f.type);
                    var file = new File([f], name, { type: f.type, lastModified: f.lastModified || Date.now() });
                    files.push(file);
                    added = true;
                });

                if (added) setMessage('');
                syncInput();
            });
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
                    initEvidencePaste(body);
                }
                var titleSrc = body ? body.querySelector('[data-modal-title]') : null;
                if (titleSrc) { titleEl.textContent = titleSrc.textContent.trim(); titleSrc.remove(); }
                clearErrors();
            });
    }

    function openModal(url, trigger, viaKeyboard) {
        if (!dialog) return;
        lastTrigger = trigger || document.activeElement;
        restoreFocus = !!viaKeyboard;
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
            if (restoreFocus && lastTrigger) {
                lastTrigger.focus();
            } else if (document.activeElement && document.activeElement.blur) {
                document.activeElement.blur();
            }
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
            else if (res.status === 419) { renderErrors({ _: ['Sesi kedaluwarsa, muat ulang halaman.'] }); }
            else if (res.status === 422 && res.data && res.data.errors) { renderErrors(res.data.errors); }
            else if (res.status === 413) { renderErrors({ _: ['Berkas terlalu besar untuk server. Perkecil berkas lalu coba lagi.'] }); }
            else { renderErrors({ _: ['Penyimpanan gagal.'] }); }
        }).catch(function () {
            renderErrors({ _: ['Gagal menyimpan. Periksa koneksi lalu coba lagi.'] });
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
            else if (res.status === 419) { renderErrors({ _: ['Sesi kedaluwarsa, muat ulang halaman.'] }); }
            else if (res.status === 422 && res.data && res.data.errors) { renderErrors(res.data.errors); }
            else if (res.status === 413) { renderErrors({ _: ['Berkas terlalu besar untuk server. Perkecil berkas lalu coba lagi.'] }); }
            else { renderErrors({ _: ['Unggah gagal.'] }); }
        }).catch(function () {
            renderErrors({ _: ['Gagal menyimpan. Periksa koneksi lalu coba lagi.'] });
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
            else if (r.status === 419) { renderErrors({ _: ['Sesi kedaluwarsa, muat ulang halaman.'] }); }
            else if (r.status === 413) { renderErrors({ _: ['Berkas terlalu besar untuk server. Perkecil berkas lalu coba lagi.'] }); }
            else { renderErrors({ _: ['Hapus gagal.'] }); }
        }).catch(function () {
            renderErrors({ _: ['Gagal menyimpan. Periksa koneksi lalu coba lagi.'] });
        });
    }

    document.addEventListener('click', function (e) {
        var link = e.target.closest('[data-cell-modal]');
        if (link) {
            e.preventDefault();
            var href = link.getAttribute('href');
            var url = href + (href.indexOf('?') === -1 ? '?modal=1' : '&modal=1');
            openModal(url, link, e.detail === 0);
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

    document.addEventListener('pointerdown', function () {
        lastPointerAt = Date.now();
    }, true);

    initTabs();
    initEvidencePaste();
})();
