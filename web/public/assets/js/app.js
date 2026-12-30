'use strict';

// Everything here is an improvement on pages that already work without it.

// Forms marked data-confirm ask in a dialog first. Without a script they are sent at once.
document.querySelectorAll('form[data-confirm]').forEach((form) => {
  let agreed = false;
  form.addEventListener('submit', (event) => {
    if (agreed) { agreed = false; return; }
    event.preventDefault();
    const submitter = event.submitter;
    const { confirm, confirmText, confirmButton } = form.dataset;
    const danger = 'confirmDanger' in form.dataset;
    const dialog = document.createElement('dialog');
    dialog.setAttribute('aria-labelledby', 'confirm-title');
    dialog.setAttribute('aria-describedby', 'confirm-text');
    if (danger) dialog.className = 'dialog-danger';
    const title = Object.assign(document.createElement('h2'), { id: 'confirm-title', textContent: confirm });
    const text = Object.assign(document.createElement('p'), { id: 'confirm-text', textContent: confirmText });
    const no = Object.assign(document.createElement('button'), { type: 'button', className: 'button button-quiet', textContent: 'Cancel' });
    const yes = Object.assign(document.createElement('button'), { type: 'button', className: danger ? 'button button-danger' : 'button', textContent: confirmButton });
    const steps = Object.assign(document.createElement('div'), { className: 'steps' });
    steps.append(no, yes);
    dialog.append(title, text, steps);
    no.addEventListener('click', () => dialog.close());
    yes.addEventListener('click', () => { agreed = true; dialog.close(); form.requestSubmit(submitter); });
    dialog.addEventListener('close', () => dialog.remove());
    document.body.append(dialog);
    dialog.showModal();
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
    row.querySelector('select, input:not([type=hidden])').focus();
  });
});

// On a phone the filters fold behind a button.
document.querySelectorAll('[data-toggle]').forEach((button) => {
  const target = document.getElementById(button.dataset.toggle);
  button.addEventListener('click', () => button.setAttribute('aria-expanded', String(target.classList.toggle('open'))));
});

// The small menus close with Escape and when the reader presses elsewhere.
const menus = document.querySelectorAll('.user-menu, .page-picker');
document.addEventListener('click', (event) => menus.forEach((menu) => { if (!menu.contains(event.target)) menu.open = false; }));
document.addEventListener('keydown', (event) => {
  if (event.key !== 'Escape') return;
  menus.forEach((menu) => {
    if (!menu.open) return;
    menu.open = false;
    menu.querySelector('summary').focus();
  });
});

// After a refused form, start at the first field to correct. The message above it is announced by its role.
document.querySelector('main [aria-invalid="true"]')?.focus();
