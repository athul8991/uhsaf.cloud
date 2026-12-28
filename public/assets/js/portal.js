/* UHSAF portal interactions + animated ambient background */
(function () {
  const html = document.documentElement;

  const esc = (v) => (window.CSS && CSS.escape) ? CSS.escape(v) : String(v).replace(/[^a-zA-Z0-9_\-]/g, '\\$&');

  // Modal dialogs
  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (el) {
      if (el.classList.contains('modal-backdrop') && el.parentNode !== document.body) {
        document.body.appendChild(el);
      }
      el.hidden = false;
    }
  };
  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.hidden = true;
  };
  document.querySelectorAll('[data-close-modal]').forEach(btn => {
    btn.addEventListener('click', () => window.closeModal(btn.dataset.closeModal));
  });
  document.querySelectorAll('.modal-backdrop').forEach(bg => {
    bg.addEventListener('click', e => { if (e.target === bg) bg.hidden = true; });
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') document.querySelectorAll('.modal-backdrop').forEach(b => b.hidden = true);
  });

  // Open modals from buttons without changing the URL (clean routes, no ?new=1 / ?edit=).
  document.querySelectorAll('[data-open-modal]').forEach(btn => {
    btn.addEventListener('click', () => {
      try {
        const id = btn.dataset.openModal;
        const modal = document.getElementById(id);
        if (!modal) return;
        const form = modal.querySelector('form');
        let fill = {};
        if (btn.dataset.fill) {
          try { fill = JSON.parse(btn.dataset.fill); } catch (_) { fill = {}; }
        }
        if (form && btn.dataset.reset === '1') form.reset();
        Object.entries(fill).forEach(([name, value]) => {
          if (name.startsWith('_')) {
            const textEl = modal.querySelector('#' + esc(name)) || document.getElementById(name);
            if (textEl) {
              const val = value == null ? '' : String(value);
              if (textEl.tagName === 'IMG') {
                textEl.src = val;
              } else if (['INPUT', 'TEXTAREA', 'SELECT'].includes(textEl.tagName)) {
                textEl.value = val;
              } else {
                textEl.textContent = val;
              }
            }
            return;
          }
          if (!form) return;
          const fields = form.querySelectorAll('[name="' + esc(name) + '"]');
          fields.forEach(field => {
            if (field.type === 'checkbox' || field.type === 'radio') {
              field.checked = value === true || String(value) === String(field.value);
            } else {
              field.value = value == null ? '' : String(value);
            }
          });
        });
        if (form && btn.dataset.actionValue) {
          const action = form.querySelector('input[name="action"]');
          if (action) action.value = btn.dataset.actionValue;
        }
        const mode = btn.dataset.modeOnly || (btn.dataset.mode === 'edit' || btn.dataset.mode === 'reset' ? 'edit' : 'create');
        modal.querySelectorAll('[data-mode-only]').forEach(el => {
          const visible = el.dataset.modeOnly.split(' ').includes(mode);
          el.hidden = !visible;
          el.style.display = visible ? (el.dataset.modeDisplay || '') : 'none';
          el.querySelectorAll('input,select,textarea').forEach(c => { c.disabled = !visible; });
        });
        const heading = modal.querySelector('header h3');
        if (heading && btn.dataset.title) heading.textContent = btn.dataset.title;
        const submit = form && form.querySelector('footer [type="submit"]');
        if (submit && btn.dataset.submitLabel) submit.textContent = btn.dataset.submitLabel;
        window.openModal(id);
        if (btn.dataset.focus) {
          const key = btn.dataset.focus;
          const target = document.getElementById(key) || (form && form.querySelector('[name="' + esc(key) + '"]'));
          if (target) setTimeout(() => target.focus(), 30);
        }
      } catch (err) {
        console.error('UHSAF modal open failed', err);
        try { window.openModal(btn.dataset.openModal); } catch (_) {}
      }
    });
  });

  // Theme storage can be unavailable in private/restricted browsing.
  let savedTheme = 'dark';
  try { savedTheme = localStorage.getItem('uhsaf-theme') || 'dark'; } catch (_) {}
  html.setAttribute('data-theme', savedTheme);

  // Theme toggle (bound early so ambient/canvas issues can never disable it)
  const themeButtons = document.querySelectorAll('[data-theme-toggle]');
  const syncThemeButtons = () => {
    const t = html.getAttribute('data-theme') || 'dark';
    themeButtons.forEach(btn => {
      btn.textContent = t === 'dark' ? 'Light' : 'Dark';
      btn.title = 'Switch to ' + (t === 'dark' ? 'light' : 'dark') + ' theme';
    });
  };
  themeButtons.forEach(btn => {
    btn.addEventListener('click', () => {
      const next = (html.getAttribute('data-theme') || 'dark') === 'dark' ? 'light' : 'dark';
      html.setAttribute('data-theme', next);
      try { localStorage.setItem('uhsaf-theme', next); } catch (_) {}
      syncThemeButtons();
    });
  });
  syncThemeButtons();

  // Ambient particle network canvas
  try {
  const canvas = document.getElementById('ambient-canvas');
  let ctx = null;
  try { if (canvas && canvas.getContext) ctx = canvas.getContext('2d'); } catch (_) {}
  if (ctx) {
    let w, h, dots = [], mx = -999, my = -999;
    const resize = () => {
      w = canvas.width = window.innerWidth;
      h = canvas.height = window.innerHeight;
      const count = Math.min(55, Math.max(20, Math.floor(w * h / 26000)));
      dots = Array.from({ length: count }, () => ({
        x: Math.random() * w, y: Math.random() * h,
        vx: (Math.random() - .5) * .28, vy: (Math.random() - .5) * .28,
        r: Math.random() * 1.6 + .8
      }));
    };
    resize();
    window.addEventListener('resize', resize);
    window.addEventListener('mousemove', e => { mx = e.clientX; my = e.clientY; });
    const tick = () => {
      ctx.clearRect(0, 0, w, h);
      const dark = html.getAttribute('data-theme') === 'dark';
      const line = dark ? '233,154,39' : '8,46,86';
      for (const d of dots) {
        d.x += d.vx; d.y += d.vy;
        if (d.x < 0 || d.x > w) d.vx *= -1;
        if (d.y < 0 || d.y > h) d.vy *= -1;
        ctx.fillStyle = `rgba(${line},${dark ? .30 : .18})`;
        ctx.beginPath(); ctx.arc(d.x, d.y, d.r, 0, Math.PI * 2); ctx.fill();
        for (const o of dots) {
          const dist = Math.hypot(d.x - o.x, d.y - o.y);
          if (dist < 110) {
            ctx.strokeStyle = `rgba(${line},${(1 - dist / 110) * (dark ? .12 : .09)})`;
            ctx.lineWidth = .6;
            ctx.beginPath(); ctx.moveTo(d.x, d.y); ctx.lineTo(o.x, o.y); ctx.stroke();
          }
        }
        const md = Math.hypot(d.x - mx, d.y - my);
        if (md < 150) {
          ctx.strokeStyle = `rgba(233,154,39,${(1 - md / 150) * .35})`;
          ctx.beginPath(); ctx.moveTo(d.x, d.y); ctx.lineTo(mx, my); ctx.stroke();
        }
      }
      requestAnimationFrame(tick);
    };
    tick();
  }
  } catch (_) {}

  // Mouse glow
  const glow = document.getElementById('cursor-glow');
  if (glow) {
    window.addEventListener('mousemove', e => {
      glow.style.left = e.clientX + 'px';
      glow.style.top = e.clientY + 'px';
    }, { passive: true });
  }

  // Sidebar toggle
  const sidebar = document.getElementById('sidebar');
  document.querySelectorAll('[data-sidebar-toggle]').forEach(btn => {
    btn.addEventListener('click', () => sidebar && sidebar.classList.toggle('collapsed'));
  });

  // Card tilt (subtle, matching landing 3D tilt)
  document.querySelectorAll('.card.tilt').forEach(card => {
    card.addEventListener('mousemove', e => {
      const r = card.getBoundingClientRect();
      const x = (e.clientX - r.left) / r.width - .5;
      const y = (e.clientY - r.top) / r.height - .5;
      card.style.transform = `perspective(700px) rotateX(${-y * 2}deg) rotateY(${x * 2}deg) translateY(-3px)`;
    });
    card.addEventListener('mouseleave', () => { card.style.transform = ''; });
  });

  // Refresh buttons
  document.querySelectorAll('[data-refresh]').forEach(btn => {
    btn.addEventListener('click', () => {
      try {
        const ico = btn.querySelector('.spin') || document.createElement('span');
        ico.className = 'spin'; ico.textContent = '...';
        if (!btn.contains(ico)) btn.prepend(ico);
      } catch (_) {}
      window.location.reload();
    });
  });

  // Delete confirmation
  document.querySelectorAll('[data-confirm]').forEach(form => {
    form.addEventListener('submit', e => {
      if (!confirm(form.dataset.confirm || 'Delete this record?')) e.preventDefault();
    });
  });

  // Real-time-ish notification polling (badge + toast + page refresh on new items)
  const badge = document.getElementById('notif-count');
  if (badge && window.UHSAF_NOTIF_URL) {
    let polling = false;
    let lastUnread = parseInt((badge.textContent || '0').replace(/[^0-9]/g, ''), 10) || 0;
    let lastLatestId = null;
    let first = true;
    const shouldRefresh = /\/(notifications|leaves|tasks|attendance|visits|dashboard|grievances)(\/|$)/.test(window.location.pathname);

    const showToast = (msg, href) => {
      const t = document.createElement(href ? 'a' : 'div');
      t.className = 'notif-toast';
      t.textContent = msg;
      if (href) { t.href = href; t.style.textDecoration = 'none'; t.style.color = 'inherit'; t.style.display = 'block'; }
      Object.assign(t.style, {
        position: 'fixed', right: '18px', bottom: '18px', zIndex: '9999',
        background: 'rgba(15,118,110,.96)', color: '#fff', padding: '12px 16px',
        borderRadius: '12px', boxShadow: '0 10px 28px rgba(0,0,0,.22)',
        font: '600 13px/1.4 inherit', maxWidth: '320px'
      });
      document.body.appendChild(t);
      setTimeout(() => t.remove(), 4500);
    };

    const poll = async () => {
      if (polling || document.hidden) return;
      polling = true;
      try {
        const res = await fetch(window.UHSAF_NOTIF_URL, { credentials: 'same-origin', cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        const unread = parseInt(data.unread || 0, 10) || 0;
        const latestId = data.latest_id != null ? String(data.latest_id) : null;
        const title = (data.latest_title || 'New notification').toString();
        const link = (data.latest_link || '').toString();

        if (unread > 0) {
          badge.hidden = false;
          badge.textContent = unread > 99 ? '99+' : String(unread);
        } else {
          badge.hidden = true;
          badge.textContent = '0';
        }

        const hasNew = !first && ((latestId && lastLatestId && latestId !== lastLatestId) || unread > lastUnread);
        if (hasNew) {
          showToast(title, link || window.UHSAF_NOTIF_PAGE || '');
          if (shouldRefresh && !window.__uhsafModalOpen && !document.querySelector('.modal-backdrop:not([hidden])')) {
            window.location.reload();
            return;
          }
        }
        lastUnread = unread;
        if (latestId) lastLatestId = latestId;
        first = false;
      } catch (_) {
        // ignore transient polling failures
      } finally {
        polling = false;
      }
    };

    setInterval(poll, 15000);
    window.addEventListener('focus', poll);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
  }
})();
