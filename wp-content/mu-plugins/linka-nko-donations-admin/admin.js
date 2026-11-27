/* Local Chart.js enhancement; the HTML tables remain usable without JavaScript. */
(() => {
  'use strict';
  const root = document.querySelector('.linka-donations-admin');
  if (!root) return;
  const period = root.querySelector('[name="dn_period"]');
  const dates = root.querySelectorAll('[name="dn_start"], [name="dn_end"]');
  if (period) {
    const updateDates = () => {
      dates.forEach((input) => {
        input.disabled = period.value !== 'custom';
        input.required = period.value === 'custom';
      });
    };
    period.addEventListener('change', updateDates);
    updateDates();
  }
  const source = root.querySelector('#linka-donations-chart-data');
  if (!source || typeof Chart === 'undefined') return;
  const data = JSON.parse(source.textContent);
  const money = new Intl.NumberFormat('ru-RU', { style: 'currency', currency: 'RUB' });
  const options = {
    responsive: true,
    maintainAspectRatio: false,
    animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 300 },
    plugins: {
      legend: { position: 'bottom', labels: { usePointStyle: true, padding: 18 } },
      tooltip: { callbacks: { label: (context) => money.format(context.raw / 100) } },
    },
  };
  const daily = root.querySelector('#linka-donations-daily');
  const frequency = root.querySelector('#linka-donations-frequency');
  daily.parentElement.hidden = false;
  new Chart(daily, {
    type: 'line',
    data: {
      labels: Object.keys(data.daily),
      datasets: [{
        label: 'Успешные пожертвования',
        data: Object.values(data.daily),
        borderColor: '#34685b',
        backgroundColor: 'rgba(52, 104, 91, 0.09)',
        fill: true,
        pointRadius: 2,
        pointHoverRadius: 5,
        tension: 0.15,
      }],
    },
    options: {
      ...options,
      plugins: { ...options.plugins, legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { maxTicksLimit: 8, maxRotation: 0 } },
        y: { beginAtZero: true, ticks: { callback: (value) => money.format(value / 100) } },
      },
    },
  });
  // Empty periods use the explicit HTML empty state, not a misleading filled ring.
  if (Object.values(data.frequencies).some((value) => value > 0)) {
    frequency.parentElement.hidden = false;
    new Chart(frequency, {
      type: 'doughnut',
      data: {
        labels: ['Разово', 'Ежемесячно'],
        datasets: [{
          data: [data.frequencies.one_time, data.frequencies.monthly],
          backgroundColor: ['#34685b', '#a66d3e'],
          borderWidth: 3,
          borderColor: '#ffffff',
        }],
      },
      options: { ...options, cutout: '70%' },
    });
  }
})();
