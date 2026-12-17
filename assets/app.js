import './stimulus_bootstrap.js';
/*
 * Welcome to your app's main JavaScript file!
 *
 * We recommend including the built version of this JavaScript file
 * (and its CSS file) in your base layout (base.html.twig).
 */

// any CSS you import will output into a single css file (app.scss in this case)
import './styles/app.scss';

// start the Stimulus application
import 'bootstrap';
import '@fortawesome/fontawesome-free/css/all.min.css';

const themeIcons = {
    dark: 'fa-moon',
    light: 'fa-sun',
    auto: 'fa-circle-half-stroke',
};

const setTheme = (theme) => {
    document.documentElement.setAttribute('data-bs-theme', theme);
    localStorage.setItem('loto-theme', theme);

    const currentTheme = document.querySelector('#current_theme');
    if (currentTheme) {
        currentTheme.innerHTML = `<i class="fa-solid ${themeIcons[theme]} fa-lg"></i>`;
    }
};

const theme = localStorage.getItem('loto-theme') || 'dark';
setTheme(theme);

document.querySelectorAll('[id^="loto-theme-"]').forEach((button) => {
    button.addEventListener('click', () => setTheme(button.dataset.bsThemeValue));
});

document.querySelectorAll('[id^="btncheck_"]').forEach((checkbox) => {
    checkbox.addEventListener('change', () => {
        const numbers = Array.from(document.querySelectorAll('[id^="btncheck_"]:checked'))
            .map(({ value }) => value)
            .join('-');

        const search = document.querySelector('#search');
        if (search) {
            search.value = numbers;
        }
    });
});
