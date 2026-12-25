import { reactive } from "vue";

const KEY = "theme";
const DEFAULT = "light";
const system = window.matchMedia("(prefers-color-scheme: dark)");

export const theme = reactive({ choice: DEFAULT, dark: false });

function readChoice() {
    try {
        const saved = localStorage.getItem(KEY);
        return ["light", "dark", "system"].includes(saved) ? saved : DEFAULT;
    } catch {
        return DEFAULT;
    }
}

function apply() {
    theme.dark = theme.choice === "system" ? system.matches : theme.choice === "dark";
    document.documentElement.classList.toggle("dark", theme.dark);
}

export function setTheme(choice) {
    theme.choice = choice;
    try {
        localStorage.setItem(KEY, choice);
    } catch {
        // Private windows may refuse storage; the choice then lasts until the reload.
    }
    apply();
}

function toOklch(hex) {
    const code = String(hex || "").replace("#", "");
    const full = code.length === 3 ? [...code].map((c) => c + c).join("") : code;
    if (!/^[0-9a-f]{6}$/i.test(full)) return null;
    const [r, g, b] = [0, 2, 4].map((i) => {
        const v = parseInt(full.slice(i, i + 2), 16) / 255;
        return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4;
    });
    const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
    const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
    const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
    const A = 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s;
    const B = 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s;
    const h = (Math.atan2(B, A) * 180) / Math.PI;
    return {
        l: 0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s,
        c: Math.hypot(A, B),
        h: h < 0 ? h + 360 : h,
    };
}

// Same rule as the hosting panel (generate-palette.js), so one colour looks the same in both.
export function applyBrandColor(hex) {
    const base = toOklch(hex);
    if (!base) return;
    const usable = base.l >= 0.45 && base.l <= 0.7;
    const l = usable ? base.l : 0.55;
    const color = (light, chroma) =>
        `oklch(${light.toFixed(4)} ${(base.c * chroma).toFixed(4)} ${base.h.toFixed(2)})`;
    const style = document.documentElement.style;
    style.setProperty("--brand", color(l, 1));
    style.setProperty("--brand-600", color(0.55, 1));
    style.setProperty("--brand-700", color(0.46, 0.92));
    // Text and icons on a dark page need a lighter shade than a button.
    style.setProperty("--brand-light", color(Math.max(l, 0.7), 1));
    style.setProperty("--brand-foreground", l < 0.62 ? "oklch(0.985 0 0)" : "oklch(0.145 0 0)");
}

export function initTheme() {
    theme.choice = readChoice();
    apply();
    applyBrandColor(window.siteSettings?.color_code || "159C8C");
    system.addEventListener("change", apply);
    // Invoices are printed dark on white, whatever the theme.
    window.addEventListener("beforeprint", () => document.documentElement.classList.remove("dark"));
    window.addEventListener("afterprint", apply);
}
