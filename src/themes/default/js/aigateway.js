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
            return r.json();
        });
    }

    function copyText(text, btn) {
        const done = function () {
            if (!btn) {
                return;
            }
            const icon = btn.querySelector('i');
            if (icon) {
                const old = icon.className;
                icon.className = 'fa-solid fa-check';
                setTimeout(function () {
                    icon.className = old;
                }, 1500);
            }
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
                    status.innerHTML = '<i class="fa-solid fa-circle-check"></i> <span>' + (status.dataset.paid || 'OK') + '</span>';
                    document.getElementById('aigw-balance-value').textContent = r.balance;
                    setTimeout(function () {
                        window.location.reload();
                    }, 2500);
                } else if (r.state >= 2) {
                    stopped = true;
                    clearInterval(tick);
                    status.classList.add('is-expired');
                    status.innerHTML = '<i class="fa-regular fa-clock"></i> <span>' + (status.dataset.expired || 'Expired') + '</span>';
                } else {
                    setTimeout(poll, 5000);
                }
            }).catch(function () {
                setTimeout(poll, 8000);
            });
        };
        setTimeout(poll, 5000);
    }

    function initChart() {
        const el = document.getElementById('aigw-chart');
        if (!el || typeof window.Chart === 'undefined') {
            return;
        }
        const data = JSON.parse(document.getElementById('aigw-chart-data').textContent);
        const lang = JSON.parse(document.getElementById('aigw-chart-lang').textContent);
        const ctx = el.getContext('2d');
        const grad = ctx.createLinearGradient(0, 0, 0, 260);
        grad.addColorStop(0, 'rgba(79,70,229,.85)');
        grad.addColorStop(1, 'rgba(124,58,237,.35)');
        new window.Chart(el, {
            data: {
                labels: data.map(function (d) { return d.label; }),
                datasets: [{
                    type: 'bar',
                    label: lang.cost,
                    data: data.map(function (d) { return d.charged; }),
                    backgroundColor: grad,
                    borderRadius: 6,
                    yAxisID: 'y',
                    order: 2
                }, {
                    type: 'line',
                    label: lang.requests,
                    data: data.map(function (d) { return d.requests; }),
                    borderColor: '#06b6d4',
                    backgroundColor: '#06b6d4',
                    tension: .35,
                    pointRadius: 3,
                    yAxisID: 'y1',
                    order: 1
                }]
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, grid: { color: 'rgba(15,23,42,.06)' } },
                    y1: { beginAtZero: true, position: 'right', grid: { display: false }, ticks: { precision: 0 } }
                }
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
            copyText(codeBtn.parentNode.querySelector('pre').textContent, codeBtn);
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
                const m1 = window.bootstrap.Modal.getOrCreateInstance(document.getElementById('aigw-create-key'));
                m1.hide();
                document.getElementById('aigw-new-key-value').value = r.key;
                window.bootstrap.Modal.getOrCreateInstance(document.getElementById('aigw-new-key')).show();
            } else if (form.dataset.aigwForm === 'topup') {
                startTopup(r);
            }
        }).catch(function () {
            btn.disabled = false;
            toast('Network error', 'error');
        });
    });

    if (document.readyState === 'complete') {
        initChart();
    } else {
        window.addEventListener('load', initChart);
    }
})();
