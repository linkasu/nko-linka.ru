(() => {
  'use strict';
  const form = document.querySelector('.donation-form__form');
  if (!form) return;
  const custom = form.querySelector('[name="custom_amount"]');
  const customLabel = custom.closest('label');
  const button = form.querySelector('[type="submit"]');
  const currency = new Intl.NumberFormat('ru-RU');
  const section = document.querySelector('.donation-form');
  const choices = [...form.querySelectorAll(':scope > fieldset, :scope > .donation-form__frequency-status')];
  const details = document.createElement('div');
  details.className = 'donation-form__details';
  const back = document.createElement('button');
  back.type = 'button';
  back.className = 'donation-form__back';
  back.textContent = '← Изменить сумму';
  const summary = document.createElement('p');
  summary.className = 'donation-form__summary';
  details.append(back, summary);
  form.querySelectorAll(':scope > label, :scope > .donation-form__note').forEach(element => details.append(element));
  form.insertBefore(details, button);
  const contactControls = [...details.querySelectorAll('input, textarea, select')];
  const disabledBefore = new Map(contactControls.map(control => [control, control.disabled]));
  let step = 'amount';
  function selection() {
    const choice = form.querySelector('[name="donation_amount"]:checked')?.value;
    return {
      choice,
      amount: choice === 'custom' ? Number(custom.value) : Number(choice),
      monthly: form.querySelector('[name="donation_frequency"]:checked')?.value === 'monthly',
    };
  }
  function update() {
    const { choice, amount, monthly } = selection();
    const other = choice === 'custom';
    customLabel.hidden = !other;
    custom.disabled = !other;
    custom.required = other;
    button.textContent = `Пожертвовать${Number.isInteger(amount) && amount >= 100 && amount <= 300000 ? ` ${currency.format(amount)} ₽` : ''}${monthly ? ' ежемесячно' : ''} ♡`;
    summary.textContent = `${currency.format(amount)} ₽ · ${monthly ? 'ежемесячно' : 'разовое пожертвование'}`;
    sendHeight();
  }
  function showStep(next) {
    step = next;
    form.dataset.step = next;
    details.hidden = next === 'amount';
    choices.forEach(choice => { choice.hidden = next === 'details'; });
    contactControls.forEach(control => { control.disabled = next === 'amount' || disabledBefore.get(control); });
    update();
  }
  function sendHeight() {
    if (window.parent === window) return;
    window.parent.postMessage({type: 'linka-newyear-height', height: Math.ceil(section.getBoundingClientRect().height + 2)}, 'https://newyear.nkolinka.ru');
  }
  form.addEventListener('submit', event => {
    if (step !== 'amount') return;
    event.preventDefault();
    if (!custom.disabled && !custom.reportValidity()) return;
    showStep('details');
    details.querySelector('input:not([type="hidden"]):not(:disabled)')?.focus();
  });
  back.addEventListener('click', () => {
    showStep('amount');
    form.querySelector('[name="donation_amount"]:checked')?.focus();
  });
  form.addEventListener('change', update);
  custom.addEventListener('input', update);
  form.addEventListener('change', (event) => {
    if (event.target.name === 'donation_amount' && event.target.value === 'custom') custom.focus();
  });
  // Measure content rather than the iframe viewport, so going back also shrinks it.
  new ResizeObserver(sendHeight).observe(section);
  window.addEventListener('load', sendHeight);
  showStep('amount');
})();
