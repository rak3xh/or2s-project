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
