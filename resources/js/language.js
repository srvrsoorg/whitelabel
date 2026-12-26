import { ref } from "vue";
import { createI18n } from "vue-i18n";

const KEY = "language";
const CHOSEN_AS_GUEST = "language_chosen_as_guest";

export const LANGUAGES = {
    en: "English",
    de: "Deutsch",
    es: "Español",
    fr: "Français",
    hi: "हिन्दी",
    ja: "日本語",
    pt: "Português",
    ru: "Русский",
};

export const language = ref("en");

const files = import.meta.glob("./lang/*.json", { import: "default" });
// Prices keep the format of the billing settings, whatever the language of the pages.
const priceLocale = window.siteSettings?.locale ?? "en-US";

export const i18n = createI18n({
    legacy: false,
    globalInjection: true,
    locale: "en",
    fallbackLocale: "en",
    // The English sentence is the key, as in the API's lang files. Without a translation it's shown itself.
    messageResolver: (messages, key) => messages[key] ?? null,
    fallbackFormat: true,
    missingWarn: false,
    fallbackWarn: false,
    messages: { en: {} },
    pluralRules: {
        ru: (n) => (n % 10 === 1 && n % 100 !== 11 ? 0 : [2, 3, 4].includes(n % 10) && ![12, 13, 14].includes(n % 100) ? 1 : 2),
    },
    numberFormats: {
        [priceLocale]: {
            currency: {
                style: "currency",
                currency: window.siteSettings?.currency ?? "USD",
                currencyDisplay: "code",
                minimumFractionDigits: 3,
                maximumFractionDigits: 3,
            },
        },
    },
});

export const t = i18n.global.t;

// For a title or status from a list or the API: names of people and brands are not in the files and stay as they are.
export function label(text) {
    return i18n.global.getLocaleMessage(language.value)[text] === undefined ? text : t(text);
}

export function formatPrice(amount, options) {
    return i18n.global.n(amount, { key: "currency", locale: priceLocale, ...options });
}

function store(key, value) {
    try {
        if (value === null) localStorage.removeItem(key);
        else localStorage.setItem(key, value);
    } catch {
        // Private windows may refuse storage; the choice then lasts until the reload.
    }
}

function read(key) {
    try {
        return localStorage.getItem(key);
    } catch {
        return null;
    }
}

let wanted = "en";

export async function setLanguage(code) {
    if (!LANGUAGES[code]) return;
    wanted = code;
    if (code !== "en" && !i18n.global.availableLocales.includes(code)) {
        i18n.global.setLocaleMessage(code, await files[`./lang/${code}.json`]());
    }
    // A slow file must not undo a newer choice.
    if (wanted !== code) return;
    store(KEY, code);
    language.value = code;
    i18n.global.locale.value = code;
    document.documentElement.lang = code;
}

export const initLanguage = () => setLanguage(read(KEY) ?? "en").catch(() => {});

export const rememberGuestChoice = () => store(CHOSEN_AS_GUEST, "1");

export function takeGuestChoice() {
    const chosen = read(CHOSEN_AS_GUEST) !== null;
    store(CHOSEN_AS_GUEST, null);
    return chosen;
}
