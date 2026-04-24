function setupFormGuard(options) {
  const form = document.getElementById(options.formId);
  const cancelBtn = document.getElementById(options.cancelBtnId);
  const backBtn = document.getElementById(options.backBtnId);
  const discardOverlay = document.getElementById(options.discardOverlayId);
  const keepEditingBtn = document.getElementById(options.keepEditingBtnId);
  const discardBtn = document.getElementById(options.discardBtnId);
  const redirectUrl = options.redirectUrl || 'profile.php';

  if (!form || !cancelBtn || !backBtn || !discardOverlay || !keepEditingBtn || !discardBtn) {
    return;
  }

  let allowLeave = false;

  function isFormDirty() {
    if (typeof options.isDirty === 'function') {
      return options.isDirty();
    }
    return false;
  }

  function tryLeavePage() {
    if (!isFormDirty()) {
      allowLeave = true;
      window.location.href = redirectUrl;
      return;
    }
    discardOverlay.classList.add('show');
  }

  cancelBtn.addEventListener('click', tryLeavePage);
  backBtn.addEventListener('click', tryLeavePage);

  keepEditingBtn.addEventListener('click', function () {
    discardOverlay.classList.remove('show');
  });

  discardBtn.addEventListener('click', function () {
    allowLeave = true;
    window.location.href = redirectUrl;
  });

  discardOverlay.addEventListener('click', function (e) {
    if (e.target === discardOverlay) {
      discardOverlay.classList.remove('show');
    }
  });

  window.addEventListener('beforeunload', function (e) {
    if (!allowLeave && isFormDirty()) {
      e.preventDefault();
      e.returnValue = '';
    }
  });

  form.addEventListener('submit', function () {
    allowLeave = true;
  });
}