import "./bootstrap";
import { createApp, defineAsyncComponent } from "vue";
import App from "@/App.vue";
import Icon from "@/components/uiElements/Icon.vue";
import InfoTip from "@/components/uiElements/InfoTip.vue";
import BrandLogo from "@/components/uiElements/BrandLogo.vue";
import PageLoading from "@/components/uiElements/PageLoading.vue";
import Skeleton from "@/components/uiElements/Skeleton.vue";
import Table from "@/components/uiElements/Table.vue";
import TableSkeleton from "@/components/uiElements/TableSkeleton.vue";
import ThemedLogo from "@/components/uiElements/ThemedLogo.vue";
import GuestCard from "@/components/layout/GuestCard.vue";
import { initTheme } from "@/theme";
import { reloadAfterUpdate } from "@/afterUpdate";
import VTooltip from "v-tooltip";
import Router from "@/router";
import Toast, { POSITION } from "vue-toastification";
import { ColorPicker } from "vue3-colorpicker";
import { createPinia } from "pinia";
import piniaPersist from "pinia-plugin-persist";
import { PerfectScrollbarPlugin } from "vue3-perfect-scrollbar";
import VueGtag from "vue-gtag";

import { registerSW } from "virtual:pwa-register";

const updateSW = registerSW({
    immediate: true,
    onRegistered(r) {
        r &&
            setInterval(() => {
                r.update();
            }, 60000);
    },
});

import $ from "jquery";
window.$ = window.jQuery = $;

import axios from "@/plugins/axios";
import VueApexCharts from "vue3-apexcharts";

// Import mixins globally
import GlobalMixin from "@/mixins/global";
import ErrorMixin from "@/mixins/validationError";

const SearchInput = defineAsyncComponent(() =>
    import("@/components/uiElements/SearchInput.vue")
);
const RefreshButton = defineAsyncComponent(() =>
    import("@/components/uiElements/RefreshButton.vue")
);
const TransactionStatus = defineAsyncComponent(() =>
    import("@/components/uiElements/TransactionStatus.vue")
);
const Button = defineAsyncComponent(() =>
    import("@/components/uiElements/Button.vue")
);
const PasswordVisibility = defineAsyncComponent(() =>
    import("@/components/uiElements/PasswordVisibility.vue")
);
const Badge = defineAsyncComponent(() =>
    import("@/components/uiElements/Badge.vue")
);
const UserAvatar = defineAsyncComponent(() =>
    import("@/components/uiElements/UserAvatar.vue")
);
const Confirmation = defineAsyncComponent(() =>
    import("@/components/uiElements/ConfirmationModal.vue")
);
const Modal = defineAsyncComponent(() =>
    import("@/components/uiElements/Modal.vue")
);
const Pagination = defineAsyncComponent(() =>
    import("@/components/uiElements/Pagination.vue")
);

const Breadcrumb = defineAsyncComponent(() =>
    import("@/components/uiElements/Breadcrumb.vue")
);

import { i18n, initLanguage, label } from "@/language";

initTheme();

const app = createApp(App);

app.use(i18n)

app.mixin(GlobalMixin);
app.mixin(ErrorMixin);

import debounce from "lodash/debounce";
app.config.globalProperties.$debounce = debounce;
app.config.globalProperties.$label = label;

import VueProgressBar from "@aacassandra/vue3-progressbar";

app.component("Icon", Icon);
app.component("InfoTip", InfoTip);
app.component("BrandLogo", BrandLogo);
app.component("GuestCard", GuestCard);
app.component("PageLoading", PageLoading);
app.component("ThemedLogo", ThemedLogo);
app.component("Button", Button);
app.component("SearchInput", SearchInput);
app.component("RefreshButton", RefreshButton);
app.component("TransactionStatus", TransactionStatus);
app.component("PasswordVisibility", PasswordVisibility);
app.component("Badge", Badge);
app.component("UserAvatar", UserAvatar);
app.component("Skeleton", Skeleton);
app.component("Breadcrumb", Breadcrumb);
app.component("Modal", Modal);
app.component("Confirmation", Confirmation);
app.component("Table", Table);
app.component("TableSkeleton", TableSkeleton);
app.component("Pagination", Pagination);

// Create Pinia store
const pinia = createPinia();
pinia.use(piniaPersist);

// Use Pinia for state management
app.use(pinia);

app.use(PerfectScrollbarPlugin);

// Configure axios
app.config.globalProperties.$axios = axios;

// Use Apexcharts for charts
app.use(VueApexCharts);

// Older saves stored an empty ID as the word "null".
const analyticsId = window.siteSettings?.analytics;
// These addresses hold secret codes, and Google would get the whole address.
const hasSecret = /\/reset-password\/|\/verify|session_id=/.test(location.href);
if (analyticsId && analyticsId !== "null" && !hasSecret) {
    app.use(VueGtag, {
        config: {
            id: analyticsId,
            params: {
                send_page_view: true, // the first page; Google counts the next ones itself
            },
        },
    });
}

app.use(VueProgressBar, {
    thickness: "3px",
});

app.use(ColorPicker);

// Use Toastification for toast messages
import toast from "@/plugins/toast-notification";
import { rememberMessage, showMessageAfterReload } from "@/plugins/reload-with-message";
import { isRepeatedLoginMessage } from "@/plugins/login-message";
app.config.globalProperties.$toast = toast;
app.use(Toast, {
    position: POSITION.TOP_RIGHT,
    filterBeforeCreate: (message, onScreen) =>
        isRepeatedLoginMessage(message, onScreen) ? false : rememberMessage(message),
});

//Use VTooltip for tooltips
app.use(VTooltip, {
    defaultPlacement: "auto",
    disposeTimeout: 5000,
});

// Buttons with only an icon get their tooltip as the name for screen readers.
const nameFromTooltip = (el, { value }) => {
    const text = typeof value === "string" ? value : value?.content;
    if (text && el.matches("a, button") && !el.textContent.trim()) {
        el.setAttribute("aria-label", text);
    }
};
const tooltip = app.directive("tooltip");
app.directive("tooltip", {
    ...tooltip,
    mounted(el, binding, ...rest) {
        tooltip.mounted?.(el, binding, ...rest);
        nameFromTooltip(el, binding);
    },
    updated(el, binding, ...rest) {
        tooltip.updated?.(el, binding, ...rest);
        nameFromTooltip(el, binding);
    },
});

axios.interceptors.request.use((config) => {
    app.config.globalProperties.$Progress.start();
    return config;
});

axios.interceptors.response.use(
    (response) => {
        app.config.globalProperties.$Progress.finish();
        return response;
    },
    (error) => {
        app.config.globalProperties.$Progress.fail();
        return Promise.reject(error);
    }
);

reloadAfterUpdate(Router);

// The router opens the first page at once, and its requests need the language.
initLanguage().then(() => {
    app.use(Router);
    app.mount("#app");
    showMessageAfterReload();
});
