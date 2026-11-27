// Log search: send the browser's time zone along (so "From/To" are your own days),
// and the quick buttons fill in the dates and search right away.
(function () {
  var form = document.querySelector('form[data-log-filter]');
  if (!form) { return; }

  var tz = form.querySelector('[data-tz]');
  try { tz.value = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC'; } catch (e) { /* keep the server value */ }

  // Leave empty fields out of the address, so it stays short and readable.
  form.addEventListener('submit', function () {
    form.querySelectorAll('select, input').forEach(function (field) {
      if (field.value === '' || (field.name === 'tz' && !form.querySelector('[name="from"]').value && !form.querySelector('[name="to"]').value)) {
        field.disabled = true;
      }
    });
  });

  function iso(date) {
    var m = String(date.getMonth() + 1).padStart(2, '0');
    var d = String(date.getDate()).padStart(2, '0');
    return date.getFullYear() + '-' + m + '-' + d;
  }

  form.querySelectorAll('[data-range]').forEach(function (button) {
    button.addEventListener('click', function () {
      var today = new Date();
      var from = new Date(today);
      if (button.dataset.range === 'week') {
        from.setDate(today.getDate() - ((today.getDay() + 6) % 7)); // back to Monday
      } else if (button.dataset.range === 'month') {
        from.setDate(1);
      }
      form.querySelector('[name="from"]').value = iso(from);
      form.querySelector('[name="to"]').value = iso(today);
      form.requestSubmit();
    });
  });
})();
