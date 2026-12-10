(form) => {
  const check = (condition, message) => { if (!condition) throw new Error(message); };
  check(form?.dataset.step === 'amount', 'Open a fresh New Year form before this check.');
  const view = form.ownerDocument.defaultView;
  const emit = element => element.dispatchEvent(new view.Event('change', {bubbles: true}));
  const radios = [...form.querySelectorAll('input[type="radio"]')];
  const original = radios.map(radio => radio.checked);
  const custom = form.querySelector('[name="custom_amount"]');
  const originalCustom = custom.value;
  const submit = form.querySelector('[type="submit"]');
  const details = form.querySelector('.donation-form__details');
  // This fixture must never create a payment, even if an assertion fails.
  const preventPayment = event => event.preventDefault();
  form.addEventListener('submit', preventPayment, true);
  try {
    check(details.hidden && form.querySelector('[name="donor_name"]').disabled, 'Contact fields must be hidden and disabled on the first step.');
    const monthly = form.querySelector('[name="donation_frequency"][value="monthly"]');
    const initialChoice = form.querySelector('[name="donation_amount"]:checked')?.value;
    check(initialChoice === '2000' || (initialChoice === 'custom' && Number(custom.value) === 2000), 'A fresh New Year form must select 2000 rubles.');
    check(!monthly || monthly.checked, 'When recurring is enabled, a fresh form must select monthly.');
    if (monthly) { monthly.checked = true; emit(monthly); }
    const other = form.querySelector('[name="donation_amount"][value="custom"]');
    other.checked = true;
    emit(other);
    custom.value = '2000';
    custom.dispatchEvent(new view.Event('input', {bubbles: true}));
    check(submit.textContent.replace(/\s/g, '').includes('2000₽'), 'The button must show the selected amount.');
    if (monthly) check(submit.textContent.includes('ежемесячно'), 'Recurring frequency must be explicit.');
    form.dispatchEvent(new view.Event('submit', {bubbles: true, cancelable: true}));
    check(form.dataset.step === 'details' && !details.hidden, 'The first submit must reveal contact details, not create a payment.');
    check(!form.querySelector('[name="donor_name"]').disabled, 'Required contact fields must be enabled before payment.');
    check(form.querySelectorAll('input[type="checkbox"][required]').length === 2, 'Both legal consents must remain required.');
    check([...form.querySelectorAll('input[type="checkbox"]')].every(input => !input.checked), 'Consents must never be preselected.');
    form.querySelector('.donation-form__back').click();
    check(form.dataset.step === 'amount' && custom.value === '2000' && other.checked, 'Back must retain the selected amount.');
    if (monthly) check(monthly.checked, 'Back must retain the recurring frequency.');
    custom.value = '99';
    custom.dispatchEvent(new view.Event('input', {bubbles: true}));
    form.dispatchEvent(new view.Event('submit', {bubbles: true, cancelable: true}));
    check(form.dataset.step === 'amount' && !custom.checkValidity(), 'An amount below the provider minimum must not advance.');
    return {twoSteps: true,valuesRetained: true,consentsRequired: true,minimumValidated: true,paymentCreated: false};
  } finally {
    if (form.dataset.step === 'details') form.querySelector('.donation-form__back').click();
    radios.forEach((radio, index) => { radio.checked = original[index]; });
    custom.value = originalCustom;
    emit(form.querySelector('[name="donation_amount"]:checked'));
    form.removeEventListener('submit', preventPayment, true);
  }
}
