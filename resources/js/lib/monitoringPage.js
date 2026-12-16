import { clientToastError, clientToastSuccess } from './clientToast';
import { formatMonitoringLastUpdatedAt } from './formatDate';
import { r } from '@/routes';

export function initMonitoringPage(discoveries) {

    'use strict';
    var card, formEl, form, ipInput, errorEl, tbody, emptyRow, btnSubmit;
    var discoveryRows = Array.isArray(discoveries) ? discoveries : [];
    var passwordByIp = Object.create(null);
    var csrfToken = document.querySelector('meta[name="csrf-token"]');
    var token = csrfToken ? csrfToken.getAttribute('content') : '';
    /** Тире «нет данных» (U+2014), без битой UTF-8 в исходнике */
    var MDASH = '\u2014';
    /** Подпись для пустой колонки «Ошибки» */
    var ERRORS_EMPTY = 'Нет';
    /** Знак предупреждения (U+26A0 + VS16), без битой UTF-8 в исходнике */
    var WARN_ICON_HTML = '<span class="icon-warning" aria-hidden="true">\u26A0\uFE0F</span>';

    function getEl(id) { return document.getElementById(id); }

    function showForm() {
        if (formEl) formEl.style.display = 'block';
        if (errorEl) errorEl.style.display = 'none';
        if (ipInput) ipInput.focus();
    }
    function hideForm() {
        if (formEl) formEl.style.display = 'none';
        if (errorEl) errorEl.style.display = 'none';
    }

    function escapeHtml(s) {
        if (s == null) return '';
        var div = document.createElement('div');
        div.textContent = s;
        return div.innerHTML;
    }

    function isTonerSupported(model) {
        var m = (model || '').toLowerCase();
        return m.indexOf('brother') !== -1 || m.indexOf('xerox') !== -1 || m.indexOf('designjet') !== -1 || m.indexOf('canon') !== -1;
    }

    function getRowPassword(ip) {
        return passwordByIp[ip] || '';
    }

    function setRowPassword(ip, password) {
        if (!ip) return;
        passwordByIp[ip] = String(password || '');
    }

    function toggleRowPassword(tr, btn) {
        if (!tr) return;
        var ip = tr.getAttribute('data-ip') || '';
        var password = getRowPassword(ip);
        var valueEl = tr.querySelector('.monitoring-password-value');
        if (!valueEl || !password) return;
        var opened = tr.getAttribute('data-password-open') === '1';
        if (opened) {
            tr.setAttribute('data-password-open', '0');
            valueEl.textContent = '****';
            if (btn) btn.textContent = 'Показать';
            return;
        }
        tr.setAttribute('data-password-open', '1');
        valueEl.textContent = password;
        if (btn) btn.textContent = 'Скрыть';
    }

    function tonerPercentClass(pct) {
        return pct >= 55 ? 'toner-percent-light' : 'toner-percent-dark';
    }

    function renderTonerLoadingHtml() {
        return (
            '<span class="toner-loading" role="status" aria-live="polite" aria-label="Загрузка">' +
            '<span class="toner-loading-spinner" aria-hidden="true"></span>' +
            '</span>'
        );
    }

    function renderTonerHtml(val) {
        if (val == null || val === '' || val === MDASH) {
            return '<span class="toner-text-only">' + MDASH + '</span>';
        }
        var s = String(val).trim();
        if (/^K:\s*[—\-–]$/i.test(s)) {
            return '<span class="toner-flask-wrap"><span class="toner-flask toner-flask-unknown">' +
                '<span class="toner-fill toner-fill-k" style="height:0"></span>' +
                '<span class="toner-percent toner-percent-dark">н/д</span></span></span>';
        }
        var single = s.match(/^(\d+)\s*%?$/);
        if (single) {
            var pct = Math.min(100, Math.max(0, parseInt(single[1], 10)));
            var pctClass = tonerPercentClass(pct);
            return '<span class="toner-flask-wrap"><span class="toner-flask">' +
                '<span class="toner-fill toner-fill-k" style="height:' + pct + '%"></span>' +
                '<span class="toner-percent ' + pctClass + '">' + pct + '%</span></span></span>';
        }
        var xeroxParts = s.match(/([CMYK]):\s*(\d+)\s*%?/gi);
        if (xeroxParts && xeroxParts.length > 0) {
            var flasks = [];
            var colors = { C: 'c', M: 'm', Y: 'y', K: 'k' };
            for (var i = 0; i < xeroxParts.length; i++) {
                var part = xeroxParts[i].match(/([CMYK]):\s*(\d+)/i);
                if (part) {
                    var letter = part[1].toUpperCase();
                    var pct = Math.min(100, Math.max(0, parseInt(part[2], 10)));
                    var fillClass = 'toner-fill-' + (colors[letter] || 'k');
                    var pctClass = tonerPercentClass(pct);
                    flasks.push('<span class="toner-flask-unit">' +
                        '<span class="toner-flask">' +
                        '<span class="toner-fill ' + fillClass + '" style="height:' + pct + '%"></span>' +
                        '<span class="toner-percent ' + pctClass + '">' + pct + '%</span></span>' +
                        '<span class="toner-flask-label">' + letter + '</span></span>');
                }
            }
            if (flasks.length > 0) {
                return '<span class="toner-flask-wrap toner-flask-multi">' + flasks.join('') + '</span>';
            }
        }
        var singleLabel = s.match(/(?:K|Black|\u0427\u0451\u0440\u043d\u044b\u0439):\s*(\d+)\s*%?/i);
        if (singleLabel) {
            var pct = Math.min(100, Math.max(0, parseInt(singleLabel[1], 10)));
            var pctClass = tonerPercentClass(pct);
            return '<span class="toner-flask-wrap"><span class="toner-flask">' +
                '<span class="toner-fill toner-fill-k" style="height:' + pct + '%"></span>' +
                '<span class="toner-percent ' + pctClass + '">' + pct + '%</span></span></span>';
        }
        return '<span class="toner-text-only">' + escapeHtml(val) + '</span>';
    }

    function addRow(row) {
        if (!tbody) return;
        if (emptyRow) { emptyRow.remove(); emptyRow = null; }
        var tr = document.createElement('tr');
        if (row.id != null && row.id !== '') {
            tr.setAttribute('data-device-id', String(row.id));
        }
        tr.setAttribute('data-ip', row.ip);
        tr.setAttribute('data-model', row.model || '');
        tr.setAttribute('data-username', row.username || '');
        tr.setAttribute('data-password-open', '0');
        setRowPassword(row.ip, row.password || '');
        if (row.monitoring_toner_initial) {
            tr.setAttribute('data-monitoring-initial', JSON.stringify(row.monitoring_toner_initial));
        }
        var tonerBtn = isTonerSupported(row.model) ? ' <button type="button" class="btn btn-secondary btn-toner-refresh" style="margin-left:0.25rem">Обновить</button>' : '';
        var password = String(row.password || '');
        var passwordCellHtml = '<span class="monitoring-password-value">' + (password ? '****' : MDASH) + '</span>';
        if (password) {
            passwordCellHtml += ' <button type="button" class="btn btn-secondary monitoring-password-toggle" style="margin-left:0.25rem">Показать</button>';
        }
        var modelCell = escapeHtml(row.model);
        if (row.id != null && row.id !== '') {
            modelCell = '<a href="' + r.devices.edit(row.id) + '" class="monitoring-model-link">' + escapeHtml(row.model) + '</a>';
        }
        tr.innerHTML = '<td><input type="checkbox" class="monitoring-row-check" autocomplete="off"></td>' +
            '<td>' + escapeHtml(row.ip) + '</td><td>' + modelCell + '</td>' +
            '<td>' + escapeHtml(row.cabinet != null && row.cabinet !== '' ? row.cabinet : MDASH) + '</td>' +
            '<td class="toner-cell"><span class="toner-value">' + renderTonerHtml(MDASH) + '</span>' + tonerBtn + '</td>' +
            '<td class="password-cell">' + passwordCellHtml + '</td>' +
            '<td class="errors-cell"><span class="errors-value errors-value-empty">' + escapeHtml(ERRORS_EMPTY) + '</span></td>' +
            '<td class="last-update-cell"><span class="last-update-value">' + escapeHtml(formatMonitoringLastUpdatedAt(row.monitoring_last_updated_at)) + '</span></td>';
        tbody.appendChild(tr);
        if (row.monitoring_toner_initial) {
            try { applyTonerResultToTr(tr, row.monitoring_toner_initial); } catch (e) {}
        }
    }

    function renderErrorsHtml(deviceErrors) {
        if (!deviceErrors || deviceErrors.length === 0) {
            return '<span class="errors-value errors-value-empty">' + escapeHtml(ERRORS_EMPTY) + '</span>';
        }
        var parts = [];
        for (var i = 0; i < deviceErrors.length; i++) {
            var e = deviceErrors[i];
            var code = e.code != null ? String(e.code).trim() : '';
            var desc = (e.description || '').trim();
            var severity = (e.severity || '').trim();
            var line = '<span class="errors-detail">';
            if (code) line += '<span class="err-code">' + escapeHtml(code) + '</span>';
            if (desc) line += (code ? ': ' : '') + escapeHtml(desc);
            if (severity) line += ' <span class="err-severity">(' + escapeHtml(severity) + ')</span>';
            if (!code && !desc) line += MDASH;
            line += '</span>';
            parts.push((i === 0 ? WARN_ICON_HTML : '') + line);
        }
        return '<span class="errors-value has-alert">' + parts.join('') + '</span>';
    }

    function renderSingleErrorHtml(errorText) {
        var text = (errorText || '').trim();
        if (!text) {
            return '<span class="errors-value errors-value-empty">' + escapeHtml(ERRORS_EMPTY) + '</span>';
        }
        return '<span class="errors-value has-alert">' + WARN_ICON_HTML + '<span class="errors-detail">' + escapeHtml(text) + '</span></span>';
    }

    function applyTonerResultToTr(tr, res) {
        var valueEl = tr.querySelector('.toner-value');
        var errorsCell = tr.querySelector('.errors-cell');
        var lastUpdateEl = tr.querySelector('.last-update-value');
        if (!valueEl) return;
        if (res.toner != null && res.toner !== '') {
            valueEl.innerHTML = renderTonerHtml(res.toner);
        } else {
            valueEl.innerHTML = renderTonerHtml(MDASH);
        }
        if (errorsCell) {
            if (res.device_errors && res.device_errors.length > 0) {
                errorsCell.innerHTML = renderErrorsHtml(res.device_errors);
            } else if (res.error || res.message) {
                errorsCell.innerHTML = renderSingleErrorHtml(res.error || res.message);
            } else {
                errorsCell.innerHTML = renderErrorsHtml([]);
            }
        }
        if (lastUpdateEl) {
            var checkedAt = (res.checked_at || '').toString().trim();
            if (checkedAt) {
                lastUpdateEl.textContent = checkedAt;
            }
        }
        var btn = tr.querySelector('.btn-toner-refresh');
        if (btn) btn.disabled = false;
    }

    function hasSuccessfulTonerPayload(res) {
        if (!res || typeof res !== 'object') return false;
        var toner = res.toner;
        if (toner == null || String(toner).trim() === '') return false;
        if (res.error || res.message) return false;
        return true;
    }

    /** Один POST на /monitoring/toner — общая логика для строки и массового обновления. */
    function fetchTonerForTr(tr) {
        var tonerUrl = card.getAttribute('data-toner-url');
        if (!tonerUrl) {
            return Promise.reject(new Error('no toner url'));
        }
        var fd = new FormData();
        fd.append('_token', token);
        fd.append('ip', tr.getAttribute('data-ip') || '');
        fd.append('model', tr.getAttribute('data-model') || '');
        fd.append('username', tr.getAttribute('data-username') || '');
        fd.append('password', getRowPassword(tr.getAttribute('data-ip') || ''));
        fd.append('community', 'public');
        return fetch(tonerUrl, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
            .then(function(r) {
                return r.json().then(function(j) { return { ok: r.ok, j: j }; });
            })
            .then(function(res) {
                if (!res.ok) {
                    applyTonerResultToTr(tr, {
                        toner: null,
                        error: (res.j && (res.j.error || res.j.message)) ? (res.j.error || res.j.message) : 'Ошибка обновления',
                        device_errors: [],
                    });
                    return { ok: false };
                }
                var payload = res.j || {};
                applyTonerResultToTr(tr, payload);
                return { ok: hasSuccessfulTonerPayload(payload) };
            });
    }

    /**
     * Массовое обновление без очереди и batch-ID: по очереди то же API, что у кнопки «Обновить».
     * Небольшая пауза между устройствами снижает одновременную нагрузку на принтеры и PHP.
     */
    var SEQUENTIAL_GAP_MS = 250;

    function startSequentialRefresh(rowEls, masterBtn) {
        var rows = rowsWithTonerSupport(rowEls);
        if (rows.length === 0) {
            if (masterBtn) masterBtn.disabled = false;
            return;
        }
        var tonerUrl = card.getAttribute('data-toner-url');
        if (!tonerUrl) {
            if (masterBtn) masterBtn.disabled = false;
            return;
        }

        rows.forEach(function(tr) {
            var valueEl = tr.querySelector('.toner-value');
            if (valueEl) valueEl.innerHTML = renderTonerLoadingHtml();
            var btn = tr.querySelector('.btn-toner-refresh');
            if (btn) btn.disabled = true;
        });

        var index = 0;
        var successCount = 0;
        var errorCount = 0;

        function finishAll() {
            if (masterBtn) masterBtn.disabled = false;
            if (rows.length === 0) return;
            if (errorCount === 0) {
                clientToastSuccess('Опрос тонера завершён успешно: ' + successCount + ' из ' + rows.length + '.');
                return;
            }
            if (successCount > 0) {
                clientToastSuccess('Опрос завершён: успешно ' + successCount + ', с ошибкой ' + errorCount + '.');
                return;
            }
            clientToastError('Не удалось получить данные по тонеру для выделенных устройств.');
        }

        function runNext() {
            if (index >= rows.length) {
                finishAll();
                return;
            }
            var tr = rows[index];
            index += 1;
            fetchTonerForTr(tr)
                .catch(function() {
                    applyTonerResultToTr(tr, { toner: null, error: 'Ошибка сети', device_errors: [] });
                    return { ok: false };
                })
                .then(function(result) {
                    if (result && result.ok) successCount += 1;
                    else errorCount += 1;
                })
                .then(function() {
                    var btn = tr.querySelector('.btn-toner-refresh');
                    if (btn) btn.disabled = false;
                    window.setTimeout(runNext, SEQUENTIAL_GAP_MS);
                });
        }

        runNext();
    }

    function fetchToner(ev) {
        var btn = ev.target;
        if (btn.nodeType !== 1) btn = btn.parentElement;
        if (!btn || !btn.closest) return;
        var tr = btn.closest('tr');
        if (!tr) return;
        if (!card.getAttribute('data-toner-url')) return;
        btn.disabled = true;
        var ve = tr.querySelector('.toner-value');
        if (ve) ve.innerHTML = renderTonerLoadingHtml();
        fetchTonerForTr(tr)
            .catch(function() {
                applyTonerResultToTr(tr, { toner: null, error: 'Ошибка сети', device_errors: [] });
                clientToastError('Не удалось получить данные по тонеру.');
                return { ok: false };
            })
            .then(function(result) {
                if (result && result.ok) {
                    var ip = tr.getAttribute('data-ip') || 'устройства';
                    clientToastSuccess('Данные по уровню тонера успешно получены для ' + ip + '.');
                }
            })
            .then(function() {
                btn.disabled = false;
            });
    }

    function getDataRows() {
        if (!tbody) return [];
        return Array.prototype.slice.call(tbody.querySelectorAll('tr[data-ip]'));
    }

    function rowsWithTonerSupport(rows) {
        return rows.filter(function(tr) { return isTonerSupported(tr.getAttribute('data-model') || ''); });
    }

    /** Single POST for N IPs; reads server toner cache first. */
    function runTonerRefreshParallel(rows) {
        var bulkUrl = card.getAttribute('data-toner-cached-bulk-url');
        if (!bulkUrl || !rows || rows.length === 0) {
            return Promise.resolve();
        }
        var fd = new FormData();
        fd.append('_token', token);
        rows.forEach(function(tr) {
            fd.append('ips[]', tr.getAttribute('data-ip'));
        });
        return fetch(bulkUrl, {
            method: 'POST',
            body: fd,
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
        })
        .then(function(r) {
            if (!r.ok) return null;
            return r.json();
        })
        .then(function(data) {
            if (!data || !data.results) return;
            var ipToTr = {};
            rows.forEach(function(tr) {
                ipToTr[tr.getAttribute('data-ip')] = tr;
            });
            Object.keys(data.results).forEach(function(ip) {
                var tr = ipToTr[ip];
                if (tr) applyTonerResultToTr(tr, data.results[ip]);
            });
        });
    }

    function init() {
        card = getEl('monitoring-card');
        if (!card) return;
        formEl = getEl('add-device-form');
        form = getEl('form-discover');
        ipInput = getEl('monitoring-ip');
        errorEl = getEl('discover-error');
        tbody = document.querySelector('#monitoring-table tbody');
        emptyRow = getEl('monitoring-empty-row');
        btnSubmit = getEl('btn-submit-discover');

        window.monitoringShowForm = showForm;
        window.monitoringHideForm = hideForm;
        discoveryRows.forEach(function(row) {
            if (row && row.ip) setRowPassword(row.ip, row.password || '');
        });

        getDataRows().forEach(function(tr) {
            var raw = tr.getAttribute('data-monitoring-initial');
            if (!raw) return;
            try { applyTonerResultToTr(tr, JSON.parse(raw)); } catch (e) {}
        });

        var checkAll = getEl('monitoring-check-all');
        if (checkAll) {
            checkAll.addEventListener('change', function() {
                var on = checkAll.checked;
                getDataRows().forEach(function(tr) {
                    var cb = tr.querySelector('.monitoring-row-check');
                    if (cb) cb.checked = on;
                });
            });
        }

        var btnSel = getEl('btn-toner-refresh-selected');
        if (btnSel) {
            btnSel.addEventListener('click', function() {
                var picked = getDataRows().filter(function(tr) {
                    var cb = tr.querySelector('.monitoring-row-check');
                    return cb && cb.checked;
                });
                if (picked.length === 0) {
                    clientToastError('Отметьте хотя бы одну строку.');
                    return;
                }
                var rows = rowsWithTonerSupport(picked);
                if (rows.length === 0) {
                    clientToastError('Среди выделенных нет устройств Brother, Xerox, Canon или HP DesignJet для опроса.');
                    return;
                }
                btnSel.disabled = true;
                startSequentialRefresh(rows, btnSel);
            });
        }

        card.addEventListener('click', function(e) {
            var t = e.target;
            if (t.nodeType !== 1) t = t.parentElement;
            if (!t || !t.closest) return;
            if (t.classList && t.classList.contains('btn-toner-refresh')) { e.preventDefault(); fetchToner(e); return; }
            if (t.classList && t.classList.contains('monitoring-password-toggle')) {
                e.preventDefault();
                toggleRowPassword(t.closest('tr'), t);
                return;
            }
        });

        if (form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                if (errorEl) errorEl.style.display = 'none';
                if (btnSubmit) btnSubmit.disabled = true;
                var fd = new FormData(form);
                fd.append('_token', token);
                fetch(card.getAttribute('data-discover-url'), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                    .then(function(r) {
                        var ok = r.ok;
                        return r.json().then(function(j) { return { ok: ok, json: j }; });
                    })
                    .then(function(res) {
                        if (res.ok && res.json.success) {
                            var nip = res.json.row.ip;
                            if (nip && tbody) {
                                tbody.querySelectorAll('tr[data-ip]').forEach(function (tr) {
                                    if (tr.getAttribute('data-ip') === nip) tr.remove();
                                });
                            }
                            addRow(res.json.row);
                            form.reset();
                            var comm = getEl('monitoring-community'); if (comm) comm.value = 'public';
                            hideForm();
                            clientToastSuccess('Данные по SNMP получены, строка в таблице обновлена.');
                        } else {
                            if (errorEl) { errorEl.textContent = res.json.message || 'Ошибка при опросе устройства.'; errorEl.style.display = 'block'; }
                        }
                    })
                    .catch(function() { if (errorEl) { errorEl.textContent = 'Ошибка сети или сервера.'; errorEl.style.display = 'block'; } })
                    .then(function() { if (btnSubmit) btnSubmit.disabled = false; });
            });
        }
    }

    init();
}
