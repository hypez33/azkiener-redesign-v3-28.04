<?php
require_once __DIR__ . '/lib/appointment_utils.php';
require_once __DIR__ . '/lib/csrf.php';
$appointmentEnabled = appt_is_enabled();
$csrfToken = csrf_get_token();
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Kontaktieren Sie das Autozentrum Kiener in Ladenburg. Telefon, E-Mail, Adresse und Kontaktformular für Ihre Anfragen zu Gebrauchtwagen.">
  <meta name="keywords" content="Kontakt, Autozentrum Kiener, Gebrauchtwagen, Ladenburg, Telefon, E-Mail">
  
  <!-- Open Graph -->
  <meta property="og:title" content="Kontakt | Autozentrum Kiener">
  <meta property="og:description" content="Kontaktieren Sie uns für Fragen zu unseren Gebrauchtwagen oder vereinbaren Sie einen Termin.">
  <meta property="og:type" content="website">
  <meta property="og:url" content="https://azkiener.de/kontakt.php">
  <meta property="og:site_name" content="Autozentrum Kiener">
  
  <!-- Canonical -->
  <link rel="canonical" href="https://azkiener.de/kontakt.php">

  <title>Kontakt | Autozentrum Kiener - Ihr Gebrauchtwagenhändler in Ladenburg</title>

  <!-- Resource Hints für Performance -->
  <link rel="dns-prefetch" href="https://i.ibb.co">

  <!-- Preload kritischer Ressourcen -->
  <link rel="preload" href="/logoKLEINazkiener.png" as="image" type="image/png">
  <link rel="preload" href="/assets/css/tailwind.css" as="style">
  <link rel="preload" href="assets/css/style.css?v=11" as="style">

  <!-- Styles -->
  <link rel="stylesheet" href="/assets/css/tailwind.css">
  <link rel="stylesheet" href="assets/css/style.css?v=11">

  <!-- Favicon -->
  <link rel="icon" href="/favicon.ico" type="image/x-icon">
  <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon">
  <?php if ($appointmentEnabled): ?>
  <link rel="stylesheet" href="assets/css/appointments.css?v=2">
  <?php endif; ?>
  
  <style>
    /* Page-specific styles */
    .page-hero {
      background: linear-gradient(135deg, #1f2937 0%, #374151 100%);
      position: relative;
      overflow: hidden;
    }
    
    .page-hero::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: url("data:image/svg+xml,%3Csvg width='60' height='60' viewBox='0 0 60 60' xmlns='http://www.w3.org/2000/svg'%3E%3Cg fill='none' fill-rule='evenodd'%3E%3Cg fill='%23ed804d' fill-opacity='0.05'%3E%3Cpath d='M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E");
      opacity: 0.5;
    }
    
    .hero-content {
      position: relative;
      z-index: 1;
    }
    
    .breadcrumb {
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 0.875rem;
      color: rgba(255,255,255,0.7);
      margin-bottom: 1rem;
    }
    
    .breadcrumb a {
      color: rgba(255,255,255,0.7);
      text-decoration: none;
      transition: color 0.15s;
    }
    
    .breadcrumb a:hover {
      color: #fff;
    }
    
    /* Form styles */
    .form-card {
      background: #fff;
      border-radius: 16px;
      box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);
      overflow: hidden;
    }
    
    .form-header {
      background: linear-gradient(135deg, #ed804d 0%, #d4693a 100%);
      padding: 1.5rem 2rem;
    }
    
    .form-header h2 {
      color: #fff;
      font-size: 1.5rem;
      font-weight: 600;
      margin: 0;
    }
    
    .form-header p {
      color: rgba(255,255,255,0.85);
      font-size: 0.9375rem;
      margin-top: 0.25rem;
    }
    
    .form-body {
      padding: 2rem;
    }
    
    .form-group {
      margin-bottom: 1.5rem;
    }

    @media (max-width: 639px) {
      .form-group {
        margin-bottom: 0.75rem;
      }

      .form-body {
        padding: 1.5rem 1rem;
      }
    }

    .form-group label {
      display: block;
      font-size: 0.875rem;
      font-weight: 500;
      color: #374151;
      margin-bottom: 0.5rem;
    }
    
    .form-group label .required {
      color: #ef4444;
    }
    
    .form-input,
    .form-textarea,
    .form-select {
      width: 100%;
      padding: 0.875rem 1rem;
      font-size: 1rem;
      border: 2px solid #e5e7eb;
      border-radius: 10px;
      background: #fff;
      color: #1f2937;
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    
    .form-input:focus,
    .form-textarea:focus,
    .form-select:focus {
      outline: none;
      border-color: #ed804d;
      box-shadow: 0 0 0 3px rgba(237, 128, 77, 0.15);
    }
    
    .form-input::placeholder,
    .form-textarea::placeholder {
      color: #9ca3af;
    }
    
    .form-textarea {
      resize: vertical;
      min-height: 140px;
    }
    
    .form-row {
      display: grid;
      grid-template-columns: 1fr;
      gap: 0.75rem;
    }

    @media (min-width: 640px) {
      .form-row {
        grid-template-columns: 1fr 1fr;
        gap: 1.5rem;
      }
    }
    
    /* Checkbox */
    .form-checkbox {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
    }
    
    .form-checkbox input[type="checkbox"] {
      flex-shrink: 0;
      width: 20px;
      height: 20px;
      margin-top: 2px;
      accent-color: #ed804d;
      cursor: pointer;
    }
    
    .form-checkbox label {
      font-size: 0.875rem;
      color: #6b7280;
      cursor: pointer;
      margin-bottom: 0;
    }
    
    .form-checkbox a {
      color: #ed804d;
      text-decoration: underline;
    }
    
    /* Form actions with both buttons */
    .form-actions-row {
      display: flex;
      flex-direction: column;
      gap: 1rem;
      margin-top: 1.5rem;
    }
    
    @media (min-width: 480px) {
      .form-actions-row {
        flex-direction: row;
        align-items: center;
      }
    }
    
    .btn-submit {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      padding: 1rem 2rem;
      font-size: 1rem;
      font-weight: 600;
      color: #fff;
      background: linear-gradient(135deg, #ed804d 0%, #d4693a 100%);
      border: none;
      border-radius: 10px;
      cursor: pointer;
      transition: all 0.2s ease;
      box-shadow: 0 4px 14px rgba(237, 128, 77, 0.35);
    }
    
    .btn-submit:hover:not(:disabled) {
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(237, 128, 77, 0.45);
    }
    
    .btn-submit:disabled {
      opacity: 0.7;
      cursor: not-allowed;
    }
    
    /* Termin Button - prominent style */
    .btn-termin-link {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      padding: 1rem 1.5rem;
      font-size: 1rem;
      font-weight: 500;
      color: #ed804d;
      background: #fef3ee;
      border: 2px solid #ed804d;
      border-radius: 10px;
      text-decoration: none;
      transition: all 0.2s ease;
    }
    
    .btn-termin-link:hover {
      background: #ed804d;
      color: #fff;
    }
    
    .btn-termin-link svg {
      width: 20px;
      height: 20px;
    }
    
    /* Success/Error states */
    .form-status {
      display: none;
      align-items: flex-start;
      gap: 0.75rem;
      padding: 1rem 1.25rem;
      border-radius: 10px;
      margin-bottom: 1.5rem;
    }
    
    .form-status.error {
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: #b91c1c;
    }
    
    .form-status.success {
      background: #f0fdf4;
      border: 1px solid #bbf7d0;
      color: #15803d;
    }
    
    /* Map */
    .map-card {
      background: #fff;
      border-radius: 16px;
      box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);
      overflow: hidden;
    }
    
    .map-container {
      height: 300px;
    }
    
    .map-container iframe {
      width: 100%;
      height: 100%;
      border: 0;
    }
    
    .map-info {
      padding: 1.5rem;
      display: flex;
      flex-wrap: wrap;
      gap: 1.5rem;
      justify-content: space-between;
    }
    
    .map-info-item {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
    }
    
    .map-info-icon {
      flex-shrink: 0;
      width: 40px;
      height: 40px;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #fef3ee;
      border-radius: 10px;
      color: #ed804d;
    }
    
    .map-info-text h4 {
      font-size: 0.8125rem;
      font-weight: 600;
      color: #6b7280;
      text-transform: uppercase;
      letter-spacing: 0.05em;
      margin-bottom: 0.25rem;
    }
    
    .map-info-text p {
      font-size: 0.9375rem;
      color: #1f2937;
      margin: 0;
    }
    
    .map-info-text a {
      color: #ed804d;
      text-decoration: none;
    }
    
    .map-info-text a:hover {
      text-decoration: underline;
    }
    
    /* Hours table */
    .hours-table {
      width: 100%;
      font-size: 0.9375rem;
    }
    
    .hours-table tr {
      display: flex;
      justify-content: space-between;
      padding: 0.25rem 0;
    }
    
    .hours-day {
      color: #6b7280;
    }
    
    .hours-time {
      color: #1f2937;
      font-weight: 500;
    }
    
    .hours-closed {
      color: #9ca3af;
    }
    
    /* Honeypot */
    .hp-field {
      position: absolute;
      left: -9999px;
      opacity: 0;
      height: 0;
      width: 0;
      overflow: hidden;
    }
    
    /* Spinner */
    .spinner-small {
      display: inline-block;
      width: 16px;
      height: 16px;
      border: 2px solid rgba(255,255,255,0.3);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin 0.8s linear infinite;
      vertical-align: middle;
      margin-right: 0.5rem;
    }
    
    @keyframes spin {
      to { transform: rotate(360deg); }
    }
    
    /* Termin CTA Banner */
    .termin-banner {
      background: linear-gradient(135deg, #1f2937 0%, #374151 100%);
      border-radius: 16px;
      padding: 2rem;
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
      gap: 1.5rem;
      margin-top: 3rem;
    }
    
    @media (min-width: 768px) {
      .termin-banner {
        flex-direction: row;
        text-align: left;
        justify-content: space-between;
      }
    }
    
    .termin-banner-content h3 {
      color: #fff;
      font-size: 1.5rem;
      font-weight: 600;
      margin-bottom: 0.5rem;
    }
    
    .termin-banner-content p {
      color: rgba(255,255,255,0.7);
      font-size: 1rem;
    }
    
    .termin-banner .btn-termin-big {
      display: inline-flex;
      align-items: center;
      gap: 0.75rem;
      padding: 1rem 2rem;
      font-size: 1.125rem;
      font-weight: 600;
      color: #1f2937;
      background: #fff;
      border-radius: 10px;
      text-decoration: none;
      transition: all 0.2s ease;
      flex-shrink: 0;
    }
    
    .termin-banner .btn-termin-big:hover {
      background: #fef3ee;
      transform: translateY(-2px);
    }
  </style>
</head>
<body class="min-h-screen bg-white text-gray-900 antialiased">
  <a href="#main" class="skip-link">Zum Inhalt springen</a>
  <a href="#kontakt" class="skip-link">Zur Kontaktsektion springen</a>

  <!-- Header / Top-Bar -->
  <header class="header-modern sticky top-0 z-40">
    <div class="mx-auto max-w-7xl px-4 py-3 flex items-center justify-between">
      <a href="index.html" class="flex items-center gap-3 reveal" data-reveal="up" data-reveal-delay="50" aria-label="Zur Startseite" title="Zur Startseite">
        <img src="/logoKLEINazkiener.png" alt="F.A.M. Autohaus Kiener Logo" class="header-logo">
        <div class="leading-tight">
          <div class="text-lg font-semibold">Autozentrum Kiener</div>
          <div class="text-xs text-gray-500">Der Gebrauchtwagen-Spezialist in Ladenburg</div>
        </div>
      </a>
      <nav class="hidden md:flex items-center gap-6 text-sm" aria-label="Hauptnavigation">
        <a class="nav-link reveal" data-reveal="down" href="fahrzeuge.html"><span aria-hidden="true"></span> Fahrzeuge</a>
        <a class="nav-link reveal" data-reveal="down" data-reveal-delay="60" href="index.html#services"><span aria-hidden="true"></span> Service</a>
        <a class="nav-link reveal" data-reveal="down" data-reveal-delay="120" href="index.html#finanzierung"><span aria-hidden="true"></span> Finanzierung</a>
        <a class="nav-link reveal" data-reveal="down" data-reveal-delay="180" href="index.html#ueber"><span aria-hidden="true"></span> Über uns</a>
        <a class="btn-outline reveal" data-reveal="down" data-reveal-delay="240" href="kontakt.php">Kontakt</a>
      </nav>
      <button class="md:hidden inline-flex items-center justify-center gap-2 px-4 py-2 rounded-lg border border-gray-200 text-sm font-medium text-gray-700 bg-white shadow-sm hover:border-gray-300 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-[#ed804d]" aria-label="Menü öffnen" aria-controls="mobileMenu" aria-expanded="false" id="mobileMenuBtn">
        <span class="sr-only">Menü</span>
        <span class="hamburger" aria-hidden="true">
          <span></span>
          <span></span>
          <span></span>
        </span>
      </button>
    </div>
    <!-- mobiles Menü: animiertes Panel -->
    <div id="mobileMenu" class="md:hidden menu-panel border-t bg-white" role="dialog" aria-modal="true">
      <nav class="mx-auto max-w-7xl px-4 py-3 grid gap-3 text-sm" aria-label="Mobile Navigation">
        <a class="py-1" href="fahrzeuge.html">Fahrzeuge</a>
        <a class="py-1" href="index.html#services">Service</a>
        <a class="py-1" href="index.html#finanzierung">Finanzierung</a>
        <a class="py-1" href="index.html#ueber">Über uns</a>
        <a class="py-1 font-medium" href="kontakt.php">Kontakt</a>
      </nav>
    </div>
  </header>
  
  <!-- Hero Section -->
  <section class="page-hero py-3 md:py-4">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 hero-content">
      <!-- Breadcrumb -->
      <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="index.html">Startseite</a>
        <span class="text-gray-400">›</span>
        <span class="text-white">Kontakt</span>
      </nav>

      <h1 class="text-2xl md:text-3xl font-bold text-white mb-2">Kontaktieren Sie uns</h1>
      <p class="text-base text-gray-300 max-w-2xl">
        Haben Sie Fragen zu unseren Fahrzeugen oder möchten Sie einen Termin vereinbaren?
        Wir sind gerne für Sie da!
      </p>
    </div>
  </section>
  
  <!-- Main Content -->
  <main id="main" class="flex-grow py-6 md:py-10">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      
      <!-- Form and Map Grid -->
      <div class="grid lg:grid-cols-2 gap-8">
        
        <!-- Contact Form -->
        <div class="form-card">
          <div class="form-header">
            <h2>Nachricht senden</h2>
            <p>Füllen Sie das Formular aus und wir melden uns bei Ihnen.</p>
          </div>
          <div class="form-body">
            
            <div id="formStatus" class="form-status"></div>
            
            <form id="contactForm" action="api/contact.php" method="post" novalidate>
              <!-- CSRF Token -->
              <input type="hidden" name="csrf_token" id="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

              <!-- Honeypot -->
              <div class="hp-field" aria-hidden="true">
                <label for="hp_website">Website</label>
                <input type="text" id="hp_website" name="website" tabindex="-1" autocomplete="off">
              </div>
              <input type="hidden" id="contact_vehicle_id" name="vehicle_id" value="">
              
              <div class="form-row">
                <div class="form-group">
                  <label for="contact_name">Name <span class="required">*</span></label>
                  <input type="text" 
                         id="contact_name" 
                         name="name" 
                         class="form-input" 
                         placeholder="Max Mustermann"
                         required
                         autocomplete="name">
                </div>
                
                <div class="form-group">
                  <label for="contact_email">E-Mail <span class="required">*</span></label>
                  <input type="email" 
                         id="contact_email" 
                         name="email" 
                         class="form-input" 
                         placeholder="max@beispiel.de"
                         required
                         autocomplete="email">
                </div>
              </div>
              
              <div class="form-row">
                <div class="form-group">
                  <label for="contact_phone">Telefon</label>
                  <input type="tel" 
                         id="contact_phone" 
                         name="phone" 
                         class="form-input" 
                         placeholder="0123 456789"
                         autocomplete="tel">
                </div>
                
                <div class="form-group">
                  <label for="contact_subject">Betreff</label>
                  <select id="contact_subject" name="subject" class="form-select">
                    <option value="">Bitte wählen...</option>
                    <option value="anfrage">Allgemeine Anfrage</option>
                    <option value="fahrzeug">Frage zu einem Fahrzeug</option>
                    <option value="finanzierung">Finanzierungsanfrage</option>
                    <option value="ankauf">Fahrzeug verkaufen</option>
                    <option value="sonstiges">Sonstiges</option>
                  </select>
                </div>
              </div>
              
              <div class="form-group">
                <label for="contact_message">Ihre Nachricht <span class="required">*</span></label>
                <textarea id="contact_message" 
                          name="message" 
                          class="form-textarea" 
                          placeholder="Wie können wir Ihnen helfen?"
                          required></textarea>
              </div>
              
              <div class="form-group">
                <div class="form-checkbox">
                  <input type="checkbox" id="contact_privacy" name="privacy" required>
                  <label for="contact_privacy">
                    Ich habe die <a href="datenschutz.html" target="_blank">Datenschutzerklärung</a> gelesen und stimme der Verarbeitung meiner Daten zu. <span class="required">*</span>
                  </label>
                </div>
              </div>

              <!-- Anti-Spam CAPTCHA -->
              <div class="form-group">
                <label for="contact_captcha">
                  Sicherheitsfrage: Was ist <span id="captcha_num1">0</span> + <span id="captcha_num2">0</span>? <span class="required">*</span>
                </label>
                <input type="number"
                       id="contact_captcha"
                       name="captcha_answer"
                       class="form-input"
                       placeholder="Ergebnis eingeben"
                       required
                       min="0"
                       max="20"
                       autocomplete="off"
                       style="max-width: 150px;">
                <input type="hidden" id="captcha_num1_hidden" name="captcha_num1" value="0">
                <input type="hidden" id="captcha_num2_hidden" name="captcha_num2" value="0">
              </div>

              <!-- Action Buttons - Absenden + Termin -->
              <div class="form-actions-row">
                <button type="submit" class="btn-submit" id="submitBtn">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <line x1="22" y1="2" x2="11" y2="13"/>
                    <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                  </svg>
                  Nachricht absenden
                </button>
                
                <!-- TERMIN BUTTON -->
                <?php if ($appointmentEnabled): ?>
                <a href="termin.php" class="btn-termin-link">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                  </svg>
                  Termin buchen
                </a>
                <?php endif; ?>
              </div>
              
            </form>
          </div>
        </div>
        
        <!-- Map and Info -->
        <div>
          <div class="map-card">
            <div class="map-container" data-consent-placeholder="marketing">
              <div style="padding:1.25rem; text-align:center; color:#374151; font-size:0.95rem;">
                Diese Karte wird erst geladen, wenn die Cookies akzeptiert wurden.
                <button type="button" data-consent-action="accept-marketing" class="btn-outline mt-3">Cookies erlauben um Karte einzublenden</button>
              </div>
            </div>
            <div class="map-container">
              <iframe 
                title="Standort Autozentrum Kiener"
                loading="lazy"
                referrerpolicy="no-referrer-when-downgrade"
                allowfullscreen
                data-consent="marketing"
                data-src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d2596.5!2d8.61!3d49.47!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x4797c8c9a3d58b9d%3A0x422d4f6c7a9f5e8a!2sWallstadter%20Str.%2049%2C%2068526%20Ladenburg!5e0!3m2!1sde!2sde!4v1700000000000"
                style="width:100%; height:100%; border:0; display:none;">
              </iframe>
            </div>
            <div class="map-info">
              <div class="map-info-item">
                <div class="map-info-icon">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                    <circle cx="12" cy="10" r="3"/>
                  </svg>
                </div>
                <div class="map-info-text">
                  <h4>Adresse</h4>
                  <p>Wallstadter Str. 49/1<br>68526 Ladenburg</p>
                </div>
              </div>
              <div class="map-info-item">
                <div class="map-info-icon">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="12" cy="12" r="10"/>
                    <polyline points="12 6 12 12 16 14"/>
                  </svg>
                </div>
                <div class="map-info-text">
                  <h4>Öffnungszeiten</h4>
                  <table class="hours-table">
                    <tr><td class="hours-day">Mo - Fr</td><td class="hours-time">09:00 - 18:00</td></tr>
                    <tr><td class="hours-day">Samstag</td><td class="hours-time">09:00 - 13:00</td></tr>
                    <tr><td class="hours-day">Sonntag</td><td class="hours-closed">Geschlossen</td></tr>
                  </table>
                </div>
              </div>
            </div>
          </div>
          
          <!-- Route Button -->
          <div class="mt-4">
            <a href="https://www.google.com/maps/dir/?api=1&destination=Wallstadter+Stra%C3%9Fe+49%2F1%2C+68526+Ladenburg" 
               target="_blank"
               class="flex items-center justify-center gap-2 w-full py-3 px-4 bg-white border-2 border-gray-200 rounded-xl text-gray-700 font-medium hover:border-ak-orange hover:text-ak-orange transition-colors">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polygon points="3 11 22 2 13 21 11 13 3 11"/>
              </svg>
              Route planen
            </a>
          </div>
        </div>
      </div>
      
      <!-- Termin CTA Banner -->
      <?php if ($appointmentEnabled): ?>
      <div class="termin-banner">
        <div class="termin-banner-content">
          <h3><img src="assets/auto.png" alt="" class="inline-icon mr-2 align-middle">Probefahrt gefällig?</h3>
          <p>Buchen Sie online einen Termin für Probefahrt, Beratung oder Besichtigung.</p>
        </div>
        <a href="termin.php" class="btn-termin-big">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
            <line x1="16" y1="2" x2="16" y2="6"/>
            <line x1="8" y1="2" x2="8" y2="6"/>
            <line x1="3" y1="10" x2="21" y2="10"/>
            <path d="M9 16l2 2 4-4"/>
          </svg>
          Jetzt Termin buchen
        </a>
      </div>
      <?php endif; ?>
      
    </div>
  </main>
  
  <!-- Footer -->
  <footer class="bg-gray-900 text-gray-400 py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex flex-col md:flex-row items-center justify-between gap-4">
        <div class="text-center md:text-left">
          <p class="text-white font-semibold">Autozentrum Kiener</p>
          <p class="text-sm">Wallstadter Straße 49/1, 68526 Ladenburg</p>
        </div>
        <div class="flex gap-6 text-sm">
          <a href="impressum.html" class="hover:text-white transition-colors">Impressum</a>
          <a href="datenschutz.html" class="hover:text-white transition-colors">Datenschutz</a>
          <?php if ($appointmentEnabled): ?>
          <a href="termin.php" class="hover:text-white transition-colors">Termin buchen</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="mt-6 pt-6 border-t border-gray-800 text-center text-sm">
        <p>&copy; 2025 Autozentrum Kiener. Alle Rechte vorbehalten.</p>
      </div>
    </div>
  </footer>
  
  <!-- Scripts -->
  <script src="assets/js/vendor/gsap.min.js"></script>
  <script src="assets/js/vendor/ScrollTrigger.min.js"></script>
  <script src="assets/js/vendor/lenis.min.js"></script>
  <script src="assets/js/main.js?v=14"></script>

  <!-- Service Worker Registration -->
  <script>
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
      });
    }
  </script>

  <script>
    // Contact form handling
    const contactForm = document.getElementById('contactForm');
    const formStatus = document.getElementById('formStatus');
    const submitBtn = document.getElementById('submitBtn');

    // CAPTCHA: Generate random numbers on page load
    function generateCaptcha() {
      const num1 = Math.floor(Math.random() * 10) + 1; // 1-10
      const num2 = Math.floor(Math.random() * 10) + 1; // 1-10
      document.getElementById('captcha_num1').textContent = num1;
      document.getElementById('captcha_num2').textContent = num2;
      document.getElementById('captcha_num1_hidden').value = num1;
      document.getElementById('captcha_num2_hidden').value = num2;
      // Clear previous answer
      const captchaInput = document.getElementById('contact_captcha');
      if (captchaInput) captchaInput.value = '';
    }

    // Generate CAPTCHA on page load
    generateCaptcha();

    // Prefill message from URL params (fahrzeug/titel)
    const contactParams = new URLSearchParams(window.location.search);
    const paramFahrzeug = contactParams.get('fahrzeug');
    const paramTitel = contactParams.get('titel');
    if (paramFahrzeug) {
      const messageField = document.getElementById('contact_message');
      const vehField = document.getElementById('contact_vehicle_id');
      if (vehField) vehField.value = paramFahrzeug;
      if (messageField && !messageField.value) {
        messageField.value = `Anfrage zu Fahrzeug: ${paramTitel || paramFahrzeug}\n\n`;
      }
    }
    
    if (contactForm) {
      contactForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        
        // Get form data
        const formData = new FormData(contactForm);
        const data = Object.fromEntries(formData.entries());
        
        // Honeypot check
        if (data.website) {
          showStatus('success', 'Vielen Dank für Ihre Nachricht!');
          contactForm.reset();
          return;
        }
        
        // Validation
        if (!data.name || data.name.length < 2) {
          showStatus('error', 'Bitte geben Sie Ihren Namen ein.');
          return;
        }
        
        if (!data.email || !isValidEmail(data.email)) {
          showStatus('error', 'Bitte geben Sie eine gültige E-Mail-Adresse ein.');
          return;
        }
        
        if (!data.message || data.message.length < 10) {
          showStatus('error', 'Bitte geben Sie eine Nachricht ein (min. 10 Zeichen).');
          return;
        }
        
        if (!data.privacy) {
          showStatus('error', 'Bitte akzeptieren Sie die Datenschutzerklärung.');
          return;
        }

        // CAPTCHA validation
        const captchaAnswer = parseInt(data.captcha_answer) || 0;
        const captchaNum1 = parseInt(data.captcha_num1) || 0;
        const captchaNum2 = parseInt(data.captcha_num2) || 0;
        const captchaExpected = captchaNum1 + captchaNum2;

        if (captchaAnswer !== captchaExpected) {
          showStatus('error', 'Die Sicherheitsfrage wurde falsch beantwortet. Bitte versuchen Sie es erneut.');
          generateCaptcha(); // Generate new CAPTCHA
          return;
        }

        // Submit
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-small"></span> Wird gesendet...';
        
        try {
          const response = await fetch('api/contact.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(data)
          });
          
          const result = await response.json();
          
          if (result.ok) {
            showStatus('success', 'Vielen Dank! Ihre Nachricht wurde erfolgreich gesendet. Wir melden uns schnellstmöglich bei Ihnen.');
            contactForm.reset();
            generateCaptcha(); // Generate new CAPTCHA after successful submit
          } else {
            if (result.errors && result.errors.captcha) {
              showStatus('error', result.errors.captcha + ' Bitte versuchen Sie es erneut.');
              generateCaptcha(); // Generate new CAPTCHA on error
            } else {
              showStatus('error', result.error || 'Ein Fehler ist aufgetreten. Bitte versuchen Sie es später erneut.');
            }
          }
        } catch (err) {
          console.error('Contact form error:', err);
          showStatus('error', 'Netzwerkfehler. Bitte versuchen Sie es später erneut.');
        } finally {
          submitBtn.disabled = false;
          submitBtn.innerHTML = `
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <line x1="22" y1="2" x2="11" y2="13"/>
              <polygon points="22 2 15 22 11 13 2 9 22 2"/>
            </svg>
            Nachricht absenden
          `;
        }
      });
    }
    
    function showStatus(type, message) {
      if (!formStatus) return;
      formStatus.className = 'form-status ' + type;
      formStatus.innerHTML = `
        <span style="font-size:1.25rem;">${type === 'error' ? '⚠️' : '✅'}</span>
        <span>${message}</span>
      `;
      formStatus.style.display = 'flex';
      formStatus.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    
    function isValidEmail(email) {
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    }
  </script>
  
</body>
</html>
