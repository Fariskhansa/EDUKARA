(function (window) {
  'use strict';

  function sanitizeFilename(name) {
    var base = String(name || 'Grafik_EDUKARA')
      .replace(/\.png$/i, '')
      .replace(/[^A-Za-z0-9\-]+/g, '_')
      .replace(/_+/g, '_')
      .replace(/^_+|_+$/g, '');
    return (base || 'Grafik_EDUKARA') + '.png';
  }

  function triggerDownload(dataUrl, filename) {
    var link = document.createElement('a');
    link.href = dataUrl;
    link.download = sanitizeFilename(filename);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  }

  function drawRoundedRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.lineTo(x + w - r, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + r);
    ctx.lineTo(x + w, y + h - r);
    ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
    ctx.lineTo(x + r, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - r);
    ctx.lineTo(x, y + r);
    ctx.quadraticCurveTo(x, y, x + r, y);
    ctx.closePath();
  }

  function getCanvasDimensions(canvas) {
    var w = canvas.clientWidth || canvas.width || 600;
    var h = canvas.clientHeight || canvas.height || 300;
    return { w: Math.max(240, w), h: Math.max(180, h) };
  }

  function downloadSingle(canvasId, options) {
    var opts = options || {};
    var src = document.getElementById(canvasId);
    if (!src) {
      window.alert('Grafik belum tersedia untuk diunduh.');
      return;
    }

    var scale = 2;
    var pad = 28;
    var titleText = String(opts.title || 'Grafik EDUKARA');
    var subtitleText = String(opts.subtitle || '');
    var headerH = subtitleText ? 68 : 44;
    var dim = getCanvasDimensions(src);

    var drawW = Math.max(640, dim.w);
    var drawH = Math.round(dim.h * (drawW / dim.w));

    var outW = drawW + pad * 2;
    var outH = headerH + drawH + pad * 2 + 12;

    var out = document.createElement('canvas');
    out.width = outW * scale;
    out.height = outH * scale;
    var ctx = out.getContext('2d');
    ctx.scale(scale, scale);

    // Background putih solid
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, outW, outH);

    // Border bingkai lembut
    drawRoundedRect(ctx, 8, 8, outW - 16, outH - 16, 12);
    ctx.strokeStyle = '#e2e8f0';
    ctx.lineWidth = 1.5;
    ctx.stroke();

    // Header judul & subjudul
    ctx.fillStyle = '#092540';
    ctx.font = 'bold 20px "Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
    ctx.fillText(titleText, pad, pad + 20);

    if (subtitleText) {
      ctx.fillStyle = '#475569';
      ctx.font = '500 13px "Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
      ctx.fillText(subtitleText, pad, pad + 42);
    }

    // Garis pemisah header
    ctx.strokeStyle = '#e2e8f0';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(pad, pad + headerH - 8);
    ctx.lineTo(outW - pad, pad + headerH - 8);
    ctx.stroke();

    // Gambar grafik sumber
    ctx.drawImage(src, pad, pad + headerH + 6, drawW, drawH);

    triggerDownload(out.toDataURL('image/png'), opts.filename || titleText);
  }

  function downloadCombined(items, options) {
    var opts = options || {};
    var validItems = (items || [])
      .map(function (item) {
        return {
          canvas: document.getElementById(item.canvasId),
          label: String(item.label || ''),
        };
      })
      .filter(function (entry) {
        return entry.canvas !== null;
      });

    if (validItems.length === 0) {
      window.alert('Grafik belum tersedia untuk diunduh.');
      return;
    }

    var scale = 2;
    var pad = 28;
    var gap = 20;
    var cardPad = 16;
    var cardLabelH = 28;
    var titleText = String(opts.title || 'Laporan Grafik EDUKARA');
    var subtitleText = String(opts.subtitle || '');
    var headerH = subtitleText ? 68 : 44;

    var slotW = 540;
    var slotH = 300;
    var count = validItems.length;
    var cardW = slotW + cardPad * 2;
    var cardH = slotH + cardPad * 2 + cardLabelH;

    var outW = pad * 2 + count * cardW + (count - 1) * gap;
    var outH = pad * 2 + headerH + cardH + 10;

    var out = document.createElement('canvas');
    out.width = outW * scale;
    out.height = outH * scale;
    var ctx = out.getContext('2d');
    ctx.scale(scale, scale);

    // Background putih solid
    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, outW, outH);

    // Header utama
    ctx.fillStyle = '#092540';
    ctx.font = 'bold 22px "Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
    ctx.fillText(titleText, pad, pad + 22);

    if (subtitleText) {
      ctx.fillStyle = '#475569';
      ctx.font = '500 13.5px "Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
      ctx.fillText(subtitleText, pad, pad + 44);
    }

    ctx.strokeStyle = '#cbd5e1';
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(pad, pad + headerH - 8);
    ctx.lineTo(outW - pad, pad + headerH - 8);
    ctx.stroke();

    // Gambar tiap grafik berdampingan dalam kartu rapi
    validItems.forEach(function (entry, idx) {
      var x = pad + idx * (cardW + gap);
      var y = pad + headerH + 6;

      drawRoundedRect(ctx, x, y, cardW, cardH, 12);
      ctx.fillStyle = '#f8fafc';
      ctx.fill();
      ctx.strokeStyle = '#e2e8f0';
      ctx.lineWidth = 1.5;
      ctx.stroke();

      ctx.fillStyle = '#092540';
      ctx.font = 'bold 14px "Plus Jakarta Sans", system-ui, -apple-system, sans-serif';
      ctx.fillText(entry.label, x + cardPad, y + cardPad + 14);

      var dim = getCanvasDimensions(entry.canvas);
      var ratio = Math.min(slotW / dim.w, slotH / dim.h);
      var drawW = Math.round(dim.w * ratio);
      var drawH = Math.round(dim.h * ratio);
      var drawX = x + cardPad + Math.round((slotW - drawW) / 2);
      var drawY = y + cardPad + cardLabelH + Math.round((slotH - drawH) / 2);

      ctx.drawImage(entry.canvas, drawX, drawY, drawW, drawH);
    });

    triggerDownload(out.toDataURL('image/png'), opts.filename || titleText);
  }

  window.EdukaraChartExport = {
    downloadSingle: downloadSingle,
    downloadCombined: downloadCombined,
    sanitizeFilename: sanitizeFilename,
  };
})(window);
