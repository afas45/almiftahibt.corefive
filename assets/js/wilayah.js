/**
 * Cascading dropdown Wilayah Administratif Indonesia (Provinsi -> Kabupaten/Kota -> Kecamatan -> Desa/Kelurahan).
 */
class WilayahSelector {
    constructor(config) {
        this.apiUrl = config.apiUrl;
        this.provEl = document.getElementById(config.provId);
        this.kabEl  = document.getElementById(config.kabId);
        this.kecEl  = document.getElementById(config.kecId);
        this.desaEl = document.getElementById(config.desaId);
        this.provincesLoaded = false;
        this.provincesPromise = null;

        this.bindEvents();
        this.loadProvinces();
    }

    bindEvents() {
        if (this.provEl) {
            this.provEl.addEventListener('change', async () => {
                const provId = this.getSelectedId(this.provEl);
                this.resetSelect(this.kabEl, '-- Pilih Kabupaten/Kota --', !provId);
                this.resetSelect(this.kecEl, '-- Pilih Kecamatan --', true);
                this.resetSelect(this.desaEl, '-- Pilih Desa/Kelurahan --', true);
                if (provId) {
                    await this.loadOptions(this.kabEl, 'regencies', 'province_id', provId, '-- Pilih Kabupaten/Kota --');
                }
            });
        }

        if (this.kabEl) {
            this.kabEl.addEventListener('change', async () => {
                const kabId = this.getSelectedId(this.kabEl);
                this.resetSelect(this.kecEl, '-- Pilih Kecamatan --', !kabId);
                this.resetSelect(this.desaEl, '-- Pilih Desa/Kelurahan --', true);
                if (kabId) {
                    await this.loadOptions(this.kecEl, 'districts', 'regency_id', kabId, '-- Pilih Kecamatan --');
                }
            });
        }

        if (this.kecEl) {
            this.kecEl.addEventListener('change', async () => {
                const kecId = this.getSelectedId(this.kecEl);
                this.resetSelect(this.desaEl, '-- Pilih Desa/Kelurahan --', !kecId);
                if (kecId) {
                    await this.loadOptions(this.desaEl, 'villages', 'district_id', kecId, '-- Pilih Desa/Kelurahan --');
                }
            });
        }
    }

    getSelectedId(selectEl) {
        if (!selectEl || selectEl.selectedIndex < 0) return '';
        const opt = selectEl.options[selectEl.selectedIndex];
        return opt ? (opt.getAttribute('data-id') || '') : '';
    }

    resetSelect(selectEl, placeholder, disabled = true) {
        if (!selectEl) return;
        selectEl.innerHTML = '';
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = placeholder;
        selectEl.appendChild(opt);
        selectEl.disabled = disabled;
    }

    async loadProvinces() {
        if (this.provincesLoaded) return;
        if (!this.provincesPromise) {
            this.provincesPromise = this.loadOptions(this.provEl, 'provinces', null, null, '-- Pilih Provinsi --')
                .then(() => { this.provincesLoaded = true; });
        }
        return this.provincesPromise;
    }

    async loadOptions(selectEl, type, paramName, paramVal, placeholder) {
        if (!selectEl) return;
        this.resetSelect(selectEl, 'Memuat...', true);
        let url = this.apiUrl + '?type=' + encodeURIComponent(type);
        if (paramName && paramVal) {
            url += '&' + encodeURIComponent(paramName) + '=' + encodeURIComponent(paramVal);
        }
        try {
            const res = await fetch(url);
            const data = await res.json();
            this.resetSelect(selectEl, placeholder, false);
            data.forEach(item => {
                const opt = document.createElement('option');
                opt.value = item.name;
                opt.textContent = item.name;
                opt.setAttribute('data-id', item.id);
                selectEl.appendChild(opt);
            });
        } catch (e) {
            this.resetSelect(selectEl, placeholder, false);
        }
    }

    selectByName(selectEl, name) {
        if (!selectEl || !name) return '';
        const target = name.trim().toLowerCase();
        for (let i = 0; i < selectEl.options.length; i++) {
            if (selectEl.options[i].value.trim().toLowerCase() === target) {
                selectEl.selectedIndex = i;
                return selectEl.options[i].getAttribute('data-id') || '';
            }
        }
        // Fallback jika nilai lama tidak cocok persis di daftar
        const opt = document.createElement('option');
        opt.value = name.trim();
        opt.textContent = name.trim();
        opt.selected = true;
        selectEl.appendChild(opt);
        selectEl.disabled = false;
        return '';
    }

    async reset() {
        await this.loadProvinces();
        if (this.provEl) this.provEl.value = '';
        this.resetSelect(this.kabEl, '-- Pilih Kabupaten/Kota --', true);
        this.resetSelect(this.kecEl, '-- Pilih Kecamatan --', true);
        this.resetSelect(this.desaEl, '-- Pilih Desa/Kelurahan --', true);
    }

    async setValues(values) {
        await this.reset();
        const prov = (values.provinsi || '').trim();
        const kab  = (values.kabupaten || '').trim();
        const kec  = (values.kecamatan || '').trim();
        const desa = (values.desa || '').trim();

        if (!prov) {
            if (kab)  this.selectByName(this.kabEl, kab);
            if (kec)  this.selectByName(this.kecEl, kec);
            if (desa) this.selectByName(this.desaEl, desa);
            return;
        }

        const provId = this.selectByName(this.provEl, prov);
        if (provId) {
            await this.loadOptions(this.kabEl, 'regencies', 'province_id', provId, '-- Pilih Kabupaten/Kota --');
        }
        if (!kab) return;

        const kabId = this.selectByName(this.kabEl, kab);
        if (kabId) {
            await this.loadOptions(this.kecEl, 'districts', 'regency_id', kabId, '-- Pilih Kecamatan --');
        }
        if (!kec) return;

        const kecId = this.selectByName(this.kecEl, kec);
        if (kecId) {
            await this.loadOptions(this.desaEl, 'villages', 'district_id', kecId, '-- Pilih Desa/Kelurahan --');
        }
        if (desa) {
            this.selectByName(this.desaEl, desa);
        }
    }
}
