// Order page: shows the customer link in full (with this site's address) and copies it.
(function () {
  'use strict';

  var input = document.getElementById('public-link');
  var button = document.querySelector('[data-copy-link]');
  if (!input) return;

  input.value = window.location.origin + input.getAttribute('data-path');
  input.addEventListener('focus', function () { input.select(); });

  if (!button) return;
  button.addEventListener('click', function () {
    var done = function () {
      var label = button.textContent;
      button.textContent = 'Copiado!';
      setTimeout(function () { button.textContent = label; }, 1800);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(input.value).then(done);
      return;
    }
    input.select();
    if (document.execCommand('copy')) done();
  });
})();
