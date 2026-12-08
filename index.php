<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#047857">
    <meta name="description" content="TitikBersih maps waste accumulation points and tracks cleanup progress across Pangkalpinang.">
    <title>TitikBersih — Clean Pangkalpinang, Together</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<header class="site-header">
    <nav class="nav-shell" aria-label="Main navigation">
        <a href="#" class="brand" aria-label="TitikBersih home">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 42 42" fill="none"><path d="M21 37s13-12.5 13-22A13 13 0 0 0 8 15c0 9.5 13 22 13 22Z" fill="currentColor"/><path d="M21 26c-1-8 3-13 9-16-1 7-4 12-9 16Zm-1 0c-.5-5-3-8-7-10 0 5 2 8 7 10Z" fill="#D1FAE5"/></svg>
            </span>
            <span class="brand-copy"><strong>Titik<span>Bersih</span></strong><small>PANGKALPINANG</small></span>
        </a>
        <div class="nav-links">
            <a href="#map-section" class="nav-link active">Explore map</a>
            <a href="#report-section" class="nav-link" id="report-nav">Report waste</a>
            <span id="nav-user" class="nav-user hidden"></span>
            <button type="button" class="button button-outline button-small" id="login-open">Sign in</button>
            <button type="button" class="button button-outline button-small hidden" id="logout-button">Sign out</button>
        </div>
        <button type="button" class="mobile-menu-button" id="mobile-menu" aria-label="Toggle navigation">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>
    </nav>
    <div class="mobile-nav hidden" id="mobile-nav">
        <a href="#map-section">Explore map</a><a href="#report-section" id="mobile-report-nav">Report waste</a>
        <button type="button" id="mobile-login">Sign in</button><button type="button" class="hidden" id="mobile-logout">Sign out</button>
    </div>
</header>

