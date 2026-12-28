document.addEventListener('DOMContentLoaded', () => {
  // Live WIB Clock in Topbar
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

  // Mobile sidebar drawer
  const toggleBtn = document.getElementById('mobileToggle');
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  if (toggleBtn && sidebar && backdrop) {
    toggleBtn.addEventListener('click', () => {
      sidebar.classList.toggle('open');
      backdrop.classList.toggle('open');
    });
    backdrop.addEventListener('click', () => {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    });
  }

  // Client-side category filter on Katalog
  const chips = document.querySelectorAll('[data-cat-filter]');
  const cards = document.querySelectorAll('[data-device-card]');
  const countEl = document.getElementById('catalogVisibleCount');
  if (chips.length && cards.length) {
    chips.forEach((btn) => {
      btn.addEventListener('click', () => {
        chips.forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        const target = btn.getAttribute('data-cat-filter');
        let visible = 0;
        cards.forEach((card) => {
          const cat = card.getAttribute('data-cat');
          const show = target === 'all' || cat === target;
          card.style.display = show ? 'flex' : 'none';
          if (show) visible++;
        });
        if (countEl) countEl.textContent = `${visible} perangkat ditampilkan`;
      });
    });
  }

  // Live device preview on Ajukan Pinjam page
  const devSelect = document.getElementById('ajukanDeviceSelect');
  const previewBox = document.getElementById('devicePreviewBox');
  if (devSelect && previewBox && window.LOAN_DEVICES) {
    const qtyInput = document.getElementById('ajukanQtyInput');
    const renderPreview = () => {
      const d = window.LOAN_DEVICES.find((item) => String(item.id) === String(devSelect.value));
      if (!d) {
        previewBox.innerHTML = `<div style="color:#64748b;font-size:13px;padding:12px 0;">Pilih perangkat di sebelah kiri untuk melihat detail spesifikasi, lokasi penyimpanan, dan sisa stok tersedia.</div>`;
        return;
      }
      if (qtyInput) qtyInput.max = d.available_stock;
      previewBox.innerHTML = `
        <div class="mono" style="font-size:11.5px;color:#64748b;margin-bottom:4px;">${esc(d.code)} &bull; ${esc(d.category)}</div>
        <div style="font-size:16px;font-weight:800;color:#0c2254;margin-bottom:4px;">${esc(d.name)}</div>
        <div style="font-size:13px;color:#475569;margin-bottom:14px;">${esc(d.brand_model)}</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;background:#f3f6fb;border-radius:10px;padding:12px;font-size:12.5px;">
          <div><span style="color:#64748b;display:block;font-size:11px;">Lokasi Unit</span><strong>${esc(d.location)}</strong></div>
          <div><span style="color:#64748b;display:block;font-size:11px;">Stok Tersedia</span><strong style="color:#15803d;">${d.available_stock} / ${d.total_stock} unit</strong></div>
          <div style="grid-column:span 2;"><span style="color:#64748b;display:block;font-size:11px;">Kondisi Fisik</span><strong>${esc(d.condition_note)}</strong></div>
        </div>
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
