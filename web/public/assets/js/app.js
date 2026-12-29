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

// Adds an empty row to a form table from its template.
document.querySelectorAll('[data-add-row]').forEach((button) => {
  const fieldset = button.closest('fieldset');
  const body = fieldset.querySelector('tbody');
  const template = fieldset.querySelector('template');
  button.hidden = false;
  button.addEventListener('click', () => {
    const holder = document.createElement('tbody');
    holder.innerHTML = template.innerHTML.replaceAll('__i__', String(Date.now()) + body.rows.length);
    const row = holder.rows[0];
    body.append(row);
    row.querySelector('select, input').focus();
  });
});
