document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.inventory-import-form').forEach(form => {
    const file = form.querySelector('.inventory-import-file');
    const button = form.querySelector('.inventory-import-trigger');
    if (!file || !button) return;
    button.addEventListener('click', () => file.click());
    file.addEventListener('change', () => {
      if (!file.files?.length) return;
      button.disabled = true;
      button.textContent = document.documentElement.lang === 'en' ? 'Importing…' : 'Mengimpor…';
      form.requestSubmit();
    });
  });
});
