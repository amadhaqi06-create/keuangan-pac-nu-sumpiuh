/**
 * Interaksi UI Utama — Sistem Keuangan PAC NU Sumpiuh
 */
(function () {
  'use strict';

  // Sidebar mobile toggle
  const sidebar = document.getElementById('sidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const menuBtn = document.getElementById('mobileMenuBtn');

  function toggleSidebar(open) {
    if (!sidebar || !backdrop) return;
    sidebar.classList.toggle('open', open);
    backdrop.classList.toggle('open', open);
  }

  if (menuBtn) {
    menuBtn.addEventListener('click', () => {
      toggleSidebar(!sidebar.classList.contains('open'));
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', () => toggleSidebar(false));
  }

  // User dropdown
  const userMenuBtn = document.getElementById('userMenuBtn');
  const userDropdown = document.getElementById('userDropdown');
  if (userMenuBtn && userDropdown) {
    userMenuBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      userDropdown.classList.toggle('open');
    });
    document.addEventListener('click', (e) => {
      if (!userDropdown.contains(e.target) && !userMenuBtn.contains(e.target)) {
        userDropdown.classList.remove('open');
      }
    });
  }

  // Alert close buttons
  document.querySelectorAll('.alert-close').forEach((btn) => {
    btn.addEventListener('click', () => {
      const alert = btn.closest('.alert');
      if (alert) alert.remove();
    });
  });

  // Password show/hide toggles
  document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-toggle-password');
      const input = document.getElementById(targetId);
      if (!input) return;
      const isPass = input.type === 'password';
      input.type = isPass ? 'text' : 'password';
      btn.setAttribute('aria-label', isPass ? 'Sembunyikan password' : 'Tampilkan password');
    });
  });

  // Live Rupiah formatter pada input nominal
  document.querySelectorAll('[data-rupiah-input]').forEach((input) => {
    const formatValue = () => {
      let digits = input.value.replace(/[^\d]/g, '');
      if (digits === '') {
        input.value = '';
        return;
      }
      // Hilangkan nol berlebih di depan
      digits = digits.replace(/^0+(?=\d)/, '');
      input.value = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    };
    input.addEventListener('input', formatValue);
    input.addEventListener('blur', formatValue);
    if (input.value) formatValue();
  });

  // Dropzone unggah bukti transaksi
  document.querySelectorAll('[data-dropzone]').forEach((zone) => {
    const input = zone.querySelector('input[type="file"]');
    const preview = document.getElementById(zone.getAttribute('data-preview') || '');
    if (!input) return;

    zone.addEventListener('click', () => input.click());
    ['dragenter', 'dragover'].forEach((evt) => {
      zone.addEventListener(evt, (e) => {
        e.preventDefault();
        zone.classList.add('dragover');
      });
    });
    ['dragleave', 'drop'].forEach((evt) => {
      zone.addEventListener(evt, (e) => {
        e.preventDefault();
        zone.classList.remove('dragover');
      });
    });
    zone.addEventListener('drop', (e) => {
      if (e.dataTransfer && e.dataTransfer.files.length > 0) {
        input.files = e.dataTransfer.files;
        showFilePreview(input.files[0], preview);
      }
    });
    input.addEventListener('change', () => {
      if (input.files && input.files.length > 0) {
        showFilePreview(input.files[0], preview);
      }
    });
  });

  function showFilePreview(file, previewEl) {
    if (!previewEl || !file) return;
    const sizeKb = (file.size / 1024).toFixed(1);
    const sizeText = file.size >= 1048576
      ? (file.size / 1048576).toFixed(2) + ' MB'
      : sizeKb + ' KB';

    previewEl.innerHTML = '';
    if (file.type.startsWith('image/')) {
      const img = document.createElement('img');
      img.className = 'file-preview-thumb';
      img.alt = 'Pratinjau file';
      const reader = new FileReader();
      reader.onload = (ev) => { img.src = ev.target.result; };
      reader.readAsDataURL(file);
      previewEl.appendChild(img);
    } else {
      const badge = document.createElement('div');
      badge.className = 'badge badge-info';
      badge.textContent = file.type === 'application/pdf' ? 'PDF' : 'FILE';
      previewEl.appendChild(badge);
    }

    const info = document.createElement('div');
    info.style.minWidth = '0';
    const nameEl = document.createElement('div');
    nameEl.style.fontWeight = '600';
    nameEl.style.fontSize = '13px';
    nameEl.style.wordBreak = 'break-all';
    nameEl.textContent = file.name;
    const metaEl = document.createElement('div');
    metaEl.style.fontSize = '12px';
    metaEl.style.color = '#586e61';
    metaEl.textContent = 'Ukuran: ' + sizeText;
    info.appendChild(nameEl);
    info.appendChild(metaEl);
    previewEl.appendChild(info);

    previewEl.classList.add('show');
  }

  // Modal konfirmasi hapus (global)
  const confirmModal = document.getElementById('confirmDeleteModal');
  const confirmText = document.getElementById('confirmDeleteText');
  const confirmForm = document.getElementById('confirmDeleteForm');
  const confirmIdInput = document.getElementById('confirmDeleteId');
  const confirmActionInput = document.getElementById('confirmDeleteAction');

  document.querySelectorAll('[data-confirm-delete]').forEach((btn) => {
    btn.addEventListener('click', () => {
      if (!confirmModal || !confirmForm) return;
      const actionUrl = btn.getAttribute('data-action') || '';
      const id = btn.getAttribute('data-id') || '';
      const formAction = btn.getAttribute('data-form-action') || 'delete';
      const message = btn.getAttribute('data-message') || 'Apakah Anda yakin ingin menghapus data ini?';

      if (actionUrl) confirmForm.setAttribute('action', actionUrl);
      if (confirmIdInput) confirmIdInput.value = id;
      if (confirmActionInput) confirmActionInput.value = formAction;
      if (confirmText) confirmText.textContent = message;
      confirmModal.classList.add('open');
    });
  });

  document.querySelectorAll('[data-close-modal]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const modal = btn.closest('.modal-overlay');
      if (modal) modal.classList.remove('open');
    });
  });

  document.querySelectorAll('.modal-overlay').forEach((overlay) => {
    overlay.addEventListener('click', (e) => {
      if (e.target === overlay) overlay.classList.remove('open');
    });
  });

  // Tabs
  document.querySelectorAll('[data-tab-target]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const container = btn.closest('[data-tabs]') || document;
      const targetId = btn.getAttribute('data-tab-target');
      container.querySelectorAll('[data-tab-target]').forEach((b) => b.classList.remove('active'));
      container.querySelectorAll('.tab-pane').forEach((p) => p.classList.remove('active'));
      btn.classList.add('active');
      const pane = document.getElementById(targetId);
      if (pane) pane.classList.add('active');
    });
  });

  // Filter kategori dinamis berdasarkan jenis transaksi di form transaksi
  const typeRadios = document.querySelectorAll('input[name="type"][data-category-filter]');
  const catSelect = document.getElementById('category_id');
  const counterpartyLabel = document.getElementById('counterpartyLabel');
  const receiptPreview = document.getElementById('receiptNumberPreview');

  function syncTransactionType() {
    const checked = document.querySelector('input[name="type"]:checked');
    if (!checked) return;
    const type = checked.value;

    if (counterpartyLabel) {
      counterpartyLabel.textContent = type === 'pemasukan' ? 'Diterima Dari' : 'Dibayarkan Kepada';
    }
    if (receiptPreview && receiptPreview.dataset.isEdit !== '1') {
      receiptPreview.value = type === 'pemasukan'
        ? (receiptPreview.dataset.nextIn || '')
        : (receiptPreview.dataset.nextOut || '');
    }

    if (catSelect) {
      let currentValid = false;
      Array.from(catSelect.options).forEach((opt) => {
        if (!opt.value) return;
        const optType = opt.getAttribute('data-type');
        const show = (optType === type);
        opt.hidden = !show;
        opt.disabled = !show;
        if (show && opt.selected) currentValid = true;
      });
      if (!currentValid) {
        catSelect.value = '';
      }
    }
  }

  if (typeRadios.length > 0) {
    typeRadios.forEach((radio) => radio.addEventListener('change', syncTransactionType));
    syncTransactionType();
  }
})();
