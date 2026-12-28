/**
 * NukeViet AI Gateway - trang chủ
 * Nội dung do máy chủ dựng sẵn, tệp này chỉ đổi trạng thái. Nút sao chép và chế độ sáng, tối dùng chung aigateway.js
 */
(function () {
    'use strict';

    const root = document.querySelector('.aigw-lp');
    if (!root) {
        return;
    }

    /* Menu trên điện thoại */
    const menuBtn = root.querySelector('[data-lp-menu]');
    const menu = document.getElementById('lp-menu');
    function openMenu(open) {
        menu.classList.toggle('is-open', open);
        menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    menuBtn.addEventListener('click', function () {
        openMenu(!menu.classList.contains('is-open'));
    });
    menu.addEventListener('click', function (e) {
        if (e.target.closest('a')) {
            openMenu(false);
        }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && menu.classList.contains('is-open')) {
            openMenu(false);
            menuBtn.focus();
        }
    });

    /* Nhóm thẻ: bấm hoặc dùng phím mũi tên */
    function initTabs(list, onSelect) {
        const tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
        function select(tab) {
            tabs.forEach(function (t) {
                const on = t === tab;
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                t.tabIndex = on ? 0 : -1;
                document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
            });
            if (onSelect) {
                onSelect(tab);
            }
        }
        tabs.forEach(function (tab, i) {
            tab.addEventListener('click', function () {
                select(tab);
            });
            tab.addEventListener('keydown', function (e) {
                const step = { ArrowRight: 1, ArrowLeft: -1 }[e.key];
                if (step) {
                    e.preventDefault();
                    const next = tabs[(i + step + tabs.length) % tabs.length];
                    select(next);
                    next.focus();
                }
            });
        });
    }

    /* Nhóm nút chọn một: gọi lại với nút vừa chọn */
    function initChoice(buttons, onSelect) {
        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                buttons.forEach(function (b) {
                    b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
                });
                onSelect(btn);
            });
        });
    }

    /* Khung mã mẫu */
    const copyBtn = document.getElementById('lp-code-copy');
    initTabs(document.getElementById('lp-sdk-tabs'), function (tab) {
        copyBtn.dataset.copy = '#' + tab.getAttribute('aria-controls');
        document.getElementById('lp-endpoint').textContent = tab.dataset.endpoint;
    });
    initChoice(root.querySelectorAll('[data-lp-model]'), function (btn) {
        root.querySelectorAll('.lp-workbench [data-lp-model-name]').forEach(function (el) {
            el.textContent = btn.dataset.lpModel;
        });
        document.getElementById('lp-price').textContent = btn.dataset.price;
    });

    /* Đường đi của một request */
    initChoice(root.querySelectorAll('[data-lp-flow]'), function (btn) {
        root.querySelectorAll('[data-lp-flow-case]').forEach(function (el) {
            el.hidden = el.dataset.lpFlowCase !== btn.dataset.lpFlow;
        });
    });

    /* Bảng giá: lọc theo hãng */
    initChoice(root.querySelectorAll('[data-lp-vendor]'), function (btn) {
        root.querySelectorAll('[data-lp-row]').forEach(function (row) {
            row.hidden = btn.dataset.lpVendor !== '' && row.dataset.lpRow !== btn.dataset.lpVendor;
        });
    });

    /* Tích hợp nhanh */
    initTabs(document.getElementById('lp-connect-tabs'));
})();
