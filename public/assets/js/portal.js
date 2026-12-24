/* UHSAF portal interactions + animated ambient background */
(function () {
  const html = document.documentElement;
  const savedTheme = localStorage.getItem('uhsaf-theme') || 'dark';
  html.setAttribute('data-theme', savedTheme);

  // Ambient particle network canvas
  const canvas = document.getElementById('ambient-canvas');
  if (canvas && canvas.getContext) {
    const ctx = canvas.getContext('2d');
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

  // Mouse glow
  const glow = document.getElementById('cursor-glow');
  if (glow) {
    window.addEventListener('mousemove', e => {
      glow.style.left = e.clientX + 'px';
      glow.style.top = e.clientY + 'px';
    }, { passive: true });
  }

  // Theme toggle
  document.querySelectorAll('[data-theme-toggle]').forEach(btn => {
    const sync = () => {
      const t = html.getAttribute('data-theme');
      btn.textContent = t === 'dark' ? '☀ Light' : '☾ Dark';
      btn.title = 'Switch to ' + (t === 'dark' ? 'light' : 'dark') + ' theme';
    };
    sync();
    btn.addEventListener('click', () => {
      const next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      html.setAttribute('data-theme', next);
      localStorage.setItem('uhsaf-theme', next);
      sync();
    });
  });

  // Sidebar toggle
  const sidebar = document.getElementById('sidebar');
  document.querySelectorAll('[data-sidebar-toggle]').forEach(btn => {
    btn.addEventListener('click', () => sidebar && sidebar.classList.toggle('collapsed'));
  });

  // Modal dialogs
  window.openModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.hidden = false;
  };
  window.closeModal = function (id) {
    const el = document.getElementById(id);
    if (el) el.hidden = true;
  };
  document.querySelectorAll('[data-close-modal]').forEach(btn => {
    btn.addEventListener('click', () => closeModal(btn.dataset.closeModal));
  });
  document.querySelectorAll('.modal-backdrop').forEach(bg => {
    bg.addEventListener('click', e => { if (e.target === bg) bg.hidden = true; });
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') document.querySelectorAll('.modal-backdrop').forEach(b => b.hidden = true);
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
      const ico = btn.querySelector('.spin') || document.createElement('span');
      ico.className = 'spin'; ico.textContent = '↻';
      if (!btn.contains(ico)) btn.prepend(ico);
      window.location.reload();
    });
  });

  // Delete confirmation
  document.querySelectorAll('[data-confirm]').forEach(form => {
    form.addEventListener('submit', e => {
      if (!confirm(form.dataset.confirm || 'Delete this record?')) e.preventDefault();
    });
  });

  // Notification badge polling (20s, like field_app DeviceNotificationSync)
  const badge = document.getElementById('notif-count');
  if (badge && window.UHSAF_NOTIF_URL) {
    let polling = false;
    const poll = async () => {
      if (document.hidden || polling) return;
      polling = true;
      try {
        const r = await fetch(window.UHSAF_NOTIF_URL, { credentials: 'same-origin' });
        if (!r.ok) return;
        const j = await r.json();
        badge.textContent = String(j.unread ?? 0);
        badge.hidden = !(j.unread > 0);
      } catch (_) {} finally { polling = false; }
    };
    poll();
    setInterval(poll, Math.max(120000, window.UHSAF_POLL_MS || 120000));
  }
})();
