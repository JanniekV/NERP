// Live countdowns: <span class="js-countdown" data-until="2026-11-25T12:00:00Z">6h 12m</span>
(function () {
  function format(seconds) {
    var days = Math.floor(seconds / 86400);
    var hours = Math.floor((seconds % 86400) / 3600);
    var minutes = Math.floor((seconds % 3600) / 60);
    if (days > 0) { return days + 'd ' + hours + 'h'; }
    if (hours > 0) { return hours + 'h ' + minutes + 'm'; }
    return Math.max(1, minutes) + 'm';
  }

  function tick() {
    document.querySelectorAll('.js-countdown').forEach(function (el) {
      var seconds = Math.round((new Date(el.dataset.until) - Date.now()) / 1000);
      el.textContent = seconds > 0 ? format(seconds) : 'now';
    });
  }

  tick();
  setInterval(tick, 30000);
})();
