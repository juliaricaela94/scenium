'use strict';
document.getElementById('report-print')?.addEventListener('click', () => window.print());
document.getElementById('ai-report-form')?.addEventListener('submit', (event) => {
  const button = event.currentTarget.querySelector('button');
  button.disabled = true;
  button.textContent = 'Generating…';
  document.getElementById('ai-progress').textContent = 'Please wait. This can take up to 45 seconds.';
});
window.addEventListener('pageshow', () => {
  const button = document.querySelector('#ai-report-form button');
  if (button?.textContent === 'Generating…') {
    button.disabled = false;
    button.textContent = 'Generate AI Report';
    document.getElementById('ai-progress').textContent = '';
  }
});
