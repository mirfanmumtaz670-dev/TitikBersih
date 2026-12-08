<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#047857">
    <meta name="description" content="TitikBersih memetakan titik penumpukan sampah dan memantau progres penanganannya di Kota Pangkalpinang.">
    <title>TitikBersih — Pantau Titik Sampah, Wujudkan Pangkalpinang Bersih</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<header class="site-header">
    <nav class="nav-shell" aria-label="Navigasi utama">
        <a href="#" class="brand" aria-label="Beranda TitikBersih">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 42 42" fill="none"><path d="M21 37s13-12.5 13-22A13 13 0 0 0 8 15c0 9.5 13 22 13 22Z" fill="currentColor"/><path d="M21 26c-1-8 3-13 9-16-1 7-4 12-9 16Zm-1 0c-.5-5-3-8-7-10 0 5 2 8 7 10Z" fill="#D1FAE5"/></svg>
            </span>
            <span class="brand-copy"><strong>Titik<span>Bersih</span></strong><small>PANGKALPINANG</small></span>
        </a>
        <div class="nav-links">
            <a href="#map-section" class="nav-link active">Jelajahi Peta</a>
            <a href="#report-section" class="nav-link" id="report-nav">Laporkan Titik Sampah</a>
            <span id="nav-user" class="nav-user hidden"></span>
            <button type="button" class="notification-button hidden" id="notifications-button" aria-label="Notifikasi" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg><span class="notification-count hidden" id="notification-count">0</span></button>
            <button type="button" class="button button-outline button-small" id="login-open">Masuk</button>
            <button type="button" class="button button-outline button-small hidden" id="logout-button">Keluar</button>
        </div>
        <button type="button" class="mobile-menu-button" id="mobile-menu" aria-label="Buka navigasi">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
    </nav>
    <div class="mobile-nav hidden" id="mobile-nav">
        <a href="#map-section">Jelajahi Peta</a><a href="#report-section" id="mobile-report-nav">Laporkan Titik Sampah</a>
        <button type="button" class="hidden" id="mobile-notifications">Notifikasi</button>
        <button type="button" id="mobile-login">Masuk</button><button type="button" class="hidden" id="mobile-logout">Keluar</button>
    </div>
    <div class="notifications-panel hidden" id="notifications-panel" aria-live="polite"></div>
</header>

