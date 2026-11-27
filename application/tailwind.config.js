import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
                mono: ['JetBrains Mono', 'Fira Code', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                brand: {
                    950: '#060E18',
                    900: '#0B192C',
                    800: '#142742',
                    700: '#1B385D',
                    600: '#1D4ED8',
                    500: '#2563EB',
                    400: '#3B82F6',
                    300: '#60A5FA',
                    100: '#DBEAFE',
                    50: '#EFF6FF',
                },
            },
        },
    },

    plugins: [forms],
};
