(() => {
  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function initCorridorBg(canvas) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    let w = 0;
    let h = 0;
    let dpr = 1;
    let pointer = { x: -9999, y: -9999, tx: -9999, ty: -9999, active: false };
    let tracks = [];
    let stations = [];
    let pulses = [];
    let ripples = [];
    let ambientNodes = [];

    const stationLabels = ['PLG', 'KPT', 'PBM', 'ME', 'LT', 'LLG'];

    function buildGeometry() {
      tracks = [
        { yBase: h * 0.16, amp: h * 0.04, freq: 1.15, phase: 0.2, accent: false },
        { yBase: h * 0.38, amp: h * 0.06, freq: 0.92, phase: 1.35, accent: true },
        { yBase: h * 0.405, amp: h * 0.06, freq: 0.92, phase: 1.35, accent: false },
        { yBase: h * 0.67, amp: h * 0.055, freq: 1.18, phase: 2.6, accent: false },
        { yBase: h * 0.86, amp: h * 0.032, freq: 0.85, phase: 4.0, accent: false }
      ];

      const mainTrack = tracks[1];
      stations = stationLabels.map((code, idx) => {
        const t = 0.2 + (idx / (stationLabels.length - 1)) * 0.72;
        return { code, t, track: mainTrack, lastPing: -10 };
      });

      pulses = [
        { trackIdx: 1, pos: 0.05, speed: 0.052, len: 0.08, dir: 1, warm: true },
        { trackIdx: 2, pos: 0.82, speed: 0.04, len: 0.065, dir: -1, warm: false },
        { trackIdx: 0, pos: 0.34, speed: 0.034, len: 0.055, dir: 1, warm: false },
        { trackIdx: 3, pos: 0.64, speed: 0.044, len: 0.07, dir: -1, warm: true },
        { trackIdx: 4, pos: 0.18, speed: 0.028, len: 0.05, dir: 1, warm: false }
      ];

      ambientNodes = [];
      for (let i = 0; i < 18; i++) {
        ambientNodes.push({
          x: ((i * 197 + 43) % 100) / 100,
          y: ((i * 131 + 19) % 100) / 100,
          vx: (((i % 5) - 2) * 0.004) + 0.002,
          vy: ((((i + 2) % 5) - 2) * 0.003) - 0.001,
          r: (i % 3 === 0) ? 1.8 : 1.1,
          warm: i % 6 === 0
        });
      }
    }

    function trackY(track, t, time) {
      const drift = Math.sin(time * 0.00045 + track.phase + t * 1.4) * 10;
      return track.yBase + Math.sin(t * Math.PI * track.freq + track.phase) * track.amp + drift;
    }

    function resize() {
      dpr = Math.min(window.devicePixelRatio || 1, 2);
      w = window.innerWidth;
      h = window.innerHeight;
      canvas.width = Math.floor(w * dpr);
      canvas.height = Math.floor(h * dpr);
      canvas.style.width = w + 'px';
      canvas.style.height = h + 'px';
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      buildGeometry();
      draw(0);
    }

    function draw(time) {
      ctx.clearRect(0, 0, w, h);

      pointer.x += (pointer.tx - pointer.x) * 0.12;
      pointer.y += (pointer.ty - pointer.y) * 0.12;

      const waveX1 = w * (0.72 + Math.sin(time * 0.00022) * 0.12);
      const waveY1 = h * (0.26 + Math.cos(time * 0.00019) * 0.1);
      const g1 = ctx.createRadialGradient(waveX1, waveY1, 0, waveX1, waveY1, Math.max(w, h) * 0.42);
      g1.addColorStop(0, 'rgba(30, 48, 92, 0.14)');
      g1.addColorStop(1, 'rgba(15, 18, 24, 0)');
      ctx.fillStyle = g1;
      ctx.fillRect(0, 0, w, h);

      const waveX2 = w * (0.28 + Math.cos(time * 0.00018) * 0.1);
      const waveY2 = h * (0.76 + Math.sin(time * 0.00024) * 0.08);
      const g2 = ctx.createRadialGradient(waveX2, waveY2, 0, waveX2, waveY2, Math.max(w, h) * 0.34);
      g2.addColorStop(0, 'rgba(240, 100, 43, 0.055)');
      g2.addColorStop(1, 'rgba(15, 18, 24, 0)');
      ctx.fillStyle = g2;
      ctx.fillRect(0, 0, w, h);

      const step = 52;
      for (let gx = step; gx < w; gx += step) {
        for (let gy = step; gy < h; gy += step) {
          const dx = gx - pointer.x;
          const dy = gy - pointer.y;
          const dist = Math.hypot(dx, dy);
          if (pointer.active && dist < 190) {
            const k = 1 - dist / 190;
            ctx.fillStyle = `rgba(240, 100, 43, ${(0.09 + k * 0.34).toFixed(3)})`;
            const sz = 1.6 + k * 1.4;
            ctx.fillRect(gx - sz / 2, gy - sz / 2, sz, sz);
          } else {
            ctx.fillStyle = 'rgba(238, 240, 245, 0.07)';
            ctx.fillRect(gx - 0.75, gy - 0.75, 1.5, 1.5);
          }
        }
      }

      ambientNodes.forEach((n) => {
        const nx = n.x * w;
        const ny = n.y * h;
        ctx.beginPath();
        ctx.arc(nx, ny, n.r, 0, Math.PI * 2);
        ctx.fillStyle = n.warm ? 'rgba(240, 100, 43, 0.35)' : 'rgba(238, 240, 245, 0.16)';
        ctx.fill();
      });

      tracks.forEach((tr) => {
        ctx.beginPath();
        const segs = 60;
        for (let i = 0; i <= segs; i++) {
          const t = i / segs;
          const x = t * w;
          const y = trackY(tr, t, time);
          if (i === 0) ctx.moveTo(x, y);
          else ctx.lineTo(x, y);
        }
        ctx.strokeStyle = tr.accent ? 'rgba(238, 240, 245, 0.12)' : 'rgba(238, 240, 245, 0.055)';
        ctx.lineWidth = tr.accent ? 1.25 : 1;
        ctx.stroke();

        if (tr.accent) {
          ctx.strokeStyle = 'rgba(238, 240, 245, 0.06)';
          ctx.lineWidth = 1;
          for (let i = 1; i < 52; i++) {
            const t = i / 52;
            const x = t * w;
            const y = trackY(tr, t, time);
            ctx.beginPath();
            ctx.moveTo(x, y - 4);
            ctx.lineTo(x, y + 4);
            ctx.stroke();
          }
        }
      });

      ctx.font = '500 10px "IBM Plex Mono", monospace';
      ctx.textAlign = 'center';
      stations.forEach((s) => {
        const sx = s.t * w;
        const sy = trackY(s.track, s.t, time);
        const nearWarm = pulses.some((p) => p.trackIdx === 1 && Math.abs(p.pos - s.t) < 0.045);
        if (nearWarm && time - s.lastPing > 1800) {
          s.lastPing = time;
          ripples.push({ x: sx, y: sy, r: 4, maxR: 34, alpha: 0.55 });
        }
        ctx.beginPath();
        ctx.arc(sx, sy, nearWarm ? 3.8 : 2.6, 0, Math.PI * 2);
        ctx.fillStyle = nearWarm ? 'rgba(240, 100, 43, 0.92)' : 'rgba(238, 240, 245, 0.28)';
        ctx.fill();
        ctx.fillStyle = nearWarm ? 'rgba(240, 100, 43, 0.85)' : 'rgba(136, 146, 168, 0.36)';
        ctx.fillText(s.code, sx, sy - 11);
      });

      for (let i = ripples.length - 1; i >= 0; i--) {
        const rp = ripples[i];
        ctx.beginPath();
        ctx.arc(rp.x, rp.y, rp.r, 0, Math.PI * 2);
        ctx.strokeStyle = `rgba(240, 100, 43, ${rp.alpha.toFixed(3)})`;
        ctx.lineWidth = 1.2;
        ctx.stroke();
      }

      pulses.forEach((p) => {
        const tr = tracks[p.trackIdx];
        const segs = 18;
        ctx.beginPath();
        for (let i = 0; i <= segs; i++) {
          const frac = i / segs;
          const t = p.pos - p.dir * frac * p.len;
          const x = t * w;
          const y = trackY(tr, t, time);
          if (i === 0) ctx.moveTo(x, y);
          else ctx.lineTo(x, y);
        }
        const headX = p.pos * w;
        const headY = trackY(tr, p.pos, time);
        const tailX = (p.pos - p.dir * p.len) * w;
        const tailY = trackY(tr, p.pos - p.dir * p.len, time);
        const grad = ctx.createLinearGradient(headX, headY, tailX, tailY);
        if (p.warm) {
          grad.addColorStop(0, 'rgba(240, 100, 43, 0.9)');
          grad.addColorStop(1, 'rgba(240, 100, 43, 0)');
        } else {
          grad.addColorStop(0, 'rgba(238, 240, 245, 0.48)');
          grad.addColorStop(1, 'rgba(238, 240, 245, 0)');
        }
        ctx.strokeStyle = grad;
        ctx.lineWidth = p.warm ? 2.2 : 1.4;
        ctx.stroke();

        if (p.warm) {
          ctx.beginPath();
          ctx.arc(headX, headY, 7, 0, Math.PI * 2);
          ctx.fillStyle = 'rgba(240, 100, 43, 0.16)';
          ctx.fill();
        }

        ctx.beginPath();
        ctx.arc(headX, headY, p.warm ? 2.8 : 1.9, 0, Math.PI * 2);
        ctx.fillStyle = p.warm ? '#F0642B' : 'rgba(238, 240, 245, 0.68)';
        ctx.fill();
      });
    }

    let lastFrame = 0;
    let lastTime = performance.now();
    const targetMs = 1000 / 40;

    function tick(now) {
      requestAnimationFrame(tick);
      if (document.hidden || now - lastFrame < targetMs) return;
      const dt = Math.min((now - lastTime) / 1000, 0.1);
      lastTime = now;
      lastFrame = now;

      pulses.forEach((p) => {
        p.pos += p.dir * p.speed * dt;
        if (p.dir > 0 && p.pos > 1 + p.len) p.pos = -p.len;
        if (p.dir < 0 && p.pos < -p.len) p.pos = 1 + p.len;
      });

      ambientNodes.forEach((n) => {
        n.x += n.vx * dt;
        n.y += n.vy * dt;
        if (n.x < 0) n.x = 1;
        if (n.x > 1) n.x = 0;
        if (n.y < 0) n.y = 1;
        if (n.y > 1) n.y = 0;
      });

      for (let i = ripples.length - 1; i >= 0; i--) {
        const rp = ripples[i];
        rp.r += 28 * dt;
        rp.alpha -= 0.52 * dt;
        if (rp.alpha <= 0 || rp.r >= rp.maxR) ripples.splice(i, 1);
      }

      draw(now);
    }

    window.addEventListener('resize', resize, { passive: true });
    window.addEventListener('pointermove', (ev) => {
      pointer.tx = ev.clientX;
      pointer.ty = ev.clientY;
      pointer.active = true;
    }, { passive: true });

    resize();
    if (!reduced) {
      requestAnimationFrame(tick);
    }
  }

  function initLoginGlyphCanvas(canvas) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const chars = ' .·:-=+/#206KAI';
    const cell = 9;
    let cols = 0;
    let rows = 0;
    let cells = [];
    let atlas = null;
    let warmAtlas = null;
    let visible = true;
    let w = 0;
    let h = 0;
    let dpr = 1;
    let imgReady = false;
    let mouse = { x: -999, y: -999 };
    let pulses = [
      { t: 0.1, speed: 0.095, warm: true },
      { t: 0.62, speed: 0.068, warm: false }
    ];

    const img = new Image();
    img.src = canvas.getAttribute('data-source') || 'assets/img/hero-train.jpg';

    function makeAtlas(color) {
      const c = document.createElement('canvas');
      c.width = cell * chars.length;
      c.height = cell;
      const pen = c.getContext('2d');
      pen.font = `500 ${cell}px "IBM Plex Mono", monospace`;
      pen.textAlign = 'center';
      pen.textBaseline = 'middle';
      pen.fillStyle = color;
      [...chars].forEach((ch, idx) => {
        pen.fillText(ch, idx * cell + cell / 2, cell / 2 + 0.5);
      });
      return c;
    }

    function sampleScene() {
      cols = Math.max(1, Math.floor(w / cell));
      rows = Math.max(1, Math.floor(h / cell));
      cells = [];

      if (imgReady && img.naturalWidth > 0) {
        const sample = document.createElement('canvas');
        sample.width = cols;
        sample.height = rows;
        const sctx = sample.getContext('2d', { willReadFrequently: true });

        const imgAspect = img.naturalWidth / img.naturalHeight;
        const boxAspect = cols / rows;
        let dw = cols;
        let dh = rows;
        let dx = 0;
        let dy = 0;
        if (imgAspect > boxAspect) {
          dw = rows * imgAspect;
          dx = cols - dw * 0.92;
        } else {
          dh = cols / imgAspect;
          dy = (rows - dh) * 0.55;
        }
        sctx.drawImage(img, dx, dy, dw, dh);
        const data = sctx.getImageData(0, 0, cols, rows).data;

        for (let y = 0; y < rows; y++) {
          for (let x = 0; x < cols; x++) {
            const nx = x / cols;
            const ny = y / rows;
            const leftFade = Math.min(1, Math.max(0, (nx - 0.30) / 0.38));
            const topFade = Math.min(1, Math.max(0, (ny - 0.08) / 0.16));
            const bottomFade = Math.min(1, Math.max(0, (0.78 - ny) / 0.14));
            const calmMask = leftFade * topFade * bottomFade;
            if (calmMask < 0.05) continue;

            const i = (y * cols + x) * 4;
            const r = data[i];
            const g = data[i + 1];
            const b = data[i + 2];
            const lum = (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
            const maskedLum = lum * calmMask;
            if (maskedLum < 0.08) continue;

            const isWarm = (r - b > 38 && r > 115) || (r > 175 && g > 70 && b < 105);
            cells.push({
              x,
              y,
              lum: maskedLum,
              warm: isWarm,
              seed: ((x * 73 + y * 139) % 997) / 997
            });
          }
        }
      } else {
        for (let y = 0; y < rows; y++) {
          for (let x = 0; x < cols; x++) {
            const nx = x / cols;
            const ny = y / rows;
            const wave = Math.sin(nx * 6 + ny * 3) * 0.5 + 0.5;
            const mask = Math.max(0, nx * 0.8 + ny * 0.5 - 0.55);
            const lum = wave * mask * 0.65;
            if (lum < 0.1) continue;
            cells.push({
              x,
              y,
              lum,
              warm: Math.abs(ny - (0.72 - nx * 0.18)) < 0.04,
              seed: ((x * 53 + y * 97) % 997) / 997
            });
          }
        }
      }
    }

    function drawFrame(step) {
      ctx.clearRect(0, 0, w, h);

      if (atlas && warmAtlas) {
        for (let i = 0; i < cells.length; i++) {
          const c = cells[i];
          const px = c.x * cell;
          const py = c.y * cell;
          const dist = Math.hypot(px - mouse.x, py - mouse.y);
          const nearMouse = dist < 110;
          const jitter = Math.sin(c.seed * 600 + step * 0.45) > 0.91 ? 1 : 0;
          const idx = Math.min(chars.length - 1, Math.max(1, Math.floor(c.lum * (chars.length - 1)) + jitter + (nearMouse ? 2 : 0)));
          const useWarm = c.warm || (nearMouse && dist < 68);
          const sheet = useWarm ? warmAtlas : atlas;
          const baseAlpha = useWarm ? Math.min(0.95, c.lum * 1.25) : Math.min(0.58, c.lum * 0.76);
          ctx.globalAlpha = nearMouse ? Math.min(1, baseAlpha + 0.25) : baseAlpha;
          ctx.drawImage(sheet, idx * cell, 0, cell, cell, px, py, cell, cell);
        }
      }

      ctx.globalAlpha = 1;

      const trackYBase = h * 0.84;
      const trackStart = w * 0.06;
      const trackEnd = w * 0.94;
      const span = trackEnd - trackStart;

      ctx.beginPath();
      ctx.moveTo(trackStart, trackYBase);
      ctx.lineTo(trackEnd, trackYBase);
      ctx.strokeStyle = 'rgba(238, 240, 245, 0.16)';
      ctx.lineWidth = 1;
      ctx.stroke();

      const stops = ['PLG', 'KPT', 'PBM', 'ME', 'LT', 'LLG'];
      ctx.font = '500 11px "IBM Plex Mono", monospace';
      ctx.textAlign = 'center';

      stops.forEach((code, idx) => {
        const stopT = idx / (stops.length - 1);
        const x = trackStart + stopT * span;
        const nearTrain = pulses.some((p) => p.warm && Math.abs(p.t - stopT) < 0.075);

        if (nearTrain) {
          ctx.beginPath();
          ctx.arc(x, trackYBase, 9, 0, Math.PI * 2);
          ctx.fillStyle = 'rgba(240, 100, 43, 0.22)';
          ctx.fill();
        }

        ctx.beginPath();
        ctx.arc(x, trackYBase, nearTrain ? 4 : 3, 0, Math.PI * 2);
        ctx.fillStyle = nearTrain ? '#F0642B' : '#EEF0F5';
        ctx.fill();
        ctx.fillStyle = nearTrain ? '#F0642B' : '#A3ABB9';
        ctx.fillText(code, x, trackYBase + 18);
      });

      pulses.forEach((p) => {
        const px = trackStart + p.t * span;
        const tail = Math.max(trackStart, px - 68);
        const g = ctx.createLinearGradient(px, trackYBase, tail, trackYBase);
        g.addColorStop(0, p.warm ? 'rgba(240, 100, 43, 0.95)' : 'rgba(238, 240, 245, 0.6)');
        g.addColorStop(1, 'rgba(240, 100, 43, 0)');
        ctx.beginPath();
        ctx.moveTo(tail, trackYBase);
        ctx.lineTo(px, trackYBase);
        ctx.strokeStyle = g;
        ctx.lineWidth = p.warm ? 2.4 : 1.5;
        ctx.stroke();

        ctx.beginPath();
        ctx.arc(px, trackYBase, p.warm ? 3.2 : 2.1, 0, Math.PI * 2);
        ctx.fillStyle = p.warm ? '#F0642B' : '#EEF0F5';
        ctx.fill();
      });
    }

    function resize() {
      const rect = canvas.parentElement.getBoundingClientRect();
      dpr = Math.min(window.devicePixelRatio || 1, 2);
      w = Math.max(320, Math.floor(rect.width));
      h = Math.max(320, Math.floor(rect.height));
      canvas.width = Math.floor(w * dpr);
      canvas.height = Math.floor(h * dpr);
      canvas.style.width = w + 'px';
      canvas.style.height = h + 'px';
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      atlas = makeAtlas('#C4CCE0');
      warmAtlas = makeAtlas('#F0642B');
      sampleScene();
      drawFrame(0);
    }

    canvas.parentElement.addEventListener('pointermove', (ev) => {
      const r = canvas.getBoundingClientRect();
      mouse.x = ev.clientX - r.left;
      mouse.y = ev.clientY - r.top;
    }, { passive: true });

    canvas.parentElement.addEventListener('pointerleave', () => {
      mouse.x = -999;
      mouse.y = -999;
    }, { passive: true });

    img.onload = () => {
      imgReady = true;
      sampleScene();
      drawFrame(0);
    };
    if (img.complete && img.naturalWidth > 0) {
      imgReady = true;
    }

    if ('IntersectionObserver' in window) {
      new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
      }).observe(canvas);
    }

    let step = 0;
    let last = 0;
    let lastTime = performance.now();
    const fpsMs = 1000 / 14;

    function loop(now) {
      requestAnimationFrame(loop);
      if (!visible || document.hidden || now - last < fpsMs) return;
      const dt = Math.min((now - lastTime) / 1000, 0.2);
      lastTime = now;
      last = now;
      step++;
      pulses.forEach((p) => {
        p.t += p.speed * dt;
        if (p.t > 1) p.t = 0;
      });
      drawFrame(step);
    }

    window.addEventListener('resize', resize, { passive: true });
    resize();
    if (!reduced) {
      requestAnimationFrame(loop);
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    const bgCanvas = document.getElementById('corridorLiveBg');
    if (bgCanvas) initCorridorBg(bgCanvas);

    const loginCanvas = document.getElementById('loginGlyphCanvas');
    if (loginCanvas) initLoginGlyphCanvas(loginCanvas);
  });
})();