<main>
    <section class="hero">
        <div class="hero-inner">
            <div class="hero-copy">
                <div class="eyebrow"><span class="eyebrow-dot"></span> Kota bersih dimulai dari sini</div>
                <h1>Kenali masalahnya.<br><span>Jadi bagian dari solusi.</span></h1>
                <p>Pantau Titik Sampah, Wujudkan Pangkalpinang Bersih. Temukan, laporkan, dan ikuti proses penanganan sampah di lingkungan Anda.</p>
                <div class="hero-actions">
                    <a href="#map-section" class="button button-primary">Jelajahi peta <span aria-hidden="true">↗</span></a>
                    <button type="button" class="button button-light" id="hero-report">Laporkan Titik Sampah</button>
                </div>
                <div class="hero-note"><span class="pulse-dot"></span> Bersama warga, kota lebih bersih · Informasi terkini</div>
            </div>
            <div class="hero-visual" aria-hidden="true">
                <div class="visual-card visual-card-back"><span class="visual-kicker">AKTIVITAS PENANGANAN</span><strong>Bergerak bersama, terus maju</strong><div class="visual-progress"><span></span></div><small>Titik sampah yang telah ditangani</small></div>
                <div class="visual-card visual-card-front"><span class="mini-map-pin">⌖</span><div><strong>Pangkalpinang</strong><small>Kota kita, tanggung jawab kita</small></div><span class="visual-live">AKTIF</span></div>
                <div class="hero-orbit orbit-one"></div><div class="hero-orbit orbit-two"></div>
            </div>
        </div>
    </section>

    <section class="dashboard-section" id="map-section">
        <div class="section-heading">
            <div><div class="section-overline">RINGKASAN KOTA</div><h2>Peta Titik Sampah</h2><p>Jelajahi titik penumpukan sampah dan pantau status penanganannya.</p></div>
            <div class="map-updated"><span class="status-online"></span> Data peta terkini</div>
        </div>
        <div class="stats-grid" id="stats-grid" aria-live="polite">
            <article class="stat-card"><span class="stat-icon stat-icon-dark">⌖</span><div><span class="stat-label">Total Titik</span><strong id="stat-total">—</strong></div><span class="stat-caption">Seluruh kota</span></article>
            <article class="stat-card"><span class="stat-icon stat-icon-red">!</span><div><span class="stat-label">Belum Ditangani</span><strong id="stat-unhandled">—</strong></div><span class="stat-caption">Perlu perhatian</span></article>
            <article class="stat-card"><span class="stat-icon stat-icon-amber">↻</span><div><span class="stat-label">Sedang Ditangani</span><strong id="stat-progress">—</strong></div><span class="stat-caption">Dalam proses</span></article>
            <article class="stat-card"><span class="stat-icon stat-icon-green">✓</span><div><span class="stat-label">Selesai</span><strong id="stat-completed">—</strong></div><span class="stat-caption">Sudah dibersihkan</span></article>
        </div>
        <div class="map-layout">
            <div class="map-panel">
                <div class="map-toolbar">
                    <div class="map-toolbar-title"><span class="map-toolbar-icon">⌖</span><div><strong>Titik penumpukan sampah</strong><small>Kota Pangkalpinang, Kepulauan Bangka Belitung</small></div></div>
                    <div class="map-toolbar-controls">
                        <div class="filters">
                            <label class="sr-only" for="filter-status">Saring berdasarkan status penanganan</label>
                            <select id="filter-status"><option value="">Semua status</option><option value="belum_ditangani">Belum Ditangani</option><option value="proses">Sedang Ditangani</option><option value="selesai">Selesai</option></select>
                            <label class="sr-only" for="filter-type">Saring berdasarkan jenis sampah</label>
                            <select id="filter-type"><option value="">Semua jenis sampah</option></select>
                            <label class="sr-only" for="filter-sort">Urutkan titik</label>
                            <select id="filter-sort"><option value="">Terbaru</option><option value="confirmations">Paling banyak dikonfirmasi</option></select>
                        </div>
                        <div class="map-actions">
                            <button type="button" class="button button-outline button-small" id="map-gps-button">◎ Lokasi Saya</button>
                            <button type="button" class="button button-outline button-small" id="heat-toggle" aria-pressed="false">Peta Panas</button>
                        </div>
                    </div>
                </div>
                <div id="map" role="application" aria-label="Peta interaktif titik penumpukan sampah"></div>
                <div class="map-legend"><span><i class="legend-dot legend-red"></i> Belum Ditangani</span><span><i class="legend-dot legend-amber"></i> Sedang Ditangani</span><span><i class="legend-dot legend-green"></i> Selesai</span><span class="map-picker-hint" id="picker-hint">Klik peta untuk memilih lokasi laporan</span></div>
            </div>
            <aside class="map-aside">
                <div class="aside-card welcome-card"><div class="aside-card-icon">✳</div><div class="section-overline">BERSAMA WARGA</div><h3>Setiap laporan<br>membawa perubahan.</h3><p>Melihat tumpukan sampah? Beri tahu warga dan petugas agar bisa segera ditangani.</p><button class="button button-primary button-full" id="aside-report">＋ &nbsp;Laporkan Titik Sampah</button><div class="aside-footnote">Sudah punya akun? <button type="button" id="aside-login">Masuk di sini</button></div></div>
                <div class="aside-card guide-card"><div class="section-overline">CARA KERJANYA</div><div class="guide-step"><span>01</span><div><strong>Tandai lokasi</strong><small>Pilih titik yang tepat di peta kota.</small></div></div><div class="guide-step"><span>02</span><div><strong>Ceritakan kondisi</strong><small>Pilih jenis sampah dan tulis keterangannya.</small></div></div><div class="guide-step"><span>03</span><div><strong>Pantau penanganan</strong><small>Lihat perkembangan dari petugas lapangan.</small></div></div></div>
                <div class="aside-card leaderboard-card"><div class="section-overline">WARGA PALING PEDULI</div><p>Apresiasi untuk warga yang aktif menjaga kebersihan kota.</p><ol id="leaderboard-list"><li class="leaderboard-loading">Memuat kontribusi warga…</li></ol></div>
            </aside>
        </div>
    </section>

    <section class="workflow-section hidden" id="workspace">
        <div class="section-heading"><div><div class="section-overline">RUANG KERJA ANDA</div><h2 id="workspace-title">Dasbor</h2><p id="workspace-subtitle"></p></div><span class="role-badge" id="workspace-role"></span></div>
        <div id="workspace-content"></div>
    </section>

    <section class="report-section hidden" id="report-section">
        <div class="report-heading"><div><div class="section-overline">LAPORAN WARGA</div><h2>Laporkan Titik Sampah</h2><p>Bantu petugas menemukan lokasi yang perlu segera ditangani.</p></div><button type="button" class="icon-close" id="report-close" aria-label="Tutup formulir laporan">×</button></div>
        <form id="report-form" class="report-form">
            <div class="form-grid">
                <label class="field"><span>Nama lokasi</span><input name="location_name" maxlength="100" placeholder="Contoh: Dekat Pasar Pagi" required></label>
                <label class="field"><span>Jenis sampah</span><select name="type_id" id="report-type" required><option value="">Pilih jenis sampah</option></select></label>
                <label class="field field-wide"><span>Alamat / petunjuk lokasi</span><input name="address" maxlength="2000" placeholder="Nama jalan, kelurahan, atau patokan terdekat" required></label>
                <label class="field"><span>Perkiraan volume</span><div class="input-suffix"><input name="waste_volume" type="number" min="0.01" max="1000000" step="0.01" placeholder="Contoh: 2,5" required><span>m³ / kg</span></div></label>
                <label class="field"><span>Keterangan laporan</span><input name="report_description" maxlength="10000" placeholder="Jelaskan kondisi sampah dan akses ke lokasi" required></label>
                <div class="field field-wide"><span>Tandai lokasi <b class="required-star">*</b></span><div class="coordinate-row"><span class="coordinate-readout" id="coordinate-readout">Klik peta atau gunakan GPS untuk memilih lokasi</span><button type="button" class="button button-outline button-small" id="gps-button">◎ Gunakan lokasi saya</button></div><input type="hidden" name="latitude"><input type="hidden" name="longitude"></div>
                <label class="field field-wide"><span>Foto kondisi sampah <b class="required-star">*</b></span><input type="file" name="before_photo" id="before-photo" accept="image/jpeg,image/png,image/webp" required><small class="field-hint">JPG, PNG, atau WebP · maksimal 5 MB</small><img class="image-preview hidden" id="before-photo-preview" alt="Pratinjau foto kondisi sampah"></label>
            </div>
            <div class="form-footer"><span>Laporan dapat dipantau melalui akun Anda setelah dikirim.</span><button class="button button-primary" type="submit">Kirim laporan <span aria-hidden="true">→</span></button></div>
        </form>
    </section>
