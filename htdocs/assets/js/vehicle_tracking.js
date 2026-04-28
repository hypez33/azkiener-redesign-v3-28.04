(() => {
  const endpoint = '/api/vehicle_track.php';

  function logDebug(...args) {
    if (window.location.search.includes('trackdebug')) {
      console.debug('[vehicle-tracking]', ...args);
    }
  }

  function getVehicleInfo() {
    const metaId = document.querySelector('meta[name="vehicle-id"]');
    const id = metaId ? metaId.getAttribute('content') : null;
    const title = (document.querySelector('h1')?.textContent || document.title || '').trim();
    return { id, title };
  }

  async function track(event, vehicleId, vehicleTitle) {
    if (!event || !vehicleId) return;
    try {
      const res = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        keepalive: true,
        body: JSON.stringify({
          event,
          vehicle_id: vehicleId,
          vehicle_title: vehicleTitle || ''
        })
      });
      logDebug('tracked', event, await res.json());
    } catch (e) {
      logDebug('track failed', e);
    }
  }

  function trackButton(selector, event, vehicleId, vehicleTitle) {
    document.querySelectorAll(selector).forEach((el) => {
      el.addEventListener('click', () => track(event, vehicleId, vehicleTitle), { passive: true });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    const { id, title } = getVehicleInfo();
    if (!id) return;
    track('view', id, title);
    trackButton('a[href*="kontakt"]', 'contact_click', id, title);
    trackButton('a[href*="termin"]', 'appointment_click', id, title);
    trackButton('a[href^="tel:"]', 'phone_click', id, title);
    trackButton('a[href*="whatsapp"], a[href*="wa.me"]', 'whatsapp_click', id, title);
    window.vehicleTracking = { track: (ev) => track(ev, id, title) };
  });
})();
