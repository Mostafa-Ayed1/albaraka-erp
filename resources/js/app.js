import './bootstrap';

window.toggleDarkMode = function () {
    const html = document.documentElement;
    const isDark = html.classList.toggle('dark');
    try {
        localStorage.setItem('albaraka_theme', isDark ? 'dark' : 'light');
    } catch (e) {}
    const icon = document.getElementById('theme-toggle-icon');
    if (icon) {
        icon.textContent = isDark ? 'light_mode' : 'dark_mode';
    }
};
