window.csrfToken = window.csrfToken || '';

async function callAction(payload){
  const res = await fetch('/admin/api/actions.php', {
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body: JSON.stringify(Object.assign({}, payload, {csrf_token: window.csrfToken}))
  });
  return res.json();
}

async function unblockSlot(id){
  if(!confirm('Blockierung aufheben?')) return;
  const data = await callAction({action:'unblock_slot', id});
  if(data.success){ alert('Blockierung aufgehoben'); location.reload(); }
  else alert(data.error||'Fehler');
}

async function clearCache(){
  if(!confirm('Cache wirklich leeren?')) return;
  const data = await callAction({action:'clear_cache'});
  if(data.success){ alert(`Cache geleert (${data.cleared||0})`); }
  else alert(data.error||'Fehler');
}

async function refreshVehicles(){
  if(!confirm('Fahrzeugdaten jetzt aktualisieren?')) return;
  const data = await callAction({action:'refresh_vehicles'});
  if(data.success){ alert(data.message||'Aktualisierung gestartet'); }
  else alert(data.error||'Fehler');
}
