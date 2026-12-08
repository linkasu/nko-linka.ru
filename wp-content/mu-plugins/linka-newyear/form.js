(() => {
  'use strict';
  const form = document.querySelector('.donation-form__form');
  if (!form) return;
  const custom = form.querySelector('[name="custom_amount"]');
  const customLabel = custom.closest('label');
  const button = form.querySelector('[type="submit"]');
  const currency = new Intl.NumberFormat('ru-RU');
  function update() {
    const choice = form.querySelector('[name="donation_amount"]:checked')?.value;
    const other = choice === 'custom';
    customLabel.hidden = !other;
    custom.disabled = !other;
    custom.required = other;
    const amount = other ? Number(custom.value) : Number(choice);
    const monthly = form.querySelector('[name="donation_frequency"]:checked')?.value === 'monthly';
    button.textContent = `Пожертвовать${Number.isInteger(amount) && amount >= 100 && amount <= 300000 ? ` ${currency.format(amount)} ₽` : ''}${monthly ? ' ежемесячно' : ''} ♡`;
    sendHeight();
  }
  function sendHeight() {
    if (window.parent === window) return;
    window.parent.postMessage({type: 'linka-newyear-height', height: Math.ceil(document.body.scrollHeight + 4)}, 'https://newyear.nkolinka.ru');
  }
  form.addEventListener('change', update);
  custom.addEventListener('input', update);
  form.addEventListener('change', (event) => {
    if (event.target.name === 'donation_amount' && event.target.value === 'custom') custom.focus();
  });
  // Resize the iframe, not its viewport: avoids feedback growth and clipped consents.
  new ResizeObserver(sendHeight).observe(document.querySelector('.donation-form'));
  window.addEventListener('load', sendHeight);
  update();
})();
