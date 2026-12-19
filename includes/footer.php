<?php
declare(strict_types=1);
$__settingsFooter = get_settings();
?>
        </main>

        <footer class="app-footer">
            <span>&copy; <?= date('Y') ?> <strong><?= e($__settingsFooter['org_name']) ?></strong></span>
            <span>Sistem Pencatatan Keuangan v<?= e(APP_VERSION) ?></span>
        </footer>
    </div>
</div>

<!-- Modal Konfirmasi Hapus -->
<div class="modal-overlay" id="confirmDeleteModal" role="dialog" aria-modal="true" aria-labelledby="confirmDeleteTitle">
    <div class="modal-box">
        <div class="modal-header">
            <h3 class="modal-title" id="confirmDeleteTitle">Konfirmasi Penghapusan</h3>
            <button type="button" class="alert-close" data-close-modal aria-label="Tutup">&times;</button>
        </div>
        <div class="modal-body">
            <p id="confirmDeleteText" style="margin:0;color:#405549;">Apakah Anda yakin ingin menghapus data ini?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
            <form id="confirmDeleteForm" method="post" action="" style="margin:0;">
                <?= csrf_field() ?>
                <input type="hidden" name="action" id="confirmDeleteAction" value="delete">
                <input type="hidden" name="id" id="confirmDeleteId" value="">
                <button type="submit" class="btn btn-danger">Ya, Hapus</button>
            </form>
        </div>
    </div>
</div>

<script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
