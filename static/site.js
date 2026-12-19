const header = document.querySelector('.mast');
const menu = document.querySelector('.navigation');
const club = document.querySelector('.club');
const compact = matchMedia('(max-width: 66rem)');

function resetNav() {
  menu.open = !compact.matches;
  club.open = false;
}
resetNav();
compact.addEventListener('change', resetNav);
document.addEventListener('click', event => {
  if (!menu.contains(event.target) || event.target.closest('a')) resetNav();
});
document.addEventListener('focusin', event => {
  if (!menu.contains(event.target)) resetNav();
});
document.addEventListener('keydown', event => {
  if (event.key !== 'Escape') return;
  const panel = club.open ? club : compact.matches && menu.open ? menu : null;
  if (panel) {
    panel.open = false;
    panel.querySelector('summary').focus();
  }
});
new IntersectionObserver(([entry]) => header.classList.toggle('solid', !entry.isIntersecting),
  {rootMargin: '-100px 0px 0px'}).observe(document.querySelector('.hero, .page-head'));

// Review of past events: filter by kind, hide years without a match
const filters = document.querySelector('.archive-tools .filters');
if (filters) {
  const buttons = [...filters.querySelectorAll('button')];
  const status = document.querySelector('.filter-status');
  filters.hidden = false;
  filters.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (!button) return;
    const kind = button.dataset.kind;
    buttons.forEach(b => b.setAttribute('aria-pressed', String(b === button)));
    let shown = 0;
    document.querySelectorAll('.year').forEach(year => {
      let count = 0;
      year.querySelectorAll('.agenda-item').forEach(item => {
        item.hidden = kind !== '' && item.dataset.kind !== kind;
        if (!item.hidden) count++;
      });
      year.hidden = count === 0;
      year.querySelector('h3 small').textContent = count === 1 ? '1 Termin' : count + ' Termine';
      document.querySelector(`.year-jump a[href="#${year.getAttribute('aria-labelledby')}"]`).hidden = count === 0;
      shown += count;
    });
    status.textContent = shown === 1 ? '1 Termin angezeigt' : shown + ' Termine angezeigt';
  });
}

// Reports: filter the card grid by year
const yearFilter = document.querySelector('.year-filter');
if (yearFilter) {
  const buttons = [...yearFilter.querySelectorAll('button')];
  const cards = [...document.querySelectorAll('.news-card')];
  const count = document.querySelector('.news-count b');
  const status = document.querySelector('.filter-status');
  yearFilter.hidden = false;
  yearFilter.addEventListener('click', event => {
    const button = event.target.closest('button');
    if (!button) return;
    buttons.forEach(b => b.setAttribute('aria-pressed', String(b === button)));
    let shown = 0;
    cards.forEach(card => {
      card.hidden = button.dataset.year !== '' && card.dataset.year !== button.dataset.year;
      if (!card.hidden) shown++;
    });
    count.textContent = shown;
    status.textContent = shown === 1 ? '1 Bericht angezeigt' : shown + ' Berichte angezeigt';
  });
}

// Report photos: open full size in a dialog; without JavaScript the link opens the file
const lightbox = document.querySelector('.lightbox');
if (lightbox && lightbox.showModal) {
  const big = lightbox.querySelector('img');
  document.querySelectorAll('.zoom').forEach(link => link.addEventListener('click', event => {
    event.preventDefault();
    const small = link.querySelector('img');
    big.src = link.href;
    big.alt = small.alt;
    lightbox.showModal();
  }));
  lightbox.querySelector('.lightbox-close').addEventListener('click', () => lightbox.close());
  lightbox.addEventListener('click', event => { if (event.target === lightbox) lightbox.close(); });
}

// Opening: when the logo film ends, the compass and lettering take its place and sail into the bar
(function () {
  const intro = document.querySelector('.opening');
  const root = document.documentElement;
  if (!intro || root.classList.contains('intro-done')) return;
  const film = intro.querySelector('.intro-film');
  const [compass, lettering] = intro.querySelectorAll('.intro-logo');
  // Where each drawing sits in the film's last frame (1024 x 876), and in its own image: x, y, width
  const parts = [
    {logo: compass, target: document.querySelector('.mast .mark img'), film: [377, 239, 270], image: [243, 65, 714]},
    {logo: lettering, target: document.querySelector('.mast .word img'), film: [121, 550, 782], image: [104, 778, 2917]},
  ];
  let landed = false;
  const finish = () => { root.classList.add('intro-done'); try { sessionStorage.setItem('intro', '1'); } catch (e) {} };
  function land() {
    if (landed) return;
    landed = true;
    intro.style.animation = 'none';
    const frame = film.getBoundingClientRect();
    const k = frame.width / 1024;
    const ease = 'cubic-bezier(.65, 0, .25, 1)';
    const flights = parts.map(({logo, target, film: f, image: c}) => {
      const scale = f[2] * k / c[2];
      const width = logo.width * scale;
      const left = frame.left + f[0] * k - c[0] * scale;
      const top = frame.top + f[1] * k - c[1] * scale;
      Object.assign(logo.style, {width: width + 'px', left: left + 'px', top: top + 'px', opacity: 1});
      const to = target.getBoundingClientRect();
      if (!to.width) return logo.animate([{opacity: 1}, {opacity: 0}], {duration: 500, easing: ease, fill: 'forwards'}).finished;
      return logo.animate([{transform: 'none'}, {transform: `translate(${to.left - left}px, ${to.top - top}px) scale(${to.width / width})`}],
        {duration: 1100, easing: ease, fill: 'forwards'}).finished;
    });
    film.style.opacity = 0;
    intro.animate([{backgroundColor: '#000080'}, {backgroundColor: 'rgb(0 0 128 / 0)'}], {duration: 900, easing: ease, fill: 'forwards'});
    Promise.all(flights).then(finish, finish);
  }
  film.addEventListener('ended', land);
  film.addEventListener('error', land, true);
  const playing = film.play();
  if (playing) playing.catch(land);
  setTimeout(land, 6500);
})();

// Copy the IBAN with one click.
document.querySelectorAll('[data-copy]').forEach((button) => {
  if (!navigator.clipboard) return;
  button.hidden = false;
  button.addEventListener('click', async () => {
    const text = document.getElementById(button.dataset.copy).textContent.replace(/\s+/g, '');
    try { await navigator.clipboard.writeText(text); button.textContent = 'Kopiert'; }
    catch { button.textContent = 'Nicht möglich'; }
    setTimeout(() => { button.textContent = 'Kopieren'; }, 2000);
  });
});
