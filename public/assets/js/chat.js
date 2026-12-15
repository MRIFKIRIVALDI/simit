document.addEventListener('DOMContentLoaded', () => {
  const list = document.getElementById('messageList');
  const form = document.getElementById('chatCompose');
  if (!list || !form) return;
  const peer = Number(list.dataset.peer);
  const me = Number(list.dataset.me);
  let lastId = Math.max(0, ...Array.from(list.querySelectorAll('[data-id]'), item => Number(item.dataset.id) || 0));
  let busy = false;
  list.scrollTop = list.scrollHeight;

  function addMessage(message) {
    const id = Number(message.id);
    if (!id || list.querySelector(`[data-id="${id}"]`)) return;
    list.querySelector('.empty')?.remove();
    const article = document.createElement('article');
    article.className = `message ${Number(message.sender_id) === me ? 'mine' : 'theirs'}`;
    article.dataset.id = String(id);
    const body = document.createElement('div');
    body.textContent = String(message.body || '');
    body.style.whiteSpace = 'pre-wrap';
    const time = document.createElement('small');
    time.textContent = String(message.created_at || '').slice(11, 16);
    article.append(body, time);
    list.append(article);
    lastId = Math.max(lastId, id);
    list.scrollTop = list.scrollHeight;
  }

  async function poll() {
    if (busy || document.hidden) return;
    busy = true;
    try {
      const response = await fetch(`/chat/poll?user=${peer}&after=${lastId}`, {credentials: 'same-origin', cache: 'no-store', headers: {'Accept': 'application/json'}});
      if (response.status === 401 || response.redirected) { location.reload(); return; }
      if (!response.ok) return;
      const data = await response.json();
      for (const message of data.messages || []) addMessage(message);
    } catch (_) { /* A later poll retries a temporary network failure. */ }
    finally { busy = false; }
  }

  form.addEventListener('submit', async event => {
    event.preventDefault();
    const button = form.querySelector('button');
    button.disabled = true;
    try {
      const response = await fetch(form.action, {method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: {'Accept': 'application/json'}});
      if (response.redirected) { location.reload(); return; }
      const data = await response.json();
      if (!response.ok) throw new Error(data.error || 'Pesan gagal dikirim.');
      addMessage(data);
      form.querySelector('textarea').value = '';
    } catch (error) { alert(error.message || 'Pesan gagal dikirim.'); }
    finally { button.disabled = false; }
  });
  setInterval(poll, 3000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) poll(); });
});
