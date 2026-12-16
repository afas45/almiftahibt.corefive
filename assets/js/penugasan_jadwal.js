/**
 * Helper UI untuk Modal Penugasan Juri (Multi-hari Hijriyah + Mode MMU & Mode Juri).
 */
class PenugasanJuriUI {
    constructor(hijriMonths) {
        this.hijriMonths = hijriMonths || [];
    }

    parseHijriDate(str) {
        const res = { day: '', month: '', year: '1448' };
        if (!str) return res;
        const cleaned = str.trim();
        const dayMatch = cleaned.match(/^(\d{1,2})\b/);
        if (dayMatch) res.day = String(parseInt(dayMatch[1], 10));
        const yearMatch = cleaned.match(/(\d{4})\s*H?$/i);
        if (yearMatch) res.year = yearMatch[1];
        for (const m of this.hijriMonths) {
            if (cleaned.toLowerCase().includes(m.toLowerCase())) {
                res.month = m;
                break;
            }
        }
        return res;
    }

    createScheduleRow(container, index, tanggalHijriyah, jamUjian) {
        const parsed = this.parseHijriDate(tanggalHijriyah || '');
        const row = document.createElement('div');
        row.className = 'schedule-row p-3 rounded-xl bg-white border border-gray-200 space-y-2.5';

        let dayOptions = '<option value="">Tgl</option>';
        for (let d = 1; d <= 30; d++) {
            const sel = (String(d) === parsed.day) ? ' selected' : '';
            dayOptions += `<option value="${d}"${sel}>${d}</option>`;
        }

        let monthOptions = '<option value="">-- Bulan Hijriyah --</option>';
        for (const m of this.hijriMonths) {
            const sel = (m === parsed.month) ? ' selected' : '';
            const esc = m.replace(/"/g, '&quot;');
            monthOptions += `<option value="${esc}"${sel}>${m}</option>`;
        }

        const escJam = (jamUjian || '').replace(/"/g, '&quot;');
        const escYear = (parsed.year || '1448').replace(/"/g, '&quot;');

        row.innerHTML = `
            <div class="flex items-center justify-between">
                <span class="schedule-day-label text-xs font-bold text-tosca uppercase tracking-wide">Hari ke-${index + 1}</span>
                <button type="button" class="remove-schedule-btn text-xs text-red-500 hover:text-red-700 font-medium flex items-center gap-1">
                    <i class="ph ph-trash"></i> Hapus Hari
                </button>
            </div>
            <div class="grid grid-cols-12 gap-2">
                <div class="col-span-3">
                    <select name="hijri_day[]" class="w-full px-2 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                        ${dayOptions}
                    </select>
                </div>
                <div class="col-span-6">
                    <select name="hijri_month[]" class="w-full px-2.5 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                        ${monthOptions}
                    </select>
                </div>
                <div class="col-span-3">
                    <input type="text" name="hijri_year[]" value="${escYear}" placeholder="1448" class="w-full px-2 py-2 bg-gray-50 border border-gray-200 rounded-xl text-sm text-center font-semibold focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                </div>
            </div>
            <div>
                <div class="relative">
                    <i class="ph ph-clock absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"></i>
                    <input type="text" name="jam_ujian[]" value="${escJam}" placeholder="Jam (misal: 08:00 - 11:00 WIB)" class="jam-ujian-input w-full pl-9 pr-3 py-1.5 bg-gray-50 border border-gray-200 rounded-xl text-xs focus:ring-2 focus:ring-tosca/40 focus:border-tosca outline-none">
                </div>
                <div class="flex flex-wrap gap-1.5 mt-1.5">
                    ${['07:30 WIB', '08:00 WIB', '08:00 - 11:00 WIB', '13:00 WIB'].map(p =>
                        `<button type="button" class="jam-preset-btn px-2 py-0.5 rounded-md text-[11px] font-medium bg-gray-50 border border-gray-200 text-gray-600 hover:border-tosca hover:text-tosca transition-colors" data-preset="${p}">${p}</button>`
                    ).join('')}
                </div>
            </div>
        `;

        row.querySelector('.remove-schedule-btn').addEventListener('click', () => {
            row.remove();
            this.refreshScheduleLabels(container);
        });

        row.querySelectorAll('.jam-preset-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                row.querySelector('.jam-ujian-input').value = btn.getAttribute('data-preset');
            });
        });

        container.appendChild(row);
        this.refreshScheduleLabels(container);
    }

    refreshScheduleLabels(container) {
        const rows = container.querySelectorAll('.schedule-row');
        rows.forEach((r, idx) => {
            r.querySelector('.schedule-day-label').textContent = 'Hari ke-' + (idx + 1);
            const btn = r.querySelector('.remove-schedule-btn');
            if (btn) {
                btn.style.display = rows.length > 1 ? 'inline-flex' : 'none';
            }
        });
    }

