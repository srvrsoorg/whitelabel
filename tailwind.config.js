/** @type {import('tailwindcss').Config} */

import forms from "@tailwindcss/forms";

// Lets bg-card/60 and the like work with colours that come from CSS variables.
const token = (name) => ({ opacityValue }) =>
    opacityValue === undefined || String(opacityValue).startsWith("var(")
        ? `var(--${name})`
        : `color-mix(in oklch, var(--${name}) ${Number(opacityValue) * 100}%, transparent)`;

export default {
    darkMode: "class",
    content: [
        "./resources/**/*.blade.php",
        "./resources/**/*.js",
        "./resources/**/*.vue",
    ],
    theme: {
        borderRadius: {
            none: "0",
            sm: "2px",
            DEFAULT: "2px",
            md: "3px",
            lg: "3px",
            xl: "4px",
            "2xl": "5.4px",
            "3xl": "6.6px",
            full: "9999px",
        },
        extend: {
            fontFamily: {
                sans: ['"Geist Variable"', "ui-sans-serif", "system-ui", "sans-serif"],
                mono: ['"Geist Mono Variable"', "ui-monospace", "monospace"],
            },
            boxShadow: {
                card: "var(--card-shadow)",
                float: "0 8px 24px -8px rgb(0 0 0 / 0.35)",
            },
            fontSize: {
                tiny: ["14px", "22px"],
            },
            colors: {
                background: token("background"),
                foreground: token("foreground"),
                card: token("card"),
                "card-head": token("card-head"),
                popover: token("popover"),
                muted: token("muted"),
                "muted-fg": token("muted-foreground"),
                line: token("border"),
                field: token("input"),
                brand: token("brand"),
                "brand-fg": token("brand-foreground"),
                "brand-text": token("brand-text"),
                danger: token("danger"),
                success: token("success"),
                warning: token("warning"),
                sidebar: token("sidebar"),
                "sidebar-fg": token("sidebar-foreground"),
                "sidebar-accent": token("sidebar-accent"),
            },
            borderColor: {
                DEFAULT: "var(--border)",
                primary: "var(--border)",
            },
            screens:{
                'xs': '425px',
            }
        },
    },
    plugins: [
        forms,
    ],
};
