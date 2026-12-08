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
    const state = {
        csrf: '', user: null, reportMode: false, pickedPoint: null, pickerMarker: null,
        types: [], adminData: null, heatMode: false, heatLayer: null,
        reportMarkers: new Map(), dashboardFilters: { status: '', type_id: '' }
    };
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
    const badgeLabels = {
        warga_peduli: 'Warga Peduli',
        pejuang_kebersihan: 'Pejuang Kebersihan',
        pahlawan_pangkalpinang: 'Pahlawan Pangkalpinang'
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
            options.headers['X-CSRF-Token'] = state.csrf;
            if (data instanceof FormData) {
                options.body = data;
            } else {
                options.headers['Content-Type'] = 'application/json';
                options.body = JSON.stringify(data ?? {});
            }
        }
        const response = await fetch(url, options);
        const result = await response.json();
        if (!response.ok) throw new Error(result.error || 'Permintaan tidak dapat diproses.');
        return result;
    }

    function setUser(user) {
        const previousRole = state.user?.role || null;
        const nextRole = user?.role || null;
        if (previousRole !== nextRole) state.dashboardFilters = { status: '', type_id: '' };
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
        $('#notifications-button').classList.toggle('hidden', !user);
        $('#mobile-notifications').classList.toggle('hidden', !user);
        $('#mobile-nav').classList.add('hidden');
        const navLabel = user?.role === 'masyarakat' ? 'Laporkan Titik Sampah' : user ? 'Ruang kerja saya' : 'Ikut Berperan';
        $('#report-nav').textContent = navLabel;
        $('#mobile-report-nav').textContent = navLabel;
        if (user) {
            loadNotifications();
        } else {
            $('#notification-count').classList.add('hidden');
            $('#notifications-panel').classList.add('hidden');
        }
        renderWorkspace();
    }

    function photoUrl(path) {
        return typeof path === 'string' && /^uploads\/waste\/[a-f0-9]{32}\.(jpg|png|webp)$/.test(path) ? path : '';
    }

    function photoGallery(before, after) {
        const beforeUrl = photoUrl(before);
        const afterUrl = photoUrl(after);
        if (!beforeUrl && !afterUrl) return '';
        return `<div class="photo-gallery">${beforeUrl ? `<a href="${beforeUrl}" target="_blank" rel="noopener noreferrer"><img src="${beforeUrl}" alt="Kondisi sebelum penanganan"><small>Sebelum</small></a>` : ''}
            ${afterUrl ? `<a href="${afterUrl}" target="_blank" rel="noopener noreferrer"><img src="${afterUrl}" alt="Kondisi sesudah penanganan"><small>Sesudah</small></a>` : ''}</div>`;
    }

    function urgentBadge(urgent) {
        return Number(urgent) === 1 ? '<span class="urgent-badge">Mendesak</span>' : '';
    }

    function confirmationButton(report, compact = false) {
        if (!report.report_id) return '<button class="confirm-button" type="button" disabled>Belum tersedia</button>';
        const confirmed = Number(report.confirmed_by_me) === 1;
        return `<button class="confirm-button${compact ? ' confirm-compact' : ''}" type="button" data-confirm-report="${Number(report.report_id)}" ${confirmed ? 'disabled' : ''}>
            ${confirmed ? '✓ Sudah dikonfirmasi' : '＋ Konfirmasi Tumpukan'} <span data-confirm-count="${Number(report.report_id)}">${Number(report.confirmation_count) || 0}</span>
        </button>`;
    }

    function popupContent(point) {
        const status = point.status;
        const googleUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${point.latitude},${point.longitude}`)}`;
        return `<div class="map-popup">
            <div class="popup-type">${escapeHtml(wasteTypeLabel(point.type_name))} · ${escapeHtml(statusLabels[status] || status)}</div>
            ${urgentBadge(point.urgent)}
            <strong>${escapeHtml(localizedContent(point.location_name))}</strong>
            <p>${escapeHtml(localizedContent(point.address))}</p>
            <div class="popup-volume">Perkiraan volume: ${escapeHtml(point.waste_volume)} m³ / kg</div>
            ${photoGallery(point.before_photo, point.after_photo)}
            <div class="popup-actions">${confirmationButton(point, true)}${point.report_id ? `<button class="detail-button" type="button" data-view-report="${Number(point.report_id)}">Detail laporan</button>` : ''}</div>
            <a href="${googleUrl}" target="_blank" rel="noopener noreferrer">Buka di Google Maps ↗</a>
        </div>`;
    }

    function statusClass(status) {
        return status === 'belum_ditangani' ? 'red' : status === 'proses' ? 'amber' : 'green';
    }

    function renderMarkers(points) {
        state.reportMarkers.clear();
        if (state.heatMode) {
            if (map.hasLayer(markerLayer)) map.removeLayer(markerLayer);
            if (!state.heatLayer) {
                state.heatLayer = L.heatLayer([], { radius: 27, blur: 20, maxZoom: 16, minOpacity: 0.35 });
            }
            state.heatLayer.setLatLngs(points.map(point => [Number(point.latitude), Number(point.longitude), Number(point.urgent) ? 1 : 0.65]));
            state.heatLayer.addTo(map);
            return;
        }
        if (state.heatLayer && map.hasLayer(state.heatLayer)) map.removeLayer(state.heatLayer);
        markerLayer.addTo(map);
        markerLayer.clearLayers();
        points.forEach(point => {
            const marker = L.circleMarker([Number(point.latitude), Number(point.longitude)], {
                radius: 9, color: '#fff', weight: 3,
                fillColor: statusClass(point.status) === 'red' ? '#ef4444'
                    : statusClass(point.status) === 'amber' ? '#f59e0b' : '#10b981',
                fillOpacity: 1, className: Number(point.urgent) === 1 ? 'urgent-marker' : ''
            }).bindPopup(popupContent(point));
            marker.addTo(markerLayer);
            if (point.report_id) state.reportMarkers.set(Number(point.report_id), marker);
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
                params: { status: $('#filter-status').value, type_id: $('#filter-type').value, sort: $('#filter-sort').value }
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

    async function openReportDetail(reportId) {
        try {
            const { report } = await request('report_detail', { params: { report_id: Number(reportId) } });
            const googleUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${report.latitude},${report.longitude}`)}`;
            $('#report-detail-content').innerHTML = `<div class="section-overline">DETAIL LAPORAN #${Number(report.report_id)}</div>
                <h2 id="detail-title">${escapeHtml(localizedContent(report.location_name))}</h2>
                <div class="detail-badges">${statusPill(report.status)} ${urgentBadge(report.urgent)}</div>
                <p class="detail-address">${escapeHtml(localizedContent(report.address))}</p>
                <div class="detail-meta"><span>${escapeHtml(wasteTypeLabel(report.type_name))}</span><span>${escapeHtml(report.waste_volume)} m³ / kg</span><span>${new Date(report.report_date).toLocaleString('id-ID')}</span></div>
                <p class="detail-description">${escapeHtml(localizedContent(report.report_description))}</p>
                ${photoGallery(report.before_photo, report.after_photo)}
                <div class="detail-actions">${confirmationButton(report)}<a class="detail-button" href="${googleUrl}" target="_blank" rel="noopener noreferrer">Buka di Google Maps ↗</a></div>`;
            const confirmButton = $('[data-confirm-report]', $('#report-detail-content'));
            if (confirmButton) confirmButton.addEventListener('click', () => confirmReport(confirmButton.dataset.confirmReport, confirmButton));
            $('#report-detail-modal').classList.remove('hidden');
        } catch (error) {
            toast(error.message, true);
        }
    }

    async function loadLeaderboard() {
        try {
            const { leaders } = await request('leaderboard');
            const target = $('#leaderboard-list');
            if (!leaders.length) {
                target.innerHTML = '<li class="leaderboard-loading">Belum ada kontribusi warga.</li>';
                return;
            }
            target.innerHTML = leaders.map((leader, index) => `<li>
                <span class="leader-rank">${index + 1}</span><span class="leader-name">${escapeHtml(leader.full_name)}<small>${(leader.badge_keys || []).map(key => badgeLabels[key]).filter(Boolean).map(escapeHtml).join(' · ') || 'Warga Pangkalpinang'}</small></span><strong>${Number(leader.points)} poin</strong>
            </li>`).join('');
        } catch (error) {
            $('#leaderboard-list').innerHTML = `<li class="leaderboard-loading">${escapeHtml(error.message)}</li>`;
        }
    }

    async function loadNotifications() {
        if (!state.user) return;
        try {
            const result = await request('notifications');
            const count = $('#notification-count');
            count.textContent = result.unread_count > 99 ? '99+' : result.unread_count;
            count.classList.toggle('hidden', Number(result.unread_count) < 1);
            const panel = $('#notifications-panel');
            panel.innerHTML = `<strong class="notifications-title">Notifikasi</strong>${result.notifications.length
                ? result.notifications.map(notification => `<button type="button" class="notification-item${Number(notification.is_read) ? '' : ' notification-unread'}" data-notification-id="${Number(notification.notification_id)}" data-report-id="${Number(notification.report_id)}">
                    <span>${escapeHtml(notification.message)}</span><small>${new Date(notification.created_at).toLocaleString('id-ID')}</small>
                </button>`).join('')
                : '<p class="notification-empty">Belum ada notifikasi.</p>'}`;
        } catch (error) {
            toast(error.message, true);
        }
    }

    async function confirmReport(reportId, button) {
        if (!state.user) {
            toast('Masuk untuk mengonfirmasi laporan warga.', true);
            openLogin();
            return;
        }
        if (button.disabled) return;
        button.disabled = true;
        try {
            const result = await request('confirm_report', { method: 'POST', data: { report_id: Number(reportId) } });
            state.user.profile = result.profile || state.user.profile;
            $$(`[data-confirm-count="${Number(reportId)}"]`).forEach(counter => {
                counter.textContent = result.confirmation_count;
            });
            $$(`[data-confirm-report="${Number(reportId)}"]`).forEach(confirmButton => {
                confirmButton.disabled = true;
                confirmButton.innerHTML = `✓ Sudah dikonfirmasi <span data-confirm-count="${Number(reportId)}">${result.confirmation_count}</span>`;
            });
            toast(result.message);
            const profileRefresh = state.user.role === 'masyarakat' ? loadCitizenWorkspace() : Promise.resolve();
            await Promise.all([loadLeaderboard(), loadNotifications(), profileRefresh]);
        } catch (error) {
            button.disabled = false;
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

    function locateUser(button, selectReportLocation) {
        if (!navigator.geolocation) {
            toast('Fitur lokasi tidak didukung oleh peramban ini.', true);
            return;
        }
        button.disabled = true;
        navigator.geolocation.getCurrentPosition(position => {
            const { latitude, longitude } = position.coords;
            const inPangkalpinang = latitude >= -2.35 && latitude <= -1.95 && longitude >= 105.9 && longitude <= 106.3;
            if (!inPangkalpinang) {
                toast('Lokasi Anda berada di luar wilayah Pangkalpinang.', true);
                button.disabled = false;
                return;
            }
            map.flyTo([latitude, longitude], 16, { duration: 0.7 });
            if (selectReportLocation) {
                if ($('#report-section').classList.contains('hidden')) openReport();
                setCoordinates(latitude, longitude);
                state.pickerMarker.openPopup();
            } else if (state.user?.role === 'masyarakat') {
                if ($('#report-section').classList.contains('hidden')) openReport();
                setCoordinates(latitude, longitude);
                state.pickerMarker.openPopup();
            }
            button.disabled = false;
        }, error => {
            const messages = {
                1: 'Izin lokasi ditolak. Aktifkan izin lokasi di peramban untuk melanjutkan.',
                2: 'Lokasi tidak tersedia. Periksa GPS atau jaringan perangkat Anda.',
                3: 'Permintaan lokasi terlalu lama. Silakan coba kembali.'
            };
            toast(messages[error.code] || 'Lokasi tidak dapat diakses. Silakan coba kembali.', true);
            button.disabled = false;
        }, { enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 });
    }

    function renderImagePreview(input, preview) {
        const file = input.files && input.files[0];
        if (!file) {
            preview.classList.add('hidden');
            preview.removeAttribute('src');
            return;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
            input.value = '';
            preview.classList.add('hidden');
            toast('Pilih foto JPG, PNG, atau WebP dengan ukuran maksimal 5 MB.', true);
            return;
        }
        if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);
        preview.src = URL.createObjectURL(file);
        preview.dataset.objectUrl = preview.src;
        preview.classList.remove('hidden');
    }

    function statusPill(status) {
        const cls = ['belum_ditangani', 'menunggu', 'ditolak'].includes(status)
            ? 'pill-red' : status === 'proses' ? 'pill-amber'
                : status === 'diverifikasi' ? 'pill-blue' : 'pill-green';
        return `<span class="status-pill ${cls}">${escapeHtml(statusLabels[status] || status)}</span>`;
    }

    function profileSummary(profile) {
        return `<div class="profile-summary"><strong>${Number(profile.points)} poin partisipasi</strong><span>${(profile.badges || []).map(key => badgeLabels[key]).filter(Boolean).map(label => `<b>${escapeHtml(label)}</b>`).join('') || 'Kumpulkan poin untuk memperoleh lencana.'}</span></div>`;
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
                content.innerHTML = `${profileSummary(state.user.profile || { points: 0, badges: [] })}<div class="empty-card"><span>✳</span><strong>Belum ada laporan</strong><p>Laporan titik sampah Anda akan tampil di sini.</p><button class="button button-primary" id="empty-report">＋ Laporkan Titik Sampah</button></div>`;
                $('#empty-report').addEventListener('click', openReport);
                return;
            }
            const profile = state.user.profile || { points: 0, badges: [] };
            content.innerHTML = `${profileSummary(profile)}
                <div class="table-wrap"><table class="data-table"><thead><tr><th>Titik Sampah</th><th>Jenis Sampah</th><th>Tanggal Lapor</th><th>Status Verifikasi</th><th>Status Penanganan</th><th>Detail</th></tr></thead><tbody>${reports.map(report => `<tr><td><strong>${escapeHtml(localizedContent(report.location_name))}</strong><small>${escapeHtml(localizedContent(report.address))}</small>${urgentBadge(report.urgent)}</td><td>${escapeHtml(wasteTypeLabel(report.type_name))}</td><td>${new Date(report.report_date).toLocaleDateString('id-ID')}</td><td>${statusPill(report.report_status)}</td><td>${statusPill(report.status)}</td><td><button class="detail-button" type="button" data-view-report="${Number(report.report_id)}">Lihat</button></td></tr>`).join('')}</tbody></table></div>`;
            $$('[data-view-report]', content).forEach(button => button.addEventListener('click', () => openReportDetail(button.dataset.viewReport)));
        } catch (error) {
            $('#workspace-content').innerHTML = `<div class="error-card">${escapeHtml(error.message)}</div>`;
        }
    }

    function dashboardTools(role, types) {
        const statusOptions = role === 'admin'
            ? [['', 'Semua status'], ['belum_ditangani', 'Belum Ditangani'], ['proses', 'Sedang Ditangani'], ['selesai', 'Selesai']]
            : [['', 'Semua tugas'], ['belum_ditangani', 'Belum Ditangani'], ['proses', 'Sedang Ditangani']];
        const statusValue = state.dashboardFilters.status || '';
        const typeValue = state.dashboardFilters.type_id || '';
        return `<div class="dashboard-tools">
            <label class="sr-only" for="dashboard-status">Filter status</label><select id="dashboard-status">${statusOptions.map(([value, label]) => `<option value="${value}" ${statusValue === value ? 'selected' : ''}>${label}</option>`).join('')}</select>
            <label class="sr-only" for="dashboard-type">Filter jenis sampah</label><select id="dashboard-type"><option value="">Semua jenis sampah</option>${(types || []).map(type => `<option value="${Number(type.type_id)}" ${String(type.type_id) === String(typeValue) ? 'selected' : ''}>${escapeHtml(wasteTypeLabel(type.type_name))}</option>`).join('')}</select>
            <div class="export-actions"><button type="button" class="button button-outline button-small" data-export="csv">Ekspor CSV</button><button type="button" class="button button-outline button-small" data-export="pdf">Ekspor PDF</button></div>
        </div>`;
    }

    function exportReports(format) {
        const url = new URL(API, window.location.href);
        url.searchParams.set('action', format === 'csv' ? 'export_csv' : 'export_pdf');
        if (state.dashboardFilters.status) url.searchParams.set('status', state.dashboardFilters.status);
        if (state.dashboardFilters.type_id) url.searchParams.set('type_id', state.dashboardFilters.type_id);
        if (format === 'pdf') {
            window.open(url.href, '_blank', 'noopener');
            return;
        }
        const link = document.createElement('a');
        link.href = url.href;
        link.download = 'titikbersih-laporan.csv';
        document.body.append(link);
        link.click();
        link.remove();
    }

    function bindDashboardTools(root, role, reload) {
        $('#dashboard-status', root).addEventListener('change', event => {
            state.dashboardFilters.status = event.currentTarget.value;
            reload();
        });
        $('#dashboard-type', root).addEventListener('change', event => {
            state.dashboardFilters.type_id = event.currentTarget.value;
            reload();
        });
        $$('[data-export]', root).forEach(button => button.addEventListener('click', () => exportReports(button.dataset.export)));
    }

    async function loadOfficerWorkspace() {
        workspaceShell('Tugas Lapangan', 'Catat perkembangan penanganan untuk setiap titik sampah.', 'Petugas Lapangan');
        try {
            const result = await request('officer_tasks', { params: state.dashboardFilters });
            const { tasks } = result;
            const content = $('#workspace-content');
            if (!tasks.length) {
                content.innerHTML = `${dashboardTools('petugas', result.types)}<div class="empty-card"><span>✓</span><strong>Semua tugas sudah ditangani</strong><p>Saat ini tidak ada titik sampah yang perlu ditangani.</p></div>`;
                bindDashboardTools(content, 'petugas', loadOfficerWorkspace);
                return;
            }
            content.innerHTML = `${dashboardTools('petugas', result.types)}<div class="task-grid">${tasks.map(task => `<article class="task-card" data-task="${Number(task.location_id)}">
                <div class="task-top"><span class="task-type">${escapeHtml(wasteTypeLabel(task.type_name))}</span><span>${urgentBadge(task.urgent)} ${statusPill(task.status)}</span></div>
                <h3>${escapeHtml(localizedContent(task.location_name))}</h3><p>${escapeHtml(localizedContent(task.address))}</p>
                <div class="task-meta"><span>Perkiraan volume ${escapeHtml(task.waste_volume)} m³ / kg</span><a href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(`${task.latitude},${task.longitude}`)}" target="_blank" rel="noopener noreferrer">Petunjuk arah ↗</a></div>
                ${task.report_id ? `<button class="detail-button" type="button" data-view-report="${Number(task.report_id)}">Lihat detail laporan</button>` : ''}
                <form class="collection-form">
                    <label class="field"><span>Perbarui status</span><select name="status"><option value="proses" ${task.status === 'proses' ? 'selected' : ''}>Sedang Ditangani</option><option value="selesai">Selesai</option></select></label>
                    <label class="field"><span>Tanggal penanganan</span><input name="collection_date" type="datetime-local" value="${new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 16)}" required></label>
                    <label class="field field-wide"><span>Catatan petugas</span><input name="description" maxlength="5000" placeholder="Tambahkan catatan singkat penanganan"></label>
                    <label class="field field-wide"><span>Foto sesudah penanganan <b class="required-star">*</b></span><input type="file" name="after_photo" accept="image/jpeg,image/png,image/webp" data-after-photo><small class="field-hint">Wajib saat status diubah menjadi Selesai · maksimal 5 MB</small><img class="image-preview hidden" data-after-preview alt="Pratinjau foto sesudah penanganan"></label>
                    <button class="button button-primary button-small" type="submit">Simpan pembaruan →</button>
                </form></article>`).join('')}</div>`;
            $$('.collection-form', content).forEach(form => form.addEventListener('submit', submitCollection));
            $$('[data-after-photo]', content).forEach(input => {
                const form = input.closest('form');
                const status = $('select[name="status"]', form);
                input.required = status.value === 'selesai';
                status.addEventListener('change', () => { input.required = status.value === 'selesai'; });
                input.addEventListener('change', () => renderImagePreview(input, $('[data-after-preview]', form)));
            });
            bindDashboardTools(content, 'petugas', loadOfficerWorkspace);
            $$('[data-view-report]', content).forEach(button => button.addEventListener('click', () => openReportDetail(button.dataset.viewReport)));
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
            const [overview, data] = await Promise.all([
                request('admin_overview', { params: state.dashboardFilters }),
                request('admin_data')
            ]);
            state.adminData = data;
            const content = $('#workspace-content');
            content.innerHTML = `${dashboardTools('admin', data.types)}<div class="admin-stats">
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
            bindDashboardTools(content, 'admin', loadAdminWorkspace);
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
            target.innerHTML = `<div class="table-wrap"><table class="data-table"><thead><tr><th>Lokasi & Pelapor</th><th>Keterangan</th><th>Tanggal Lapor</th><th>Status</th><th>Konfirmasi</th><th>Tindakan</th></tr></thead><tbody>${overview.reports.map(report => `<tr>
                <td><strong>${escapeHtml(localizedContent(report.location_name))}</strong>${urgentBadge(report.urgent)}<small>${escapeHtml(report.full_name)} · ${escapeHtml(report.phone_number)}</small></td>
                <td><span>${escapeHtml(wasteTypeLabel(report.type_name))} — ${escapeHtml(localizedContent(report.address))}</span><small>${escapeHtml(localizedContent(report.report_description))}</small></td>
                <td>${new Date(report.report_date).toLocaleDateString('id-ID')}</td><td>${statusPill(report.report_status)}</td>
                <td>${Number(report.confirmation_count)}</td><td><button class="detail-button" type="button" data-view-report="${Number(report.report_id)}">Detail</button>${report.report_status === 'menunggu' ? `<div class="review-actions"><button class="review-approve" data-report="${Number(report.report_id)}" data-status="diverifikasi">Verifikasi</button><button class="review-reject" data-report="${Number(report.report_id)}" data-status="ditolak">Tolak</button></div>` : ''}</td>
            </tr>`).join('')}</tbody></table></div>`;
            $$('[data-report]', target).forEach(button => button.addEventListener('click', verifyReport));
            $$('[data-view-report]', target).forEach(button => button.addEventListener('click', () => openReportDetail(button.dataset.viewReport)));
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
            target.innerHTML = `<div class="admin-content-grid"><form class="admin-form" id="location-form"><h3>Tambah titik sampah</h3><input type="hidden" name="id"><label class="field"><span>Nama lokasi</span><input name="location_name" maxlength="100" required></label><label class="field"><span>Alamat</span><input name="address" maxlength="2000" required></label><div class="admin-form-row"><label class="field"><span>Jenis sampah</span><select name="type_id" required>${data.types.map(type => `<option value="${Number(type.type_id)}">${escapeHtml(wasteTypeLabel(type.type_name))}</option>`).join('')}</select></label><label class="field"><span>Volume (m³ / kg)</span><input name="waste_volume" type="number" min="0.01" step="0.01" required></label></div><div class="admin-form-row"><label class="field"><span>Lintang</span><input name="latitude" type="number" step="any" value="-2.1291" required></label><label class="field"><span>Bujur</span><input name="longitude" type="number" step="any" value="106.1097" required></label></div><label class="field"><span>Status</span><select name="status"><option value="belum_ditangani">Belum Ditangani</option><option value="proses">Sedang Ditangani</option><option value="selesai">Selesai</option></select></label><label class="field"><span>Foto sesudah penanganan</span><input type="file" name="after_photo" accept="image/jpeg,image/png,image/webp"><small class="field-hint">Wajib jika status baru diubah menjadi Selesai · maksimal 5 MB</small></label><button class="button button-primary button-small">Tambah titik sampah</button></form>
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
        const data = new FormData(form);
        data.set('entity', entity);
        if (entity === 'type' && data.get('id')) {
            const original = state.adminData.types.find(item => Number(item.type_id) === Number(data.get('id')));
            if (original) {
                if (data.get('type_name') === wasteTypeLabel(original.type_name)) data.set('type_name', original.type_name);
                if (data.get('description') === wasteTypeDescription(original.description || '')) data.set('description', original.description);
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
        const data = new FormData(form);
        data.set('location_id', form.closest('[data-task]').dataset.task);
        try {
            await request('collection_update', { method: 'POST', data });
            toast('Pembaruan penanganan berhasil disimpan.');
            await Promise.all([loadOfficerWorkspace(), loadMap()]);
            await loadNotifications();
        } catch (error) {
            toast(error.message, true);
        }
    }

    $('#filter-status').addEventListener('change', loadMap);
    $('#filter-type').addEventListener('change', loadMap);
    $('#filter-sort').addEventListener('change', loadMap);
    $('#heat-toggle').addEventListener('click', event => {
        if (typeof L.heatLayer !== 'function') {
            toast('Pustaka peta panas tidak dapat dimuat. Periksa koneksi internet lalu muat ulang halaman.', true);
            return;
        }
        state.heatMode = !state.heatMode;
        event.currentTarget.setAttribute('aria-pressed', String(state.heatMode));
        event.currentTarget.textContent = state.heatMode ? 'Tampilan Pin' : 'Peta Panas';
        loadMap();
    });
    $('#map-gps-button').addEventListener('click', event => locateUser(event.currentTarget, false));
    map.on('click', event => {
        if (!state.reportMode) return;
        setCoordinates(event.latlng.lat, event.latlng.lng);
    });
    map.on('popupopen', event => {
        const detailButton = event.popup.getElement().querySelector('[data-view-report]');
        if (detailButton) detailButton.addEventListener('click', () => openReportDetail(detailButton.dataset.viewReport));
        const confirmButton = event.popup.getElement().querySelector('[data-confirm-report]');
        if (confirmButton) confirmButton.addEventListener('click', () => confirmReport(confirmButton.dataset.confirmReport, confirmButton));
    });

    $('#login-open').addEventListener('click', openLogin);
    $('#aside-login').addEventListener('click', openLogin);
    $('#mobile-login').addEventListener('click', openLogin);
    function toggleNotifications() {
        const panel = $('#notifications-panel');
        const isOpen = panel.classList.toggle('hidden') === false;
        $('#notifications-button').setAttribute('aria-expanded', String(isOpen));
        if (isOpen) loadNotifications();
    }
    $('#notifications-button').addEventListener('click', toggleNotifications);
    $('#mobile-notifications').addEventListener('click', toggleNotifications);
    $('#notifications-panel').addEventListener('click', async event => {
        const button = event.target.closest('[data-notification-id]');
        if (!button) return;
        try {
            const result = await request('notification_read', {
                method: 'POST',
                data: { notification_id: Number(button.dataset.notificationId) }
            });
            state.user.profile = result.profile || state.user.profile;
            $('#notifications-panel').classList.add('hidden');
            const workspaceRefresh = state.user.role === 'masyarakat' ? loadCitizenWorkspace() : Promise.resolve();
            await Promise.all([loadNotifications(), loadLeaderboard(), workspaceRefresh]);
            await openReportDetail(result.report_id);
        } catch (error) {
            toast(error.message, true);
        }
    });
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
    $('#gps-button').addEventListener('click', event => locateUser(event.currentTarget, true));
    $('#before-photo').addEventListener('change', event => renderImagePreview(event.currentTarget, $('#before-photo-preview')));
    $('#report-form').addEventListener('submit', async event => {
        event.preventDefault();
        const form = event.currentTarget;
        if (!state.pickedPoint) {
            toast('Tandai lokasi laporan di peta atau gunakan GPS terlebih dahulu.', true);
            return;
        }
        const data = new FormData(form);
        const submit = $('button[type="submit"]', event.currentTarget);
        submit.disabled = true;
        try {
            const result = await request('submit_report', { method: 'POST', data });
            toast('Terima kasih, laporan Anda berhasil dikirim.');
            form.reset();
            $('#before-photo-preview').classList.add('hidden');
            if ($('#before-photo-preview').dataset.objectUrl) URL.revokeObjectURL($('#before-photo-preview').dataset.objectUrl);
            $('#before-photo-preview').removeAttribute('src');
            state.pickedPoint = null;
            state.user.profile = result.profile || state.user.profile;
            $('#coordinate-readout').textContent = 'Klik peta atau gunakan GPS untuk memilih lokasi';
            $('#report-section').classList.add('hidden');
            await Promise.all([loadMap(), loadCitizenWorkspace(), loadLeaderboard()]);
        } catch (error) {
            toast(error.message, true);
        } finally {
            submit.disabled = false;
        }
    });
    $('#mobile-menu').addEventListener('click', () => $('#mobile-nav').classList.toggle('hidden'));
    $$('.mobile-nav a').forEach(link => link.addEventListener('click', () => $('#mobile-nav').classList.add('hidden')));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closeLogin();
            $('#report-detail-modal').classList.add('hidden');
            $('#notifications-panel').classList.add('hidden');
        }
    });
    $('#detail-close').addEventListener('click', () => $('#report-detail-modal').classList.add('hidden'));
    $('#report-detail-modal').addEventListener('click', event => {
        if (event.target === $('#report-detail-modal')) $('#report-detail-modal').classList.add('hidden');
    });

    async function init() {
        try {
            const session = await request('session');
            state.csrf = session.csrf_token;
            setUser(session.user);
            await Promise.all([loadMap(), loadLeaderboard()]);
        } catch (error) {
            toast(error.message, true);
            renderStats({ total: 0 });
        }
        window.setTimeout(() => map.invalidateSize(), 100);
    }

    init();
    window.setInterval(() => loadNotifications(), 30000);
})();
