/*!
 * Theme Switcher & Auto Dark Mode
 * Integrated with PHP Backend & HTMX
 */

(() => {
  'use strict'

  const getStoredTheme = () => localStorage.getItem('theme')
  const setStoredTheme = theme => localStorage.setItem('theme', theme)

  const getPreferredTheme = () => {
    const storedTheme = getStoredTheme()
    if (storedTheme) {
      return storedTheme
    }
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'
  }

  // Helper to apply theme to HTML tag
  const setTheme = theme => {
    const root = document.documentElement;
    if (theme === 'auto') {
      root.setAttribute('data-bs-theme', (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'))
    } else {
      root.setAttribute('data-bs-theme', theme)
    }
  }

  // Update the UI buttons/icons
  const showActiveTheme = (theme) => {
    const themeSwitcher = document.querySelector('#bd-theme')
    if (!themeSwitcher) return;

    // Unselect all
    document.querySelectorAll('[data-bs-theme-value]').forEach(element => {
      element.classList.remove('active')
      element.setAttribute('aria-pressed', 'false')
      
      // Update icon visibility if using SVG sprites approach or just swapping classes
      // Assuming buttons have an icon inside
    })

    // Select active
    const btnToActive = document.querySelector(`[data-bs-theme-value="${theme}"]`)
    if (btnToActive) {
      btnToActive.classList.add('active')
      btnToActive.setAttribute('aria-pressed', 'true')
    }
  }

  // Initialize
  // Check if server already rendered a theme
  const serverTheme = document.documentElement.getAttribute('data-bs-theme');
  let currentTheme = serverTheme && serverTheme !== 'auto' ? serverTheme : getPreferredTheme();
  
  // Apply initially (in case server didn't set it or set 'auto')
  setTheme(currentTheme);
  
  // Event delegation to handle HTMX swaps re-injecting buttons
  document.addEventListener('click', (e) => {
    const toggle = e.target.closest('[data-bs-theme-value]');
    if (toggle) {
        const theme = toggle.getAttribute('data-bs-theme-value');
        setStoredTheme(theme);
        setTheme(theme);
        showActiveTheme(theme);

        // If user is logged in, save to server via HTMX or Fetch
        // We trigger an HTMX request if the button has hx-post (recommended)
        // or we check if we are logged in (can't easily check from JS without flag)
    }
  });

  // Re-run UI update on HTMX load (in case profile page is loaded dynamically)
  document.addEventListener('htmx:afterSwap', () => {
    const stored = getStoredTheme(); 
    // If we have a stored preference, show it. Otherwise use what's on html tag
    showActiveTheme(stored || document.documentElement.getAttribute('data-bs-theme') || 'auto');
  });
  
  // Initial run
  window.addEventListener('DOMContentLoaded', () => {
    showActiveTheme(getStoredTheme() || 'auto');
  })

  // Listen for OS changes if in auto mode
  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    const storedTheme = getStoredTheme()
    if (storedTheme !== 'light' && storedTheme !== 'dark') {
      setTheme(getPreferredTheme())
    }
  })

})()