<main>
    <section class="hero">
        <div class="hero-inner">
            <div class="hero-copy">
                <div class="eyebrow"><span class="eyebrow-dot"></span> A cleaner city starts here</div>
                <h1>See the problem.<br><span>Be part of the solution.</span></h1>
                <p>Monitor Waste Points, Realize a Clean Pangkalpinang. Find, report, and follow the progress of waste collection in your neighborhood.</p>
                <div class="hero-actions">
                    <a href="#map-section" class="button button-primary">Explore the map <span aria-hidden="true">↗</span></a>
                    <button type="button" class="button button-light" id="hero-report">Report a waste point</button>
                </div>
                <div class="hero-note"><span class="pulse-dot"></span> Community-powered · Updated in real time</div>
            </div>
            <div class="hero-visual" aria-hidden="true">
                <div class="visual-card visual-card-back"><span class="visual-kicker">CLEANUP ACTIVITY</span><strong>Making progress, together</strong><div class="visual-progress"><span></span></div><small>Points cleared across the city</small></div>
                <div class="visual-card visual-card-front"><span class="mini-map-pin">⌖</span><div><strong>Pangkalpinang</strong><small>Our city, our responsibility</small></div><span class="visual-live">LIVE</span></div>
                <div class="hero-orbit orbit-one"></div><div class="hero-orbit orbit-two"></div>
            </div>
        </div>
    </section>

    <section class="dashboard-section" id="map-section">
        <div class="section-heading">
            <div><div class="section-overline">CITYWIDE OVERVIEW</div><h2>Waste points map</h2><p>Explore reported accumulation points and their cleanup status.</p></div>
            <div class="map-updated"><span class="status-online"></span> Live map data</div>
        </div>
        <div class="stats-grid" id="stats-grid" aria-live="polite">
            <article class="stat-card"><span class="stat-icon stat-icon-dark">⌖</span><div><span class="stat-label">Total points</span><strong id="stat-total">—</strong></div><span class="stat-caption">Citywide</span></article>
            <article class="stat-card"><span class="stat-icon stat-icon-red">!</span><div><span class="stat-label">Unhandled</span><strong id="stat-unhandled">—</strong></div><span class="stat-caption">Needs attention</span></article>
            <article class="stat-card"><span class="stat-icon stat-icon-amber">↻</span><div><span class="stat-label">In progress</span><strong id="stat-progress">—</strong></div><span class="stat-caption">Being collected</span></article>
            <article class="stat-card"><span class="stat-icon stat-icon-green">✓</span><div><span class="stat-label">Completed</span><strong id="stat-completed">—</strong></div><span class="stat-caption">Cleared points</span></article>
        </div>
        <div class="map-layout">
            <div class="map-panel">
                <div class="map-toolbar">
                    <div class="map-toolbar-title"><span class="map-toolbar-icon">⌖</span><div><strong>Accumulation points</strong><small>Pangkalpinang City, Bangka Belitung</small></div></div>
                    <div class="filters">
                        <label class="sr-only" for="filter-status">Filter by handling status</label>
                        <select id="filter-status"><option value="">All statuses</option><option value="belum_ditangani">Unhandled</option><option value="proses">In progress</option><option value="selesai">Completed</option></select>
                        <label class="sr-only" for="filter-type">Filter by waste type</label>
                        <select id="filter-type"><option value="">All waste types</option></select>
                    </div>
                </div>
                <div id="map" role="application" aria-label="Interactive waste accumulation map"></div>
                <div class="map-legend"><span><i class="legend-dot legend-red"></i> Unhandled</span><span><i class="legend-dot legend-amber"></i> In progress</span><span><i class="legend-dot legend-green"></i> Completed</span><span class="map-picker-hint" id="picker-hint">Click map to set report location</span></div>
            </div>
            <aside class="map-aside">
                <div class="aside-card welcome-card"><div class="aside-card-icon">✳</div><div class="section-overline">CITIZEN POWERED</div><h3>Every report<br>makes a difference.</h3><p>Spotted a waste buildup? Let your community and city team know so it can be taken care of.</p><button class="button button-primary button-full" id="aside-report">＋ &nbsp;Report a waste point</button><div class="aside-footnote">Have an account? <button type="button" id="aside-login">Sign in here</button></div></div>
                <div class="aside-card guide-card"><div class="section-overline">HOW IT WORKS</div><div class="guide-step"><span>01</span><div><strong>Pin the location</strong><small>Choose the exact point on our city map.</small></div></div><div class="guide-step"><span>02</span><div><strong>Share what you see</strong><small>Add the waste type and a short description.</small></div></div><div class="guide-step"><span>03</span><div><strong>Track the cleanup</strong><small>Follow status updates from our field team.</small></div></div></div>
            </aside>
        </div>
    </section>

    <section class="workflow-section hidden" id="workspace">
        <div class="section-heading"><div><div class="section-overline">YOUR WORKSPACE</div><h2 id="workspace-title">Dashboard</h2><p id="workspace-subtitle"></p></div><span class="role-badge" id="workspace-role"></span></div>
        <div id="workspace-content"></div>
    </section>

    <section class="report-section hidden" id="report-section">
        <div class="report-heading"><div><div class="section-overline">COMMUNITY REPORT</div><h2>Report a waste point</h2><p>Help us direct the cleanup team to the right place.</p></div><button type="button" class="icon-close" id="report-close" aria-label="Close report form">×</button></div>
        <form id="report-form" class="report-form">
            <div class="form-grid">
                <label class="field"><span>Location name</span><input name="location_name" maxlength="100" placeholder="e.g. Near Pasar Pagi" required></label>
                <label class="field"><span>Waste type</span><select name="type_id" id="report-type" required><option value="">Select a type</option></select></label>
                <label class="field field-wide"><span>Address / directions</span><input name="address" maxlength="2000" placeholder="Street, neighborhood, or a nearby landmark" required></label>
                <label class="field"><span>Estimated volume</span><div class="input-suffix"><input name="waste_volume" type="number" min="0.01" max="1000000" step="0.01" placeholder="e.g. 2.5" required><span>m³ / kg</span></div></label>
                <label class="field"><span>Report description</span><input name="report_description" maxlength="10000" placeholder="Describe the waste and access details" required></label>
                <div class="field field-wide"><span>Pin the location <b class="required-star">*</b></span><div class="coordinate-row"><span class="coordinate-readout" id="coordinate-readout">Click the map or use GPS to choose a point</span><button type="button" class="button button-outline button-small" id="gps-button">◎ Use my location</button></div><input type="hidden" name="latitude"><input type="hidden" name="longitude"></div>
            </div>
            <div class="form-footer"><span>Your report will be visible after submission and can be tracked in your account.</span><button class="button button-primary" type="submit">Submit report <span aria-hidden="true">→</span></button></div>
        </form>
    </section>
</main>

<footer class="site-footer"><a href="#" class="footer-brand">TitikBersih<span> · Pangkalpinang</span></a><span>Cleaner streets, stronger communities.</span><a href="#map-section">Back to map ↑</a></footer>

<div class="modal-backdrop hidden" id="login-modal" role="dialog" aria-modal="true" aria-labelledby="login-title">
    <div class="login-card"><button class="icon-close modal-close" type="button" id="login-close" aria-label="Close sign in">×</button><div class="login-brand-mark">⌖</div><div class="section-overline">WELCOME BACK</div><h2 id="login-title">Sign in to TitikBersih</h2><p>Access your reports, field tasks, or city dashboard.</p>
        <form id="login-form"><label class="field"><span>Phone number</span><input name="phone_number" autocomplete="username" placeholder="e.g. 081234567890" required></label><label class="field"><span>Password</span><input name="password" type="password" autocomplete="current-password" required></label><div class="login-error" id="login-error" role="alert"></div><button class="button button-primary button-full" type="submit">Sign in <span aria-hidden="true">→</span></button></form>
        <div class="login-help">Citizen account? Contact your local administrator to get access.</div>
    </div>
</div>
<div class="toast-region" id="toast-region" aria-live="polite"></div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="assets/js/app.js" defer></script>
</body>
</html>
