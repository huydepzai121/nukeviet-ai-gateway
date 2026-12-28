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

    function app() {
        return document.getElementById('aigw-app');
    }

    function toastNetworkError() {
        toast(app().dataset.networkError || 'Network error', 'error');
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

    // Sao chép kiểu cũ, dùng khi trang không ở ngữ cảnh an toàn hoặc trình duyệt từ chối clipboard
    function copyFallback(text, btn) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        // Đặt trong modal đang mở, nếu không modal sẽ giành lại focus và làm mất vùng chọn
        const box = (btn && btn.closest('.modal-content')) || document.body;
        box.appendChild(ta);
        ta.select();
        let ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (err) {
            ok = false;
        }
        box.removeChild(ta);
        return ok;
    }

    function copyText(text, btn) {
        const done = function (ok) {
            if (!btn) {
                return;
            }
            if (!ok) {
                const input = btn.dataset.copy ? document.querySelector(btn.dataset.copy) : null;
                if (input && input.select) {
                    input.focus();
                    input.select();
                }
                if (btn.dataset.copyFailed) {
                    toast(btn.dataset.copyFailed, 'error');
                }
                return;
            }
            btn.classList.add('is-copied');
            if (btn.dataset.copied && !btn.dataset.label) {
                btn.dataset.label = btn.innerHTML;
                btn.textContent = btn.dataset.copied;
            }
            clearTimeout(btn.copyTimer);
            btn.copyTimer = setTimeout(function () {
                btn.classList.remove('is-copied');
                if (btn.dataset.label) {
                    btn.innerHTML = btn.dataset.label;
                    delete btn.dataset.label;
                }
            }, 2000);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () {
                done(true);
            }, function () {
                done(copyFallback(text, btn));
            });
        } else {
            done(copyFallback(text, btn));
        }
    }

    // Trạng thái đang gửi: khóa nút, đổi chữ và chặn gửi lần hai
    function setBusy(form, busy) {
        const btn = form.querySelector('[type="submit"]');
        form.dataset.busy = busy ? '1' : '';
        btn.disabled = busy;
        btn.setAttribute('aria-busy', busy ? 'true' : 'false');
        if (!btn.dataset.busyText) {
            return;
        }
        if (busy) {
            btn.dataset.label = btn.innerHTML;
            btn.innerHTML = '<span class="aigw-spinner" aria-hidden="true"></span> ';
            btn.appendChild(document.createTextNode(btn.dataset.busyText));
        } else if (btn.dataset.label) {
            btn.innerHTML = btn.dataset.label;
            delete btn.dataset.label;
        }
    }

    function showFieldError(form, name, mess) {
        const input = form.querySelector('[name="' + name + '"]');
        if (!input) {
            toast(mess, 'error');
            return;
        }
        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');
        const fb = input.closest('.aigw-field').querySelector('.aigw-field-error');
        if (fb) {
            fb.textContent = mess;
        } else {
            toast(mess, 'error');
        }
        input.focus();
    }

    function clearFieldErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(function (el) {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });
        form.querySelectorAll('.aigw-field-error').forEach(function (el) { el.textContent = ''; });
    }

    function formatTime(sec) {
        const m = Math.floor(sec / 60);
        const s = sec % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    // Nạp tiền: hiện QR và hỏi trạng thái định kỳ
    function startTopup(res) {
        const card = document.getElementById('aigw-qr-card');
        const img = document.getElementById('aigw-qr-img');
        const status = document.getElementById('aigw-qr-status');
        const statusText = document.getElementById('aigw-qr-status-text');
        const countdown = document.getElementById('aigw-qr-countdown');
        document.getElementById('aigw-topup-form').hidden = true;
        document.getElementById('aigw-qr').hidden = false;
        img.src = res.qr;
        document.getElementById('aigw-qr-amount').textContent = res.amount;
        document.getElementById('aigw-qr-code').textContent = res.code;
        let stopped = false;
        let tick = 0;

        // Lệnh đã xong: gỡ hẳn mã QR và nội dung chuyển khoản để không ai chuyển tiền vào lệnh cũ
        const close = function (paid) {
            clearInterval(tick);
            card.classList.toggle('is-paid', paid);
            card.classList.toggle('is-expired', !paid);
            img.removeAttribute('src');
            document.getElementById('aigw-qr-code').textContent = '';
            countdown.textContent = '';
            statusText.textContent = paid ? status.dataset.paid : status.dataset.expired;
        };

        const showLeft = function () {
            const left = res.expire - Math.floor(Date.now() / 1000);
            if (left > 0) {
                countdown.textContent = formatTime(left);
            } else {
                // Hết giờ thì đóng mã ngay, vẫn hỏi máy chủ tiếp vì tiền có thể vừa về
                close(false);
            }
        };
        tick = setInterval(showLeft, 1000);
        showLeft();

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
                    close(true);
                    document.getElementById('aigw-balance-value').textContent = r.balance;
                    setTimeout(function () {
                        window.location.reload();
                    }, 2500);
                } else if (r.state >= 2) {
                    stopped = true;
                    close(false);
                } else {
                    setTimeout(poll, 5000);
                }
            }).catch(function () {
                setTimeout(poll, 8000);
            });
        };
        setTimeout(poll, 5000);
    }

    // Bảng giá: lọc model theo từ khóa và theo hãng
    function initModelFilter() {
        const input = document.getElementById('aigw-model-search');
        if (!input) {
            return;
        }
        const pills = document.querySelectorAll('[data-model-vendor]');
        let vendor = '';
        const apply = function () {
            const q = input.value.trim().toLowerCase();
            let total = 0;
            document.querySelectorAll('[data-model-group]').forEach(function (group) {
                let shown = 0;
                group.querySelectorAll('[data-model-row]').forEach(function (row) {
                    const ok = (vendor === '' || row.dataset.vendor === vendor) && row.dataset.modelRow.indexOf(q) !== -1;
                    row.hidden = !ok;
                    shown += ok ? 1 : 0;
                });
                group.hidden = shown === 0;
                total += shown;
            });
            document.getElementById('aigw-model-empty').hidden = total > 0;
        };
        const choose = function (value) {
            vendor = value;
            pills.forEach(function (p) { p.setAttribute('aria-pressed', p.dataset.modelVendor === value ? 'true' : 'false'); });
            apply();
        };
        input.addEventListener('input', apply);
        pills.forEach(function (p) {
            p.addEventListener('click', function () { choose(p.dataset.modelVendor); });
        });
        document.querySelector('[data-model-reset]').addEventListener('click', function () {
            input.value = '';
            choose('');
            input.focus();
        });
        // Trình duyệt có thể điền lại ô tìm khi bấm quay lại
        if (input.value) {
            apply();
        }
    }

    // Tài liệu: đánh dấu mục đang xem trong mục lục
    function initToc() {
        const links = Array.prototype.slice.call(document.querySelectorAll('.aigw-docs-toc a[href^="#"]'));
        if (!links.length) {
            return;
        }
        const sections = links.map(function (a) { return document.getElementById(a.getAttribute('href').substring(1)); });
        const mark = function () {
            let cur = 0;
            sections.forEach(function (sec, i) {
                if (sec.getBoundingClientRect().top <= 120) {
                    cur = i;
                }
            });
            // Cuối trang: mục cuối có thể không lên tới đầu màn hình
            if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2) {
                cur = links.length - 1;
            }
            links.forEach(function (a, i) {
                a.classList.toggle('is-active', i === cur);
                if (i === cur) {
                    a.setAttribute('aria-current', 'location');
                } else {
                    a.removeAttribute('aria-current');
                }
            });
        };
        window.addEventListener('scroll', mark, { passive: true });
        mark();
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
            copyText(codeBtn.closest('.aigw-code-box').querySelector('pre').textContent, codeBtn);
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
            clearFieldErrors(preset.closest('form'));
            markPreset();
            return;
        }
        const act = e.target.closest('[data-aigw-action]');
        if (act) {
            e.preventDefault();
            act.disabled = true;
            post({ action: act.dataset.aigwAction, id: act.dataset.id }).then(function (r) {
                if (r.status === 'success') {
                    window.location.reload();
                } else {
                    act.disabled = false;
                    toast(r.mess, 'error');
                }
            }).catch(function () {
                act.disabled = false;
                toastNetworkError();
            });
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

    // Phải nghe bằng jQuery: site.js bắt nút gửi rồi gọi $(form).submit(), jQuery chuyển tiếp sang
    // form.submit() của trình duyệt nên addEventListener('submit') không nhận được sự kiện nào
    jQuery(document).on('submit', '[data-aigw-form]', function (e) {
        const form = this;
        e.preventDefault();
        if (form.dataset.busy) {
            return;
        }
        clearFieldErrors(form);
        // Tạo khóa và nạp tiền đều gửi action=create, data-aigw-form chỉ để chọn cách hiện kết quả
        const data = { action: 'create' };
        new FormData(form).forEach(function (v, k) {
            data[k] = v;
        });
        setBusy(form, true);
        post(data).then(function (r) {
            if (r.status !== 'success') {
                setBusy(form, false);
                if (r.input) {
                    showFieldError(form, r.input, r.mess);
                } else {
                    toast(r.mess, 'error');
                }
                return;
            }
            if (form.dataset.aigwForm === 'create') {
                // Giữ nút khóa tới khi trang tải lại để không tạo thêm khóa thứ hai
                showNewKey(r.key);
                return;
            }
            setBusy(form, false);
            if (form.dataset.aigwForm === 'topup') {
                startTopup(r);
            }
        }).catch(function () {
            setBusy(form, false);
            toastNetworkError();
        });
    });

    // Nút mức tiền sáng lên khi trùng với số tiền trong ô nhập
    function markPreset() {
        const input = document.getElementById('aigw-amount');
        document.querySelectorAll('[data-amount]').forEach(function (b) {
            const on = b.dataset.amount === input.value;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
    }

    // Bật tắt chế độ sáng, tối trên mọi trang: theo hệ thống cho tới khi người xem tự chọn
    function initTheme() {
        const html = document.documentElement;
        const THEME_KEY = 'aigw_theme_pref';
        let chosen = null;
        try {
            chosen = localStorage.getItem(THEME_KEY);
        } catch (err) {
            // Trình duyệt chặn localStorage thì chỉ nhớ trong lần xem này
        }
        document.querySelectorAll('[data-aigw-theme-toggle]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                chosen = html.getAttribute('data-aigw-theme') === 'dark' ? 'light' : 'dark';
                html.setAttribute('data-aigw-theme', chosen);
                try {
                    localStorage.setItem(THEME_KEY, chosen);
                } catch (err) {
                    // Như trên
                }
            });
        });
        window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', function (e) {
            if (chosen !== 'dark' && chosen !== 'light') {
                html.setAttribute('data-aigw-theme', e.matches ? 'dark' : 'light');
            }
        });
    }

    // Thanh bên trên màn hình nhỏ và menu của khách trên điện thoại: mở bằng nút, đóng bằng nút, nền mờ hoặc Esc
    function initMenus() {
        const wire = function (toggleSel, closeSel, box, openClass, behind) {
            const btn = document.querySelector(toggleSel);
            if (!btn || !box) {
                return;
            }
            const set = function (open) {
                box.classList.toggle(openClass, open);
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
                // Giữ phím Tab trong ngăn kéo: phần trang phía sau lớp nền mờ không nhận focus
                if (behind) {
                    behind.inert = open;
                }
            };
            if (behind) {
                // Kéo rộng cửa sổ thì thanh bên luôn hiện, trang phía sau phải dùng được
                window.matchMedia('(min-width: 1024px)').addEventListener('change', function (e) {
                    if (e.matches) {
                        set(false);
                    }
                });
            }
            btn.addEventListener('click', function () {
                const open = !box.classList.contains(openClass);
                set(open);
                const closeBtn = open && closeSel ? box.querySelector('button' + closeSel) : null;
                if (closeBtn) {
                    closeBtn.focus();
                }
            });
            if (closeSel) {
                box.querySelectorAll(closeSel).forEach(function (el) {
                    el.addEventListener('click', function () {
                        set(false);
                        btn.focus();
                    });
                });
            }
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && box.classList.contains(openClass)) {
                    set(false);
                    btn.focus();
                }
            });
        };
        wire('[data-aigw-side-toggle]', '[data-aigw-side-close]', app(), 'side-open', document.querySelector('.aigw-ws-main'));
        wire('[data-aigw-pub-menu]', '', document.getElementById('aigw-pub-menu'), 'is-open');
    }

    // Trang khóa API: hộp xóa lấy tên khóa từ nút vừa bấm, liên kết từ trang khác mở sẵn hộp tạo khóa
    function initKeys() {
        const del = document.getElementById('aigw-delete-key');
        const create = document.getElementById('aigw-create-key');
        if (!del || !create) {
            return;
        }
        del.addEventListener('show.bs.modal', function (e) {
            if (e.relatedTarget) {
                del.querySelector('[data-aigw-delete-name]').textContent = e.relatedTarget.dataset.title;
                del.querySelector('[data-aigw-action]').dataset.id = e.relatedTarget.dataset.id;
            }
        });
        create.addEventListener('shown.bs.modal', function () {
            document.getElementById('aigw-key-title').focus();
        });
        if (window.location.hash === '#aigw-create-key') {
            window.history.replaceState(null, '', window.location.pathname + window.location.search);
            window.bootstrap.Modal.getOrCreateInstance(create).show();
        }
    }

    function init() {
        initTheme();
        initMenus();
        initModelFilter();
        initToc();
        initKeys();
        const amount = document.getElementById('aigw-amount');
        if (amount) {
            amount.addEventListener('input', markPreset);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
