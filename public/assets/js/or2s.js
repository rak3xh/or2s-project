// Small additions. Every page works without them.

// "Show password" switch, added here so that it never appears where it cannot work.
for (const form of document.querySelectorAll('form')) {
  const passwords = [...form.querySelectorAll('input[type="password"]')];
  if (passwords.length === 0) continue;
  const label = document.createElement('label');
  const box = document.createElement('input');
  box.type = 'checkbox';
  label.className = 'show-password';
  label.append(box, passwords.length > 1 ? ' Show passwords' : ' Show password');
  box.addEventListener('change', () => {
    for (const input of passwords) input.type = box.checked ? 'text' : 'password';
  });
  passwords.at(-1).closest('.field').after(label);
}

// Copy button for one-time links
for (const input of document.querySelectorAll('[data-copy]')) {
  if (!navigator.clipboard) break;
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'button';
  button.textContent = 'Copy link';
  button.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(input.value);
      button.textContent = 'Copied';
    } catch {
      input.select();
      button.textContent = 'Press Ctrl+C to copy';
    }
  });
  input.after(button);
}

// Swap the two stations
for (const button of document.querySelectorAll('[data-swap]')) {
  button.hidden = false;
  button.addEventListener('click', () => {
    const [from, to] = ['from', 'to'].map((name) => button.form.elements[name]);
    [from.value, to.value] = [to.value, from.value];
  });
}

// On narrow screens, show the newest days of a chart and the current page in the admin menu.
for (const box of document.querySelectorAll('.chart-box')) box.scrollLeft = box.scrollWidth;
const currentPage = document.querySelector('.admin-nav [aria-current]');
if (currentPage && window.innerWidth < 1000) {
  for (let box = currentPage.parentElement; box !== document.body; box = box.parentElement) {
    if (box.scrollWidth > box.clientWidth) box.scrollLeft = currentPage.offsetLeft - 16;
  }
}

// Ask before a change that matters. data-confirm-unless names a box that makes asking unnecessary.
document.addEventListener('submit', (event) => {
  const button = event.submitter;
  const form = event.target;
  if (!button?.dataset.confirm || form.dataset.sure || form.elements[button.dataset.confirmUnless]?.checked) return;
  event.preventDefault();
  event.stopPropagation();
  const box = document.createElement('dialog');
  const text = document.createElement('p');
  const row = document.createElement('div');
  const yes = document.createElement('button');
  const no = document.createElement('button');
  box.className = 'confirm';
  text.id = 'confirm-text';
  box.setAttribute('aria-labelledby', text.id);
  row.className = 'spec-row';
  text.textContent = button.dataset.confirm;
  yes.className = 'button button-main';
  yes.textContent = button.textContent;
  no.className = 'button';
  no.textContent = 'Go back';
  row.append(yes, no);
  box.append(text, row);
  document.body.append(box);
  no.addEventListener('click', () => box.close());
  yes.addEventListener('click', () => {
    form.dataset.sure = 'yes';
    box.close();
    form.requestSubmit(button);
  });
  box.addEventListener('close', () => box.remove());
  box.showModal();
  no.focus();
}, true);

// Show that a form is being sent, and ignore a second click
for (const form of document.querySelectorAll('form[data-loading]')) {
  form.addEventListener('submit', (event) => {
    if (form.dataset.busy) return event.preventDefault();
    form.dataset.busy = 'yes';
    const button = event.submitter?.offsetWidth > 1 ? event.submitter : form.querySelector('.button-main');
    if (!button) return;
    button.dataset.text = button.textContent;
    button.textContent = form.dataset.loading;
    button.classList.add('is-busy');
  });
}
// Undo that when the browser's Back button brings the page back
addEventListener('pageshow', (event) => {
  if (!event.persisted) return;
  for (const form of document.querySelectorAll('form[data-busy]')) delete form.dataset.busy;
  for (const button of document.querySelectorAll('.is-busy')) {
    button.classList.remove('is-busy');
    button.textContent = button.dataset.text;
  }
});

// Seat map: keeps the number of chosen seats right. The server checks everything again.
for (const form of document.querySelectorAll('[data-seats]')) {
  const wanted = Number(form.dataset.seats);
  const status = form.querySelector('[data-seat-status]');
  const send = form.querySelector('.button-main');
  let order = [...form.querySelectorAll('input[name="seats[]"]:checked')];
  const show = () => {
    const left = wanted - order.length;
    const names = order.map((seat) => seat.dataset.label).join(', ');
    status.textContent = left > 0 ? `${names ? names + '. ' : ''}Choose ${left} more` : `Your ${wanted === 1 ? 'seat' : 'seats'}: ${names}`;
    send.disabled = left > 0;
  };
  form.addEventListener('change', (event) => {
    if (event.target.name !== 'seats[]') return;
    order = order.filter((seat) => seat !== event.target);
    if (event.target.checked) order.push(event.target);
    if (order.length > wanted) order.shift().checked = false; // the earliest choice makes room
    show();
  });
  show();
}

for (const button of document.querySelectorAll('[data-print]')) {
  button.hidden = false;
  button.addEventListener('click', () => window.print());
}
