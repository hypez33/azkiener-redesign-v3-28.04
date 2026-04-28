// Helpers
const $  = (s, c=document)=>c.querySelector(s);
const $$ = (s, c=document)=>Array.from(c.querySelectorAll(s));

const prefersReducedMotion = () =>
  !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);

let scrollTriggerRefreshRaf = 0;
function requestScrollTriggerRefresh(){
  if(prefersReducedMotion()) return;
  if(!window.ScrollTrigger || typeof window.ScrollTrigger.refresh !== 'function') return;
  if(scrollTriggerRefreshRaf) return;
  scrollTriggerRefreshRaf = window.requestAnimationFrame(()=>{
    scrollTriggerRefreshRaf = 0;
    try{ window.ScrollTrigger.refresh(); }catch(e){}
  });
}

/* Auto-Hide Header on Scroll */
(()=>{
  const header = $('header');
  if(!header) return;

  let lastScroll = 0;
  let ticking = false;
  const scrollThreshold = 100; // Mindest-Scroll-Distanz bevor Header versteckt wird

  const updateHeader = () => {
    const currentScroll = window.pageYOffset || document.documentElement.scrollTop;

    // Scrollt nach unten & mehr als threshold
    if (currentScroll > lastScroll && currentScroll > scrollThreshold) {
      header.classList.add('header-hidden');
      header.classList.remove('header-visible');
    }
    // Scrollt nach oben oder ganz oben
    else if (currentScroll < lastScroll || currentScroll <= scrollThreshold) {
      header.classList.remove('header-hidden');
      header.classList.add('header-visible');
    }

    // Scrolled state für Shadow-Effekt
    if(currentScroll > 50) {
      header.classList.add('scrolled');
    } else {
      header.classList.remove('scrolled');
    }

    lastScroll = currentScroll <= 0 ? 0 : currentScroll;
    ticking = false;
  };

  window.addEventListener('scroll', () => {
    if (!ticking) {
      window.requestAnimationFrame(updateHeader);
      ticking = true;
    }
  }, { passive: true });

  // Initial state
  header.classList.add('header-visible');
})();

/* Scroll activity (perf helpers) */
(()=>{
  const el = document.documentElement;
  let t = 0;
  const mark = () => {
    el.classList.add('is-scrolling');
    window.clearTimeout(t);
    t = window.setTimeout(()=>el.classList.remove('is-scrolling'), 140);
  };
  window.addEventListener('scroll', mark, { passive:true });
})();

/* Jahr */
$("#year") && ($("#year").textContent = new Date().getFullYear());

/* Mobile-Menü (animiertes Panel) */
const mobileBtn=$("#mobileMenuBtn"), mobileMenu=$("#mobileMenu");
if(mobileBtn&&mobileMenu){
  mobileBtn.addEventListener("click",()=>{
    const isOpen = mobileMenu.classList.toggle("open");
    mobileBtn.setAttribute("aria-expanded", String(isOpen));
    document.body.classList.toggle("menu-open", isOpen);
  });
  $$("#mobileMenu a").forEach(a=>a.addEventListener("click",()=>{
    mobileMenu.classList.remove("open");
    mobileBtn.setAttribute("aria-expanded","false");
    document.body.classList.remove("menu-open");
  }));
}

/* Dark Mode */
const root=document.documentElement, themeBtn=$("#themeToggle"), themeBtnMobile=$("#themeToggleMobile"), themeIcon=$("#themeIcon"), THEME_KEY="ak-theme";
const applyTheme=(m)=>{m==="dark"?root.classList.add("dark"):root.classList.remove("dark");
  themeBtn&&themeBtn.setAttribute("aria-pressed",m==="dark"?"true":"false");
  themeBtnMobile&&themeBtnMobile.setAttribute("aria-pressed",m==="dark"?"true":"false");
  themeIcon&&(themeIcon.textContent=m==="dark"?"☀️":"🌙");
  try{localStorage.setItem(THEME_KEY,m)}catch(e){}};
(()=>{
  let s=null;
  try{s=localStorage.getItem(THEME_KEY);}catch(e){}
  if(s) applyTheme(s);
})();
[themeBtn,themeBtnMobile].forEach(b=>b&&b.addEventListener("click",()=>{applyTheme(root.classList.contains("dark")?"light":"dark");}));

/* Back-to-top */
const backToTop=$("#backToTop"); if(backToTop){
  window.addEventListener("scroll",()=>{window.scrollY>600?backToTop.classList.add("show"):backToTop.classList.remove("show")});
  backToTop.addEventListener("click",()=>{
    const lenis = window.__azkLenis;
    if(lenis && typeof lenis.scrollTo === 'function'){
      lenis.scrollTo(0);
    }else{
      window.scrollTo({top:0,behavior:"smooth"});
    }
  });
}

/* Cookie Banner - handled by Cookie Consent Manager below (line ~511) */

/* ===== Scroll-Reveal ===== */
function applyGroupDelays(ctx=document){
  // Elemente mit data-reveal-group="step(ms)" verteilen automatisch Verzögerungen an Kinder
  $("[data-reveal-group]", ctx) && $$( "[data-reveal-group]", ctx ).forEach(group=>{
    const step = parseInt(group.dataset.revealGroup || "100", 10);
    let i=0;
    $$(".reveal", group).forEach(el=>{
      if(!el.dataset.revealDelay){ el.dataset.revealDelay = String(i*step); }
      i++;
    });
  });
}
function revealify(ctx=document){
  applyGroupDelays(ctx);
  const els=$$('.reveal', ctx);
  if(!els.length){return;}
  if(!('IntersectionObserver' in window)){
    els.forEach(el=>el.classList.add('is-visible'));
    return;
  }
  const io=new IntersectionObserver((entries,obs)=>{
    entries.forEach(entry=>{
      const el=entry.target;
      const once = el.dataset.revealOnce !== 'false';
      if(entry.isIntersecting){
        const d=parseInt(el.dataset.revealDelay||'0',10);
        if(d) el.style.transitionDelay = `${d}ms`;
        el.classList.add('is-visible');
        if(once) obs.unobserve(el);
      }else if(!once){
        el.classList.remove('is-visible');
        el.style.transitionDelay = '';
      }
    });
  }, {threshold:0.12, rootMargin:'0px 0px -10% 0px'});
  els.forEach(el=>io.observe(el));
}

/* ===== VEHICLES ===== */
const grid=$("#vehiclesGrid"), loadMoreBtn=$("#loadMoreBtn");
let allVehicles=[], visible=0, PAGE=6;
let isLoading=false;

