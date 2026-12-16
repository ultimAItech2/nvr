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
