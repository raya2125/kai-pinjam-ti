document.addEventListener('DOMContentLoaded', () => {
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const clockEl = document.getElementById('liveWibClock');
  if (clockEl) {
    const updateClock = () => {
      const now = new Date();
      const hh = String(now.getHours()).padStart(2, '0');
      const mm = String(now.getMinutes()).padStart(2, '0');
      clockEl.textContent = `${hh}:${mm} WIB`;
    };
    updateClock();
    setInterval(updateClock, 15000);
  }

  if (!reduced) {
    document.querySelectorAll('.kpi-val, .status-summary-num, .login-fact-val').forEach((el) => {
      const raw = el.textContent.trim();
      const target = parseInt(raw, 10);
      if (Number.isNaN(target) || String(target) !== raw || target <= 0) return;
      const start = performance.now();
      const duration = 640;
      const step = (now) => {
        const t = Math.min(1, (now - start) / duration);
        const eased = 1 - Math.pow(1 - t, 3);
        el.textContent = String(Math.round(target * eased));
        if (t < 1) requestAnimationFrame(step);
        else el.textContent = String(target);
      };
      el.textContent = '0';
      requestAnimationFrame(step);
    });

    document.querySelectorAll('.kpi-card, .device-card, .demo-btn').forEach((card) => {
      card.addEventListener('pointermove', (ev) => {
        const r = card.getBoundingClientRect();
        card.style.setProperty('--mx', `${ev.clientX - r.left}px`);
        card.style.setProperty('--my', `${ev.clientY - r.top}px`);
      }, { passive: true });
    });
  }

  const searchInput = document.getElementById('globalSearchInput');
  if (searchInput) {
    document.addEventListener('keydown', (e) => {
      const tag = document.activeElement ? document.activeElement.tagName : '';
      if (e.key === '/' && tag !== 'INPUT' && tag !== 'TEXTAREA' && tag !== 'SELECT') {
        e.preventDefault();
        searchInput.focus();
      }
    });
  }

  const toggleBtn = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  if (toggleBtn && sidebar && backdrop) {
    const closeNav = () => {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    };
    toggleBtn.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('open');
    });
    backdrop.addEventListener('click', closeNav);
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (sidebar) sidebar.classList.remove('open');
      if (backdrop) backdrop.classList.remove('open');
      document.querySelectorAll('.modal-backdrop.open').forEach((m) => m.classList.remove('open'));
    }
  });

  document.querySelectorAll('.modal-backdrop').forEach((modal) => {
    modal.addEventListener('click', (e) => {
      if (e.target === modal) modal.classList.remove('open');
    });
  });

  const filterBtns = document.querySelectorAll('[data-cat-filter]');
  const cards = document.querySelectorAll('[data-device-card]');
  const countEl = document.getElementById('catalogVisibleCount');
  const catalogSearch = document.getElementById('catalogLiveSearch');

  if (cards.length) {
    let activeCat = 'all';
    const applyCatalogFilter = (reanimate) => {
      const q = ((catalogSearch ? catalogSearch.value : '') || (searchInput ? searchInput.value : '')).trim().toLowerCase();
      let visible = 0;
      cards.forEach((card) => {
        const cat = card.getAttribute('data-cat') || '';
        const text = (card.getAttribute('data-search') || '').toLowerCase();
        const catOk = activeCat === 'all' || cat === activeCat;
        const qOk = q === '' || text.includes(q);
        const show = catOk && qOk;
        card.style.display = show ? 'flex' : 'none';
        if (show) {
          if (reanimate && !reduced) {
            card.style.animation = 'none';
            void card.offsetWidth;
            card.style.animation = `riseUp 320ms cubic-bezier(0.22, 1, 0.36, 1) ${visible * 35}ms both`;
          }
          visible++;
        }
      });
      if (countEl) countEl.textContent = `${visible} perangkat`;
    };

    filterBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        filterBtns.forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        activeCat = btn.getAttribute('data-cat-filter') || 'all';
        applyCatalogFilter(true);
      });
    });

    if (catalogSearch) {
      catalogSearch.addEventListener('input', () => applyCatalogFilter(false));
    }
    if (searchInput && document.body.dataset.page === 'katalog') {
      searchInput.addEventListener('input', () => {
        if (catalogSearch) catalogSearch.value = searchInput.value;
        applyCatalogFilter(false);
      });
    }
  }

  const loanRows = document.querySelectorAll('[data-loan-row]');
  const loanSearch = document.getElementById('loanLiveSearch');
  if (loanRows.length && loanSearch) {
    const filterLoans = () => {
      const q = loanSearch.value.trim().toLowerCase();
      loanRows.forEach((row) => {
        const hay = (row.getAttribute('data-search') || '').toLowerCase();
        row.style.display = q === '' || hay.includes(q) ? '' : 'none';
      });
    };
    loanSearch.addEventListener('input', filterLoans);
    if (searchInput && document.body.dataset.page === 'peminjaman') {
      searchInput.addEventListener('input', () => {
        loanSearch.value = searchInput.value;
        filterLoans();
      });
    }
  }

  document.querySelectorAll('[data-stepper]').forEach((wrap) => {
    const input = wrap.querySelector('input');
    const dec = wrap.querySelector('[data-step="-1"]');
    const inc = wrap.querySelector('[data-step="1"]');
    if (!input) return;
    const clamp = (val) => {
      const min = parseInt(input.min || '1', 10);
      const max = input.max ? parseInt(input.max, 10) : 999;
      return Math.min(max, Math.max(min, val));
    };
    if (dec) dec.addEventListener('click', () => { input.value = String(clamp((parseInt(input.value, 10) || 1) - 1)); });
    if (inc) inc.addEventListener('click', () => { input.value = String(clamp((parseInt(input.value, 10) || 1) + 1)); });
  });

  document.querySelectorAll('[data-duration-group]').forEach((group) => {
    const startSel = group.getAttribute('data-start');
    const endSel = group.getAttribute('data-end');
    const startInput = document.querySelector(startSel);
    const endInput = document.querySelector(endSel);
    if (!startInput || !endInput) return;

    const btns = group.querySelectorAll('[data-days]');
    btns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const days = parseInt(btn.getAttribute('data-days') || '1', 10);
        const base = startInput.value ? new Date(startInput.value + 'T00:00:00') : new Date();
        base.setDate(base.getDate() + days);
        const y = base.getFullYear();
        const m = String(base.getMonth() + 1).padStart(2, '0');
        const d = String(base.getDate()).padStart(2, '0');
        endInput.value = `${y}-${m}-${d}`;
        btns.forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
      });
    });
  });

  document.querySelectorAll('[data-purpose-group]').forEach((group) => {
    const targetSel = group.getAttribute('data-target');
    const target = document.querySelector(targetSel);
    if (!target) return;
    group.querySelectorAll('[data-purpose-val]').forEach((btn) => {
      btn.addEventListener('click', () => {
        target.value = btn.getAttribute('data-purpose-val') || '';
        target.focus();
      });
    });
  });

  const catSelect = document.getElementById('fCat');
  const codeInput = document.getElementById('fCode');
  if (catSelect && codeInput && window.NEXT_CODES) {
    let manualCode = false;
    codeInput.addEventListener('input', () => { manualCode = true; });
    const fillCode = () => {
      if (manualCode && codeInput.value.trim() !== '') return;
      const suggested = window.NEXT_CODES[catSelect.value] || window.NEXT_CODES.default || '';
      if (suggested) codeInput.value = suggested;
    };
    catSelect.addEventListener('change', () => {
      manualCode = false;
      fillCode();
    });
    fillCode();
  }

  const devSelect = document.getElementById('ajukanDeviceSelect');
  const previewBox = document.getElementById('devicePreviewBox');
  if (devSelect && previewBox && window.LOAN_DEVICES) {
    const qtyInput = document.getElementById('ajukanQtyInput');
    const renderPreview = () => {
      const d = window.LOAN_DEVICES.find((item) => String(item.id) === String(devSelect.value));
      if (!d) {
        previewBox.innerHTML = `<p class="preview-empty">Pilih perangkat di formulir untuk melihat kode aset, lokasi penyimpanan, dan jumlah unit tersedia.</p>`;
        return;
      }
      if (qtyInput) {
        qtyInput.max = d.available_stock;
        if (parseInt(qtyInput.value, 10) > d.available_stock) qtyInput.value = String(d.available_stock);
      }
      previewBox.innerHTML = `
        <div class="preview-code mono">${esc(d.code)} · ${esc(d.category)}</div>
        <div class="preview-name">${esc(d.name)}</div>
        <div class="preview-model">${esc(d.brand_model)}</div>
        <dl class="preview-meta">
          <div>
            <dt>Lokasi</dt>
            <dd>${esc(d.location)}</dd>
          </div>
          <div>
            <dt>Tersedia</dt>
            <dd class="mono is-ok">${d.available_stock} dari ${d.total_stock} unit</dd>
          </div>
          <div class="span-2">
            <dt>Kondisi</dt>
            <dd>${esc(d.condition_note)}</dd>
          </div>
        </dl>
      `;
    };
    devSelect.addEventListener('change', renderPreview);
    renderPreview();
  }
});

function esc(s) {
  return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function dismissAlert(el) {
  if (!el) return;
  el.classList.add('is-leaving');
  setTimeout(() => el.remove(), 200);
}

function openModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.add('open');
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}

function openQuickLoan(dev) {
  const idEl = document.getElementById('qlDeviceId');
  const nameEl = document.getElementById('qlDeviceName');
  const metaEl = document.getElementById('qlDeviceMeta');
  const availEl = document.getElementById('qlAvailText');
  const qtyEl = document.getElementById('qlQty');
  const purposeEl = document.getElementById('qlPurpose');
  if (!idEl) return;

  idEl.value = dev.id;
  if (nameEl) nameEl.textContent = dev.name;
  if (metaEl) metaEl.textContent = `${dev.code} · ${dev.location}`;
  if (availEl) availEl.textContent = `${dev.available_stock} tersedia`;
  if (qtyEl) {
    qtyEl.value = '1';
    qtyEl.max = String(dev.available_stock);
  }
  if (purposeEl) purposeEl.value = '';
  openModal('quickLoanModal');
}
