(() => {
  const MONTHS_ID = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  const durationSyncers = [];
  let lastFocusedEl = null;

  function isReducedMotion() {
    return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
  }

  function esc(s) {
    return String(s ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function parseIsoDate(str) {
    if (!str || !/^\d{4}-\d{2}-\d{2}$/.test(str)) return null;
    const parts = str.split('-').map(Number);
    const dt = new Date(parts[0], parts[1] - 1, parts[2]);
    if (dt.getFullYear() !== parts[0] || dt.getMonth() !== parts[1] - 1 || dt.getDate() !== parts[2]) {
      return null;
    }
    return dt;
  }

  function formatIsoDate(dt) {
    const y = dt.getFullYear();
    const m = String(dt.getMonth() + 1).padStart(2, '0');
    const d = String(dt.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  function formatDateId(dt) {
    if (!dt) return '-';
    const d = String(dt.getDate()).padStart(2, '0');
    return `${d} ${MONTHS_ID[dt.getMonth()]} ${dt.getFullYear()}`;
  }

  function syncBodyLock() {
    const hasOpenModal = !!document.querySelector('.modal-backdrop.open');
    const sidebar = document.getElementById('appSidebar');
    const hasOpenDrawer = !!(sidebar && sidebar.classList.contains('open'));
    document.body.classList.toggle('no-scroll', hasOpenModal || hasOpenDrawer);
  }

  function dismissAlert(el) {
    if (!el || el.dataset.leaving === '1') return;
    el.dataset.leaving = '1';
    el.classList.add('is-leaving');
    setTimeout(() => el.remove(), 200);
  }

  function dismissToast(el) {
    if (!el || el.dataset.leaving === '1') return;
    el.dataset.leaving = '1';
    if (el._toastTimer) {
      clearTimeout(el._toastTimer);
      el._toastTimer = null;
    }
    el.classList.add('is-leaving');
    setTimeout(() => el.remove(), 210);
  }

  function wireToastElement(toast, durationMs) {
    if (!toast || toast.dataset.toastBound === '1') return;
    toast.dataset.toastBound = '1';
    const ms = Number(toast.getAttribute('data-duration')) || durationMs || 4800;
    toast.style.setProperty('--toast-duration', `${ms}ms`);

    if (!toast.querySelector('.toast-progress')) {
      const bar = document.createElement('span');
      bar.className = 'toast-progress';
      bar.setAttribute('aria-hidden', 'true');
      toast.appendChild(bar);
    }

    let remaining = ms;
    let startedAt = Date.now();

    const startTimer = () => {
      startedAt = Date.now();
      toast._toastTimer = setTimeout(() => dismissToast(toast), remaining);
    };

    toast.addEventListener('pointerenter', () => {
      if (toast._toastTimer) {
        clearTimeout(toast._toastTimer);
        toast._toastTimer = null;
        remaining = Math.max(300, remaining - (Date.now() - startedAt));
      }
    });

    toast.addEventListener('pointerleave', () => {
      if (toast.dataset.leaving !== '1' && !toast._toastTimer) {
        startTimer();
      }
    });

    startTimer();
  }

  function showToast(msg, type = 'info', duration = 4800) {
    let stack = document.getElementById('toastStack');
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'toastStack';
      stack.className = 'toast-stack';
      stack.setAttribute('aria-live', 'polite');
      document.body.appendChild(stack);
    }
    const safeType = ['success', 'error', 'warn', 'info'].includes(type) ? type : 'info';
    const toast = document.createElement('div');
    toast.className = `toast toast-${safeType}`;
    toast.setAttribute('data-toast', '');
    toast.setAttribute('role', safeType === 'error' ? 'alert' : 'status');
    toast.innerHTML = `
      <span class="toast-msg">${esc(msg)}</span>
      <button type="button" class="toast-close" aria-label="Tutup">&times;</button>
      <span class="toast-progress" aria-hidden="true"></span>
    `;
    const closeBtn = toast.querySelector('.toast-close');
    if (closeBtn) {
      closeBtn.addEventListener('click', () => dismissToast(toast));
    }
    stack.appendChild(toast);
    wireToastElement(toast, duration);
    return toast;
  }

  function openModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    lastFocusedEl = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    el.classList.add('open');
    el.setAttribute('aria-hidden', 'false');
    syncBodyLock();
  }

  function closeModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.classList.remove('open');
    el.setAttribute('aria-hidden', 'true');
    syncBodyLock();
    if (lastFocusedEl && document.contains(lastFocusedEl)) {
      const target = lastFocusedEl;
      lastFocusedEl = null;
      requestAnimationFrame(() => target.focus({ preventScroll: true }));
    }
  }

  function tokenSubstringMatch(tokens, haystack) {
    for (let t = 0; t < tokens.length; t++) {
      if (!haystack.includes(tokens[t])) return false;
    }
    return true;
  }

  function tokenFuzzyMatch(tokens, haystack) {
    for (let t = 0; t < tokens.length; t++) {
      const tok = tokens[t];
      if (haystack.includes(tok)) continue;
      if (tok.length < 2) return false;
      let hi = 0;
      for (let i = 0; i < tok.length; i++) {
        const idx = haystack.indexOf(tok[i], hi);
        if (idx === -1) return false;
        hi = idx + 1;
      }
    }
    return true;
  }

  function scoreCommandMatch(q, tokens, item) {
    if (!q) return 0;
    const titleEl = item.querySelector('.cmd-item-title');
    const title = (titleEl ? titleEl.textContent : item.textContent || '').trim().toLowerCase();
    const searchAttr = (item.getAttribute('data-cmd-search') || '').toLowerCase();
    let score = 0;
    if (title === q) score += 1000;
    else if (title.startsWith(q)) score += 600;
    else if (title.includes(q)) score += 400;
    if (searchAttr.includes(q)) score += 150;
    for (let t = 0; t < tokens.length; t++) {
      if (title.includes(tokens[t])) score += 80;
    }
    return score;
  }

  function initCommandPalette() {
    const modal = document.getElementById('cmdPaletteModal');
    const input = document.getElementById('cmdPaletteInput');
    const list = document.getElementById('cmdPaletteList');
    const emptyEl = document.getElementById('cmdPaletteEmpty');
    if (!modal || !input || !list) return;

    const items = Array.from(list.querySelectorAll('[data-cmd-item]'));
    const groups = Array.from(list.querySelectorAll('[data-cmd-group]'));
    let activeIdx = 0;

    const getVisibleItems = () => items.filter((item) => !item.hidden);

    const setActive = (idx, scroll) => {
      const visible = getVisibleItems();
      items.forEach((item) => {
        item.classList.remove('is-active');
        item.setAttribute('aria-selected', 'false');
      });
      if (!visible.length) {
        activeIdx = -1;
        return;
      }
      activeIdx = ((idx % visible.length) + visible.length) % visible.length;
      const cur = visible[activeIdx];
      cur.classList.add('is-active');
      cur.setAttribute('aria-selected', 'true');
      if (scroll) {
        cur.scrollIntoView({ block: 'nearest' });
      }
    };

    const filterItems = () => {
      const q = input.value.trim().toLowerCase();
      const tokens = q ? q.split(/\s+/).filter(Boolean) : [];
      const entries = items.map((item) => ({
        item,
        hay: `${item.getAttribute('data-cmd-search') || ''} ${item.textContent || ''}`.toLowerCase()
      }));

      let matchedSet = new Set();
      if (!tokens.length) {
        entries.forEach((e) => matchedSet.add(e.item));
      } else {
        entries.forEach((e) => {
          if (tokenSubstringMatch(tokens, e.hay)) matchedSet.add(e.item);
        });
        if (matchedSet.size === 0 && tokens.length === 1 && tokens[0].length >= 2) {
          entries.forEach((e) => {
            if (tokenFuzzyMatch(tokens, e.hay)) matchedSet.add(e.item);
          });
        }
      }

      let totalVisible = 0;
      items.forEach((item) => {
        const match = matchedSet.has(item);
        item.hidden = !match;
        if (match) totalVisible++;
      });

      groups.forEach((grp) => {
        const hasAny = !!grp.querySelector('[data-cmd-item]:not([hidden])');
        grp.hidden = !hasAny;
      });

      if (emptyEl) {
        emptyEl.hidden = totalVisible > 0;
      }

      const visible = getVisibleItems();
      let bestIdx = 0;
      if (q && visible.length > 1) {
        let bestScore = -1;
        visible.forEach((item, idx) => {
          const s = scoreCommandMatch(q, tokens, item);
          if (s > bestScore) {
            bestScore = s;
            bestIdx = idx;
          }
        });
      }
      setActive(bestIdx, false);
    };

    const openPalette = () => {
      input.value = '';
      filterItems();
      openModal('cmdPaletteModal');
      requestAnimationFrame(() => input.focus());
    };

    const closePalette = () => {
      closeModal('cmdPaletteModal');
    };

    window.openCommandPalette = openPalette;
    window.closeCommandPalette = closePalette;

    document.querySelectorAll('[data-cmd-open], #cmdPaletteTrigger').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        openPalette();
      });
    });

    input.addEventListener('input', filterItems);

    input.addEventListener('keydown', (e) => {
      const visible = getVisibleItems();
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (visible.length) setActive(activeIdx + 1, true);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (visible.length) setActive(activeIdx - 1, true);
      } else if (e.key === 'Enter') {
        if (visible.length && activeIdx >= 0 && visible[activeIdx]) {
          e.preventDefault();
          const chosen = visible[activeIdx];
          if (chosen.tagName === 'BUTTON' && chosen.type === 'submit' && chosen.form) {
            const targetForm = chosen.form;
            closePalette();
            if (typeof targetForm.requestSubmit === 'function') {
              targetForm.requestSubmit();
            } else {
              targetForm.submit();
            }
          } else if (chosen.tagName === 'A' && chosen.getAttribute('href')) {
            const href = chosen.href;
            closePalette();
            window.location.assign(href);
          } else {
            chosen.click();
            closePalette();
          }
        }
      }
    });

    items.forEach((item) => {
      item.addEventListener('pointerenter', () => {
        const visible = getVisibleItems();
        const idx = visible.indexOf(item);
        if (idx !== -1) setActive(idx, false);
      });
    });

    document.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (modal.classList.contains('open')) {
          closePalette();
        } else {
          openPalette();
        }
      }
    });
  }

  function initTabIndicators() {
    const containers = document.querySelectorAll('.filter-tabs, .tabs-wrap');
    containers.forEach((container) => {
      const bar = document.createElement('span');
      bar.className = 'tab-slide-bar';
      bar.setAttribute('aria-hidden', 'true');
      container.appendChild(bar);

      const moveBar = () => {
        const active = container.querySelector('.tab-btn.active, .tab-link.active');
        if (!active || active.offsetWidth === 0) {
          bar.style.opacity = '0';
          return;
        }
        const inset = 8;
        const width = Math.max(12, active.offsetWidth - inset * 2);
        const x = active.offsetLeft + inset;
        const y = active.offsetTop + active.offsetHeight - 2;
        bar.style.opacity = '1';
        bar.style.transform = `translate3d(${x}px, ${y}px, 0) scaleX(${width})`;
      };

      container._syncTabBar = moveBar;
      container.addEventListener('click', () => requestAnimationFrame(moveBar));
      window.addEventListener('resize', moveBar, { passive: true });
      if (document.fonts && document.fonts.ready) {
        document.fonts.ready.then(moveBar);
      }
      requestAnimationFrame(moveBar);
    });
  }

  function initScrollReveal(reduced) {
    if (reduced || !('IntersectionObserver' in window)) return;
    const targets = document.querySelectorAll('.card, .device-card');
    const fold = window.innerHeight * 0.98;
    const pending = [];

    targets.forEach((el) => {
      if (el.hidden || el.style.display === 'none') return;
      const rect = el.getBoundingClientRect();
      if (rect.top > fold) {
        el.classList.add('reveal-pending');
        pending.push(el);
      }
    });

    if (!pending.length) return;

    const io = new IntersectionObserver((entries) => {
      entries.forEach((entry) => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-revealed');
          io.unobserve(entry.target);
        }
      });
    }, { threshold: 0.04, rootMargin: '0px 0px -16px 0px' });

    pending.forEach((el) => io.observe(el));
  }

  function initDurationGroups() {
    document.querySelectorAll('[data-duration-group]').forEach((group) => {
      const startSel = group.getAttribute('data-start');
      const endSel = group.getAttribute('data-end');
      const outSel = group.getAttribute('data-output');
      const dueSel = group.getAttribute('data-due-preview');
      const startInput = startSel ? document.querySelector(startSel) : null;
      const endInput = endSel ? document.querySelector(endSel) : null;
      if (!startInput || !endInput) return;

      const outEl = outSel ? document.querySelector(outSel) : null;
      const dueEl = dueSel ? document.querySelector(dueSel) : null;
      const btns = Array.from(group.querySelectorAll('[data-days]'));

      const sync = () => {
        const sDate = parseIsoDate(startInput.value);
        const eDate = parseIsoDate(endInput.value);
        if (sDate && endInput.type === 'date') {
          endInput.min = formatIsoDate(sDate);
        }

        let diffDays = null;
        if (sDate && eDate) {
          diffDays = Math.round((eDate.getTime() - sDate.getTime()) / 86400000);
        }

        btns.forEach((b) => {
          const d = parseInt(b.getAttribute('data-days') || '0', 10);
          b.classList.toggle('active', diffDays !== null && d === diffDays);
        });

        if (outEl) {
          outEl.classList.remove('is-err');
          if (diffDays === null) {
            outEl.textContent = 'Durasi: -';
          } else if (diffDays < 0) {
            outEl.textContent = 'Tanggal kembali sebelum tanggal pinjam';
            outEl.classList.add('is-err');
          } else if (diffDays === 0) {
            outEl.textContent = 'Durasi: 0 hari (kembali hari sama)';
          } else {
            outEl.textContent = `Durasi: ${diffDays} hari`;
          }
        }

        if (dueEl) {
          dueEl.textContent = eDate ? `Kembali ${formatDateId(eDate)}` : 'Pilih tanggal kembali';
        }
      };

      btns.forEach((btn) => {
        btn.addEventListener('click', () => {
          const days = parseInt(btn.getAttribute('data-days') || '1', 10);
          const base = parseIsoDate(startInput.value) || new Date();
          base.setDate(base.getDate() + days);
          endInput.value = formatIsoDate(base);
          endInput.dispatchEvent(new Event('change', { bubbles: true }));
          sync();
        });
      });

      startInput.addEventListener('change', sync);
      startInput.addEventListener('input', sync);
      endInput.addEventListener('change', sync);
      endInput.addEventListener('input', sync);

      group._syncDuration = sync;
      durationSyncers.push(sync);
      sync();
    });
  }

  function initPresetChipGroups() {
    document.querySelectorAll('[data-purpose-group], [data-note-group]').forEach((group) => {
      const targetSel = group.getAttribute('data-target');
      const target = targetSel ? document.querySelector(targetSel) : null;
      if (!target) return;

      const chips = Array.from(group.querySelectorAll('[data-purpose-val], [data-note-val]'));

      const syncActive = () => {
        const cur = target.value.trim();
        chips.forEach((btn) => {
          const val = (btn.getAttribute('data-purpose-val') ?? btn.getAttribute('data-note-val') ?? '').trim();
          btn.classList.toggle('active', cur !== '' && cur === val);
        });
      };

      chips.forEach((btn) => {
        btn.addEventListener('click', () => {
          const val = btn.getAttribute('data-purpose-val') ?? btn.getAttribute('data-note-val') ?? '';
          target.value = val;
          target.dispatchEvent(new Event('input', { bubbles: true }));
          syncActive();
          target.focus();
        });
      });

      target.addEventListener('input', syncActive);
      group._syncChips = syncActive;
      syncActive();
    });
  }

  function wireLoanValidation(formId, errorId, cfg) {
    const form = document.getElementById(formId);
    const errEl = document.getElementById(errorId);
    if (!form || !errEl) return;

    const showErr = (msg) => {
      errEl.textContent = msg;
      errEl.hidden = false;
    };

    const clearErr = () => {
      errEl.textContent = '';
      errEl.hidden = true;
    };

    form.addEventListener('input', clearErr);
    form.addEventListener('change', clearErr);

    form.addEventListener('submit', (e) => {
      clearErr();
      const devEl = document.getElementById(cfg.device);
      const qtyEl = document.getElementById(cfg.qty);
      const borrowEl = document.getElementById(cfg.borrow);
      const dueEl = document.getElementById(cfg.due);
      const purposeEl = document.getElementById(cfg.purpose);

      if (devEl && !String(devEl.value || '').trim()) {
        e.preventDefault();
        showErr('Pilih perangkat TI terlebih dahulu');
        devEl.focus();
        return;
      }

      if (qtyEl) {
        const qty = parseInt(qtyEl.value, 10);
        const max = qtyEl.max ? parseInt(qtyEl.max, 10) : 999;
        if (Number.isNaN(qty) || qty < 1) {
          e.preventDefault();
          showErr('Jumlah unit minimal 1');
          qtyEl.focus();
          return;
        }
        if (!Number.isNaN(max) && qty > max) {
          e.preventDefault();
          showErr(`Jumlah melebihi stok tersedia (${max} unit)`);
          qtyEl.focus();
          return;
        }
      }

      const bDate = borrowEl ? parseIsoDate(borrowEl.value) : null;
      const dDate = dueEl ? parseIsoDate(dueEl.value) : null;
      if (!bDate || !dDate) {
        e.preventDefault();
        showErr('Isi tanggal pinjam dan tanggal kembali yang valid');
        if (dueEl) dueEl.focus();
        return;
      }
      if (dDate.getTime() < bDate.getTime()) {
        e.preventDefault();
        showErr('Tanggal kembali harus sama atau setelah tanggal pinjam');
        if (dueEl) dueEl.focus();
        return;
      }

      if (purposeEl && !purposeEl.value.trim()) {
        e.preventDefault();
        showErr('Keperluan dinas wajib diisi');
        purposeEl.focus();
      }
    });
  }

  function openQuickLoan(dev) {
    const idEl = document.getElementById('qlDeviceId');
    const nameEl = document.getElementById('qlDeviceName');
    const metaEl = document.getElementById('qlDeviceMeta');
    const availEl = document.getElementById('qlAvailText');
    const qtyEl = document.getElementById('qlQty');
    const borrowEl = document.getElementById('qlBorrowDate');
    const dueEl = document.getElementById('qlDueDate');
    const purposeEl = document.getElementById('qlPurpose');
    const errEl = document.getElementById('qlFormError');
    if (!idEl || !dev) return;

    idEl.value = String(dev.id ?? '');
    if (nameEl) nameEl.textContent = dev.name || '';
    if (metaEl) metaEl.textContent = `${dev.code || ''} · ${dev.location || ''}`;
    if (availEl) availEl.textContent = `${dev.available_stock} tersedia`;
    if (qtyEl) {
      qtyEl.value = '1';
      qtyEl.min = '1';
      qtyEl.max = String(Math.max(1, Number(dev.available_stock) || 1));
    }

    if (borrowEl && dueEl) {
      const base = parseIsoDate(borrowEl.value) || new Date();
      const defDue = new Date(base.getTime());
      defDue.setDate(defDue.getDate() + 3);
      dueEl.min = formatIsoDate(base);
      dueEl.value = formatIsoDate(defDue);
    }

    if (purposeEl) purposeEl.value = '';
    if (errEl) {
      errEl.textContent = '';
      errEl.hidden = true;
    }

    const modal = document.getElementById('quickLoanModal');
    if (modal) {
      const durGrp = modal.querySelector('[data-duration-group]');
      if (durGrp && durGrp._syncDuration) durGrp._syncDuration();
      const chipGrp = modal.querySelector('[data-purpose-group]');
      if (chipGrp && chipGrp._syncChips) chipGrp._syncChips();
    }

    openModal('quickLoanModal');
  }

  function openEditDevice(dev) {
    const idEl = document.getElementById('edId');
    if (!idEl || !dev) return;

    const codeEl = document.getElementById('edCode');
    const nameEl = document.getElementById('edName');
    const catEl = document.getElementById('edCat');
    const brandEl = document.getElementById('edBrand');
    const locEl = document.getElementById('edLoc');
    const stockEl = document.getElementById('edStock');
    const minHintEl = document.getElementById('edMinStockHint');
    const condEl = document.getElementById('edCond');

    const total = Math.max(1, Number(dev.total_stock) || 1);
    const avail = Math.max(0, Number(dev.available_stock) || 0);
    const loaned = dev.loaned !== undefined ? Math.max(0, Number(dev.loaned) || 0) : Math.max(0, total - avail);
    const minStock = Math.max(1, loaned);

    idEl.value = String(dev.id ?? '');
    if (codeEl) codeEl.value = dev.code || '';
    if (nameEl) nameEl.value = dev.name || '';
    if (catEl && dev.category) catEl.value = dev.category;
    if (brandEl) brandEl.value = dev.brand_model || '';
    if (locEl) locEl.value = dev.location || '';
    if (stockEl) {
      stockEl.min = String(minStock);
      stockEl.value = String(Math.max(minStock, total));
    }
    if (minHintEl) {
      minHintEl.textContent = loaned > 0
        ? `Minimal ${minStock} unit (${loaned} sedang dipinjam)`
        : 'Minimal 1 unit';
    }
    if (condEl) condEl.value = dev.condition_note || '';

    openModal('editDeviceModal');
    if (nameEl) requestAnimationFrame(() => nameEl.focus());
  }

  function openReturnModal(loan) {
    if (!loan) return;
    const idEl = document.getElementById('retLoanId') || document.getElementById('rmLoanId');
    if (!idEl) return;

    const retToEl = document.getElementById('retReturnTo') || document.getElementById('rmReturnTo');
    const codeEl = document.getElementById('retLoanCode') || document.getElementById('rmLoanCode');
    const devEl = document.getElementById('retDeviceName') || document.getElementById('rmLoanDevice');
    const metaEl = document.getElementById('retLoanMeta') || document.getElementById('rmLoanMeta');
    const noteEl = document.getElementById('retNote') || document.getElementById('rmAdminNote');

    idEl.value = String(loan.id ?? '');
    if (retToEl && loan.return_to) retToEl.value = loan.return_to;
    if (codeEl) codeEl.textContent = loan.loan_code || '';
    if (devEl) devEl.textContent = loan.device_name || '';

    if (metaEl) {
      const parts = [];
      if (!codeEl && loan.loan_code) parts.push(loan.loan_code);
      if (loan.device_code) parts.push(loan.device_code);
      if (loan.borrower) parts.push(loan.borrower);
      if (loan.qty) parts.push(`${loan.qty} unit`);
      metaEl.textContent = parts.join(' · ');
    }

    if (noteEl) {
      noteEl.value = loan.default_note || 'Lengkap, kondisi baik';
    }

    const modal = document.getElementById('returnModal');
    if (modal) {
      const grp = modal.querySelector('[data-note-group], [data-purpose-group]');
      if (grp && grp._syncChips) grp._syncChips();
    }

    openModal('returnModal');
    if (noteEl) requestAnimationFrame(() => noteEl.focus());
  }

  window.esc = esc;
  window.dismissAlert = dismissAlert;
  window.dismissToast = dismissToast;
  window.showToast = showToast;
  window.openModal = openModal;
  window.closeModal = closeModal;
  window.openQuickLoan = openQuickLoan;
  window.openEditDevice = openEditDevice;
  window.openReturnModal = openReturnModal;

  document.addEventListener('DOMContentLoaded', () => {
    const reduced = isReducedMotion();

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

    document.querySelectorAll('[data-toast]').forEach((toast) => {
      wireToastElement(toast, 4800);
    });

    if (!reduced) {
      document.querySelectorAll('.kpi-val, .status-summary-num, .login-fact-val').forEach((el) => {
        const raw = el.textContent.trim();
        const target = parseInt(raw, 10);
        if (Number.isNaN(target) || String(target) !== raw || target <= 0) return;
        const start = performance.now();
        const duration = 580;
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

    initScrollReveal(reduced);
    initTabIndicators();
    initCommandPalette();
    initDurationGroups();
    initPresetChipGroups();

    wireLoanValidation('ajukanForm', 'ajukanFormError', {
      device: 'ajukanDeviceSelect',
      qty: 'ajukanQtyInput',
      borrow: 'borrowDate',
      due: 'dueDate',
      purpose: 'purposeInput'
    });

    wireLoanValidation('quickLoanForm', 'qlFormError', {
      device: 'qlDeviceId',
      qty: 'qlQty',
      borrow: 'qlBorrowDate',
      due: 'qlDueDate',
      purpose: 'qlPurpose'
    });

    const searchInput = document.getElementById('globalSearchInput');
    if (searchInput) {
      document.addEventListener('keydown', (e) => {
        if (document.querySelector('.modal-backdrop.open')) return;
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
        toggleBtn.setAttribute('aria-expanded', 'false');
        syncBodyLock();
      };
      toggleBtn.setAttribute('aria-expanded', 'false');
      toggleBtn.addEventListener('click', () => {
        const next = !sidebar.classList.contains('open');
        sidebar.classList.toggle('open', next);
        backdrop.classList.toggle('open', next);
        toggleBtn.setAttribute('aria-expanded', next ? 'true' : 'false');
        syncBodyLock();
      });
      backdrop.addEventListener('click', closeNav);
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        if (sidebar && sidebar.classList.contains('open')) {
          sidebar.classList.remove('open');
          if (backdrop) backdrop.classList.remove('open');
          if (toggleBtn) toggleBtn.setAttribute('aria-expanded', 'false');
        }
        const openModals = Array.from(document.querySelectorAll('.modal-backdrop.open'));
        if (openModals.length) {
          closeModal(openModals[openModals.length - 1].id);
        } else {
          syncBodyLock();
        }
      }
    });

    document.querySelectorAll('.modal-backdrop').forEach((modal) => {
      modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal(modal.id);
      });
    });

    const catBtns = Array.from(document.querySelectorAll('[data-cat-filter]'));
    const availBtns = Array.from(document.querySelectorAll('[data-avail-filter]'));
    const cards = Array.from(document.querySelectorAll('[data-device-card]'));
    const countEl = document.getElementById('catalogVisibleCount');
    const catalogSearch = document.getElementById('catalogLiveSearch');
    const catalogNoMatch = document.getElementById('catalogNoMatch');

    if (cards.length) {
      const urlParams = new URLSearchParams(window.location.search);
      const urlCat = urlParams.get('cat');
      const urlAvail = urlParams.get('avail');

      let activeCat = (catBtns.find((b) => b.classList.contains('active'))?.getAttribute('data-cat-filter')) || 'all';
      if (urlCat && catBtns.some((b) => b.getAttribute('data-cat-filter') === urlCat)) {
        activeCat = urlCat;
      }

      let activeAvail = (availBtns.find((b) => b.classList.contains('active'))?.getAttribute('data-avail-filter')) || 'all';
      if (urlAvail && availBtns.some((b) => b.getAttribute('data-avail-filter') === urlAvail)) {
        activeAvail = urlAvail;
      }

      const syncCatalogButtons = () => {
        catBtns.forEach((b) => b.classList.toggle('active', (b.getAttribute('data-cat-filter') || 'all') === activeCat));
        availBtns.forEach((b) => b.classList.toggle('active', (b.getAttribute('data-avail-filter') || 'all') === activeAvail));
        const tabBar = document.querySelector('.filter-tabs');
        if (tabBar && tabBar._syncTabBar) requestAnimationFrame(tabBar._syncTabBar);
      };

      const applyCatalogFilter = (reanimate) => {
        const rawQ = catalogSearch ? catalogSearch.value : (searchInput ? searchInput.value : '');
        const q = rawQ.trim().toLowerCase();
        let visible = 0;

        cards.forEach((card) => {
          const cat = card.getAttribute('data-cat') || '';
          const avail = parseInt(card.getAttribute('data-avail') || '0', 10);
          const total = Math.max(1, parseInt(card.getAttribute('data-total') || '1', 10));
          const restockAttr = card.getAttribute('data-restock');
          const needsRestock = restockAttr !== null
            ? restockAttr === '1'
            : (avail === 0 || avail <= 1 || (avail / total) <= 0.5);
          const text = (card.getAttribute('data-search') || '').toLowerCase();

          const catOk = activeCat === 'all' || cat === activeCat;
          const availOk = activeAvail === 'all'
            || (activeAvail === 'available' && avail > 0)
            || (activeAvail === 'restock' && needsRestock);
          const qOk = q === '' || text.includes(q);
          const show = catOk && availOk && qOk;

          card.style.display = show ? 'flex' : 'none';
          if (show) {
            card.classList.add('is-revealed');
            if (reanimate && !reduced) {
              card.style.animation = 'none';
              void card.offsetWidth;
              card.style.animation = `riseUp 300ms cubic-bezier(0.22, 1, 0.36, 1) ${Math.min(visible, 5) * 35}ms both`;
            }
            visible++;
          }
        });

        if (countEl) countEl.textContent = `${visible} perangkat`;
        if (catalogNoMatch) catalogNoMatch.hidden = visible > 0;
      };

      catBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
          activeCat = btn.getAttribute('data-cat-filter') || 'all';
          syncCatalogButtons();
          applyCatalogFilter(true);
        });
      });

      availBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
          activeAvail = btn.getAttribute('data-avail-filter') || 'all';
          syncCatalogButtons();
          applyCatalogFilter(true);
        });
      });

      document.querySelectorAll('[data-reset-catalog], #resetCatalogFilter').forEach((btn) => {
        btn.addEventListener('click', () => {
          activeCat = 'all';
          activeAvail = 'all';
          if (catalogSearch) catalogSearch.value = '';
          if (searchInput && document.body.dataset.page === 'katalog') searchInput.value = '';
          syncCatalogButtons();
          applyCatalogFilter(true);
        });
      });

      if (catalogSearch) {
        catalogSearch.addEventListener('input', () => {
          if (searchInput && document.body.dataset.page === 'katalog') {
            searchInput.value = catalogSearch.value;
          }
          applyCatalogFilter(false);
        });
      }
      if (searchInput && document.body.dataset.page === 'katalog') {
        searchInput.addEventListener('input', () => {
          if (catalogSearch) catalogSearch.value = searchInput.value;
          applyCatalogFilter(false);
        });
      }

      syncCatalogButtons();
      applyCatalogFilter(false);
    }

    const loanRows = Array.from(document.querySelectorAll('[data-loan-row]'));
    const loanSearch = document.getElementById('loanLiveSearch');
    const loanNoMatch = document.getElementById('loanNoMatch');
    if (loanRows.length && loanSearch) {
      const filterLoans = () => {
        const q = loanSearch.value.trim().toLowerCase();
        let visible = 0;
        loanRows.forEach((row) => {
          const hay = (row.getAttribute('data-search') || '').toLowerCase();
          const show = q === '' || hay.includes(q);
          row.style.display = show ? '' : 'none';
          if (show) visible++;
        });
        if (loanNoMatch) loanNoMatch.hidden = visible > 0;
      };
      loanSearch.addEventListener('input', filterLoans);
      if (searchInput && document.body.dataset.page === 'peminjaman') {
        searchInput.addEventListener('input', () => {
          loanSearch.value = searchInput.value;
          filterLoans();
        });
      }
      filterLoans();
    }

    document.querySelectorAll('[data-stepper]').forEach((wrap) => {
      const input = wrap.querySelector('input');
      const dec = wrap.querySelector('[data-step="-1"]');
      const inc = wrap.querySelector('[data-step="1"]');
      if (!input) return;

      const clamp = (val) => {
        const min = parseInt(input.min || '1', 10);
        const max = input.max ? parseInt(input.max, 10) : 999;
        return Math.min(Number.isNaN(max) ? 999 : max, Math.max(Number.isNaN(min) ? 1 : min, val));
      };

      const stepBy = (delta) => {
        const next = clamp((parseInt(input.value, 10) || 1) + delta);
        input.value = String(next);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
      };

      if (dec) dec.addEventListener('click', () => stepBy(-1));
      if (inc) inc.addEventListener('click', () => stepBy(1));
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
          previewBox.innerHTML = '<p class="preview-empty">Pilih perangkat di formulir untuk melihat kode aset, lokasi penyimpanan, dan jumlah unit tersedia</p>';
          if (qtyInput) qtyInput.max = '999';
          return;
        }
        if (qtyInput) {
          qtyInput.max = String(d.available_stock);
          if (parseInt(qtyInput.value, 10) > d.available_stock) {
            qtyInput.value = String(d.available_stock);
          }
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

    durationSyncers.forEach((fn) => fn());
  });
})();
