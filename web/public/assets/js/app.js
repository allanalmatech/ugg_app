'use strict';

// Buttons that need a second press. Without JavaScript the form still works.
document.querySelectorAll('form[data-confirm]').forEach((form) => {
  const button = form.querySelector('button');
  const label = button.textContent;
  let armed = false;
  form.addEventListener('submit', (event) => {
    if (armed) return;
    event.preventDefault();
    armed = true;
    button.textContent = form.dataset.confirm;
    setTimeout(() => { armed = false; button.textContent = label; }, 5000);
  });
});

// Stops a double press from sending a form twice.
document.querySelectorAll('form[method="post"]').forEach((form) => {
  form.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    if (form.dataset.sent) { event.preventDefault(); return; }
    form.dataset.sent = '1';
  });
});
window.addEventListener('pageshow', () => {
  document.querySelectorAll('form[data-sent]').forEach((form) => delete form.dataset.sent);
});
