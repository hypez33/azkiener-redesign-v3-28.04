/**
 * Autozentrum Kiener - Terminbuchungssystem
 * Vanilla JS Calendar Widget & Booking Form
 */

(function() {
  'use strict';

  // Configuration
  const API_BASE = 'api/';
  const LOCALE = 'de-DE';
  
  // German day and month names
  const DAYS_SHORT = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
  const DAYS_LONG = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
  const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

  // State
  let config = null;
  let selectedDate = null;
  let selectedTime = null;
  let selectedType = 'beratung';
  let currentMonth = new Date();
  let availableSlots = [];

  // DOM Elements
  let calendarEl, slotsEl, formEl, statusEl;

  /**
   * Initialize the appointment system
   */
  async function init() {
    calendarEl = document.getElementById('appointmentCalendar');
    slotsEl = document.getElementById('appointmentSlots');
    formEl = document.getElementById('appointmentForm');
    statusEl = document.getElementById('appointmentStatus');

    if (!calendarEl || !formEl) {
      console.warn('Appointment elements not found');
      return;
    }

    // Load configuration
    try {
      const res = await fetch(API_BASE + 'appointment_config.php');
      config = await res.json();
    } catch (e) {
      console.error('Failed to load appointment config:', e);
      config = {
        appointment_types: [
          { id: 'beratung', label: 'Beratungsgespräch', duration: 30, color: '#3b82f6' }
        ],
        max_advance_days: 60,
        min_advance_hours: 2,
        business_hours: {
          monday: { open: '09:00', close: '18:00', enabled: true },
          tuesday: { open: '09:00', close: '18:00', enabled: true },
          wednesday: { open: '09:00', close: '18:00', enabled: true },
          thursday: { open: '09:00', close: '18:00', enabled: true },
          friday: { open: '09:00', close: '18:00', enabled: true },
          saturday: { open: '09:00', close: '13:00', enabled: true },
          sunday: { enabled: false }
        }
      };
    }

    // Setup appointment type selector
    setupTypeSelector();

    // Render calendar
    renderCalendar();

    // Setup form submission
    setupForm();

    // Pre-fill vehicle ID and type from URL if present
    const urlParams = new URLSearchParams(window.location.search);
    const vehicleId = urlParams.get('vehicle') || urlParams.get('fahrzeug');
    if (vehicleId) {
      const vehicleInput = document.getElementById('vehicleId');
      if (vehicleInput) {
        vehicleInput.value = vehicleId;
      }
    }
    const typeParam = urlParams.get('typ') || urlParams.get('type');
    if (typeParam && config?.appointment_types?.some(t => t.id === typeParam)) {
      const btn = document.querySelector(`.type-btn[data-type="${typeParam}"]`);
      if (btn) {
        document.querySelectorAll('.type-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        selectedType = typeParam;
        if (selectedDate) {
          loadSlots(selectedDate);
        }
      }
    }
  }

  /**
   * Setup appointment type selector buttons
   */
  function setupTypeSelector() {
    const typeContainer = document.getElementById('appointmentTypes');
    if (!typeContainer || !config?.appointment_types) return;

    typeContainer.innerHTML = '';
    
    config.appointment_types.forEach((type, index) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'type-btn' + (index === 0 ? ' active' : '');
      btn.dataset.type = type.id;
      btn.innerHTML = `
        <span class="type-icon" style="background:${type.color}20;color:${type.color}">
          ${getTypeIcon(type.id)}
        </span>
        <span class="type-label">${type.label}</span>
        <span class="type-duration">${type.duration} Min.</span>
      `;
      
      btn.addEventListener('click', () => {
        document.querySelectorAll('.type-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        selectedType = type.id;
        
        // Reload slots if date is selected
        if (selectedDate) {
          loadSlots(selectedDate);
        }
      });
      
      typeContainer.appendChild(btn);
    });

    if (config.appointment_types.length > 0) {
      selectedType = config.appointment_types[0].id;
    }
  }

  /**
   * Get icon for appointment type
   */
  function getTypeIcon(typeId) {
    const icons = {
      probefahrt: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 17h2c.6 0 1-.4 1-1v-3c0-.9-.7-1.7-1.5-1.9C18.7 10.6 16 10 16 10s-1.3-1.4-2.2-2.3c-.5-.4-1.1-.7-1.8-.7H5c-.6 0-1.1.4-1.4.9l-1.4 2.9A3.7 3.7 0 0 0 2 12v4c0 .6.4 1 1 1h2"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/></svg>',
      beratung: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>',
      besichtigung: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>',
      finanzierung: '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>'
    };
    return icons[typeId] || icons.beratung;
  }

  /**
   * Render the calendar widget
   */
  function renderCalendar() {
    if (!calendarEl) return;

    const year = currentMonth.getFullYear();
    const month = currentMonth.getMonth();
    
    const firstDay = new Date(year, month, 1);
    const lastDay = new Date(year, month + 1, 0);
    const startDay = firstDay.getDay();
    const totalDays = lastDay.getDate();
    
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    
    const maxDate = new Date();
    maxDate.setDate(maxDate.getDate() + (config?.max_advance_days || 60));

    let html = `
      <div class="calendar-header">
        <button type="button" class="cal-nav cal-prev" aria-label="Vorheriger Monat">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polyline points="15 18 9 12 15 6"/>
          </svg>
        </button>
        <div class="cal-title">${MONTHS[month]} ${year}</div>
        <button type="button" class="cal-nav cal-next" aria-label="Nächster Monat">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <polyline points="9 18 15 12 9 6"/>
          </svg>
        </button>
      </div>
      <div class="calendar-grid">
        <div class="cal-weekdays">
          ${DAYS_SHORT.map(d => `<div class="cal-weekday">${d}</div>`).join('')}
        </div>
        <div class="cal-days">
    `;

    // Empty cells before first day
    for (let i = 0; i < startDay; i++) {
      html += '<div class="cal-day empty"></div>';
    }

    // Day cells
    for (let day = 1; day <= totalDays; day++) {
      const date = new Date(year, month, day);
      const dateStr = formatDate(date);
      const dayOfWeek = date.getDay();
      
      let classes = ['cal-day'];
      let disabled = false;
      
      // Check if date is selectable
      if (date < today) {
        classes.push('past');
        disabled = true;
      } else if (date > maxDate) {
        classes.push('future');
        disabled = true;
      } else if (!isBusinessDay(dayOfWeek)) {
        classes.push('closed');
        disabled = true;
      } else if (isBlockedDate(dateStr)) {
        classes.push('blocked');
        disabled = true;
      } else {
        classes.push('available');
      }
      
      if (date.toDateString() === today.toDateString()) {
        classes.push('today');
      }
      
      if (selectedDate === dateStr) {
        classes.push('selected');
      }
      
      html += `
        <button type="button" 
                class="${classes.join(' ')}" 
                data-date="${dateStr}"
                ${disabled ? 'disabled' : ''}
                aria-label="${day}. ${MONTHS[month]} ${year}${disabled ? ' (nicht verfügbar)' : ''}">
          <span class="day-num">${day}</span>
        </button>
      `;
    }

    html += '</div></div>';
    
    // Business hours info
    html += `
      <div class="calendar-info">
        <div class="info-row">
          <span class="info-dot available"></span>
          <span>Verfügbar</span>
        </div>
        <div class="info-row">
          <span class="info-dot closed"></span>
          <span>Geschlossen</span>
        </div>
      </div>
    `;

    calendarEl.innerHTML = html;

    // Event listeners
    calendarEl.querySelector('.cal-prev')?.addEventListener('click', () => {
      currentMonth.setMonth(currentMonth.getMonth() - 1);
      renderCalendar();
    });

    calendarEl.querySelector('.cal-next')?.addEventListener('click', () => {
      currentMonth.setMonth(currentMonth.getMonth() + 1);
      renderCalendar();
    });

    calendarEl.querySelectorAll('.cal-day.available').forEach(btn => {
      btn.addEventListener('click', () => {
        const date = btn.dataset.date;
        selectDate(date);
      });
    });
  }

  /**
   * Check if day is a business day
   */
  function isBusinessDay(dayOfWeek) {
    const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    const dayName = dayNames[dayOfWeek];
    const hours = config?.business_hours?.[dayName];
    return hours?.enabled ?? false;
  }

  /**
   * Check if date is blocked
   */
  function isBlockedDate(dateStr) {
    return (config?.blocked_dates || []).includes(dateStr);
  }

  /**
   * Format date as YYYY-MM-DD
   */
  function formatDate(date) {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  /**
   * Format date for display
   */
  function formatDateDisplay(dateStr) {
    const [y, m, d] = dateStr.split('-').map(Number);
    const date = new Date(y, m - 1, d);
    return `${DAYS_LONG[date.getDay()]}, ${d}. ${MONTHS[m - 1]} ${y}`;
  }

  /**
   * Select a date and load available slots
   */
  async function selectDate(dateStr) {
    selectedDate = dateStr;
    selectedTime = null;
    
    // Update calendar UI
    calendarEl.querySelectorAll('.cal-day').forEach(btn => {
      btn.classList.toggle('selected', btn.dataset.date === dateStr);
    });
    
    // Update hidden form field
    const dateInput = document.getElementById('selectedDate');
    if (dateInput) {
      dateInput.value = dateStr;
    }
    
    // Load slots
    await loadSlots(dateStr);
  }

  /**
   * Load available time slots for a date
   */
  async function loadSlots(dateStr) {
    if (!slotsEl) return;
    
    slotsEl.innerHTML = `
      <div class="slots-loading">
        <div class="spinner"></div>
        <span>Verfügbare Termine werden geladen...</span>
      </div>
    `;

    try {
      const res = await fetch(`${API_BASE}appointment_slots.php?date=${dateStr}&type=${selectedType}`);
      const data = await res.json();
      
      availableSlots = data.slots || [];
      renderSlots(dateStr, availableSlots);
    } catch (e) {
      console.error('Failed to load slots:', e);
      slotsEl.innerHTML = `
        <div class="slots-error">
          <p>Termine konnten nicht geladen werden.</p>
          <button type="button" class="btn-retry" onclick="location.reload()">Erneut versuchen</button>
        </div>
      `;
    }
  }

  /**
   * Render available time slots
   */
  function renderSlots(dateStr, slots) {
    if (!slotsEl) return;
    
    const dateDisplay = formatDateDisplay(dateStr);
    
    if (slots.length === 0) {
      slotsEl.innerHTML = `
        <div class="slots-header">
          <h3>Verfügbare Uhrzeiten</h3>
          <p class="slots-date">${dateDisplay}</p>
        </div>
        <div class="slots-empty">
          <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
            <circle cx="12" cy="12" r="10"/>
            <path d="M12 6v6l4 2"/>
          </svg>
          <p>Keine freien Termine an diesem Tag.</p>
          <p class="slots-hint">Bitte wählen Sie einen anderen Tag.</p>
        </div>
      `;
      return;
    }

    let html = `
      <div class="slots-header">
        <h3>Verfügbare Uhrzeiten</h3>
        <p class="slots-date">${dateDisplay}</p>
      </div>
      <div class="slots-grid">
    `;

    slots.forEach(slot => {
      const isSelected = selectedTime === slot.time;
      html += `
        <button type="button" 
                class="slot-btn ${isSelected ? 'selected' : ''}" 
                data-time="${slot.time}">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <circle cx="12" cy="12" r="10"/>
            <polyline points="12 6 12 12 16 14"/>
          </svg>
          <span>${slot.label}</span>
        </button>
      `;
    });

    html += '</div>';
    slotsEl.innerHTML = html;

    // Event listeners
    slotsEl.querySelectorAll('.slot-btn').forEach(btn => {
      btn.addEventListener('click', () => {
        selectTime(btn.dataset.time);
      });
    });
  }

  /**
   * Select a time slot
   */
  function selectTime(time) {
    selectedTime = time;
    
    // Update UI
    slotsEl.querySelectorAll('.slot-btn').forEach(btn => {
      btn.classList.toggle('selected', btn.dataset.time === time);
    });
    
    // Update hidden form field
    const timeInput = document.getElementById('selectedTime');
    if (timeInput) {
      timeInput.value = time;
    }
    
    // Show/enable form section
    const formSection = document.getElementById('appointmentFormSection');
    if (formSection) {
      formSection.classList.add('active');
      formSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // Update summary
    updateSummary();
  }

  /**
   * Update booking summary
   */
  function updateSummary() {
    const summaryEl = document.getElementById('bookingSummary');
    if (!summaryEl || !selectedDate || !selectedTime) return;

    const typeInfo = config?.appointment_types?.find(t => t.id === selectedType);
    const typeLabel = typeInfo?.label || 'Termin';
    const duration = typeInfo?.duration || 30;

    summaryEl.innerHTML = `
      <div class="summary-card">
        <h4>Ihre Auswahl</h4>
        <div class="summary-row">
          <span class="summary-label">Terminart:</span>
          <span class="summary-value">${typeLabel}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label">Datum:</span>
          <span class="summary-value">${formatDateDisplay(selectedDate)}</span>
        </div>
        <div class="summary-row">
          <span class="summary-label">Uhrzeit:</span>
          <span class="summary-value">${selectedTime} Uhr</span>
        </div>
        <div class="summary-row">
          <span class="summary-label">Dauer:</span>
          <span class="summary-value">ca. ${duration} Minuten</span>
        </div>
      </div>
    `;
    summaryEl.style.display = 'block';
  }

  /**
   * Setup form submission
   */
  function setupForm() {
    if (!formEl) return;

    formEl.addEventListener('submit', async (e) => {
      e.preventDefault();
      
      // Validation
      if (!selectedDate) {
        showStatus('error', 'Bitte wählen Sie ein Datum aus.');
        return;
      }
      
      if (!selectedTime) {
        showStatus('error', 'Bitte wählen Sie eine Uhrzeit aus.');
        return;
      }

      const formData = new FormData(formEl);
      const data = {
        name: formData.get('name'),
        email: formData.get('email'),
        phone: formData.get('phone') || '',
        date: selectedDate,
        time: selectedTime,
        type: selectedType,
        vehicle_id: formData.get('vehicle_id') || '',
        message: formData.get('message') || '',
        privacy: formData.get('privacy') === 'on',
        // Honeypot fields
        website: formData.get('website') || '',
        url: formData.get('url') || ''
      };

      // Client-side validation
      if (!data.name || data.name.length < 2) {
        showStatus('error', 'Bitte geben Sie Ihren Namen ein.');
        return;
      }
      
      if (!data.email || !isValidEmail(data.email)) {
        showStatus('error', 'Bitte geben Sie eine gültige E-Mail-Adresse ein.');
        return;
      }
      
      if (!data.privacy) {
        showStatus('error', 'Bitte akzeptieren Sie die Datenschutzerklärung.');
        return;
      }

      // Submit
      const submitBtn = formEl.querySelector('button[type="submit"]');
      submitBtn.disabled = true;
      submitBtn.innerHTML = '<span class="spinner-small"></span> Wird gesendet...';

      try {
        const res = await fetch(API_BASE + 'appointment_book.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(data)
        });

        const result = await res.json();

        if (result.ok) {
          showSuccess(result);
        } else if (result.errors) {
          const firstError = Object.values(result.errors)[0];
          showStatus('error', firstError);
        } else {
          showStatus('error', result.error || 'Ein Fehler ist aufgetreten.');
        }
      } catch (e) {
        console.error('Booking error:', e);
        showStatus('error', 'Netzwerkfehler. Bitte versuchen Sie es später erneut.');
      } finally {
        submitBtn.disabled = false;
        submitBtn.innerHTML = 'Termin verbindlich buchen';
      }
    });
  }

  /**
   * Show status message
   */
  function showStatus(type, message) {
    if (!statusEl) return;
    
    statusEl.className = 'status-message ' + type;
    statusEl.innerHTML = `
      <div class="status-icon">
        ${type === 'error' ? '⚠️' : type === 'success' ? '✅' : 'ℹ️'}
      </div>
      <div class="status-text">${message}</div>
    `;
    statusEl.style.display = 'flex';
    statusEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  /**
   * Show success state
   */
  function showSuccess(result) {
    const container = document.getElementById('appointmentContainer');
    if (!container) return;

    const typeInfo = config?.appointment_types?.find(t => t.id === selectedType);
    const typeLabel = typeInfo?.label || 'Termin';

    container.innerHTML = `
      <div class="success-state">
        <div class="success-icon">
          <svg width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
            <polyline points="22 4 12 14.01 9 11.01"/>
          </svg>
        </div>
        <h2>Termin erfolgreich gebucht!</h2>
        <p class="success-message">${result.message}</p>
        
        <div class="success-details">
          <div class="detail-row">
            <span class="detail-label">Buchungsnummer:</span>
            <span class="detail-value booking-id">${result.id}</span>
          </div>
          <div class="detail-row">
            <span class="detail-label">Terminart:</span>
            <span class="detail-value">${typeLabel}</span>
          </div>
          <div class="detail-row">
            <span class="detail-label">Datum:</span>
            <span class="detail-value">${formatDateDisplay(selectedDate)}</span>
          </div>
          <div class="detail-row">
            <span class="detail-label">Uhrzeit:</span>
            <span class="detail-value">${selectedTime} Uhr</span>
          </div>
        </div>
        
        <div class="success-info">
          <p>📧 Eine Bestätigung wurde an Ihre E-Mail-Adresse gesendet.</p>
          <p>📅 Im Anhang finden Sie eine Kalenderdatei (.ics).</p>
        </div>
        
        <div class="success-actions">
          <a href="index.html" class="btn-primary">Zur Startseite</a>
          <a href="fahrzeuge.html" class="btn-outline">Fahrzeuge ansehen</a>
        </div>
      </div>
    `;
  }

  /**
   * Validate email format
   */
  function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
  }

  // Initialize on DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

  // Expose for debugging
  window.AKAppointment = {
    getState: () => ({ selectedDate, selectedTime, selectedType, availableSlots, config })
  };

})();
