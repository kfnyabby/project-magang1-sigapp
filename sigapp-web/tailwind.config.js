/** @type {import('tailwindcss').Config} */
export default {
  darkMode: ['class'],
  content: [
    './index.html',
    './src/**/*.{js,ts,jsx,tsx}',
  ],
  theme: {
    extend: {
      colors: {
        ink: {
          DEFAULT: '#14202B',
          secondary: '#4A5B66',
        },
        teal: {
          DEFAULT: '#0F766E',
          hover: '#0D6861',
          light: '#E6F4F2',
        },
        sidebar: {
          DEFAULT: '#0E2A2B',
          hover: '#13393A',
          active: '#0F766E',
        },
        surface: {
          DEFAULT: '#F4F6F5',
          tableHeader: '#EEF2F1',
        },
        border: {
          DEFAULT: '#D5DDDB',
          dark: '#B9C4C2',
        },
        badge: {
          ok: {
            bg: '#DCF3E8',
            text: '#0B5A3A',
          },
          inap: {
            bg: '#E8E3F8',
            text: '#4B2E9A',
          },
          bad: {
            bg: '#FBE0DC',
            text: '#9B1C12',
          },
          gray: {
            bg: '#E3E8E7',
            text: '#3F4E58',
          },
          amb: {
            bg: '#FCEBC8',
            text: '#7A4A04',
          },
          blue: {
            bg: '#DCEBFA',
            text: '#0B4F8A',
          },
        },
      },
      fontFamily: {
        sans: ['"IBM Plex Sans"', 'sans-serif'],
      },
      fontSize: {
        xs: ['11px', '14px'],
        sm: ['12px', '16px'],
        base: ['13px', '18px'],
        md: ['14px', '20px'],
        lg: ['16px', '22px'],
        xl: ['18px', '24px'],
      },
      borderRadius: {
        control: '6px',
        card: '8px',
      },
    },
  },
  plugins: [],
}