    renderSchedules(containerId, schedules) {
        const container = document.getElementById(containerId);
        if (!container) return;
        container.innerHTML = '';
        if (schedules && schedules.length > 0) {
            schedules.forEach((s, idx) => {
                this.createScheduleRow(container, idx, s.tanggal_hijriyah || '', s.jam_ujian || '');
            });
        } else {
            this.createScheduleRow(container, 0, '', '');
        }
    }

    addScheduleRow(containerId) {
        const container = document.getElementById(containerId);
        if (!container) return;
        const count = container.querySelectorAll('.schedule-row').length;
        // Salin bulan/tahun/jam dari baris terakhir agar input multi-hari makin cepat
        let lastMonth = '', lastYear = '1448', lastJam = '';
        const rows = container.querySelectorAll('.schedule-row');
        if (rows.length > 0) {
            const last = rows[rows.length - 1];
            lastMonth = last.querySelector('select[name="hijri_month[]"]').value || '';
            lastYear  = last.querySelector('input[name="hijri_year[]"]').value || '1448';
            lastJam   = last.querySelector('input[name="jam_ujian[]"]').value || '';
        }
        const prefill = lastMonth ? (lastMonth + ' ' + lastYear) : '';
        this.createScheduleRow(container, count, prefill, lastJam);
    }

    updateMmuQuotaCounter() {
        const checkboxes = Array.from(document.querySelectorAll('.juri-checkbox'));
        const checked = checkboxes.filter(cb => cb.checked).length;
        const kuotaInp = document.getElementById('form-kuota');
        const kuota = kuotaInp ? Math.max(0, parseInt(kuotaInp.value, 10) || 0) : 0;
        const badge = document.getElementById('selected-counter-badge');
        const warnBox = document.getElementById('quota-warning-msg');

        checkboxes.forEach(cb => {
            const label = cb.closest('.juri-item');
            const shouldDisable = !cb.checked && checked >= kuota;
            cb.disabled = shouldDisable;
            if (label) {
                label.classList.toggle('opacity-55', shouldDisable);
                label.classList.toggle('cursor-not-allowed', shouldDisable);
                label.classList.toggle('cursor-pointer', !shouldDisable);
                label.title = shouldDisable ? 'Kuota juri MMU ini sudah penuh' : '';
            }
        });

        if (badge) {
            badge.className = 'inline-flex items-center gap-1.5 px-3 py-2 rounded-xl text-xs font-bold border ';
            if (checked > kuota) {
                badge.className += 'bg-red-50 text-red-600 border-red-200';
                badge.innerHTML = `<i class="ph ph-warning-circle"></i> Melebihi Kuota: ${checked} / ${kuota}`;
            } else if (checked === kuota && kuota > 0) {
                badge.className += 'bg-emerald-50 text-emerald-700 border-emerald-200';
                badge.innerHTML = `<i class="ph ph-check-circle"></i> Penuh: ${checked} / ${kuota}`;
            } else if (kuota === 0) {
                badge.className += 'bg-gray-100 text-gray-500 border-gray-200';
                badge.innerHTML = `<i class="ph ph-users"></i> Kuota 0 (${checked} terpilih)`;
            } else {
                badge.className += 'bg-tosca/10 text-tosca border-tosca/20';
                badge.innerHTML = `<i class="ph ph-users"></i> Terpilih: ${checked} / ${kuota}`;
            }
        }

        if (warnBox) {
            if (checked > kuota) {
                warnBox.textContent = `Jumlah juri terpilih (${checked}) melebihi kuota (${kuota}). Kurangi pilihan juri atau tambah kuota.`;
                warnBox.classList.remove('hidden');
            } else {
                warnBox.classList.add('hidden');
            }
        }
    }

    handleJuriCheckboxChange(cb) {
        const kuotaInp = document.getElementById('form-kuota');
        const kuota = kuotaInp ? Math.max(0, parseInt(kuotaInp.value, 10) || 0) : 0;
        const checked = document.querySelectorAll('.juri-checkbox:checked').length;

        if (cb && cb.checked && checked > kuota) {
            cb.checked = false;
            this.showQuotaAlert(
                'Kuota Juri Penuh',
                kuota === 0
                    ? 'Kuota juri MMU ini masih 0. Tambah jumlah kuota terlebih dahulu sebelum memilih juri.'
                    : `Maksimal ${kuota} juri dapat ditugaskan pada MMU ini sesuai kuota.`
            );
        }
        this.updateMmuQuotaCounter();
    }

    validateMmuFormSubmit(event) {
        const kuotaInp = document.getElementById('form-kuota');
        const kuota = kuotaInp ? Math.max(0, parseInt(kuotaInp.value, 10) || 0) : 0;
        const checked = document.querySelectorAll('.juri-checkbox:checked').length;
        if (checked > kuota) {
            event.preventDefault();
            this.showQuotaAlert(
                'Melebihi Kuota Juri',
                `Jumlah juri yang dipilih (${checked}) melebihi kuota (${kuota}). Silakan kurangi pilihan juri atau naikkan kuota terlebih dahulu.`
            );
            return false;
        }
        return true;
    }

