// Light / dark mode toggle. The starting theme is set by the inline script in the page head.
(function () {
  var html = document.documentElement;
  var buttons = document.querySelectorAll('.sl-theme-toggle[type="button"]');

  function label() {
    var dark = html.getAttribute('data-theme') === 'dark';
    buttons.forEach(function (button) {
      button.textContent = dark ? 'Light mode' : 'Dark mode';
    });
  }

  buttons.forEach(function (button) {
    button.addEventListener('click', function () {
      var next = html.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      html.setAttribute('data-theme', next);
      try { localStorage.setItem('theme', next); } catch (e) {}
      label();
    });
  });

  label();
})();
