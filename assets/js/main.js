document.addEventListener('DOMContentLoaded', function () {
  var signupForm = document.getElementById('signup-form');
  var loginForm = document.getElementById('login-form');

  function showError(box, message) {
    if (!box) return;
    box.textContent = message;
    box.classList.remove('d-none');
  }

  function clearError(box) {
    if (!box) return;
    box.textContent = '';
    box.classList.add('d-none');
  }

  function isValidEmail(email) {
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
  }

  if (signupForm) {
    signupForm.addEventListener('submit', function (event) {
      var errorBox = document.getElementById('form-error');
      clearError(errorBox);

      var fullName = signupForm.full_name.value.trim();
      var username = signupForm.username.value.trim();
      var email = signupForm.email.value.trim();
      var password = signupForm.password.value;
      var confirmPassword = signupForm.confirm_password.value;

      if (fullName === '' || fullName.length < 2) {
        event.preventDefault();
        showError(errorBox, 'Full name must be at least 2 characters.');
        return;
      }

      if (!/^[a-zA-Z0-9_]{3,30}$/.test(username)) {
        event.preventDefault();
        showError(
          errorBox,
          'Username must be 3-30 characters (letters, numbers, underscore only).'
        );
        return;
      }

      if (!isValidEmail(email)) {
        event.preventDefault();
        showError(errorBox, 'Please enter a valid email address.');
        return;
      }

      if (password.length < 6) {
        event.preventDefault();
        showError(errorBox, 'Password must be at least 6 characters.');
        return;
      }

      if (password !== confirmPassword) {
        event.preventDefault();
        showError(errorBox, 'Passwords do not match.');
        return;
      }
    });
  }

  if (loginForm) {
    loginForm.addEventListener('submit', function (event) {
      var errorBox = document.getElementById('form-error');
      clearError(errorBox);

      var identifier = loginForm.identifier.value.trim();
      var password = loginForm.password.value;

      if (identifier === '') {
        event.preventDefault();
        showError(errorBox, 'Please enter your email or username.');
        return;
      }

      if (password === '') {
        event.preventDefault();
        showError(errorBox, 'Please enter your password.');
        return;
      }
    });
  }
});
