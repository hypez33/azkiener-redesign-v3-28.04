<?php
/**
 * Appointment Booking Page
 */

require_once __DIR__ . '/lib/appointment_utils.php';

// Check if appointment system is enabled
$appointmentEnabled = appt_is_enabled();

// If disabled, show unavailable message
if (!$appointmentEnabled) {
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex">
  <title>Terminbuchung nicht verfügbar | Autozentrum Kiener</title>
  <link rel="stylesheet" href="/assets/css/tailwind.css">
  <link rel="stylesheet" href="assets/css/style.css?v=11">
</head>
<body class="min-h-screen bg-gray-50 flex items-center justify-center px-4">
  <div class="max-w-2xl w-full">
    <div class="bg-white rounded-lg shadow-xl p-8 md:p-12 text-center">
      <div class="w-20 h-20 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-6">
        <svg class="w-10 h-10 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <rect x="3" y="4" width="18" height="18" rx="2" ry="2" stroke-width="2"/>
          <line x1="16" y1="2" x2="16" y2="6" stroke-width="2"/>
          <line x1="8" y1="2" x2="8" y2="6" stroke-width="2"/>
          <line x1="3" y1="10" x2="21" y2="10" stroke-width="2"/>
        </svg>
      </div>

      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-4">
        Terminbuchung derzeit nicht verfügbar
      </h1>

      <p class="text-gray-600 mb-8 text-lg">
        Unser Online-Terminbuchungssystem ist aktuell nicht verfügbar.
        Bitte kontaktieren Sie uns direkt für eine Terminvereinbarung.
      </p>

      <div class="grid md:grid-cols-2 gap-4 mb-8">
        <div class="bg-gray-50 rounded-lg p-6">
          <div class="text-gray-500 text-sm mb-2">Telefon</div>
          <a href="tel:+4962039302450" class="text-lg font-semibold text-orange-500 hover:text-orange-600">
            06203 - 9 30 24 50
          </a>
        </div>
        <div class="bg-gray-50 rounded-lg p-6">
          <div class="text-gray-500 text-sm mb-2">E-Mail</div>
          <a href="mailto:azkiener@gmx.de" class="text-lg font-semibold text-orange-500 hover:text-orange-600">
            azkiener@gmx.de
          </a>
        </div>
      </div>

      <div class="flex gap-4 justify-center">
        <a href="index.html" class="inline-flex items-center px-6 py-3 bg-gray-200 text-gray-700 rounded-lg hover:bg-gray-300">
          Zur Startseite
        </a>
        <a href="kontakt.php" class="inline-flex items-center px-6 py-3 bg-orange-500 text-white rounded-lg hover:bg-orange-600">
          Kontaktformular
        </a>
      </div>
    </div>
  </div>
</body>
</html>
<?php
    exit;
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Buchen Sie online einen Termin für Probefahrt, Beratung oder Fahrzeugbesichtigung beim Autozentrum Kiener in Ladenburg.">
  <meta name="keywords" content="Termin buchen, Probefahrt, Beratung, Gebrauchtwagen, Ladenburg, Autozentrum Kiener">
  
  <!-- Open Graph -->
  <meta property="og:title" content="Termin buchen | Autozentrum Kiener">
  <meta property="og:description" content="Vereinbaren Sie online einen Termin für Probefahrt, Beratung oder Fahrzeugbesichtigung.">
  <meta property="og:type" content="website">
  <meta property="og:url" content="https://azkiener.de/termin.php">
  <meta property="og:site_name" content="Autozentrum Kiener">
  
  <!-- Canonical -->
  <link rel="canonical" href="https://azkiener.de/termin.php">
  
  <!-- Favicon -->
  <link rel="icon" href="/favicon.ico" type="image/x-icon">
  <link rel="shortcut icon" href="/favicon.ico" type="image/x-icon">
  
  <title>Termin buchen | Autozentrum Kiener - Ihr Gebrauchtwagenhändler in Ladenburg</title>
  
  <!-- Styles -->
  <link rel="stylesheet" href="/assets/css/tailwind.css">
  <link rel="stylesheet" href="assets/css/style.css?v=11">
  <link rel="stylesheet" href="assets/css/appointments.css?v=2">

  <!-- Config (not needed anymore with compiled CSS) -->
  <script>
    // tailwind.config moved to tailwind.config.js
    const _config = {
      theme: {
        extend: {
          colors: {
            'ak-orange': '#ed804d',
            'ak-orange-dark': '#d4693a',
          }
        }
      }
    }
  </script>
  
  <style>
    /* Additional page-specific styles */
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
    
    .breadcrumb span {
      color: rgba(255,255,255,0.5);
    }
    
    /* Location card */
    .location-card {
      background: #fff;
      border-radius: 12px;
      box-shadow: 0 4px 6px -1px rgb(0 0 0 / 0.1);
      overflow: hidden;
    }
    
    .location-map {
      height: 200px;
      background: #e5e7eb;
    }
    
    .location-map iframe {
      width: 100%;
      height: 100%;
      border: 0;
    }
    
    .location-info {
      padding: 1.5rem;
    }
    
    .location-info h3 {
      font-size: 1.125rem;
      font-weight: 600;
      color: #1f2937;
      margin-bottom: 1rem;
    }
    
    .location-detail {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
      margin-bottom: 0.75rem;
      font-size: 0.875rem;
      color: #4b5563;
    }
    
    .location-detail svg {
      flex-shrink: 0;
      color: #ed804d;
      margin-top: 2px;
    }
    
    .hours-grid {
      display: grid;
      grid-template-columns: auto 1fr;
      gap: 0.25rem 1rem;
      font-size: 0.875rem;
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
  </style>
</head>
<body class="bg-gray-50 min-h-screen flex flex-col">
  
  <!-- Header -->
  <header class="bg-white shadow-sm sticky top-0 z-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      <div class="flex items-center justify-between h-16">
        <!-- Logo -->
        <a href="index.html" class="flex items-center gap-3">
          <img src="assets/images/logo.png" alt="Autozentrum Kiener" class="h-10 w-auto" onerror="this.style.display='none'">
          <span class="text-xl font-bold text-gray-900">Autozentrum Kiener</span>
        </a>
        
        <!-- Navigation -->
        <nav class="hidden md:flex items-center gap-6">
          <a href="index.html" class="text-gray-600 hover:text-ak-orange transition-colors">Startseite</a>
          <a href="fahrzeuge.html" class="text-gray-600 hover:text-ak-orange transition-colors">Fahrzeuge</a>
          <a href="kontakt.php" class="text-gray-600 hover:text-ak-orange transition-colors">Kontakt</a>
          <a href="termin.php" class="text-ak-orange font-semibold">Termin buchen</a>
        </nav>
        
        <!-- Mobile Menu Button -->
        <button type="button" class="md:hidden p-2 text-gray-600" id="mobileMenuBtn" aria-label="Menü öffnen">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <line x1="3" y1="12" x2="21" y2="12"/>
            <line x1="3" y1="6" x2="21" y2="6"/>
            <line x1="3" y1="18" x2="21" y2="18"/>
          </svg>
        </button>
      </div>
    </div>
    
    <!-- Mobile Menu -->
    <div class="md:hidden hidden" id="mobileMenu">
      <div class="px-4 py-3 space-y-2 bg-gray-50 border-t">
        <a href="index.html" class="block py-2 text-gray-600">Startseite</a>
        <a href="fahrzeuge.html" class="block py-2 text-gray-600">Fahrzeuge</a>
        <a href="kontakt.php" class="block py-2 text-gray-600">Kontakt</a>
        <a href="termin.php" class="block py-2 text-ak-orange font-semibold">Termin buchen</a>
      </div>
    </div>
  </header>
  
  <!-- Hero Section -->
  <section class="page-hero py-12 md:py-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 hero-content">
      <!-- Breadcrumb -->
      <nav class="breadcrumb" aria-label="Breadcrumb">
        <a href="index.html">Startseite</a>
        <span>›</span>
        <span class="text-white">Termin buchen</span>
      </nav>
      
      <h1 class="text-3xl md:text-4xl font-bold text-white mb-3">Termin online buchen</h1>
      <p class="text-lg text-gray-300 max-w-2xl">
        Vereinbaren Sie bequem online einen Termin für eine Probefahrt, Beratung oder Fahrzeugbesichtigung. 
        Wir freuen uns auf Ihren Besuch!
      </p>
    </div>
  </section>
  
  <!-- Main Content -->
  <main class="flex-grow py-8 md:py-12">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
      
      <div id="appointmentContainer">
        <!-- Appointment Type Selection -->
        <div class="appointment-types mb-8">
          <h3 class="text-lg font-semibold text-gray-800 mb-4">1. Wählen Sie einen Termintyp</h3>
          <div id="appointmentTypes">
            <!-- Populated by JavaScript -->
          </div>
        </div>
        
        <div class="appointment-grid">
          <!-- Left Column: Calendar & Slots -->
          <div>
            <div class="calendar-card">
              <div class="calendar-card-header">
                <h2>
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                  </svg>
                  2. Datum auswählen
                </h2>
              </div>
              <div class="calendar-card-body">
                <div id="appointmentCalendar">
                  <!-- Calendar rendered by JavaScript -->
                </div>
                
                <div id="appointmentSlots">
                  <div class="slots-empty" style="padding-top: 1rem;">
                    <p class="text-gray-500">Bitte wählen Sie zuerst ein Datum aus dem Kalender.</p>
                  </div>
                </div>
              </div>
            </div>
            
            <!-- Location Info (Desktop) -->
            <div class="location-card mt-6 hidden lg:block">
              <div class="location-map">
                <iframe 
                  src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d2596.123456789!2d8.612345678!3d49.456789012!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0x0!2zNDnCsDI3JzI0LjQiTiA4wrAzNic0NC4wIkU!5e0!3m2!1sde!2sde!4v1234567890"
                  loading="lazy"
                  referrerpolicy="no-referrer-when-downgrade"
                  title="Standort Autozentrum Kiener">
                </iframe>
              </div>
              <div class="location-info">
                <h3>So finden Sie uns</h3>
                <div class="location-detail">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                    <circle cx="12" cy="10" r="3"/>
                  </svg>
                  <div>
                    <strong>Autozentrum Kiener</strong><br>
                    Wallstadter Straße 49/1<br>
                    68526 Ladenburg
                  </div>
                </div>
                <div class="location-detail">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                  </svg>
                  <a href="tel:+4962039302450" class="text-ak-orange hover:underline">06203 - 9 30 24 50</a>
                </div>
              </div>
            </div>
          </div>
          
          <!-- Right Column: Form -->
          <div>
            <div class="form-card">
              <div class="form-card-header">
                <h2>
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                    <circle cx="12" cy="7" r="4"/>
                  </svg>
                  3. Ihre Kontaktdaten
                </h2>
              </div>
              <div class="form-card-body">
                <div id="appointmentFormSection">
                  
                  <div id="appointmentStatus"></div>
                  
                  <div id="bookingSummary"></div>
                  
                  <form id="appointmentForm" novalidate>
                    <!-- Hidden fields -->
                    <input type="hidden" id="selectedDate" name="date">
                    <input type="hidden" id="selectedTime" name="time">
                    
                    <!-- Honeypot fields (anti-spam) -->
                    <div class="hp-field" aria-hidden="true">
                      <label for="website">Website</label>
                      <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
                    </div>
                    <div class="hp-field" aria-hidden="true">
                      <label for="url">URL</label>
                      <input type="text" id="url" name="url" tabindex="-1" autocomplete="off">
                    </div>
                    
                    <div class="form-row">
                      <div class="form-group">
                        <label for="name">Name <span class="required">*</span></label>
                        <input type="text" 
                               id="name" 
                               name="name" 
                               class="form-input" 
                               placeholder="Max Mustermann"
                               required
                               autocomplete="name">
                      </div>
                      
                      <div class="form-group">
                        <label for="email">E-Mail <span class="required">*</span></label>
                        <input type="email" 
                               id="email" 
                               name="email" 
                               class="form-input" 
                               placeholder="max@beispiel.de"
                               required
                               autocomplete="email">
                      </div>
                    </div>
                    
                    <div class="form-row">
                      <div class="form-group">
                        <label for="phone">Telefon</label>
                        <input type="tel" 
                               id="phone" 
                               name="phone" 
                               class="form-input" 
                               placeholder="0123 456789"
                               autocomplete="tel">
                      </div>
                      
                      <div class="form-group">
                        <label for="vehicleId">Fahrzeug-ID <span class="text-gray-400">(optional)</span></label>
                        <input type="text" 
                               id="vehicleId" 
                               name="vehicle_id" 
                               class="form-input" 
                               placeholder="z.B. aus der Fahrzeugliste">
                      </div>
                    </div>
                    
                    <div class="form-group">
                      <label for="message">Nachricht <span class="text-gray-400">(optional)</span></label>
                      <textarea id="message" 
                                name="message" 
                                class="form-textarea" 
                                placeholder="Haben Sie besondere Wünsche oder Fragen?"
                                rows="3"></textarea>
                    </div>
                    
                    <div class="form-group">
                      <div class="form-checkbox">
                        <input type="checkbox" id="privacy" name="privacy" required>
                        <label for="privacy">
                          Ich habe die <a href="datenschutz.html" target="_blank">Datenschutzerklärung</a> gelesen und 
                          stimme der Verarbeitung meiner Daten zur Terminvereinbarung zu. <span class="required">*</span>
                        </label>
                      </div>
                    </div>
                    
                    <div class="form-actions">
                      <button type="submit" class="btn-submit">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                          <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                          <polyline points="22 4 12 14.01 9 11.01"/>
                        </svg>
                        Termin verbindlich buchen
                      </button>
                    </div>
                    
                  </form>
                </div>
              </div>
            </div>
            
            <!-- Contact Alternative -->
            <div class="bg-white rounded-xl shadow-sm p-6 mt-6">
              <h3 class="font-semibold text-gray-800 mb-3">Lieber persönlich?</h3>
              <p class="text-gray-600 text-sm mb-4">
                Sie können uns auch direkt kontaktieren – wir sind gerne für Sie da!
              </p>
              <div class="space-y-2">
                <a href="tel:+4962039302450" class="flex items-center gap-2 text-ak-orange hover:underline">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                  </svg>
                  06203 - 9 30 24 50
                </a>
                <a href="mailto:azkiener@gmx.de" class="flex items-center gap-2 text-ak-orange hover:underline">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/>
                    <polyline points="22,6 12,13 2,6"/>
                  </svg>
                  azkiener@gmx.de
                </a>
              </div>
            </div>
            
            <!-- Opening Hours (Mobile) -->
            <div class="bg-white rounded-xl shadow-sm p-6 mt-6 lg:hidden">
              <h3 class="font-semibold text-gray-800 mb-3">🕐 Öffnungszeiten</h3>
              <div class="hours-grid">
                <span class="hours-day">Mo - Fr</span>
                <span class="hours-time">09:00 - 18:00</span>
                <span class="hours-day">Samstag</span>
                <span class="hours-time">09:00 - 13:00</span>
                <span class="hours-day">Sonntag</span>
                <span class="hours-closed">Geschlossen</span>
              </div>
            </div>
          </div>
        </div>
      </div>
      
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
          <a href="kontakt.php" class="hover:text-white transition-colors">Kontakt</a>
        </div>
      </div>
      <div class="mt-6 pt-6 border-t border-gray-800 text-center text-sm">
        <p>&copy; 2025 Autozentrum Kiener. Alle Rechte vorbehalten.</p>
      </div>
    </div>
  </footer>
  
  <!-- Scripts -->
  <script src="assets/js/appointments.js"></script>
  <script>
    // Mobile menu toggle
    const menuBtn = document.getElementById('mobileMenuBtn');
    const mobileMenu = document.getElementById('mobileMenu');
    
    if (menuBtn && mobileMenu) {
      menuBtn.addEventListener('click', () => {
        mobileMenu.classList.toggle('hidden');
      });
    }
  </script>
  
</body>
</html>