    initJuriMmuCheckboxes(assignedMmuIds) {
        const assignedSet = new Set((assignedMmuIds || []).map(Number));
        document.querySelectorAll('.mmu-checkbox').forEach(cb => {
            const mmuId = Number(cb.getAttribute('data-mmu-id'));
            const totalTerplot = Math.max(0, parseInt(cb.getAttribute('data-terplot'), 10) || 0);
            const wasAssigned = assignedSet.has(mmuId);
            const otherTerplot = wasAssigned ? Math.max(0, totalTerplot - 1) : totalTerplot;
            cb.setAttribute('data-other-terplot', String(otherTerplot));
            cb.checked = wasAssigned;
            this.refreshSingleMmuItem(cb);
        });
        this.updateMmuSelectedCounter();
    }

    refreshSingleMmuItem(cb) {
        const otherTerplot = Math.max(0, parseInt(cb.getAttribute('data-other-terplot'), 10) || 0);
        const kuota = Math.max(0, parseInt(cb.getAttribute('data-kuota'), 10) || 0);
        const currentCount = otherTerplot + (cb.checked ? 1 : 0);
        const isFullLocked = !cb.checked && otherTerplot >= kuota;
        const isOverQuota = cb.checked && currentCount > kuota;

        cb.disabled = isFullLocked;
        const label = cb.closest('.mmu-check-item');
        if (label) {
            label.classList.toggle('opacity-60', isFullLocked);
            label.classList.toggle('bg-gray-100', isFullLocked);
            label.classList.toggle('bg-white', !isFullLocked);
            label.classList.toggle('cursor-not-allowed', isFullLocked);
            label.classList.toggle('cursor-pointer', !isFullLocked);
            label.title = isFullLocked ? 'Kuota juri di MMU ini sudah penuh' : '';

            const badge = label.querySelector('.mmu-quota-badge');
            if (badge) {
                badge.className = 'mmu-quota-badge text-[11px] px-2 py-0.5 rounded-full font-semibold shrink-0 ';
                if (kuota === 0 && !cb.checked) {
                    badge.className += 'bg-gray-100 text-gray-500';
                    badge.textContent = 'Kuota 0';
                } else if (isFullLocked) {
                    badge.className += 'bg-red-50 text-red-600 border border-red-200';
                    badge.textContent = `Penuh (${currentCount} / ${kuota})`;
                } else if (isOverQuota) {
                    badge.className += 'bg-red-50 text-red-600 border border-red-200';
                    badge.textContent = `Melebihi (${currentCount} / ${kuota})`;
                } else if (currentCount >= kuota) {
                    badge.className += 'bg-emerald-50 text-emerald-700 border border-emerald-200';
                    badge.textContent = `Penuh (${currentCount} / ${kuota})`;
                } else {
                    badge.className += 'bg-blue-50 text-blue-700';
                    badge.textContent = `${currentCount} / ${kuota}`;
                }
            }
        }
    }

    handleMmuCheckboxChange(cb) {
        const otherTerplot = Math.max(0, parseInt(cb.getAttribute('data-other-terplot'), 10) || 0);
        const kuota = Math.max(0, parseInt(cb.getAttribute('data-kuota'), 10) || 0);
        if (cb.checked && (otherTerplot + 1 > kuota)) {
            cb.checked = false;
            this.showQuotaAlert(
                'Kuota MMU Penuh',
                kuota === 0
                    ? 'Kuota juri pada MMU ini adalah 0.'
                    : `Kuota juri pada MMU ini sudah penuh (${otherTerplot} / ${kuota}).`
            );
        }
        this.refreshSingleMmuItem(cb);
        this.updateMmuSelectedCounter();
    }

    updateMmuSelectedCounter() {
        const checked = document.querySelectorAll('.mmu-checkbox:checked').length;
        const badge = document.getElementById('mmu-selected-counter');
        if (badge) {
            badge.innerHTML = `<i class="ph ph-buildings"></i> Terpilih: ${checked} MMU`;
        }
    }

    validateJuriMmuFormSubmit(event) {
        const overList = [];
        document.querySelectorAll('.mmu-checkbox:checked').forEach(cb => {
            const otherTerplot = Math.max(0, parseInt(cb.getAttribute('data-other-terplot'), 10) || 0);
            const kuota = Math.max(0, parseInt(cb.getAttribute('data-kuota'), 10) || 0);
            if (otherTerplot + 1 > kuota) {
                const nameEl = cb.closest('.mmu-check-item')?.querySelector('.mmu-check-name');
                overList.push(nameEl ? nameEl.textContent.trim() : 'MMU');
            }
        });
        if (overList.length > 0) {
            event.preventDefault();
            this.showQuotaAlert(
                'Kuota MMU Penuh',
                `MMU berikut sudah mencapai/melebihi kuota juri: ${overList.join(', ')}. Silakan hapus centang atau tambah kuota MMU terkait.`
            );
            return false;
        }
        return true;
    }

    showQuotaAlert(title, text) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'warning', title: title, text: text, confirmButtonColor: '#008C99' });
        } else {
            alert(title + ': ' + text);
        }
    }
}
