/* Bike Bazaar accessibility toolbar. No dependencies.
   Include once, before </body>: <script src="js/a11y-toolbar.js" defer></script>
   Keyboard: Alt+Shift+A opens or closes, Escape closes. */
(() => {
  'use strict';
  const KEY = 'bb-a11y', root = document.documentElement;
  const TOGGLES = {
    contrast: ['High contrast', 'bb-high-contrast'],
    grayscale: ['Grayscale', 'bb-grayscale'],
    links: ['Underline links', 'bb-underline-links'],
    headings: ['Mark headings', 'bb-highlight-headings'],
    font: ['Readable font', 'bb-readable-font'],
    spacing: ['Text spacing', 'bb-text-spacing'],
    focus: ['Strong focus', 'bb-focus-highlight'],
    cursor: ['Big cursor', 'bb-big-cursor'],
    guide: ['Reading guide', 'bb-reading-guide-on'],
    mask: ['Reading mask', 'bb-reading-mask-on'],
    motion: ['Stop motion', 'bb-reduced-motion'],
    images: ['Hide images', 'bb-hide-images']
  };
  const PROFILES = {
    'Low vision': { scale: 130, contrast: true, focus: true, cursor: true, links: true },
    'Dyslexia': { scale: 110, font: true, spacing: true, guide: true },
    'Keyboard user': { focus: true, links: true },
    'Calm reading': { motion: true, mask: true }
  };
  const SCALES = [90, 100, 112.5, 125, 150, 175, 200];
  const calm = matchMedia('(prefers-reduced-motion: reduce)');
  const DEFAULTS = { scale: 100, theme: 'system', rate: 1, motion: calm.matches };
  const OLD_KEY = 'bb-accessibility-preferences';
  const OLD_NAMES = { highContrast: 'contrast', underlineLinks: 'links', readableFont: 'font',
    textSpacing: 'spacing', focusHighlight: 'focus', reduceMotion: 'motion' };
  const darkQuery = matchMedia('(prefers-color-scheme: dark)');

  let state = { ...DEFAULTS };
  try {
    const saved = JSON.parse(localStorage.getItem(KEY));
    const old = JSON.parse(localStorage.getItem(OLD_KEY));
    if (saved) state = { ...state, ...saved };
    else if (old) { // carry over settings from the previous toolbar
      if (old.theme) state.theme = old.theme;
      if (SCALES.includes(old.textScale * 100)) state.scale = old.textScale * 100;
      for (const [from, to] of Object.entries(OLD_NAMES)) if (from in old) state[to] = old[from] === true;
    }
  } catch { /* storage blocked */ }

  document.querySelectorAll('.bb-accessibility').forEach(el => el.remove()); // old markup

  const btn = (attrs, text) => `<button type="button" ${attrs}>${text}</button>`;
  const wrap = document.createElement('div');
  wrap.className = 'bb-accessibility';
  wrap.innerHTML = `
  <section class="bb-accessibility-panel" id="bb-a11y-panel" role="dialog" aria-labelledby="bb-a11y-title" hidden>
    <div class="bb-a11y-head"><h2 id="bb-a11y-title">Accessibility</h2>${btn('data-act="close"', 'Close')}</div>
    <h3>Quick profiles</h3>
    <div class="bb-a11y-grid">${Object.keys(PROFILES).map(p => btn(`data-profile="${p}"`, p)).join('')}</div>
    <h3>Text size</h3>
    <div class="bb-a11y-row">${btn('data-act="smaller" aria-label="Decrease text size"', 'A−')}
      <output aria-live="polite" style="text-align:center"></output>
      ${btn('data-act="bigger" aria-label="Increase text size"', 'A+')}</div>
    <h3><label for="bb-a11y-theme">Theme</label></h3>
    <select id="bb-a11y-theme"><option value="system">Match my device</option><option value="light">Classic light</option>
      <option value="dark">Classic dark</option><option value="modern">Blue light</option><option value="dark-modern">Blue dark</option></select>
    <h3>Display and reading</h3>
    <div class="bb-a11y-grid">${Object.entries(TOGGLES).map(([k, [label]]) => btn(`data-toggle="${k}" aria-pressed="false"`, label)).join('')}</div>
    <h3>Read aloud</h3>
    <div class="bb-a11y-grid">${btn('data-act="read"', 'Read page or selection')}${btn('data-act="pause"', 'Pause or resume')}
      ${btn('data-act="stop"', 'Stop')}<select aria-label="Reading speed"><option value="0.75">Slow</option><option value="1">Normal speed</option><option value="1.4">Fast</option></select></div>
    <p class="bb-a11y-note" role="status"></p>
    <h3>Jump to a section</h3>
    ${btn('data-act="outline" aria-expanded="false"', 'Show page headings')}
    <ul class="bb-a11y-outline"></ul>
    <div style="margin-top:1rem">${btn('data-act="reset"', 'Reset all settings')}</div>
    <p class="bb-a11y-note">Shortcut: Alt+Shift+A</p>
  </section>
  <button type="button" class="bb-accessibility-toggle" aria-label="Accessibility settings" aria-expanded="false" aria-controls="bb-a11y-panel">
    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="4" r="2"/><path d="M3 7.5l6 1.2V13l-2 8 2 .6L12 15l3 6.6 2-.6-2-8V8.7l6-1.2-.4-2L12 7 3.4 5.5z"/></svg>
  </button>`;

  const guide = Object.assign(document.createElement('div'), { className: 'bb-reading-guide' });
  const mask = Object.assign(document.createElement('div'), { className: 'bb-reading-mask' });
  document.body.append(guide, mask, wrap);

  const $ = s => wrap.querySelector(s);
  const panel = $('.bb-accessibility-panel'), opener = $('.bb-accessibility-toggle');
  const themeSelect = $('#bb-a11y-theme'), rateSelect = $('[aria-label="Reading speed"]');
  const status = $('[role="status"]'), outline = $('.bb-a11y-outline');

  function apply() {
    const theme = state.theme === 'system' ? (darkQuery.matches ? 'dark' : 'light') : state.theme;
    ['light', 'dark', 'modern', 'dark-modern'].forEach(t => root.classList.toggle(`bb-theme-${t}`, t === theme));
    root.setAttribute('data-bs-theme', theme.startsWith('dark') ? 'dark' : 'light');
    root.style.fontSize = state.scale === 100 ? '' : `${state.scale}%`;
    for (const [k, [, cls]] of Object.entries(TOGGLES)) {
      root.classList.toggle(cls, !!state[k]);
      $(`[data-toggle="${k}"]`).setAttribute('aria-pressed', !!state[k]);
    }
    if (state.motion) {
      document.querySelectorAll('video').forEach(v => v.pause());
      document.querySelectorAll('.carousel').forEach(c => window.bootstrap?.Carousel.getInstance(c)?.pause());
    }
    $('output').textContent = `${state.scale}%`;
    themeSelect.value = state.theme;
    rateSelect.value = state.rate;
    try { localStorage.setItem(KEY, JSON.stringify(state)); } catch { /* not saved */ }
  }

  function open(show) {
    panel.hidden = !show;
    opener.setAttribute('aria-expanded', show);
    if (show) $('[data-act="close"]').focus(); else if (wrap.contains(document.activeElement)) opener.focus();
  }

  const synth = window.speechSynthesis;
  function read() {
    if (!synth) { status.textContent = 'This browser cannot read aloud.'; return; }
    synth.cancel();
    const main = document.querySelector('main') || document.body;
    const text = String(getSelection()).trim() || main.innerText;
    // Short chunks: some browsers stop long utterances part way.
    const chunks = text.match(/[^.!?۔\n]{1,200}[.!?۔]?/g) || [];
    chunks.filter(c => c.trim()).forEach(c => {
      const u = new SpeechSynthesisUtterance(c);
      u.lang = root.lang || 'en';
      u.rate = state.rate;
      synth.speak(u);
    });
    status.textContent = 'Reading.';
  }

  function toggleOutline(button) {
    const show = button.getAttribute('aria-expanded') !== 'true';
    button.setAttribute('aria-expanded', show);
    outline.replaceChildren();
    if (!show) return;
    document.querySelectorAll('h1, h2, h3').forEach(h => {
      if (wrap.contains(h) || !h.offsetParent) return;
      const li = document.createElement('li'), b = document.createElement('button');
      b.type = 'button';
      b.textContent = h.textContent.trim();
      b.onclick = () => { open(false); h.tabIndex = -1; h.focus(); h.scrollIntoView({ block: 'start' }); };
      li.append(b);
      outline.append(li);
    });
  }

  opener.addEventListener('click', () => open(panel.hidden));
  panel.addEventListener('click', e => {
    const b = e.target.closest('button');
    if (!b) return;
    const { act, toggle, profile } = b.dataset;
    if (toggle) state[toggle] = !state[toggle];
    else if (profile) state = { ...DEFAULTS, theme: state.theme, rate: state.rate, ...PROFILES[profile] };
    else if (act === 'bigger') state.scale = SCALES.find(s => s > state.scale) ?? 200;
    else if (act === 'smaller') state.scale = [...SCALES].reverse().find(s => s < state.scale) ?? 90;
    else if (act === 'reset') { state = { ...DEFAULTS }; synth?.cancel(); status.textContent = 'Settings reset.'; }
    else if (act === 'close') return open(false);
    else if (act === 'read') return read();
    else if (act === 'pause') return synth && (synth.paused ? synth.resume() : synth.pause());
    else if (act === 'stop') { synth?.cancel(); status.textContent = 'Stopped.'; return; }
    else if (act === 'outline') return toggleOutline(b);
    else return;
    apply();
  });
  themeSelect.addEventListener('change', () => { state.theme = themeSelect.value; apply(); });
  rateSelect.addEventListener('change', () => { state.rate = Number(rateSelect.value); apply(); });

  document.addEventListener('keydown', e => {
    if (e.altKey && e.shiftKey && e.code === 'KeyA') { e.preventDefault(); open(panel.hidden); }
    else if (e.key === 'Escape' && !panel.hidden) open(false);
  });
  document.addEventListener('pointerdown', e => { if (!panel.hidden && !wrap.contains(e.target)) open(false); });

  function follow(y) {
    guide.style.top = `${y + 12}px`;
    mask.style.background = `linear-gradient(to bottom, rgba(0,0,0,.6) ${y - 60}px, transparent ${y - 60}px ${y + 60}px, rgba(0,0,0,.6) ${y + 60}px)`;
  }
  follow(innerHeight / 3);
  document.addEventListener('pointermove', e => follow(e.clientY), { passive: true });
  document.addEventListener('focusin', e => { if (!wrap.contains(e.target)) follow(e.target.getBoundingClientRect().top + 10); });
  darkQuery.addEventListener('change', apply);
  addEventListener('pagehide', () => synth?.cancel());
  apply();
})();
