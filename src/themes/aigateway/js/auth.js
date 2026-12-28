/**
 * Theme AI Gateway - các trang đăng nhập, đăng ký, quên mật khẩu
 * Chỉ cập nhật phần khung quanh biểu mẫu: gửi và kiểm tra dữ liệu vẫn do users.js và nv.main.js làm
 */
(function () {
    'use strict';

    // Các hộp thoại của Bootstrap đổi màu theo nút sáng, tối của trang
    const html = document.documentElement;
    new MutationObserver(function () {
        html.setAttribute('data-bs-theme', html.getAttribute('data-aigw-theme') === 'dark' ? 'dark' : 'light');
    }).observe(html, { attributes: true, attributeFilter: ['data-aigw-theme'] });

    function setText(el, text) {
        if (el && el.textContent !== text) {
            el.textContent = text;
        }
    }

    // Đánh dấu bước đang làm ở cột trái, thanh tiến trình và dòng «Bước n»
    function markStep(root, current) {
        ['.ag-rail-steps', '.ag-auth-progress'].forEach(function (sel) {
            const items = root.querySelectorAll(sel + ' [data-auth-step]');
            items.forEach(function (li, i) {
                li.classList.toggle('is-done', i < current);
                li.classList.toggle('is-active', i === current);
                if (li.tagName === 'LI') {
                    i === current ? li.setAttribute('aria-current', 'step') : li.removeAttribute('aria-current');
                }
            });
            root.querySelectorAll('[data-auth-now]').forEach(function (el) {
                items.length && setText(el, String(Math.min(current + 1, items.length)));
            });
        });
    }

    function syncLostpass(root, form) {
        const ids = Array.from(root.querySelectorAll('.ag-rail-steps [data-auth-step]')).map(function (li) {
            return li.dataset.authStep;
        });
        const done = form.querySelector('[data-area="info"]').classList.contains('alert-success');
        markStep(root, done ? ids.length : Math.max(0, ids.indexOf(form.elements.step.value)));
    }

    // Sang bước xác thực 2 bước thì đổi tiêu đề và dòng mô tả
    function syncLogin(root, form) {
        const on = !form.querySelector('[data-area="step2"]').classList.contains('d-none');
        root.querySelectorAll('[data-auth-title], [data-auth-sub]').forEach(function (el) {
            if (el.dataset.step1 === undefined) {
                el.dataset.step1 = el.textContent;
            }
            setText(el, on ? el.dataset['2step'] : el.dataset.step1);
        });
    }

    // Nút hiện mật khẩu do bootstrap5-show-pass.js chèn vào không có tên và không vào được bằng phím Tab
    function syncEye(root, btn) {
        const input = btn.parentNode.querySelector('input');
        const label = input.type === 'password' ? root.dataset.passShow : root.dataset.passHide;
        if (btn.getAttribute('aria-label') !== label) {
            btn.removeAttribute('tabindex');
            btn.setAttribute('aria-label', label);
            btn.setAttribute('title', label);
        }
    }

    function sync(root, form) {
        form.querySelectorAll('.btn-eye').forEach(function (btn) {
            syncEye(root, btn);
        });
        form.querySelectorAll('.form-control, .form-select, .form-check-input, .btn-check').forEach(function (el) {
            const bad = el.classList.contains('is-invalid');
            if (bad !== (el.getAttribute('aria-invalid') === 'true')) {
                bad ? el.setAttribute('aria-invalid', 'true') : el.removeAttribute('aria-invalid');
            }
        });
        if (form.dataset.toggle === 'usersLostPass') {
            syncLostpass(root, form);
        } else if (form.dataset.toggle === 'userLogin') {
            syncLogin(root, form);
        }
    }

    // Chữ «Đang gửi...» trên nút, CSS chỉ hiện khi nút bị khóa trong lúc chờ máy chủ
    function addBusy(root, btn) {
        const busy = document.createElement('span');
        busy.className = 'ag-busy';
        busy.textContent = root.dataset.busy;
        btn.appendChild(busy);
    }

    /**
     * Lỗi máy chủ trả về mà không thuộc ô nào (sai mật khẩu, hết phiên) hiện thành khung ngay trên các ô nhập,
     * thay cho thông báo nổi ở góc màn hình. Bấm gửi lại hoặc bấm Thiết lập lại thì khung biến mất
     */
    function serverErrors(form) {
        const area = form.querySelector('[data-area="form"]');
        const toast = nukeviet.toast;
        if (!area || typeof toast !== 'function') {
            return;
        }
        const box = document.createElement('div');
        box.setAttribute('role', 'alert');
        area.before(box);
        const clear = function () {
            box.className = '';
            box.textContent = '';
        };
        nukeviet.toast = function (text, level) {
            if ((level !== 'error' && level !== 'warning') || !area.checkVisibility()) {
                return toast.apply(this, arguments);
            }
            box.className = 'alert alert-' + (level === 'error' ? 'danger' : 'warning');
            const message = String(text?.message ?? text);
            // DOMPurify chỉ được nạp khi cài đặt lọc XSS đang bật, không có thì hiện dạng chữ thường
            if (typeof DOMPurify === 'undefined') {
                box.textContent = message;
            } else {
                box.innerHTML = DOMPurify.sanitize(message);
            }
            box.scrollIntoView({ block: 'nearest' });
        };
        // Chạy trước trình xử lý gửi của users.js, vốn gắn ở document
        jQuery(form).on('submit', clear);
        jQuery(form).on('click', '[data-toggle="nv-reset-form"]', clear);
    }

    /**
     * Đóng hộp thoại Bootstrap (quy định đăng ký, chọn tệp) thì trả tiêu điểm về nơi vừa mở nó.
     * Nếu phần khác đã đặt tiêu điểm vào chỗ mới thì giữ nguyên
     */
    function returnFocus(root) {
        const openers = new WeakMap();
        document.addEventListener('show.bs.modal', function (e) {
            if (root.contains(document.activeElement)) {
                openers.set(e.target, document.activeElement);
            }
        });
        document.addEventListener('hidden.bs.modal', function (e) {
            const opener = openers.get(e.target);
            const active = document.activeElement;
            openers.delete(e.target);
            if (opener && (!active || active === document.body || e.target.contains(active))) {
                opener.focus();
            }
        });
    }

    jQuery(function () {
        const root = document.querySelector('[data-ag-auth]');
        if (!root) {
            return;
        }
        returnFocus(root);
        root.querySelectorAll('form').forEach(function (form) {
            form.querySelectorAll('[type="submit"]').forEach(function (btn) {
                addBusy(root, btn);
            });
            serverErrors(form);
            sync(root, form);
            new MutationObserver(function () {
                sync(root, form);
            }).observe(form, { attributes: true, subtree: true, childList: true, attributeFilter: ['class', 'type'] });
        });
    });
})();