const PLACEHOLDER =
  'data:image/svg+xml;utf8,' +
  encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="800" height="450">
  <defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
  <stop offset="0" stop-color="#e5e7eb"/><stop offset="1" stop-color="#f3f4f6"/></linearGradient></defs>
  <rect width="100%" height="100%" fill="url(#g)"/>
  <g fill="#9ca3af" font-family="Arial,Helvetica,sans-serif" text-anchor="middle">
    <text x="50%" y="50%" font-size="28">Bild wird geladen …</text>
  </g></svg>`);

function showSkeleton(count=6){
  if(!grid) return;
  isLoading = true;
  grid.innerHTML = '';
  const frag = document.createDocumentFragment();
  for(let i=0;i<count;i++){
    const sk = document.createElement('article');
    sk.className = 'card-skeleton';
    frag.appendChild(sk);
  }
  grid.appendChild(frag);
  loadMoreBtn&&(loadMoreBtn.style.display='none');
}

function showError(message){
  if(!grid) return;
  isLoading = false;
  grid.innerHTML = `
    <div class="error-state">
      <p>${message}</p>
      <button id="retryVehicles" class="retry-btn" type="button">Erneut versuchen</button>
    </div>`;
  loadMoreBtn&&(loadMoreBtn.style.display='none');
  const retry=document.getElementById('retryVehicles');
  retry&&retry.addEventListener('click', ()=>fetchVehicles(true));
}

function viaProxy(u) {
  if (!u) return "";
  if (u.startsWith("img.php?u=") || u.startsWith("api/")) return u;
  if (/^https?:\/\//i.test(u)) return "img.php?u=" + encodeURIComponent(u);
  return u;
}
function safeImg(u) { const p = viaProxy(u); return p && p.length ? p : PLACEHOLDER; }
function attachImageFallback(imgEl){
  if(!imgEl) return;
  imgEl.addEventListener('error', ()=>{
    imgEl.onerror=null;
    imgEl.src = PLACEHOLDER;
  });
}

/* Lokalisierung */
const EUR = new Intl.NumberFormat('de-DE', {style:'currency', currency:'EUR', maximumFractionDigits:0});
function formatPrice(v){ if(typeof v!=='number' || isNaN(v) || v<=0) return "Preis auf Anfrage"; return EUR.format(v); }
function localizeFuel(v){
  const m = String(v||"").toLowerCase();
  if(m.includes("petrol") || m.includes("benzin")) return "Benzin";
  if(m.includes("diesel")) return "Diesel";
  if(m.includes("hybrid")) return "Hybrid";
  if(m.includes("electric") || m.includes("elektro")) return "Elektrisch";
  return v||"";
}
function localizeGear(v){
  const s = String(v||"");
  if(/manual[_\s-]*gear/i.test(s) || /manual/i.test(s)) return "Manuell";
  if(/automatic[_\s-]*gear/i.test(s) || /auto(matik)?/i.test(s)) return "Automatik";
  return v||"";
}

/* Normalisierung */
function num(val){
  if(typeof val === "number") return val;
  if(typeof val === "string"){
    const cleaned = val.replace(/\./g,'').replace(',', '.');
    const m = cleaned.match(/-?\d+(?:\.\d+)?/);
    return m ? Number(m[0]) : NaN;
  }
  return NaN;
}
// Entfernt doppelte Marke/Modell-Präfixe aus Variantennamen
function sanitizeTitleParts(make, model, variant){
  make = (make||'').trim();
  model = (model||'').trim();
  variant = (variant||'').trim();
  if(variant){
    const esc = s=>s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
    if(make) variant = variant.replace(new RegExp('^'+esc(make)+"\\b[\\s\\-_/]*","i"),"").trim();
    if(model) variant = variant.replace(new RegExp('^'+esc(model)+"\\b[\\s\\-_/]*","i"),"").trim();
  }
  return [make, model, variant].filter(Boolean).join(' ').trim();
}

function buildDisplayTitle(v){
  const ai = (v.aiTitle || '').trim();
  if (ai) return ai;

  const make = (v.make || '').trim();
  const model = (v.model || '').trim();
  let variant = (v.variant || '').replace(/\*/g, ' ').replace(/\s+/g, ' ').trim();
  if (variant) {
    variant = variant.split(' ')[0]; // nur den ersten Teil der Variante anzeigen
  }
  if (make || model) {
    return [make, model, variant].filter(Boolean).join(' ').replace(/\s+/g, ' ').trim();
  }

  let title = (v.title || '').replace(/\*/g, ' ').replace(/\s+/g, ' ').trim();
  const parts = title.split(' ').filter(Boolean);
  if (parts.length >= 3 && parts[1].toLowerCase() === parts[2].toLowerCase()) {
    parts.splice(2, 1); // doppelte Modellbezeichnung entfernen
  }
  if (parts.length > 3) {
    title = parts.slice(0, 3).join(' ');
  } else {
    title = parts.join(' ');
  }
  return title.trim();
}

function toVehicle(r){
  const v = {};
  v.adId = r.adId || r.id || r.adKey || r.mobileAdId || r.adID || r.ad_id;
  v.title = r.title || r.name || r.model || r.headline || "Fahrzeug";
  try{ const built = sanitizeTitleParts(r.make||r.brand||'', r.model||'', r.modelDescription||r.variant||''); if(built) v.title = built; }catch(e){}
  v.url   = r.url || r.link || r.href || "#";
  v.img   = r.image || r.imageUrl || r.photo || r.img || r.thumbnail || "";
  v.images = r.images && Array.isArray(r.images) ? r.images : undefined;
  v.year  = r.year || (r.firstRegistration && Number(String(r.firstRegistration).match(/\d{4}/)?.[0])) || undefined;
  v.km    = Number.isFinite(r.km) ? r.km : (num(r.mileage) || num(r.kilometerstand) || NaN);
  const ps = num(r.ps) || (num(r.power) && num(r.power)) || (num(r.kw) ? Math.round(num(r.kw) * 1.35962) : NaN);
  v.power = Number.isFinite(ps) ? ps : undefined;
  v.fuel  = localizeFuel(r.fuel || r.fuelType || r.kraftstoff);
  v.gear  = localizeGear(r.gear || r.gearbox || r.transmission || r.getriebe);
  const priceN = num(r.price) || num(r.priceEur) || num(r.preis) || num(r.sellingPrice);
  v.price = Number.isFinite(priceN) ? priceN : 0;
  v.priceLabel = formatPrice(v.price);
  const kmLabel = Number.isFinite(v.km)? (v.km/1000).toFixed(0).replace('.',',') + " Tsd. km" : null;
  v.specsMain = [kmLabel, v.fuel].filter(Boolean).join(" · ");
  v.specs = [v.year, (Number.isFinite(v.km)? (v.km/1000).toFixed(0).replace('.',',') + " Tsd. km" : null), v.fuel, (v.power? v.power + " PS": null), (v.gear||null)]
              .filter(Boolean).join(" · ");
  v.displayTitle = buildDisplayTitle(v);
  return v;
}

/* Karte (mit Reveal) */
function card(v, delay=0) {
  const el = document.createElement("article");
  el.className = "vehicle-card group reveal";
  el.setAttribute('data-reveal','up');
  if(delay) el.setAttribute('data-reveal-delay', String(delay));

  const detailUrl = v.adId ? `fahrzeug.php?id=${encodeURIComponent(v.adId)}` : (v.url || "#");
  const isExternal = !v.adId && v.url && v.url !== "#";
  const targetAttr = isExternal ? 'target="_blank" rel="noopener"' : '';
  const displayTitle = v.displayTitle || v.aiTitle || v.title;

  // Prüfe ob mehrere Bilder vorhanden sind
  const images = v.images && Array.isArray(v.images) && v.images.length > 0 ? v.images : [v.img];
  const hasMultipleImages = images.length > 1;
  const firstImg = safeImg(images[0]);

  el.innerHTML = `
    <div class="thumb vehicle-gallery" data-current-index="0">
      <a href="${detailUrl}" class="gallery-link" ${targetAttr}>
        <img src="${firstImg}" alt="${displayTitle}" loading="lazy" decoding="async" class="gallery-image"/>
      </a>
      ${hasMultipleImages ? `
        <button class="gallery-nav gallery-prev" aria-label="Vorheriges Bild" data-action="prev">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <path d="M15 18l-6-6 6-6"/>
          </svg>
        </button>
        <button class="gallery-nav gallery-next" aria-label="Nächstes Bild" data-action="next">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <path d="M9 18l6-6-6-6"/>
          </svg>
        </button>
        <div class="gallery-dots">
          ${images.map((_, i) => `<span class="gallery-dot ${i === 0 ? 'active' : ''}" data-index="${i}"></span>`).join('')}
        </div>
      ` : ''}
    </div>
    <div class="body">
      <div class="header">
        <h3 class="title">${displayTitle}</h3>
        <span class="pricePill">${v.priceLabel || ""}</span>
      </div>
      <p class="meta">${v.specsMain || v.specs || ""}</p>
      ${v.year ? `<p class="year-line">Baujahr ${v.year}</p>` : ''}
      <div class="footer">
        <span class="text-sm text-gray-500">Scheckheft · Garantie</span>
        <a class="details font-medium transition-colors" href="${detailUrl}" ${targetAttr}>Details</a>
      </div>
    </div>`;

  const imgEl = el.querySelector('img');
  attachImageFallback(imgEl);

  // Galerie-Navigation nur wenn mehrere Bilder vorhanden
  if (hasMultipleImages) {
    setupGalleryNavigation(el, images, displayTitle);
  }

  return el;
}

/* Galerie-Navigation Setup */
function setupGalleryNavigation(cardEl, images, altText) {
  const gallery = cardEl.querySelector('.vehicle-gallery');
  const img = gallery.querySelector('.gallery-image');
  const prevBtn = gallery.querySelector('.gallery-prev');
  const nextBtn = gallery.querySelector('.gallery-next');
  const dots = gallery.querySelectorAll('.gallery-dot');
  const link = gallery.querySelector('.gallery-link');

  let currentIndex = 0;

  const updateNavButtons = () => {
    // Zeige nur relevante Pfeile
    if (prevBtn) {
      prevBtn.style.display = currentIndex === 0 ? 'none' : 'flex';
    }
    if (nextBtn) {
      nextBtn.style.display = currentIndex === images.length - 1 ? 'none' : 'flex';
    }
  };

  const updateImage = (newIndex, direction = 'next') => {
    if (currentIndex === newIndex) return;

    const isNext = direction === 'next';
    const slideOutClass = isNext ? 'slide-out-left' : 'slide-out-right';
    const slideInClass = isNext ? 'slide-in-right' : 'slide-in-left';

    // Disable hover effects during animation
    cardEl.classList.add('is-animating');

    // Slide out current image
    img.classList.add(slideOutClass);

    // After slide-out animation completes, update image and slide in
    setTimeout(() => {
      currentIndex = newIndex;
      gallery.setAttribute('data-current-index', String(currentIndex));
      const newSrc = safeImg(images[currentIndex]);

      // Remove all animation classes
      img.classList.remove(slideOutClass, 'slide-out-left', 'slide-out-right', 'slide-in-left', 'slide-in-right');

      // Update image source
      img.src = newSrc;
      img.alt = altText;
      attachImageFallback(img);

      // Slide in new image
      requestAnimationFrame(() => {
        img.classList.add(slideInClass);

        // Clean up animation class after animation completes
        setTimeout(() => {
          img.classList.remove(slideInClass, 'slide-out-left', 'slide-out-right', 'slide-in-left', 'slide-in-right');
          // Re-enable hover effects after full animation completes
          cardEl.classList.remove('is-animating');
        }, 300);
      });

      // Update dots
      dots.forEach((dot, i) => {
        dot.classList.toggle('active', i === currentIndex);
      });

      // Update navigation buttons
      updateNavButtons();
    }, 150); // Faster transition - match slide-out duration
  };

  const navigate = (direction, e) => {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }

    let newIndex = currentIndex;
    if (direction === 'next' && currentIndex < images.length - 1) {
      newIndex = currentIndex + 1;
    } else if (direction === 'prev' && currentIndex > 0) {
      newIndex = currentIndex - 1;
    }

    if (newIndex !== currentIndex) {
      updateImage(newIndex, direction);
    }
  };

  // Event-Handler für Pfeile
  if (prevBtn) {
    prevBtn.addEventListener('click', (e) => navigate('prev', e));
  }
  if (nextBtn) {
    nextBtn.addEventListener('click', (e) => navigate('next', e));
  }

  // Event-Handler für Dots
  dots.forEach((dot, index) => {
    dot.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const direction = index > currentIndex ? 'next' : 'prev';
      updateImage(index, direction);
    });
  });

  // Touch/Swipe Support für Mobile
  let touchStartX = 0;
  let touchEndX = 0;
  let touchStartY = 0;
  let touchEndY = 0;

  gallery.addEventListener('touchstart', (e) => {
    touchStartX = e.changedTouches[0].screenX;
    touchStartY = e.changedTouches[0].screenY;
  }, { passive: true });

  gallery.addEventListener('touchend', (e) => {
    touchEndX = e.changedTouches[0].screenX;
    touchEndY = e.changedTouches[0].screenY;
    handleSwipe();
  }, { passive: true });

  const handleSwipe = () => {
    const swipeThreshold = 50; // Minimum swipe distance in pixels
    const xDiff = touchStartX - touchEndX;
    const yDiff = Math.abs(touchStartY - touchEndY);

    // Only trigger if horizontal swipe is dominant (not vertical scroll)
    if (Math.abs(xDiff) > swipeThreshold && Math.abs(xDiff) > yDiff) {
      if (xDiff > 0) {
        // Swipe left - next image
        navigate('next');
      } else {
        // Swipe right - previous image
        navigate('prev');
      }
    }
  };

  // Verhindere Link-Navigation bei Klick auf Navigations-Elemente
  [prevBtn, nextBtn, ...dots].forEach(el => {
    if (el) {
      el.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
      });
    }
  });

  // Initial update
  updateNavButtons();
}

/* Filter/Render */
function applyFilters(list){
  const q=(($("#searchInput")||{}).value||"").toLowerCase().trim();
  const fuelSel=$("#fuelFilter"); const fuel=fuelSel?fuelSel.value:"";
  let out=list.filter(v=>(v.displayTitle||v.title||"").toLowerCase().includes(q)||(v.specsMain||v.specs||"").toLowerCase().includes(q)||String(v.year||'').includes(q));
  if(fuel) out=out.filter(v=>v.fuel===fuel);
  const sortSel=$("#sortSelect"); const sort=sortSel?sortSel.value:"price-asc";
  const map={
    "price-asc":(a,b)=> (a.price||Infinity)-(b.price||Infinity),
    "price-desc":(a,b)=> (b.price||-1)-(a.price||-1),
    "km-asc":(a,b)=> (a.km||Infinity)-(b.km||Infinity),
    "km-desc":(a,b)=> (b.km||-1)-(a.km||-1),
    "year-asc":(a,b)=> (a.year||0)-(b.year||0),
    "year-desc":(a,b)=> (b.year||0)-(a.year||0)
  };
  out.sort(map[sort]||map["price-asc"]);
  return out;
}
function render(reset=false){
  if(!grid) return;
  if(reset){grid.innerHTML=""; visible=0;}
  const src=applyFilters(allVehicles);
  const slice=src.slice(visible,visible+PAGE);
  // Stagger für neue Karten
  slice.forEach((v,i)=>grid.appendChild(card(v, i*80)));
  visible+=slice.length;
  loadMoreBtn&&(loadMoreBtn.style.display=(visible<src.length)?"inline-flex":"none");
  if(visible===0) grid.innerHTML='<div class="text-sm text-gray-600">Keine Fahrzeuge gefunden.</div>';
  revealify(grid);
  requestScrollTriggerRefresh();
}

/* Filter-Events */
["searchInput","fuelFilter","sortSelect"].forEach(id=>{
  const el=document.getElementById(id);
  el&&el.addEventListener("input",()=>{persistFilters(); render(true)});
});
const resetBtn = $("#resetFilters");
resetBtn&&resetBtn.addEventListener("click",()=>{
  const s=$("#searchInput"), f=$("#fuelFilter"), o=$("#sortSelect");
  s&&(s.value=""); f&&(f.value=""); o&&(o.value="price-asc");
  persistFilters(); render(true);
});

/* Persistenz in URL */
function persistFilters(){
  const s=$("#searchInput")?.value||"";
  const f=$("#fuelFilter")?.value||"";
  const o=$("#sortSelect")?.value||"price-asc";
  const url=new URL(location.href);
  url.searchParams.set("q",s); url.searchParams.set("fuel",f); url.searchParams.set("sort",o);
  history.replaceState(null,"",url.toString());
}
function restoreFilters(){
  const url=new URL(location.href);
  const s=url.searchParams.get("q")||"";
  const f=url.searchParams.get("fuel")||"";
  const o=url.searchParams.get("sort")||"price-asc";
  $("#searchInput")&&(document.getElementById("searchInput").value=s);
  $("#fuelFilter")&&(document.getElementById("fuelFilter").value=f);
  $("#sortSelect")&&(document.getElementById("sortSelect").value=o);
}

function fetchVehicles(force=false){
  if(!grid) return;
  showSkeleton(6);
  fetch("api/vehicles.php")
    .then(r=>r.json())
    .then(j=>{
      const list = Array.isArray(j) ? j : (j?.vehicles || j?.items || []);
      allVehicles = list.map(toVehicle);
      isLoading = false;
      render(true);
      requestScrollTriggerRefresh();
    })
    .catch(()=>{ showError('Fehler beim Laden der Fahrzeuge.'); });
}

/* Laden */
document.addEventListener("DOMContentLoaded",()=>{
  revealify(); // initial
  if(!grid) return;
  restoreFilters();
  fetchVehicles();
});

// Besucherzähler: total + letzte 30 Tage
(function(){
  function nf(n){ try{ return new Intl.NumberFormat('de-DE').format(n||0);}catch(e){ return String(n||0);} }
  function updateCounter(){
    const params = new URLSearchParams({
      page: window.location?.pathname || '/',
      ref: document.referrer || ''
    });
    fetch(`/api/pv.php?${params.toString()}`, {
      method: 'GET',
      cache: 'no-store',
      keepalive: true
    })
      .then(r=>r.json())
      .then(j=>{
        if(!j || !j.ok) return;
        const el = document.getElementById('visitorCounter');
        if(el){ el.textContent = `Besucher: gesamt ${nf(j.total)} · letzte 30 Tage ${nf(j.last30)}`; }
      })
      .catch(()=>{});
  }
  document.addEventListener('DOMContentLoaded', updateCounter);
})();

// mobile.de Bewertungs-Badge im Hero laden
(function(){
  function updateDealerRatingBadge(){
    const badge = document.getElementById('mobileRatingBadge');
    const text = document.getElementById('mobileRatingText');
    if(!badge || !text) return;

    fetch('/api/dealer_rating.php', { cache: 'no-store' })
      .then(r => r.json())
      .then(j => {
        if(!j || !j.ok) return;
        const score = Number(j.score || 0);
        const count = Number(j.count || 0);
        if(!(score > 0) || !(count > 0)) return;
        const scoreLabel = score.toFixed(1).replace('.', ',');
        const countLabel = new Intl.NumberFormat('de-DE').format(count);
        text.textContent = `${scoreLabel} ★ · ${countLabel} Bewertungen`;
        if(j.url && typeof j.url === 'string'){
          badge.href = j.url;
        }
      })
      .catch(() => {});
  }
  document.addEventListener('DOMContentLoaded', updateDealerRatingBadge);
})();

/* Mehr laden */
loadMoreBtn&&loadMoreBtn.addEventListener("click",()=>{ render(false); });

/* Newsletter */
const newsletterForm=$("#newsletterForm");
const newsletterEmail=$("#newsletterEmail");
const newsletterStatus=$("#newsletterStatus");
newsletterForm&&newsletterForm.addEventListener("submit",(e)=>{
  e.preventDefault();
  const v = newsletterEmail?.value?.trim()||"";
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)){
    newsletterStatus.textContent="Bitte gültige E-Mail eingeben.";
    return;
  }
  newsletterStatus.textContent="Vielen Dank! Sie erhalten in Kürze eine Bestätigung.";
  newsletterForm.reset();
});

/* Kontaktformular - ENTFERNT: kontakt.php hat eigenen Handler (verhindert doppelte E-Mails) */
// Der Event-Listener wurde entfernt, da kontakt.php bereits einen eigenen Submit-Handler
// mit CAPTCHA-Validierung im Inline-Script hat. Das Ausführen beider Handler führte zu
// doppelten E-Mail-Versendungen und doppelten Dashboard-Einträgen.


/* ===== Cookie Consent Manager (GDPR/TTDSG) =====
   Categories: necessary (always on), preferences, analytics, marketing.
   How to use for third-party scripts:
     <script type="text/plain" data-consent="analytics" data-src="https://example.com/analytics.js"><\/script>
   Or inline:
     <script type="text/plain" data-consent="marketing">inline script<\/script>
*/
(function(){
  const STORAGE_KEY = 'azkConsent.v1';
  const $ = (sel, ctx=document) => ctx.querySelector(sel);
  const $$ = (sel, ctx=document) => Array.from(ctx.querySelectorAll(sel));
  const body = document.body;

  // Cleanup: Altes localStorage-Entry entfernen
  try{ localStorage.removeItem('ak-cookie-consent'); }catch(e){}

  const defaultState = { given:false, ts:null, preferences:false, analytics:false, marketing:false };

  function loadState(){
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if(raw){
        const parsed = JSON.parse(raw);
        if(parsed && typeof parsed === 'object'){
          return {...defaultState, ...parsed};
        }
      }
    }catch(e){}

    // Fallback: migrate bestehende Einwilligungen aus altem Key
    try {
      const legacyRaw = localStorage.getItem('ak-cookie-consent');
      if(legacyRaw){
        const legacy = JSON.parse(legacyRaw) || {};
        const migrated = {
          given: true,
          ts: new Date().toISOString(),
          preferences: !!legacy.prefs,
          analytics: !!legacy.analytics,
          marketing: legacy.marketing !== undefined ? !!legacy.marketing : (!!legacy.analytics || !!legacy.prefs)
        };
        saveState(migrated);
        return migrated;
      }
    }catch(e){}

    return {...defaultState};
  }
  function saveState(state){
    localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
  }

  function applyConsent(state){
    // Enable scripts or embeds of granted categories
    const allowed = new Set(['necessary']);
    if(state.preferences) allowed.add('preferences');
    if(state.analytics) allowed.add('analytics');
    if(state.marketing) allowed.add('marketing');

    // 1) Activate deferred <script type="text/plain" data-consent>
    $$('script[type="text/plain"][data-consent]').forEach(node => {
      const cat = (node.getAttribute('data-consent')||'').toLowerCase();
      if(allowed.has(cat) && !node.dataset.executed){
        const newScript = document.createElement('script');
        // copy attributes except type/data-consent
        for (const {name, value} of Array.from(node.attributes)){
          if(name === 'type' || name === 'data-consent' || name === 'data-executed') continue;
          if(name === 'data-src'){ newScript.src = value; continue; }
          newScript.setAttribute(name, value);
        }
        if(node.textContent.trim()){
          newScript.textContent = node.textContent;
        }
        node.replaceWith(newScript);
      }
      node.dataset.executed = '1';
    });
    // 2) Activate gated iframes or generic embeds with data-consent + data-src
    $$('[data-consent][data-src]').forEach(node => {
      const cat = (node.dataset.consent||'').toLowerCase();
      if(!allowed.has(cat)) return;
      const src = node.dataset.src;
      if(!src) return;
      if(node.tagName === 'IFRAME'){
        if(!node.src){ node.src = src; }
        node.removeAttribute('data-src');
        node.style.removeProperty('display');
        if(!node.style.length){ node.removeAttribute('style'); }
      } else if(node.dataset.embed === 'iframe'){
        const iframe = document.createElement('iframe');
        iframe.src = src;
        iframe.loading = 'lazy';
        iframe.setAttribute('title', node.getAttribute('title') || 'Eingebetteter Inhalt');
        iframe.style.width = '100%';
        iframe.style.height = node.getAttribute('data-height') || '100%';
        node.appendChild(iframe);
        node.removeAttribute('data-src');
      }
    });
    // 3) Hide placeholders when consent is granted
    $$('[data-consent-placeholder]').forEach(box => {
      const cat = (box.dataset.consentPlaceholder||'').toLowerCase();
      if(allowed.has(cat)){
        box.style.display = 'none';
        box.setAttribute('hidden','');
      } else {
        box.removeAttribute('hidden');
        box.style.removeProperty('display');
      }
    });
    // Add a class on <html> for developers to branch on
    const root = document.documentElement;
    root.classList.toggle('consent-analytics', !!state.analytics);
    root.classList.toggle('consent-marketing', !!state.marketing);
    root.classList.toggle('consent-preferences', !!state.preferences);
  }

  function buildBanner(){
    const wrapper = document.createElement('div');
    wrapper.id = 'cookieBanner';
    wrapper.className = 'cookie-banner';
    wrapper.setAttribute('role','dialog');
    wrapper.setAttribute('aria-live','polite');
    wrapper.setAttribute('aria-label','Cookie Hinweis');
    wrapper.innerHTML = `
      <div class="container">
        <p>Wir verwenden Cookies, um die Website zuverlässig zu betreiben. Optionale Cookies (Präferenzen, Analyse, Marketing) setzen wir nur mit Ihrer Einwilligung.
          <a href="datenschutz.html#cookies" class="link">Details</a>
        </p>
        <div class="actions">
          <button id="cookieSettingsOpen" class="btn-outline">Einstellungen</button>
          <button id="cookieReject" class="btn-outline">Nur notwendige</button>
          <button id="cookieAcceptAll" class="btn-primary">Alle akzeptieren</button>
        </div>
      </div>`;
    return wrapper;
  }

  function buildModal(state){
    const overlay = document.createElement('div');
    overlay.id = 'cookieModal';
    overlay.className = 'cookie-modal hidden';
    overlay.setAttribute('role','dialog');
    overlay.setAttribute('aria-modal','true');
    overlay.innerHTML = `
      <div class="cookie-modal__backdrop" data-close></div>
      <div class="cookie-modal__dialog" role="document">
        <div class="cookie-modal__header">
          <h2 class="cookie-modal__title">Cookie-Einstellungen</h2>
          <button class="cookie-modal__close btn-icon" aria-label="Schließen" data-close>✕</button>
        </div>
        <div class="cookie-modal__body">
          <div class="cookie-option">
            <div>
              <div class="cookie-option__title">Technisch notwendige Cookies</div>
              <div class="cookie-option__desc">Erforderlich für grundlegende Funktionen (z. B. Dark-Mode-Speicherung, CSRF-Schutz).</div>
            </div>
            <div><input type="checkbox" checked disabled></div>
          </div>
          <div class="cookie-option">
            <div>
              <label class="cookie-option__title" for="consentPreferences">Präferenzen</label>
              <div class="cookie-option__desc">z. B. Merken Ihrer Auswahl (Sprache, Ansicht).</div>
            </div>
            <div><input id="consentPreferences" type="checkbox" ${state.preferences?'checked':''}></div>
          </div>
          <div class="cookie-option">
            <div>
              <label class="cookie-option__title" for="consentAnalytics">Analyse</label>
              <div class="cookie-option__desc">anonyme Nutzungsstatistik (z. B. Matomo/GA). Nur mit Opt‑In.</div>
            </div>
            <div><input id="consentAnalytics" type="checkbox" ${state.analytics?'checked':''}></div>
          </div>
          <div class="cookie-option">
            <div>
              <label class="cookie-option__title" for="consentMarketing">Marketing</label>
              <div class="cookie-option__desc">z. B. Karten/Video‑Einbettungen mit Tracking.</div>
            </div>
            <div><input id="consentMarketing" type="checkbox" ${state.marketing?'checked':''}></div>
          </div>
        </div>
        <div class="cookie-modal__footer">
          <button class="btn-outline" data-action="reject">Nur notwendige</button>
          <button class="btn-outline" data-action="save">Speichern</button>
          <button class="btn-primary" data-action="accept">Alle akzeptieren</button>
        </div>
      </div>`;
    return overlay;
  }

  function openModal(){
    const modal = $('#cookieModal');
    if (!modal) return;

    // Aktualisiere Checkboxen basierend auf aktuellem State
    const currentState = loadState();
    const prefsCheckbox = $('#consentPreferences');
    const anaCheckbox = $('#consentAnalytics');
    const mktCheckbox = $('#consentMarketing');

    if (prefsCheckbox) prefsCheckbox.checked = !!currentState.preferences;
    if (anaCheckbox) anaCheckbox.checked = !!currentState.analytics;
    if (mktCheckbox) mktCheckbox.checked = !!currentState.marketing;

    modal.classList.remove('hidden');
    document.body.classList.add('no-scroll');
  }

  function closeModal(){
    $('#cookieModal')?.classList.add('hidden');
    document.body.classList.remove('no-scroll');
  }

  // Mount UI
  const state = loadState();
  const banner = buildBanner();
  const modal = buildModal(state);
  document.body.appendChild(modal);

  // Buttons
  function giveConsent(next){
    const newState = {
      given:true,
      ts: new Date().toISOString(),
      preferences: !!next.preferences,
      analytics: !!next.analytics,
      marketing: !!next.marketing
    };
    saveState(newState);
    applyConsent(newState);
    // Lösche altes localStorage-Entry
    try{ localStorage.removeItem('ak-cookie-consent'); }catch(e){}
    $('#cookieBanner')?.remove();
    closeModal();

  }

  // Registriere Banner-Buttons wenn Banner angezeigt wird
  if(!state.given){
    document.body.appendChild(banner);
    banner.style.display='block';

    // Direkte Event-Listener auf Banner-Buttons
    const acceptBtn = banner.querySelector('#cookieAcceptAll');
    const rejectBtn = banner.querySelector('#cookieReject');
    const settingsBtn = banner.querySelector('#cookieSettingsOpen');

    if(acceptBtn) {
      acceptBtn.addEventListener('click', (e) => {
        e.preventDefault();
        giveConsent({preferences:true, analytics:true, marketing:true});
      });
    }

    if(rejectBtn) {
      rejectBtn.addEventListener('click', (e) => {
        e.preventDefault();
        giveConsent({preferences:false, analytics:false, marketing:false});
      });
    }

    if(settingsBtn) {
      settingsBtn.addEventListener('click', (e) => {
        e.preventDefault();
        openModal();
      });
    }
  }

  // Event-Listener für Modal-Buttons (Event-Delegation für dynamische Inhalte)
  document.addEventListener('click', (e)=>{
    const t = e.target;
    if(!(t instanceof HTMLElement)) return;

    if(t.dataset.action === 'accept'){
      e.preventDefault();
      giveConsent({preferences:true, analytics:true, marketing:true});
    } else if(t.dataset.action === 'reject'){
      e.preventDefault();
      giveConsent({preferences:false, analytics:false, marketing:false});
    } else if(t.dataset.action === 'save'){
      e.preventDefault();
      const prefs = $('#consentPreferences')?.checked;
      const ana = $('#consentAnalytics')?.checked;
      const mkt = $('#consentMarketing')?.checked;
      giveConsent({preferences:prefs, analytics:ana, marketing:mkt});
    } else if(t.dataset.consentAction === 'accept-marketing'){
      e.preventDefault();
      const s = loadState();
      giveConsent({preferences:!!s.preferences, analytics:!!s.analytics, marketing:true});
    } else if(t.dataset.consentAction === 'open-modal'){
      e.preventDefault(); openModal();
    } else if(t.hasAttribute('data-close')){
      e.preventDefault(); closeModal();
    }
  });

  // Footer "Cookie-Einstellungen" buttons
  $$('#cookieSettingsBtn').forEach(btn => btn.addEventListener('click', openModal));

  // On load, apply consent (in case user previously opted in)
  applyConsent(state);

  // Helper: expose for debugging
  window.azkConsent = { loadState, saveState, applyConsent, openModal, closeModal };
})();

/* ===== Motion Effects (Lenis + GSAP/ScrollTrigger) ===== */
(()=>{
  if(prefersReducedMotion()) return;

  function ensureScrollProgressEl(){
    const existing = document.getElementById('scrollProgress');
    if(existing) return existing;
    const el = document.createElement('div');
    el.id = 'scrollProgress';
    el.className = 'scroll-progress';
    el.setAttribute('aria-hidden','true');
    document.body.prepend(el);
    return el;
  }

  function initScrollProgress(){
    if(!window.gsap || !window.ScrollTrigger) return;
    try{ window.gsap.registerPlugin(window.ScrollTrigger); }catch(e){}
    const el = ensureScrollProgressEl();
    const setScaleX = window.gsap.quickSetter(el, 'scaleX');
    window.ScrollTrigger.create({
      start: 0,
      end: 'max',
      onUpdate: self => setScaleX(self.progress)
    });
    requestScrollTriggerRefresh();
  }

  function initParallax(){
    if(!window.gsap || !window.ScrollTrigger) return;
    try{ window.gsap.registerPlugin(window.ScrollTrigger); }catch(e){}

    const heroImg = document.querySelector('.hero-section .hero-image-wrapper .thumb img');
    if(heroImg){
      window.gsap.to(heroImg, {
        yPercent: 10,
        scale: 1.05,
        ease: 'none',
        scrollTrigger: {
          trigger: '.hero-section',
          start: 'top top',
          end: 'bottom top',
          scrub: true
        }
      });
    }

    const aboutImg = document.querySelector('#ueber .thumb img');
    if(aboutImg){
      window.gsap.to(aboutImg, {
        yPercent: 12,
        ease: 'none',
        scrollTrigger: {
          trigger: '#ueber',
          start: 'top bottom',
          end: 'bottom top',
          scrub: true
        }
      });
    }
  }

  function initLenis(){
    if(!window.Lenis) return;
    if(window.__azkLenis) return;

    // Avoid double-smoothing (CSS + Lenis)
    try{ document.documentElement.style.scrollBehavior = 'auto'; }catch(e){}

    const lenis = new window.Lenis({
      lerp: 0.1,
      smoothWheel: true,
      normalizeWheel: true,
      wheelMultiplier: 1,
      touchMultiplier: 2
    });
    window.__azkLenis = lenis;

    if(window.ScrollTrigger){
      lenis.on('scroll', ()=>window.ScrollTrigger.update());
    }

    const headerOffset = () => {
      const header = document.querySelector('header');
      return header ? (header.offsetHeight + 16) : 0;
    };

    document.addEventListener('click', (e)=>{
      const a = e.target?.closest?.('a[href^="#"]');
      if(!a) return;
      const href = a.getAttribute('href') || '';
      if(href === '#' || href === '#!') return;
      const id = href.slice(1);
      if(!id) return;
      const target = document.getElementById(id);
      if(!target) return;

      e.preventDefault();
      try{ history.pushState(null, '', href); }catch(e){}
      lenis.scrollTo(target, { offset: -headerOffset() });

      // Keep skip-links accessible by moving focus.
      try{
        const hadTabIndex = target.hasAttribute('tabindex');
        if(!hadTabIndex) target.setAttribute('tabindex','-1');
        target.focus({preventScroll:true});
        if(!hadTabIndex){
          target.addEventListener('blur', ()=>target.removeAttribute('tabindex'), {once:true});
        }
      }catch(e){}
    });

    if(window.gsap?.ticker){
      window.gsap.ticker.add((t)=>lenis.raf(t * 1000));
      window.gsap.ticker.lagSmoothing(0);
    }else{
      const raf = (time) => { lenis.raf(time); requestAnimationFrame(raf); };
      requestAnimationFrame(raf);
    }
  }

  initLenis();
  initScrollProgress();
  initParallax();

  window.addEventListener('load', requestScrollTriggerRefresh, { once:true });
})();

/* ===== ENHANCED GSAP ANIMATIONS ===== */
(()=>{
  if(prefersReducedMotion()) return;
  if(!window.gsap || !window.ScrollTrigger) return;

  const gsap = window.gsap;
  const ScrollTrigger = window.ScrollTrigger;

  // Helper: Check if element has reveal class
  const hasReveal = (el) => el && el.classList && el.classList.contains('reveal');

  // 1. Stagger Animation für Vehicle Cards (nur wenn KEINE reveal-Klasse)
  document.addEventListener('DOMContentLoaded', () => {
    const observer = new MutationObserver((mutations) => {
      mutations.forEach((mutation) => {
        mutation.addedNodes.forEach((node) => {
          if (node.classList && node.classList.contains('vehicle-card') && !hasReveal(node)) {
            gsap.from(node, {
              opacity: 0,
              y: 50,
              scale: 0.94,
              duration: 0.9,
              ease: 'power3.out',
              clearProps: 'transform,opacity'
            });
          }
        });
      });
    });

    const gridEl = document.getElementById('vehiclesGrid');
    if (gridEl) {
      observer.observe(gridEl, { childList: true });
    }
  });

  // 2. Hero Section Animation - DEAKTIVIERT (hero verwendet reveal-Klassen)
  // Hero-Elemente verwenden bereits das CSS-basierte reveal-System

  // 3. Navigation Stagger Animation (beim Laden)
  setTimeout(() => {
    const navLinks = document.querySelectorAll('.nav-link:not(.reveal)');
    if (navLinks.length) {
      gsap.from(navLinks, {
        opacity: 0,
        y: -10,
        duration: 0.6,
        stagger: 0.08,
        ease: 'power2.out',
        clearProps: 'all'
      });
    }
  }, 200);

  // 4. Service Icons - Rotation on Hover + Pulse on Scroll-In
  document.querySelectorAll('.service-icon-modern, .service-icon-large').forEach(icon => {
    icon.addEventListener('mouseenter', () => {
      gsap.to(icon, {
        rotation: 360,
        duration: 0.7,
        ease: 'back.out(1.5)'
      });
    });

    // Pulse animation beim Scroll-In
    if (!hasReveal(icon.closest('.service-card-modern'))) {
      ScrollTrigger.create({
        trigger: icon,
        start: 'top 85%',
        once: true,
        onEnter: () => {
          gsap.fromTo(icon,
            { scale: 0.8, opacity: 0 },
            {
              scale: 1,
              opacity: 1,
              duration: 0.6,
              ease: 'elastic.out(1, 0.6)',
              clearProps: 'all'
            }
          );
        }
      });
    }
  });

  // 5. Subtle Price Pills Animation - NUR wenn KEIN reveal
  const animatePricePills = () => {
    document.querySelectorAll('.pricePill').forEach(pill => {
      if (!pill.dataset.animated && !hasReveal(pill)) {
        pill.dataset.animated = 'true';
        gsap.from(pill, {
          opacity: 0,
          scale: 0.85,
          y: -10,
          duration: 0.5,
          ease: 'power2.out',
          delay: 0.3,
          clearProps: 'transform,opacity'
        });
      }
    });
  };

  // Animiere initial geladene Pills
  document.addEventListener('DOMContentLoaded', () => {
    setTimeout(animatePricePills, 100);
  });

  // Beobachte neue Pills
  const priceObserver = new MutationObserver(() => {
    animatePricePills();
  });

  const grid = document.getElementById('vehiclesGrid');
  if (grid) {
    priceObserver.observe(grid, { childList: true, subtree: true });
  }

  // 6. Subtle Button Hover Effects
  const buttons = document.querySelectorAll('.btn-primary, .btn-outline');
  buttons.forEach(button => {
    // Sanfter Scale on Hover
    button.addEventListener('mouseenter', () => {
      gsap.to(button, {
        scale: 1.03,
        duration: 0.3,
        ease: 'power2.out'
      });
    });

    button.addEventListener('mouseleave', () => {
      gsap.to(button, {
        scale: 1,
        duration: 0.4,
        ease: 'power2.inOut'
      });
    });

    // Subtile Glow-Animation on Click
    button.addEventListener('click', () => {
      gsap.timeline()
        .to(button, {
          scale: 0.97,
          duration: 0.1,
          ease: 'power2.in'
        })
        .to(button, {
          scale: 1.03,
          duration: 0.3,
          ease: 'elastic.out(1, 0.5)'
        });
    });
  });

  // 7. Number Counter Animation - NUR wenn KEIN reveal
  const stats = document.querySelectorAll('[data-count]');
  stats.forEach(stat => {
    if (!hasReveal(stat)) {
      ScrollTrigger.create({
        trigger: stat,
        start: 'top 80%',
        once: true,
        onEnter: () => {
          const target = parseInt(stat.dataset.count);
          gsap.to(stat, {
            duration: 2.5,
            innerText: target,
            snap: { innerText: 1 },
            ease: 'power2.out',
            onUpdate: function() {
              stat.innerText = Math.ceil(this.targets()[0].innerText);
            }
          });
        }
      });
    }
  });

  // 8. Subtle Card Lift on Hover (ohne Tilt)
  document.querySelectorAll('.modern-card, .vehicle-card').forEach(card => {
    card.addEventListener('mouseenter', () => {
      gsap.to(card, {
        y: -4,
        duration: 0.3,
        ease: 'power2.out'
      });
    });

    card.addEventListener('mouseleave', () => {
      gsap.to(card, {
        y: 0,
        duration: 0.4,
        ease: 'power2.inOut'
      });
    });
  });

  // 9. Back to Top Button - Smooth Scale Animation
  const backToTopBtn = document.getElementById('backToTop');
  if (backToTopBtn) {
    ScrollTrigger.create({
      start: 'top -200',
      end: 'max',
      onUpdate: (self) => {
        if (self.direction === 1 && self.progress > 0.1) {
          gsap.to(backToTopBtn, {
            scale: 1,
            opacity: 1,
            duration: 0.3,
            ease: 'back.out(1.7)'
          });
        } else if (self.direction === -1 && self.progress < 0.1) {
          gsap.to(backToTopBtn, {
            scale: 0.8,
            opacity: 0,
            duration: 0.3,
            ease: 'power2.in'
          });
        }
      }
    });

    backToTopBtn.addEventListener('mouseenter', () => {
      gsap.to(backToTopBtn, {
        scale: 1.15,
        rotation: 360,
        duration: 0.5,
        ease: 'back.out(2)'
      });
    });

    backToTopBtn.addEventListener('mouseleave', () => {
      gsap.to(backToTopBtn, {
        scale: 1,
        rotation: 0,
        duration: 0.4,
        ease: 'power2.out'
      });
    });
  }

})();

/* ===== EASTER EGGS ===== */
(()=>{
  // Konami Code: ↑ ↑ ↓ ↓ ← → ← → B A
  const konamiCode = ['ArrowUp', 'ArrowUp', 'ArrowDown', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'ArrowLeft', 'ArrowRight', 'b', 'a'];
  let konamiIndex = 0;

  document.addEventListener('keydown', (e) => {
    if (e.key.toLowerCase() === konamiCode[konamiIndex].toLowerCase()) {
      konamiIndex++;
      if (konamiIndex === konamiCode.length) {
        activateEasterEgg();
        konamiIndex = 0;
      }
    } else {
      konamiIndex = 0;
    }
  });

  function activateEasterEgg() {
    const cards = document.querySelectorAll('.vehicle-card');
    if (!cards.length || !window.gsap) return;

    cards.forEach((card, index) => {
      window.gsap.to(card, {
        rotation: 360 * 2,
        scale: 1.2,
        duration: 1,
        ease: 'back.inOut(2)',
        delay: index * 0.05,
        yoyo: true,
        repeat: 1,
        onComplete: () => {
          window.gsap.set(card, { rotation: 0, scale: 1 });
        }
      });
    });

    // Konfetti-Effekt simulieren
    const colors = ['#ed804d', '#ff9d6d', '#c86a3f', '#ffd9c7'];
    for (let i = 0; i < 50; i++) {
      const confetti = document.createElement('div');
      confetti.style.cssText = `
        position: fixed;
        width: 10px;
        height: 10px;
        background: ${colors[Math.floor(Math.random() * colors.length)]};
        top: -20px;
        left: ${Math.random() * 100}%;
        border-radius: 50%;
        pointer-events: none;
        z-index: 9999;
      `;
      document.body.appendChild(confetti);

      window.gsap.to(confetti, {
        y: window.innerHeight + 20,
        x: (Math.random() - 0.5) * 200,
        rotation: Math.random() * 720,
        opacity: 0,
        duration: 2 + Math.random() * 2,
        ease: 'power2.in',
        onComplete: () => confetti.remove()
      });
    }

  }

  // Double-click auf Logo
  const logo = document.querySelector('.header-logo');
  if (logo) {
    let clickCount = 0;
    let clickTimer = null;

    logo.addEventListener('click', () => {
      clickCount++;
      clearTimeout(clickTimer);

      if (clickCount === 3) {
        if (window.gsap) {
          window.gsap.to(logo, {
            rotation: 360 * 3,
            scale: 1.5,
            duration: 1,
            ease: 'back.inOut(2)',
            yoyo: true,
            repeat: 1,
            onComplete: () => {
              window.gsap.set(logo, { rotation: 0, scale: 1 });
            }
          });
        }
        clickCount = 0;
      } else {
        clickTimer = setTimeout(() => {
          clickCount = 0;
        }, 500);
      }
    });
  }
})();



