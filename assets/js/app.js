(() => {
    'use strict';

    const API = 'api/index.php';
    const PANGKALPINANG = [-2.1291, 106.1097];
    const map = L.map('map', { scrollWheelZoom: false }).setView(PANGKALPINANG, 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> kontributor'
    }).addTo(map);

    const markerLayer = L.layerGroup().addTo(map);
    const state = { csrf: '', user: null, reportMode: false, pickedPoint: null, pickerMarker: null, types: [], adminData: null };
    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
    const statusLabels = {
        belum_ditangani: 'Belum Ditangani',
        proses: 'Sedang Ditangani',
        selesai: 'Selesai',
        menunggu: 'Menunggu Verifikasi',
        diverifikasi: 'Terverifikasi',
        ditolak: 'Ditolak'
    };
    const roleLabels = {
        masyarakat: 'Warga',
        petugas: 'Petugas Lapangan',
        admin: 'Admin'
    };
    const wasteTypeLabels = {
        Organic: 'Organik',
        Inorganic: 'Anorganik',
        Mixed: 'Campuran',
        'Hazardous (B3)': 'Berbahaya (B3)'
    };
    const wasteTypeDescriptions = {
        'Food scraps, leaves, and other biodegradable waste.': 'Sisa makanan, dedaunan, dan sampah lain yang mudah terurai.',
        'Plastic, glass, metal, and other non-biodegradable waste.': 'Plastik, kaca, logam, dan sampah lain yang sulit terurai.',
        'Household or commercial hazardous materials requiring special handling.': 'Bahan berbahaya dari rumah tangga atau usaha yang memerlukan penanganan khusus.',
        'Mixed waste that has not been separated by material.': 'Sampah campuran yang belum dipilah berdasarkan jenisnya.'
    };
    const sampleContentLabels = {
        'Gabek Community Point': 'Titik Komunitas Gabek',
        'Bukit Intan Collection Point': 'Titik Penjemputan Bukit Intan',
        'Pangkalbalam Harbor Road': 'Jalan Pelabuhan Pangkalbalam',
        'Kampung Bintang Greenway': 'Jalur Hijau Kampung Bintang',
        'Around Taman Merdeka, Batin Tikal, Taman Sari': 'Sekitar Taman Merdeka, Batin Tikal, Taman Sari',
        'Pasar Pagi area, Pasir Putih, Taman Sari': 'Area Pasar Pagi, Pasir Putih, Taman Sari',
        'Gabek I neighborhood, Gabek': 'Lingkungan Gabek I, Gabek',
        'Bukit Intan district, Bukit Intan': 'Kecamatan Bukit Intan, Bukit Intan',
        'Pangkalbalam area, Pangkalbalam': 'Kawasan Pangkalbalam',
        'Several bags of mixed waste have accumulated beside the public garden entrance.': 'Beberapa karung sampah campuran menumpuk di dekat pintu masuk taman kota.',
        'Plastic packaging and food waste are building up near the market loading area.': 'Kemasan plastik dan sisa makanan menumpuk di dekat area bongkar muat pasar.',
        'A pile of household waste has been left beside the roadside for several days.': 'Tumpukan sampah rumah tangga sudah beberapa hari dibiarkan di tepi jalan.'
    };

    function wasteTypeLabel(typeName) {
        return wasteTypeLabels[typeName] || typeName;
    }

    function wasteTypeDescription(description) {
        return wasteTypeDescriptions[description] || description;
    }

    function localizedContent(value) {
        return sampleContentLabels[value] || value;
    }

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, character => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
        })[character]);
    }

    function toast(message, error = false) {
        const node = document.createElement('div');
        node.className = `toast${error ? ' toast-error' : ''}`;
        node.textContent = message;
        $('#toast-region').append(node);
        window.setTimeout(() => node.remove(), 4200);
    }

    async function request(action, { method = 'GET', data = null, params = {} } = {}) {
        const url = new URL(API, window.location.href);
        url.searchParams.set('action', action);
        Object.entries(params).forEach(([key, value]) => {
            if (value !== '' && value !== null && value !== undefined) url.searchParams.set(key, value);
        });
        const options = { method, headers: { Accept: 'application/json' } };
        if (method !== 'GET') {
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = state.csrf;
            options.body = JSON.stringify(data ?? {});
        }
        const response = await fetch(url, options);
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Permintaan tidak dapat diproses.');
        return result;
    }

    function setUser(user) {
        state.user = user;
        const signIn = $('#login-open');
        const signOut = $('#logout-button');
        const userLabel = $('#nav-user');
        signIn.classList.toggle('hidden', Boolean(user));
        signOut.classList.toggle('hidden', !user);
        userLabel.classList.toggle('hidden', !user);
        userLabel.textContent = user ? `${user.full_name} · ${roleLabels[user.role] || user.role}` : '';
        $('#mobile-login').classList.toggle('hidden', Boolean(user));
        $('#mobile-logout').classList.toggle('hidden', !user);
        $('#mobile-nav').classList.add('hidden');
        const navLabel = user?.role === 'masyarakat' ? 'Laporkan Titik Sampah' : user ? 'Ruang kerja saya' : 'Ikut Berperan';
        $('#report-nav').textContent = navLabel;
        $('#mobile-report-nav').textContent = navLabel;
        renderWorkspace();
    }

    function popupContent(point) {
        const status = point.status;
        const googleUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${point.latitude},${point.longitude}`)}`;
        return `<div class="map-popup">
            <div class="popup-type">${escapeHtml(wasteTypeLabel(point.type_name))} · ${escapeHtml(statusLabels[status] || status)}</div>
            <strong>${escapeHtml(localizedContent(point.location_name))}</strong>
            <p>${escapeHtml(localizedContent(point.address))}</p>
            <div class="popup-volume">Perkiraan volume: ${escapeHtml(point.waste_volume)} m³ / kg</div>
            <a href="${googleUrl}" target="_blank" rel="noopener noreferrer">Buka di Google Maps ↗</a>
        </div>`;
    }

    function statusClass(status) {
        return status === 'belum_ditangani' ? 'red' : status === 'proses' ? 'amber' : 'green';
    }

    function renderMarkers(points) {
        markerLayer.clearLayers();
        points.forEach(point => {
            const marker = L.circleMarker([Number(point.latitude), Number(point.longitude)], {
                radius: 9, color: '#fff', weight: 3,
                fillColor: statusClass(point.status) === 'red' ? '#ef4444'
                    : statusClass(point.status) === 'amber' ? '#f59e0b' : '#10b981',
                fillOpacity: 1
            }).bindPopup(popupContent(point));
            marker.addTo(markerLayer);
        });
    }

    function renderStats(stats) {
        $('#stat-total').textContent = stats.total ?? 0;
        $('#stat-unhandled').textContent = stats.belum_ditangani ?? 0;
        $('#stat-progress').textContent = stats.proses ?? 0;
        $('#stat-completed').textContent = stats.selesai ?? 0;
    }

    function renderTypeOptions(types) {
        state.types = types;
        const filter = $('#filter-type');
        const form = $('#report-type');
        filter.innerHTML = '<option value="">Semua jenis sampah</option>';
        form.innerHTML = '<option value="">Pilih jenis sampah</option>';
        types.forEach(type => {
            filter.insertAdjacentHTML('beforeend', `<option value="${Number(type.type_id)}">${escapeHtml(wasteTypeLabel(type.type_name))}</option>`);
            form.insertAdjacentHTML('beforeend', `<option value="${Number(type.type_id)}">${escapeHtml(wasteTypeLabel(type.type_name))}</option>`);
        });
    }

    async function loadMap() {
        try {
            const result = await request('map', {
                params: { status: $('#filter-status').value, type_id: $('#filter-type').value }
            });
            renderMarkers(result.points);
            renderStats(result.stats);
            if (JSON.stringify(result.types) !== JSON.stringify(state.types)) {
                const selectedType = $('#filter-type').value;
                renderTypeOptions(result.types);
                if (result.types.some(type => String(type.type_id) === selectedType)) {
                    $('#filter-type').value = selectedType;
                }
            }
        } catch (error) {
            toast(error.message, true);
        }
    }

    function openLogin() {
        $('#login-modal').classList.remove('hidden');
        $('#login-error').textContent = '';
        window.setTimeout(() => $('input[name="phone_number"]', $('#login-form')).focus(), 30);
    }

    function closeLogin() {
        $('#login-modal').classList.add('hidden');
    }

    function openReport() {
        if (!state.user || state.user.role !== 'masyarakat') {
            toast(state.user ? 'Laporan hanya dapat dikirim melalui akun warga.' : 'Masuk menggunakan akun warga untuk mengirim laporan.', true);
            if (!state.user) openLogin();
            return;
        }
        $('#report-section').classList.remove('hidden');
        state.reportMode = true;
        $('#picker-hint').classList.add('picker-active');
        $('#picker-hint').textContent = 'Klik peta untuk memilih lokasi laporan';
        map.invalidateSize();
        $('#map-section').scrollIntoView({ behavior: 'smooth', block: 'start' });
        toast('Klik peta untuk menandai lokasi laporan.');
    }

    function setCoordinates(lat, lng) {
        state.pickedPoint = [lat, lng];
        $('input[name="latitude"]').value = lat.toFixed(6);
        $('input[name="longitude"]').value = lng.toFixed(6);
        $('#coordinate-readout').textContent = `${lat.toFixed(5)}, ${lng.toFixed(5)} · Pangkalpinang`;
        if (state.pickerMarker) map.removeLayer(state.pickerMarker);
        state.pickerMarker = L.marker([lat, lng]).addTo(map).bindPopup('Lokasi laporan terpilih');
        state.reportMode = false;
        $('#picker-hint').classList.remove('picker-active');
        $('#picker-hint').textContent = 'Lokasi ditandai · klik peta untuk mengubah';
    }

    function statusPill(status) {
        const cls = ['belum_ditangani', 'menunggu', 'ditolak'].includes(status)
            ? 'pill-red' : status === 'proses' ? 'pill-amber'
                : status === 'diverifikasi' ? 'pill-blue' : 'pill-green';
        return `<span class="status-pill ${cls}">${escapeHtml(statusLabels[status] || status)}</span>`;
    }

    function workspaceShell(title, subtitle, role) {
        $('#workspace').classList.remove('hidden');
        $('#workspace-title').textContent = title;
        $('#workspace-subtitle').textContent = subtitle;
        $('#workspace-role').textContent = role;
        $('#workspace-content').innerHTML = '<div class="loading-card">Memuat ruang kerja Anda…</div>';
    }

    function renderWorkspace() {
        const section = $('#workspace');
        if (!state.user) {
            section.classList.add('hidden');
            return;
        }
        if (state.user.role === 'masyarakat') {
            loadCitizenWorkspace();
        } else if (state.user.role === 'petugas') {
            loadOfficerWorkspace();
        } else {
            loadAdminWorkspace();
        }
    }

    async function loadCitizenWorkspace() {
        workspaceShell('Laporan Saya', 'Pantau verifikasi dan penanganan titik sampah yang Anda laporkan.', 'Warga');
        try {
            const { reports } = await request('history');
            const content = $('#workspace-content');
            if (!reports.length) {
                content.innerHTML = '<div class="empty-card"><span>✳</span><strong>Belum ada laporan</strong><p>Laporan titik sampah Anda akan tampil di sini.</p><button class="button button-primary" id="empty-report">＋ Laporkan Titik Sampah</button></div>';
                $('#empty-report').addEventListener('click', openReport);
                return;
            }
            content.innerHTML = `<div class="table-wrap"><table class="data-table"><thead><tr><th>Titik Sampah</th><th>Jenis Sampah</th><th>Tanggal Lapor</th><th>Status Verifikasi</th><th>Status Penanganan</th></tr></thead><tbody>${reports.map(report => `<tr><td><strong>${escapeHtml(localizedContent(report.location_name))}</strong><small>${escapeHtml(localizedContent(report.address))}</small></td><td>${escapeHtml(wasteTypeLabel(report.type_name))}</td><td>${new Date(report.report_date).toLocaleDateString('id-ID')}</td><td>${statusPill(report.report_status)}</td><td>${statusPill(report.status)}</td></tr>`).join('')}</tbody></table></div>`;
        } catch (error) {
            $('#workspace-content').innerHTML = `<div class="error-card">${escapeHtml(error.message)}</div>`;
        }
    }

    async function loadOfficerWorkspace() {
        workspaceShell('Tugas Lapangan', 'Catat perkembangan penanganan untuk setiap titik sampah.', 'Petugas Lapangan');
        try {
            const { tasks } = await request('officer_tasks');
            const content = $('#workspace-content');
            if (!tasks.length) {
                content.innerHTML = '<div class="empty-card"><span>✓</span><strong>Semua tugas sudah ditangani</strong><p>Saat ini tidak ada titik sampah yang perlu ditangani.</p></div>';
                return;
            }
            content.innerHTML = `<div class="task-grid">${tasks.map(task => `<article class="task-card" data-task="${Number(task.location_id)}">
                <div class="task-top"><span class="task-type">${escapeHtml(wasteTypeLabel(task.type_name))}</span>${statusPill(task.status)}</div>
                <h3>${escapeHtml(localizedContent(task.location_name))}</h3><p>${escapeHtml(localizedContent(task.address))}</p>
                <div class="task-meta"><span>Perkiraan volume ${escapeHtml(task.waste_volume)} m³ / kg</span><a href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${task.latitude},${task.longitude}`)}" target="_blank" rel="noopener noreferrer">Petunjuk arah ↗</a></div>
                <form class="collection-form">
                    <label class="field"><span>Perbarui status</span><select name="status"><option value="proses" ${task.status === 'proses' ? 'selected' : ''}>Sedang Ditangani</option><option value="selesai">Selesai</option></select></label>
                    <label class="field"><span>Tanggal penanganan</span><input name="collection_date" type="datetime-local" value="${new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16)}" required></label>
                    <label class="field field-wide"><span>Catatan petugas</span><input name="description" maxlength="5000" placeholder="Tambahkan catatan singkat penanganan"></label>
                    <button class="button button-primary button-small" type="submit">Simpan pembaruan →</button>
                </form></article>`).join('')}</div>`;
            $$('.collection-form', content).forEach(form => form.addEventListener('submit', submitCollection));
        } catch (error) {
            $('#workspace-content').innerHTML = `<div class="error-card">${escapeHtml(error.message)}</div>`;
        }
    }

    function adminTabs() {
        return `<div class="admin-tabs" role="tablist">
            <button type="button" class="admin-tab active" data-tab="reports">Verifikasi Laporan</button>
            <button type="button" class="admin-tab" data-tab="types">Jenis Sampah</button>
            <button type="button" class="admin-tab" data-tab="locations">Titik Sampah</button>
            <button type="button" class="admin-tab" data-tab="users">Pengguna</button>
        </div><div id="admin-tab-content"></div>`;
    }

    async function loadAdminWorkspace() {
        workspaceShell('Dasbor Kota', 'Tinjau laporan warga, kelola data, dan pantau aktivitas petugas.', 'Admin');
        try {
            const [overview, data] = await Promise.all([request('admin_overview'), request('admin_data')]);
            state.adminData = data;
            const content = $('#workspace-content');
            content.innerHTML = `<div class="admin-stats">
                <div><span>Total laporan</span><strong>${Number(overview.stats.reports)}</strong></div>
                <div><span>Belum ditangani</span><strong>${Number(overview.stats.unhandled)}</strong></div>
                <div><span>Sedang ditangani</span><strong>${Number(overview.stats.in_progress)}</strong></div>
                <div><span>Selesai</span><strong>${Number(overview.stats.completed)}</strong></div>
                <div><span>Pembaruan penanganan</span><strong>${Number(overview.stats.collections)}</strong></div>
            </div>${adminTabs()}`;
            $$('.admin-tab', content).forEach(tab => tab.addEventListener('click', () => {
                $$('.admin-tab', content).forEach(item => item.classList.toggle('active', item === tab));
                renderAdminTab(tab.dataset.tab, overview, data);
            }));
            renderAdminTab('reports', overview, data);
        } catch (error) {
            $('#workspace-content').innerHTML = `<div class="error-card">${escapeHtml(error.message)}</div>`;
        }
    }

    function renderAdminTab(tab, overview, data) {
        const target = $('#admin-tab-content');
        if (tab === 'reports') {
            if (!overview.reports.length) {
                target.innerHTML = '<div class="empty-card compact-empty"><strong>Belum ada laporan warga</strong><p>Laporan baru akan muncul di sini untuk diverifikasi.</p></div>';
                return;
            }
            target.innerHTML = `<div class="table-wrap"><table class="data-table"><thead><tr><th>Lokasi & Pelapor</th><th>Keterangan</th><th>Tanggal Lapor</th><th>Status</th><th>Tindakan</th></tr></thead><tbody>${overview.reports.map(report => `<tr>
                <td><strong>${escapeHtml(localizedContent(report.location_name))}</strong><small>${escapeHtml(report.full_name)} · ${escapeHtml(report.phone_number)}</small></td>
                <td><span>${escapeHtml(wasteTypeLabel(report.type_name))} — ${escapeHtml(localizedContent(report.address))}</span><small>${escapeHtml(localizedContent(report.report_description))}</small></td>
                <td>${new Date(report.report_date).toLocaleDateString('id-ID')}</td><td>${statusPill(report.report_status)}</td>
                <td>${report.report_status === 'menunggu' ? `<div class="review-actions"><button class="review-approve" data-report="${Number(report.report_id)}" data-status="diverifikasi">Verifikasi</button><button class="review-reject" data-report="${Number(report.report_id)}" data-status="ditolak">Tolak</button></div>` : '—'}</td>
            </tr>`).join('')}</tbody></table></div>`;
            $$('[data-report]', target).forEach(button => button.addEventListener('click', verifyReport));
            return;
        }
        if (tab === 'types') {
            target.innerHTML = `<div class="admin-content-grid"><form class="admin-form" id="type-form"><h3>Tambah jenis sampah</h3><input type="hidden" name="id"><label class="field"><span>Nama jenis</span><input name="type_name" maxlength="100" required></label><label class="field"><span>Deskripsi</span><textarea name="description" rows="3"></textarea></label><button class="button button-primary button-small">Simpan jenis sampah</button></form>
            <div class="admin-records">${data.types.map(type => `<div class="admin-record"><div><strong>${escapeHtml(wasteTypeLabel(type.type_name))}</strong><small>${escapeHtml(wasteTypeDescription(type.description || ''))}</small></div><div class="admin-record-actions"><button class="edit-record" data-edit-entity="type" data-id="${Number(type.type_id)}" aria-label="Ubah ${escapeHtml(wasteTypeLabel(type.type_name))}">Ubah</button><button class="delete-record" data-entity="type" data-id="${Number(type.type_id)}" aria-label="Hapus ${escapeHtml(wasteTypeLabel(type.type_name))}">×</button></div></div>`).join('') || '<p class="muted-copy">Belum ada jenis sampah.</p>'}</div></div>`;
            $('#type-form').addEventListener('submit', event => saveAdminForm(event, 'type'));
            bindDeletes(target);
            bindEdits(target, 'type');
            return;
        }
        if (tab === 'locations') {
            target.innerHTML = `<div class="admin-content-grid"><form class="admin-form" id="location-form"><h3>Tambah titik sampah</h3><input type="hidden" name="id"><label class="field"><span>Nama lokasi</span><input name="location_name" maxlength="100" required></label><label class="field"><span>Alamat</span><input name="address" maxlength="2000" required></label><div class="admin-form-row"><label class="field"><span>Jenis sampah</span><select name="type_id" required>${data.types.map(type => `<option value="${Number(type.type_id)}">${escapeHtml(wasteTypeLabel(type.type_name))}</option>`).join('')}</select></label><label class="field"><span>Volume (m³ / kg)</span><input name="waste_volume" type="number" min="0.01" step="0.01" required></label></div><div class="admin-form-row"><label class="field"><span>Lintang</span><input name="latitude" type="number" step="any" value="-2.1291" required></label><label class="field"><span>Bujur</span><input name="longitude" type="number" step="any" value="106.1097" required></label></div><label class="field"><span>Status</span><select name="status"><option value="belum_ditangani">Belum Ditangani</option><option value="proses">Sedang Ditangani</option><option value="selesai">Selesai</option></select></label><button class="button button-primary button-small">Tambah titik sampah</button></form>
                <div class="admin-records">${data.locations.map(location => `<div class="admin-record"><div><strong>${escapeHtml(localizedContent(location.location_name))}</strong><small>${escapeHtml(localizedContent(location.address))} · ${escapeHtml(statusLabels[location.status])}</small></div><div class="admin-record-actions"><button class="edit-record" data-edit-entity="location" data-id="${Number(location.location_id)}" aria-label="Ubah ${escapeHtml(localizedContent(location.location_name))}">Ubah</button><button class="delete-record" data-entity="location" data-id="${Number(location.location_id)}" aria-label="Hapus ${escapeHtml(localizedContent(location.location_name))}">×</button></div></div>`).join('') || '<p class="muted-copy">Belum ada titik sampah.</p>'}</div></div>`;
            $('#location-form').addEventListener('submit', event => saveAdminForm(event, 'location'));
            bindDeletes(target);
            bindEdits(target, 'location');
            return;
        }
        target.innerHTML = `<div class="admin-content-grid"><form class="admin-form" id="user-form"><h3>Buat akun pengguna</h3><input type="hidden" name="id"><label class="field"><span>Nama lengkap</span><input name="full_name" maxlength="100" required></label><label class="field"><span>Nomor telepon</span><input name="phone_number" maxlength="20" required></label><label class="field"><span>Peran</span><select name="role"><option value="masyarakat">Warga</option><option value="petugas">Petugas Lapangan</option><option value="admin">Admin</option></select></label><label class="field"><span>Kata sandi sementara</span><input name="password" type="password" minlength="8" required></label><button class="button button-primary button-small">Buat akun</button></form>
            <div class="admin-records">${data.users.map(user => `<div class="admin-record"><div><strong>${escapeHtml(user.full_name)}</strong><small>${escapeHtml(user.phone_number)} · ${escapeHtml(roleLabels[user.role] || user.role)}</small></div><div class="admin-record-actions">${Number(user.user_id) === Number(state.user.user_id) ? '<span class="self-label">Anda</span>' : `<button class="edit-record" data-edit-entity="user" data-id="${Number(user.user_id)}" aria-label="Ubah ${escapeHtml(user.full_name)}">Ubah</button><button class="delete-record" data-entity="user" data-id="${Number(user.user_id)}" aria-label="Hapus ${escapeHtml(user.full_name)}">×</button>`}</div></div>`).join('')}</div></div>`;
        $('#user-form').addEventListener('submit', event => saveAdminForm(event, 'user'));
        bindDeletes(target);
        bindEdits(target, 'user');
    }

    function bindEdits(root, entity) {
        $$('[data-edit-entity]', root).forEach(button => button.addEventListener('click', () => {
            const id = Number(button.dataset.id);
            const record = entity === 'type'
                ? state.adminData.types.find(item => Number(item.type_id) === id)
                : entity === 'location'
                    ? state.adminData.locations.find(item => Number(item.location_id) === id)
                    : state.adminData.users.find(item => Number(item.user_id) === id);
            if (!record) return;
            const form = $(`#${entity}-form`);
            form.elements.id.value = id;
            if (entity === 'type') {
                form.elements.type_name.value = wasteTypeLabel(record.type_name);
                form.elements.description.value = wasteTypeDescription(record.description || '');
            } else if (entity === 'location') {
                ['location_name', 'address', 'waste_volume', 'status', 'latitude', 'longitude', 'type_id'].forEach(key => {
                    if (form.elements[key]) form.elements[key].value = record[key];
                });
            } else {
                form.elements.full_name.value = record.full_name;
                form.elements.phone_number.value = record.phone_number;
                form.elements.role.value = record.role;
                form.elements.password.value = '';
                form.elements.password.required = false;
                form.elements.password.placeholder = 'Kosongkan jika tidak ingin mengganti kata sandi';
            }
            $('h3', form).textContent = `Ubah ${entity === 'type' ? 'jenis sampah' : entity === 'location' ? 'titik sampah' : 'pengguna'}`;
            $('button', form).textContent = 'Simpan perubahan';
            form.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }));
    }

    async function verifyReport(event) {
        const button = event.currentTarget;
        try {
            await request('verify_report', {
                method: 'POST',
                data: { report_id: Number(button.dataset.report), report_status: button.dataset.status }
            });
            toast('Status laporan berhasil diperbarui.');
            await loadAdminWorkspace();
        } catch (error) {
            toast(error.message, true);
        }
    }

    async function saveAdminForm(event, entity) {
        event.preventDefault();
        const form = event.currentTarget;
        const data = Object.fromEntries(new FormData(form).entries());
        data.entity = entity;
        if (data.type_id) data.type_id = Number(data.type_id);
        if (entity === 'type' && data.id) {
            const original = state.adminData.types.find(item => Number(item.type_id) === Number(data.id));
            if (original) {
                if (data.type_name === wasteTypeLabel(original.type_name)) data.type_name = original.type_name;
                if (data.description === wasteTypeDescription(original.description || '')) data.description = original.description;
            }
        }
        try {
            await request('admin_save', { method: 'POST', data });
            toast('Data berhasil disimpan.');
            await loadAdminWorkspace();
            if (entity === 'type' || entity === 'location') await loadMap();
        } catch (error) {
            toast(error.message, true);
        }
    }

    function bindDeletes(root) {
        $$('[data-entity][data-id]', root).forEach(button => button.addEventListener('click', async () => {
            if (!window.confirm('Hapus data ini? Data yang terhubung dengan laporan atau riwayat penanganan tidak dapat dihapus.')) return;
            try {
                await request('admin_delete', {
                    method: 'POST',
                    data: { entity: button.dataset.entity, id: Number(button.dataset.id) }
                });
                toast('Data berhasil dihapus.');
                await loadAdminWorkspace();
                await loadMap();
            } catch (error) {
                toast(error.message, true);
            }
        }));
    }

    async function submitCollection(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const data = Object.fromEntries(new FormData(form).entries());
        data.location_id = Number(form.closest('[data-task]').dataset.task);
        try {
            await request('collection_update', { method: 'POST', data });
            toast('Pembaruan penanganan berhasil disimpan.');
            await Promise.all([loadOfficerWorkspace(), loadMap()]);
        } catch (error) {
            toast(error.message, true);
        }
    }

    $('#filter-status').addEventListener('change', loadMap);
    $('#filter-type').addEventListener('change', loadMap);
    map.on('click', event => {
        if (!state.reportMode) return;
        setCoordinates(event.latlng.lat, event.latlng.lng);
    });

    $('#login-open').addEventListener('click', openLogin);
    $('#aside-login').addEventListener('click', openLogin);
    $('#mobile-login').addEventListener('click', openLogin);
    $('#login-close').addEventListener('click', closeLogin);
    $('#login-modal').addEventListener('click', event => {
        if (event.target === $('#login-modal')) closeLogin();
    });
    $('#login-form').addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget;
        const data = Object.fromEntries(new FormData(form).entries());
        $('#login-error').textContent = '';
        try {
            const result = await request('login', { method: 'POST', data });
            setUser(result.user);
            closeLogin();
            form.reset();
            toast(`Selamat datang, ${result.user.full_name}.`);
        } catch (error) {
            $('#login-error').textContent = error.message;
        }
    });
    async function signOut() {
        try {
            const result = await request('logout', { method: 'POST' });
            state.csrf = result.csrf_token;
            state.user = null;
            setUser(null);
            $('#report-section').classList.add('hidden');
            toast('Anda telah keluar.');
        } catch (error) {
            toast(error.message, true);
        }
    }
    $('#logout-button').addEventListener('click', signOut);
    $('#mobile-logout').addEventListener('click', signOut);
    $('#hero-report').addEventListener('click', openReport);
    $('#aside-report').addEventListener('click', openReport);
    function handleWorkspaceNavigation(event) {
        event.preventDefault();
        if (state.user && state.user.role !== 'masyarakat') {
            $('#workspace').scrollIntoView({ behavior: 'smooth', block: 'start' });
        } else {
            openReport();
        }
    }
    $('#report-nav').addEventListener('click', handleWorkspaceNavigation);
    $('#mobile-report-nav').addEventListener('click', handleWorkspaceNavigation);
    $('#report-close').addEventListener('click', () => {
        $('#report-section').classList.add('hidden');
        state.reportMode = false;
        $('#picker-hint').classList.remove('picker-active');
        map.invalidateSize();
    });
    $('#gps-button').addEventListener('click', () => {
        if (!navigator.geolocation) {
            toast('Fitur lokasi tidak didukung oleh peramban ini.', true);
            return;
        }
        $('#gps-button').disabled = true;
        navigator.geolocation.getCurrentPosition(position => {
            const { latitude, longitude } = position.coords;
            try {
                setCoordinates(latitude, longitude);
                map.setView([latitude, longitude], 16);
                state.pickerMarker.openPopup();
            } catch (error) {
                toast(error.message, true);
            } finally {
                $('#gps-button').disabled = false;
            }
        }, () => {
            toast('Lokasi tidak dapat diakses. Periksa izin peramban lalu coba lagi.', true);
            $('#gps-button').disabled = false;
        }, { enableHighAccuracy: true, timeout: 10000 });
    });
    $('#report-form').addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget;
        if (!state.pickedPoint) {
            toast('Tandai lokasi laporan di peta atau gunakan GPS terlebih dahulu.', true);
            return;
        }
        const data = Object.fromEntries(new FormData(form).entries());
        data.type_id = Number(data.type_id);
        data.waste_volume = Number(data.waste_volume);
        data.latitude = Number(data.latitude);
        data.longitude = Number(data.longitude);
        const submit = $('button[type="submit"]', event.currentTarget);
        submit.disabled = true;
        try {
            await request('submit_report', { method: 'POST', data });
            toast('Terima kasih, laporan Anda berhasil dikirim.');
            form.reset();
            state.pickedPoint = null;
            $('#coordinate-readout').textContent = 'Klik peta atau gunakan GPS untuk memilih lokasi';
            $('#report-section').classList.add('hidden');
            await Promise.all([loadMap(), loadCitizenWorkspace()]);
        } catch (error) {
            toast(error.message, true);
        } finally {
            submit.disabled = false;
        }
    });
    $('#mobile-menu').addEventListener('click', () => $('#mobile-nav').classList.toggle('hidden'));
    $$('.mobile-nav a').forEach(link => link.addEventListener('click', () => $('#mobile-nav').classList.add('hidden')));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeLogin();
    });

    async function init() {
        try {
            const session = await request('session');
            state.csrf = session.csrf_token;
            setUser(session.user);
            await loadMap();
        } catch (error) {
            toast(error.message, true);
            renderStats({ total: 0 });
        }
        window.setTimeout(() => map.invalidateSize(), 100);
    }

    init();
})();
