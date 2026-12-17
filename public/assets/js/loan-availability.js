document.addEventListener('DOMContentLoaded', () => {
  const form = document.querySelector('.loan-form form');
  if (!form) return;
  const start = form.querySelector('[name="starts_on"]');
  const end = form.querySelector('[name="ends_on"]');
  const inputs = [...form.querySelectorAll('.loan-asset input[type="number"]')];
  let requestNumber = 0;
  async function refresh() {
    if (!start.value || !end.value || start.value > end.value) return;
    const current = ++requestNumber;
    const params = new URLSearchParams({ starts_on: start.value, ends_on: end.value });
    try {
      const response = await fetch('/peminjaman/ketersediaan?' + params, { credentials: 'same-origin' });
      if (!response.ok) return;
      const available = await response.json();
      if (current !== requestNumber) return;
      inputs.forEach(input => {
        const id = input.name.match(/\d+/)?.[0];
        const count = Math.max(0, Number(available[id] ?? 0));
        input.max = String(count);
        if (Number(input.value) > count) input.value = String(count);
        const info = input.closest('.loan-asset')?.querySelector('small');
        if (info) info.textContent = document.documentElement.lang === 'en'
          ? `Available for these dates: ${count} units`
          : `Tersedia pada periode ini: ${count} unit`;
      });
    } catch (_) { /* Server tetap memeriksa stok saat pengajuan disimpan. */ }
  }
  start.addEventListener('change', refresh);
  end.addEventListener('change', refresh);
});
