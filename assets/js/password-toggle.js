// Reusable show/hide password toggle driven by [data-toggle-password="#inputId"]
(function () {
  function setToggleState(btn, input, show) {
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    var icon = btn.querySelector('i');
    if (icon) {
      icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
  }

  function resetAllToggles() {
    var buttons = document.querySelectorAll('[data-toggle-password]');
    buttons.forEach(function (btn) {
      var selector = btn.getAttribute('data-toggle-password');
      if (!selector) return;
      var input = document.querySelector(selector);
      if (input) {
        setToggleState(btn, input, false);
      }
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    var buttons = document.querySelectorAll('[data-toggle-password]');
    if (!buttons.length) return;

    buttons.forEach(function (btn) {
      var selector = btn.getAttribute('data-toggle-password');
      if (!selector) return;
      var input = document.querySelector(selector);
      if (!input) return;

      // Ensure default hidden state and clean ARIA attributes
      setToggleState(btn, input, false);

      btn.addEventListener('click', function () {
        var wasStart = null;
        var wasEnd = null;
        try {
          wasStart = input.selectionStart;
          wasEnd = input.selectionEnd;
        } catch (err) {}

        var show = input.type === 'password';
        setToggleState(btn, input, show);

        // Keep focus on the input and preserve caret position
        input.focus();
        if (wasStart !== null && wasEnd !== null) {
          try {
            input.setSelectionRange(wasStart, wasEnd);
          } catch (err) {}
        }
      });

      // Reset password fields to hidden when the form is submitted
      if (input.form && !input.form.hasAttribute('data-pw-reset-bound')) {
        input.form.setAttribute('data-pw-reset-bound', '1');
        input.form.addEventListener('submit', resetAllToggles);
      }
    });
  });

  // Reset password fields to hidden when restored from bfcache
  window.addEventListener('pageshow', function () {
    resetAllToggles();
  });
})();
