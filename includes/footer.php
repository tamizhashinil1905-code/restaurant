<?php
declare(strict_types=1);
$flash = pull_flash();
?>
    </main>
  </div>
</div>
<div class="toast-stack" id="toastStack" aria-live="polite">
  <?php if ($flash): ?>
    <div class="app-toast toast-<?= e($flash['type']) ?>" role="status">
      <?= e($flash['message']) ?>
    </div>
  <?php endif; ?>
</div>
<div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h2 class="modal-title h5">Please confirm</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body" id="confirmText"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="button" class="btn btn-danger" id="confirmYes">Confirm</button>
      </div>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($loadChart)): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<?php endif; ?>
<script src="<?= e(base_url('assets/js/app.js')) ?>"></script>
</body>
</html>
