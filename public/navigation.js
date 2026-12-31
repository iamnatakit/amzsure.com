'use strict';
document.addEventListener('DOMContentLoaded', () => {
  const button = document.getElementById('menu-toggle');
  const menu = document.getElementById('site-menu');
  if (!button || !menu) return;
  const small = window.matchMedia('(max-width: 900px)');
  function setExpanded(expanded) {
    button.setAttribute('aria-expanded', String(expanded));
    menu.hidden = !expanded;
  }
  function synchronize() {
    button.hidden = !small.matches;
    setExpanded(!small.matches);
  }
  synchronize();
  small.addEventListener('change', synchronize);
  button.addEventListener('click', () => setExpanded(button.getAttribute('aria-expanded') !== 'true'));
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && small.matches && button.getAttribute('aria-expanded') === 'true') {
      setExpanded(false); button.focus();
    }
  });
});
