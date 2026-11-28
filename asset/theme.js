(() => {
  const key = 'ruang-ekskul-theme';
  const savedTheme = localStorage.getItem(key);
  document.documentElement.dataset.theme = savedTheme === 'dark' ? 'dark' : 'light';

  // Pasang pengendali tema, tampilkan/sembunyikan sandi, dan tutup menu profil.
  const initializeThemeButtons = () => {
    const buttons = document.querySelectorAll('.theme-toggle');
    const passwordButtons = document.querySelectorAll('[data-password-toggle]');
    const profileMenus = document.querySelectorAll('.profile-menu');
    // Selaraskan label, status aksesibilitas, dan ikon dengan tema aktif.
    const updateButtons = () => {
      const dark = document.documentElement.dataset.theme === 'dark';
      buttons.forEach((button) => {
        button.setAttribute('aria-pressed', dark ? 'true' : 'false');
        if (button.hasAttribute('data-theme-icon')) {
          const icon = button.querySelector('i');
          if (icon) {
            icon.classList.toggle('bi-sun-fill', dark);
            icon.classList.toggle('bi-moon-stars-fill', !dark);
          }
          const label = dark ? 'Beralih ke tema terang' : 'Beralih ke tema gelap';
          button.setAttribute('aria-label', label);
          button.setAttribute('title', label);
        } else {
          button.textContent = dark ? 'Tema terang' : 'Tema gelap';
        }
      });
    };

    passwordButtons.forEach((button) => {
      button.addEventListener('click', () => {
        const inputId = button.getAttribute('aria-controls');
        const input = inputId ? document.getElementById(inputId) : null;
        if (!(input instanceof HTMLInputElement)) {
          return;
        }

        const showPassword = input.type === 'password';
        input.type = showPassword ? 'text' : 'password';
        button.setAttribute('aria-pressed', showPassword ? 'true' : 'false');
        button.setAttribute(
          'aria-label',
          showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'
        );
        const icon = button.querySelector('i');
        if (icon) {
          icon.classList.toggle('bi-eye', !showPassword);
          icon.classList.toggle('bi-eye-slash', showPassword);
        } else {
          const symbol = button.querySelector('span');
          if (symbol) symbol.textContent = showPassword ? '◎' : '◉';
        }
      });
    });

    profileMenus.forEach((menu) => {
      document.addEventListener('click', (event) => {
        if (event.target instanceof Node && !menu.contains(event.target)) {
          menu.removeAttribute('open');
        }
      });
      menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.hasAttribute('open')) {
          menu.removeAttribute('open');
          const trigger = menu.querySelector('summary');
          if (trigger instanceof HTMLElement) {
            trigger.focus();
          }
        }
      });
    });

    buttons.forEach((button) => {
      button.addEventListener('click', () => {
        const nextTheme = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = nextTheme;
        localStorage.setItem(key, nextTheme);
        updateButtons();
      });
    });
    updateButtons();
  };

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeThemeButtons, { once: true });
  } else {
    initializeThemeButtons();
  }
})();
