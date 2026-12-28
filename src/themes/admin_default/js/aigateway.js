/**
 * NukeViet AI Gateway - quản trị
 * Nút có data-aigw-action gửi POST action/id/checkss tới trang hiện tại.
 */
(function ($) {
    'use strict';

    const root = () => $('.aigw-admin').first();

    function formAction() {
        return (root().data('action') || window.location.href).toString().replace(/&amp;/g, '&');
    }

    function checkss() {
        return root().data('checkss') || $('input[name="checkss"]').first().val() || '';
    }

    function post(data, done) {
        data.checkss = checkss();
        $.ajax({ url: formAction(), type: 'POST', data: data, dataType: 'json', cache: false })
            .done(done)
            .fail((xhr, text) => nvToast(text || 'Error', 'error'));
    }

    function runAction(el) {
        const $el = $(el);
        const isSwitch = $el.is(':checkbox');
        const icon = $el.find('[data-icon]');
        if (icon.length) {
            icon.removeClass(icon.data('icon')).addClass('fa-spinner fa-spin-pulse');
        }
        $el.prop('disabled', true);
        post({ action: $el.data('aigw-action'), id: $el.data('id') || 0 }, function (res) {
            $el.prop('disabled', false);
            if (icon.length) {
                icon.removeClass('fa-spinner fa-spin-pulse').addClass(icon.data('icon'));
            }
            if (res.status !== 'success') {
                if (isSwitch) {
                    $el.prop('checked', !$el.prop('checked'));
                }
                nvToast(res.mess || 'Error', 'error');
                return;
            }
            if (res.mess) {
                nvToast(res.mess, 'success');
            }
            if ($el.data('refresh') || res.refresh) {
                setTimeout(() => window.location.reload(), res.mess ? 900 : 0);
            }
        });
    }

    $(document).on('click', '.aigw-admin button[data-aigw-action], .aigw-admin a[data-aigw-action]', function (e) {
        e.preventDefault();
        const el = this;
        const msg = $(el).data('confirm');
        if (msg) {
            nvConfirm(msg, () => runAction(el));
        } else {
            runAction(el);
        }
    });

    $(document).on('change', '.aigw-admin input[type="checkbox"][data-aigw-action]', function () {
        runAction(this);
    });

    // Mở modal và điền dữ liệu từ data-json
    $(document).on('click', '[data-aigw-modal]', function () {
        const modal = document.querySelector($(this).data('aigw-modal'));
        if (!modal) {
            return;
        }
        const data = $(this).data('json') || {};
        const form = $(modal).find('form')[0];
        if (form) {
            form.reset();
            $(form).find('.is-invalid').removeClass('is-invalid');
            $(form).find('input, textarea, select').each(function () {
                const name = this.name;
                if (!name || name === 'checkss' || name === 'action') {
                    return;
                }
                if (this.type === 'checkbox') {
                    this.checked = !!parseInt(data[name] || 0, 10);
                } else if (Object.prototype.hasOwnProperty.call(data, name)) {
                    let v = data[name];
                    if (this.type === 'number' && v !== null && v !== '') {
                        v = parseFloat(v);
                    }
                    $(this).val(v === null ? '' : v);
                } else if (name === 'id') {
                    $(this).val(0);
                }
            });
        }
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });

    // Chọn model trong danh sách thì thêm thành một dòng vào ô nhập
    $(document).on('change', 'select[data-aigw-append]', function () {
        const target = $($(this).data('aigw-append'));
        if (this.value) {
            const text = target.val().trim();
            target.val((text ? text + '\n' : '') + this.value);
        }
        this.value = '';
    });

    // Chỉ hiện ô nhập liên quan tới lựa chọn, dạng data-aigw-when="#ô-chọn=giá-trị"
    const syncWhen = function () {
        $('[data-aigw-when]').each(function () {
            const [sel, value] = $(this).data('aigw-when').split('=');
            $(this).toggleClass('d-none', $(sel).val() !== value);
        });
    };
    $(document).on('change', 'select', syncWhen);
    $(document).on('show.bs.modal', syncWhen);
    syncWhen();

    // Mẫu lời nhắc: thêm, xóa khối và gom thành JSON khi lưu
    const presetForm = $('#aigw-saver-form');
    const addBlock = function (tpl, box, values) {
        const block = $($(tpl).html().trim());
        block.find('[data-field]').each(function () {
            $(this).val(values[$(this).data('field')] || '');
        });
        $(box).append(block);
        return block;
    };
    const addPreset = function (p) {
        const block = addBlock('#aigw-preset-tpl', '#aigw-presets', p);
        (p.pairs || []).forEach(pair => addBlock('#aigw-pair-tpl', block.find('[data-pairs]'), pair));
    };
    const fields = function (box) {
        const out = {};
        $(box).find('[data-field]').each(function () {
            const key = $(this).data('field');
            if (!(key in out)) {
                out[key] = $(this).val();
            }
        });
        return out;
    };
    const syncPresets = function () {
        const select = $('#aigw-preset-active');
        const current = select.val() || select.data('value');
        select.find('option:gt(0)').remove();
        const list = $('#aigw-presets > *').map(function () {
            const p = fields(this);
            const name = p.name.trim();
            if (name) {
                select.append($('<option>').val(name).text(name).prop('selected', name === current));
            }
            return { name: name, system: p.system, pairs: $(this).find('[data-pairs] > *').map((i, el) => fields(el)).get() };
        }).get();
        presetForm.find('[name="presets"]').val(JSON.stringify(list));
    };
    if (presetForm.length) {
        JSON.parse(presetForm.find('[name="presets"]').val() || '[]').forEach(addPreset);
        syncPresets();
        presetForm.on('click', '[data-preset-add]', function () {
            addPreset({});
        });
        presetForm.on('click', '[data-pair-add]', function () {
            addBlock('#aigw-pair-tpl', $(this).closest('[data-block]').find('[data-pairs]'), {});
        });
        presetForm.on('click', '[data-block-remove]', function () {
            $(this).closest('[data-block]').remove();
            syncPresets();
        });
        presetForm.on('input', '[data-field]', syncPresets);
    }

    // Lọc nhanh bảng
    $(document).on('input', '[data-aigw-filter]', function () {
        const q = this.value.toLowerCase().trim();
        $($(this).data('aigw-filter')).find('tbody tr').each(function () {
            $(this).toggle(!q || this.textContent.toLowerCase().indexOf(q) !== -1);
        });
    });

    // Sao chép
    $(document).on('click', '[data-aigw-copy]', function () {
        const input = document.querySelector($(this).data('aigw-copy'));
        if (!input) {
            return;
        }
        const text = input.value || input.textContent;
        const vi = $('html').attr('lang') === 'vi';
        const done = (ok) => ok
            ? nvToast(vi ? 'Đã sao chép' : 'Copied', 'success')
            : nvToast(vi ? 'Trình duyệt chặn sao chép. Hãy nhấn Ctrl+C.' : 'Copying was blocked. Press Ctrl+C.', 'error');
        const fallback = () => {
            input.select && input.select();
            done(document.execCommand('copy'));
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(() => done(true), fallback);
        } else {
            fallback();
        }
    });

    // Bấm tên thành viên ở bảng số dư thì điền vào form điều chỉnh
    $(document).on('click', '[data-aigw-fill-user]', function (e) {
        e.preventDefault();
        $('#aigw-adjust-user').val($(this).data('aigw-fill-user')).trigger('focus');
    });

    // Nạp tiền thủ công: chọn thành viên bằng select2 tìm qua AJAX, cùng cách trang Tác giả của module News
    function depFill(u) {
        const box = $('#aigw-dep-info');
        if (!u) {
            box.addClass('d-none');
            return;
        }
        Object.keys(u).forEach((k) => box.find('[data-f="' + k + '"]').text(u[k]));
        box.find('[data-f="balance"]').toggleClass('text-danger', !!u.negative);
        box.removeClass('d-none');
    }
    function depError(msg) {
        $('#aigw-dep-user-err').text(msg || '');
    }
    function depLookup() {
        const id = $('#aigw-dep-user').val();
        depError('');
        if (!id) {
            depFill(null);
            return;
        }
        post({ action: 'lookup', user: '#' + id }, function (res) {
            if (res.status !== 'success') {
                depFill(null);
                depError(res.mess);
                return;
            }
            depFill(res.user);
        });
    }
    function depInit() {
        const sel = $('#aigw-dep-user');
        if (!sel.length || typeof $.fn.select2 !== 'function') {
            return;
        }
        sel.select2({
            language: typeof nv_lang_interface !== 'undefined' ? nv_lang_interface : 'vi',
            dir: $('html').attr('dir'),
            width: '100%',
            allowClear: true,
            placeholder: sel.data('placeholder'),
            minimumInputLength: 0,
            ajax: {
                url: formAction(),
                dataType: 'json',
                delay: 250,
                type: 'POST',
                data: (params) => ({ action: 'search', checkss: checkss(), q: params.term || '', page: params.page || 1 }),
                processResults: (data) => ({ results: data.results || [], pagination: { more: !!(data.pagination && data.pagination.more) } }),
                cache: false
            },
            templateResult: function (u) {
                if (u.loading || !u.id) {
                    return u.text;
                }
                const row = $('<div class="d-flex justify-content-between gap-2"><div class="min-w-0"><div class="fw-medium"></div><div class="small text-muted text-truncate"></div></div><div class="small text-nowrap"></div></div>');
                row.find('.fw-medium').text(u.text + ' #' + u.id);
                row.find('.text-muted').text([u.full_name, u.email].filter(Boolean).join(' · '));
                row.find('.text-nowrap').text(u.balance || '');
                return row;
            },
            templateSelection: (u) => u.text || ''
        });
        sel.on('change', depLookup);
    }
    $(depInit);
    $(document).on('click', '[data-aigw-dep-quick]', function () {
        $('#aigw-dep-amount').val($(this).data('aigw-dep-quick')).removeClass('is-invalid').trigger('focus');
    });
    $(document).on('submit', '#aigw-dep-form', function (e) {
        e.preventDefault();
        const form = $(this);
        const sel = $('#aigw-dep-user');
        const id = sel.val();
        const name = sel.find('option:selected').text() || ('#' + id);
        const amountEl = $('#aigw-dep-amount');
        const amount = parseFloat(amountEl.val());
        const kind = form.find('input[name="kind"]:checked').val();
        amountEl.removeClass('is-invalid');
        depError('');
        if (!id) {
            depError(form.data('choose'));
            sel.select2 && sel.select2('open');
            return;
        }
        if (!(amount > 0)) {
            amountEl.addClass('is-invalid').trigger('focus');
            return;
        }
        const shown = amount.toLocaleString() + ' ' + (form.data('currency') || '');
        const msg = (form.data(kind === 'sub' ? 'confirm-sub' : 'confirm-add') || '%s %s').replace('%s', shown).replace('%s', name);
        nvConfirm(msg, function () {
            const btn = form.find('[type="submit"]').prop('disabled', true);
            post({ action: 'deposit', user: '#' + id, amount: amount, kind: kind, note: form.find('[name="note"]').val() }, function (res) {
                btn.prop('disabled', false);
                if (res.status !== 'success') {
                    if (res.input === 'amount') {
                        amountEl.addClass('is-invalid').parent().find('.invalid-feedback').text(res.mess || '');
                    } else if (res.input === 'user') {
                        depError(res.mess);
                    }
                    nvToast(res.mess || 'Error', 'error');
                    return;
                }
                depFill(res.user);
                nvToast(res.mess, 'success');
                setTimeout(() => {
                    window.location.href = form.attr('action').replace(/&amp;/g, '&') + '&user=' + encodeURIComponent(res.user.username);
                }, 900);
            });
        });
    });

    // Admin tạo key: hiện key một lần
    window.aigwAdminKeyCreated = function (res) {
        const modal = $('#aigw-key-create');
        modal.find('.aigw-create-fields').addClass('d-none');
        modal.find('.aigw-created').removeClass('d-none');
        modal.find('[data-aigw-newkey]').val(res.key);
        modal.find('input, button').prop('disabled', false);
        // Nút gửi đã ẩn vẫn nhận phím Enter, khóa lại để không tạo thêm khóa thứ hai
        modal.find('[type="submit"]').prop('disabled', true);
        modal.data('reload', 1);
        return false;
    };
    $(document).on('hidden.bs.modal', '#aigw-key-create', function () {
        if ($(this).data('reload')) {
            window.location.reload();
        }
    });

    // Form upstream: đổi provider thì gợi ý base URL và hiện ô Bedrock
    function syncProvider() {
        const r = $('input[name="provider"]:checked');
        if (!r.length) {
            return;
        }
        const isBedrock = r.val() === 'bedrock';
        $('.aigw-if-bedrock').toggleClass('d-none', !isBedrock);
        const base = r.data('base');
        $('#aigw-base').attr('placeholder', base || (isBedrock ? 'https://bedrock-runtime.<region>.amazonaws.com' : 'https://'));
    }
    $(document).on('change', 'input[name="provider"]', syncProvider);

    // Form upstream: chọn nhà cung cấp trong danh mục thì điền sẵn địa chỉ, model và ẩn phần tự khai báo
    let catalog = null;
    let lastFill = null;

    function syncCatalog(fill) {
        const select = $('#aigw-catalog');
        if (!select.length) {
            return;
        }
        catalog = catalog || JSON.parse($('#aigw-catalog-data').text() || '{}');
        const item = catalog[select.val()] || null;
        const info = $('#aigw-catalog-info');
        $('.aigw-if-custom').toggleClass('d-none', item !== null);
        info.toggleClass('d-none', item === null || (!item.note && !item.key_url));
        if (item !== null) {
            info.find('[data-note]').text(item.note);
            info.find('[data-key-url]').attr('href', item.key_url || '#').toggleClass('d-none', !item.key_url);
        }
        if (!fill) {
            return;
        }
        // Chỉ thay những ô còn trống hoặc do lần chọn trước điền vào
        const put = function (el, value, old) {
            if (el.val().trim() === '' || el.val() === old || (el.is('#aigw-models') && el.val().trim() === '*')) {
                el.val(value);
            }
        };
        put($('#aigw-title'), item ? item.name : '', lastFill ? lastFill.name : '');
        put($('#aigw-models'), item ? item.models : '*', lastFill ? lastFill.models : '');
        $('#aigw-base').val(item ? item.base : '');
        if (item !== null) {
            $('#aigw-pv-' + item.format + '_compat').prop('checked', true).trigger('change');
        }
        $('#aigw-add-models').prop('checked', item !== null);
        lastFill = item;
    }
    $(document).on('change', '#aigw-catalog', () => syncCatalog(true));

    $(document).on('click', '#aigw-fetch-models', function () {
        const btn = $(this).prop('disabled', true);
        post({
            action: 'fetch_models',
            id: btn.data('id') || 0,
            catalog: $('#aigw-catalog').val(),
            provider: $('input[name="provider"]:checked').val(),
            base_url: $('#aigw-base').val().trim(),
            api_key: $('#aigw-key').val()
        }, function (res) {
            btn.prop('disabled', false);
            nvToast(res.mess || 'Error', res.status === 'success' ? 'success' : 'error');
            if (res.status === 'success') {
                $('#aigw-models').val(res.models.join('\n'));
            }
        });
    });

    // Biểu đồ 30 ngày
    function chart() {
        const el = document.getElementById('aigw-admin-chart');
        const dataEl = document.getElementById('aigw-admin-chart-data');
        if (!el || !dataEl || typeof Chart === 'undefined') {
            return;
        }
        const rows = JSON.parse(dataEl.textContent || '[]');
        const css = getComputedStyle(document.documentElement);
        const grid = css.getPropertyValue('--bs-border-color-translucent') || 'rgba(0,0,0,.1)';
        const text = css.getPropertyValue('--bs-secondary-color') || '#6c757d';
        new Chart(el, {
            data: {
                labels: rows.map(r => r.label),
                datasets: [
                    { type: 'bar', label: el.dataset.labelRequests || 'Requests', data: rows.map(r => r.requests), backgroundColor: 'rgba(99,102,241,.55)', borderRadius: 4, yAxisID: 'y' },
                    { type: 'bar', label: el.dataset.labelErrors || 'Errors', data: rows.map(r => r.errors), backgroundColor: 'rgba(239,68,68,.6)', borderRadius: 4, yAxisID: 'y' },
                    { type: 'line', label: el.dataset.labelCharged || 'Revenue', data: rows.map(r => r.charged), borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.12)', fill: true, tension: .35, pointRadius: 0, yAxisID: 'y1' }
                ]
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { labels: { color: text, boxWidth: 12 } } },
                scales: {
                    x: { stacked: true, grid: { display: false }, ticks: { color: text, maxRotation: 0, autoSkip: true } },
                    y: { stacked: true, beginAtZero: true, grid: { color: grid }, ticks: { color: text, precision: 0 } },
                    y1: { position: 'right', beginAtZero: true, grid: { display: false }, ticks: { color: text } }
                }
            }
        });
    }

    $(function () {
        syncProvider();
        syncCatalog(false);
        chart();
    });
})(jQuery);