</main>

<footer class="site-footer"><a href="#" class="footer-brand">TitikBersih<span> · Pangkalpinang</span></a><span>Lingkungan bersih, warga makin peduli.</span><a href="#map-section">Kembali ke peta ↑</a></footer>

<div class="modal-backdrop hidden" id="login-modal" role="dialog" aria-modal="true" aria-labelledby="login-title">
    <div class="login-card"><button class="icon-close modal-close" type="button" id="login-close" aria-label="Tutup formulir masuk">×</button><div class="login-brand-mark">⌖</div><div class="section-overline">SELAMAT DATANG KEMBALI</div><h2 id="login-title">Masuk ke TitikBersih</h2><p>Akses laporan, tugas lapangan, atau dasbor kota Anda.</p>
        <form id="login-form"><label class="field"><span>Nomor telepon</span><input name="phone_number" autocomplete="username" placeholder="Contoh: 081234567890" required></label><label class="field"><span>Kata sandi</span><input name="password" type="password" autocomplete="current-password" required></label><div class="login-error" id="login-error" role="alert"></div><button class="button button-primary button-full" type="submit">Masuk <span aria-hidden="true">→</span></button></form>
        <div class="login-help">Belum punya akun warga? Hubungi administrator setempat untuk mendaftar.</div>
    </div>
</div>
<div class="modal-backdrop hidden" id="report-detail-modal" role="dialog" aria-modal="true" aria-labelledby="detail-title">
    <div class="detail-card"><button class="icon-close modal-close" type="button" id="detail-close" aria-label="Tutup detail laporan">×</button><div id="report-detail-content"></div></div>
</div>
<div class="toast-region" id="toast-region" aria-live="polite"></div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="https://unpkg.com/leaflet.heat@0.2.0/dist/leaflet-heat.js"></script>
<script src="assets/js/app.js" defer></script>
</body>
</html>
