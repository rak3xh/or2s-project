// Small additions. Every page works without them.

// The same text in the visitor's language, when the page brings translations along
const texts = JSON.parse(document.body.dataset.texts ?? '{}');
const say = (english, value = '') => (texts[english] ?? english).replace('%s', value);

// "Show password" switch, added here so that it never appears where it cannot work.
for (const form of document.querySelectorAll('form')) {
  const passwords = [...form.querySelectorAll('input[type="password"]')];
  if (passwords.length === 0) continue;
  const label = document.createElement('label');
  const box = document.createElement('input');
  box.type = 'checkbox';
  label.className = 'show-password';
  label.append(box, ' ' + say(passwords.length > 1 ? 'Show passwords' : 'Show password'));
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

// Voice search: fills in the form, which the visitor then checks and sends. Typing always works.
const plain = (text) => text.toLowerCase().replace(/\b(junction|station|railway|city)\b/g, '').replace(/[^a-z0-9]/g, '');
const distance = (a, b) => { // letters to change, add or remove to turn a into b
  let row = [...Array(b.length + 1).keys()];
  for (let i = 1; i <= a.length; i++) {
    const next = [i];
    for (let j = 1; j <= b.length; j++) next[j] = Math.min(row[j] + 1, next[j - 1] + 1, row[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
    row = next;
  }
  return row[b.length];
};
const spokenStation = (said, labels) => {
  const word = plain(said);
  if (word.length < 2) return null;
  const ranked = labels.map((label) => {
    const [, name, code] = label.match(/^(.*) \((\w+)\)$/);
    const full = plain(name);
    const score = full === word || code.toLowerCase() === word ? 0 : full.startsWith(word) && word.length > 3 ? 1 : 1 + distance(word, full);
    return { label, score };
  }).sort((a, b) => a.score - b.score);
  return ranked[0].score <= (word.length < 6 ? 2 : 3) && ranked[0].score < (ranked[1]?.score ?? 99) ? ranked[0].label : null;
};
const spokenDate = (said, first) => {
  const days = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
  const today = new Date(first + 'T00:00:00Z');
  const weekday = days.findIndex((day) => said.includes(day));
  const ahead = /day after tomorrow/.test(said) ? 2 : /tomorrow/.test(said) ? 1 : /today|tonight/.test(said) ? 0
    : weekday >= 0 ? (weekday - today.getUTCDay() + 7) % 7 || 7 : null;
  return ahead === null ? null : new Date(today.getTime() + ahead * 864e5).toISOString().slice(0, 10);
};
for (const box of document.querySelectorAll('[data-voice]')) {
  const Recognition = window.SpeechRecognition ?? window.webkitSpeechRecognition;
  if (!Recognition) break;
  box.hidden = false;
  const [button, status] = [box.querySelector('button'), box.querySelector('output')];
  const fields = button.form.elements;
  let listening = null;
  button.addEventListener('click', () => {
    if (listening) return listening.stop();
    listening = new Recognition();
    listening.lang = 'en-IN';
    listening.addEventListener('result', (event) => {
      const heard = event.results[0][0].transcript;
      const said = heard.toLowerCase();
      const labels = [...fields.from.list.options].map((option) => option.value);
      const journey = said.replace(/\b(on |next )?(the )?(day after tomorrow|tomorrow|today|tonight|sunday|monday|tuesday|wednesday|thursday|friday|saturday)\b/g, '').replace(/^.*?\bfrom\b/, '');
      const [start, end] = journey.includes(' to ') ? journey.split(' to ', 2) : [journey, ''];
      const found = { from: spokenStation(start, labels), to: spokenStation(end, labels), date: spokenDate(said, fields.date.min) };
      for (const [name, value] of Object.entries(found)) if (value) fields[name].value = value;
      status.textContent = `${say('Heard: %s', heard)}. ${say(found.from || found.to ? 'Check the journey, then choose Find trains.' : 'No station was recognised. Try again, or type the names.')}`;
    });
    listening.addEventListener('error', (event) => {
      status.textContent = say(event.error === 'no-speech' ? 'No station was recognised. Try again, or type the names.' : 'The microphone is not available. Type the station names instead.');
    });
    listening.addEventListener('end', () => {
      listening = null;
      button.setAttribute('aria-pressed', 'false');
    });
    button.setAttribute('aria-pressed', 'true');
    status.textContent = say('Listening. Say, for example: Adra to Kharagpur tomorrow');
    listening.start();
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
    status.textContent = left > 0 ? `${names ? names + '. ' : ''}${say('Choose %s more', left)}` : say(wanted === 1 ? 'Your seat: %s' : 'Your seats: %s', names);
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
