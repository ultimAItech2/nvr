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

// Harbour views on the homepage
const controls = document.querySelector('.controls');
if (controls) {
  const images = [...document.querySelectorAll('.view')];
  let selected = 0;
  function selectImage(step) {
    selected = (selected + images.length + step) % images.length;
    images.forEach((image, index) => {
      image.classList.toggle('active', index === selected);
      image.setAttribute('aria-hidden', String(index !== selected));
    });
    document.querySelector('.location span').textContent = images[selected].dataset.place;
    document.querySelector('.progress b').textContent = String(selected + 1).padStart(2, '0');
    controls.style.setProperty('--offset', selected * 100 + '%');
  }
  controls.hidden = false;
  controls.querySelectorAll('button').forEach((button, index) =>
    button.addEventListener('click', () => selectImage(index ? 1 : -1)));
  controls.addEventListener('keydown', event => {
    if (event.key === 'ArrowLeft') selectImage(-1);
    if (event.key === 'ArrowRight') selectImage(1);
  });
}

// Opening: when the logo film ends, the compass and lettering take its place and sail into the bar
(function () {
  const intro = document.querySelector('.intro');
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
