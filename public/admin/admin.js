// Small helpers for the admin area. Everything also works without this file, except the portrait cropper.
document.documentElement.classList.add('js');

// On phones the menu scrolls sideways: show the current section.
{ // Centre the current section in the phone tab bar without scrolling the page.
  const nav = document.querySelector('.side nav'), here = nav?.querySelector('[aria-current]');
  if (here && nav.scrollWidth > nav.clientWidth) nav.scrollLeft = here.offsetLeft - (nav.clientWidth - here.offsetWidth) / 2;
}

// Ask once more before deleting.
document.addEventListener('submit', (event) => {
  const form = event.target;
  if (form.dataset.confirm && !confirm(form.dataset.confirm)) {
    event.preventDefault();
    return;
  }
  // Prevent double submits (two members, two newsletters).
  requestAnimationFrame(() => form.querySelectorAll('button').forEach((b) => { if (!b.closest('[data-cropper]')) b.disabled = true; }));
});

document.querySelectorAll('select[data-submit]').forEach((select) => select.addEventListener('change', () => select.form.submit()));

document.querySelectorAll('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
  const input = button.parentElement.querySelector('input');
  input.select();
  try { await navigator.clipboard.writeText(input.value); } catch { document.execCommand('copy'); }
  button.textContent = 'Kopiert';
}));

// Address of a report follows the title until someone types one.
const slugSource = document.querySelector('[data-slug-source]');
const slugField = document.querySelector('[data-slug]');
if (slugSource && slugField) {
  const slug = (text) => text.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
    .normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 80);
  const update = () => { slugField.placeholder = slug(slugSource.value) || 'wird-aus-dem-titel-gebildet'; };
  slugSource.addEventListener('input', update);
  update();
}

// Events without a fixed day have no time.
const monthOnly = document.querySelector('input[name=month_only]');
if (monthOnly) {
  const sync = () => document.querySelectorAll('input[name=time], input[name=end_time]').forEach((i) => { i.disabled = monthOnly.checked; });
  monthOnly.addEventListener('change', sync);
}

// Portrait: choose the 4:5 crop by dragging and zooming, then upload only that crop.
const cropper = document.querySelector('[data-cropper]');
const photoInput = document.querySelector('#f-photo');
if (cropper && photoInput && window.DataTransfer) {
  const frame = cropper.querySelector('.frame');
  const zoom = cropper.querySelector('#zoom');
  const tools = cropper.querySelector('.crop-tools');
  let img, base = 1, x = 0, y = 0, ready = false;

  const clamp = () => {
    const w = img.naturalWidth * base * zoom.value, h = img.naturalHeight * base * zoom.value;
    x = Math.min(0, Math.max(frame.clientWidth - w, x));
    y = Math.min(0, Math.max(frame.clientHeight - h, y));
    img.style.width = `${w}px`;
    img.style.height = `${h}px`;
    img.style.transform = `translate(${x}px, ${y}px)`;
  };

  photoInput.addEventListener('change', () => {
    const file = photoInput.files[0];
    ready = false;
    if (!file || !file.type.startsWith('image/')) return;
    img = new Image();
    img.alt = '';
    img.onload = () => {
      frame.replaceChildren(img);
      base = Math.max(frame.clientWidth / img.naturalWidth, frame.clientHeight / img.naturalHeight);
      zoom.value = 1;
      x = (frame.clientWidth - img.naturalWidth * base) / 2;
      y = (frame.clientHeight - img.naturalHeight * base) / 2;
      cropper.classList.add('active');
      tools.hidden = false;
      frame.tabIndex = 0;
      frame.setAttribute('aria-label', 'Bildausschnitt, mit den Pfeiltasten verschieben');
      ready = true;
      clamp();
    };
    img.src = URL.createObjectURL(file);
    const remove = document.querySelector('input[name=remove_photo]');
    if (remove) remove.checked = false;
  });

  zoom.addEventListener('input', () => {
    if (!ready) return;
    // Zoom around the middle of the frame.
    const cx = frame.clientWidth / 2, cy = frame.clientHeight / 2;
    const before = parseFloat(img.style.width) / img.naturalWidth;
    const after = base * zoom.value;
    x = cx - (cx - x) * after / before;
    y = cy - (cy - y) * after / before;
    clamp();
  });

  let start = null;
  frame.addEventListener('pointerdown', (e) => { if (ready) { start = { px: e.clientX, py: e.clientY, x, y }; frame.setPointerCapture(e.pointerId); } });
  frame.addEventListener('pointermove', (e) => { if (start) { x = start.x + e.clientX - start.px; y = start.y + e.clientY - start.py; clamp(); } });
  frame.addEventListener('pointerup', () => { start = null; });
  frame.addEventListener('keydown', (e) => {
    const step = e.shiftKey ? 20 : 5;
    const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
    if (ready && moves[e.key]) { e.preventDefault(); x += moves[e.key][0]; y += moves[e.key][1]; clamp(); }
  });

  cropper.closest('form').addEventListener('submit', (event) => {
    if (!ready || event.defaultPrevented) return;
    event.preventDefault();
    const scale = base * zoom.value;
    const canvas = document.createElement('canvas');
    canvas.width = 800;
    canvas.height = 1000;
    canvas.getContext('2d').drawImage(img, -x / scale, -y / scale, frame.clientWidth / scale, frame.clientHeight / scale, 0, 0, 800, 1000);
    canvas.toBlob((blob) => {
      const files = new DataTransfer();
      files.items.add(new File([blob], 'portrait.jpg', { type: 'image/jpeg' }));
      photoInput.files = files.files;
      ready = false;
      event.target.submit();
    }, 'image/jpeg', 0.92);
  });
}

// Newsletter: send batch after batch while this page is open.
const progress = document.querySelector('.progress[data-send]');
if (progress) {
  const bar = progress.querySelector('progress');
  const sent = progress.querySelector('[data-sent]');
  const status = progress.querySelector('[data-status]');
  const run = async () => {
    const body = new FormData();
    body.set('csrf', progress.dataset.csrf);
    body.set('action', 'batch');
    try {
      const response = await fetch(progress.dataset.send, { method: 'POST', body, headers: { Accept: 'application/json' }, credentials: 'same-origin' });
      if (!response.ok) throw new Error(response.status);
      const c = await response.json();
      sent.textContent = c.gesendet;
      bar.value = c.total ? Math.floor(100 * (c.gesendet + c.fehler) / c.total) : 100;
      if (c.done) { status.textContent = 'Fertig.'; location.reload(); return; }
      setTimeout(run, 400);
    } catch {
      status.textContent = 'Verbindung unterbrochen. Neuer Versuch in 10 Sekunden …';
      setTimeout(run, 10000);
    }
  };
  run();
}
