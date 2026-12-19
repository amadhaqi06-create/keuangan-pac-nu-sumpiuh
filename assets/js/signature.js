/**
 * HTML5 Canvas Digital Signature Pad (Mouse & Touch)
 * Digunakan oleh Ketua & Bendahara untuk menyimpan tanda tangan digital PNG
 */
(function () {
  'use strict';

  window.initSignaturePad = function (options) {
    const canvas = document.getElementById(options.canvasId);
    const hiddenInput = document.getElementById(options.inputId);
    const clearBtn = document.getElementById(options.clearBtnId);
    const colorInput = document.getElementById(options.colorInputId);
    const form = canvas ? canvas.closest('form') : null;
    if (!canvas || !hiddenInput) return;

    const ctx = canvas.getContext('2d');
    let drawing = false;
    let hasInk = false;
    let strokeColor = (colorInput && colorInput.value) || '#111827';

    function resizeCanvas() {
      const rect = canvas.getBoundingClientRect();
      const dpr = window.devicePixelRatio || 1;
      const w = Math.max(280, rect.width || 480);
      const h = 190;
      canvas.width = w * dpr;
      canvas.height = h * dpr;
      canvas.style.height = h + 'px';
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
      ctx.lineCap = 'round';
      ctx.lineJoin = 'round';
      ctx.lineWidth = 2.6;
      ctx.strokeStyle = strokeColor;
    }

    resizeCanvas();

    function getPos(e) {
      const rect = canvas.getBoundingClientRect();
      const clientX = e.touches ? e.touches[0].clientX : e.clientX;
      const clientY = e.touches ? e.touches[0].clientY : e.clientY;
      return {
        x: clientX - rect.left,
        y: clientY - rect.top,
      };
    }

    function startDraw(e) {
      e.preventDefault();
      drawing = true;
      const pos = getPos(e);
      ctx.strokeStyle = strokeColor;
      ctx.beginPath();
      ctx.moveTo(pos.x, pos.y);
      ctx.lineTo(pos.x + 0.1, pos.y + 0.1);
      ctx.stroke();
      hasInk = true;
    }

    function moveDraw(e) {
      if (!drawing) return;
      e.preventDefault();
      const pos = getPos(e);
      ctx.lineTo(pos.x, pos.y);
      ctx.stroke();
      hasInk = true;
    }

    function endDraw() {
      if (!drawing) return;
      drawing = false;
      ctx.closePath();
    }

    canvas.addEventListener('mousedown', startDraw);
    canvas.addEventListener('mousemove', moveDraw);
    window.addEventListener('mouseup', endDraw);

    canvas.addEventListener('touchstart', startDraw, { passive: false });
    canvas.addEventListener('touchmove', moveDraw, { passive: false });
    canvas.addEventListener('touchend', endDraw);

    if (colorInput) {
      colorInput.addEventListener('change', () => {
        strokeColor = colorInput.value || '#111827';
      });
    }

    if (clearBtn) {
      clearBtn.addEventListener('click', () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        hasInk = false;
        hiddenInput.value = '';
      });
    }

    if (form) {
      form.addEventListener('submit', (e) => {
        if (options.requireInk && !hasInk) {
          e.preventDefault();
          alert('Silakan gambar tanda tangan terlebih dahulu di area canvas.');
          return;
        }
        if (hasInk) {
          hiddenInput.value = canvas.toDataURL('image/png');
        }
      });
    }
  };
})();
