// Shows every <time class="js-time" datetime="...Z"> in the viewer's own time zone
// plus Eastern Time, e.g. "24 Nov 2026 · 18:42 · 12:42 ET".
(function () {
  var html = document.documentElement;
  var refZone = html.getAttribute('data-ref-tz') || 'America/New_York';
  var refLabel = html.getAttribute('data-ref-tz-label') || 'ET';
  var localZone = Intl.DateTimeFormat().resolvedOptions().timeZone;

  function parts(date, zone) {
    return {
      day: new Intl.DateTimeFormat('en-GB', { timeZone: zone, day: 'numeric', month: 'short', year: 'numeric' }).format(date),
      time: new Intl.DateTimeFormat('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(date)
    };
  }

  document.querySelectorAll('time.js-time').forEach(function (el) {
    var date = new Date(el.getAttribute('datetime'));
    if (isNaN(date)) { return; }

    var local = parts(date, localZone);
    var ref = parts(date, refZone);

    if (localZone === refZone) {
      el.textContent = local.day + ' · ' + local.time + ' ' + refLabel;
    } else {
      // Add the date to the ET time only when it falls on another day.
      var refText = (ref.day === local.day ? '' : ref.day + ' ') + ref.time + ' ' + refLabel;
      el.textContent = local.day + ' · ' + local.time + ' · ' + refText;
    }
    el.title = 'Your time (' + localZone + ') and Eastern Time';
  });
})();
