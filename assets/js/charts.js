/**
 * Grafik Canvas/SVG Vanilla (Offline-ready, tanpa CDN eksternal)
 * - Bar Chart Arus Kas (Pemasukan vs Pengeluaran) dengan hover tooltip
 * - Donut Chart Proporsi Kategori
 */
(function () {
  'use strict';

  function formatRp(num) {
    const n = Number(num) || 0;
    const sign = n < 0 ? '-' : '';
    return sign + 'Rp ' + Math.round(Math.abs(n)).toLocaleString('id-ID');
  }

  function formatShortRp(num) {
    const n = Number(num) || 0;
    if (n >= 1e9) return (n / 1e9).toFixed(1).replace('.', ',') + ' M';
    if (n >= 1e6) return (n / 1e6).toFixed(1).replace('.', ',') + ' jt';
    if (n >= 1e3) return Math.round(n / 1e3) + ' rb';
    return String(Math.round(n));
  }

  window.renderCashflowChart = function (canvasId, tooltipId, series) {
    const canvas = document.getElementById(canvasId);
    const tooltip = document.getElementById(tooltipId);
    if (!canvas || !Array.isArray(series) || series.length === 0) return;

    const parent = canvas.parentElement;
    const dpr = window.devicePixelRatio || 1;
    let barRegions = [];

    function draw(hoverIdx) {
      const width = Math.max(300, parent.clientWidth || 600);
      const height = 270;
      canvas.width = width * dpr;
      canvas.height = height * dpr;
      canvas.style.width = width + 'px';
      canvas.style.height = height + 'px';

      const ctx = canvas.getContext('2d');
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      ctx.clearRect(0, 0, width, height);

      const pad = { top: 20, right: 16, bottom: 38, left: 62 };
      const plotW = width - pad.left - pad.right;
      const plotH = height - pad.top - pad.bottom;

      let maxVal = 0;
      series.forEach((d) => {
        maxVal = Math.max(maxVal, Number(d.income) || 0, Number(d.expense) || 0);
      });
      if (maxVal <= 0) maxVal = 100000;
      // Bulatkan sumbu Y ke atas
      const pow = Math.pow(10, Math.floor(Math.log10(maxVal)));
      const niceMax = Math.ceil(maxVal / pow) * pow;

      // Grid horizontal & label Y
      ctx.font = '11px Segoe UI, system-ui, sans-serif';
      ctx.textAlign = 'right';
      ctx.textBaseline = 'middle';
      const steps = 4;
      for (let i = 0; i <= steps; i++) {
        const val = (niceMax / steps) * i;
        const y = pad.top + plotH - (plotH * i) / steps;
        ctx.strokeStyle = i === 0 ? '#c4d3c9' : '#e8efeb';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(pad.left, y);
        ctx.lineTo(width - pad.right, y);
        ctx.stroke();

        ctx.fillStyle = '#6c8275';
        ctx.fillText(formatShortRp(val), pad.left - 8, y);
      }

      const groupW = plotW / series.length;
      const barW = Math.min(26, Math.max(8, groupW * 0.28));
      const gap = Math.max(3, barW * 0.22);
      barRegions = [];

      series.forEach((d, idx) => {
        const cx = pad.left + groupW * idx + groupW / 2;

        if (hoverIdx === idx) {
          ctx.fillStyle = 'rgba(13, 92, 52, 0.06)';
          ctx.fillRect(pad.left + groupW * idx + 2, pad.top, groupW - 4, plotH);
        }

        const inVal = Number(d.income) || 0;
        const outVal = Number(d.expense) || 0;
        const inH = (inVal / niceMax) * plotH;
        const outH = (outVal / niceMax) * plotH;

        // Bar Pemasukan
        const x1 = cx - barW - gap / 2;
        const y1 = pad.top + plotH - inH;
        ctx.fillStyle = '#0e7a43';
        roundTopRect(ctx, x1, y1, barW, inH, 4);

        // Bar Pengeluaran
        const x2 = cx + gap / 2;
        const y2 = pad.top + plotH - outH;
        ctx.fillStyle = '#c0392b';
        roundTopRect(ctx, x2, y2, barW, outH, 4);

        // Label bulan
        ctx.fillStyle = hoverIdx === idx ? '#0d5c34' : '#4f6458';
        ctx.font = (hoverIdx === idx ? '700 ' : '600 ') + '11.5px Segoe UI, system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';
        ctx.fillText(d.label, cx, pad.top + plotH + 10);

        barRegions.push({
          idx,
          xStart: pad.left + groupW * idx,
          xEnd: pad.left + groupW * (idx + 1),
          cx,
          data: d,
        });
      });
    }

    function roundTopRect(ctx, x, y, w, h, r) {
      if (h <= 0.5) return;
      const radius = Math.min(r, h / 2, w / 2);
      ctx.beginPath();
      ctx.moveTo(x, y + h);
      ctx.lineTo(x, y + radius);
      ctx.quadraticCurveTo(x, y, x + radius, y);
      ctx.lineTo(x + w - radius, y);
      ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
      ctx.lineTo(x + w, y + h);
      ctx.closePath();
      ctx.fill();
    }

    canvas.addEventListener('mousemove', (e) => {
      const rect = canvas.getBoundingClientRect();
      const mx = e.clientX - rect.left;
      const hit = barRegions.find((r) => mx >= r.xStart && mx <= r.xEnd);
      if (hit && tooltip) {
        draw(hit.idx);
        const net = (Number(hit.data.income) || 0) - (Number(hit.data.expense) || 0);
        tooltip.innerHTML =
          '<div style="font-weight:700;margin-bottom:4px;color:#f5db8c;">' + escapeHtml(hit.data.full_label || hit.data.label) + '</div>' +
          '<div>Masuk : <strong>' + formatRp(hit.data.income) + '</strong></div>' +
          '<div>Keluar: <strong>' + formatRp(hit.data.expense) + '</strong></div>' +
          '<div style="margin-top:3px;border-top:1px solid rgba(255,255,255,.2);padding-top:3px;">Selisih: <strong>' + formatRp(net) + '</strong></div>';
        const leftPos = Math.min(rect.width - 175, Math.max(8, hit.cx - 80));
        tooltip.style.left = leftPos + 'px';
        tooltip.style.top = '10px';
        tooltip.style.opacity = '1';
      } else {
        draw(-1);
        if (tooltip) tooltip.style.opacity = '0';
      }
    });

    canvas.addEventListener('mouseleave', () => {
      draw(-1);
      if (tooltip) tooltip.style.opacity = '0';
    });

    draw(-1);
    window.addEventListener('resize', () => draw(-1));
  };

  window.renderDonutChart = function (canvasId, items, centerLabel) {
    const canvas = document.getElementById(canvasId);
    if (!canvas) return;
    const dpr = window.devicePixelRatio || 1;
    const size = 186;
    canvas.width = size * dpr;
    canvas.height = size * dpr;
    canvas.style.width = size + 'px';
    canvas.style.height = size + 'px';

    const ctx = canvas.getContext('2d');
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, size, size);

    const cx = size / 2;
    const cy = size / 2;
    const radius = 72;
    const lineW = 24;

    const total = (items || []).reduce((acc, it) => acc + (Number(it.value) || 0), 0);
    if (total <= 0) {
      ctx.beginPath();
      ctx.arc(cx, cy, radius, 0, Math.PI * 2);
      ctx.strokeStyle = '#e6eee9';
      ctx.lineWidth = lineW;
      ctx.stroke();
      ctx.fillStyle = '#6c8275';
      ctx.font = '600 12px Segoe UI, system-ui, sans-serif';
      ctx.textAlign = 'center';
      ctx.textBaseline = 'middle';
      ctx.fillText('Belum ada data', cx, cy);
      return;
    }

    let start = -Math.PI / 2;
    items.forEach((it) => {
      const val = Number(it.value) || 0;
      if (val <= 0) return;
      const angle = (val / total) * Math.PI * 2;
      ctx.beginPath();
      ctx.arc(cx, cy, radius, start, start + angle);
      ctx.strokeStyle = it.color || '#0d5c34';
      ctx.lineWidth = lineW;
      ctx.stroke();
      start += angle;
    });

    ctx.fillStyle = '#586e61';
    ctx.font = '600 11px Segoe UI, system-ui, sans-serif';
    ctx.textAlign = 'center';
    ctx.fillText(centerLabel || 'Total', cx, cy - 8);
    ctx.fillStyle = '#0d5c34';
    ctx.font = '800 14px Segoe UI, system-ui, sans-serif';
    ctx.fillText(formatShortRp(total), cx, cy + 12);
  };

  function escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }
})();
