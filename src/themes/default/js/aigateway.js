/**
 * NukeViet AI Gateway - giao diện người dùng
 */
(function () {
    'use strict';

    function toast(msg, type) {
        if (typeof window.nvToast === 'function') {
            window.nvToast(msg, type || 'success');
        } else {
            window.alert(msg);
        }
    }

    function confirmBox(msg, cb) {
        if (typeof window.nvConfirm === 'function') {
            window.nvConfirm(msg, cb);
        } else if (window.confirm(msg)) {
            cb();
        }
    }

    function app() {
        return document.getElementById('aigw-app');
    }

    function post(data) {
        const root = app();
        const body = new FormData();
        body.append('checkss', root.dataset.checkss);
        Object.keys(data).forEach(function (k) {
            body.append(k, data[k]);
        });
        return fetch(root.dataset.action.replace(/&amp;/g, '&'), {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) {
            return r.text().then(function (txt) {
                try {
                    return JSON.parse(txt);
                } catch (err) {
                    // Máy chủ trả về trang HTML hoặc lỗi PHP thay vì JSON
                    return { status: 'error', mess: 'HTTP ' + r.status + ': ' + (txt.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().substring(0, 200) || 'empty response') };
                }
            });
        });
    }

    function copyText(text, btn) {
        const done = function () {
            if (!btn) {
                return;
            }
            btn.classList.add('is-copied');
            setTimeout(function () {
                btn.classList.remove('is-copied');
            }, 1500);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done);
        } else {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            done();
        }
    }

    function showFieldError(form, name, mess) {
        const input = form.querySelector('[name="' + name + '"]');
        if (!input) {
            toast(mess, 'error');
            return;
        }
        input.classList.add('is-invalid');
        const fb = input.closest('div').parentNode.querySelector('.invalid-feedback');
        if (fb) {
            fb.textContent = mess;
        } else {
            toast(mess, 'error');
        }
        input.focus();
    }

    function formatTime(sec) {
        const m = Math.floor(sec / 60);
        const s = sec % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    // Nạp tiền: hiện QR và hỏi trạng thái định kỳ
    function startTopup(res) {
        const form = document.querySelector('[data-aigw-form="topup"]');
        const box = document.getElementById('aigw-qr');
        form.classList.add('d-none');
        box.classList.remove('d-none');
        document.getElementById('aigw-qr-img').src = res.qr;
        document.getElementById('aigw-qr-amount').textContent = res.amount;
        document.getElementById('aigw-qr-code').textContent = res.code;
        const status = document.getElementById('aigw-qr-status');
        const countdown = document.getElementById('aigw-qr-countdown');
        let stopped = false;

        const tick = setInterval(function () {
            const left = res.expire - Math.floor(Date.now() / 1000);
            countdown.textContent = left > 0 ? formatTime(left) : '0:00';
        }, 1000);

        const poll = function () {
            if (stopped) {
                return;
            }
            post({ action: 'check', code: res.code }).then(function (r) {
                if (r.status !== 'success') {
                    return;
                }
                if (r.state === 1) {
                    stopped = true;
                    clearInterval(tick);
                    status.classList.add('is-paid');
                    status.textContent = status.dataset.paid || 'OK';
                    document.getElementById('aigw-balance-value').textContent = r.balance;
                    setTimeout(function () {
                        window.location.reload();
                    }, 2500);
                } else if (r.state >= 2) {
                    stopped = true;
                    clearInterval(tick);
                    status.classList.add('is-expired');
                    status.textContent = status.dataset.expired || 'Expired';
                } else {
                    setTimeout(poll, 5000);
                }
            }).catch(function () {
                setTimeout(poll, 8000);
            });
        };
        setTimeout(poll, 5000);
    }

    // Bảng giá: lọc model theo từ khóa
    function initModelSearch() {
        const input = document.getElementById('aigw-model-search');
        if (!input) {
            return;
        }
        const empty = document.getElementById('aigw-model-empty');
        input.addEventListener('input', function () {
            const q = input.value.trim().toLowerCase();
            let total = 0;
            document.querySelectorAll('.aigw-model-group').forEach(function (group) {
                let shown = 0;
                group.querySelectorAll('[data-model-row]').forEach(function (row) {
                    const ok = q === '' || row.dataset.modelRow.indexOf(q) !== -1 || group.dataset.vendor.toLowerCase().indexOf(q) !== -1;
                    row.classList.toggle('d-none', !ok);
                    if (ok) {
                        shown++;
                    }
                });
                group.classList.toggle('d-none', shown === 0);
                total += shown;
            });
            if (empty) {
                empty.classList.toggle('d-none', total > 0);
            }
        });
    }

    // Tài liệu: đánh dấu mục đang xem trong mục lục
    function initToc() {
        const links = document.querySelectorAll('.aigw-toc a[href^="#"]');
        if (!links.length || !('IntersectionObserver' in window)) {
            return;
        }
        const map = {};
        links.forEach(function (a) {
            map[a.getAttribute('href').substring(1)] = a;
        });
        const io = new IntersectionObserver(function (entries) {
            entries.forEach(function (en) {
                if (en.isIntersecting && map[en.target.id]) {
                    links.forEach(function (a) { a.classList.remove('active'); });
                    map[en.target.id].classList.add('active');
                }
            });
        }, { rootMargin: '-90px 0px -60% 0px' });
        Object.keys(map).forEach(function (id) {
            const el = document.getElementById(id);
            if (el) {
                io.observe(el);
            }
        });
    }

    document.addEventListener('click', function (e) {
        const copyBtn = e.target.closest('[data-copy]');
        if (copyBtn) {
            e.preventDefault();
            const target = document.querySelector(copyBtn.dataset.copy);
            if (target) {
                copyText(target.value !== undefined && target.tagName === 'INPUT' ? target.value : target.textContent.trim(), copyBtn);
            }
            return;
        }
        const codeBtn = e.target.closest('[data-copy-code]');
        if (codeBtn) {
            copyText(codeBtn.closest('.aigw-code').querySelector('pre').textContent, codeBtn);
            return;
        }
        const textBtn = e.target.closest('[data-copy-text]');
        if (textBtn) {
            copyText(textBtn.dataset.copyText, textBtn);
            return;
        }
        if (e.target.closest('[data-aigw-reload]')) {
            window.location.reload();
            return;
        }
        const preset = e.target.closest('[data-amount]');
        if (preset) {
            document.getElementById('aigw-amount').value = preset.dataset.amount;
            preset.parentNode.querySelectorAll('.active').forEach(function (b) { b.classList.remove('active'); });
            preset.classList.add('active');
            return;
        }
        const act = e.target.closest('[data-aigw-action]');
        if (act) {
            e.preventDefault();
            const run = function () {
                act.disabled = true;
                post({ action: act.dataset.aigwAction, id: act.dataset.id }).then(function (r) {
                    if (r.status === 'success') {
                        window.location.reload();
                    } else {
                        act.disabled = false;
                        toast(r.mess, 'error');
                    }
                });
            };
            if (act.dataset.confirm) {
                confirmBox(act.dataset.confirm, run);
            } else {
                run();
            }
        }
    });

    // Đóng hộp tạo khóa xong mới mở hộp hiện khóa, tránh hai modal chồng nhau khi đang chuyển cảnh
    function showNewKey(key) {
        const createEl = document.getElementById('aigw-create-key');
        const newEl = document.getElementById('aigw-new-key');
        document.getElementById('aigw-new-key-value').value = key;
        if (!window.bootstrap || !window.bootstrap.Modal || !newEl) {
            window.prompt('API key', key);
            window.location.reload();
            return;
        }
        const openNew = function () {
            window.bootstrap.Modal.getOrCreateInstance(newEl).show();
        };
        if (createEl && createEl.classList.contains('show')) {
            createEl.addEventListener('hidden.bs.modal', openNew, { once: true });
            window.bootstrap.Modal.getOrCreateInstance(createEl).hide();
        } else {
            openNew();
        }
    }

    document.addEventListener('submit', function (e) {
        const form = e.target.closest('[data-aigw-form]');
        if (!form) {
            return;
        }
        e.preventDefault();
        form.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
        const data = { action: form.dataset.aigwForm };
        new FormData(form).forEach(function (v, k) {
            data[k] = v;
        });
        const btn = form.querySelector('[type="submit"]');
        btn.disabled = true;
        post(data).then(function (r) {
            btn.disabled = false;
            if (r.status !== 'success') {
                if (r.input) {
                    showFieldError(form, r.input, r.mess);
                } else {
                    toast(r.mess, 'error');
                }
                return;
            }
            if (form.dataset.aigwForm === 'create') {
                showNewKey(r.key);
            } else if (form.dataset.aigwForm === 'topup') {
                startTopup(r);
            }
        }).catch(function () {
            btn.disabled = false;
            toast('Network error', 'error');
        });
    });

    // Mở và đóng thanh bên trên màn hình nhỏ
    function initSidebar() {
        var app = document.getElementById('aigw-app');
        if (!app || !app.classList.contains('aigw-shell')) {
            return;
        }
        document.addEventListener('click', function (e) {
            if (e.target.closest('[data-aigw-side-toggle]')) {
                app.classList.toggle('side-open');
            } else if (e.target.closest('[data-aigw-side-close]')) {
                app.classList.remove('side-open');
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                app.classList.remove('side-open');
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initSidebar();
            initModelSearch();
            initToc();
        });
    } else {
        initSidebar();
        initModelSearch();
        initToc();
    }
})();
