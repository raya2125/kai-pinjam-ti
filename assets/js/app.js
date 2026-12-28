document.addEventListener('DOMContentLoaded', () => {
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
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') closeNav();
    });
  }

  const filterBtns = document.querySelectorAll('[data-cat-filter]');
  const cards = document.querySelectorAll('[data-device-card]');
  const countEl = document.getElementById('catalogVisibleCount');
  if (filterBtns.length && cards.length) {
    filterBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        filterBtns.forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        const target = btn.getAttribute('data-cat-filter');
        let visible = 0;
        cards.forEach((card) => {
          const cat = card.getAttribute('data-cat');
          const show = target === 'all' || cat === target;
          card.style.display = show ? 'flex' : 'none';
          if (show) visible++;
        });
        if (countEl) countEl.textContent = `${visible} perangkat`;
      });
    });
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
      if (qtyInput) qtyInput.max = d.available_stock;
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

function openModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.add('open');
}

function closeModal(id) {
  const el = document.getElementById(id);
  if (el) el.classList.remove('open');
}
